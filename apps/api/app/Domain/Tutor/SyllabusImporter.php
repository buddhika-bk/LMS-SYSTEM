<?php

namespace App\Domain\Tutor;

use Illuminate\Support\Facades\DB;

/**
 * Builds the tutor's syllabus knowledge base from the Grade 6–11 textbook text files
 * (textbooks/grade-N/text/en-p*.txt, one page per form feed). Each chapter starts on a page whose first lines
 * are "<number>   <Title>" followed by "By studying this lesson, you will be able to …" (the objectives).
 *
 * The Sinhala-medium text files use the legacy FM font encoding, not Unicode, so they cannot be searched;
 * the English-medium books cover the same syllabus page for page, and the tutor answers in the student's
 * language from them (lesson names in Sinhala come from the topics table).
 */
final class SyllabusImporter
{
    /** @return array<int, array{chapters: int, pages: int}> per grade */
    public function import(string $root, ?array $grades = null): array
    {
        $summary = [];
        foreach ($grades ?? range(6, 11) as $grade) {
            $files = collect(glob(rtrim($root, '/\\')."/grade-$grade/text/en-p*.txt") ?: [])->sort()->values();
            if ($files->isEmpty()) {
                continue;
            }
            $chapters = [];
            $pages = [];
            $current = null;
            // Official English lesson names from the curriculum import (same numbering as the textbook).
            $names = DB::table('topics')->where('grade', $grade)->whereNotNull('chapter_number')->whereNotNull('title_en')
                ->pluck('title_en', 'chapter_number');
            foreach ($files as $file) {
                $part = basename($file, '.txt');
                foreach (explode("\f", (string) file_get_contents($file)) as $index => $raw) {
                    // The PDF text has stray invalid bytes (symbol fonts); make it valid UTF-8 before any /u regex.
                    $raw = str_replace("\u{FFFD}", '', mb_scrub($raw, 'UTF-8'));
                    $text = self::clean($raw);
                    if (mb_strlen($text) < 40) {
                        continue;
                    }
                    $page = self::pageNumber($raw) ?? ($index + 1);
                    if ($start = self::chapterStart($raw, $current)) {
                        [$number, $title] = $start;
                        $title = $names[$number] ?? $title ?? "Chapter $number";
                        if (! isset($chapters[$number]) && ($current === null || $number > $current)) {
                            $current = $number;
                            $chapters[$number] = ['grade' => $grade, 'number' => $number, 'title_en' => mb_substr($title, 0, 180),
                                'objectives' => self::objectives($raw), 'part' => $part, 'first_page' => $page, 'last_page' => $page];
                        }
                    }
                    if ($current === null) {
                        continue; // front matter before chapter 1
                    }
                    $chapters[$current]['last_page'] = max($chapters[$current]['last_page'], $page);
                    $pages[] = ['grade' => $grade, 'part' => $part, 'page' => $page, 'chapter_number' => $current,
                        'text' => $text, 'search_text' => mb_strtolower($text)];
                }
            }
            DB::transaction(function () use ($grade, $chapters, $pages) {
                DB::table('syllabus_pages')->where('grade', $grade)->delete();
                DB::table('syllabus_chapters')->where('grade', $grade)->delete();
                DB::table('syllabus_chapters')->insert(array_values($chapters));
                foreach (array_chunk($pages, 100) as $chunk) {
                    DB::table('syllabus_pages')->insert($chunk);
                }
            });
            $summary[$grade] = ['chapters' => count($chapters), 'pages' => count($pages)];
        }

        return $summary;
    }

    /**
     * [number, title|null] when this page opens a chapter. The number is printed just above the objectives
     * (alone, or before the title). A "(Part II)" page continues the previous chapter; a page with no number
     * gets the next number.
     */
    public static function chapterStart(string $raw, ?int $previous = null): ?array
    {
        if (! preg_match('/^(.*?)By\s+studying\s+this\s+(?:lesson|chapter)/is', $raw, $head)) {
            return null;
        }
        $lines = array_values(array_filter(array_map(fn ($line) => trim(preg_replace('/\s+/', ' ', $line)), explode("\n", $head[1])), fn ($line) => $line !== ''));
        $lines = array_slice($lines, -6);
        $number = null;
        $title = [];
        foreach ($lines as $line) {
            if (preg_match('/^(\d{1,2})(?:\s+(.*))?$/u', $line, $m)) {
                $number = (int) $m[1];
                $rest = trim(preg_replace('/\(Part\s+[IVX]+\)/i', '', $m[2] ?? ''));
                $title = $rest !== '' ? [$rest] : [];
            } elseif (preg_match('/^[A-Z][\p{L}\p{N} ,\'’\-()&]{1,100}$/u', $line) && ! preg_match('/^\(?Part\s+[IVX]+\)?$/i', $line)) {
                $title[] = $line;
            }
        }
        $continues = preg_match('/\(Part\s+(II|III|IV)\)/i', $head[1]);
        if ($number === null) {
            $number = $continues && $previous ? $previous : ($previous ?? 0) + 1;
        }
        $title = trim(implode(' ', $title));

        return [$number, $title !== '' ? mb_substr($title, 0, 180) : null];
    }

    private static function objectives(string $raw): ?string
    {
        if (! preg_match('/be\s+able\s+to\s*,?(.+?)(?:\n\s*\d+\.\d+\s|\n\s*(?:Exercise|Activity)\b|$)/is', $raw, $m)) {
            return null;
        }
        $items = collect(preg_split('/\n+/', $m[1]))->map(fn ($line) => trim(preg_replace('/^[\s\x{2022}\x{25CF}\x{F0B7}\-*?•●]+/u', '', $line)))
            ->filter(fn ($line) => mb_strlen($line) > 3)->take(12);

        return $items->isEmpty() ? null : mb_substr($items->implode("\n"), 0, 1500);
    }

    private static function pageNumber(string $raw): ?int
    {
        if (preg_match('/For\s+free\s+distribution\s+(\d{1,3})\b/i', $raw, $m) || preg_match('/\b(\d{1,3})\s+For\s+free\s+distribution/i', $raw, $m)) {
            return (int) $m[1];
        }

        return null;
    }

    private static function clean(string $raw): string
    {
        $lines = [];
        foreach (explode("\n", $raw) as $line) {
            $line = trim(preg_replace('/[ \t]+/', ' ', $line));
            if ($line === '' || preg_match('/^(\d{1,3}\s+)?For free distribution(\s+\d{1,3})?$/i', $line)) {
                continue;
            }
            $lines[] = $line;
        }

        return mb_substr(implode("\n", $lines), 0, 6000);
    }
}
