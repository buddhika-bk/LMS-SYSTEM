<?php

namespace App\Domain\Game;

use Illuminate\Support\Facades\DB;

/** Evaluates achievement criteria for one grade profile and pays each reward exactly once. */
class Achievements
{
    /** @return list<array{code: string, title: string, xp: int, coins: int}> achievements newly earned now */
    public static function evaluate(object $profile): array
    {
        $earned = DB::table('student_achievements')->where('profile_id', $profile->id)->pluck('achievement_id')->flip();
        $completed = DB::table('student_game_progress')->where('profile_id', $profile->id)->whereNotNull('completed_at')->count();
        $new = [];
        foreach (DB::table('game_achievements')->where('status', 'active')->get() as $achievement) {
            if ($earned->has($achievement->id) || ! self::met(json_decode($achievement->criteria, true), $profile, $completed)) {
                continue;
            }
            $inserted = DB::table('student_achievements')->insertOrIgnore([
                'profile_id' => $profile->id, 'achievement_id' => $achievement->id, 'achieved_at' => now(),
            ]);
            if (! $inserted) {
                continue;
            }
            $value = ['xp' => 0, 'coins' => 0];
            if ($achievement->reward_id && ($reward = DB::table('game_rewards')->where('status', 'active')->find($achievement->reward_id))) {
                $value = [...$value, ...json_decode($reward->reward_value, true)];
                DB::table('student_game_rewards')->insertOrIgnore([
                    'profile_id' => $profile->id, 'reward_id' => $reward->id, 'source_type' => 'achievement',
                    'source_id' => $achievement->id, 'awarded_at' => now(),
                ]);
                RewardLedger::award($profile->id, (int) $value['xp'], (int) $value['coins'], 'achievement', 'achievement', $achievement->id, "achievement:{$achievement->code}");
            }
            $new[] = ['code' => $achievement->code, 'title' => $achievement->title, 'xp' => (int) $value['xp'], 'coins' => (int) $value['coins']];
        }

        return $new;
    }

    private static function met(array $criteria, object $profile, int $completed): bool
    {
        return match ($criteria['type']) {
            'levels_completed' => $completed >= $criteria['count'],
            'perfect_quiz' => DB::table('game_attempts')->where('profile_id', $profile->id)->where('status', 'submitted')
                ->where('percentage', '>=', 100)->exists(),
            'bonus_games' => DB::table('game_mini_game_attempts')->where('profile_id', $profile->id)->where('status', 'completed')
                ->distinct()->count('level_id') >= $criteria['count'],
            'world_complete' => ($total = DB::table('game_levels')->where('world_id', $profile->world_id)->count()) > 0
                && DB::table('game_levels')->where('world_id', $profile->world_id)->where('status', 'published')->count() === $total
                && $completed >= $total,
            default => false,
        };
    }
}
