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
     * @return array{answer: string, finalAnswer: ?string, sources: list<array>, followUps: list<string>, mode: string, lesson: ?int}
     */
    public function answer(int $institutionId, int $grade, ?int $chapter, string $question, string $language, array $history = []): array
    {
        $context = collect($history)->where('role', 'user')->take(-2)->pluck('content')->implode(' ');
        $knowledge = $this->knowledge->gather($institutionId, $grade, $chapter, $question, $context, $language);
        $sources = $this->sources($knowledge);

        if ($provider = self::provider()) {
            try {
                $system = TutorPrompt::system($grade, $language);
                $prompt = TutorPrompt::question($grade, $chapter, $knowledge, $sources, $question, $language);
                $reply = $provider === 'gemini'
                    ? $this->askGemini($system, $prompt, $history, self::isProblem($question))
                    : $this->askClaude($system, $prompt, $history, $language);

                return $this->finish($reply, $sources, $knowledge);
            } catch (AnthropicException|\RuntimeException $error) {
                Log::warning('Math tutor AI request failed; answering from the textbook.', ['message' => $error->getMessage()]);
            }
        }

        return $this->fromMaterial($question, $language, $knowledge, $sources);
    }

    /** Questions with numbers or "solve / find" words get deeper reasoning than concept questions. */
    public static function isProblem(string $question): bool
    {
        return (bool) preg_match('/\d|solve|calculate|find|simplify|wisadanna|wisadanne|hoyanna|ganan|විසඳ|සොයන්න|ගණනය|සුළු කරන්න/iu', $question);
    }

    /* ------------------------------------------------------------------ Gemini */

    private function askGemini(string $system, string $prompt, array $history, bool $problem): array
    {
        $turns = [];
        foreach (array_slice($history, -8) as $turn) {
            $turns[] = ['role' => $turn['role'] === 'assistant' ? 'model' : 'user', 'text' => mb_substr($turn['content'], 0, 4000)];
        }
        $turns[] = ['role' => 'user', 'text' => $prompt];
        $thinking = (string) config($problem ? 'learning.gemini_thinking_solve' : 'learning.gemini_thinking', $problem ? 'high' : 'low');
        $result = (new GeminiClient)->generate($system, $turns, self::GEMINI_SCHEMA, 16000, $thinking);

        return self::parse($result['text']);
    }

    private const GEMINI_SCHEMA = [
        'type' => 'OBJECT',
        'properties' => [
            'answer' => ['type' => 'STRING', 'description' => 'The full step-by-step explanation for the student, in the reply language.'],
            'finalAnswer' => ['type' => 'STRING', 'description' => 'Only the final result (for example "x = 4"), or "" for a concept question.'],
            'sources' => ['type' => 'ARRAY', 'items' => ['type' => 'STRING'], 'description' => 'IDs like "S1", "Q2", "M1" of the material used.'],
            'followUps' => ['type' => 'ARRAY', 'items' => ['type' => 'STRING'], 'description' => 'Up to three short next questions, in the reply language.'],
            'lesson' => ['type' => 'INTEGER', 'description' => 'The lesson number in the student\'s grade, or 0.'],
        ],
        'required' => ['answer', 'finalAnswer', 'sources', 'followUps', 'lesson'],
        'propertyOrdering' => ['answer', 'finalAnswer', 'sources', 'followUps', 'lesson'],
    ];

    /* ------------------------------------------------------------------ Claude */

    private function askClaude(string $system, string $prompt, array $history, string $language): array
    {
        $client = new Client(apiKey: config('learning.anthropic_key'));
        $messages = [];
        foreach (array_slice($history, -8) as $turn) {
            $messages[] = ['role' => $turn['role'] === 'assistant' ? 'assistant' : 'user', 'content' => mb_substr($turn['content'], 0, 4000)];
        }
        $messages[] = ['role' => 'user', 'content' => $prompt];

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
            'answer' => ['type' => 'string', 'description' => 'The full step-by-step explanation for the student, in the reply language.'],
            'finalAnswer' => ['type' => 'string', 'description' => 'Only the final result (for example "x = 4"), or "" for a concept question.'],
            'sources' => ['type' => 'array', 'items' => ['type' => 'string'], 'description' => 'IDs like "S1", "Q2", "M1" of the material used.'],
            'followUps' => ['type' => 'array', 'items' => ['type' => 'string'], 'description' => 'Up to three short next questions, in the reply language.'],
            'lesson' => ['type' => 'integer', 'description' => 'The lesson number in the student\'s grade, or 0.'],
        ],
        'required' => ['answer', 'finalAnswer', 'sources', 'followUps', 'lesson'],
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

    private function finish(array $data, array $sources, array $knowledge): array
    {
        $cited = collect($data['sources'] ?? [])->filter(fn ($id) => is_string($id))->map(fn ($id) => strtoupper(trim($id, '[] ')))->unique();
        $used = collect($sources)->whereIn('id', $cited->all())->values()->all();
        $final = is_string($data['finalAnswer'] ?? null) ? trim($data['finalAnswer']) : '';
        // An answer the system calculated exactly is never replaced by a different one.
        if (($verified = $knowledge['verified']) && $final !== '' && ! self::sameValue($final, $verified['answer'])) {
            Log::info('Math tutor final answer corrected to the exact result.', ['model' => $final, 'exact' => $verified['answer']]);
            $final = $verified['answer'];
        }

        return [
            'answer' => self::clean(trim($data['answer'])),
            'finalAnswer' => $final !== '' ? $final : null,
            'sources' => $used ?: array_slice(collect($sources)->where('kind', 'page')->values()->all(), 0, 1),
            'followUps' => collect($data['followUps'] ?? [])->filter(fn ($item) => is_string($item) && trim($item) !== '')->map(fn ($item) => trim($item))->take(3)->values()->all(),
            'mode' => self::MODE_AI,
            'lesson' => is_int($data['lesson'] ?? null) && $data['lesson'] > 0 ? $data['lesson'] : $knowledge['chapter'],
        ];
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

        return [
            'id' => $id, 'kind' => 'page', 'grade' => (int) $page->grade, 'chapter' => (int) $page->chapter_number, 'page' => (int) $page->page, 'part' => $part,
            'lessonName' => $chapter->title_en ?? "Lesson {$page->chapter_number}", 'lessonNameSi' => $si,
            'label' => sprintf('Grade %d · Lesson %d %s · Part %d, page %d', $page->grade, $page->chapter_number, $chapter->title_en ?? '', $part, $page->page),
        ];
    }

    /* ------------------------------------------------------------------ answer without AI */

    private function fromMaterial(string $question, string $language, array $knowledge, array $sources): array
    {
        $parts = [];
        $final = null;
        $used = [];
        if ($solved = $knowledge['verified']) {
            $parts[] = self::text($language, 'මෙන්න පියවරෙන් පියවර විසඳුම:', 'Here is the step-by-step working:', 'Me thiyenne step by step widihata:');
            foreach ($solved['steps'] as $i => $step) {
                $parts[] = ($i + 1).'. '.$step;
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
            $key = self::keySentences($knowledge['pages'], 3);
            if ($key) {
                $parts[] = self::text($language, 'පෙළපොතේ (ඉංග්‍රීසි මාධ්‍ය) අදාළ කොටස:', 'From the textbook:', 'Textbook eke (English medium) thiyena widihata:');
                $parts[] = $key;
                $used[] = 'S1';
            }
            $parts[] = self::text($language, 'වැඩි විස්තර සඳහා: '.$sources[0]['label'], 'Read more: '.$sources[0]['label'], 'Wadi wisthara: '.$sources[0]['label']);
        }
        if (! $parts) {
            $parts[] = self::text($language, 'මෙම ප්‍රශ්නයට ගැළපෙන පාඩමක් සොයා ගත නොහැකි විය. පාඩමක් තෝරා, හෝ ගණිත වචනයක් (උදා: භාග, වර්ගඵලය) එක් කර නැවත අසන්න.',
                'I couldn’t find a matching lesson. Choose a lesson, or include a maths word (for example fractions or area).',
                'Match wena padamak hoyaganna bari una. Padamak select karala, nathnam math wachanayak (udaharanayak widihata bhaga, area) ekka ahanna.');
        }
        $cited = collect($sources)->whereIn('id', $used)->values()->all();

        return [
            'answer' => implode("\n\n", $parts),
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
            ->filter(fn ($s) => mb_strlen($s) > 30 && mb_strlen($s) < 320 && preg_match_all('/\b[a-zA-Z]{3,}\b/', $s) >= 6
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
