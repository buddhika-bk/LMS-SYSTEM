<?php

namespace App\Domain\Game;

use App\Domain\Game\MiniGames\LessonTopics;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;

/**
 * Divides one grade's textbook lessons into 100 game levels and writes the plan to database/curriculum/grade-N/.
 *
 * - Every lesson gets 2–7 levels, more for longer lessons (textbook page count, capped so that answer and
 *   glossary pages at the end of a book don't count). Levels follow the textbook lesson order; the last level
 *   of each lesson is a review of the whole lesson.
 * - Every level asks 10 questions from a pool of 12 (levels 1–10: a bank of 50, rotated between students by
 *   QuizService): the lesson's hand-written textbook questions are shared out across its levels, and the rest
 *   are bilingual questions made from the lesson's topics (LessonTopics),
 *   saved into the chapter file with "generated": true so teachers can review and edit them like any other.
 * - Every level gets its own lesson game (style, bilingual name and topics) in manifest.json.
 *
 * Re-running keeps the generated questions already in the files (their keys stay stable) and only adds what
 * is missing, so existing imports are not duplicated.
 */
final class LevelPlanner
{
    public const LEVELS = 100;

    public const QUIZ_QUESTIONS = 10;

    public const POOL = 12;

    /** The first levels of every grade get a large question bank so students rarely see the same quiz. */
    public const BANK_LEVELS = 10;

    public const BANK_POOL = 50;

    private const MIN_LEVELS = 2;

    private const MAX_LEVELS = 7;

    /** Games rotate through these styles; "sort" needs a topic that has a sorting set. */
    private const STYLES = ['balloons', 'chests', 'runner', 'match', 'rockets', 'sort'];

    private const STYLE_NAMES = [
        'balloons' => ['බැලූන්', 'Balloon Pop'], 'chests' => ['නිධානය', 'Treasure Hunt'], 'runner' => ['ධාවනය', 'Runner'],
        'match' => ['ගැළපීම', 'Match'], 'rockets' => ['රොකට්', 'Rockets'], 'sort' => ['වර්ගීකරණය', 'Sorter'],
    ];

    /** Grade => chapter => LessonTopics topics that teach that textbook lesson (first = main topic). */
    public const CHAPTER_TOPICS = [
        6 => [1 => ['circle'], 2 => ['placevalue'], 3 => ['wholeops'], 4 => ['time'], 5 => ['rounding', 'placevalue'], 6 => ['rounding'],
            7 => ['angles'], 8 => ['directions', 'angles'], 9 => ['fractions'], 10 => ['sets'], 11 => ['factors'], 12 => ['planefig'],
            13 => ['decimals'], 14 => ['patterns', 'factors'], 15 => ['length'], 16 => ['volume'], 17 => ['solids'], 18 => ['algebra'],
            19 => ['algebra'], 20 => ['mass'], 21 => ['ratio'], 22 => ['data'], 23 => ['data'], 24 => ['indices'], 25 => ['area', 'perimeter']],
        7 => [1 => ['symmetry'], 2 => ['sets'], 3 => ['wholeops'], 4 => ['factors'], 5 => ['indices'], 6 => ['time'], 7 => ['parallel'],
            8 => ['integers'], 9 => ['complementary', 'angles'], 10 => ['fractions'], 11 => ['decimals'], 12 => ['algebra'], 13 => ['mass'],
            14 => ['planefig', 'triangles'], 15 => ['equations'], 16 => ['length', 'perimeter'], 17 => ['area'], 18 => ['circle'], 19 => ['volume'],
            20 => ['volume'], 21 => ['ratio'], 22 => ['percentage'], 23 => ['cartesian'], 24 => ['triangles', 'planefig'], 25 => ['solids'],
            26 => ['data'], 27 => ['scale'], 28 => ['tessellation', 'polygon'], 29 => ['probability']],
        8 => [1 => ['patterns'], 2 => ['perimeter'], 3 => ['angles', 'complementary'], 4 => ['integers'], 5 => ['algebra'], 6 => ['solids'],
            7 => ['factors'], 8 => ['sqrt'], 9 => ['mass'], 10 => ['indices'], 11 => ['symmetry'], 12 => ['triangles', 'polygon'],
            13 => ['fractions'], 14 => ['fractions'], 15 => ['decimals'], 16 => ['ratio'], 17 => ['equations'], 18 => ['percentage'],
            19 => ['sets'], 20 => ['area'], 21 => ['time'], 22 => ['volume'], 23 => ['circle'], 24 => ['bearing', 'directions'],
            25 => ['cartesian', 'integers'], 26 => ['triangles'], 27 => ['data'], 28 => ['scale'], 29 => ['probability'], 30 => ['tessellation', 'polygon']],
        9 => [1 => ['patterns', 'ap'], 2 => ['binary'], 3 => ['fractions'], 4 => ['percentage'], 5 => ['algebra'], 6 => ['factorquad', 'algebra'],
            7 => ['axioms'], 8 => ['parallel'], 9 => ['volume'], 10 => ['ratio'], 11 => ['calculator'], 12 => ['indices'],
            13 => ['scinot', 'rounding'], 14 => ['loci'], 15 => ['equations'], 16 => ['triangles'], 17 => ['algebra', 'equations'],
            18 => ['circumference'], 19 => ['pythagoras'], 20 => ['graphs'], 21 => ['inequalities'], 22 => ['sets'], 23 => ['area', 'circumference'],
            24 => ['probability'], 25 => ['polygon'], 26 => ['algfrac'], 27 => ['scale'], 28 => ['data', 'frequency']],
        10 => [1 => ['perimeter'], 2 => ['sqrt'], 3 => ['fractions'], 4 => ['binomial'], 5 => ['congruence', 'triangles'], 6 => ['area'],
            7 => ['factorquad'], 8 => ['triangles'], 9 => ['triangles', 'congruence'], 10 => ['inverse'], 11 => ['data'], 12 => ['lcmalg'],
            13 => ['algfrac'], 14 => ['percentage'], 15 => ['equations'], 16 => ['parallelogram'], 17 => ['parallelogram'], 18 => ['sets'],
            19 => ['logs'], 20 => ['logs', 'indices'], 21 => ['graphs'], 22 => ['speed'], 23 => ['algebra', 'equations'], 24 => ['ap'],
            25 => ['inequalities'], 26 => ['frequency'], 27 => ['chords'], 28 => ['loci'], 29 => ['surface', 'volume'], 30 => ['probability'],
            31 => ['circleangles'], 32 => ['scale']],
        11 => [1 => ['real'], 2 => ['indices', 'logs'], 3 => ['logs', 'indices'], 4 => ['surface'], 5 => ['volume'], 6 => ['binomial'],
            7 => ['algfrac'], 8 => ['areaparallel'], 9 => ['percentage', 'compound'], 10 => ['shares'], 11 => ['midpoint'], 12 => ['graphs'],
            13 => ['equations', 'factorquad'], 14 => ['similar'], 15 => ['data', 'frequency'], 16 => ['gp'], 17 => ['pythagoras'], 18 => ['trig'],
            19 => ['matrices'], 20 => ['inequalities'], 21 => ['cyclic'], 22 => ['tangents'], 23 => ['loci'], 24 => ['sets'], 25 => ['probability']],
    ];

    /** @return array{levels: int, chapters: int, generated: int, handwritten: int} */
    public static function write(int $grade, string $directory): array
    {
        $manifestFile = $directory.'/manifest.json';
        $manifest = self::read($manifestFile);
        $files = glob($directory.'/chapter-*.json') ?: [];
        sort($files);
        $chapters = [];
        foreach ($files as $file) {
            $chapter = self::read($file);
            $chapters[(int) $chapter['number']] = ['file' => $file, 'data' => $chapter];
        }
        ksort($chapters);
        $topics = self::CHAPTER_TOPICS[$grade] ?? throw new RuntimeException("No topic map for Grade $grade.");
        if ($missing = array_diff(array_keys($chapters), array_keys($topics))) {
            throw new RuntimeException("Grade $grade chapters without topics: ".implode(', ', $missing));
        }
        $split = self::allocate(self::weights($grade, array_keys($chapters)));

        $levels = [];
        $generated = 0;
        $handwritten = 0;
        foreach ($chapters as $number => $chapter) {
            $data = $chapter['data'];
            $parts = $split[$number];
            $own = array_values(array_filter($data['questions'] ?? [], fn ($q) => empty($q['generated'])));
            $made = array_values(array_filter($data['questions'] ?? [], fn ($q) => ! empty($q['generated'])));
            $handwritten += count($own);
            $chunks = self::chunks(array_column($own, 'key'), $parts);
            $first = count($levels) + 1;
            $need = array_sum(array_map(fn ($chunk, $i) => max(0, self::poolFor($first + $i) - count($chunk)), $chunks, array_keys($chunks)));

            // Top up the lesson's generated questions (distinct prompts where the topic allows it).
            $made = self::generate($grade, $number, $topics[$number], $made, $need);
            foreach ($made as &$question) {
                // Reviewers see which lesson and topic a generated question practises.
                $question['learningOutcome'] ??= trim($data['titleEn']).': practice ('.$question['topic'].')';
            }
            unset($question);
            $data['questions'] = [...$own, ...$made];
            file_put_contents($chapter['file'], json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)."\n");
            $generated += count($made);

            $outcomes = array_values($data['outcomes'] ?? []);
            $cursor = 0;
            foreach ($chunks as $index => $chunk) {
                $part = $index + 1;
                $review = $part === $parts;
                $keys = $chunk;
                $pool = self::poolFor(count($levels) + 1);
                // Generated questions are dealt out in turn; a topic with few distinct questions repeats across
                // levels, never within one.
                for ($tries = 0; count($keys) < $pool && $made && $tries < count($made) * 2; $tries++) {
                    $key = $made[$cursor++ % count($made)]['key'];
                    if (! in_array($key, $keys, true)) {
                        $keys[] = $key;
                    }
                }
                // Still short (tiny topic): borrow the lesson's other textbook questions.
                foreach (array_column($own, 'key') as $key) {
                    if (count($keys) >= $pool) {
                        break;
                    }
                    if (! in_array($key, $keys, true)) {
                        $keys[] = $key;
                    }
                }
                if (count($keys) < self::QUIZ_QUESTIONS) {
                    throw new RuntimeException("Grade $grade chapter $number part $part has only ".count($keys).' questions.');
                }
                $levels[] = [
                    'number' => count($levels) + 1,
                    'chapters' => [$number],
                    'part' => $part,
                    'parts' => $parts,
                    'review' => $review,
                    'outcomes' => $review ? array_keys($outcomes) : self::slice(count($outcomes), $part, $parts - 1),
                    'questionCount' => self::QUIZ_QUESTIONS,
                    'questions' => $keys,
                    'game' => self::game($grade, $data, $topics[$number], count($levels) + 1, $part, $review),
                ];
            }
        }
        if (count($levels) !== self::LEVELS) {
            throw new RuntimeException("Grade $grade plan has ".count($levels).' levels.');
        }

        $manifest['notes'] = sprintf('%d levels in textbook lesson order. Each lesson has %d–%d levels (more for longer lessons); its last level reviews the whole lesson. '
            .'Each level asks %d questions from a pool of %d (levels 1–%d: a bank of %d, rotated so students get different sets; textbook questions plus questions generated from the lesson\'s topics, marked "generated") and has its own lesson game. '
            .'Made by php artisan game:plan-levels.', self::LEVELS, self::MIN_LEVELS, self::MAX_LEVELS, self::QUIZ_QUESTIONS, self::POOL, self::BANK_LEVELS, self::BANK_POOL);
        $manifest['levels'] = $levels;
        file_put_contents($manifestFile, json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)."\n");

        return ['levels' => count($levels), 'chapters' => count($chapters), 'generated' => $generated, 'handwritten' => $handwritten];
    }

    public static function poolFor(int $level): int
    {
        return $level <= self::BANK_LEVELS ? self::BANK_POOL : self::POOL;
    }

    /** Lesson weights from textbook page counts (5–30 pages counted), or equal weights without the syllabus. */
    private static function weights(int $grade, array $numbers): array
    {
        $pages = Schema::hasTable('syllabus_chapters')
            ? DB::table('syllabus_chapters')->where('grade', $grade)->get()->mapWithKeys(fn ($c) => [(int) $c->number => (int) $c->last_page - (int) $c->first_page + 1])->all()
            : [];

        return collect($numbers)->mapWithKeys(fn ($n) => [$n => isset($pages[$n]) ? max(5, min(30, $pages[$n])) : 10])->all();
    }

    /** Share 100 levels: everyone gets the minimum, then one at a time to the lesson with the most pages per level. */
    public static function allocate(array $weights): array
    {
        if (count($weights) * self::MIN_LEVELS > self::LEVELS || count($weights) * self::MAX_LEVELS < self::LEVELS) {
            throw new RuntimeException('Cannot share '.self::LEVELS.' levels across '.count($weights).' lessons.');
        }
        $split = array_map(fn () => self::MIN_LEVELS, $weights);
        while (array_sum($split) < self::LEVELS) {
            $best = null;
            foreach ($weights as $n => $w) {
                if ($split[$n] < self::MAX_LEVELS && ($best === null || $w / $split[$n] > $weights[$best] / $split[$best])) {
                    $best = $n;
                }
            }
            $split[$best]++;
        }

        return $split;
    }

    /** Split a list into $parts nearly equal runs (keeps the textbook question order). */
    private static function chunks(array $items, int $parts): array
    {
        $out = [];
        $count = count($items);
        for ($i = 0; $i < $parts; $i++) {
            $out[] = array_slice($items, intdiv($i * $count, $parts), intdiv(($i + 1) * $count, $parts) - intdiv($i * $count, $parts));
        }

        return $out;
    }

    /** Indexes of the learning outcomes a teaching level (1…$teaching) focuses on. */
    private static function slice(int $outcomes, int $part, int $teaching): array
    {
        if ($outcomes === 0) {
            return [];
        }
        $from = intdiv(($part - 1) * $outcomes, max(1, $teaching));
        $to = max($from + 1, intdiv($part * $outcomes, max(1, $teaching)));

        return range($from, min($outcomes, $to) - 1);
    }

    private static function generate(int $grade, int $chapter, array $topics, array $made, int $need): array
    {
        $seen = [];
        foreach ($made as $q) {
            $seen[$q['promptEn'].'#'.$q['optionsEn'][$q['correct']]] = true;
        }
        $next = count($made) + 1;
        $target = $need;
        for ($tries = 0; count($made) < $target && $tries < $target * 60; $tries++) {
            $topic = $topics[$tries % count($topics)];
            $question = self::question(LessonTopics::item($topic, $grade));
            if (! $question) {
                continue;
            }
            $id = $question['promptEn'].'#'.$question['optionsEn'][$question['correct']];
            if (isset($seen[$id])) {
                continue;
            }
            $seen[$id] = true;
            $made[] = ['key' => sprintf('g%d-ch%02d-g%03d', $grade, $chapter, $next++), 'generated' => true, 'topic' => $topic, ...$question];
        }

        return $made;
    }

    /** A lesson-game item as a four-option bilingual multiple choice question, or null if it can't be one. */
    private static function question(array $item): ?array
    {
        $options = array_values(array_unique([$item['a'], ...$item['d']]));
        if (count($options) < 4) {
            return null;
        }
        $options = array_slice($options, 0, 4);
        shuffle($options);
        $si = array_map(fn ($o) => trim(explode('|', $o)[0]), $options);
        $en = array_map(fn ($o) => trim(explode('|', $o)[1] ?? explode('|', $o)[0]), $options);
        if (count(array_unique($si)) < 4 || count(array_unique($en)) < 4) {
            return null;
        }
        $correct = array_search($item['a'], $options, true);
        [$promptSi, $promptEn] = $item['p'];

        return [
            'format' => 'mcq', 'difficulty' => 2,
            'prompt' => $promptSi, 'promptEn' => $promptEn,
            'options' => $si, 'optionsEn' => $en, 'correct' => $correct,
            'explanation' => 'නිවැරදි පිළිතුර: '.$si[$correct], 'explanationEn' => 'Correct answer: '.$en[$correct],
        ];
    }

    private static function game(int $grade, array $chapter, array $topics, int $level, int $part, bool $review): array
    {
        $style = self::STYLES[($level - 1) % count(self::STYLES)];
        $order = $review ? $topics : [...array_slice($topics, ($part - 1) % count($topics)), ...array_slice($topics, 0, ($part - 1) % count($topics))];
        if ($style === 'sort' && ! LessonTopics::sort($order[0], $grade)) {
            $style = 'match';
        }
        // Card match needs 6 pairs with different answers; topics with few answers play as treasure chests.
        if ($style === 'match' && ! self::canMatch($order, $grade)) {
            $style = 'chests';
        }
        [$si, $en] = self::STYLE_NAMES[$style];

        return [
            'si' => trim($chapter['title']).' '.$si.' '.$part,
            'en' => trim($chapter['titleEn']).' '.$en.' '.$part,
            'style' => $style,
            'topics' => $order,
        ];
    }

    /** Whether the topics reliably give 6 different answers with different prompts (with a safety margin). */
    private static function canMatch(array $topics, int $grade): bool
    {
        $answers = [];
        $prompts = [];
        for ($i = 0; $i < 300; $i++) {
            $item = LessonTopics::item($topics[$i % count($topics)], $grade);
            $prompt = implode('|', $item['p']);
            if (! isset($answers[$item['a']]) && ! isset($prompts[$prompt])) {
                $answers[$item['a']] = $prompts[$prompt] = true;
            }
        }

        return count($answers) >= 10;
    }

    private static function read(string $file): array
    {
        $data = is_file($file) ? json_decode((string) file_get_contents($file), true) : null;

        return is_array($data) ? $data : throw new RuntimeException("Cannot read $file.");
    }
}
