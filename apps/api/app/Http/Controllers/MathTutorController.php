<?php

namespace App\Http\Controllers;

use App\Domain\Grades;
use App\Domain\Tutor\MathTutor;
use App\Domain\Tutor\TutorKnowledge;
use App\Domain\Tutor\TutorLanguage;
use App\Domain\Tutor\TutorTranslator;
use App\Domain\WorkspaceAccess;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Math tutor chat. The student picks any grade (9–11) and, optionally, a lesson; the tutor then answers from that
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
            ->map(fn ($g) => (int) $g)->filter(fn ($g) => in_array($g, Grades::ALL, true))->unique()->sort()->values()->all();
        $mine = $this->grades($access);

        return [
            'aiEnabled' => MathTutor::aiEnabled(),
            'provider' => MathTutor::provider(),
            'grades' => $available,
            'myGrades' => $mine,
            'defaultGrade' => $mine[0] ?? ($available[0] ?? Grades::ALL[0]),
            'lessons' => (object) collect($available)->mapWithKeys(fn ($g) => [$g => TutorKnowledge::lessons($g)])->all(),
            'chapters' => DB::table('syllabus_chapters')->whereIn('grade', Grades::ALL)->count(),
            'pages' => DB::table('syllabus_pages')->whereIn('grade', Grades::ALL)->count(),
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
        // Uploaded files go with the conversation.
        foreach (DB::table('tutor_messages')->where('conversation_id', $id)->whereNotNull('attachments')->pluck('attachments') as $files) {
            Storage::disk('local')->delete(array_column(json_decode($files, true) ?: [], 'path'));
        }
        DB::table('tutor_conversations')->where('id', $id)->delete();

        return ['deleted' => $id];
    }

    public function ask(Request $request, MathTutor $tutor): array
    {
        $turn = $this->prepare($request);
        @set_time_limit(180);

        return $this->save($turn, $tutor->answer(...[...$turn['args'], null, $turn['files']]));
    }

    private const MAX_FILES = 3;

    /** An uploaded file of one of the user's own questions, shown inline. */
    public function attachment(Request $request, int $id, int $index)
    {
        $access = $this->access($request);
        $message = DB::table('tutor_messages')->join('tutor_conversations', 'tutor_conversations.id', '=', 'tutor_messages.conversation_id')
            ->where('tutor_conversations.user_id', $access->user->id)->where('tutor_messages.id', $id)->select('tutor_messages.attachments')->first() ?? abort(404);
        $file = (json_decode($message->attachments ?? '[]', true) ?: [])[$index] ?? abort(404);
        abort_unless(Storage::disk('local')->exists($file['path']), 404);

        return Storage::disk('local')->response($file['path'], $file['name'], [
            'Content-Type' => $file['mime'], 'Cache-Control' => 'private, max-age=86400', 'X-Content-Type-Options' => 'nosniff',
        ], 'inline');
    }

    /**
     * The same as ask(), as server-sent events: "delta" events carry the explanation written so far (about four
     * times a second), then "done" carries what ask() returns, or "error" a message for the student.
     */
    public function askStream(Request $request, MathTutor $tutor): StreamedResponse
    {
        $turn = $this->prepare($request); // validation and access errors are ordinary JSON responses

        return response()->stream(function () use ($turn, $tutor) {
            @set_time_limit(180);
            $send = function (string $event, array $data): void {
                echo "event: $event\ndata: ".json_encode($data, JSON_UNESCAPED_UNICODE)."\n\n";
                if (ob_get_level() > 0) {
                    @ob_flush();
                }
                flush();
            };
            $send('start', ['ok' => true]);
            $last = 0.0;
            try {
                $reply = $tutor->answer(...[...$turn['args'], function (array $partial) use ($send, &$last) {
                    if (microtime(true) - $last >= 0.25) {
                        $last = microtime(true);
                        $send('delta', ['text' => MathTutor::clean($partial['intro']), 'steps' => MathTutor::steps($partial['steps'])]);
                    }
                }, $turn['files']]);
                $send('done', $this->save($turn, $reply));
            } catch (\Throwable $error) {
                Log::error('Math tutor stream failed.', ['message' => $error->getMessage()]);
                $send('error', ['message' => app()->getLocale() === 'en' ? 'The tutor could not answer right now. Please try again.'
                    : 'ගුරුවරයාට දැන් පිළිතුරු දිය නොහැකි විය. නැවත උත්සාහ කරන්න.']);
            }
        }, 200, ['Content-Type' => 'text/event-stream; charset=UTF-8', 'Cache-Control' => 'no-cache, no-transform', 'X-Accel-Buffering' => 'no']);
    }

    /** Validate a question and work out its conversation, grade, lesson, language and history. */
    private function prepare(Request $request): array
    {
        $access = $this->access($request);
        $data = $request->validate([
            'message' => 'nullable|required_without:files|string|max:1500',
            'conversationId' => 'nullable|integer|min:1',
            'topicId' => 'nullable|integer|min:1',
            'chapter' => 'nullable|integer|between:1,60',
            'language' => 'nullable|in:auto,si,en,singlish,both',
            'grade' => 'nullable|'.Grades::rule(),
            // Photos or PDFs of the problem (sent as multipart form data).
            'files' => 'nullable|array|max:'.self::MAX_FILES,
            'files.*' => 'file|max:8192|mimetypes:image/jpeg,image/png,image/webp,image/heic,image/heif,application/pdf',
        ]);
        $conversation = ($data['conversationId'] ?? null) ? $this->owned($access, $data['conversationId']) : null;
        $grade = $conversation ? (int) $conversation->grade : (int) ($data['grade'] ?? 0);
        if (! in_array($grade, Grades::ALL, true)) { // no grade given, or a conversation about a grade no longer taught
            $grade = $this->grades($access)[0] ?? Grades::ALL[0];
        }
        // A lesson page links here with ?topic=…; the tutor works with that lesson's grade and chapter number.
        $topic = ($data['topicId'] ?? null)
            ? (DB::table('topics')->where('institution_id', $access->user->institution_id)->find($data['topicId']) ?? abort(404)) : null;
        if ($topic && ! $conversation) {
            $grade = (int) $topic->grade;
        }
        $chapter = ($data['chapter'] ?? null) !== null ? (int) $data['chapter']
            : ($topic?->chapter_number ? (int) $topic->chapter_number : ($conversation?->chapter_number ? (int) $conversation->chapter_number : null));
        $history = $conversation ? DB::table('tutor_messages')->where('conversation_id', $conversation->id)->orderBy('id')
            ->get(['role', 'content', 'language'])->all() : [];
        $previous = collect($history)->where('role', 'user')->last()?->language;
        $question = trim((string) ($data['message'] ?? ''));
        $choice = $data['language'] ?? 'auto';
        $language = $question === '' && $choice === 'auto'
            ? ($previous ?: (app()->getLocale() === 'en' ? 'en' : 'si')) // nothing typed: the conversation's or the app's language
            : TutorLanguage::resolve($choice, $question, $previous);
        if ($question === '') {
            // Only a photo or file was sent: the question is the problem in it.
            $question = match ($language) { 'en' => 'Please solve the problem in the attached file, step by step.',
                'singlish' => 'Attach karapu file eke thiyena prashnaya step by step wisadanna.', default => 'අමුණා ඇති ගොනුවේ ගැටලුව පියවරෙන් පියවර විසඳන්න.' };
        }
        $turns = array_map(fn ($row) => ['role' => $row->role, 'content' => $row->content], $history);
        // Uploaded files are kept privately with the question; the AI gets their contents.
        $stored = [];
        $files = [];
        foreach ($request->file('files', []) as $file) {
            $stored[] = ['path' => $file->store('tutor-attachments/'.$access->user->id, 'local'), 'name' => mb_substr($file->getClientOriginalName(), 0, 120),
                'mime' => $file->getMimeType(), 'size' => $file->getSize()];
            $files[] = ['mime' => $file->getMimeType(), 'data' => base64_encode((string) file_get_contents($file->getRealPath())), 'name' => $file->getClientOriginalName()];
        }

        return ['access' => $access, 'conversation' => $conversation, 'grade' => $grade, 'chapter' => $chapter, 'topic' => $topic,
            'question' => $question, 'language' => $language, 'attachments' => $stored,
            'args' => [(int) $access->user->institution_id, $grade, $chapter, $question, $language, $turns], 'files' => $files];
    }

    /** Store the question and answer, and return the conversation and the two new messages. */
    private function save(array $turn, array $reply): array
    {
        ['access' => $access, 'conversation' => $conversation, 'grade' => $grade, 'chapter' => $chapter, 'topic' => $topic,
            'question' => $question, 'language' => $language] = $turn;
        $id = DB::transaction(function () use ($access, $conversation, $grade, $chapter, $topic, $question, $language, $reply, $turn) {
            $id = $conversation?->id ?? DB::table('tutor_conversations')->insertGetId([
                'institution_id' => $access->user->institution_id, 'user_id' => $access->user->id, 'grade' => $grade,
                'topic_id' => $topic?->id, 'chapter_number' => $chapter, 'title' => mb_substr(preg_replace('/\s+/u', ' ', $question), 0, 80),
                'created_at' => now(), 'updated_at' => now(),
            ]);
            $json = fn ($value) => $value ? json_encode($value, JSON_UNESCAPED_UNICODE) : null;
            DB::table('tutor_messages')->insert([
                ['conversation_id' => $id, 'role' => 'user', 'content' => $question, 'final_answer' => null, 'language' => $language, 'mode' => null,
                    'sources' => null, 'follow_ups' => null, 'intro' => null, 'steps' => null, 'check_text' => null, 'try_this' => null,
                    'attachments' => $json($turn['attachments']), 'attachment_text' => $reply['attachmentText'] ?? null, 'created_at' => now()],
                ['conversation_id' => $id, 'role' => 'assistant', 'content' => $reply['answer'], 'final_answer' => $reply['finalAnswer'],
                    'language' => $language, 'mode' => $reply['mode'], 'sources' => json_encode($reply['sources'], JSON_UNESCAPED_UNICODE),
                    'follow_ups' => json_encode($reply['followUps'], JSON_UNESCAPED_UNICODE), 'intro' => $reply['intro'] ?? null,
                    'steps' => $json($reply['steps'] ?? []), 'check_text' => $reply['check'] ?? null, 'try_this' => $reply['tryThis'] ?? null,
                    'attachments' => null, 'attachment_text' => null, 'created_at' => now()],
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
                    json_decode($message->follow_ups ?? '[]', true) ?: [], $data['to'], ['intro' => $message->intro,
                        'steps' => json_decode($message->steps ?? '[]', true) ?: [], 'check' => $message->check_text, 'tryThis' => $message->try_this]);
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
            'intro' => $row->intro ?? null, 'steps' => json_decode($row->steps ?? '[]', true) ?: [], 'check' => $row->check_text ?? null,
            'tryThis' => $row->try_this ?? null,
            'attachments' => collect(json_decode($row->attachments ?? '[]', true) ?: [])->values()->map(fn ($file, $i) => ['index' => $i,
                'name' => $file['name'], 'mime' => $file['mime'], 'url' => "/api/v1/tutor/messages/{$row->id}/attachments/$i"])->all(),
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

    /** The grades of the user's classes: the tutor opens on the first, but any grade 9–11 can be chosen. */
    private function grades(WorkspaceAccess $access): array
    {
        return $access->classes()->pluck('classes.grade')->map(fn ($grade) => (int) $grade)
            ->filter(fn ($grade) => in_array($grade, Grades::ALL, true))->unique()->sort()->values()->all();
    }

    private function access(Request $request): WorkspaceAccess
    {
        $access = new WorkspaceAccess($request->user());
        $access->requireRole('student', 'teacher');

        return $access;
    }
}
