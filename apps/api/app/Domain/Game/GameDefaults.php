<?php

namespace App\Domain\Game;

/**
 * Starting configuration from the architecture report (§5, §7). Teachers can change every value per level;
 * nothing here is enforced as a hard rule.
 */
final class GameDefaults
{
    /** Each grade's textbook lessons are divided into 100 levels (LevelPlanner). */
    public const LEVELS_PER_WORLD = 100;

    public const PASS_PERCENTAGE = 60;

    /** Coins for passing a level's quiz the first time (XP comes from the level's xp_reward). */
    public const LEVEL_PASS_COINS = 10;

    /** Every level's quiz asks 10 questions. */
    public const QUESTIONS_PER_LEVEL = 10;

    /** Every level's quiz must be finished within 10 minutes; it is submitted automatically when time runs out. */
    public const QUIZ_TIME_LIMIT_SECONDS = 600;

    /** Answers that reach the server this many seconds after the deadline still count (slow connections). */
    public const QUIZ_GRACE_SECONDS = 5;

    /** Grade => [slug, world name]. */
    public const WORLDS = [
        6 => ['wonderwood-discovery-island', 'Wonderwood Discovery Island'],
        7 => ['mountain-expedition', 'Mountain Expedition'],
        8 => ['ocean-research-archipelago', 'Ocean Research Archipelago'],
        9 => ['desert-research-route', 'Desert Research Route'],
        10 => ['modern-engineering-city', 'Modern Engineering City'],
        11 => ['advanced-science-region', 'Advanced Science Region'],
    ];

    /** Question types that the server can mark instantly (Phase 0 decision D5). */
    public const AUTO_MARKED_TYPES = ['choice', 'number'];

    public static function questionCount(int $levelNumber): int
    {
        return self::QUESTIONS_PER_LEVEL;
    }

    /** XP for passing a level: 52 at level 1 rising to 250 at level 100. */
    public static function xpReward(int $levelNumber): int
    {
        return 50 + 2 * $levelNumber;
    }
}
