<?php

namespace App\Http\Controllers;

use App\Domain\Tutor\MathTutor;
use App\Domain\Tutor\TutorLanguage;
use App\Domain\WorkspaceAccess;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Math tutor chat: ask a question (Sinhala, English or Singlish) and keep a history of conversations. */
class MathTutorController
{
    public function status(Request $request): array
    {
        $access = $this->access($request);
        $grades = $this->grades($access);

        return [
            'aiEnabled' => MathTutor::aiEnabled(),
            'provider' => MathTutor::provider(),
            'grades' => $grades,
            'chapters' => DB::table('syllabus_chapters')->whereIn('grade', $grades)->count(),
            'pages' => DB::table('syllabus_pages')->whereIn('grade', $grades)->count(),
        ];
    }

    public function conversations(Request $request): array
    {
        $access = $this->access($request);

        return ['conversations' => DB::table('tutor_conversations')->where('user_id', $access->user->id)
            ->orderByDesc('updated_at')->limit(50)->get(['id', 'title', 'grade', 'topic_id', 'updated_at'])
            ->map(fn ($row) => ['id' => $row->id, 'title' => $row->title, 'grade' => (int) $row->grade, 'topicId' => $row->topic_id, 'updatedAt' => $row->updated_at])];
    }

    public function show(Request $request, int $id): array
    {
        $access = $this->access($request);
        $conversation = $this->owned($access, $id);

        return ['conversation' => $this->present($conversation), 'messages' => $this->messages($id)];
    }

    public function destroy(Request $request, int $id): array
    {
        $access = $this->access($request);
        $this->owned($access, $id);
        DB::table('tutor_conversations')->where('id', $id)->delete();

        return ['deleted' => $id];
    }

    public function ask(Request $request, MathTutor $tutor): array
    {
        $access = $this->access($request);
        $grades = $this->grades($access);
        $data = $request->validate([
            'message' => 'required|string|max:1500',
            'conversationId' => 'nullable|integer|min:1',
            'topicId' => 'nullable|integer|min:1',
            'language' => 'nullable|in:auto,si,en,singlish,both',
            'grade' => 'nullable|integer|between:6,11',
        ]);
        abort_if(! $grades, 422, 'Join a class to use the math tutor.');
        $conversation = ($data['conversationId'] ?? null) ? $this->owned($access, $data['conversationId']) : null;
        $grade = $conversation ? (int) $conversation->grade : (int) (in_array($data['grade'] ?? null, $grades, true) ? $data['grade'] : $grades[0]);
        $topic = ($data['topicId'] ?? null) ? ($access->topics()->where('grade', $grade)->find($data['topicId']) ?? abort(404)) : null;
        $question = trim($data['message']);
        $language = TutorLanguage::resolve($data['language'] ?? 'auto', $question);
        $history = $conversation ? DB::table('tutor_messages')->where('conversation_id', $conversation->id)->orderBy('id')
            ->get(['role', 'content'])->map(fn ($row) => ['role' => $row->role, 'content' => $row->content])->all() : [];

        @set_time_limit(180);
        // A lesson chosen now, or the one the conversation started with, narrows the textbook search.
        $hintTopic = $topic ?? ($conversation?->topic_id ? DB::table('topics')->find($conversation->topic_id) : null);
        $hint = $hintTopic?->chapter_number ? (int) $hintTopic->chapter_number : null;
        $reply = $tutor->answer($grade, $question, $language, $hint, $history);

        $id = DB::transaction(function () use ($access, $conversation, $grade, $topic, $question, $language, $reply) {
            $id = $conversation?->id ?? DB::table('tutor_conversations')->insertGetId([
                'institution_id' => $access->user->institution_id, 'user_id' => $access->user->id, 'grade' => $grade,
                'topic_id' => $topic?->id, 'title' => mb_substr(preg_replace('/\s+/u', ' ', $question), 0, 80),
                'created_at' => now(), 'updated_at' => now(),
            ]);
            DB::table('tutor_messages')->insert([
                ['conversation_id' => $id, 'role' => 'user', 'content' => $question, 'language' => $language, 'mode' => null,
                    'sources' => null, 'follow_ups' => null, 'created_at' => now()],
                ['conversation_id' => $id, 'role' => 'assistant', 'content' => $reply['answer'], 'language' => $language, 'mode' => $reply['mode'],
                    'sources' => json_encode($reply['sources'], JSON_UNESCAPED_UNICODE), 'follow_ups' => json_encode($reply['followUps'], JSON_UNESCAPED_UNICODE), 'created_at' => now()],
            ]);
            DB::table('tutor_conversations')->where('id', $id)->update(['updated_at' => now()]);

            return $id;
        });
        $lessonTopic = $reply['lesson'] ? $access->topics()->where('grade', $grade)->where('chapter_number', $reply['lesson'])->value('id') : null;

        return [
            'conversation' => $this->present(DB::table('tutor_conversations')->find($id)),
            'messages' => array_slice($this->messages($id), -2),
            'lessonTopicId' => $lessonTopic,
        ];
    }

    private function messages(int $conversationId): array
    {
        return DB::table('tutor_messages')->where('conversation_id', $conversationId)->orderBy('id')->get()->map(fn ($row) => [
            'id' => $row->id, 'role' => $row->role, 'content' => $row->content, 'language' => $row->language, 'mode' => $row->mode,
            'sources' => json_decode($row->sources ?? '[]', true) ?: [], 'followUps' => json_decode($row->follow_ups ?? '[]', true) ?: [],
            'createdAt' => $row->created_at,
        ])->all();
    }

    private function present(object $conversation): array
    {
        return ['id' => $conversation->id, 'title' => $conversation->title, 'grade' => (int) $conversation->grade, 'topicId' => $conversation->topic_id];
    }

    private function owned(WorkspaceAccess $access, int $id): object
    {
        return DB::table('tutor_conversations')->where('user_id', $access->user->id)->find($id) ?? abort(404);
    }

    /** Students use their class grade; teachers can choose any grade they teach. */
    private function grades(WorkspaceAccess $access): array
    {
        return $access->classes()->pluck('classes.grade')->map(fn ($grade) => (int) $grade)
            ->filter(fn ($grade) => $grade >= 6 && $grade <= 11)->unique()->sort()->values()->all();
    }

    private function access(Request $request): WorkspaceAccess
    {
        $access = new WorkspaceAccess($request->user());
        $access->requireRole('student', 'teacher');

        return $access;
    }
}
