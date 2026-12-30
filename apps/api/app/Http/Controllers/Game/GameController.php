<?php

namespace App\Http\Controllers\Game;

use App\Domain\Game\AvatarCatalog;
use App\Domain\Game\GameAccess;
use App\Domain\Game\GameProgress;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class GameController
{
    public function dashboard(Request $request): array
    {
        $game = GameAccess::for($request->user());
        $game->requireStudent();
        $world = $game->currentWorld();
        if (! $world) {
            return ['world' => null, 'profile' => null, 'levels' => null];
        }
        $profile = $game->profile($world);
        \App\Domain\Game\QuizService::closeOverdue($profile->id); // quizzes whose 10 minutes ran out
        $all = DB::table('game_levels')->where('world_id', $world->id)->where('status', '!=', 'archived')->orderBy('level_number')->get();
        $states = GameProgress::states($profile, $all);
        $levels = $all->where('status', 'published')->values();
        $current = $levels->first(fn ($level) => in_array($states[$level->id]['state'], [GameProgress::AVAILABLE, GameProgress::IN_PROGRESS], true));

        return [
            'world' => self::world($world),
            'profile' => [
                'id' => $profile->id,
                'characterReady' => $profile->base_presentation !== null,
                'characterName' => $profile->character_name,
                'basePresentation' => $profile->base_presentation,
                'totalXp' => (int) $profile->total_xp,
                'coins' => (int) $profile->coin_balance_cache,
                'equipped' => AvatarCatalog::character($profile, $world)['equipped'],
            ],
            'recentAchievements' => DB::table('student_achievements')
                ->join('game_achievements', 'game_achievements.id', '=', 'student_achievements.achievement_id')
                ->where('student_achievements.profile_id', $profile->id)->orderByDesc('student_achievements.achieved_at')->limit(3)
                ->get(['game_achievements.code', 'game_achievements.title', 'student_achievements.achieved_at'])
                ->map(fn ($row) => ['code' => $row->code, 'title' => $row->title, 'achievedAt' => $row->achieved_at]),
            'levels' => [
                'published' => $levels->count(),
                'total' => $all->count(),
                'completed' => $levels->filter(fn ($level) => $states[$level->id]['state'] === GameProgress::COMPLETED)->count(),
                'current' => $current ? [
                    'id' => $current->id, 'number' => $current->level_number, 'title' => $current->title, 'titleEn' => $current->title_en,
                    'state' => $states[$current->id]['state'],
                ] : null,
            ],
        ];
    }

    public function worlds(Request $request): array
    {
        $game = GameAccess::for($request->user());
        $worlds = $game->worlds()->orderBy('grade')->get();
        $counts = DB::table('game_levels')->whereIn('world_id', $worlds->pluck('id'))
            ->groupBy('world_id')
            ->selectRaw("world_id, count(*) as total, sum(case when status = 'published' then 1 else 0 end) as published")
            ->get()->keyBy('world_id');

        return ['worlds' => $worlds->map(fn ($world) => [
            ...self::world($world),
            ...($game->isStudent() ? [] : [
                'status' => $world->status,
                'levelCount' => (int) ($counts[$world->id]->total ?? 0),
                'publishedLevelCount' => (int) ($counts[$world->id]->published ?? 0),
            ]),
        ])->values()];
    }

    /** Twenty level nodes with per-student states; staff get a configuration preview of the same map. */
    public function map(Request $request, int $worldId): array
    {
        $game = GameAccess::for($request->user());
        $world = $game->worlds()->find($worldId) ?? abort(404);
        $levels = DB::table('game_levels')->where('world_id', $world->id)->where('status', '!=', 'archived')->orderBy('level_number')->get();

        if (! $game->isStudent()) {
            return ['world' => self::world($world), 'nodes' => $levels->map(fn ($level) => [
                'id' => $level->id, 'number' => $level->level_number, 'title' => $level->title, 'titleEn' => $level->title_en,
                'state' => $level->status === 'published' ? GameProgress::AVAILABLE : GameProgress::LOCKED,
                'reason' => $level->status === 'published' ? null : 'not_published',
                'status' => $level->status, 'questionCount' => $level->question_count,
                'bestPercentage' => null, 'miniGame' => null,
            ])->values()];
        }

        $profile = $game->profile($world);
        \App\Domain\Game\QuizService::closeOverdue($profile->id); // quizzes whose 10 minutes ran out
        $states = GameProgress::states($profile, $levels);

        return ['world' => self::world($world), 'nodes' => $levels->map(function ($level) use ($states) {
            $published = $level->status === 'published';

            return [
                'id' => $level->id, 'number' => $level->level_number,
                'title' => $published ? $level->title : null,
                'titleEn' => $published ? $level->title_en : null,
                'questionCount' => $published ? $level->question_count : null,
                ...$states[$level->id],
            ];
        })->values()];
    }

    /** Level briefing: what the quiz covers, the pass mark and whether this student may start it. */
    public function level(Request $request, int $levelId): array
    {
        $game = GameAccess::for($request->user());
        $game->requireStudent();
        $level = DB::table('game_levels')->where('institution_id', $game->user()->institution_id)
            ->where('status', 'published')->find($levelId) ?? abort(404);
        $world = $game->worlds()->find($level->world_id) ?? abort(404);
        $profile = $game->profile($world);
        \App\Domain\Game\QuizService::closeOverdue($profile->id); // quizzes whose 10 minutes ran out
        $levels = DB::table('game_levels')->where('world_id', $world->id)->get();
        $state = GameProgress::states($profile, $levels)[$level->id];
        $attemptsUsed = DB::table('game_attempts')->where('profile_id', $profile->id)
            ->where('level_id', $level->id)->where('status', 'submitted')->count();
        $outOfAttempts = $level->max_attempts !== null && $attemptsUsed >= $level->max_attempts
            && $state['state'] !== GameProgress::COMPLETED;
        $mapped = DB::table('game_level_questions')
            ->join('questions', 'questions.id', '=', 'game_level_questions.question_id')
            ->join('topics', 'topics.id', '=', 'game_level_questions.topic_id')
            ->where('game_level_questions.level_id', $level->id)->where('game_level_questions.is_active', true)
            ->where('questions.status', 'approved')
            ->get(['topics.title as topic', 'topics.title_en as topic_en', 'questions.learning_outcome']);

        return [
            'world' => self::world($world),
            'level' => [
                'id' => $level->id, 'number' => $level->level_number, 'title' => $level->title, 'titleEn' => $level->title_en,
                'topicSummary' => $level->topic_summary,
                'topics' => $mapped->pluck('topic')->unique()->values(),
                'topicsEn' => $mapped->map(fn ($row) => $row->topic_en ?? $row->topic)->unique()->values(),
                // The level's own curriculum outcomes (the part of the lesson it covers), else its questions' outcomes.
                'objectives' => collect(json_decode($level->learning_outcomes ?? '[]', true) ?: $mapped->pluck('learning_outcome')
                    ->reject(fn ($outcome) => str_contains((string) $outcome, ': practice ('))->all())->filter()->unique()->take(6)->values(),
                'objectivesEn' => collect(preg_split('/\R/', (string) $level->topic_summary))->map(fn ($line) => trim($line))->filter()->take(6)->values(),
                'questionCount' => $level->question_count,
                'estimatedMinutes' => intdiv(\App\Domain\Game\GameDefaults::QUIZ_TIME_LIMIT_SECONDS, 60),
                'timeLimitMinutes' => intdiv(\App\Domain\Game\GameDefaults::QUIZ_TIME_LIMIT_SECONDS, 60),
                'passPercentage' => $level->pass_percentage,
                'xpReward' => $level->xp_reward,
                'maxAttempts' => $level->max_attempts,
                'attemptsUsed' => $attemptsUsed,
                ...$state,
                'canStart' => $state['state'] !== GameProgress::LOCKED && ! $outOfAttempts,
            ],
        ];
    }

    private static function world(object $world): array
    {
        return ['id' => $world->id, 'grade' => (int) $world->grade, 'name' => $world->name, 'slug' => $world->slug];
    }
}
