<?php

namespace App\Domain\Tutor;

use Illuminate\Support\Facades\DB;

/**
 * Builds the tutor's syllabus knowledge base from the Grade 9–11 textbook text files
 * (textbooks/grade-N/text/en-p*.txt, one page per form feed). Each chapter starts on a page whose first lines
 * are "<number>   <Title>" followed by "By studying this lesson, you will be able to …" (the objectives).
 *
 * The Sinhala-medium books (grade-N/g*-sinhala-part*.pdf) are typeset in the legacy FM fonts. Their text is
 * extracted with `pdftotext -raw -enc Latin1` into text/si-p*.latin1.txt (done here when pdftotext is available)
 * and converted to Unicode by FmSinhala; those pages are stored as parts "si-p1", "si-p2" … next to the English
 * ones, with lessons found from "මෙම පාඩම අධ්‍යයනය කිරීමෙන් …" openings.
 */
final class SyllabusImporter
{
    /** @return array<int, array{chapters: int, pages: int}> per grade */
    public function import(string $root, ?array $grades = null): array
    {
        $summary = [];
        foreach ($grades ?? \App\Domain\Grades::ALL as $grade) {
            // A term module of the new syllabus replaces the grade's textbooks.
            if (is_file($module = rtrim($root, '/\\')."/grade-$grade/text/module.json")) {
                $summary[$grade] = $this->importModule($grade, $module);

                continue;
            }
            $files = collect(glob(rtrim($root, '/\\')."/grade-$grade/text/en-p*.txt") ?: [])
                ->filter(fn ($file) => preg_match('/en-p\d+\.txt$/', $file))->sort()->values();
            if ($files->isEmpty()) {
                continue;
            }
            $chapters = [];
            $pages = [];
            $seen = [];
            $current = null;
            // Official English lesson names from the curriculum import (same numbering as the textbook).
            $names = DB::table('topics')->where('grade', $grade)->whereNotNull('chapter_number')->whereNotNull('title_en')
                ->pluck('title_en', 'chapter_number');
            foreach ($files as $file) {
                if ($names->isNotEmpty() && count($chapters) >= $names->count()) {
                    break; // the earlier file already held every lesson (later part files repeat it)
                }
                $part = basename($file, '.txt');
                foreach (explode("\f", (string) file_get_contents($file)) as $index => $raw) {
                    // The PDF text has stray invalid bytes (symbol fonts); make it valid UTF-8 before any /u regex.
                    $raw = str_replace("\u{FFFD}", '', mb_scrub($raw, 'UTF-8'));
                    $text = self::clean($raw);
                    // Some part-1 files already hold the later parts; a page seen before is skipped.
                    $key = md5(preg_replace('/\s+/u', '', mb_strtolower($text)));
                    if (mb_strlen($text) < 40 || isset($seen[$key])) {
                        continue;
                    }
                    $seen[$key] = true;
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
            $sinhala = $this->sinhalaPages($root, $grade, $pages, array_keys($chapters));
            $pages = [...$pages, ...$sinhala];
            DB::transaction(function () use ($grade, $chapters, $pages) {
                DB::table('syllabus_pages')->where('grade', $grade)->delete();
                DB::table('syllabus_chapters')->where('grade', $grade)->delete();
                DB::table('syllabus_chapters')->insert(array_values($chapters));
                foreach (array_chunk($pages, 100) as $chunk) {
                    DB::table('syllabus_pages')->insert($chunk);
                }
            });
            $summary[$grade] = ['chapters' => count($chapters), 'pages' => count($pages) - count($sinhala), 'sinhalaPages' => count($sinhala)];
        }

        return $summary;
    }

    /** module.json: chapters (number, titleEn, objectives, firstPage, lastPage) and pages (chapter, part, page, text). */
    private function importModule(int $grade, string $file): array
    {
        $data = json_decode((string) file_get_contents($file), true, 512, JSON_THROW_ON_ERROR);
        $chapters = array_map(fn ($c) => ['grade' => $grade, 'number' => $c['number'], 'title_en' => $c['titleEn'], 'objectives' => $c['objectives'],
            'part' => 'si-m1', 'first_page' => $c['firstPage'], 'last_page' => $c['lastPage']], $data['chapters']);
        $pages = array_map(fn ($p) => ['grade' => $grade, 'part' => $p['part'], 'page' => $p['page'], 'chapter_number' => $p['chapter'],
            'text' => $p['text'], 'search_text' => mb_strtolower($p['text'])], $data['pages']);
        DB::transaction(function () use ($grade, $chapters, $pages) {
            DB::table('syllabus_pages')->where('grade', $grade)->delete();
            DB::table('syllabus_chapters')->where('grade', $grade)->delete();
            DB::table('syllabus_chapters')->insert($chapters);
            foreach (array_chunk($pages, 100) as $chunk) {
                DB::table('syllabus_pages')->insert($chunk);
            }
        });
        $sinhala = count(array_filter($pages, fn ($page) => str_starts_with($page['part'], 'si')));

        return ['chapters' => count($chapters), 'pages' => count($pages) - $sinhala, 'sinhalaPages' => $sinhala];
    }

    /**
     * Sinhala-medium pages of one grade, converted from the FM font to Unicode. A lesson opens on the page with
     * "මෙම පාඩම අධ්‍යයනය කිරීමෙන්"; its number is the "N Title" line just above (otherwise the next number).
     *
     * @param  list<array>  $englishPages  this grade's English pages (their words are kept as English)
     * @param  list<int>  $chapters  lesson numbers found in the English book
     * @return list<array>
     */
    private function sinhalaPages(string $root, int $grade, array $englishPages, array $chapters): array
    {
        $dir = rtrim($root, '/\\')."/grade-$grade";
        foreach (glob("$dir/g$grade-sinhala-part*.pdf") ?: [] as $pdf) {
            $part = preg_match('/part(\d+)\.pdf$/', $pdf, $m) ? (int) $m[1] : 1;
            $target = "$dir/text/si-p$part.latin1.txt";
            if (! is_file($target) && self::pdftotext()) {
                @mkdir(dirname($target), 0777, true);
                exec(sprintf('%s -raw -enc Latin1 %s %s', self::pdftotext(), escapeshellarg($pdf), escapeshellarg($target)));
            }
        }
        $files = collect(glob("$dir/text/si-p*.latin1.txt") ?: [])->sort()->values();
        if ($files->isEmpty()) {
            return [];
        }
        $english = [];
        foreach ($englishPages as $page) {
            foreach (preg_split('/[^a-z]+/', $page['search_text'], -1, PREG_SPLIT_NO_EMPTY) as $word) {
                if (strlen($word) >= 4) {
                    $english[$word] = true;
                }
            }
        }
        $known = array_flip($chapters);
        $pages = [];
        $current = null;
        foreach ($files as $file) {
            $part = 'si-p'.(preg_match('/si-p(\d+)/', $file, $m) ? $m[1] : '1');
            foreach (explode("\f", (string) file_get_contents($file)) as $index => $raw) {
                $text = FmSinhala::fromLatin1($raw, $english);
                $lines = array_values(array_filter(array_map(fn ($line) => trim(preg_replace('/[ \t]+/u', ' ', $line)), explode("\n", $text)),
                    fn ($line) => $line !== ''));
                $page = isset($lines[0]) && preg_match('/^\d{1,3}$/', $lines[0]) ? (int) $lines[0] : $index + 1;
                $opening = null;
                foreach ($lines as $i => $line) {
                    // "මෙම පාඩම ඉගෙනීමෙන් ඔබට" (Grades 9–11), "… අධ්‍යයනය කිරීමෙන් ඔබට", "… අධ්‍යනයෙන් ඔබට"
                    if (preg_match('/^මෙම\s+(?:පාඩම|පරිච්ඡේදය)\s+(?:ඉගෙනීමෙන්|අධ්‍යයනය\s+කිරීමෙන්|අධ්‍යයනයෙන්|අධ්‍යනයෙන්)/u', $line)) {
                        $opening = $i;
                        break;
                    }
                }
                if ($opening !== null) {
                    $number = null;
                    for ($i = $opening - 1; $i >= max(0, $opening - 4); $i--) {
                        if (preg_match('/^(\d{1,2})(?:\s+\S.*)?$/u', $lines[$i], $m) && (int) $m[1] > 0 && (int) $m[1] <= 60) {
                            $number = (int) $m[1];
                            break;
                        }
                    }
                    $continues = preg_match('/II\s*කොටස|\(II\)/u', implode(' ', array_slice($lines, 0, $opening)));
                    $next = $continues && $current ? $current : ($current ?? 0) + 1;
                    // Trust the printed number when it is a lesson of this grade a small step ahead (page numbers
                    // and figure labels also sit near the opening).
                    // The next lesson the English book has also counts (a book may skip numbers).
                    $nextKnown = collect(array_keys($known))->filter(fn ($n) => $n >= $next)->min();
                    $current = ($number && isset($known[$number]) && $number >= $next && ($number <= $next + 2 || $number === $nextKnown))
                        ? $number : $next;
                }
                if ($current === null) {
                    continue; // front matter before lesson 1
                }
                // Drop the footer ("නොමිලේ බෙදා හැරීම සඳහා") and the page-number / decoration lines at the top.
                $body = array_filter($lines, fn ($line) => ! preg_match('/^(?:\d{1,3}|[+×÷\s]+|\d(?:\s\d)*)$|නොමිලේ\s+බෙදා\s+හැරීම/u', $line));
                $clean = mb_substr(implode("\n", $body), 0, 6000);
                if (mb_strlen($clean) < 40) {
                    continue;
                }
                $pages[] = ['grade' => $grade, 'part' => $part, 'page' => $page, 'chapter_number' => $current,
                    'text' => $clean, 'search_text' => mb_strtolower($clean)];
            }
        }

        return $pages;
    }

    private static function pdftotext(): ?string
    {
        static $path = false;
        if ($path === false) {
            $path = null;
            foreach (['pdftotext', '/usr/bin/pdftotext', 'C:/Program Files/Git/mingw64/bin/pdftotext.exe'] as $candidate) {
                exec(escapeshellarg($candidate).' -v 2>&1', $out, $code);
                if ($code === 0 || str_contains(implode(' ', $out), 'pdftotext')) {
                    $path = escapeshellarg($candidate);
                    break;
                }
            }
        }

        return $path;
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
