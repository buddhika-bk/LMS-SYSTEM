<?php

namespace App\Domain\Tutor;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Finds the textbook pages that best match a question. Questions in Sinhala or Singlish are mapped to the
 * textbook's English terms through MathGlossary and the Sinhala lesson names; a chosen lesson (or a lesson name
 * in the question) narrows the search to that chapter. Earlier grades are searched when the student's own
 * grade has no good match (prerequisite topics).
 */
final class SyllabusSearch
{
    private const STOP = ['a', 'an', 'and', 'are', 'as', 'at', 'be', 'by', 'can', 'do', 'does', 'for', 'from', 'how', 'i', 'in', 'is',
        'it', 'me', 'my', 'of', 'on', 'or', 'please', 'show', 'tell', 'that', 'the', 'this', 'to', 'what', 'when', 'where', 'which',
        'who', 'why', 'with', 'you', 'explain', 'about', 'give', 'find', 'example', 'mean', 'means', 'meaning', 'help', 'want',
        'know', 'math', 'maths', 'mathematics', 'lesson', 'question', 'answer', 'work', 'out', 'get', 'use', 'using', 'we', 'our'];

    /**
     * @return array{pages: Collection, chapters: list<int>, terms: list<string>}
     */
    public function search(int $grade, string $question, ?int $chapterHint = null, string $context = '', int $limit = 4): array
    {
        // Earlier questions in the conversation help only when this one has no maths words of its own ("and the next one?").
        $terms = $this->terms($question) ?: $this->terms($question.' '.$context);
        $chapters = array_values(array_unique(array_filter([$chapterHint, ...$this->chapterMatches($grade, $question)])));
        $pages = $this->rank($grade, $terms, $chapters, $limit);
        if (($pages->first()->score ?? 0) < 6 && $grade > 6) {
            // Look back through earlier grades for prerequisite topics.
            $earlier = collect(range($grade - 1, 6))->flatMap(fn ($g) => $this->rank($g, $terms, $this->chapterMatches($g, $question), 2))
                ->map(function ($page) { $page->score *= 0.8; return $page; });
            $pages = $pages->concat($earlier)->sortByDesc('score')->take($limit)->values();
        }

        return ['pages' => $pages, 'chapters' => $chapters, 'terms' => $terms];
    }

    /** Search terms: English words of the question plus glossary translations of Sinhala/Singlish words. */
    public function terms(string $text): array
    {
        $english = collect(preg_split('/[^a-z0-9]+/', mb_strtolower($text), -1, PREG_SPLIT_NO_EMPTY))
            ->filter(fn ($word) => mb_strlen($word) > 2 && ! in_array($word, self::STOP, true) && ! is_numeric($word));
        $glossary = collect(MathGlossary::englishTerms($text))->concat(self::notation($text));

        return $glossary->concat($english)->map(fn ($term) => mb_strtolower($term))->unique()->take(12)->values()->all();
    }

    /** Terms implied by how the maths is written: "3/4 + 1/6" is about fractions, "25%" about percentages. */
    private static function notation(string $text): array
    {
        $terms = [];
        if (preg_match('/\d+\s*\/\s*\d+/', $text)) {
            $terms[] = 'fractions';
        }
        if (str_contains($text, '%')) {
            $terms[] = 'percentage';
        }
        if (preg_match('/\d*[a-z]\s*[-+]\s*\d+\s*=|=\s*\d+\s*$/i', $text) && preg_match('/(?<![a-z])[a-z](?![a-z])/i', $text)) {
            $terms[] = 'equations';
        }
        if (preg_match('/\d+\s*\^\s*\d+|\d+²|\d+³/u', $text)) {
            $terms[] = 'indices';
        }

        return $terms;
    }

    /** Chapters whose Sinhala or English lesson name appears in the question. */
    public function chapterMatches(int $grade, string $question): array
    {
        $lower = mb_strtolower($question);
        $matches = [];
        foreach (DB::table('topics')->where('grade', $grade)->whereNotNull('chapter_number')->get(['chapter_number', 'title', 'title_en']) as $topic) {
            if (mb_strlen($topic->title) >= 3 && str_contains($lower, mb_strtolower($topic->title))) {
                $matches[] = (int) $topic->chapter_number;
            } elseif ($topic->title_en && mb_strlen($topic->title_en) >= 5 && str_contains($lower, mb_strtolower($topic->title_en))) {
                $matches[] = (int) $topic->chapter_number;
            }
        }

        return array_values(array_unique($matches));
    }

    private function rank(int $grade, array $terms, array $chapters, int $limit): Collection
    {
        if (! $terms && ! $chapters) {
            return collect();
        }
        $query = DB::table('syllabus_pages')->where('grade', $grade)
            ->where(function ($q) use ($terms, $chapters) {
                foreach ($terms as $term) {
                    $q->orWhere('search_text', 'like', '%'.$term.'%');
                }
                if ($chapters) {
                    $q->orWhereIn('chapter_number', $chapters);
                }
            });
        $candidates = $query->limit(600)->get(['id', 'grade', 'part', 'page', 'chapter_number', 'text', 'search_text']);
        if ($candidates->isEmpty()) {
            return collect();
        }
        // Rarer terms count for more (a simple inverse document frequency).
        $weights = [];
        foreach ($terms as $term) {
            $df = $candidates->filter(fn ($page) => str_contains($page->search_text, $term))->count();
            $weights[$term] = $df ? log(1 + $candidates->count() / $df) + (str_contains($term, ' ') ? 1.5 : 0) : 0;
        }
        $firstPages = DB::table('syllabus_chapters')->where('grade', $grade)->pluck('first_page', 'number');

        return $candidates->map(function ($page) use ($weights, $chapters, $firstPages) {
            $score = 0;
            foreach ($weights as $term => $weight) {
                $count = substr_count($page->search_text, $term);
                $score += $count ? $weight * (1 + log($count)) : 0;
            }
            if (in_array((int) $page->chapter_number, $chapters, true)) {
                $score += 6;
            }
            if (($firstPages[$page->chapter_number] ?? null) === $page->page) {
                $score += 1; // chapter openings define the key ideas
            }
            if (preg_match('/\b(is called|is known as|is defined|definition|formula|example)\b/i', $page->text)) {
                $score += 0.8;
            }
            $page->score = round($score, 2);
            unset($page->search_text);

            return $page;
        })->sortByDesc('score')->take($limit)->values();
    }
}
