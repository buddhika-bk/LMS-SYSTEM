<?php

namespace App\Http\Controllers;

use App\Domain\AiGateway;
use App\Domain\Notifications;
use App\Domain\WorkspaceAccess;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class AssessmentsController
{
    public function createQuestion(Request $request): array
    {
        $access = new WorkspaceAccess($request->user());
        $access->requireRole('teacher');
        $data = $request->validate([
            'topicId' => 'required|integer|min:1', 'prompt' => 'required|string|max:1800',
            'type' => 'required|in:choice,number,text', 'options' => 'array|max:8',
            'options.*' => 'required|string|distinct|max:300',
            'answer' => 'required|string|max:1500', 'explanation' => 'nullable|string|max:2500',
            'marks' => 'required|integer|between:1,50',
        ]);
        $topic = $access->topics()->find($data['topicId']) ?? abort(404);
        $options = $data['type'] === 'choice' ? array_values($data['options'] ?? []) : [];
        if ($data['type'] === 'choice' && (count($options) < 2 || ! in_array($data['answer'], $options, true))) {
            throw ValidationException::withMessages(['options' => ['Enter at least two choices and select one as the answer.']]);
        }

        return DB::transaction(function () use ($access, $data, $topic, $options) {
            $id = DB::table('questions')->insertGetId([
                'institution_id' => $access->user->institution_id, 'topic_id' => $topic->id,
                'author_id' => $access->user->id, 'prompt' => $data['prompt'], 'type' => $data['type'],
                'options' => json_encode($options, JSON_UNESCAPED_UNICODE),
                'answer' => $data['answer'], 'explanation' => $data['explanation'] ?? null,
                'marks' => $data['marks'], 'status' => 'draft',
            ]);
            $access->audit('question.created', 'question:'.$id);

            return ['id' => $id];
        });
    }

    public function draftQuestions(Request $request, AiGateway $ai): array
    {
        $access = new WorkspaceAccess($request->user());
        $access->requireRole('teacher');
        $data = $request->validate(['topicId' => 'required|integer|min:1', 'limit' => 'nullable|integer|between:1,5']);
        $topic = $access->topics()->find($data['topicId']) ?? abort(404);
        $chunks = $ai->chunks($access, $topic->id);
        if ($chunks->isEmpty()) {
            return ['questions' => [], 'status' => 'no_drafts'];
        }
        $result = $ai->json('/questions/draft', [
            'chunks' => $chunks->values()->all(), 'language' => $topic->language === 'en' ? 'en' : 'si',
            'limit' => $data['limit'] ?? 3,
            'existingPrompts' => $access->tenantQuery('questions')->where('topic_id', $topic->id)
                ->where(fn ($query) => $query->where('author_id', $access->user->id)->orWhere('status', 'approved'))
                ->limit(50)->pluck('prompt')->map(fn ($prompt) => mb_substr($prompt, 0, 500))->all(),
        ]);
        $questions = validator($result, [
            'questions' => 'present|array|max:5', 'modelVersion' => 'required|string|max:255',
            'questions.*.prompt' => 'required|string|max:1800',
            'questions.*.questionType' => 'required|in:number,text',
            'questions.*.expectedAnswer' => 'required|string|max:1500',
            'questions.*.workedSolution' => 'required|string|max:2500',
            'questions.*.marks' => 'required|integer|between:1,50',
            'questions.*.sourceRefs' => 'required|array|max:8',
        ]);
        abort_if($questions->fails(), 502, 'The drafting service returned invalid content.');
        $ids = DB::transaction(function () use ($access, $result, $topic) {
            return collect($result['questions'])->map(function (array $draft) use ($access, $result, $topic) {
                $id = DB::table('questions')->insertGetId([
                    'institution_id' => $access->user->institution_id, 'topic_id' => $topic->id,
                    'author_id' => $access->user->id, 'prompt' => $draft['prompt'], 'type' => $draft['questionType'],
                    'options' => '[]', 'answer' => $draft['expectedAnswer'], 'explanation' => $draft['workedSolution'],
                    'marks' => $draft['marks'], 'status' => 'draft',
                    'provenance' => json_encode(['sourceRefs' => $draft['sourceRefs'], 'modelVersion' => $result['modelVersion']]),
                ]);
                $access->audit('question.ai_drafted', 'question:'.$id);

                return $id;
            });
        });

        return ['questions' => $ids, 'status' => $ids->isEmpty() ? 'no_drafts' : 'drafts_created'];
    }

    public function approveQuestion(Request $request, int $id): array
    {
        $access = new WorkspaceAccess($request->user());
        $access->requireRole('teacher');
        DB::transaction(function () use ($access, $id) {
            $query = $access->tenantQuery('questions')->where('author_id', $access->user->id)->where('id', $id);
            $question = $query->lockForUpdate()->first() ?? abort(404);
            if ($question->status === 'draft') {
                $query->update(['status' => 'approved']);
                $access->audit('question.approved', 'question:'.$id);
            }
        });

        return ['id' => $id, 'status' => 'approved'];
    }

    public function createAssignment(Request $request): array
    {
        $access = new WorkspaceAccess($request->user());
        $access->requireRole('teacher');
        $data = $request->validate([
            'title' => 'required|string|max:180', 'description' => 'nullable|string|max:1800',
            'classId' => 'required|integer|min:1', 'topicId' => 'required|integer|min:1',
            'questionIds' => 'required|array|min:1|max:50', 'questionIds.*' => 'required|integer|distinct|min:1',
            'dueDate' => 'nullable|date_format:Y-m-d',
        ]);
        $class = $access->classes()->find($data['classId']) ?? abort(404);
        $topic = $access->topics()->where('grade', $class->grade)->find($data['topicId']) ?? abort(404);

        return DB::transaction(function () use ($access, $data, $class, $topic) {
            $items = $access->tenantQuery('questions')->where('topic_id', $topic->id)->where('status', 'approved')
                ->whereIn('id', $data['questionIds'])->get()->keyBy('id');
            if ($items->count() !== count($data['questionIds'])) {
                throw ValidationException::withMessages(['questionIds' => ['Choose only approved questions for this topic.']]);
            }
            $id = DB::table('assignments')->insertGetId([
                'institution_id' => $access->user->institution_id, 'author_id' => $access->user->id,
                'class_id' => $class->id, 'topic_id' => $topic->id, 'title' => $data['title'],
                'description' => $data['description'] ?? null, 'due_date' => $data['dueDate'] ?? null, 'status' => 'draft',
            ]);
            foreach ($data['questionIds'] as $questionId) {
                $this->snapshot($id, $items[$questionId]);
            }
            $access->audit('assessment.created', 'assignment:'.$id);

            return ['id' => $id];
        });
    }

    public function publish(Request $request, int $id): array
    {
        $access = new WorkspaceAccess($request->user());
        $access->requireRole('teacher');
        DB::transaction(function () use ($access, $id) {
            $query = $access->assignments()->where('author_id', $access->user->id)->where('id', $id);
            $assignment = $query->lockForUpdate()->first() ?? abort(404);
            if ($assignment->status === 'draft') {
                abort_if($assignment->due_date && $assignment->due_date < now('Asia/Colombo')->toDateString(),
                    422, 'Choose a future due date before publication.');
                $query->update(['status' => 'published', 'published_at' => now()]);
                $access->audit('assessment.published', 'assignment:'.$id);
                $recipients = Notifications::classUsers($assignment->class_id, $access->user->institution_id, 'student');
                Notifications::send($recipients, 'assignment:'.$id, 'අලුත් පුහුණු පත්‍රයක්',
                    $assignment->title, '/practice');
            }
        });

        return ['id' => $id, 'status' => 'published'];
    }

    private function snapshot(int $assignmentId, object $question): void
    {
        DB::table('assignment_questions')->insert([
            'assignment_id' => $assignmentId, 'question_id' => $question->id,
            'snapshot' => json_encode([
                'prompt' => $question->prompt, 'type' => $question->type,
                'options' => json_decode($question->options, true), 'answer' => $question->answer,
                'explanation' => $question->explanation, 'marks' => $question->marks,
            ], JSON_UNESCAPED_UNICODE),
        ]);
    }
}
