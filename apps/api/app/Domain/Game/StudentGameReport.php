<?php

namespace App\Domain\Game;

use App\Models\User;
use Illuminate\Support\Facades\DB;

/** One student's Game Mode report. Games are extra practice: nothing here counts in the learning progress reports. */
final class StudentGameReport
{
    public static function for(User $student): array
    {
        $enabled = GameRollout::enabledFor($student->institution_id);
        $profiles = $enabled ? DB::table('student_game_profiles')->join('game_worlds', 'game_worlds.id', '=', 'student_game_profiles.world_id')
            ->where('student_game_profiles.student_id', $student->id)->where('game_worlds.status', 'published')
            ->orderBy('game_worlds.grade')->get(['student_game_profiles.*', 'game_worlds.grade']) : collect();
        $attempts = DB::table('game_attempts')->whereIn('profile_id', $profiles->pluck('id'))->where('status', 'submitted')->get();
        $progress = DB::table('student_game_progress')->whereIn('profile_id', $profiles->pluck('id'))->get()->keyBy('level_id');
        $bonus = DB::table('game_mini_game_attempts')->whereIn('profile_id', $profiles->pluck('id'))->where('status', 'completed')->get();
        $total = DB::table('game_levels')->whereIn('world_id', $profiles->pluck('world_id'))->where('status', 'published')->count();
        $levels = DB::table('game_levels')->whereIn('id', $attempts->pluck('level_id')->merge($progress->keys())->unique())
            ->where('status', 'published')->orderByDesc('level_number')->get(['id', 'level_number', 'title', 'title_en']);
        $best = $levels->map(fn ($level) => $progress->get($level->id)?->best_percentage)->filter(fn ($value) => $value !== null);

        return [
            'enabled' => $enabled,
            'name' => $student->name,
            'summary' => [
                'levelsCompleted' => $levels->filter(fn ($level) => $progress->get($level->id)?->completed_at)->count(), 'levelsTotal' => $total,
                'averageBest' => $best->isEmpty() ? null : (int) round($best->avg()), 'quizzes' => $attempts->count(),
                'miniGames' => $bonus->pluck('level_id')->unique()->count(), 'xp' => (int) $profiles->sum('total_xp'),
                'lastPlayed' => collect([$attempts->max('submitted_at'), $bonus->max('completed_at')])->filter()->max(),
            ],
            'levels' => $levels->map(fn ($level) => [
                'number' => (int) $level->level_number, 'title' => $level->title, 'titleEn' => $level->title_en,
                'attempts' => $attempts->where('level_id', $level->id)->count(),
                'best' => ($value = $progress->get($level->id)?->best_percentage) === null ? null : (int) round($value),
                'completed' => (bool) $progress->get($level->id)?->completed_at,
                'miniGame' => $bonus->contains('level_id', $level->id),
            ])->values(),
        ];
    }
}
