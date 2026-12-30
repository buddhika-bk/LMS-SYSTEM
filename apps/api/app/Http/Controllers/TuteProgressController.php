<?php

namespace App\Http\Controllers;

use App\Domain\PrivateUploads;
use App\Domain\TuteQuestions;
use App\Domain\WorkspaceAccess;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rules\File;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

class TuteProgressController
{
    public function index(Request $request): array
    {
        $access = new WorkspaceAccess($request->user());
        $access->requireRole('student');
        $data = $request->validate(['topicId' => 'nullable|integer|min:1']);
        $topicId = $data['topicId'] ?? null;
        if ($topicId) {
            $access->topics()->find($topicId) ?? abort(404);
        }

        $completed = DB::table('tute_exercise_submissions')->selectRaw('count(*)')
            ->whereColumn('worksheet_id', 'lesson_worksheets.id')->where('student_id', $access->user->id);

        $tutes = $this->details($access)
            ->when($topicId, fn (Builder $query) => $query->where('lesson_worksheets.topic_id', $topicId))
            ->selectSub($completed, 'completed_exercises')->orderByDesc('lesson_worksheets.id')->get();

        return ['tutes' => $tutes->map(fn ($tute) => [
            ...$this->presentTute($tute),
            ...$this->progress($tute->completed_exercises, $tute->exercise_count),
        ])];
    }

    public function show(Request $request, int $id): array
    {
        $access = new WorkspaceAccess($request->user());
        $access->requireRole('student');
        $tute = $this->details($access)->where('lesson_worksheets.id', $id)->first() ?? abort(404);

        return $this->studentDetail($tute, $access->user->id);
    }

    public function submit(Request $request, int $id, int $number): array
    {
        $access = new WorkspaceAccess($request->user());
        $access->requireRole('student');
        $tute = $this->tutes($access)->find($id) ?? abort(404);
        abort_unless($number >= 1 && $number <= $tute->exercise_count, 404);
        if (DB::table('tute_questions')->where(['worksheet_id' => $id, 'exercise_number' => $number])->exists()) {
            // The on-screen answers are the submission; afterwards the written working can be added as a file.
            abort_unless($request->hasFile('file') && $this->submissions($id)->where(['student_id' => $access->user->id, 'exercise_number' => $number])->exists(),
                422, 'Answer the questions of this exercise first.');
            $request->request->remove('answer');
        }

        $data = $request->validate([
            'answer' => 'sometimes|nullable|string|max:4000',
            'file' => ['nullable', File::types(['pdf', 'jpeg', 'png'])->max(8 * 1024)],
        ]);
        $file = $request->file('file');
        $attachment = $file ? $this->storeAttachment($file, $access->user->institution_id) : [];

        try {
            $previousKey = DB::transaction(function () use ($access, $id, $number, $data, $attachment) {
                // The lock also serializes first submissions, when there is no exercise row to lock yet.
                $tute = $this->tutes($access)->lockForUpdate()->find($id) ?? abort(404);
                abort_unless($number <= $tute->exercise_count, 404);
                $row = $this->submissions($id)->where('student_id', $access->user->id)
                    ->where('exercise_number', $number)->first();
                $answer = array_key_exists('answer', $data) ? trim($data['answer'] ?? '') : ($row->answer ?? null);
                $answer = $answer === '' ? null : $answer;
                if ($answer === null && ! ($attachment['object_key'] ?? $row->object_key ?? null)) {
                    throw ValidationException::withMessages(['answer' => ['Enter an answer or attach your work.']]);
                }

                $timestamp = now();
                $values = ['answer' => $answer, 'updated_at' => $timestamp, ...$attachment];
                if ($row) {
                    $this->submissions($id)->where('id', $row->id)->update($values);
                } else {
                    $this->submissions($id)->insert([
                        'worksheet_id' => $id,
                        'student_id' => $access->user->id,
                        'exercise_number' => $number,
                        'created_at' => $timestamp,
                        ...$values,
                    ]);
                }

                return $attachment ? ($row->object_key ?? null) : null;
            }, 3);
        } catch (Throwable $error) {
            if ($attachment) {
                PrivateUploads::disk()->delete($attachment['object_key']);
            }

            throw $error;
        }
        if ($previousKey) {
            PrivateUploads::disk()->delete($previousKey);
        }

        return $this->show($request, $id);
    }

    /** Mark the on-screen questions of one exercise. */
    public function answer(Request $request, int $id, int $number): array
    {
        $access = new WorkspaceAccess($request->user());
        $access->requireRole('student');
        $tute = $this->tutes($access)->find($id) ?? abort(404);
        abort_unless($number >= 1 && $number <= $tute->exercise_count, 404);
        $data = $request->validate(['answers' => 'required|array|max:100']);
        TuteQuestions::submit($id, $number, $access->user->id, $data['answers']);

        return $this->show($request, $id);
    }

    public function classProgress(Request $request, int $id): array
    {
        $access = new WorkspaceAccess($request->user());
        $access->requireRole('teacher');
        $tute = $this->details($access)->where('lesson_worksheets.id', $id)->first() ?? abort(404);
        $data = $request->validate(['studentId' => 'nullable|integer|min:1']);
        $studentId = $data['studentId'] ?? null;
        $completed = $this->submissions($id)->selectRaw('count(*)')->whereColumn('student_id', 'users.id');
        $students = $this->classStudents($access, $tute)
            ->select(['users.id', 'users.name'])
            ->selectSub($completed, 'completed_exercises')
            ->orderBy('users.name')->orderBy('users.id')->get();
        $present = fn ($student) => [
            'id' => $student->id,
            'name' => $student->name,
            ...$this->progress($student->completed_exercises, $tute->exercise_count),
        ];

        $result = ['tute' => $this->presentTute($tute), 'students' => $students->map($present)];
        if ($studentId) {
            $student = $students->firstWhere('id', $studentId) ?? abort(404);
            $work = $this->studentDetail($tute, $student->id);
            $result['student'] = [
                'id' => $student->id,
                'name' => $student->name,
                'completedExercises' => $work['tute']['completedExercises'],
                'percent' => $work['tute']['percent'],
                'exercises' => $work['exercises'],
            ];
        }

        return $result;
    }

    public function attachment(Request $request, int $id, int $submission): Response
    {
        $access = new WorkspaceAccess($request->user());
        $access->requireRole('student', 'teacher', 'parent');
        $query = $this->submissions($id)->whereNotNull('object_key');
        $tute = $access->user->role === 'parent' ? null : ($this->tutes($access)->find($id) ?? abort(404));
        if (! $tute) {
            $query->whereIn('student_id', $access->children()->select('users.id'));
        } elseif ($access->user->role === 'student') {
            $query->where('student_id', $access->user->id);
        } else {
            $query->whereIn('student_id', $this->classStudents($access, $tute)->select('users.id'));
        }
        $row = $query->find($submission) ?? abort(404);
        $disk = PrivateUploads::disk();
        abort_unless($disk->exists($row->object_key), 404);

        return $disk->download($row->object_key, $row->file_name, [
            'Content-Type' => $row->file_mime,
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    /** Students the tute is for: its class, or (a grade-wide tute) every class of that grade this teacher has. */
    private function classStudents(WorkspaceAccess $access, object $tute): Builder
    {
        if ($tute->class_id === null) {
            return $access->gradeStudents((int) $tute->grade);
        }

        return $access->tenantQuery('users')->where('role', 'student')->where('status', 'active')
            ->whereIn('users.id', DB::table('class_members')->where('class_id', $tute->class_id)->select('user_id'));
    }

    private function tutes(WorkspaceAccess $access): Builder
    {
        return $access->lessonWorksheets()->where('lesson_worksheets.kind', 'tute')
            ->whereBetween('lesson_worksheets.exercise_count', [1, 50]);
    }

    private function details(WorkspaceAccess $access): Builder
    {
        return $this->tutes($access)->leftJoin('classes', 'classes.id', '=', 'lesson_worksheets.class_id')
            ->join('topics', 'topics.id', '=', 'lesson_worksheets.topic_id')
            ->select(['lesson_worksheets.*', 'classes.name as class_name', 'topics.title as topic_title',
                'topics.subtitle as topic_subtitle', 'topics.title_en as topic_title_en', 'topics.grade']);
    }

    private function submissions(int $tuteId): Builder
    {
        return DB::table('tute_exercise_submissions')->where('worksheet_id', $tuteId);
    }

    private function studentDetail(object $tute, int $studentId): array
    {
        $submissions = $this->submissions($tute->id)->where('student_id', $studentId)->get()
            ->keyBy('exercise_number');
        $questions = TuteQuestions::forTute($tute->id);
        $answers = DB::table('tute_answers')->where('student_id', $studentId)
            ->whereIn('question_id', $questions->flatten(1)->pluck('id'))->get()->keyBy('question_id');
        $exercises = [];
        for ($number = 1; $number <= $tute->exercise_count; $number++) {
            $row = $submissions->get($number);
            $exercises[] = [
                'number' => $number,
                'answer' => $row->answer ?? null,
                'attachment' => ($row->object_key ?? null) ? [
                    'name' => $row->file_name,
                    'url' => "/api/v1/tutes/$tute->id/submissions/$row->id/attachment",
                ] : null,
                'questions' => ($questions->get($number) ?? collect())->map(fn ($question) => TuteQuestions::present($question, $answers->get($question->id)))->values(),
                'score' => isset($row->score) ? (int) $row->score : null,
                'total' => isset($row->total) ? (int) $row->total : null,
                'submittedAt' => $row ? Carbon::parse($row->created_at, 'UTC')->toIso8601String() : null,
                'updatedAt' => $row ? Carbon::parse($row->updated_at, 'UTC')->toIso8601String() : null,
            ];
        }

        return [
            'tute' => [...$this->presentTute($tute), ...$this->progress($submissions->count(), $tute->exercise_count)],
            'exercises' => $exercises,
        ];
    }

    private function progress(int $completed, int $total): array
    {
        return ['completedExercises' => $completed, 'percent' => (int) round(100 * $completed / $total)];
    }

    private function presentTute(object $tute): array
    {
        return [
            'id' => $tute->id,
            'title' => $tute->title,
            'titleEn' => $tute->title_en,
            'instructions' => $tute->instructions,
            'instructionsEn' => $tute->instructions_en,
            'kind' => $tute->kind,
            'topicId' => $tute->topic_id,
            'topicTitle' => $tute->topic_title,
            'topicTitleEn' => $tute->topic_title_en,
            'topicSubtitle' => $tute->topic_subtitle,
            'classId' => $tute->class_id,
            'className' => $tute->class_name,
            'grade' => $tute->grade,
            'fileUrl' => "/api/v1/lesson-worksheets/$tute->id/file",
            'exerciseCount' => $tute->exercise_count,
        ];
    }

    private function storeAttachment(UploadedFile $file, int $institution): array
    {
        $mime = $file->getMimeType();
        [$kind, $extension] = match ($mime) {
            'application/pdf' => ['pdf', 'pdf'],
            'image/jpeg' => ['photo', 'jpg'],
            'image/png' => ['photo', 'png'],
            default => throw ValidationException::withMessages(['file' => ['Choose a PDF, JPEG, or PNG file.']]),
        };
        PrivateUploads::inspect($file, $kind);
        $original = pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME);
        $name = trim(str_replace(['/', '\\'], '_', preg_replace('/[[:cntrl:]]/u', '', $original) ?? ''), ' .');
        $key = $file->store('tute-submissions/'.$institution, ['disk' => config('learning.upload_disk'), 'visibility' => 'private']);
        abort_unless($key, 503, 'Attachment storage is temporarily unavailable.');

        return [
            'object_key' => $key,
            'file_name' => mb_substr($name ?: 'attachment', 0, 150).'.'.$extension,
            'file_mime' => $mime,
        ];
    }
}
