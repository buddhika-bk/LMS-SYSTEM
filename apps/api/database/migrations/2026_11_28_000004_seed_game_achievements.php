<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Platform achievements (report §16). Each grants a one-time reward through the ledger. Criteria are evaluated
 * per grade profile, so every grade world can earn them again.
 */
return new class extends Migration
{
    private const ACHIEVEMENTS = [
        // code, title, criteria, xp, coins
        ['first_level', 'First steps', ['type' => 'levels_completed', 'count' => 1], 20, 10],
        ['five_levels', 'Explorer', ['type' => 'levels_completed', 'count' => 5], 50, 25],
        ['ten_levels', 'Pathfinder', ['type' => 'levels_completed', 'count' => 10], 100, 50],
        ['perfect_quiz', 'Perfect score', ['type' => 'perfect_quiz'], 30, 15],
        ['bonus_trio', 'Bonus champion', ['type' => 'bonus_games', 'count' => 3], 30, 20],
        ['world_complete', 'World master', ['type' => 'world_complete'], 200, 100],
    ];

    public function up(): void
    {
        foreach (self::ACHIEVEMENTS as [$code, $title, $criteria, $xp, $coins]) {
            $reward = DB::table('game_rewards')->insertGetId([
                'reward_code' => "achievement_$code", 'reward_type' => 'currency',
                'reward_value' => json_encode(['xp' => $xp, 'coins' => $coins]), 'status' => 'active',
            ]);
            DB::table('game_achievements')->insert([
                'code' => $code, 'title' => $title, 'criteria' => json_encode($criteria), 'reward_id' => $reward, 'status' => 'active',
            ]);
        }
    }

    public function down(): void
    {
        $codes = array_column(self::ACHIEVEMENTS, 0);
        DB::table('student_achievements')->whereIn('achievement_id', DB::table('game_achievements')->whereIn('code', $codes)->select('id'))->delete();
        DB::table('game_achievements')->whereIn('code', $codes)->delete();
        DB::table('game_rewards')->whereIn('reward_code', array_map(fn ($code) => "achievement_$code", $codes))->delete();
    }
};
