<?php

namespace Tests\Feature\Game;

use App\Models\User;
use Database\Seeders\GameSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class FoundationTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    public function test_game_routes_are_hidden_while_the_feature_flag_is_off(): void
    {
        config(['learning.game_enabled' => false]);
        $student = $this->demo('student');

        $this->actingAs($student)->getJson('/api/v1/game/dashboard')->assertNotFound();
        $this->getJson('/api/v1/game/worlds')->assertNotFound();
        $this->getJson('/api/v1/workspace')->assertOk()->assertJsonPath('features.game', false);
    }

    public function test_game_routes_require_authentication(): void
    {
        config(['learning.game_enabled' => true]);

        $this->getJson('/api/v1/game/dashboard')->assertUnauthorized();
    }

    public function test_seed_creates_grade_six_world_with_a_hundred_configurable_levels_and_catalogue(): void
    {
        $world = DB::table('game_worlds')->sole();
        $this->assertSame(6, (int) $world->grade);
        $this->assertSame('Wonderwood Discovery Island', $world->name);
        $counts = DB::table('game_levels')->where('world_id', $world->id)->orderBy('level_number')->pluck('question_count')->all();
        $this->assertSame(array_fill(0, 100, 10), array_map('intval', $counts), '100 levels of 10 questions');
        $this->assertSame(100, DB::table('game_levels')->where('status', 'draft')->count());
        $this->assertSame([52, 250], array_map('intval', DB::table('game_levels')->whereIn('level_number', [1, 100])->orderBy('level_number')->pluck('xp_reward')->all()));
        $this->assertSame(11, DB::table('game_mini_games')->count(), 'Ten original games plus the lesson game.');
        $this->assertTrue(DB::table('game_avatar_items')->where('is_starter', true)->whereIn('item_code', ['base_male', 'base_female'])->count() === 2);

        $this->seed(GameSeeder::class);
        $this->assertSame(1, DB::table('game_worlds')->count());
        $this->assertSame(100, DB::table('game_levels')->count());
    }

    public function test_student_dashboard_creates_one_grade_profile_and_tracks_the_current_level(): void
    {
        config(['learning.game_enabled' => true]);
        $student = $this->demo('student');

        $this->actingAs($student)->getJson('/api/v1/game/dashboard')->assertOk()
            ->assertJsonPath('world.grade', 6)
            ->assertJsonPath('profile.characterReady', false)
            ->assertJsonPath('profile.totalXp', 0)
            ->assertJsonPath('profile.coins', 0)
            ->assertJsonPath('levels.published', 0)
            ->assertJsonPath('levels.current', null);
        $this->getJson('/api/v1/game/dashboard')->assertOk();
        $this->assertSame(1, DB::table('student_game_profiles')->where('student_id', $student->id)->count());

        $levels = DB::table('game_levels')->orderBy('level_number')->pluck('id');
        DB::table('game_levels')->whereIn('id', $levels->take(3))->update(['status' => 'published']);
        $profile = DB::table('student_game_profiles')->where('student_id', $student->id)->value('id');
        DB::table('student_game_progress')->insert([
            'profile_id' => $profile, 'level_id' => $levels[0], 'state' => 'completed',
            'quiz_passed_at' => now(), 'completed_at' => now(),
        ]);

        $this->getJson('/api/v1/game/dashboard')->assertOk()
            ->assertJsonPath('levels.published', 3)
            ->assertJsonPath('levels.completed', 1)
            ->assertJsonPath('levels.current.number', 2);
    }

    public function test_student_without_a_published_world_gets_an_empty_dashboard(): void
    {
        config(['learning.game_enabled' => true]);
        DB::table('game_worlds')->update(['status' => 'draft']);

        $this->actingAs($this->demo('student'))->getJson('/api/v1/game/dashboard')->assertOk()
            ->assertJsonPath('world', null);
        $this->assertSame(0, DB::table('student_game_profiles')->count());
    }

    public function test_world_visibility_follows_role_grade_status_and_institution(): void
    {
        config(['learning.game_enabled' => true]);
        $demo = DB::table('institutions')->where('demo', true)->value('id');
        DB::table('game_worlds')->insert([
            'institution_id' => $demo, 'grade' => 7, 'slug' => 'mountain-expedition', 'name' => 'Mountain Expedition',
            'status' => 'published', 'published_at' => now(),
        ]);
        $other = DB::table('institutions')->insertGetId(['name' => 'Other School']);
        DB::table('game_worlds')->insert([
            'institution_id' => $other, 'grade' => 6, 'slug' => 'wonderwood-discovery-island', 'name' => 'Other Wonderwood',
            'status' => 'published', 'published_at' => now(),
        ]);
        $otherTeacher = User::create([
            'name' => 'Other teacher', 'email' => 'teacher@other.example', 'password' => 'Password!123',
            'role' => 'teacher', 'institution_id' => $other,
        ]);
        $otherClass = DB::table('classes')->insertGetId(['institution_id' => $other, 'name' => '6 A', 'grade' => 6]);
        DB::table('class_members')->insert(['class_id' => $otherClass, 'user_id' => $otherTeacher->id]);

        // Student: only enrolled grade, no staff-only fields.
        $this->actingAs($this->demo('student'))->getJson('/api/v1/game/worlds')->assertOk()
            ->assertJsonCount(1, 'worlds')->assertJsonPath('worlds.0.grade', 6)
            ->assertJsonMissingPath('worlds.0.status');

        // Teacher: grades of own classes, with configuration counts.
        $this->actingAs($this->demo('teacher'))->getJson('/api/v1/game/worlds')->assertOk()
            ->assertJsonCount(1, 'worlds')->assertJsonPath('worlds.0.status', 'published')
            ->assertJsonPath('worlds.0.levelCount', 100)->assertJsonPath('worlds.0.publishedLevelCount', 0);

        // Admin: every world in own institution, never another tenant's.
        $this->actingAs($this->demo('admin'))->getJson('/api/v1/game/worlds')->assertOk()
            ->assertJsonCount(2, 'worlds')->assertJsonMissing(['name' => 'Other Wonderwood']);

        $this->actingAs($otherTeacher)->getJson('/api/v1/game/worlds')->assertOk()
            ->assertJsonCount(1, 'worlds')->assertJsonPath('worlds.0.name', 'Other Wonderwood');

        // Draft worlds are hidden from students; guardians and staff dashboards are refused.
        DB::table('game_worlds')->where('institution_id', $demo)->update(['status' => 'draft']);
        $this->actingAs($this->demo('student'))->getJson('/api/v1/game/worlds')->assertOk()->assertJsonCount(0, 'worlds');
        $this->actingAs($this->demo('parent'))->getJson('/api/v1/game/worlds')->assertForbidden();
        $this->actingAs($this->demo('teacher'))->getJson('/api/v1/game/dashboard')->assertForbidden();
    }

    public function test_workspace_exposes_the_flag_to_students_but_not_guardians(): void
    {
        config(['learning.game_enabled' => true]);

        $this->actingAs($this->demo('student'))->getJson('/api/v1/workspace')->assertOk()->assertJsonPath('features.game', true);
        $this->actingAs($this->demo('parent'))->getJson('/api/v1/workspace')->assertOk()->assertJsonPath('features.game', false);
    }

    private function demo(string $role): User
    {
        return User::where('email', "$role@demo.mathpath.lk")->sole();
    }
}
