<?php

namespace App\Domain\Game;

/**
 * Starting configuration from the architecture report (§5, §7). Teachers can change every value per level;
 * nothing here is enforced as a hard rule.
 */
final class GameDefaults
{
    public const LEVELS_PER_WORLD = 20;

    public const PASS_PERCENTAGE = 60;

    /** Coins for passing a level's quiz the first time (XP comes from the level's xp_reward). */
    public const LEVEL_PASS_COINS = 10;

    /** Question count for levels 1–20. */
    public const LEVEL_QUESTION_COUNTS = [
        10, 11, 12, 13, 14,
        15, 16, 17, 18, 20,
        21, 22, 23, 24, 25,
        27, 29, 31, 33, 35,
    ];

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
        return self::LEVEL_QUESTION_COUNTS[$levelNumber - 1];
    }
}
