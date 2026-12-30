<?php

namespace App\Http\Controllers;

use App\Domain\AnswerMarker;
use App\Domain\Grades;
use App\Domain\LessonProgress;
use App\Domain\Notifications;
use App\Domain\PrivateUploads;
use App\Domain\Submissions;
use App\Domain\WorkspaceAccess;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rules\File;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;

/**
 * Lesson-centred teaching: the question bank (grade → lesson → MCQ or short question), lesson practice,
 * lesson assignments with a guide PDF and student submissions, and lesson-by-lesson student progress.
 */
class LessonHubController
{
    /* ---------------------------------------------------------------- question bank (teacher) */

    public function questions(Request $request): array
    {
        $access = new WorkspaceAccess($request->user());
        $access->requireRole('teacher');
        $data = $request->validate([
            'grade' => 'nullable|'.Grades::rule(), 'topicId' => 'nullable|integer|min:1',
            'type' => 'nullable|in:choice,text,number', 'source' => 'nullable|in:teacher,textbook,mine',
            'q' => 'nullable|string|max:100', 'page' => 'nullable|integer|min:1|max:500',
        ]);
        $query = $access->tenantQuery('questions')->join('topics', 'topics.id', '=', 'questions.topic_id')
            ->where(fn ($items) => $items->where('questions.author_id', $access->user->id)->orWhere('questions.status', 'approved'))
            ->whereIn('questions.topic_id', $access->topics()->select('topics.id'));
        if ($data['grade'] ?? null) {
            $query->where('topics.grade', $data['grade']);
        }
        if ($data['topicId'] ?? null) {
            $query->where('questions.topic_id', $data['topicId']);
        }
        if ($data['type'] ?? null) {
            $query->where('questions.type', $data['type']);
        }
        match ($data['source'] ?? null) {
            'mine' => $query->where('questions.author_id', $access->user->id),
            'teacher' => $query->where(fn ($items) => $items->whereNull('questions.provenance')
                ->orWhereNull('questions.provenance->source')->orWhere('questions.provenance->source', '!=', 'curriculum_import')),
            'textbook' => $query->where('questions.provenance->source', 'curriculum_import'),
            default => null,
        };
        if ($search = trim($data['q'] ?? '')) {
            $query->where(fn ($items) => $items->where('questions.prompt', 'like', "%$search%")->orWhere('questions.prompt_en', 'like', "%$search%"));
        }
        $perPage = 25;
        $page = $data['page'] ?? 1;
        $total = (clone $query)->count();
        $rows = $query->orderByDesc('questions.id')->forPage($page, $perPage)
            ->get(['questions.*', 'topics.grade', 'topics.title as topic_title', 'topics.chapter as topic_chapter']);

        return [
            'questions' => $rows->map(fn ($row) => self::question($row, $access->user->id)),
            'total' => $total, 'page' => $page, 'perPage' => $perPage,
        ];
    }

    public function storeQuestion(Request $request): array
    {
        $access = new WorkspaceAccess($request->user());
        $access->requireRole('teacher');
        $data = $this->validateQuestion($request);
        $topic = $access->topics()->where('grade', $data['grade'])->find($data['topicId']) ?? abort(404);

        return DB::transaction(function () use ($access, $data, $topic) {
            $id = DB::table('questions')->insertGetId([
                'institution_id' => $access->user->institution_id, 'topic_id' => $topic->id, 'author_id' => $access->user->id,
                ...$this->questionColumns($data), 'status' => 'approved',
                'provenance' => json_encode(['source' => 'teacher']),
            ]);
            $access->audit('question.created', 'question:'.$id);

            return self::question($this->questionRow($access, $id), $access->user->id);
        });
    }

    public function updateQuestion(Request $request, int $id): array
    {
        $access = new WorkspaceAccess($request->user());
        $access->requireRole('teacher');
        $current = $this->questionRow($access, $id);
        $data = $this->validateQuestion($request);
        $topic = $access->topics()->where('grade', $data['grade'])->find($data['topicId']) ?? abort(404);

        return DB::transaction(function () use ($access, $id, $data, $topic, $current) {
            DB::table('questions')->where('id', $id)->update([
                'topic_id' => $topic->id, ...$this->questionColumns($data),
                // A teacher's own draft becomes usable when saved from the bank.
                'status' => $current->status === 'draft' && (int) $current->author_id === $access->user->id ? 'approved' : $current->status,
            ]);
            $access->audit('question.updated', 'question:'.$id);

            return self::question($this->questionRow($access, $id), $access->user->id);
        });
    }

    public function deleteQuestion(Request $request, int $id): array
    {
        $access = new WorkspaceAccess($request->user());
        $access->requireRole('teacher');
        $question = $this->questionRow($access, $id);
        abort_unless((int) $question->author_id === $access->user->id, 403, 'You can delete only questions you wrote.');
        $used = DB::table('assignment_questions')->where('question_id', $id)->exists()
            || DB::table('game_level_questions')->where('question_id', $id)->exists();
        DB::transaction(function () use ($access, $id, $used) {
            // Questions already used in an assignment or game level are archived so past answers keep their meaning.
            $used ? DB::table('questions')->where('id', $id)->update(['status' => 'archived'])
                : DB::table('questions')->where('id', $id)->delete();
            $access->audit($used ? 'question.archived' : 'question.deleted', 'question:'.$id);
        });

        return ['deleted' => $id, 'archived' => $used];
    }

    private function validateQuestion(Request $request): array
    {
        $data = $request->validate([
            'grade' => 'required|'.Grades::rule(), 'topicId' => 'required|integer|min:1',
            'type' => 'required|in:choice,text,number', 'prompt' => 'required|string|max:1800',
            'options' => 'array|max:8', 'options.*' => 'required|string|distinct|max:300',
            'answer' => 'required|string|max:1500', 'explanation' => 'nullable|string|max:2500',
            'marks' => 'required|integer|between:1,50',
        ]);
        $options = $data['type'] === 'choice' ? array_values($data['options'] ?? []) : [];
        if ($data['type'] === 'choice' && (count($options) < 2 || ! in_array($data['answer'], $options, true))) {
            throw ValidationException::withMessages(['options' => ['Enter at least two choices and mark one as the answer.']]);
        }

        return [...$data, 'options' => $options];
    }

    private function questionColumns(array $data): array
    {
        return [
            'prompt' => $data['prompt'], 'type' => $data['type'],
            'options' => json_encode($data['options'], JSON_UNESCAPED_UNICODE),
            'answer' => $data['answer'], 'explanation' => $data['explanation'] ?? null, 'marks' => $data['marks'],
        ];
    }

    private function questionRow(WorkspaceAccess $access, int $id): object
    {
        return $access->tenantQuery('questions')->join('topics', 'topics.id', '=', 'questions.topic_id')
            ->where(fn ($items) => $items->where('questions.author_id', $access->user->id)->orWhere('questions.status', 'approved'))
            ->whereIn('questions.topic_id', $access->topics()->select('topics.id'))
            ->where('questions.id', $id)->first(['questions.*', 'topics.grade', 'topics.title as topic_title', 'topics.chapter as topic_chapter']) ?? abort(404);
    }

    private static function question(object $row, int $userId): array
    {
        $provenance = json_decode($row->provenance ?? 'null', true) ?: [];

        return [
            'id' => $row->id, 'grade' => (int) $row->grade, 'topicId' => $row->topic_id, 'topicTitle' => $row->topic_title,
            'chapter' => $row->topic_chapter, 'type' => $row->type, 'prompt' => $row->prompt, 'promptEn' => $row->prompt_en ?? null,
            'options' => json_decode($row->options ?: '[]', true), 'answer' => $row->answer, 'explanation' => $row->explanation,
            'marks' => (int) $row->marks, 'status' => $row->status,
            'source' => ($provenance['source'] ?? null) === 'curriculum_import' ? 'textbook' : 'teacher',
            'mine' => (int) $row->author_id === $userId,
        ];
    }

    /* ---------------------------------------------------------------- practice (student) */

    /** One lesson's practice set: teacher questions first, then textbook questions. No answers are sent. */
    public function practiceLesson(Request $request, int $topicId): array
    {
        $access = new WorkspaceAccess($request->user());
        $access->requireRole('student');
        $topic = $access->topics()->find($topicId) ?? abort(404);
        $answers = DB::table('practice_answers')->where('student_id', $access->user->id)->where('topic_id', $topic->id)
            ->orderBy('id')->get()->groupBy('question_id');
        $questions = LessonProgress::practiceQuestions($access->user->institution_id, $topic->id)->get();

        return [
            'topic' => ['id' => $topic->id, 'title' => $topic->title, 'titleEn' => $topic->title_en ?? null, 'chapter' => $topic->chapter],
            'questions' => $questions->map(function ($question) use ($answers) {
                $provenance = json_decode($question->provenance ?? 'null', true) ?: [];
                $mine = $answers->get($question->id);

                return [
                    'id' => $question->id, 'type' => $question->type, 'prompt' => $question->prompt, 'promptEn' => $question->prompt_en,
                    'options' => json_decode($question->options ?: '[]', true), 'optionsEn' => json_decode($question->options_en ?? 'null', true),
                    'marks' => (int) $question->marks,
                    'source' => ($provenance['source'] ?? null) === 'curriculum_import' ? 'textbook' : 'teacher',
                    'attempted' => $mine !== null, 'firstCorrect' => $mine ? (bool) $mine->first()->correct : null,
                ];
            })->values(),
        ];
    }

    /** Check one practice answer. Choice answers are sent as the option index. The first answer counts for progress. */
    public function practiceAnswer(Request $request, int $id): array
    {
        $access = new WorkspaceAccess($request->user());
        $access->requireRole('student');
        $data = $request->validate(['answer' => 'required|string|max:1500']);
        $question = LessonProgress::practiceQuestions($access->user->institution_id)
            ->whereIn('questions.topic_id', $access->topics()->select('topics.id'))->where('questions.id', $id)->first() ?? abort(404);
        $answer = trim($data['answer']);
        if ($question->type === 'choice') {
            $options = json_decode($question->options ?: '[]', true);
            abort_unless(ctype_digit($answer) && isset($options[(int) $answer]), 422, 'Choose one of the options.');
            $answer = $options[(int) $answer];
        }
        $correct = AnswerMarker::evaluate(['type' => $question->type, 'answer' => $question->answer], $answer);
        if ($correct === null) {
            // Short written answers: accept an exact match ignoring case and spacing; otherwise show the model answer.
            $normal = fn (string $value) => mb_strtolower(preg_replace('/\s+/u', ' ', trim($value)));
            $correct = $normal($answer) === $normal($question->answer);
        }
        DB::table('practice_answers')->insert([
            'student_id' => $access->user->id, 'question_id' => $question->id, 'topic_id' => $question->topic_id,
            'answer' => mb_substr($answer, 0, 1500), 'correct' => $correct, 'created_at' => now(),
        ]);

        return [
            'correct' => $correct, 'answer' => $question->answer,
            'answerEn' => $question->type === 'choice' && $question->options_en
                ? (json_decode($question->options_en, true)[array_search($question->answer, json_decode($question->options, true), true)] ?? null) : null,
            'explanation' => $question->explanation, 'explanationEn' => $question->explanation_en,
        ];
    }

    /* ---------------------------------------------------------------- lesson assignments */

    public function assignments(Request $request): array
    {
        $access = new WorkspaceAccess($request->user());
        $access->requireRole('teacher', 'student');
        $student = $access->user->role === 'student';
        $rows = $access->lessonAssignments()->join('topics', 'topics.id', '=', 'lesson_assignments.topic_id')
            ->orderBy('lesson_assignments.due_date')->orderByDesc('lesson_assignments.id')
            ->get(['lesson_assignments.*', 'topics.title as topic_title', 'topics.title_en as topic_title_en', 'topics.chapter as topic_chapter']);
        $submissions = DB::table('lesson_assignment_submissions')->whereIn('assignment_id', $rows->pluck('id'));
        if ($student) {
            $own = $submissions->where('student_id', $access->user->id)->get()->keyBy('assignment_id');

            return ['assignments' => $rows->map(fn ($row) => [...self::assignment($row), 'submission' => self::submission($own->get($row->id))])];
        }
        $counts = $submissions->get()->groupBy('assignment_id');
        $classSizes = [];
        foreach ($rows->pluck('grade')->unique() as $grade) {
            $classSizes[$grade] = $access->gradeStudents((int) $grade)->count();
        }

        return ['assignments' => $rows->map(fn ($row) => [
            ...self::assignment($row),
            'students' => $classSizes[$row->grade] ?? 0,
            'submitted' => $counts->get($row->id, collect())->count(),
            'reviewed' => $counts->get($row->id, collect())->whereNotNull('reviewed_at')->count(),
        ])];
    }

    public function storeAssignment(Request $request): array
    {
        $access = new WorkspaceAccess($request->user());
        $access->requireRole('teacher');
        $data = $this->validateAssignment($request, true);
        abort_unless($access->classes()->where('grade', $data['grade'])->exists(), 404);
        $topic = $access->topics()->where('grade', $data['grade'])->find($data['topicId']) ?? abort(404);
        [$key, $name] = $this->storeGuide($request->file('guide'), $access->user->institution_id);
        try {
            $id = DB::transaction(function () use ($access, $data, $topic, $key, $name) {
                $id = DB::table('lesson_assignments')->insertGetId([
                    'institution_id' => $access->user->institution_id, 'grade' => $data['grade'], 'topic_id' => $topic->id,
                    'author_id' => $access->user->id, 'title' => $data['title'], 'details' => $data['details'] ?? null,
                    'total_marks' => $data['totalMarks'] ?? null, 'due_date' => $data['dueDate'],
                    'guide_key' => $key, 'guide_name' => $name, 'created_at' => now(), 'updated_at' => now(),
                ]);
                $access->audit('lesson_assignment.created', 'lesson_assignment:'.$id);
                Notifications::send($access->gradeStudents((int) $data['grade'])->pluck('users.id')->all(), "lesson_assignment:$id",
                    'නව පැවරුමක් · New assignment', $data['title'].' · '.$data['dueDate'], "/topics/{$topic->id}");

                return $id;
            });
        } catch (\Throwable $error) {
            if ($key) {
                PrivateUploads::disk()->delete($key);
            }
            throw $error;
        }

        return $this->assignmentPayload($access, $id);
    }

    /** Edit an assignment (sent as multipart POST so a new guide PDF can be attached). */
    public function updateAssignment(Request $request, int $id): array
    {
        $access = new WorkspaceAccess($request->user());
        $access->requireRole('teacher');
        $current = $access->lessonAssignments()->find($id) ?? abort(404);
        $data = $this->validateAssignment($request, false);
        $topic = $access->topics()->where('grade', $current->grade)->find($data['topicId']) ?? abort(404);
        [$key, $name] = $this->storeGuide($request->file('guide'), $access->user->institution_id);
        DB::transaction(function () use ($access, $id, $data, $topic, $key, $name) {
            DB::table('lesson_assignments')->where('id', $id)->update([
                'topic_id' => $topic->id, 'title' => $data['title'], 'details' => $data['details'] ?? null,
                'total_marks' => $data['totalMarks'] ?? null, 'due_date' => $data['dueDate'], 'updated_at' => now(),
                ...($key ? ['guide_key' => $key, 'guide_name' => $name] : []),
                ...(($data['removeGuide'] ?? false) && ! $key ? ['guide_key' => null, 'guide_name' => null] : []),
            ]);
            $access->audit('lesson_assignment.updated', 'lesson_assignment:'.$id);
        });
        if ($current->guide_key && ($key || ($data['removeGuide'] ?? false))) {
            PrivateUploads::disk()->delete($current->guide_key);
        }

        return $this->assignmentPayload($access, $id);
    }

    public function deleteAssignment(Request $request, int $id): array
    {
        $access = new WorkspaceAccess($request->user());
        $access->requireRole('teacher');
        $assignment = $access->lessonAssignments()->find($id) ?? abort(404);
        if (DB::table('lesson_assignment_submissions')->where('assignment_id', $id)->exists()) {
            throw ValidationException::withMessages(['assignment' => ['Students have already submitted work, so this assignment cannot be deleted.']]);
        }
        DB::transaction(function () use ($access, $id) {
            DB::table('lesson_assignments')->where('id', $id)->delete();
            $access->audit('lesson_assignment.deleted', 'lesson_assignment:'.$id);
        });
        if ($assignment->guide_key) {
            PrivateUploads::disk()->delete($assignment->guide_key);
        }

        return ['deleted' => $id];
    }

    public function guide(Request $request, int $id): Response
    {
        $access = new WorkspaceAccess($request->user());
        $access->requireRole('teacher', 'student');
        $assignment = $access->lessonAssignments()->find($id) ?? abort(404);
        abort_unless($assignment->guide_key && PrivateUploads::disk()->exists($assignment->guide_key), 404);

        return PrivateUploads::disk()->response($assignment->guide_key, $assignment->guide_name ?: 'assignment.pdf', [
            'Content-Type' => 'application/pdf', 'X-Content-Type-Options' => 'nosniff', 'Cache-Control' => 'private, no-store',
        ]);
    }

    /** Teacher: every student of the grade with their submission (or none yet). */
    public function submissions(Request $request, int $id): array
    {
        $access = new WorkspaceAccess($request->user());
        $access->requireRole('teacher');
        $assignment = $access->lessonAssignments()->join('topics', 'topics.id', '=', 'lesson_assignments.topic_id')
            ->where('lesson_assignments.id', $id)
            ->first(['lesson_assignments.*', 'topics.title as topic_title', 'topics.title_en as topic_title_en', 'topics.chapter as topic_chapter']) ?? abort(404);
        $submitted = DB::table('lesson_assignment_submissions')->where('assignment_id', $id)->get()->keyBy('student_id');
        $students = $access->gradeStudents((int) $assignment->grade)->orderBy('users.name')->get(['users.id', 'users.name', 'users.email']);

        return [
            'assignment' => self::assignment($assignment),
            'students' => $students->map(fn ($student) => [
                'id' => $student->id, 'name' => $student->name, 'email' => $student->email,
                'submission' => self::submission($submitted->get($student->id)),
            ]),
        ];
    }

    /** Student hands in (or, until it is reviewed, replaces) their work: a note and/or a PDF or photo. */
    public function submit(Request $request, int $id): array
    {
        $access = new WorkspaceAccess($request->user());
        $access->requireRole('student');
        $assignment = $access->lessonAssignments()->find($id) ?? abort(404);
        $data = $request->validate([
            'note' => 'nullable|string|max:3000',
            'file' => ['nullable', File::types(['pdf', 'jpg', 'jpeg', 'png'])->max(20 * 1024)],
        ]);
        abort_if(blank($data['note'] ?? null) && ! $request->hasFile('file'), 422, 'Write a note or attach your work.');
        $existing = DB::table('lesson_assignment_submissions')->where('assignment_id', $id)->where('student_id', $access->user->id)->first();
        abort_if($existing?->reviewed_at, 409, 'Your teacher has already reviewed this work.');
        $stored = null;
        if ($file = $request->file('file')) {
            $kind = $file->getMimeType() === 'application/pdf' ? 'pdf' : 'photo';
            PrivateUploads::inspect($file, $kind);
            $key = $file->store('lesson-assignment-submissions/'.$access->user->institution_id, config('learning.upload_disk'));
            abort_unless($key, 503);
            $stored = ['object_key' => $key, 'file_name' => mb_substr($file->getClientOriginalName(), 0, 180), 'file_mime' => $file->getMimeType()];
        }
        DB::transaction(function () use ($access, $id, $data, $stored, $existing) {
            DB::table('lesson_assignment_submissions')->updateOrInsert(
                ['assignment_id' => $id, 'student_id' => $access->user->id],
                ['note' => $data['note'] ?? null, 'submitted_at' => now(), ...($stored ?? ($existing ? [] : ['object_key' => null]))],
            );
            $access->audit('lesson_assignment.submitted', 'lesson_assignment:'.$id);
        });
        if ($stored && $existing?->object_key) {
            PrivateUploads::disk()->delete($existing->object_key);
        }

        return ['submission' => self::submission(DB::table('lesson_assignment_submissions')->where('assignment_id', $id)
            ->where('student_id', $access->user->id)->first())];
    }

    public function submissionFile(Request $request, int $id): Response
    {
        $access = new WorkspaceAccess($request->user());
        $access->requireRole('teacher', 'student', 'parent');
        $submissions = DB::table('lesson_assignment_submissions');
        $submission = match ($access->user->role) {
            'parent' => $submissions->whereIn('student_id', $access->children()->select('users.id')),
            'student' => $submissions->where('student_id', $access->user->id)
                ->whereIn('assignment_id', $access->lessonAssignments()->select('lesson_assignments.id')),
            default => $submissions->whereIn('student_id', $access->students()->select('users.id'))
                ->whereIn('assignment_id', $access->lessonAssignments()->select('lesson_assignments.id')),
        };
        $submission = $submission->find($id) ?? abort(404);
        abort_unless($submission->object_key && PrivateUploads::disk()->exists($submission->object_key), 404);

        return PrivateUploads::disk()->response($submission->object_key, $submission->file_name ?: 'submission', [
            'Content-Type' => $submission->file_mime, 'X-Content-Type-Options' => 'nosniff', 'Cache-Control' => 'private, no-store',
        ]);
    }

    public function reviewSubmission(Request $request, int $id): array
    {
        $access = new WorkspaceAccess($request->user());
        $access->requireRole('teacher');
        $submission = DB::table('lesson_assignment_submissions')
            ->whereIn('assignment_id', $access->lessonAssignments()->select('lesson_assignments.id'))->find($id) ?? abort(404);
        $assignment = DB::table('lesson_assignments')->find($submission->assignment_id);
        $data = $request->validate([
            'score' => 'nullable|numeric|min:0|max:'.($assignment->total_marks ?? 100),
            'feedback' => 'required|string|max:3000',
        ]);
        DB::transaction(function () use ($access, $id, $data, $submission, $assignment) {
            DB::table('lesson_assignment_submissions')->where('id', $id)->update([
                'score' => $data['score'] ?? null, 'feedback' => $data['feedback'],
                'reviewed_by' => $access->user->id, 'reviewed_at' => now(),
            ]);
            $access->audit('lesson_assignment.reviewed', 'lesson_assignment_submission:'.$id);
            Notifications::send([(int) $submission->student_id], "lesson_assignment_review:$id:".now()->timestamp,
                'පැවරුම සමාලෝචනය කළා · Assignment reviewed', $assignment->title, "/topics/{$assignment->topic_id}");
        });

        return ['submission' => self::submission(DB::table('lesson_assignment_submissions')->find($id))];
    }

    private function validateAssignment(Request $request, bool $creating): array
    {
        return $request->validate([
            ...($creating ? ['grade' => 'required|'.Grades::rule()] : []),
            'topicId' => 'required|integer|min:1', 'title' => 'required|string|max:180',
            'details' => 'nullable|string|max:3000', 'totalMarks' => 'nullable|integer|between:1,500',
            'dueDate' => 'required|date_format:Y-m-d', 'removeGuide' => 'sometimes|boolean',
            'guide' => ['nullable', File::types(['pdf'])->max(20 * 1024)],
        ]);
    }

    /** @return array{0: ?string, 1: ?string} */
    private function storeGuide(?UploadedFile $file, int $institution): array
    {
        if (! $file) {
            return [null, null];
        }
        PrivateUploads::inspect($file, 'pdf');
        $key = $file->store('lesson-assignments/'.$institution, config('learning.upload_disk'));
        abort_unless($key, 503);

        return [$key, mb_substr($file->getClientOriginalName(), 0, 180)];
    }

    private function assignmentPayload(WorkspaceAccess $access, int $id): array
    {
        return self::assignment($access->lessonAssignments()->join('topics', 'topics.id', '=', 'lesson_assignments.topic_id')
            ->where('lesson_assignments.id', $id)
            ->first(['lesson_assignments.*', 'topics.title as topic_title', 'topics.title_en as topic_title_en', 'topics.chapter as topic_chapter']));
    }

    private static function assignment(object $row): array
    {
        return [
            'id' => $row->id, 'grade' => (int) $row->grade, 'topicId' => $row->topic_id, 'topicTitle' => $row->topic_title,
            'topicTitleEn' => $row->topic_title_en ?? null, 'chapter' => $row->topic_chapter ?? null,
            'title' => $row->title, 'details' => $row->details, 'totalMarks' => $row->total_marks === null ? null : (int) $row->total_marks,
            'dueDate' => $row->due_date, 'overdue' => $row->due_date < now('Asia/Colombo')->toDateString(),
            'guideUrl' => $row->guide_key ? "/api/v1/lesson-assignments/$row->id/guide" : null, 'guideName' => $row->guide_name,
            'createdAt' => $row->created_at,
        ];
    }

    private static function submission(?object $row): ?array
    {
        if (! $row) {
            return null;
        }
        $due = DB::table('lesson_assignments')->where('id', $row->assignment_id)->value('due_date');

        return [
            'id' => $row->id, 'note' => $row->note, 'submittedAt' => $row->submitted_at,
            'late' => $due && Submissions::day((string) $row->submitted_at) > $due,
            'fileUrl' => $row->object_key ? "/api/v1/lesson-assignment-submissions/$row->id/file" : null, 'fileName' => $row->file_name,
            'score' => $row->score === null ? null : (float) $row->score, 'feedback' => $row->feedback,
            'reviewedAt' => $row->reviewed_at, 'status' => $row->reviewed_at ? 'reviewed' : 'submitted',
        ];
    }

    /** Teacher: every submission for this teacher's grades, newest first, for the review table. */
    public function reviewQueue(Request $request): array
    {
        $access = new WorkspaceAccess($request->user());
        $access->requireRole('teacher');
        $rows = DB::table('lesson_assignment_submissions')
            ->join('lesson_assignments', 'lesson_assignments.id', '=', 'lesson_assignment_submissions.assignment_id')
            ->join('topics', 'topics.id', '=', 'lesson_assignments.topic_id')
            ->join('users', 'users.id', '=', 'lesson_assignment_submissions.student_id')
            ->whereIn('lesson_assignments.id', $access->lessonAssignments()->select('lesson_assignments.id'))
            ->whereIn('users.id', $access->students()->select('users.id'))
            ->orderByRaw('lesson_assignment_submissions.reviewed_at is not null')->orderByDesc('lesson_assignment_submissions.submitted_at')
            ->limit(300)
            ->get(['lesson_assignment_submissions.*', 'users.name as student_name', 'lesson_assignments.title', 'lesson_assignments.grade',
                'lesson_assignments.total_marks', 'lesson_assignments.topic_id', 'topics.title as topic_title', 'topics.title_en as topic_title_en']);

        return ['submissions' => $rows->map(fn ($row) => [
            ...self::submission($row), 'studentId' => $row->student_id, 'studentName' => $row->student_name,
            'assignmentId' => $row->assignment_id, 'assignmentTitle' => $row->title, 'grade' => (int) $row->grade,
            'totalMarks' => $row->total_marks === null ? null : (int) $row->total_marks, 'topicId' => $row->topic_id,
            'topicTitle' => $row->topic_title, 'topicTitleEn' => $row->topic_title_en,
        ])];
    }

    /** Student: every tute/PDF and assignment of their grade, for "My tutes" (grouped by lesson on the client). */
    public function materials(Request $request): array
    {
        $access = new WorkspaceAccess($request->user());
        $access->requireRole('student');
        $completed = DB::table('tute_exercise_submissions')->whereColumn('worksheet_id', 'lesson_worksheets.id')
            ->where('student_id', $access->user->id)->selectRaw('count(*)');
        $worksheets = $access->lessonWorksheets()->join('topics', 'topics.id', '=', 'lesson_worksheets.topic_id')
            ->select(['lesson_worksheets.id', 'lesson_worksheets.title', 'lesson_worksheets.kind', 'lesson_worksheets.instructions',
                'lesson_worksheets.exercise_count', 'lesson_worksheets.topic_id', 'lesson_worksheets.created_at'])
            ->selectSub($completed, 'completed_exercises')->orderByDesc('lesson_worksheets.id')->get();

        return [
            'worksheets' => $worksheets->map(fn ($row) => [
                'id' => $row->id, 'title' => $row->title, 'kind' => $row->kind, 'instructions' => $row->instructions,
                'exerciseCount' => $row->exercise_count === null ? null : (int) $row->exercise_count,
                'completedExercises' => (int) $row->completed_exercises, 'topicId' => $row->topic_id, 'createdAt' => $row->created_at,
                'fileUrl' => "/api/v1/lesson-worksheets/$row->id/file",
            ]),
            'assignments' => $this->assignments($request)['assignments'],
        ];
    }

    /* ---------------------------------------------------------------- student lessons and progress */

    public function studentLessons(Request $request): array
    {
        $access = new WorkspaceAccess($request->user());
        $access->requireRole('student');

        return ['lessons' => LessonProgress::forStudent($access)];
    }

    public function studentLesson(Request $request, int $id): array
    {
        $access = new WorkspaceAccess($request->user());
        $access->requireRole('student');
        $access->topics()->find($id) ?? abort(404);
        $lesson = collect(LessonProgress::forStudent($access))->firstWhere('id', $id) ?? abort(404);
        $assignments = collect($this->assignments($request)['assignments'])->where('topicId', $id)->values();

        return ['lesson' => $lesson, 'assignments' => $assignments];
    }

    public function studentProgress(Request $request): array
    {
        $access = new WorkspaceAccess($request->user());
        $access->requireRole('student');

        return LessonProgress::report($access);
    }
}
