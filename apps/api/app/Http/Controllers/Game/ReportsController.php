<?php

namespace App\Http\Controllers\Game;

use App\Domain\Game\GameAccess;
use App\Domain\Game\GameProgress;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Teacher/admin Game Mode report for one grade world (report §17): student progress, level pass rates,
 * topic gaps and the hardest questions. Teachers see only students in their own classes of that grade.
 */
class ReportsController
{
    public function show(Request $request): array
    {
        $game = GameAccess::for($request->user());
        $game->access->requireRole('teacher', 'admin');
        $data = $request->validate(['worldId' => 'nullable|integer|min:1']);
        $worlds = $game->worlds()->orderBy('grade')->get(['id', 'grade', 'name']);
        $world = isset($data['worldId']) ? ($worlds->firstWhere('id', $data['worldId']) ?? abort(404)) : $worlds->first();
        if (! $world) {
            return ['worlds' => [], 'world' => null];
        }

        $classIds = $game->access->classes()->where('classes.grade', $world->grade)->pluck('classes.id');
        $students = $game->access->students()->whereIn('users.id', DB::table('class_members')->whereIn('class_id', $classIds)->select('user_id'))
            ->orderBy('users.name')->get(['users.id', 'users.name']);
        $profiles = DB::table('student_game_profiles')->where('world_id', $world->id)->whereIn('student_id', $students->pluck('id'))->get()->keyBy('student_id');
        $profileIds = $profiles->pluck('id');
        $levels = DB::table('game_levels')->where('world_id', $world->id)->orderBy('level_number')->get();
        $published = $levels->where('status', 'published');
        $attempts = DB::table('game_attempts')->whereIn('profile_id', $profileIds)->where('status', 'submitted')->get();
        $bonus = DB::table('game_mini_game_attempts')->whereIn('profile_id', $profileIds)->get();
        $progress = DB::table('student_game_progress')->whereIn('profile_id', $profileIds)->get();

        $studentRows = $students->map(function ($student) use ($profiles, $levels, $attempts, $bonus, $progress) {
            $profile = $profiles->get($student->id);
            if (! $profile) {
                return ['id' => $student->id, 'name' => $student->name, 'started' => false];
            }
            $states = GameProgress::states($profile, $levels);
            $current = $levels->first(fn ($level) => in_array($states[$level->id]['state'], [GameProgress::AVAILABLE, GameProgress::IN_PROGRESS], true));
            $mine = $attempts->where('profile_id', $profile->id);
            $best = $progress->where('profile_id', $profile->id)->whereNotNull('best_percentage');
            $myBonus = $bonus->where('profile_id', $profile->id);

            return [
                'id' => $student->id, 'name' => $student->name, 'started' => true,
                'levelsCompleted' => $progress->where('profile_id', $profile->id)->whereNotNull('completed_at')->count(),
                'currentLevel' => $current?->level_number,
                'averageBest' => $best->isEmpty() ? null : round($best->avg('best_percentage'), 1),
                'attempts' => $mine->count(),
                'bonusCompleted' => $myBonus->where('status', 'completed')->pluck('level_id')->unique()->count(),
                'bonusSkipped' => $myBonus->where('status', 'skipped')->count(),
                'xp' => (int) $profile->total_xp,
                'lastActive' => collect([$mine->max('submitted_at'), $myBonus->max('completed_at'), $myBonus->max('skipped_at')])->filter()->max(),
            ];
        })->values();

        $levelRows = $published->map(function ($level) use ($attempts, $progress) {
            $mine = $attempts->where('level_id', $level->id);

            return [
                'id' => $level->id, 'number' => $level->level_number, 'title' => $level->title,
                'attempts' => $mine->count(),
                'passRate' => $mine->isEmpty() ? null : round($mine->where('passed', true)->count() / $mine->count() * 100, 1),
                'averagePercentage' => $mine->isEmpty() ? null : round($mine->avg('percentage'), 1),
                'studentsCompleted' => $progress->where('level_id', $level->id)->whereNotNull('completed_at')->count(),
            ];
        })->values();

        // Topic gaps and question difficulty come from the immutable attempt snapshots.
        $answers = DB::table('game_attempt_questions')
            ->join('game_attempt_answers', 'game_attempt_answers.attempt_question_id', '=', 'game_attempt_questions.id')
            ->whereIn('game_attempt_questions.attempt_id', $attempts->pluck('id'))
            ->get(['game_attempt_questions.question_id', 'game_attempt_questions.content_snapshot', 'game_attempt_answers.is_correct']);
        $decoded = $answers->map(fn ($row) => ['question' => $row->question_id, 'correct' => (bool) $row->is_correct, ...json_decode($row->content_snapshot, true)]);
        $rate = fn ($group) => round($group->where('correct', true)->count() / max($group->count(), 1) * 100, 1);

        return [
            'worlds' => $worlds->map(fn ($item) => ['id' => $item->id, 'grade' => (int) $item->grade, 'name' => $item->name])->values(),
            'world' => ['id' => $world->id, 'grade' => (int) $world->grade, 'name' => $world->name],
            'summary' => [
                'students' => $students->count(),
                'started' => $profiles->count(),
                'publishedLevels' => $published->count(),
                'averageLevelsCompleted' => $profiles->isEmpty() ? 0 : round($progress->whereNotNull('completed_at')->count() / $profiles->count(), 1),
                'quizAttempts' => $attempts->count(),
                'bonusCompleted' => $bonus->where('status', 'completed')->count(),
                'bonusSkipped' => $bonus->where('status', 'skipped')->count(),
            ],
            'students' => $studentRows,
            'levels' => $levelRows,
            'topics' => $decoded->groupBy('topicTitle')->map(fn ($group, $title) => [
                'title' => $title, 'answers' => $group->count(), 'correctRate' => $rate($group),
            ])->sortBy('correctRate')->values(),
            'hardestQuestions' => $decoded->groupBy('question')->filter(fn ($group) => $group->count() >= 3)
                ->map(fn ($group, $id) => [
                    'questionId' => (int) $id, 'prompt' => $group->first()['prompt'], 'topic' => $group->first()['topicTitle'] ?? null,
                    'answers' => $group->count(), 'correctRate' => $rate($group),
                ])->sortBy('correctRate')->take(5)->values(),
        ];
    }
}
