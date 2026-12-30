<?php

namespace App\Http\Controllers\Game;

use App\Domain\Game\GameAccess;
use App\Domain\Game\GameProgress;
use App\Domain\Game\QuizService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Student quiz endpoints (report §14). There is intentionally no skip route: a level is completed only by
 * submitting its quiz with a score at or above the pass mark.
 */
class QuizController
{
    public function start(Request $request, int $levelId): array
    {
        $game = GameAccess::for($request->user());
        $game->requireStudent();
        $key = $request->header('Idempotency-Key');
        abort_if($key !== null && ! preg_match('/^[A-Za-z0-9_-]{8,80}$/', $key), 422, 'Invalid Idempotency-Key.');
        $level = DB::table('game_levels')->where('institution_id', $game->user()->institution_id)
            ->where('status', 'published')->find($levelId) ?? abort(404);
        $world = $game->worlds()->find($level->world_id) ?? abort(404);
        $profile = $game->profile($world);

        // An earlier attempt whose 10 minutes ran out is submitted first; then a new attempt starts.
        QuizService::closeOverdue($profile->id, $level->id);
        $attemptId = DB::transaction(function () use ($profile, $level, $key) {
            $profile = DB::table('student_game_profiles')->lockForUpdate()->find($profile->id);
            $open = DB::table('game_attempts')->where('profile_id', $profile->id)->where('level_id', $level->id)
                ->where('status', 'in_progress')->exists();
            $replay = $key !== null && DB::table('game_attempts')->where('profile_id', $profile->id)->where('idempotency_key', $key)->exists();
            if (! $open && ! $replay) {
                $state = GameProgress::states($profile, DB::table('game_levels')->where('world_id', $level->world_id)->get())[$level->id];
                abort_if($state['state'] === GameProgress::LOCKED, 409, 'Pass the previous level first.');
                $used = DB::table('game_attempts')->where('profile_id', $profile->id)->where('level_id', $level->id)->where('status', 'submitted')->count();
                abort_if($level->max_attempts !== null && $used >= $level->max_attempts && $state['state'] !== GameProgress::COMPLETED,
                    409, 'You have used every attempt for this level. Ask your teacher.');
            }

            return QuizService::start($profile, $level, $key);
        });

        return $this->presentById($game, $attemptId);
    }

    public function show(Request $request, int $id): array
    {
        $game = GameAccess::for($request->user());
        $game->requireStudent();
        $attempt = $this->owned($game, $id);
        QuizService::closeOverdue($attempt->profile_id, $attempt->level_id);

        return $this->presentById($game, $id);
    }

    public function saveAnswer(Request $request, int $id, int $questionId): array|JsonResponse
    {
        $game = GameAccess::for($request->user());
        $game->requireStudent();
        $data = $request->validate(['answer' => 'present|nullable|string|max:200']);
        $attempt = $this->owned($game, $id);
        if (QuizService::isOverdue($attempt)) {
            // Too late: submit with the answers saved in time, and tell the browser to show the result.
            QuizService::closeOverdue($attempt->profile_id, $attempt->level_id);

            return response()->json(['message' => 'Time is up. Your quiz was submitted automatically.', 'timeUp' => true], 409);
        }
        DB::transaction(function () use ($game, $id, $questionId, $data) {
            QuizService::saveAnswer($this->owned($game, $id, true), $questionId, trim((string) $data['answer']));
        });

        return ['saved' => true];
    }

    public function submit(Request $request, int $id): array
    {
        $game = GameAccess::for($request->user());
        $game->requireStudent();
        $achievements = DB::transaction(function () use ($game, $id) {
            $attempt = $this->owned($game, $id, true);

            return QuizService::submit($attempt, DB::table('game_levels')->find($attempt->level_id));
        });

        return [...$this->presentById($game, $id), 'newAchievements' => $achievements];
    }

    private function presentById(GameAccess $game, int $id): array
    {
        $attempt = $this->owned($game, $id);
        $level = DB::table('game_levels')->find($attempt->level_id);

        return QuizService::present($attempt, $level, DB::table('game_worlds')->find($level->world_id));
    }

    /** An attempt that belongs to the signed-in student; anything else is a 404. */
    private function owned(GameAccess $game, int $id, bool $lock = false): object
    {
        $query = DB::table('game_attempts')->whereIn('profile_id', DB::table('student_game_profiles')
            ->where('student_id', $game->user()->id)->where('institution_id', $game->user()->institution_id)->select('id'));
        if ($lock) {
            $query->lockForUpdate();
        }

        return $query->find($id) ?? abort(404);
    }
}
