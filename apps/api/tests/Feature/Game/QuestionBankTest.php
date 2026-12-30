<?php

namespace Tests\Feature\Game;

use App\Domain\Game\CurriculumImport;
use App\Domain\Game\QuizService;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Levels 1–10 have a bank of about 50 questions, and quizzes rotate through it per student and across students. */
class QuestionBankTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    protected function setUp(): void
    {
        parent::setUp();
        config(['learning.game_enabled' => true, 'learning.game_require_curriculum_signoff' => false]);
    }

    public function test_every_grade_plans_a_bank_of_fifty_distinct_questions_for_levels_one_to_ten(): void
    {
        foreach (\App\Domain\Grades::ALL as $grade) {
            $manifest = json_decode((string) file_get_contents(database_path("curriculum/grade-$grade/manifest.json")), true);
            $questions = collect(glob(database_path("curriculum/grade-$grade/chapter-*.json")))
                ->flatMap(fn ($file) => json_decode((string) file_get_contents($file), true)['questions'])->keyBy('key');
            foreach ($manifest['levels'] as $level) {
                $keys = $level['questions'];
                $this->assertCount($level['number'] <= 10 ? 50 : 12, $keys, "Grade $grade level {$level['number']}");
                $this->assertCount(count($keys), array_unique($keys), "Grade $grade level {$level['number']} repeats a question");
                foreach ($keys as $key) {
                    $this->assertTrue($questions->has($key), "Grade $grade level {$level['number']}: $key is missing");
                }
            }
        }
    }

    public function test_a_grade_planned_by_hand_from_a_term_module_is_never_replanned(): void
    {
        $folder = sys_get_temp_dir().'/term-module-'.uniqid();
        mkdir($folder);
        file_put_contents("$folder/manifest.json", $before = json_encode(['grade' => 9, 'handPlannedLevels' => [1], 'levels' => []]));
        try {
            \App\Domain\Game\LevelPlanner::write(9, $folder);
            $this->fail('A hand-planned grade was planned again.');
        } catch (\RuntimeException $error) {
            $this->assertStringContainsString('planned by hand', $error->getMessage());
            $this->assertSame($before, file_get_contents("$folder/manifest.json"));
        } finally {
            unlink("$folder/manifest.json");
            rmdir($folder);
        }
    }

    public function test_classmates_get_different_sets_and_the_bank_is_used_evenly(): void
    {
        $pool = collect(range(1, 50))->map(fn ($id) => (object) ['id' => $id, 'topic_id' => 1 + $id % 2]);
        $usage = [];
        $sets = [];
        foreach (range(1, 5) as $student) {
            $set = QuizService::select($pool, 10, [], $usage)->pluck('id')->sort()->values()->all();
            foreach ($set as $id) {
                $usage[$id] = ($usage[$id] ?? 0) + 1;
            }
            $sets[] = $set;
        }
        // Five students, ten questions each: every question of the 50 handed out exactly once, no two sets alike.
        $this->assertCount(50, array_unique(array_merge(...$sets)));
        $this->assertCount(5, array_unique(array_map('json_encode', $sets)));

        // Sets also differ when students start at the same moment (random tie-break).
        $this->assertGreaterThan(1, count(array_unique(array_map(fn () => json_encode(QuizService::select($pool, 10)->pluck('id')->sort()->values()), range(1, 5)))));
    }

    public function test_a_student_works_through_the_whole_bank_before_any_question_repeats(): void
    {
        $institution = (int) DB::table('institutions')->where('demo', true)->value('id');
        CurriculumImport::run(database_path('curriculum/grade-9'), $institution, $this->demo('teacher')->id);
        $this->artisan('game:ready-levels', ['grade' => 9, '--levels' => '1', '--institution' => $institution, '--reviewer' => $this->demo('admin')->id, '--textbook-only' => true])
            ->assertExitCode(0);
        $level = (int) DB::table('game_levels')->where('level_number', 1)->value('id');
        $this->actingAs($this->demo('student'));

        $seen = [];
        foreach (range(1, 6) as $try) {
            $attempt = $this->postJson("/api/v1/game/levels/$level/quiz-attempts")->assertOk()->json();
            $this->assertCount(10, $attempt['questions']);
            $ids = DB::table('game_attempt_questions')->where('attempt_id', $attempt['id'])->pluck('question_id')->all();
            if ($try <= 5) {
                $this->assertEmpty(array_intersect($ids, $seen), "Try $try repeats a question before the bank of 50 is used up");
            }
            $seen = [...$seen, ...$ids];
            DB::table('game_attempts')->where('id', $attempt['id'])->update(['status' => 'submitted', 'submitted_at' => now()]);
        }
        $this->assertCount(50, array_unique(array_slice($seen, 0, 50)), 'Five tries cover all 50 questions');
    }

    private function demo(string $role): User
    {
        return User::where('email', "$role@demo.mathpath.lk")->sole();
    }
}
