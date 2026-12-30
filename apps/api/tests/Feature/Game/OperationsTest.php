<?php

namespace Tests\Feature\Game;

use App\Domain\Game\RewardLedger;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Tests\TestCase;

/** Roadmap phase 9: rollout, monitoring and student data operations (report §18, §21). */
class OperationsTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    public function test_institution_rollout_overrides_the_global_flag(): void
    {
        $student = $this->demo('student');
        $institution = $student->institution_id;
        config(['learning.game_enabled' => false]);
        $this->actingAs($student)->getJson('/api/v1/game/dashboard')->assertNotFound();

        $this->artisan('game:rollout', ['institution' => $institution, 'state' => 'on'])->assertExitCode(0);
        $this->getJson('/api/v1/game/dashboard')->assertOk();
        $this->getJson('/api/v1/workspace')->assertJsonPath('features.game', true);

        config(['learning.game_enabled' => true]);
        $this->artisan('game:rollout', ['institution' => $institution, 'state' => 'off'])->assertExitCode(0);
        $this->getJson('/api/v1/game/dashboard')->assertNotFound();
        $this->getJson('/api/v1/workspace')->assertJsonPath('features.game', false);

        $this->artisan('game:rollout', ['institution' => $institution, 'state' => 'default'])->assertExitCode(0);
        $this->getJson('/api/v1/game/dashboard')->assertOk();
        $this->artisan('game:rollout', ['institution' => $institution, 'state' => 'maybe'])->assertExitCode(1);
        $this->artisan('game:rollout', ['institution' => 99999, 'state' => 'on'])->assertExitCode(1);
        $this->assertSame(3, DB::table('audit_logs')->where('action', 'like', 'game.rollout.%')->count());
    }

    public function test_health_check_flags_ledger_and_pool_problems_and_fixes_expired_sessions(): void
    {
        config(['learning.game_enabled' => true]);
        $this->artisan('game:health')->assertExitCode(0);

        // A published level without enough questions is critical.
        DB::table('game_levels')->where('level_number', 1)->update(['status' => 'published', 'published_at' => now()]);
        $this->artisan('game:health')->assertExitCode(1);
        DB::table('game_levels')->where('level_number', 1)->update(['status' => 'draft']);

        $this->actingAs($this->demo('student'))->getJson('/api/v1/game/dashboard');
        $profile = DB::table('student_game_profiles')->value('id');
        DB::table('game_mini_game_attempts')->insert([
            'profile_id' => $profile, 'level_id' => DB::table('game_levels')->value('id'),
            'mini_game_id' => DB::table('game_mini_games')->value('id'), 'status' => 'in_progress',
            'session_token_hash' => str_repeat('a', 64), 'started_at' => now()->subHours(5),
        ]);
        $this->artisan('game:health', ['--fix' => true])->assertExitCode(0);
        $this->assertSame('abandoned', DB::table('game_mini_game_attempts')->value('status'));
        $this->assertNull(DB::table('game_mini_game_attempts')->value('session_token_hash'));

        DB::table('student_game_profiles')->update(['coin_balance_cache' => 50]);
        $this->artisan('game:health')->assertExitCode(1);
    }

    public function test_unusual_rewards_and_client_errors_are_logged(): void
    {
        config(['learning.game_enabled' => true, 'learning.game_daily_coin_alert' => 100]);
        Log::spy();
        $this->actingAs($this->demo('student'))->getJson('/api/v1/game/dashboard');
        $profile = DB::table('student_game_profiles')->value('id');

        DB::transaction(fn () => RewardLedger::post($profile, RewardLedger::COIN, 20, 'test', 'test', null, 'small'));
        Log::shouldNotHaveReceived('warning', fn ($message) => $message === 'game.reward_anomaly');
        DB::transaction(fn () => RewardLedger::post($profile, RewardLedger::COIN, 60, 'test', 'test', null, 'large'));
        Log::shouldHaveReceived('warning')->withArgs(fn ($message, $context) => $message === 'game.reward_anomaly' && $context['amount'] === 60)->once();

        $this->postJson('/api/v1/game/client-errors', ['kind' => 'canvas_load', 'scene' => 'number_runner', 'message' => 'WebGL unavailable'])
            ->assertOk()->assertJsonPath('recorded', true);
        Log::shouldHaveReceived('warning')->withArgs(fn ($message, $context) => $message === 'game.client_error'
            && $context['scene'] === 'number_runner' && $context['kind'] === 'canvas_load')->once();
        $this->postJson('/api/v1/game/client-errors', ['kind' => 'anything'])->assertUnprocessable();
        $this->postJson('/api/v1/game/client-errors', ['kind' => 'scene_error', 'scene' => '../etc'])->assertUnprocessable();
    }

    public function test_student_data_can_be_exported_and_deleted(): void
    {
        config(['learning.game_enabled' => true]);
        $student = $this->demo('student');
        $this->actingAs($student)->putJson('/api/v1/game/character', ['basePresentation' => 'female', 'characterName' => 'Explorer'])->assertOk();
        $profile = DB::table('student_game_profiles')->value('id');
        DB::transaction(fn () => RewardLedger::post($profile, RewardLedger::XP, 10, 'test', 'test', null, 'x'));
        $peer = User::where('email', 'kavindu@demo.mathpath.lk')->sole();
        $this->actingAs($peer)->getJson('/api/v1/game/dashboard');

        $path = tempnam(sys_get_temp_dir(), 'game-export');
        $this->artisan('game:student-data', ['user' => $student->id, '--export' => $path])->assertExitCode(0);
        $export = json_decode(file_get_contents($path), true);
        unlink($path);
        $this->assertSame($student->id, $export['student']['id']);
        $this->assertCount(1, $export['profiles']);
        $this->assertCount(1, $export['ledger']);
        $this->assertNotEmpty($export['items']);
        $this->assertStringNotContainsString('secret', json_encode($export['bonusGames']));

        $this->artisan('game:student-data', ['user' => $student->id, '--delete' => true])
            ->expectsConfirmation('Permanently delete all Game Mode data for '.$student->name.' (1 profile(s))? This cannot be undone.', 'no')
            ->assertExitCode(1);
        $this->assertSame(2, DB::table('student_game_profiles')->count());

        $this->artisan('game:student-data', ['user' => $student->id, '--delete' => true, '--force' => true])->assertExitCode(0);
        $this->assertSame(0, DB::table('student_game_profiles')->where('student_id', $student->id)->count());
        $this->assertSame(0, DB::table('game_transactions')->count());
        $this->assertSame(0, DB::table('student_avatar_items')->count());
        $this->assertSame(1, DB::table('student_game_profiles')->where('student_id', $peer->id)->count());
        $this->assertDatabaseHas('audit_logs', ['action' => 'game.student_data_deleted', 'resource' => 'user:'.$student->id]);
        $this->artisan('game:student-data', ['user' => $this->demo('teacher')->id])->assertExitCode(1);
    }

    private function demo(string $role): User
    {
        return User::where('email', "$role@demo.mathpath.lk")->sole();
    }
}
