<?php

namespace App\Domain\Game;

use App\Domain\Game\MiniGames\LessonCatalog;
use Illuminate\Support\Facades\DB;

/** Gives levels their lesson game (LessonCatalog) as the active bonus game. */
final class LessonGames
{
    public const CODE = 'lesson_game';

    public static function catalogueId(): int
    {
        DB::table('game_mini_games')->insertOrIgnore([
            'code' => self::CODE, 'title' => 'Lesson game', 'game_type' => 'lesson', 'min_grade' => 6, 'max_grade' => 11,
            'status' => 'active', 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('game_mini_games')->where('code', self::CODE)->update(['status' => 'active']);

        return (int) DB::table('game_mini_games')->where('code', self::CODE)->value('id');
    }

    /**
     * Make the lesson game this level's active bonus game. Other assignments are switched off, not deleted,
     * so a teacher can switch back. Returns false when the catalogue has no game for this grade and level.
     */
    public static function assign(object $level, int $grade, ?int $gameId = null): bool
    {
        $lesson = LessonCatalog::for($grade, (int) $level->level_number);
        if (! $lesson) {
            return false;
        }
        $gameId ??= self::catalogueId();
        DB::table('game_level_mini_games')->where('level_id', $level->id)->where('mini_game_id', '!=', $gameId)->update(['is_active' => false]);
        DB::table('game_level_mini_games')->updateOrInsert(['level_id' => $level->id, 'mini_game_id' => $gameId], [
            'is_active' => true, 'bonus_xp' => 20, 'bonus_coins' => 10,
            'launch_config' => json_encode(['lesson' => $lesson], JSON_UNESCAPED_UNICODE),
        ]);

        return true;
    }

    /** Assign lesson games to every level of every Grade 6–11 world. Returns the number of levels updated. */
    public static function assignAll(): int
    {
        $gameId = self::catalogueId();
        $count = 0;
        $levels = DB::table('game_levels')->join('game_worlds', 'game_worlds.id', '=', 'game_levels.world_id')
            ->whereBetween('game_worlds.grade', [6, 11])->get(['game_levels.id', 'game_levels.level_number', 'game_worlds.grade']);
        foreach ($levels as $level) {
            $count += self::assign($level, (int) $level->grade, $gameId) ? 1 : 0;
        }

        return $count;
    }
}
