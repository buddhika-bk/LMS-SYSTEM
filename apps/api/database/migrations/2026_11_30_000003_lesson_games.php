<?php

use App\Domain\Game\LessonGames;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Lesson games: adds the `lesson_game` catalogue entry and makes each level's own lesson game its active bonus
 * game (Grades 6–11, levels 1–20). Earlier assignments are switched off, not deleted.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::transaction(fn () => LessonGames::assignAll());
    }

    public function down(): void
    {
        $id = DB::table('game_mini_games')->where('code', LessonGames::CODE)->value('id');
        if (! $id) {
            return;
        }
        $levels = DB::table('game_level_mini_games')->where('mini_game_id', $id)->pluck('level_id');
        DB::table('game_level_mini_games')->where('mini_game_id', $id)->update(['is_active' => false]);
        // Turn the most recent earlier game back on for each level.
        foreach ($levels as $level) {
            $previous = DB::table('game_level_mini_games')->where('level_id', $level)->where('mini_game_id', '!=', $id)->orderByDesc('id')->value('id');
            if ($previous) {
                DB::table('game_level_mini_games')->where('id', $previous)->update(['is_active' => true]);
            }
        }
        if (! DB::table('game_mini_game_attempts')->where('mini_game_id', $id)->exists()) {
            DB::table('game_level_mini_games')->where('mini_game_id', $id)->delete();
            DB::table('game_mini_games')->where('id', $id)->delete();
        } else {
            DB::table('game_mini_games')->where('id', $id)->update(['status' => 'planned']);
        }
    }
};
