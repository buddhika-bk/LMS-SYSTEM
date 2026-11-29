<?php

namespace Tests\Feature\Game;

use App\Domain\Game\RewardLedger;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Phase 7 exit condition: ledger and idempotency (report §16, §19). */
class RewardsTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    private int $level1;

    private int $level2;

    protected function setUp(): void
    {
        parent::setUp();
        config(['learning.game_enabled' => true]);
        $levels = DB::table('game_levels')->orderBy('level_number')->pluck('id');
        [$this->level1, $this->level2] = [$levels[0], $levels[1]];
        DB::table('game_levels')->whereIn('id', [$this->level1, $this->level2])->update(['question_count' => 2, 'xp_reward' => 50, 'status' => 'published', 'published_at' => now()]);
        foreach ([$this->level1, $this->level2] as $level) {
            foreach (range(1, 4) as $i) {
                $topic = DB::table('topics')->where('slug', 'numbers')->first();
                $question = DB::table('questions')->insertGetId([
                    'institution_id' => $topic->institution_id, 'topic_id' => $topic->id, 'author_id' => $this->demo('teacher')->id,
                    'prompt' => "Q $level $i", 'type' => 'number', 'options' => '[]', 'answer' => (string) $i, 'marks' => 1, 'status' => 'approved',
                ]);
                DB::table('game_level_questions')->insert(['level_id' => $level, 'question_id' => $question, 'topic_id' => $topic->id]);
            }
        }
        DB::table('game_level_mini_games')->insert(['level_id' => $this->level1, 'mini_game_id' => DB::table('game_mini_games')->where('code', 'equation_match')->value('id'), 'bonus_xp' => 25, 'bonus_coins' => 15]);
        $this->actingAs($this->demo('student'));
    }

    public function test_first_pass_pays_once_and_retries_or_resubmits_never_repay(): void
    {
        $attempt = $this->playQuiz($this->level1, correct: true);
        $attempt->assertJsonPath('result.rewards.xp', 50)->assertJsonPath('result.rewards.coins', 10)
            ->assertJsonPath('newAchievements.0.code', 'first_level')->assertJsonPath('newAchievements.1.code', 'perfect_quiz');
        // Level pass 50 XP / 10 coins, plus first_level (20/10) and perfect_quiz (30/15).
        $this->assertBalances(100, 35);

        $this->postJson("/api/v1/game/quiz-attempts/{$attempt->json('id')}/submit")->assertOk()->assertJsonPath('newAchievements', []);
        $this->playQuiz($this->level1, correct: true)->assertJsonPath('result.rewards.xp', 0)->assertJsonPath('newAchievements', []);
        $this->playQuiz($this->level1, correct: false);
        $this->assertBalances(100, 35);
        $this->assertSame(1, DB::table('game_transactions')->where('idempotency_key', "level-pass:{$this->level1}:xp")->count());

        $this->getJson('/api/v1/game/dashboard')->assertJsonPath('profile.totalXp', 100)->assertJsonPath('profile.coins', 35)
            ->assertJsonCount(2, 'recentAchievements');
        $this->assertSame([], RewardLedger::mismatches());
    }

    public function test_failed_quiz_and_skipped_bonus_pay_nothing_but_completed_bonus_pays_once(): void
    {
        $this->playQuiz($this->level1, correct: false);
        $this->assertBalances(0, 0);
        $this->playQuiz($this->level1, correct: true);
        $before = $this->balances();

        $this->postJson("/api/v1/game/levels/{$this->level1}/mini-game-attempts", ['skip' => true])->assertOk();
        $this->assertSame($before, $this->balances());

        foreach ([1, 2] as $run) {
            $session = $this->postJson("/api/v1/game/levels/{$this->level1}/mini-game-attempts")->json();
            $state = json_decode(DB::table('game_mini_game_attempts')->find($session['attemptId'])->objective_state, true);
            $pairs = collect($state['secret']['values'])->groupBy(fn ($value) => $value, true)->map(fn ($group) => $group->keys()->all())->values()->all();
            $url = "/api/v1/game/mini-game-attempts/{$session['attemptId']}/complete";
            $response = $this->postJson($url, ['sessionToken' => $session['sessionToken'], 'evidence' => ['pairs' => $pairs]])->assertOk();
            $response->assertJsonPath('rewards.xp', $run === 1 ? 25 : 0)->assertJsonPath('rewards.coins', $run === 1 ? 15 : 0);
            // Replaying the same completion returns the stored reward without paying again.
            $this->postJson($url, ['sessionToken' => $session['sessionToken'], 'evidence' => ['pairs' => $pairs]])->assertOk()
                ->assertJsonPath('rewards.xp', $run === 1 ? 25 : 0);
        }
        $this->assertSame([$before[0] + 25, $before[1] + 15], $this->balances());
        $this->assertSame([], RewardLedger::mismatches());
    }

    public function test_purchases_are_atomic_and_never_double_spend(): void
    {
        $this->putJson('/api/v1/game/character', ['basePresentation' => 'female', 'characterName' => 'Explorer'])->assertOk();
        $jacket = DB::table('game_avatar_items')->where('item_code', 'jacket_denim')->value('id'); // 40 coins
        $starter = DB::table('game_avatar_items')->where('item_code', 'hair_short_black')->value('id');

        $this->postJson("/api/v1/game/avatar-items/$jacket/purchase")->assertUnprocessable();
        $this->assertSame(0, DB::table('student_avatar_items')->where('item_id', $jacket)->count());

        $this->playQuiz($this->level1, correct: true); // 35 coins
        $this->playQuiz($this->level2, correct: true); // +10 → 45 coins
        $this->assertSame(45, $this->balances()[1]);

        $this->postJson("/api/v1/game/avatar-items/$jacket/purchase")->assertOk()->assertJsonPath('coins', 5);
        $this->postJson("/api/v1/game/avatar-items/$jacket/purchase")->assertOk()->assertJsonPath('coins', 5);
        $this->assertSame(1, DB::table('student_avatar_items')->where('item_id', $jacket)->count());
        $this->assertSame(1, DB::table('game_transactions')->where('transaction_type', 'purchase')->count());
        $this->postJson("/api/v1/game/avatar-items/$starter/purchase")->assertOk();
        $this->assertSame(5, $this->balances()[1]);
        $this->putJson('/api/v1/game/avatar-equipment/outerwear', ['itemId' => $jacket])->assertOk()->assertJsonPath('equipped.outerwear.code', 'jacket_denim');

        $this->getJson('/api/v1/game/achievements')->assertOk()->assertJsonPath('coins.balance', 5)
            ->assertJsonPath('coins.spent', 40)->assertJsonPath('coins.earned', 45)->assertJsonPath('items.purchased', 1)
            ->assertJsonPath('achievements.0.code', 'first_level')->assertJsonPath('achievements.0.earned', true)
            ->assertJsonPath('achievements.1.earned', false);
        $this->assertSame([], RewardLedger::mismatches());
    }

    public function test_ledger_rejects_overdraw_and_reconcile_detects_tampering(): void
    {
        $this->getJson('/api/v1/game/dashboard');
        $profile = DB::table('student_game_profiles')->value('id');
        DB::transaction(fn () => RewardLedger::post($profile, RewardLedger::COIN, 5, 'test', 'test', null, 'k1'));
        $this->assertFalse(DB::transaction(fn () => RewardLedger::post($profile, RewardLedger::COIN, 5, 'test', 'test', null, 'k1')));
        try {
            DB::transaction(fn () => RewardLedger::post($profile, RewardLedger::COIN, -6, 'test', 'test', null, 'k2'));
            $this->fail('Overdraw should be rejected.');
        } catch (\Illuminate\Validation\ValidationException $error) {
            $this->assertStringContainsString('enough coins', $error->getMessage());
        }
        $this->assertSame(5, (int) DB::table('student_game_profiles')->value('coin_balance_cache'));
        $this->assertSame(1, DB::table('game_transactions')->count());
        $this->artisan('game:reconcile-ledger')->assertExitCode(0);
        DB::table('student_game_profiles')->update(['coin_balance_cache' => 999]);
        $this->artisan('game:reconcile-ledger')->assertExitCode(1);
    }

    public function test_teacher_report_covers_own_class_only(): void
    {
        $this->playQuiz($this->level1, correct: true);
        $this->playQuiz($this->level2, correct: false);
        $peer = User::where('email', 'kavindu@demo.mathpath.lk')->sole();

        $report = $this->actingAs($this->demo('teacher'))->getJson('/api/v1/teacher/game/reports')->assertOk()
            ->assertJsonPath('world.grade', 6)->assertJsonPath('summary.students', 2)->assertJsonPath('summary.started', 1)
            ->assertJsonPath('summary.quizAttempts', 2);
        $students = collect($report->json('students'))->keyBy('id');
        $this->assertSame(1, $students[$this->demo('student')->id]['levelsCompleted']);
        $this->assertSame(2, $students[$this->demo('student')->id]['currentLevel']);
        $this->assertFalse($students[$peer->id]['started']);
        $levels = collect($report->json('levels'))->keyBy('id');
        $this->assertEquals(100, $levels[$this->level1]['passRate']);
        $this->assertEquals(0, $levels[$this->level2]['passRate']);
        $this->assertSame('ස්වාභාවික සංඛ්‍යා', $report->json('topics.0.title'));
        $this->assertEquals(50, $report->json('topics.0.correctRate'));

        // Another institution's teacher sees nothing of this class.
        $other = DB::table('institutions')->insertGetId(['name' => 'Other School']);
        $outsider = User::create(['name' => 'Outsider', 'email' => 'o@other.example', 'password' => 'Password!123', 'role' => 'teacher', 'institution_id' => $other]);
        $this->actingAs($outsider)->getJson('/api/v1/teacher/game/reports')->assertOk()->assertJsonPath('world', null);
        $this->actingAs($this->demo('student'))->getJson('/api/v1/teacher/game/reports')->assertForbidden();
    }

    private function playQuiz(int $level, bool $correct)
    {
        $attempt = $this->postJson("/api/v1/game/levels/$level/quiz-attempts")->assertOk()->json();
        foreach ($attempt['questions'] as $question) {
            $answer = json_decode(DB::table('game_attempt_questions')->find($question['id'])->marking_snapshot, true)['answer'];
            $this->putJson("/api/v1/game/quiz-attempts/{$attempt['id']}/answers/{$question['id']}", ['answer' => $correct ? $answer : 'x'])->assertOk();
        }

        return $this->postJson("/api/v1/game/quiz-attempts/{$attempt['id']}/submit")->assertOk();
    }

    private function balances(): array
    {
        $profile = DB::table('student_game_profiles')->where('student_id', $this->demo('student')->id)->first();

        return [(int) $profile->total_xp, (int) $profile->coin_balance_cache];
    }

    private function assertBalances(int $xp, int $coins): void
    {
        $this->assertSame([$xp, $coins], $this->balances());
    }

    private function demo(string $role): User
    {
        return User::where('email', "$role@demo.mathpath.lk")->sole();
    }
}
