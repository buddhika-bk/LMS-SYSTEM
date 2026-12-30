<?php

namespace App\Http\Controllers;

use App\Domain\PrivateUploads;
use App\Domain\WorkspaceAccess;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rules\File;
use Illuminate\Validation\ValidationException;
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
            'classId' => 'nullable|integer|min:1',
            'grade' => 'required_without:classId|nullable|'.\App\Domain\Grades::rule(),
            'topicId' => 'required|integer|min:1',
            'title' => 'required|string|max:180',
            'kind' => 'required|in:worksheet,quiz,tute',
            'exerciseCount' => 'required_if:kind,tute|prohibited_unless:kind,tute|nullable|integer|between:1,50',
            'instructions' => 'nullable|string|max:1500',
            'file' => ['required', File::types(['pdf'])->max(20 * 1024)],
        ]);
        // Upload for one class, or (the main flow) for every class of a grade the teacher teaches.
        $class = ($data['classId'] ?? null) ? ($access->classes()->find($data['classId']) ?? abort(404)) : null;
        $grade = $class ? (int) $class->grade : (int) $data['grade'];
        abort_unless($access->classes()->where('grade', $grade)->exists(), 404);
        $topic = $access->topics()->where('grade', $grade)->find($data['topicId']) ?? abort(404);
        $file = $request->file('file');
        PrivateUploads::inspect($file, 'pdf');
        $key = $file->store('lesson-worksheets/'.$access->user->institution_id, config('learning.upload_disk'));
        abort_unless($key, 503);
        try {
            $id = DB::transaction(function () use ($access, $data, $topic, $class, $grade, $key) {
                $id = DB::table('lesson_worksheets')->insertGetId([
                    'institution_id' => $access->user->institution_id,
                    'class_id' => $class?->id,
                    'grade' => $grade,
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

    /** Edit a published PDF's details; the lesson must stay in the same grade. */
    public function updateWorksheet(Request $request, int $id): array
    {
        $access = new WorkspaceAccess($request->user());
        $access->requireRole('teacher');
        $worksheet = $this->worksheetDetails($access)->where('lesson_worksheets.id', $id)->first() ?? abort(404);
        $data = $request->validate([
            'topicId' => 'required|integer|min:1',
            'title' => 'required|string|max:180',
            'kind' => 'required|in:worksheet,quiz,tute',
            'exerciseCount' => 'required_if:kind,tute|prohibited_unless:kind,tute|nullable|integer|between:1,50',
            'instructions' => 'nullable|string|max:1500',
        ]);
        $topic = $access->topics()->where('grade', $worksheet->grade)->find($data['topicId']) ?? abort(404);
        $submitted = (int) DB::table('tute_exercise_submissions')->where('worksheet_id', $id)->max('exercise_number');
        if ($data['kind'] === 'tute' && $submitted > (int) $data['exerciseCount']) {
            throw ValidationException::withMessages(['exerciseCount' => ["Students have already answered up to exercise $submitted."]]);
        }
        if ($data['kind'] !== 'tute' && $submitted > 0) {
            throw ValidationException::withMessages(['kind' => ['Students have already worked on this tute, so it must stay a tute.']]);
        }
        DB::transaction(function () use ($access, $id, $data, $topic) {
            DB::table('lesson_worksheets')->where('id', $id)->update([
                'topic_id' => $topic->id, 'title' => $data['title'], 'kind' => $data['kind'],
                'exercise_count' => $data['kind'] === 'tute' ? $data['exerciseCount'] : null,
                'instructions' => $data['instructions'] ?? null, 'updated_at' => now(),
            ]);
            $access->audit('worksheet.updated', 'worksheet:'.$id);
        });

        return self::worksheet($this->worksheetDetails($access)->where('lesson_worksheets.id', $id)->first());
    }

    /** Replace the PDF of a published resource. The old file is removed after the new one is saved. */
    public function replaceWorksheetFile(Request $request, int $id): array
    {
        $access = new WorkspaceAccess($request->user());
        $access->requireRole('teacher');
        $worksheet = $access->lessonWorksheets()->find($id) ?? abort(404);
        $request->validate(['file' => ['required', File::types(['pdf'])->max(20 * 1024)]]);
        $file = $request->file('file');
        PrivateUploads::inspect($file, 'pdf');
        $key = $file->store('lesson-worksheets/'.$access->user->institution_id, config('learning.upload_disk'));
        abort_unless($key, 503);
        DB::transaction(function () use ($access, $id, $key) {
            DB::table('lesson_worksheets')->where('id', $id)->update(['object_key' => $key, 'object_key_en' => null, 'updated_at' => now()]);
            $access->audit('worksheet.file_replaced', 'worksheet:'.$id);
        });
        PrivateUploads::disk()->delete(array_filter([$worksheet->object_key, $worksheet->object_key_en]));

        return self::worksheet($this->worksheetDetails($access)->where('lesson_worksheets.id', $id)->first());
    }

    /** Delete a resource that no student has worked on yet. */
    public function deleteWorksheet(Request $request, int $id): array
    {
        $access = new WorkspaceAccess($request->user());
        $access->requireRole('teacher');
        $worksheet = $access->lessonWorksheets()->find($id) ?? abort(404);
        if (DB::table('tute_exercise_submissions')->where('worksheet_id', $id)->exists()) {
            throw ValidationException::withMessages(['worksheet' => ['Students have already submitted work for this tute, so it cannot be deleted.']]);
        }
        DB::transaction(function () use ($access, $id) {
            DB::table('lesson_worksheets')->where('id', $id)->delete();
            $access->audit('worksheet.deleted', 'worksheet:'.$id);
        });
        PrivateUploads::disk()->delete(array_filter([$worksheet->object_key, $worksheet->object_key_en]));

        return ['deleted' => $id];
    }

    public function worksheetFile(Request $request, int $id): Response
    {
        $access = new WorkspaceAccess($request->user());
        $access->requireRole('teacher', 'student');
        $worksheet = $access->lessonWorksheets()->find($id) ?? abort(404);

        $key = $request->query('lang') === 'en' && $worksheet->object_key_en ? $worksheet->object_key_en : $worksheet->object_key;

        return PrivateUploads::disk()->response($key, 'worksheet.pdf', [
            'Content-Type' => 'application/pdf',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    private function worksheetDetails(WorkspaceAccess $access): Builder
    {
        return $access->lessonWorksheets()->leftJoin('classes', 'classes.id', '=', 'lesson_worksheets.class_id')
            ->join('topics', 'topics.id', '=', 'lesson_worksheets.topic_id')
            ->select(['lesson_worksheets.*', 'classes.name as class_name', 'topics.grade', 'topics.title as topic_title', 'topics.title_en as topic_title_en',
                'topics.subtitle as topic_subtitle', 'topics.chapter as topic_chapter']);
    }

    private static function worksheet(object $item): array
    {
        return [
            'id' => $item->id,
            'title' => $item->title,
            'titleEn' => $item->title_en,
            'kind' => $item->kind,
            'instructions' => $item->instructions,
            'instructionsEn' => $item->instructions_en,
            'exerciseCount' => $item->exercise_count === null ? null : (int) $item->exercise_count,
            'grade' => (int) $item->grade,
            'topicId' => $item->topic_id,
            'topicTitle' => $item->topic_title,
            'topicTitleEn' => $item->topic_title_en,
            'topicSubtitle' => $item->topic_subtitle,
            'classId' => $item->class_id,
            'className' => $item->class_name,
            'chapter' => $item->topic_chapter ?? null,
            'createdAt' => $item->created_at,
            'updatedAt' => $item->updated_at ?? null,
            'fileUrl' => "/api/v1/lesson-worksheets/$item->id/file",
            ...($item->kind === 'tute' && isset($item->completed_exercises)
                ? ['completedExercises' => (int) $item->completed_exercises]
                : []),
        ];
    }
}
