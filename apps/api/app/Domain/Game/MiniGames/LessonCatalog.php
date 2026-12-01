<?php

namespace App\Domain\Game\MiniGames;

/**
 * One lesson game per level, Grades 6–11, 100 levels each. Each level's game (bilingual name, play style and
 * topics) is part of the grade's level plan in database/curriculum/grade-N/manifest.json, written by
 * php artisan game:plan-levels (App\Domain\Game\LevelPlanner). Styles: balloons, runner, chests, rockets (pick
 * the answer), match (pair cards) and sort (drop into bins; the first topic must have a sorting set in
 * LessonTopics::sort).
 */
final class LessonCatalog
{
    public const STYLES = ['balloons', 'runner', 'chests', 'rockets', 'match', 'sort'];

    /** @var array<int, array<int, array>> grade => level => game */
    private static array $plans = [];

    /** @return array{si: string, en: string, style: string, topics: list<string>}|null */
    public static function for(int $grade, int $level): ?array
    {
        $game = self::games($grade)[$level] ?? null;

        return $game ? ['si' => $game['si'], 'en' => $game['en'], 'style' => $game['style'], 'topics' => array_values($game['topics'])] : null;
    }

    /** @return array<int, array{si: string, en: string, style: string, topics: list<string>}> level => game */
    public static function games(int $grade): array
    {
        if (! isset(self::$plans[$grade])) {
            $file = database_path("curriculum/grade-$grade/manifest.json");
            $manifest = is_file($file) ? json_decode((string) file_get_contents($file), true) : null;
            self::$plans[$grade] = collect($manifest['levels'] ?? [])->filter(fn ($entry) => isset($entry['game']))
                ->mapWithKeys(fn ($entry) => [(int) $entry['number'] => $entry['game']])->all();
        }

        return self::$plans[$grade];
    }
}
