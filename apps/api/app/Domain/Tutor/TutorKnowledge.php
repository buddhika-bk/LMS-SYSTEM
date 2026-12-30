<?php

namespace App\Domain\Tutor;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Everything the tutor knows about one question, gathered "notebook style" from what the system already holds
 * for the chosen grade and lesson:
 *  - the lesson itself: its English and Sinhala names and what it teaches (syllabus objectives);
 *  - the textbook pages that best match the question (SyllabusSearch), biased to the chosen lesson;
 *  - the lesson's question bank: approved questions with their checked answers and explanations
 *    (Sinhala and English). A bank question that matches the student's question gives the verified answer;
 *  - the teacher's tutes and assignments for the lesson (titles and instructions);
 *  - a result computed by LocalSolver when the question is a calculation the system can do exactly.
 */
final class TutorKnowledge
{
    public function __construct(private readonly SyllabusSearch $search = new SyllabusSearch) {}

    /**
     * @return array{pages: Collection, lesson: ?array, bank: list<array>, materials: list<array>, exact: ?array, verified: ?array, chapter: ?int}
     */
    public function gather(int $institutionId, int $grade, ?int $chapter, string $question, string $context = '', string $language = 'en'): array
    {
        $found = $this->search->search($grade, $question, $chapter, $context, $chapter ? 5 : 4, $language);
        $pages = $found['pages'];
        if ($chapter) {
            // Keep the chosen lesson first: its opening page states the key ideas, and other lessons only appear
            // when they match the question clearly better (a prerequisite from an earlier lesson).
            $opening = $this->openingPage($grade, $chapter, $language);
            if ($opening && ! $pages->contains(fn ($page) => $page->id === $opening->id)) {
                $pages = $pages->push($opening);
            }
            $pages = $pages->sortByDesc(fn ($page) => ($page->grade == $grade && $page->chapter_number == $chapter ? 4 : 0) + ($page->score ?? 0))
                ->take(5)->values();
        }
        $lessonChapter = $chapter ?? ($pages->first()?->grade == $grade ? $pages->first()?->chapter_number : null);
        $lessonChapter = $lessonChapter ? (int) $lessonChapter : null;
        $topicIds = $this->topicIds($institutionId, $grade, $lessonChapter);
        $bank = $this->bank($institutionId, $grade, $lessonChapter, $topicIds, $question);
        $exact = collect($bank)->firstWhere('exact', true);

        return [
            'pages' => $pages,
            'lesson' => $lessonChapter ? $this->lesson($grade, $lessonChapter) : null,
            'bank' => $bank,
            'materials' => $this->materials($institutionId, $topicIds),
            'exact' => $exact,
            'verified' => LocalSolver::solve($question, $language),
            'chapter' => $lessonChapter,
        ];
    }

    /** Lesson card: number, names and objectives. */
    public function lesson(int $grade, int $chapter): ?array
    {
        $row = DB::table('syllabus_chapters')->where('grade', $grade)->where('number', $chapter)->first();
        $si = DB::table('topics')->where('grade', $grade)->where('chapter_number', $chapter)->value('title');
        if (! $row && ! $si) {
            return null;
        }

        return [
            'grade' => $grade, 'chapter' => $chapter,
            'title' => $row->title_en ?? DB::table('topics')->where('grade', $grade)->where('chapter_number', $chapter)->value('title_en') ?? "Lesson $chapter",
            'titleSi' => $si,
            'objectives' => self::objectives($row->objectives ?? null),
            'pages' => $row ? [(int) $row->first_page, (int) $row->last_page] : null,
        ];
    }

    /** Every lesson of a grade, for the lesson picker. */
    public static function lessons(int $grade): array
    {
        $names = DB::table('topics')->where('grade', $grade)->whereNotNull('chapter_number')->get(['chapter_number', 'title', 'title_en', 'description'])->keyBy('chapter_number');
        $chapters = DB::table('syllabus_chapters')->where('grade', $grade)->orderBy('number')->get(['number', 'title_en', 'objectives'])->keyBy('number');
        $numbers = $chapters->keys()->merge($names->keys())->map(fn ($n) => (int) $n)->unique()->sort()->values();

        return $numbers->map(fn ($n) => [
            'chapter' => $n,
            'title' => $chapters[$n]->title_en ?? $names[$n]->title_en ?? "Lesson $n",
            'titleSi' => $names[$n]->title ?? null,
            'objectives' => self::objectives($chapters[$n]->objectives ?? null),
            'objectivesSi' => array_values(array_filter(array_map('trim', explode("\n", $names[$n]->description ?? '')), fn ($line) => preg_match('/\p{Sinhala}/u', $line) === 1)),
            'hasPages' => isset($chapters[$n]),
        ])->all();
    }

    /**
     * The lesson's "you will be able to" lines. The imported text sometimes runs on into the first section
     * ("4'1 Examining …") and its paragraph, so it stops at the first section heading.
     */
    public static function objectives(?string $text): array
    {
        // Objectives start with a small letter ("find …", "solve …") and wrap over several lines; the lesson's
        // own text starts with a section number or a capital letter, which is where the list ends.
        $lines = [];
        $open = false;
        foreach (preg_split('/\R/u', (string) $text) as $raw) {
            $raw = trim($raw);
            if ($raw === '') {
                continue;
            }
            if (! preg_match('/^\p{Ll}/u', $raw)) {
                if ($lines) {
                    break;
                }

                continue;
            }
            if ($open && $lines) {
                $lines[count($lines) - 1] .= ' '.$raw;
            } else {
                $lines[] = $raw;
            }
            $open = ! preg_match('/[.;,]$/u', $raw);
        }

        return array_slice(array_values(array_filter(array_map(fn ($line) => trim(preg_replace('/\s+/u', ' ', $line), " \t,.;"), $lines),
            fn ($line) => mb_strlen($line) > 3)), 0, 6);
    }

    /** The lesson's opening page, from the Sinhala-medium book for a Sinhala or Singlish reply. */
    private function openingPage(int $grade, int $chapter, string $language = 'en'): ?object
    {
        $first = DB::table('syllabus_chapters')->where('grade', $grade)->where('number', $chapter)->value('first_page');
        $page = DB::table('syllabus_pages')->where('grade', $grade)->where('chapter_number', $chapter)
            ->orderByRaw("(part like 'si%') ".($language === 'en' ? 'asc' : 'desc'))
            ->when($first, fn ($q) => $q->orderByRaw('page = ? desc', [$first]))->orderBy('page')
            ->first(['id', 'grade', 'part', 'page', 'chapter_number', 'text']);
        if ($page) {
            $page->score = 5;
        }

        return $page;
    }

    private function topicIds(int $institutionId, int $grade, ?int $chapter): array
    {
        if (! $chapter) {
            return [];
        }

        return DB::table('topics')->where('institution_id', $institutionId)->where('grade', $grade)->where('chapter_number', $chapter)
            ->where('approved', true)->pluck('id')->all();
    }

    /**
     * The lesson's approved questions most like the student's, with their checked answers. Words and numbers both
     * count, so "3/4 + 1/2" matches a bank question with those numbers; an almost identical one is marked exact.
     */
    private function bank(int $institutionId, int $grade, ?int $chapter, array $topicIds, string $question): array
    {
        if (! $chapter) {
            return [];
        }
        $rows = DB::table('questions')->where('institution_id', $institutionId)->where('status', 'approved')
            ->where(fn ($q) => $q->whereIn('topic_id', $topicIds ?: [0])
                ->orWhere(fn ($q) => $q->where('provenance->grade', $grade)->where('provenance->chapter', $chapter)))
            ->limit(400)->get(['id', 'type', 'format', 'prompt', 'prompt_en', 'options', 'options_en', 'answer', 'explanation', 'explanation_en']);
        if ($rows->isEmpty()) {
            return [];
        }
        $asked = self::tokens($question);
        $askedNumbers = self::numbers($question);
        $scored = $rows->map(function ($row) use ($asked, $askedNumbers) {
            $tokens = self::tokens($row->prompt.' '.$row->prompt_en);
            $overlap = $asked ? count(array_intersect($asked, $tokens)) / max(1, count(array_unique($asked))) : 0;
            $si = self::similarity($asked, self::tokens($row->prompt));
            $en = self::similarity($asked, self::tokens((string) $row->prompt_en));
            $numbers = self::numbers($row->prompt);
            $sameNumbers = $askedNumbers && $numbers === $askedNumbers;
            $row->score = $overlap + max($si, $en) + ($sameNumbers ? 1 : 0);
            $row->exact = max($si, $en) >= 0.75 && (! $askedNumbers || $sameNumbers);

            return $row;
        })->sortByDesc('score');
        // The closest questions, plus a few from the lesson so the tutor knows its style even for a general question.
        $picked = $scored->filter(fn ($row) => $row->score > 0.25)->take(5);
        if ($picked->count() < 3) {
            $picked = $picked->concat($scored->reject(fn ($row) => $picked->contains('id', $row->id))->take(3 - $picked->count()));
        }

        return $picked->values()->map(fn ($row) => [
            'id' => (int) $row->id,
            'prompt' => $row->prompt, 'promptEn' => $row->prompt_en,
            'options' => json_decode((string) $row->options, true) ?: [], 'optionsEn' => json_decode((string) $row->options_en, true) ?: [],
            'answer' => $row->answer,
            'answerEn' => self::englishAnswer($row),
            'explanation' => $row->explanation, 'explanationEn' => $row->explanation_en,
            'exact' => (bool) $row->exact,
        ])->all();
    }

    /** The English option that matches the (Sinhala) correct answer of a multiple-choice question. */
    private static function englishAnswer(object $row): ?string
    {
        $options = json_decode((string) $row->options, true) ?: [];
        $english = json_decode((string) $row->options_en, true) ?: [];
        $index = array_search($row->answer, $options, true);

        return $index !== false && isset($english[$index]) ? $english[$index] : null;
    }

    /** Teacher tutes and assignments for the lesson. */
    private function materials(int $institutionId, array $topicIds): array
    {
        if (! $topicIds) {
            return [];
        }
        $tutes = DB::table('lesson_worksheets')->where('institution_id', $institutionId)->whereIn('topic_id', $topicIds)->latest('id')->limit(5)
            ->get(['id', 'title', 'kind', 'instructions'])->map(fn ($row) => ['kind' => 'tute', 'id' => (int) $row->id, 'title' => $row->title, 'details' => $row->instructions]);
        $assignments = DB::table('lesson_assignments')->where('institution_id', $institutionId)->whereIn('topic_id', $topicIds)->latest('id')->limit(5)
            ->get(['id', 'title', 'details', 'due_date', 'total_marks'])->map(fn ($row) => ['kind' => 'assignment', 'id' => (int) $row->id, 'title' => $row->title,
                'details' => trim(($row->details ?? '').($row->total_marks ? " (marks: $row->total_marks)" : ''))]);

        return $tutes->concat($assignments)->values()->all();
    }

    /** Lower-case words (any script) and numbers, without filler words. */
    public static function tokens(string $text): array
    {
        $words = preg_split('/[^\p{L}\p{M}\p{N}\/.]+/u', mb_strtolower($text), -1, PREG_SPLIT_NO_EMPTY);

        return array_values(array_filter(array_map(fn ($w) => trim($w, '.'), $words), fn ($w) => $w !== '' && (mb_strlen($w) > 1 || is_numeric($w))
            && ! in_array($w, ['the', 'of', 'is', 'a', 'an', 'and', 'what', 'how', 'to', 'in', 'find', 'කීයද', 'කුමක්ද', 'හි', 'ද', 'වේ'], true)));
    }

    private static function numbers(string $text): array
    {
        preg_match_all('/\d+(?:[.\/]\d+)?/', $text, $m);
        $numbers = $m[0];
        sort($numbers);

        return $numbers;
    }

    private static function similarity(array $a, array $b): float
    {
        if (! $a || ! $b) {
            return 0;
        }
        $a = array_unique($a);
        $b = array_unique($b);

        return count(array_intersect($a, $b)) / count(array_unique([...$a, ...$b]));
    }
}
