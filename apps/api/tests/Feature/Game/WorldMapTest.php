<?php

namespace Tests\Feature\Game;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class WorldMapTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    protected function setUp(): void
    {
        parent::setUp();
        config(['learning.game_enabled' => true]);
    }

    public function test_map_shows_a_hundred_nodes_with_sequential_unlocking_from_quiz_results_only(): void
    {
        $student = $this->demo('student');
        $world = DB::table('game_worlds')->value('id');
        $levels = $this->levels();
        DB::table('game_levels')->whereIn('id', $levels->take(4))->update(['status' => 'published', 'published_at' => now()]);

        $nodes = $this->actingAs($student)->getJson("/api/v1/game/worlds/$world/map")->assertOk()
            ->assertJsonCount(100, 'nodes')->json('nodes');
        $this->assertSame(['available', 'locked', 'locked', 'locked', 'locked'], array_column(array_slice($nodes, 0, 5), 'state'));
        $this->assertSame('previous_incomplete', $nodes[1]['reason']);
        $this->assertSame('not_published', $nodes[4]['reason']);
        $this->assertNull($nodes[4]['title'], 'Draft level titles are not shown to students.');

        $profile = DB::table('student_game_profiles')->where('student_id', $student->id)->value('id');
        DB::table('student_game_progress')->insert([
            'profile_id' => $profile, 'level_id' => $levels[0], 'state' => 'completed',
            'best_percentage' => 80, 'quiz_passed_at' => now(), 'completed_at' => now(),
        ]);
        // A skipped mini-game on level 1 must not affect unlocking.
        $miniGame = DB::table('game_mini_games')->where('code', 'equation_match')->value('id');
        DB::table('game_level_mini_games')->insert(['level_id' => $levels[0], 'mini_game_id' => $miniGame]);
        DB::table('game_mini_game_attempts')->insert([
            'profile_id' => $profile, 'level_id' => $levels[0], 'mini_game_id' => $miniGame,
            'status' => 'skipped', 'skipped_at' => now(),
        ]);
        DB::table('game_attempts')->insert([
            'profile_id' => $profile, 'level_id' => $levels[1], 'attempt_number' => 1, 'status' => 'in_progress',
            'total_questions' => 11, 'total_marks' => 11, 'started_at' => now(),
        ]);

        $nodes = $this->getJson("/api/v1/game/worlds/$world/map")->assertOk()->json('nodes');
        $this->assertSame(['completed', 'in_progress', 'locked'], array_column(array_slice($nodes, 0, 3), 'state'));
        $this->assertSame(80.0, (float) $nodes[0]['bestPercentage']);
        $this->assertSame('skipped', $nodes[0]['miniGame']);
        $this->assertNull($nodes[1]['miniGame']);
    }

    public function test_level_briefing_reports_eligibility_and_hides_drafts(): void
    {
        $student = $this->demo('student');
        $levels = $this->levels();
        $this->mapQuestions($levels[0], 12);
        DB::table('game_levels')->whereIn('id', $levels->take(2))->update(['status' => 'published', 'published_at' => now()]);
        DB::table('game_levels')->where('id', $levels[0])->update(['max_attempts' => 2, 'topic_summary' => 'Place value']);

        $this->actingAs($student)->getJson("/api/v1/game/levels/{$levels[0]}")->assertOk()
            ->assertJsonPath('level.number', 1)->assertJsonPath('level.questionCount', 10)
            ->assertJsonPath('level.passPercentage', 60)->assertJsonPath('level.estimatedMinutes', 10)->assertJsonPath('level.timeLimitMinutes', 10)
            ->assertJsonPath('level.state', 'available')->assertJsonPath('level.canStart', true)
            ->assertJsonPath('level.topicSummary', 'Place value')->assertJsonCount(1, 'level.topics')
            ->assertJsonMissingPath('level.answer');
        $this->getJson("/api/v1/game/levels/{$levels[1]}")->assertOk()
            ->assertJsonPath('level.state', 'locked')->assertJsonPath('level.canStart', false);
        $this->getJson("/api/v1/game/levels/{$levels[2]}")->assertNotFound();

        $profile = DB::table('student_game_profiles')->where('student_id', $student->id)->value('id');
        foreach ([1, 2] as $number) {
            DB::table('game_attempts')->insert([
                'profile_id' => $profile, 'level_id' => $levels[0], 'attempt_number' => $number, 'status' => 'submitted',
                'total_questions' => 10, 'total_marks' => 10, 'passed' => false, 'started_at' => now(), 'submitted_at' => now(),
            ]);
        }
        $this->getJson("/api/v1/game/levels/{$levels[0]}")->assertOk()
            ->assertJsonPath('level.attemptsUsed', 2)->assertJsonPath('level.canStart', false);

        $this->actingAs($this->demo('teacher'))->getJson("/api/v1/game/levels/{$levels[0]}")->assertForbidden();
    }

    public function test_staff_map_is_a_configuration_preview(): void
    {
        $world = DB::table('game_worlds')->value('id');

        $this->actingAs($this->demo('teacher'))->getJson("/api/v1/game/worlds/$world/map")->assertOk()
            ->assertJsonCount(100, 'nodes')->assertJsonPath('nodes.0.status', 'draft')->assertJsonPath('nodes.0.title', 'Level 1');
        $this->assertSame(0, DB::table('student_game_profiles')->count());
    }

    public function test_admin_configures_all_three_grade_worlds(): void
    {
        $admin = $this->demo('admin');
        $this->actingAs($admin);
        foreach ([10, 11] as $grade) {
            $this->postJson('/api/v1/admin/game/worlds', ['grade' => $grade])->assertOk()
                ->assertJsonPath('world.grade', $grade)->assertJsonPath('world.status', 'draft')
                ->assertJsonCount(100, 'levels')->assertJsonPath('levels.99.questionCount', 10);
        }
        $this->postJson('/api/v1/admin/game/worlds', ['grade' => 9])->assertUnprocessable();
        $this->postJson('/api/v1/admin/game/worlds', ['grade' => 8])->assertUnprocessable();
        $this->getJson('/api/v1/game/worlds')->assertOk()->assertJsonCount(3, 'worlds');
        $this->assertSame(300, DB::table('game_levels')->count());

        $grade11 = DB::table('game_worlds')->where('grade', 11)->value('id');
        $this->patchJson("/api/v1/admin/game/worlds/$grade11", ['name' => 'Science Region', 'curriculumVersion' => '2025', 'status' => 'published'])
            ->assertOk()->assertJsonPath('world.name', 'Science Region')->assertJsonPath('world.status', 'published');
        $this->patchJson("/api/v1/admin/game/worlds/$grade11", ['status' => 'draft'])->assertUnprocessable();
        $this->patchJson("/api/v1/admin/game/worlds/$grade11", ['status' => 'archived'])->assertOk();
        $this->assertDatabaseHas('audit_logs', ['action' => 'game.world.archived', 'resource' => "game_world:$grade11"]);

        $this->actingAs($this->demo('teacher'))->postJson('/api/v1/admin/game/worlds', ['grade' => 10])->assertForbidden();
        $this->patchJson("/api/v1/admin/game/worlds/$grade11", ['name' => 'x'])->assertForbidden();
    }

    public function test_level_publication_requires_a_sufficient_approved_pool(): void
    {
        // Pool rules only; curriculum sign-off is covered in CurriculumTest.
        config(['learning.game_require_curriculum_signoff' => false]);
        $teacher = $this->demo('teacher');
        $world = DB::table('game_worlds')->value('id');
        $level = $this->levels()[0];
        $this->actingAs($teacher);

        $this->patchJson("/api/v1/teacher/game/levels/$level", ['status' => 'published'])->assertUnprocessable()
            ->assertJsonValidationErrors('status');
        $this->mapQuestions($level, 9);
        $this->mapQuestions($level, 3, 'text'); // Not auto-markable, so not counted.
        $this->getJson("/api/v1/teacher/game/worlds/$world")->assertOk()
            ->assertJsonPath('levels.0.poolSize', 9)->assertJsonPath('levels.0.canPublish', false);
        $this->patchJson("/api/v1/teacher/game/levels/$level", ['status' => 'published'])->assertUnprocessable();

        $this->patchJson("/api/v1/teacher/game/levels/$level", [
            'title' => 'Place value trail', 'questionCount' => 8, 'passPercentage' => 70, 'maxAttempts' => 3, 'status' => 'published',
        ])->assertOk()->assertJsonPath('level.status', 'published')->assertJsonPath('level.title', 'Place value trail')
            ->assertJsonPath('level.passPercentage', 70)->assertJsonPath('level.poolSize', 9);
        $this->patchJson("/api/v1/teacher/game/levels/$level", ['questionCount' => 20])->assertUnprocessable();
        $this->patchJson("/api/v1/teacher/game/levels/$level", ['status' => 'draft'])->assertUnprocessable();
        $this->patchJson("/api/v1/teacher/game/levels/$level", ['status' => 'archived'])->assertOk();
        $this->assertDatabaseHas('audit_logs', ['action' => 'game.level.published', 'resource' => "game_level:$level"]);

        // Teachers only manage worlds for grades they teach; students cannot manage at all.
        $grade10 = DB::table('game_worlds')->insertGetId([
            'institution_id' => DB::table('institutions')->where('demo', true)->value('id'),
            'grade' => 10, 'slug' => 'modern-engineering-city', 'name' => 'Modern Engineering City', 'status' => 'draft',
        ]);
        $grade10Level = DB::table('game_levels')->insertGetId([
            'institution_id' => DB::table('institutions')->where('demo', true)->value('id'), 'world_id' => $grade10,
            'level_number' => 1, 'title' => 'Level 1', 'question_count' => 10,
        ]);
        $this->getJson("/api/v1/teacher/game/worlds/$grade10")->assertNotFound();
        $this->patchJson("/api/v1/teacher/game/levels/$grade10Level", ['title' => 'x'])->assertNotFound();
        $this->actingAs($this->demo('student'))->patchJson("/api/v1/teacher/game/levels/$level", ['title' => 'x'])->assertForbidden();
    }

    private function levels()
    {
        return DB::table('game_levels')->orderBy('level_number')->pluck('id');
    }

    private function mapQuestions(int $level, int $count, string $type = 'number'): void
    {
        $topic = DB::table('topics')->where('slug', 'numbers')->first();
        $teacher = $this->demo('teacher');
        foreach (range(1, $count) as $i) {
            $question = DB::table('questions')->insertGetId([
                'institution_id' => $topic->institution_id, 'topic_id' => $topic->id, 'author_id' => $teacher->id,
                'prompt' => "$type question $i", 'type' => $type, 'options' => '[]', 'answer' => (string) $i,
                'marks' => 1, 'status' => 'approved', 'learning_outcome' => 'Read place value',
            ]);
            DB::table('game_level_questions')->insert(['level_id' => $level, 'question_id' => $question, 'topic_id' => $topic->id]);
        }
    }

    private function demo(string $role): User
    {
        return User::where('email', "$role@demo.mathpath.lk")->sole();
    }
}
