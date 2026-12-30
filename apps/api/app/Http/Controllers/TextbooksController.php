<?php

namespace App\Http\Controllers;

use App\Domain\PrivateUploads;
use App\Domain\WorkspaceAccess;
use App\Jobs\ExtractTextbook;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rules\File;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;

class TextbooksController
{
    public function detail(Request $request, int $id): array
    {
        $access = new WorkspaceAccess($request->user());
        $access->requireRole('teacher', 'admin');
        $book = $access->textbooks()->find($id) ?? abort(404);

        return WorkspaceController::textbook($book);
    }

    public function upload(Request $request): array
    {
        $access = new WorkspaceAccess($request->user());
        $access->requireRole('teacher');
        $data = $request->validate([
            'title' => 'required|string|max:180', 'edition' => 'required|string|max:100',
            'grade' => 'nullable|'.\App\Domain\Grades::rule(), 'language' => 'nullable|in:si,en,ta',
            'permission' => 'required|accepted',
            'file' => ['required', File::types(['pdf'])->max(20 * 1024)],
        ]);
        $file = $request->file('file');
        PrivateUploads::inspect($file, 'pdf');
        $checksum = hash_file('sha256', $file->getRealPath());
        if ($access->tenantQuery('textbooks')->where('checksum', $checksum)->exists()) {
            throw ValidationException::withMessages(['file' => ['This edition has already been uploaded.']]);
        }
        $key = $file->store('textbooks/'.$access->user->institution_id, config('learning.upload_disk'));
        abort_unless($key, 503);
        try {
            $id = DB::transaction(function () use ($access, $data, $checksum, $key) {
                $id = DB::table('textbooks')->insertGetId([
                    'institution_id' => $access->user->institution_id, 'uploaded_by' => $access->user->id,
                    'title' => $data['title'], 'edition' => $data['edition'], 'checksum' => $checksum,
                    'object_key' => $key, 'grade' => $data['grade'] ?? \App\Domain\Grades::ALL[0], 'language' => $data['language'] ?? 'si',
                    'rights_confirmed_at' => now(), 'status' => 'queued', 'created_at' => now(), 'updated_at' => now(),
                ]);
                $access->audit('textbook.uploaded', 'textbook:'.$id);

                return $id;
            });
        } catch (\Throwable $error) {
            PrivateUploads::disk()->delete($key);
            throw $error;
        }
        $this->dispatch($id, $access->user->institution_id);

        return WorkspaceController::textbook($access->tenantRecord('textbooks', $id));
    }

    public function ingest(Request $request, int $id): array
    {
        $access = new WorkspaceAccess($request->user());
        $this->owned($access, $id);
        $update = $access->tenantQuery('textbooks')->where('id', $id)->where('status', 'failed')
            ->update(['status' => 'queued', 'processing_error' => null, 'updated_at' => now()]);
        abort_unless($update, 409, 'Only a failed extraction can be retried.');
        $this->dispatch($id, $access->user->institution_id);

        return WorkspaceController::textbook($access->tenantRecord('textbooks', $id));
    }

    public function approve(Request $request, int $id): array
    {
        return $this->review($request, $id, false);
    }

    public function revise(Request $request, int $id): array
    {
        return $this->review($request, $id, true);
    }

    private function review(Request $request, int $id, bool $revising): array
    {
        $access = new WorkspaceAccess($request->user());
        $this->owned($access, $id);
        $data = $request->validate([
            'topicId' => 'nullable|integer|min:1', 'pages' => 'required|array|min:1|max:250',
            'pages.*.page' => 'required|integer|distinct|between:1,250',
            'pages.*.text' => 'present|nullable|string|max:30000',
            'revision' => [$revising ? 'required' : 'nullable', 'integer', 'min:0'],
            'title' => ['sometimes', 'required', 'string', 'max:180'],
            'edition' => ['sometimes', 'required', 'string', 'max:100'],
        ]);
        DB::transaction(function () use ($access, $id, $data, $revising) {
            $book = $access->tenantQuery('textbooks')->lockForUpdate()->find($id) ?? abort(404);
            if (! $revising && $book->status === 'approved') {
                return;
            }
            abort_unless($book->status === ($revising ? 'approved' : 'review'), 409, 'The textbook is not ready for this review.');
            abort_if(isset($data['revision']) && (int) $data['revision'] !== (int) $book->revision, 409, 'This textbook has changed. Reopen the review and try again.');
            $topicId = $data['topicId'] ?? $book->topic_id;
            if ($revising && $book->topic_id && (int) $topicId !== (int) $book->topic_id) {
                throw ValidationException::withMessages(['topicId' => ['An approved textbook must stay on its original lesson.']]);
            }
            $topic = $topicId ? $access->topics()->where('grade', $book->grade)->lockForUpdate()->find($topicId) ?? abort(404) : null;
            $pages = DB::table('textbook_pages')->where('textbook_id', $id)->orderBy('page')->pluck('page');
            $approved = collect($data['pages'])->keyBy('page')->sortKeys();
            if ($pages->diff($approved->keys())->isNotEmpty() || $approved->keys()->diff($pages)->isNotEmpty()
                || $approved->every(fn ($page) => trim($page['text'] ?? '') === '')) {
                throw ValidationException::withMessages(['pages' => ['Review every extracted page and include at least one usable page.']]);
            }
            foreach ($approved as $page) {
                DB::table('textbook_pages')->where(['textbook_id' => $id, 'page' => $page['page']])->update([
                    'text' => trim($page['text'] ?? ''), 'needs_review' => false,
                    'chapter' => $topic?->chapter,
                ]);
            }
            $access->tenantQuery('textbooks')->where('id', $id)->update([
                'title' => $data['title'] ?? $book->title, 'edition' => $data['edition'] ?? $book->edition,
                'status' => 'approved', 'approved_by' => $access->user->id, 'approved_at' => now(),
                'updated_at' => now(), 'topic_id' => $topic?->id,
                'revision' => $book->revision + 1,
            ]);
            if ($topic && (int) $access->tenantQuery('textbooks')->where('topic_id', $topic->id)->where('status', 'approved')
                ->orderByDesc('approved_at')->orderByDesc('id')->value('id') === $id) {
                $first = $approved->first(fn ($page) => trim($page['text'] ?? '') !== '');
                $access->tenantQuery('topics')->where('id', $topic->id)->update(['reading' => trim($first['text']), 'page' => $first['page']]);
            }
            $access->audit($revising ? 'textbook.revised' : 'textbook.approved', 'textbook:'.$id);
        });

        return WorkspaceController::textbook($access->tenantRecord('textbooks', $id));
    }

    public function file(Request $request, int $id): Response
    {
        $access = new WorkspaceAccess($request->user());
        $access->requireRole('teacher', 'admin', 'student');
        $query = $access->textbooks();
        if ($access->user->role === 'student') {
            $query->where('status', 'approved')
                ->whereIn('topic_id', $access->topics()->select('topics.id'))
                ->whereIn('grade', $access->classes()->select('classes.grade'));
        }
        $book = $query->find($id) ?? abort(404);
        abort_unless($book->object_key, 404);

        return PrivateUploads::disk()->response($book->object_key, 'textbook.pdf', [
            'Content-Type' => 'application/pdf',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    private function owned(WorkspaceAccess $access, int $id): object
    {
        $access->requireRole('teacher');
        $book = $access->tenantRecord('textbooks', $id);
        abort_unless((int) $book->uploaded_by === (int) $access->user->id, 404);

        return $book;
    }

    private function dispatch(int $id, int $tenant): void
    {
        try {
            ExtractTextbook::dispatch($id, $tenant);
        } catch (\Throwable $error) {
            (new ExtractTextbook($id, $tenant))->failed($error);
        }
    }
}
