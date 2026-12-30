<?php

namespace App\Http\Controllers\Game;

use App\Domain\Game\GameAccess;
use App\Domain\Game\GameProgress;
use App\Domain\Game\MiniGameService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Optional bonus game endpoints (report §14). Available only after the level's quiz is passed. Skipping is
 * always allowed and never changes quiz results or unlock state.
 */
class MiniGameController
{
    public function start(Request $request, int $levelId): array
    {
        $game = GameAccess::for($request->user());
        $game->requireStudent();
        $data = $request->validate(['skip' => 'sometimes|boolean']);
        $level = DB::table('game_levels')->where('institution_id', $game->user()->institution_id)
            ->where('status', 'published')->find($levelId) ?? abort(404);
        $world = $game->worlds()->find($level->world_id) ?? abort(404);
        $profile = $game->profile($world);
        $miniGame = DB::table('game_level_mini_games')
            ->join('game_mini_games', 'game_mini_games.id', '=', 'game_level_mini_games.mini_game_id')
            ->where('game_level_mini_games.level_id', $level->id)->where('game_level_mini_games.is_active', true)
            ->where('game_mini_games.status', 'active')
            ->first(['game_mini_games.*', 'game_level_mini_games.bonus_xp', 'game_level_mini_games.bonus_coins', 'game_level_mini_games.launch_config']) ?? abort(404, 'This level has no bonus game.');

        return DB::transaction(function () use ($profile, $level, $world, $miniGame, $data) {
            $profile = DB::table('student_game_profiles')->lockForUpdate()->find($profile->id);
            $state = GameProgress::states($profile, DB::table('game_levels')->where('world_id', $level->world_id)->get())[$level->id];
            abort_unless($state['state'] === GameProgress::COMPLETED, 409, 'Pass this level’s quiz to open the bonus game.');
            if ($data['skip'] ?? false) {
                MiniGameService::recordSkip($profile, $level, $miniGame);

                return ['status' => 'skipped'];
            }
            [$id, $token, $config] = MiniGameService::start($profile, $level, $miniGame, $world);
            $lesson = json_decode($miniGame->launch_config ?? 'null', true)['lesson'] ?? null;

            return [
                'attemptId' => $id, 'sessionToken' => $token, 'status' => 'in_progress',
                'miniGame' => ['code' => $miniGame->code, 'title' => $lesson['en'] ?? $miniGame->title, 'titleSi' => $lesson['si'] ?? $miniGame->title],
                'level' => ['id' => $level->id, 'number' => $level->level_number, 'title' => $level->title, 'titleEn' => $level->title_en],
                'world' => ['id' => $world->id, 'grade' => (int) $world->grade, 'name' => $world->name],
                'config' => [...$config, 'bonusXp' => (int) $miniGame->bonus_xp, 'bonusCoins' => (int) $miniGame->bonus_coins],
            ];
        });
    }

    public function skip(Request $request, int $id): array
    {
        $game = GameAccess::for($request->user());
        $game->requireStudent();
        DB::transaction(fn () => MiniGameService::skip($this->owned($game, $id)));

        return ['status' => DB::table('game_mini_game_attempts')->where('id', $id)->value('status')];
    }

    public function complete(Request $request, int $id): array
    {
        $game = GameAccess::for($request->user());
        $game->requireStudent();
        $result = DB::transaction(function () use ($game, $id, $request) {
            $attempt = $this->owned($game, $id);
            $data = $request->validate([
                'sessionToken' => 'required|string|max:100',
                'evidence' => 'required|array',
                'mistakes' => 'sometimes|integer|min:0|max:1000',
                ...MiniGameService::evidenceRules($attempt),
            ]);

            return MiniGameService::complete($attempt, $data['sessionToken'], $data['evidence'], $data['mistakes'] ?? 0);
        });

        return ['status' => 'completed', ...$result];
    }

    /** One lesson-game move, checked on the server. */
    public function move(Request $request, int $id): array
    {
        $game = GameAccess::for($request->user());
        $game->requireStudent();
        $data = $request->validate([
            'sessionToken' => 'required|string|max:100',
            'round' => 'sometimes|integer|min:0|max:50', 'choice' => 'sometimes|string|max:20',
            'item' => 'sometimes|string|max:20', 'bin' => 'sometimes|integer|min:0|max:10',
            'a' => 'sometimes|string|max:20', 'b' => 'sometimes|string|max:20',
        ]);

        return DB::transaction(fn () => MiniGameService::move($this->owned($game, $id), $data['sessionToken'], $data));
    }

    private function owned(GameAccess $game, int $id): object
    {
        return DB::table('game_mini_game_attempts')->whereIn('profile_id', DB::table('student_game_profiles')
            ->where('student_id', $game->user()->id)->where('institution_id', $game->user()->institution_id)->select('id'))
            ->lockForUpdate()->find($id) ?? abort(404);
    }
}
