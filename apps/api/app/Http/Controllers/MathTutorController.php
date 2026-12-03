<?php

namespace App\Http\Controllers;

use App\Domain\Tutor\MathTutor;
use App\Domain\Tutor\TutorKnowledge;
use App\Domain\Tutor\TutorLanguage;
use App\Domain\Tutor\TutorTranslator;
use App\Domain\WorkspaceAccess;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Math tutor chat. The student picks any grade (6–11) and, optionally, a lesson; the tutor then answers from that
 * lesson's textbook pages, question bank, tutes and assignments, in Sinhala, English or Singlish, and keeps a
 * history of conversations.
 */
class MathTutorController
{
    public function status(Request $request): array
    {
        $access = $this->access($request);
        $available = DB::table('syllabus_chapters')->distinct()->pluck('grade')
            ->merge(DB::table('topics')->whereNotNull('chapter_number')->distinct()->pluck('grade'))
            ->map(fn ($g) => (int) $g)->filter(fn ($g) => $g >= 6 && $g <= 11)->unique()->sort()->values()->all();
        $mine = $this->grades($access);

        return [
            'aiEnabled' => MathTutor::aiEnabled(),
            'provider' => MathTutor::provider(),
            'grades' => $available,
            'myGrades' => $mine,
            'defaultGrade' => $mine[0] ?? ($available[0] ?? 6),
            'lessons' => (object) collect($available)->mapWithKeys(fn ($g) => [$g => TutorKnowledge::lessons($g)])->all(),
            'chapters' => DB::table('syllabus_chapters')->count(),
            'pages' => DB::table('syllabus_pages')->count(),
            'questions' => DB::table('questions')->where('institution_id', $access->user->institution_id)->where('status', 'approved')->count(),
        ];
    }

    public function conversations(Request $request): array
    {
        $access = $this->access($request);

        return ['conversations' => DB::table('tutor_conversations')->where('user_id', $access->user->id)
            ->orderByDesc('updated_at')->limit(50)->get(['id', 'title', 'grade', 'topic_id', 'chapter_number', 'updated_at'])
            ->map(fn ($row) => [...$this->present($row), 'updatedAt' => $row->updated_at])];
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
        $data = $request->validate([
            'message' => 'required|string|max:1500',
            'conversationId' => 'nullable|integer|min:1',
            'topicId' => 'nullable|integer|min:1',
            'chapter' => 'nullable|integer|between:1,60',
            'language' => 'nullable|in:auto,si,en,singlish,both',
            'grade' => 'nullable|integer|between:6,11',
        ]);
        $conversation = ($data['conversationId'] ?? null) ? $this->owned($access, $data['conversationId']) : null;
        $grade = $conversation ? (int) $conversation->grade : (int) ($data['grade'] ?? ($this->grades($access)[0] ?? 6));
        // A lesson page links here with ?topic=…; the tutor works with that lesson's grade and chapter number.
        $topic = ($data['topicId'] ?? null)
            ? (DB::table('topics')->where('institution_id', $access->user->institution_id)->find($data['topicId']) ?? abort(404)) : null;
        if ($topic && ! $conversation) {
            $grade = (int) $topic->grade;
        }
        $chapter = ($data['chapter'] ?? null) !== null ? (int) $data['chapter']
            : ($topic?->chapter_number ? (int) $topic->chapter_number : ($conversation?->chapter_number ? (int) $conversation->chapter_number : null));
        $question = trim($data['message']);
        $history = $conversation ? DB::table('tutor_messages')->where('conversation_id', $conversation->id)->orderBy('id')
            ->get(['role', 'content', 'language'])->all() : [];
        $previous = collect($history)->where('role', 'user')->last()?->language;
        $language = TutorLanguage::resolve($data['language'] ?? 'auto', $question, $previous);
        $turns = array_map(fn ($row) => ['role' => $row->role, 'content' => $row->content], $history);

        @set_time_limit(180);
        $reply = $tutor->answer((int) $access->user->institution_id, $grade, $chapter, $question, $language, $turns);

        $id = DB::transaction(function () use ($access, $conversation, $grade, $chapter, $topic, $question, $language, $reply) {
            $id = $conversation?->id ?? DB::table('tutor_conversations')->insertGetId([
                'institution_id' => $access->user->institution_id, 'user_id' => $access->user->id, 'grade' => $grade,
                'topic_id' => $topic?->id, 'chapter_number' => $chapter, 'title' => mb_substr(preg_replace('/\s+/u', ' ', $question), 0, 80),
                'created_at' => now(), 'updated_at' => now(),
            ]);
            DB::table('tutor_messages')->insert([
                ['conversation_id' => $id, 'role' => 'user', 'content' => $question, 'final_answer' => null, 'language' => $language, 'mode' => null,
                    'sources' => null, 'follow_ups' => null, 'created_at' => now()],
                ['conversation_id' => $id, 'role' => 'assistant', 'content' => $reply['answer'], 'final_answer' => $reply['finalAnswer'],
                    'language' => $language, 'mode' => $reply['mode'], 'sources' => json_encode($reply['sources'], JSON_UNESCAPED_UNICODE),
                    'follow_ups' => json_encode($reply['followUps'], JSON_UNESCAPED_UNICODE), 'created_at' => now()],
            ]);
            DB::table('tutor_conversations')->where('id', $id)->update(['updated_at' => now(), 'chapter_number' => $chapter]);

            return $id;
        });
        $lessonTopic = $reply['lesson'] ? DB::table('topics')->where('institution_id', $access->user->institution_id)
            ->where('grade', $grade)->where('chapter_number', $reply['lesson'])->value('id') : null;

        return [
            'conversation' => $this->present(DB::table('tutor_conversations')->find($id)),
            'messages' => array_slice($this->messages($id), -2),
            'lessonTopicId' => $lessonTopic,
        ];
    }

    /**
     * Translate one tutor answer into Sinhala or English. Translations are saved on the message, so asking again
     * (or reopening the conversation) is instant.
     */
    public function translate(Request $request, int $id, TutorTranslator $translator): array
    {
        $access = $this->access($request);
        $data = $request->validate(['to' => 'required|in:si,en']);
        $message = DB::table('tutor_messages')->join('tutor_conversations', 'tutor_conversations.id', '=', 'tutor_messages.conversation_id')
            ->where('tutor_conversations.user_id', $access->user->id)->where('tutor_messages.role', 'assistant')
            ->where('tutor_messages.id', $id)->select('tutor_messages.*')->first() ?? abort(404);
        $saved = json_decode($message->translations ?? '{}', true) ?: [];
        if (! isset($saved[$data['to']])) {
            abort_unless(MathTutor::aiEnabled(), 422, 'Translation needs the AI tutor to be switched on.');
            @set_time_limit(120);
            try {
                $saved[$data['to']] = $translator->translate($message->content, $message->final_answer,
                    json_decode($message->follow_ups ?? '[]', true) ?: [], $data['to']);
            } catch (\Throwable $error) {
                Log::warning('Math tutor translation failed.', ['message' => $error->getMessage()]);
                abort(503, $data['to'] === 'si' ? 'පරිවර්තනය කළ නොහැකි විය. නැවත උත්සාහ කරන්න.' : 'Could not translate right now. Please try again.');
            }
            DB::table('tutor_messages')->where('id', $id)->update(['translations' => json_encode($saved, JSON_UNESCAPED_UNICODE)]);
        }

        return ['messageId' => $id, 'language' => $data['to'], 'translation' => $saved[$data['to']]];
    }

    private function messages(int $conversationId): array
    {
        return DB::table('tutor_messages')->where('conversation_id', $conversationId)->orderBy('id')->get()->map(fn ($row) => [
            'id' => $row->id, 'role' => $row->role, 'content' => $row->content, 'finalAnswer' => $row->final_answer ?? null,
            'language' => $row->language, 'mode' => $row->mode,
            'sources' => json_decode($row->sources ?? '[]', true) ?: [], 'followUps' => json_decode($row->follow_ups ?? '[]', true) ?: [],
            'translations' => (object) (json_decode($row->translations ?? '{}', true) ?: []),
            'createdAt' => $row->created_at,
        ])->all();
    }

    private function present(object $conversation): array
    {
        return ['id' => $conversation->id, 'title' => $conversation->title, 'grade' => (int) $conversation->grade, 'topicId' => $conversation->topic_id,
            'chapter' => ($conversation->chapter_number ?? null) ? (int) $conversation->chapter_number : null];
    }

    private function owned(WorkspaceAccess $access, int $id): object
    {
        return DB::table('tutor_conversations')->where('user_id', $access->user->id)->find($id) ?? abort(404);
    }

    /** The grades of the user's classes: the tutor opens on the first, but any grade 6–11 can be chosen. */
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
