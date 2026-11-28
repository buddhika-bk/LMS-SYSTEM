<?php

namespace App\Http\Controllers;

use App\Domain\PrivateUploads;
use App\Domain\WorkspaceAccess;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rules\File;
use Symfony\Component\HttpFoundation\Response;

class LessonFilesController
{
    public function lesson(Request $request, int $id): array
    {
        $access = new WorkspaceAccess($request->user());
        $access->requireRole('student');
        $topic = $access->topics()->find($id) ?? abort(404);
        $books = $access->tenantQuery('textbooks')
            ->where('topic_id', $id)->where('status', 'approved')->where('grade', $topic->grade)
            ->whereNotNull('object_key')->orderByDesc('approved_at')->orderByDesc('id')
            ->get(['id', 'title', 'edition']);
        $completedExercises = DB::table('tute_exercise_submissions')
            ->whereColumn('worksheet_id', 'lesson_worksheets.id')
            ->where('student_id', $access->user->id)
            ->selectRaw('count(*)');
        $worksheets = $this->worksheetDetails($access)->where('lesson_worksheets.topic_id', $id)
            ->selectSub($completedExercises, 'completed_exercises')
            ->orderByDesc('lesson_worksheets.id')->get();

        return [
            'textbooks' => $books->map(fn ($book) => [
                'id' => $book->id,
                'title' => $book->title,
                'edition' => $book->edition,
                'fileUrl' => "/api/v1/textbooks/$book->id/file",
            ]),
            'worksheets' => $worksheets->map(self::worksheet(...)),
        ];
    }

    public function worksheets(Request $request): array
    {
        $access = new WorkspaceAccess($request->user());
        $access->requireRole('teacher');

        return ['worksheets' => $this->worksheetDetails($access)->orderByDesc('lesson_worksheets.id')->get()->map(self::worksheet(...))];
    }

    public function uploadWorksheet(Request $request): array
    {
        $access = new WorkspaceAccess($request->user());
        $access->requireRole('teacher');
        $data = $request->validate([
            'classId' => 'required|integer|min:1',
            'topicId' => 'required|integer|min:1',
            'title' => 'required|string|max:180',
            'kind' => 'required|in:worksheet,quiz,tute',
            'exerciseCount' => 'required_if:kind,tute|prohibited_unless:kind,tute|nullable|integer|between:1,50',
            'instructions' => 'nullable|string|max:1500',
            'file' => ['required', File::types(['pdf'])->max(20 * 1024)],
        ]);
        $class = $access->classes()->find($data['classId']) ?? abort(404);
        $topic = $access->topics()->where('grade', $class->grade)->find($data['topicId']) ?? abort(404);
        $file = $request->file('file');
        PrivateUploads::inspect($file, 'pdf');
        $key = $file->store('lesson-worksheets/'.$access->user->institution_id, config('learning.upload_disk'));
        abort_unless($key, 503);
        try {
            $id = DB::transaction(function () use ($access, $data, $topic, $class, $key) {
                $id = DB::table('lesson_worksheets')->insertGetId([
                    'institution_id' => $access->user->institution_id,
                    'class_id' => $class->id,
                    'topic_id' => $topic->id,
                    'uploaded_by' => $access->user->id,
                    'title' => $data['title'],
                    'kind' => $data['kind'],
                    'exercise_count' => $data['exerciseCount'] ?? null,
                    'instructions' => $data['instructions'] ?? null,
                    'object_key' => $key,
                    'created_at' => now(),
                ]);
                $access->audit('worksheet.published', 'worksheet:'.$id);

                return $id;
            });
        } catch (\Throwable $error) {
            PrivateUploads::disk()->delete($key);
            throw $error;
        }

        return self::worksheet($this->worksheetDetails($access)->where('lesson_worksheets.id', $id)->first() ?? abort(404));
    }

    public function worksheetFile(Request $request, int $id): Response
    {
        $access = new WorkspaceAccess($request->user());
        $access->requireRole('teacher', 'student');
        $worksheet = $access->lessonWorksheets()->find($id) ?? abort(404);

        return PrivateUploads::disk()->response($worksheet->object_key, 'worksheet.pdf', [
            'Content-Type' => 'application/pdf',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    private function worksheetDetails(WorkspaceAccess $access): Builder
    {
        return $access->lessonWorksheets()->join('classes', 'classes.id', '=', 'lesson_worksheets.class_id')
            ->join('topics', 'topics.id', '=', 'lesson_worksheets.topic_id')
            ->select(['lesson_worksheets.*', 'classes.name as class_name', 'classes.grade', 'topics.title as topic_title', 'topics.subtitle as topic_subtitle']);
    }

    private static function worksheet(object $item): array
    {
        return [
            'id' => $item->id,
            'title' => $item->title,
            'kind' => $item->kind,
            'instructions' => $item->instructions,
            'exerciseCount' => $item->exercise_count === null ? null : (int) $item->exercise_count,
            'grade' => (int) $item->grade,
            'topicId' => $item->topic_id,
            'topicTitle' => $item->topic_title,
            'topicSubtitle' => $item->topic_subtitle,
            'classId' => $item->class_id,
            'className' => $item->class_name,
            'fileUrl' => "/api/v1/lesson-worksheets/$item->id/file",
            ...($item->kind === 'tute' && isset($item->completed_exercises)
                ? ['completedExercises' => (int) $item->completed_exercises]
                : []),
        ];
    }
}
