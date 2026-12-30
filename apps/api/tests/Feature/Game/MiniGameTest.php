<?php

namespace Tests\Feature\Game;

use App\Domain\Game\MiniGames\EquationMatch;
use App\Domain\Game\MiniGameService;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class MiniGameTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    private int $level1;

    private int $level2;

    private int $profile;

    protected function setUp(): void
    {
        parent::setUp();
        config(['learning.game_enabled' => true]);
        $levels = DB::table('game_levels')->orderBy('level_number')->pluck('id');
        [$this->level1, $this->level2] = [$levels[0], $levels[1]];
        DB::table('game_levels')->whereIn('id', [$this->level1, $this->level2])->update(['status' => 'published', 'published_at' => now()]);
        $this->actingAs($this->demo('teacher'))->putJson("/api/v1/teacher/game/levels/{$this->level1}/mini-game", [
            'miniGameId' => DB::table('game_mini_games')->where('code', 'equation_match')->value('id'), 'bonusXp' => 25, 'bonusCoins' => 15,
        ])->assertOk()->assertJsonPath('levels.0.miniGame.title', 'Equation Match')->assertJsonPath('levels.0.miniGame.bonusCoins', 15);
        $this->actingAs($this->demo('student'))->getJson('/api/v1/game/dashboard')->assertOk();
        $this->profile = DB::table('student_game_profiles')->value('id');
    }

    public function test_bonus_game_opens_only_after_the_quiz_is_passed(): void
    {
        $this->postJson("/api/v1/game/levels/{$this->level1}/mini-game-attempts")->assertStatus(409);
        $this->postJson("/api/v1/game/levels/{$this->level1}/mini-game-attempts", ['skip' => true])->assertStatus(409);
        $this->passLevel($this->level1);

        $session = $this->postJson("/api/v1/game/levels/{$this->level1}/mini-game-attempts")->assertOk()
            ->assertJsonPath('status', 'in_progress')->assertJsonPath('miniGame.code', 'equation_match')
            ->assertJsonCount(12, 'config.tiles')->assertJsonPath('config.pairsRequired', 6)->assertJsonPath('config.bonusXp', 25)
            ->assertJsonMissingPath('config.values')->assertJsonMissingPath('secret')->json();
        $this->assertSame(hash('sha256', $session['sessionToken']), DB::table('game_mini_game_attempts')->value('session_token_hash'));
        $this->postJson("/api/v1/game/levels/{$this->level2}/mini-game-attempts")->assertNotFound();
    }

    public function test_skipping_is_recorded_and_never_blocks_the_next_level(): void
    {
        $this->passLevel($this->level1);
        $this->postJson("/api/v1/game/levels/{$this->level1}/mini-game-attempts", ['skip' => true])->assertOk()->assertJsonPath('status', 'skipped');
        $this->assertSame(['completed', 'available'], $this->states());

        $session = $this->postJson("/api/v1/game/levels/{$this->level1}/mini-game-attempts")->json();
        $this->postJson("/api/v1/game/mini-game-attempts/{$session['attemptId']}/skip")->assertOk()->assertJsonPath('status', 'skipped');
        $this->assertSame(['completed', 'available'], $this->states());
        $this->assertSame('skipped', collect($this->map())->first()['miniGame']);
        $this->assertSame(2, DB::table('game_mini_game_attempts')->where('status', 'skipped')->count());
    }

    public function test_completion_requires_valid_token_and_correct_pairs(): void
    {
        $this->passLevel($this->level1);
        $session = $this->postJson("/api/v1/game/levels/{$this->level1}/mini-game-attempts")->json();
        $complete = "/api/v1/game/mini-game-attempts/{$session['attemptId']}/complete";
        $state = json_decode(DB::table('game_mini_game_attempts')->find($session['attemptId'])->objective_state, true);
        $pairs = collect($state['secret']['values'])->groupBy(fn ($value) => $value, true)->map(fn ($group) => $group->keys()->all())->values()->all();
        $this->assertCount(6, $pairs);

        $this->postJson($complete, ['sessionToken' => 'forged-token', 'evidence' => ['pairs' => $pairs]])->assertUnprocessable();
        $wrong = [[$pairs[0][0], $pairs[1][0]], ...array_slice($pairs, 2)];
        $this->postJson($complete, ['sessionToken' => $session['sessionToken'], 'evidence' => ['pairs' => $wrong]])->assertUnprocessable();
        $this->postJson($complete, ['sessionToken' => $session['sessionToken'], 'evidence' => ['pairs' => array_slice($pairs, 0, 5)]])->assertUnprocessable();
        $this->postJson($complete, ['sessionToken' => $session['sessionToken'], 'evidence' => ['pairs' => [...array_slice($pairs, 0, 5), $pairs[0]]]])->assertUnprocessable();
        $this->postJson($complete, ['sessionToken' => $session['sessionToken'], 'evidence' => ['pairs' => [['zzz', 'yyy'], ...array_slice($pairs, 1)]]])->assertUnprocessable();

        $this->postJson($complete, ['sessionToken' => $session['sessionToken'], 'evidence' => ['pairs' => $pairs], 'mistakes' => 2])->assertOk()->assertJsonPath('status', 'completed');
        $this->postJson($complete, ['sessionToken' => $session['sessionToken'], 'evidence' => ['pairs' => $pairs]])->assertOk();
        $this->postJson("/api/v1/game/mini-game-attempts/{$session['attemptId']}/skip")->assertStatus(409);
        $this->assertSame('completed', collect($this->map())->first()['miniGame']);
        $this->assertNull(DB::table('game_mini_game_attempts')->value('session_token_hash'));
        // A later skip does not hide an earlier completion.
        $this->postJson("/api/v1/game/levels/{$this->level1}/mini-game-attempts", ['skip' => true])->assertOk();
        $this->assertSame('completed', collect($this->map())->first()['miniGame']);

        // Mini-game results never change quiz marks.
        $this->assertSame(1, DB::table('game_attempts')->where('passed', true)->count());
        $this->assertSame(100.0, (float) DB::table('student_game_progress')->value('best_percentage'));
    }

    public function test_expired_sessions_and_other_students_are_rejected(): void
    {
        $this->passLevel($this->level1);
        $session = $this->postJson("/api/v1/game/levels/{$this->level1}/mini-game-attempts")->json();
        $peer = User::where('email', 'kavindu@demo.mathpath.lk')->sole();
        $this->actingAs($peer)->postJson("/api/v1/game/mini-game-attempts/{$session['attemptId']}/skip")->assertNotFound();
        $this->postJson("/api/v1/game/mini-game-attempts/{$session['attemptId']}/complete", ['sessionToken' => $session['sessionToken'], 'evidence' => ['pairs' => [['a', 'b']]]])->assertNotFound();

        $this->actingAs($this->demo('student'));
        DB::table('game_mini_game_attempts')->update(['started_at' => now()->subMinutes(MiniGameService::SESSION_MINUTES + 1)]);
        $state = json_decode(DB::table('game_mini_game_attempts')->value('objective_state'), true);
        $pairs = collect($state['secret']['values'])->groupBy(fn ($value) => $value, true)->map(fn ($group) => $group->keys()->all())->values()->all();
        $this->postJson("/api/v1/game/mini-game-attempts/{$session['attemptId']}/complete", ['sessionToken' => $session['sessionToken'], 'evidence' => ['pairs' => $pairs]])->assertUnprocessable();

        // Starting again abandons the old session.
        $this->postJson("/api/v1/game/levels/{$this->level1}/mini-game-attempts")->assertOk();
        $this->assertSame('abandoned', DB::table('game_mini_game_attempts')->find($session['attemptId'])->status);
    }

    public function test_boards_have_distinct_values_and_unique_tiles(): void
    {
        foreach ([9, 10] as $grade) {
            $generated = (new EquationMatch)->generate($grade);
            $board = ['tiles' => $generated['config']['tiles'], 'values' => $generated['secret']['values']];
            $this->assertCount(12, $board['tiles']);
            $this->assertCount(12, array_unique(array_column($board['tiles'], 'id')));
            $this->assertCount(6, array_unique($board['values']));
            foreach (array_count_values($board['values']) as $count) {
                $this->assertSame(2, $count);
            }
        }
    }

    public function test_number_runner_and_shape_builder_play_end_to_end_for_grade_nine(): void
    {
        $this->passLevel($this->level1);
        foreach (['number_runner', 'shape_builder'] as $code) {
            $this->actingAs($this->demo('teacher'))->putJson("/api/v1/teacher/game/levels/{$this->level1}/mini-game", [
                'miniGameId' => DB::table('game_mini_games')->where('code', $code)->value('id'),
            ])->assertOk();
            $this->actingAs($this->demo('student'));
            $session = $this->postJson("/api/v1/game/levels/{$this->level1}/mini-game-attempts")->assertOk()
                ->assertJsonPath('miniGame.code', $code)->assertJsonMissingPath('config.correct')->json();
            $state = json_decode(DB::table('game_mini_game_attempts')->find($session['attemptId'])->objective_state, true);
            $evidence = $code === 'number_runner'
                ? ['choices' => array_values($state['secret']['correct'])]
                : ['shapes' => array_map(fn ($round) => $this->buildable($round), $state['config']['rounds'])];
            $bad = $code === 'number_runner' ? ['choices' => array_fill(0, 8, null)] : ['shapes' => array_fill(0, 4, ['w' => 1, 'h' => 1])];
            $url = "/api/v1/game/mini-game-attempts/{$session['attemptId']}/complete";
            $this->postJson($url, ['sessionToken' => $session['sessionToken'], 'evidence' => $bad])->assertUnprocessable();
            $this->postJson($url, ['sessionToken' => $session['sessionToken'], 'evidence' => ['pairs' => [['a', 'b']]]])->assertUnprocessable();
            $this->postJson($url, ['sessionToken' => $session['sessionToken'], 'evidence' => $evidence])->assertOk()->assertJsonPath('status', 'completed');
        }
        $this->assertSame(['completed', 'available'], $this->states());
    }

    private function buildable(array $round): array
    {
        foreach (range(1, 10) as $w) {
            foreach (range(1, 8) as $h) {
                if (\App\Domain\Game\MiniGames\ShapeBuilder::meets($round, $w, $h)) {
                    return ['w' => $w, 'h' => $h];
                }
            }
        }

        return ['w' => 1, 'h' => 1];
    }

    public function test_only_playable_grade_appropriate_games_can_be_assigned(): void
    {
        $this->actingAs($this->demo('teacher'));
        $planned = DB::table('game_mini_games')->where('code', 'math_duel')->value('id');
        DB::table('game_mini_games')->where('code', 'strategy_arena')->update(['min_grade' => 10]);
        $tooOld = DB::table('game_mini_games')->where('code', 'strategy_arena')->value('id');
        $this->putJson("/api/v1/teacher/game/levels/{$this->level2}/mini-game", ['miniGameId' => $planned])->assertUnprocessable();
        $this->putJson("/api/v1/teacher/game/levels/{$this->level2}/mini-game", ['miniGameId' => $tooOld])->assertUnprocessable();
        $this->putJson("/api/v1/teacher/game/levels/{$this->level1}/mini-game", ['miniGameId' => null])->assertOk()
            ->assertJsonPath('levels.0.miniGame', null);
        $this->actingAs($this->demo('student'))->putJson("/api/v1/teacher/game/levels/{$this->level1}/mini-game", ['miniGameId' => null])->assertForbidden();
    }

    private function passLevel(int $level): void
    {
        DB::table('game_attempts')->insert([
            'profile_id' => $this->profile, 'level_id' => $level, 'attempt_number' => 1, 'status' => 'submitted',
            'total_questions' => 10, 'total_marks' => 10, 'score' => 10, 'percentage' => 100, 'passed' => true,
            'started_at' => now(), 'submitted_at' => now(),
        ]);
        DB::table('student_game_progress')->insert([
            'profile_id' => $this->profile, 'level_id' => $level, 'state' => 'completed', 'best_percentage' => 100,
            'quiz_passed_at' => now(), 'completed_at' => now(),
        ]);
    }

    private function map(): array
    {
        return $this->getJson('/api/v1/game/worlds/'.DB::table('game_worlds')->value('id').'/map')->json('nodes');
    }

    private function states(): array
    {
        return array_column(array_slice($this->map(), 0, 2), 'state');
    }

    private function demo(string $role): User
    {
        return User::where('email', "$role@demo.mathpath.lk")->sole();
    }
}
