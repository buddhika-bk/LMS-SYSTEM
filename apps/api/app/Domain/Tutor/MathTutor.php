<?php

namespace App\Domain\Tutor;

use Anthropic\Client;
use Anthropic\Core\Exceptions\AnthropicException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * The math tutor. For each question it gathers what the system knows for the chosen grade and lesson
 * (TutorKnowledge: lesson objectives, textbook pages, the lesson's question bank with checked answers, the
 * teacher's tutes and assignments, and an exact result for calculations), then:
 *  - with an AI provider configured (Gemini or Claude): asks it for a checked, step-by-step explanation in the
 *    student's language, written to the Sinhala / Singlish / English style guides in TutorPrompt;
 *  - otherwise (or if the service fails): answers from that material directly — the exact working for
 *    calculations, a matching question-bank answer with its explanation, and the textbook's key sentences.
 */
final class MathTutor
{
    public const MODE_AI = 'ai';

    public const MODE_TEXTBOOK = 'textbook';

    public function __construct(private readonly TutorKnowledge $knowledge = new TutorKnowledge) {}

    /** Which AI answers questions: "gemini" or "anthropic" (only when its key is set), otherwise null. */
    public static function provider(): ?string
    {
        return match (config('learning.tutor_provider')) {
            'anthropic' => filled(config('learning.anthropic_key')) ? 'anthropic' : null,
            default => GeminiClient::configured() ? 'gemini' : (filled(config('learning.anthropic_key')) ? 'anthropic' : null),
        };
    }

    public static function aiEnabled(): bool
    {
        return self::provider() !== null;
    }

    /** @deprecated kept for callers of the old name */
    public static function outline(int $grade): string
    {
        return TutorPrompt::outline($grade);
    }

    /**
     * @param  list<array{role: string, content: string}>  $history  earlier turns, oldest first
     * @param  (callable(array{intro: string, steps: list<array>}): void)|null  $onAnswer  receives the intro and the
     *     steps written so far while Gemini writes them
     * @param  list<array{mime: string, data: string, name: string}>  $files  uploaded images/PDFs (data base64-encoded)
     * @return array{answer: string, intro: string, steps: list<array{title: string, work: string, note: string}>, check: ?string,
     *     tryThis: ?string, finalAnswer: ?string, sources: list<array>, followUps: list<string>, mode: string, lesson: ?int, attachmentText: ?string}
     */
    public function answer(int $institutionId, int $grade, ?int $chapter, string $question, string $language, array $history = [],
        ?callable $onAnswer = null, array $files = []): array
    {
        $provider = self::provider();
        // An uploaded problem is read first, so its text can find the right lesson, textbook pages and exact result.
        $read = $files && $provider ? $this->readFiles($provider, $files, $question) : null;
        $searchText = trim($question.($read ? "\n".$read : ''));
        $context = collect($history)->where('role', 'user')->take(-2)->pluck('content')->implode(' ');
        $knowledge = $this->knowledge->gather($institutionId, $grade, $chapter, $searchText, $context, $language);
        $knowledge['attachment'] = $files ? ['count' => count($files), 'text' => $read] : null;
        $sources = $this->sources($knowledge);

        if ($provider) {
            try {
                $search = $provider === 'gemini' && self::needsWeb($knowledge, $searchText);
                $system = TutorPrompt::system($grade, $language);
                $prompt = TutorPrompt::question($grade, $chapter, $knowledge, $sources, $question, $language, $search);
                $reply = $provider === 'gemini'
                    ? $this->askGemini($system, $prompt, $history, self::thinking($searchText, $knowledge), $search, $onAnswer, $files)
                    : $this->askClaude($system, $prompt, $history, $language, $files);

                return [...$this->finish($reply, $sources, $knowledge, $language), 'attachmentText' => $read];
            } catch (AnthropicException|\RuntimeException $error) {
                Log::warning('Math tutor AI request failed; answering from the textbook.', ['message' => $error->getMessage()]);
            }
        }

        return [...$this->fromMaterial($question, $language, $knowledge, $sources), 'attachmentText' => $read];
    }

    /**
     * What an uploaded photo or PDF says: the problem(s) written out in plain text (numbers, powers, units and the
     * labels of any diagram), so the textbook search and the exact solver can use them. Null when it can't be read.
     */
    private function readFiles(string $provider, array $files, string $question): ?string
    {
        $instruction = 'Write out the maths problem(s) in these files exactly as printed, in their own language (Sinhala, English or both), '
            .'in plain text: every number, sign, power (x²), fraction (3/4), unit and the labels and measurements of any diagram, which you '
            .'describe in one sentence. If the student\'s own working is shown, copy it too. Do not solve anything. '
            ."The student's message, which may say which question they mean: ".($question !== '' ? $question : '(none)');
        try {
            if ($provider === 'gemini') {
                $result = (new GeminiClient)->generate('You read photos and PDFs of school maths problems accurately.',
                    [['role' => 'user', 'text' => $instruction, 'files' => $files]],
                    ['type' => 'OBJECT', 'properties' => ['text' => ['type' => 'STRING']], 'required' => ['text']], 3000, 'low');
                $text = json_decode($result['text'], true)['text'] ?? null;
            } else {
                $message = (new Client(apiKey: config('learning.anthropic_key')))->beta->messages->create(
                    model: config('learning.tutor_model'), maxTokens: 3000,
                    messages: [['role' => 'user', 'content' => [...self::claudeFiles($files), ['type' => 'text', 'text' => $instruction]]]],
                    requestOptions: ['timeout' => 60]);
                $text = collect($message->content)->where('type', 'text')->pluck('text')->implode('');
            }
        } catch (AnthropicException|\RuntimeException $error) {
            Log::warning('Math tutor could not read an uploaded file.', ['message' => $error->getMessage()]);

            return null;
        }

        return is_string($text) && trim($text) !== '' ? mb_substr(trim($text), 0, 4000) : null;
    }

    /** Uploaded files as Claude content blocks (images, or PDFs as documents). */
    private static function claudeFiles(array $files): array
    {
        return array_map(fn ($file) => $file['mime'] === 'application/pdf'
            ? ['type' => 'document', 'source' => ['type' => 'base64', 'media_type' => 'application/pdf', 'data' => $file['data']]]
            : ['type' => 'image', 'source' => ['type' => 'base64', 'media_type' => $file['mime'], 'data' => $file['data']]], $files);
    }

    /**
     * How hard Gemini thinks. Problems get deeper reasoning than concept questions, except when the system already
     * worked the answer out exactly (LocalSolver) or the question bank has it: then only the explanation is needed.
     */
    public static function thinking(string $question, array $knowledge): string
    {
        if (! self::isProblem($question) || $knowledge['verified'] || $knowledge['exact']) {
            return (string) config('learning.gemini_thinking', 'low');
        }

        return (string) config('learning.gemini_thinking_solve', 'medium');
    }

    /**
     * Google Search is used only when the system's own material can't answer a question of fact or concept: no exact
     * result, no matching bank question and no textbook page that really matches ("auto"). Problems to solve never
     * need it (they need reasoning, not facts). TUTOR_WEB_SEARCH=always|off.
     */
    public static function needsWeb(array $knowledge, string $question = ''): bool
    {
        return match ((string) config('learning.tutor_web_search', 'auto')) {
            'off', 'false', '0' => false,
            'always' => true,
            default => ! self::isProblem($question) && ! $knowledge['verified'] && ! $knowledge['exact']
                && (float) collect($knowledge['pages'])->max(fn ($page) => $page->match ?? 0) < (float) config('learning.tutor_web_search_below', 3),
        };
    }

    /** Questions with numbers or "solve / find" words get deeper reasoning than concept questions. */
    public static function isProblem(string $question): bool
    {
        return (bool) preg_match('/\d|solve|calculate|find|simplify|wisadanna|wisadanne|hoyanna|ganan|විසඳ|සොයන්න|ගණනය|සුළු කරන්න/iu', $question);
    }

    /* ------------------------------------------------------------------ Gemini */

    private function askGemini(string $system, string $prompt, array $history, string $thinking, bool $search, ?callable $onAnswer,
        array $files = []): array
    {
        $turns = [];
        foreach (array_slice($history, -8) as $turn) {
            $turns[] = ['role' => $turn['role'] === 'assistant' ? 'model' : 'user', 'text' => mb_substr($turn['content'], 0, 4000)];
        }
        $turns[] = ['role' => 'user', 'text' => $prompt, 'files' => $files];
        $shown = '';
        $onText = $onAnswer ? function (string $json) use ($onAnswer, &$shown) {
            // The JSON streams in field order (intro, then steps): pass on what is complete so far.
            $partial = self::partialReply($json);
            $key = $partial ? $partial['intro'].'|'.count($partial['steps']) : '';
            if ($partial !== null && $key !== $shown) {
                $shown = $key;
                $onAnswer($partial);
            }
        } : null;
        $result = (new GeminiClient)->generate($system, $turns, self::GEMINI_SCHEMA, 16000, $thinking, $search, $onText);

        return [...self::parse($result['text']), 'web' => $result['web']];
    }

    /**
     * The intro and the complete steps of a JSON reply that is still arriving, or null before the intro starts.
     *
     * @return array{intro: string, steps: list<array{title: string, work: string, note: string}>}|null
     */
    public static function partialReply(string $json): ?array
    {
        // Complete characters and escapes only; a half-received escape ("\" or "\u00") at the end is left out.
        $string = '((?:[^"\\\\]|\\\\[^u]|\\\\u[0-9a-fA-F]{4})*)';
        if (! preg_match('/"answer"\s*:\s*"'.$string.'/s', $json, $m)) {
            return null;
        }
        $steps = [];
        if (preg_match('/"steps"\s*:\s*\[(.*)$/s', $json, $list)) {
            preg_match_all('/\{\s*"title"\s*:\s*"'.$string.'"\s*,\s*"work"\s*:\s*"'.$string.'"\s*,\s*"note"\s*:\s*"'.$string.'"\s*\}/s', $list[1], $found, PREG_SET_ORDER);
            foreach ($found as $step) {
                $steps[] = ['title' => (string) json_decode('"'.$step[1].'"'), 'work' => (string) json_decode('"'.$step[2].'"'),
                    'note' => (string) json_decode('"'.$step[3].'"')];
            }
        }
        $intro = json_decode('"'.$m[1].'"');

        return ['intro' => is_string($intro) ? $intro : '', 'steps' => $steps];
    }

    /** The "answer" string of a JSON reply that is still arriving, or null before it starts. */
    public static function partialAnswer(string $json): ?string
    {
        // Complete characters and escapes only; a half-received escape ("\" or "\u00") at the end is left out.
        if (! preg_match('/"answer"\s*:\s*"((?:[^"\\\\]|\\\\[^u]|\\\\u[0-9a-fA-F]{4})*)/s', $json, $m)) {
            return null;
        }
        $text = json_decode('"'.$m[1].'"');

        return is_string($text) ? $text : null;
    }

    private const GEMINI_SCHEMA = [
        'type' => 'OBJECT',
        'properties' => [
            'answer' => ['type' => 'STRING', 'description' => 'The intro: one to three sentences, in the reply language.'],
            'steps' => ['type' => 'ARRAY', 'description' => 'The solution, one operation per step, in order.', 'items' => [
                'type' => 'OBJECT',
                'properties' => [
                    'title' => ['type' => 'STRING', 'description' => 'The rule or operation, 2–6 words.'],
                    'work' => ['type' => 'STRING', 'description' => 'The full maths line after this step, or "".'],
                    'note' => ['type' => 'STRING', 'description' => 'One short sentence: why or how.'],
                ],
                'required' => ['title', 'work', 'note'],
                'propertyOrdering' => ['title', 'work', 'note'],
            ]],
            'check' => ['type' => 'STRING', 'description' => 'Checking the result a second way, ending with ✔, or "".'],
            'finalAnswer' => ['type' => 'STRING', 'description' => 'Only the final result (for example "x = 4"), or "" for a concept question.'],
            'tryThis' => ['type' => 'STRING', 'description' => 'One practice question in the same style, without its answer.'],
            'sources' => ['type' => 'ARRAY', 'items' => ['type' => 'STRING'], 'description' => 'IDs like "S1", "Q2", "M1" of the material used.'],
            'followUps' => ['type' => 'ARRAY', 'items' => ['type' => 'STRING'], 'description' => 'Up to three short next questions, in the reply language.'],
            'lesson' => ['type' => 'INTEGER', 'description' => 'The lesson number in the student\'s grade, or 0.'],
        ],
        'required' => ['answer', 'steps', 'check', 'finalAnswer', 'tryThis', 'sources', 'followUps', 'lesson'],
        'propertyOrdering' => ['answer', 'steps', 'check', 'finalAnswer', 'tryThis', 'sources', 'followUps', 'lesson'],
    ];

    /* ------------------------------------------------------------------ Claude */

    private function askClaude(string $system, string $prompt, array $history, string $language, array $files = []): array
    {
        $client = new Client(apiKey: config('learning.anthropic_key'));
        $messages = [];
        foreach (array_slice($history, -8) as $turn) {
            $messages[] = ['role' => $turn['role'] === 'assistant' ? 'assistant' : 'user', 'content' => mb_substr($turn['content'], 0, 4000)];
        }
        $messages[] = ['role' => 'user', 'content' => $files ? [...self::claudeFiles($files), ['type' => 'text', 'text' => $prompt]] : $prompt];

        $message = $client->beta->messages->create(
            model: config('learning.tutor_model'),
            maxTokens: 16000,
            // Rules + language guide + grade outline are stable per grade and language, so they are cached.
            system: [['type' => 'text', 'text' => $system, 'cacheControl' => ['type' => 'ephemeral']]],
            messages: $messages,
            outputConfig: [
                'effort' => config('learning.tutor_effort'),
                'format' => ['type' => 'json_schema', 'schema' => self::SCHEMA],
            ],
            fallbacks: 'default',
            betas: ['server-side-fallback-2026-07-01'],
            requestOptions: ['timeout' => 120],
        );

        if ($message->stopReason === 'refusal') {
            return ['answer' => self::text($language, 'මට මෙම ප්‍රශ්නයට පිළිතුරු දිය නොහැක. කරුණාකර ගණිත ප්‍රශ්නයක් අසන්න.',
                'I can’t help with that one. Please ask a maths question.', 'Mata eekata uththara denna baha. Ganan prashnayak ahanna.'),
                'finalAnswer' => '', 'sources' => [], 'followUps' => [], 'lesson' => 0];
        }
        $text = '';
        foreach ($message->content as $block) {
            if ($block->type === 'text') {
                $text .= $block->text;
            }
        }

        return self::parse($text);
    }

    private const SCHEMA = [
        'type' => 'object',
        'properties' => [
            'answer' => ['type' => 'string', 'description' => 'The intro: one to three sentences, in the reply language.'],
            'steps' => ['type' => 'array', 'description' => 'The solution, one operation per step, in order.', 'items' => [
                'type' => 'object',
                'properties' => ['title' => ['type' => 'string'], 'work' => ['type' => 'string'], 'note' => ['type' => 'string']],
                'required' => ['title', 'work', 'note'],
                'additionalProperties' => false,
            ]],
            'check' => ['type' => 'string', 'description' => 'Checking the result a second way, ending with ✔, or "".'],
            'tryThis' => ['type' => 'string', 'description' => 'One practice question in the same style, without its answer.'],
            'finalAnswer' => ['type' => 'string', 'description' => 'Only the final result (for example "x = 4"), or "" for a concept question.'],
            'sources' => ['type' => 'array', 'items' => ['type' => 'string'], 'description' => 'IDs like "S1", "Q2", "M1" of the material used.'],
            'followUps' => ['type' => 'array', 'items' => ['type' => 'string'], 'description' => 'Up to three short next questions, in the reply language.'],
            'lesson' => ['type' => 'integer', 'description' => 'The lesson number in the student\'s grade, or 0.'],
        ],
        'required' => ['answer', 'steps', 'check', 'tryThis', 'finalAnswer', 'sources', 'followUps', 'lesson'],
        'additionalProperties' => false,
    ];

    /* ------------------------------------------------------------------ shared */

    /** Read the JSON answer shared by both providers. */
    private static function parse(string $text): array
    {
        $data = json_decode(trim(preg_replace('/^```(?:json)?|```$/m', '', trim($text))), true);
        if (! is_array($data) || ! is_string($data['answer'] ?? null) || trim($data['answer']) === '') {
            throw new \RuntimeException('The tutor returned an unreadable answer.');
        }

        return $data;
    }

    private function finish(array $data, array $sources, array $knowledge, string $language = 'en'): array
    {
        $intro = self::clean(trim((string) $data['answer']));
        $steps = self::steps($data['steps'] ?? []);
        $check = is_string($data['check'] ?? null) && trim($data['check']) !== '' ? self::clean(trim($data['check'])) : null;
        $tryThis = is_string($data['tryThis'] ?? null) && trim($data['tryThis']) !== '' ? self::clean(trim($data['tryThis'])) : null;
        $cited = collect($data['sources'] ?? [])->filter(fn ($id) => is_string($id))->map(fn ($id) => strtoupper(trim($id, '[] ')))->unique();
        $used = collect($sources)->whereIn('id', $cited->all())->values()->all();
        $final = is_string($data['finalAnswer'] ?? null) ? trim($data['finalAnswer']) : '';
        // An answer the system calculated exactly is never replaced by a different one.
        if (($verified = $knowledge['verified']) && $final !== '' && ! self::sameValue($final, $verified['answer'])) {
            Log::info('Math tutor final answer corrected to the exact result.', ['model' => $final, 'exact' => $verified['answer']]);
            $final = $verified['answer'];
        }

        // Web pages Google Search found (only when the textbook had no answer), shown as links.
        $web = collect($data['web'] ?? [])->values()->map(fn ($page, $i) => ['id' => 'W'.($i + 1), 'kind' => 'web', 'url' => $page['url'],
            'grade' => null, 'chapter' => null, 'label' => $page['title'] ?: parse_url($page['url'], PHP_URL_HOST), 'labelSi' => $page['title']])->all();

        return [
            'answer' => self::compose($intro, $steps, $check, $tryThis, $language),
            'intro' => $intro,
            'steps' => $steps,
            'check' => $check,
            'tryThis' => $tryThis,
            'finalAnswer' => $final !== '' ? $final : null,
            'sources' => [...($used ?: array_slice(collect($sources)->where('kind', 'page')->values()->all(), 0, 1)), ...$web],
            'followUps' => collect($data['followUps'] ?? [])->filter(fn ($item) => is_string($item) && trim($item) !== '')->map(fn ($item) => trim($item))->take(3)->values()->all(),
            'mode' => self::MODE_AI,
            'lesson' => is_int($data['lesson'] ?? null) && $data['lesson'] > 0 ? $data['lesson'] : $knowledge['chapter'],
        ];
    }

    /**
     * Clean steps: strings only, Markdown removed, a leading "1." / "Step 1:" taken off the title, empty steps dropped.
     *
     * @return list<array{title: string, work: string, note: string}>
     */
    public static function steps(mixed $steps): array
    {
        return collect(is_array($steps) ? $steps : [])->filter(fn ($step) => is_array($step))->map(fn ($step) => [
            'title' => preg_replace('/^\s*(?:\d{1,2}[.)]|(?:step|පියවර)\s*\d{1,2}\s*[:.)-]?)\s*/iu', '', self::clean(trim((string) ($step['title'] ?? '')))),
            // Lines the model chained with " | " are shown one under the other.
            'work' => preg_replace('/\s+\|\s+/u', "\n", self::clean(trim((string) ($step['work'] ?? '')))),
            'note' => self::clean(trim((string) ($step['note'] ?? ''))),
        ])->filter(fn ($step) => $step['title'] !== '' || $step['work'] !== '' || $step['note'] !== '')->values()->all();
    }

    /**
     * The whole answer as plain text (kept as the message content: the conversation history the AI sees, the
     * translation input, and what older screens show).
     */
    public static function compose(string $intro, array $steps, ?string $check, ?string $tryThis, string $language): string
    {
        $parts = $intro !== '' ? [$intro] : [];
        if ($steps) {
            $parts[] = collect($steps)->values()->map(fn ($step, $i) => trim(($i + 1).'. '.$step['title']
                .($step['work'] !== '' ? "\n   ".$step['work'] : '').($step['note'] !== '' ? "\n   ".$step['note'] : '')))->implode("\n");
        }
        if ($check) {
            $parts[] = self::text($language, 'පරීක්ෂා කිරීම: ', 'Check: ', 'Check karamu: ').$check;
        }
        if ($tryThis) {
            $parts[] = self::text($language, 'උත්සාහ කරන්න: ', 'Try this: ', 'Try karanna: ').$tryThis;
        }

        return implode("\n\n", $parts);
    }

    /**
     * Strip Markdown the model sometimes adds anyway (**bold**, # headings), and put numbered steps that were run
     * together in one paragraph ("… = 8. 2. Add …") on their own lines.
     */
    public static function clean(string $text): string
    {
        $text = preg_replace(['/\*\*(.+?)\*\*/u', '/^#{1,6}\s*/mu', '/^\s*[-*]\s+(?=\S)/mu'], ['$1', '', '• '], $text);
        if (! preg_match('/^\s*2\.\s/mu', $text)) {
            $text = preg_replace('/(?<=[.!?:✔])[ \t]+(?=\d{1,2}\.\s+\D)/u', "\n", $text);
        }

        return $text;
    }

    /** Whether a written final answer contains the exact value ("x = 4" vs "4", "5/4" vs "1 1/4" vs "1.25"). */
    public static function sameValue(string $written, string $exact): bool
    {
        $values = function (string $text): array {
            $text = strtr($text, ['−' => '-', '–' => '-']);
            preg_match_all('/-?\d+\s+\d+\/\d+|-?\d+(?:\.\d+)?\/\d+(?:\.\d+)?|-?\d+(?:\.\d+)?/', $text, $m);

            return array_map(function ($token) {
                if (preg_match('/^(-?\d+)\s+(\d+)\/(\d+)$/', $token, $p)) {
                    return (float) $p[1] + ($p[1] < 0 ? -1 : 1) * $p[2] / $p[3];
                }
                if (str_contains($token, '/')) {
                    [$a, $b] = explode('/', $token);

                    return (float) $b == 0.0 ? NAN : (float) $a / (float) $b;
                }

                return (float) $token;
            }, $m[0]);
        };
        $target = $values($exact)[0] ?? null;
        if ($target === null) {
            return true;
        }
        foreach ($values($written) as $value) {
            if (abs($value - $target) < 1e-6) {
                return true;
            }
        }

        return false;
    }

    /**
     * Citable material: textbook pages S1…, question-bank questions Q1…, teacher materials M1….
     *
     * @return list<array<string, mixed>>
     */
    private function sources(array $knowledge): array
    {
        $sources = $knowledge['pages']->values()->map(fn ($page, $i) => $this->pageSource($page, 'S'.($i + 1)))->all();
        foreach ($knowledge['bank'] as $i => $q) {
            $sources[] = ['id' => 'Q'.($i + 1), 'kind' => 'question', 'questionId' => $q['id'], 'grade' => $knowledge['lesson']['grade'] ?? null,
                'chapter' => $knowledge['chapter'], 'label' => mb_substr($q['promptEn'] ?: $q['prompt'], 0, 90), 'labelSi' => mb_substr($q['prompt'], 0, 90)];
        }
        foreach ($knowledge['materials'] as $i => $m) {
            $sources[] = ['id' => 'M'.($i + 1), 'kind' => $m['kind'], 'materialId' => $m['id'], 'grade' => $knowledge['lesson']['grade'] ?? null,
                'chapter' => $knowledge['chapter'], 'label' => $m['title'], 'labelSi' => $m['title']];
        }

        return $sources;
    }

    private function pageSource(object $page, string $id): array
    {
        $chapter = DB::table('syllabus_chapters')->where('grade', $page->grade)->where('number', $page->chapter_number)->first();
        $si = DB::table('topics')->where('grade', $page->grade)->where('chapter_number', $page->chapter_number)->value('title');
        $part = preg_match('/p(\d)/', $page->part, $m) ? (int) $m[1] : 1;
        $medium = str_starts_with($page->part, 'si') ? 'si' : 'en';

        return [
            'id' => $id, 'kind' => 'page', 'grade' => (int) $page->grade, 'chapter' => (int) $page->chapter_number, 'page' => (int) $page->page, 'part' => $part,
            'medium' => $medium, 'lessonName' => $chapter->title_en ?? "Lesson {$page->chapter_number}", 'lessonNameSi' => $si,
            'label' => str_contains($page->part, '-m') ? sprintf('Term 1 module, Grade %d · Lesson %d %s · page %d', $page->grade, $page->chapter_number,
                $medium === 'si' ? ($si ?? '') : ($chapter->title_en ?? ''), $page->page) : sprintf('%s textbook, Grade %d · Lesson %d %s · Part %d, page %d', $medium === 'si' ? 'Sinhala-medium' : 'English-medium',
                $page->grade, $page->chapter_number, $medium === 'si' ? ($si ?? '') : ($chapter->title_en ?? ''), $part, $page->page),
        ];
    }

    /* ------------------------------------------------------------------ answer without AI */

    private function fromMaterial(string $question, string $language, array $knowledge, array $sources): array
    {
        $parts = [];
        $final = null;
        $used = [];
        $steps = [];
        $check = null;
        if ($knowledge['attachment'] ?? null) {
            $parts[] = self::text($language, 'උඩුගත කළ රූප සහ ගොනු කියවීමට AI ගුරුවරයා සක්‍රිය විය යුතුය. කරුණාකර ගැටලුව ලියා අසන්න.',
                'Reading uploaded images and files needs the AI tutor. Please type the problem instead.',
                'Upload karapu photo kiyawanna AI tutor eka on wenna one. Prashnaya type karala ahanna.');
        }
        if ($solved = $knowledge['verified']) {
            $parts[] = self::text($language, 'මෙන්න පියවරෙන් පියවර විසඳුම:', 'Here is the step-by-step working:', 'Me thiyenne step by step widihata:');
            // The solver's lines become steps: "Rule: maths" gives a title and a work line; the answer line is shown
            // in the answer box and the check line as the check.
            foreach ($solved['steps'] as $line) {
                if (preg_match('/^(?:පිළිතුර|Answer|Uththaraya)\s*:/iu', $line)) {
                    continue;
                }
                if (preg_match('/^(?:පරීක්ෂාව|Check)\s*:\s*(.+)$/iu', $line, $m)) {
                    $check = $m[1];

                    continue;
                }
                $number = count($steps) + 1;
                $label = self::text($language, "පියවර $number", "Step $number", "Step $number");
                $steps[] = preg_match('/^(.{3,60}?):\s*(.*\d.*)$/u', $line, $m) ? ['title' => $m[1], 'work' => $m[2], 'note' => '']
                    : (preg_match('/[=×÷+]/u', $line) && preg_match('/\d/', $line) ? ['title' => $label, 'work' => $line, 'note' => '']
                        : ['title' => $label, 'work' => '', 'note' => $line]);
            }
            $final = $solved['answer'];
        } elseif ($exact = $knowledge['exact']) {
            $index = array_search($exact['id'], array_column($knowledge['bank'], 'id'), true);
            $answer = $language === 'en' && $exact['answerEn'] ? $exact['answerEn'] : $exact['answer'];
            $explanation = in_array($language, ['en', 'singlish'], true) && $exact['explanationEn'] ? $exact['explanationEn'] : ($exact['explanation'] ?: $exact['explanationEn']);
            $parts[] = self::text($language, "පිළිතුර: $answer", "Answer: $answer", "Uththaraya: $answer");
            if ($explanation) {
                $parts[] = self::text($language, 'පැහැදිලි කිරීම:', 'Explanation:', 'Explanation eka:')."\n".$explanation;
            }
            $final = $answer;
            $used[] = 'Q'.($index + 1);
        }

        $top = $knowledge['pages']->first();
        $lesson = $knowledge['lesson'];
        if ($lesson && ! $solved && ! $knowledge['exact']) {
            $name = $language === 'en' || ! $lesson['titleSi'] ? $lesson['title'] : $lesson['titleSi'];
            $parts[] = self::text($language, "මෙය {$lesson['grade']} ශ්‍රේණියේ \"$name\" පාඩමට අයත් වේ.", "This is from the Grade {$lesson['grade']} lesson \"$name\".",
                "Meka Grade {$lesson['grade']} \"{$lesson['title']}\" padame thiyenawa.");
            if ($lesson['objectives']) {
                $parts[] = self::text($language, 'මෙම පාඩමෙන් ඔබ ඉගෙන ගන්නේ:', 'In this lesson you learn to:', 'Me padamen oya igena ganne:');
                $parts[] = collect($lesson['objectives'])->take(4)->map(fn ($line) => '• '.$line)->implode("\n");
            }
        }
        if ($top && ! $solved && ! $knowledge['exact']) {
            // Quote the Sinhala-medium book for a Sinhala reply, the English-medium book otherwise.
            $sinhala = in_array($language, ['si', 'both'], true);
            $indexed = $knowledge['pages']->values()->map(fn ($page, $i) => [$i, $page]);
            $preferred = $indexed->filter(fn ($item) => str_starts_with($item[1]->part, 'si') === $sinhala)->values();
            $chosen = ($preferred->isNotEmpty() ? $preferred : $indexed)->take(2);
            $key = self::keySentences($chosen->map(fn ($item) => $item[1]), 3);
            if ($key) {
                $medium = str_starts_with($chosen->first()[1]->part, 'si');
                $parts[] = self::text($language, $medium ? 'පෙළපොතේ අදාළ කොටස:' : 'පෙළපොතේ (ඉංග්‍රීසි මාධ්‍ය) අදාළ කොටස:', 'From the textbook:',
                    $medium ? 'Textbook eke thiyena widihata:' : 'Textbook eke (English medium) thiyena widihata:');
                $parts[] = $key;
                $used[] = 'S'.($chosen->first()[0] + 1);
            }
            $read = collect($sources)->firstWhere('id', $key ? end($used) : 'S1') ?? $sources[0];
            $parts[] = self::text($language, 'වැඩි විස්තර සඳහා: '.$read['label'], 'Read more: '.$read['label'], 'Wadi wisthara: '.$read['label']);
        }
        if (! $parts) {
            $parts[] = self::text($language, 'මෙම ප්‍රශ්නයට ගැළපෙන පාඩමක් සොයා ගත නොහැකි විය. පාඩමක් තෝරා, හෝ ගණිත වචනයක් (උදා: භාග, වර්ගඵලය) එක් කර නැවත අසන්න.',
                'I couldn’t find a matching lesson. Choose a lesson, or include a maths word (for example fractions or area).',
                'Match wena padamak hoyaganna bari una. Padamak select karala, nathnam math wachanayak (udaharanayak widihata bhaga, area) ekka ahanna.');
        }
        $cited = collect($sources)->whereIn('id', $used)->values()->all();
        $intro = implode("\n\n", $parts);

        return [
            'answer' => self::compose($intro, $steps, $check, null, $language),
            'intro' => $intro,
            'steps' => $steps,
            'check' => $check,
            'tryThis' => null,
            'finalAnswer' => $final,
            'sources' => $cited ?: ($top ? array_slice($sources, 0, 1) : []),
            'followUps' => ($top || $lesson) ? [self::text($language, 'මේ පාඩමෙන් උදාහරණයක් දෙන්න', 'Give me an example from this lesson', 'Me padamen udaharanayak denna'),
                self::text($language, 'මට පුහුණු වීමට ප්‍රශ්නයක් දෙන්න', 'Give me a practice question', 'Practice karanna prashnayak denna')] : [],
            'mode' => self::MODE_TEXTBOOK,
            'lesson' => $knowledge['chapter'] ?? $top?->chapter_number,
        ];
    }

    /** The most useful sentences on the top pages: definitions, rules and formulas. */
    private static function keySentences($pages, int $count): string
    {
        $sentences = $pages->take(2)->flatMap(fn ($page) => preg_split('/(?<=[.!?])\s+|\n{2,}/', preg_replace('/\n(?!\n)/', ' ', $page->text)))
            ->map(fn ($s) => trim(str_replace('??', '', $s)))
            ->filter(fn ($s) => mb_strlen($s) > 30 && mb_strlen($s) < 320
                && (preg_match_all('/\b[a-zA-Z]{3,}\b/', $s) >= 6 || preg_match_all('/[\x{0D80}-\x{0DFF}\x{200D}]{2,}/u', $s) >= 5)
                && preg_match_all('/\(\w\)/', $s) < 2)
            ->unique(fn ($s) => mb_strtolower(preg_replace('/\W+/u', '', $s)));
        $ranked = $sentences->sortByDesc(fn ($s) => preg_match_all('/\b(is called|is known as|is defined|means|formula|rule|always|equal to|=)\b/i', $s))->take($count);

        return $ranked->map(fn ($s) => '“'.$s.'”')->implode("\n");
    }

    private static function text(string $language, string $si, string $en, string $singlish): string
    {
        return match ($language) { 'si' => $si, 'singlish' => $singlish, 'both' => "$si\n$en", default => $en };
    }
}
