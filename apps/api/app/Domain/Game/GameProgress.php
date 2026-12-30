<?php

namespace App\Domain\Game;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Derives each level's state for one student-grade profile. Unlocking is sequential and depends only on
 * the saved quiz result (completed_at); mini-game status never affects it.
 */
class GameProgress
{
    public const LOCKED = 'locked';

    public const AVAILABLE = 'available';

    public const IN_PROGRESS = 'in_progress';

    public const COMPLETED = 'completed';

    /**
     * @param  Collection<int, object>  $levels  all levels of one world, any status
     * @return Collection<int, array{state: string, reason: ?string, bestPercentage: ?float, miniGame: ?string}> keyed by level id
     */
    public static function states(object $profile, Collection $levels): Collection
    {
        $ids = $levels->pluck('id');
        $progress = DB::table('student_game_progress')->where('profile_id', $profile->id)
            ->whereIn('level_id', $ids)->get()->keyBy('level_id');
        $openAttempts = DB::table('game_attempts')->where('profile_id', $profile->id)
            ->whereIn('level_id', $ids)->where('status', 'in_progress')->pluck('level_id')->flip();
        $miniGames = DB::table('game_level_mini_games')->whereIn('level_id', $ids)->where('is_active', true)
            ->pluck('level_id')->flip();
        // Latest bonus status per level, except that a completed bonus game stays completed.
        $miniStatus = DB::table('game_mini_game_attempts')->where('profile_id', $profile->id)
            ->whereIn('level_id', $ids)->orderBy('id')->get(['level_id', 'status'])
            ->groupBy('level_id')->map(fn ($rows) => $rows->contains('status', 'completed') ? 'completed' : $rows->last()->status);

        $previousCompleted = true;
        $states = collect();
        foreach ($levels->sortBy('level_number') as $level) {
            $row = $progress->get($level->id);
            $completed = $row && $row->completed_at !== null;
            $published = $level->status === 'published';
            [$state, $reason] = match (true) {
                ! $published => [self::LOCKED, 'not_published'],
                $completed => [self::COMPLETED, null],
                ! $previousCompleted => [self::LOCKED, 'previous_incomplete'],
                $openAttempts->has($level->id) => [self::IN_PROGRESS, null],
                default => [self::AVAILABLE, null],
            };
            $states->put($level->id, [
                'state' => $state,
                'reason' => $reason,
                'bestPercentage' => $row && $row->best_percentage !== null ? (float) $row->best_percentage : null,
                'miniGame' => $miniGames->has($level->id) ? ($miniStatus->get($level->id) ?? 'not_started') : null,
            ]);
            $previousCompleted = $completed;
        }

        return $states;
    }

    /** Approved, auto-markable, active questions mapped to a level (Phase 0 decision D5). */
    public static function poolSizes(Collection $levelIds): Collection
    {
        return DB::table('game_level_questions')
            ->join('questions', 'questions.id', '=', 'game_level_questions.question_id')
            ->whereIn('game_level_questions.level_id', $levelIds)
            ->where('game_level_questions.is_active', true)
            ->where('questions.status', 'approved')
            ->whereIn('questions.type', GameDefaults::AUTO_MARKED_TYPES)
            ->groupBy('game_level_questions.level_id')
            ->selectRaw('game_level_questions.level_id, count(*) as total')
            ->pluck('total', 'level_id')->map(fn ($total) => (int) $total);
    }
}
