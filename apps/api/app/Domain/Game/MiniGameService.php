<?php

namespace App\Domain\Game;

use App\Domain\Game\MiniGames\LessonGame;
use App\Domain\Game\MiniGames\MiniGames;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Optional bonus mini-games (report §4, §8, §18). The server issues an opaque session token (only its hash is
 * stored) and generates the board; completion is accepted only when the submitted evidence satisfies the
 * game's objectives. Nothing here can affect quiz marks or level unlocking.
 */
class MiniGameService
{
    public const SESSION_MINUTES = 120;

    /** @return array{0: int, 1: string, 2: array} attempt id, plain session token, client config */
    public static function start(object $profile, object $level, object $miniGame, object $world): array
    {
        self::abandonOpen($profile->id, $level->id);
        $definition = MiniGames::for($miniGame->code);
        $launch = json_decode($miniGame->launch_config ?? 'null', true) ?: [];
        $board = $definition instanceof LessonGame && isset($launch['lesson'])
            ? $definition->generateFor((int) $world->grade, $launch['lesson'])
            : $definition->generate((int) $world->grade);
        $token = Str::random(48);
        $id = DB::table('game_mini_game_attempts')->insertGetId([
            'profile_id' => $profile->id, 'level_id' => $level->id, 'mini_game_id' => $miniGame->id,
            'status' => 'in_progress', 'session_token_hash' => hash('sha256', $token), 'started_at' => now(),
            'objective_state' => json_encode(['type' => $miniGame->code, 'grade' => (int) $world->grade, ...$board], JSON_UNESCAPED_UNICODE),
        ]);

        return [$id, $token, $board['config']];
    }

    public static function recordSkip(object $profile, object $level, object $miniGame): void
    {
        self::abandonOpen($profile->id, $level->id);
        DB::table('game_mini_game_attempts')->insert([
            'profile_id' => $profile->id, 'level_id' => $level->id, 'mini_game_id' => $miniGame->id,
            'status' => 'skipped', 'skipped_at' => now(),
        ]);
    }

    public static function skip(object $attempt): void
    {
        abort_if($attempt->status === 'completed', 409, 'This bonus game is already complete.');
        if ($attempt->status === 'in_progress') {
            DB::table('game_mini_game_attempts')->where('id', $attempt->id)->update([
                'status' => 'skipped', 'skipped_at' => now(), 'session_token_hash' => null,
            ]);
        }
    }

    /**
     * One move in a lesson game: checked and recorded on the server, so the answer key never reaches the
     * browser. Only the first answer to each round counts.
     */
    public static function move(object $attempt, string $token, array $move): array
    {
        self::requireOpen($attempt, $token);
        $state = json_decode($attempt->objective_state, true);
        $definition = MiniGames::for($state['type']);
        abort_unless($definition instanceof LessonGame, 404);
        [$state, $response] = $definition->move($state, $move);
        DB::table('game_mini_game_attempts')->where('id', $attempt->id)->update(['objective_state' => json_encode($state, JSON_UNESCAPED_UNICODE)]);

        return $response;
    }

    private static function requireOpen(object $attempt, string $token): void
    {
        $reject = fn (string $message) => throw ValidationException::withMessages(['evidence' => [$message]]);
        if ($attempt->status !== 'in_progress' || $attempt->session_token_hash === null
            || ! hash_equals($attempt->session_token_hash, hash('sha256', $token))) {
            $reject('This game session is not valid. Start the bonus game again.');
        }
        if (now()->diffInMinutes($attempt->started_at, true) > self::SESSION_MINUTES) {
            $reject('This game session has expired. Start the bonus game again.');
        }
    }

    /** Validation rules for the evidence of the game this attempt is playing. */
    public static function evidenceRules(object $attempt): array
    {
        $state = json_decode($attempt->objective_state ?? 'null', true);

        return $state ? MiniGames::for($state['type'])->evidenceRules() : [];
    }

    /**
     * Validate evidence, mark complete and pay the level's bonus once (first completion per level only).
     *
     * @return array{rewards: array{xp: int, coins: int}, newAchievements: list<array>}
     */
    public static function complete(object $attempt, string $token, array $evidence, int $mistakes): array
    {
        $reject = fn (string $message) => throw ValidationException::withMessages(['evidence' => [$message]]);
        if ($attempt->status === 'completed') {
            return ['rewards' => QuizService::rewardsFor('mini_game_attempt', $attempt->id), 'newAchievements' => []];
        }
        if ($attempt->status !== 'in_progress' || $attempt->session_token_hash === null
            || ! hash_equals($attempt->session_token_hash, hash('sha256', $token))) {
            $reject('This game session is not valid. Start the bonus game again.');
        }
        if (now()->diffInMinutes($attempt->started_at, true) > self::SESSION_MINUTES) {
            $reject('This game session has expired. Start the bonus game again.');
        }
        $state = json_decode($attempt->objective_state, true);
        if (MiniGames::for($state['type']) instanceof LessonGame) {
            // Lesson games are judged only from the moves the server recorded.
            $evidence = ['moves' => $state['moves'] ?? []];
            $mistakes = (int) ($state['moves']['mistakes'] ?? 0);
        }
        if ($reason = MiniGames::for($state['type'])->validate($state['config'], $state['secret'], $evidence)) {
            $reject($reason);
        }
        DB::table('game_mini_game_attempts')->where('id', $attempt->id)->update([
            'status' => 'completed', 'completed_at' => now(), 'session_token_hash' => null,
            'objective_state' => json_encode([...$state, 'result' => ['evidence' => $evidence, 'mistakes' => $mistakes]], JSON_UNESCAPED_UNICODE),
        ]);

        $bonus = DB::table('game_level_mini_games')->where('level_id', $attempt->level_id)
            ->where('mini_game_id', $attempt->mini_game_id)->first();
        $rewards = RewardLedger::award($attempt->profile_id, (int) ($bonus->bonus_xp ?? 0), (int) ($bonus->bonus_coins ?? 0),
            'mini_game_bonus', 'mini_game_attempt', $attempt->id, "bonus:{$attempt->level_id}");

        return ['rewards' => $rewards, 'newAchievements' => Achievements::evaluate(DB::table('student_game_profiles')->find($attempt->profile_id))];
    }

    private static function abandonOpen(int $profileId, int $levelId): void
    {
        DB::table('game_mini_game_attempts')->where('profile_id', $profileId)->where('level_id', $levelId)
            ->where('status', 'in_progress')->update(['status' => 'abandoned', 'session_token_hash' => null]);
    }
}
