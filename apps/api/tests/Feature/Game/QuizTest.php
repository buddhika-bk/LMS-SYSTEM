<?php

namespace Tests\Feature\Game;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class QuizTest extends TestCase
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
        DB::table('game_levels')->where('id', $this->level1)->update(['question_count' => 4, 'pass_percentage' => 75]);
        DB::table('game_levels')->where('id', $this->level2)->update(['question_count' => 3]);
        $this->pool($this->level1, ['numbers' => 5, 'decimals' => 5]);
        $this->pool($this->level2, ['fractions' => 6]);
        DB::table('game_levels')->whereIn('id', [$this->level1, $this->level2])->update(['status' => 'published', 'published_at' => now()]);
    }

    public function test_start_snapshots_a_balanced_random_set_and_resume_is_stable(): void
    {
        $this->actingAs($this->demo('student'));
        $attempt = $this->postJson("/api/v1/game/levels/{$this->level1}/quiz-attempts", [], ['Idempotency-Key' => 'start-key-0001'])
            ->assertOk()->assertJsonPath('status', 'in_progress')->assertJsonPath('canSkip', false)
            ->assertJsonCount(4, 'questions')->assertJsonMissingPath('questions.0.correctAnswer')->json();
        $this->assertStringNotContainsString('marking', json_encode($attempt));
        $topics = collect($attempt['questions'])->countBy('topicTitle');
        $this->assertSame([2, 2], $topics->values()->sort()->values()->all(), 'Two topics, balanced');
        $this->assertCount(4, collect($attempt['questions'])->pluck('prompt')->unique());

        // Same key, a plain resume and a reload all return the same frozen order.
        $order = collect($attempt['questions'])->pluck('prompt')->all();
        foreach ([['Idempotency-Key' => 'start-key-0001'], []] as $headers) {
            $again = $this->postJson("/api/v1/game/levels/{$this->level1}/quiz-attempts", [], $headers)->assertOk();
            $this->assertSame($attempt['id'], $again->json('id'));
        }
        $this->assertSame($order, collect($this->getJson("/api/v1/game/quiz-attempts/{$attempt['id']}")->json('questions'))->pluck('prompt')->all());
        $this->assertSame(1, DB::table('game_attempts')->count());

        // Editing a source question never changes the snapshot.
        $source = DB::table('game_attempt_questions')->where('attempt_id', $attempt['id'])->orderBy('display_order')->first();
        DB::table('questions')->where('id', $source->question_id)->update(['prompt' => 'Edited prompt', 'answer' => '999']);
        $this->getJson("/api/v1/game/quiz-attempts/{$attempt['id']}")->assertJsonPath('questions.0.prompt', $order[0]);
    }

    public function test_answers_save_and_restore_then_server_marks_pass_and_unlocks_next_level(): void
    {
        $this->actingAs($this->demo('student'));
        $attempt = $this->postJson("/api/v1/game/levels/{$this->level1}/quiz-attempts")->assertOk()->json();
        $this->assertSame('locked', $this->levelState($this->level2));
        $this->postJson("/api/v1/game/levels/{$this->level2}/quiz-attempts")->assertStatus(409);

        foreach ($attempt['questions'] as $i => $question) {
            // Three right, one wrong → 75% meets the 75% pass mark.
            $this->putJson("/api/v1/game/quiz-attempts/{$attempt['id']}/answers/{$question['id']}", ['answer' => $i < 3 ? $this->answerFor($question['id']) : 'wrong'])
                ->assertOk();
        }
        $this->getJson("/api/v1/game/quiz-attempts/{$attempt['id']}")->assertJsonPath('answeredCount', 4)
            ->assertJsonPath('questions.3.answer', 'wrong');

        $result = $this->postJson("/api/v1/game/quiz-attempts/{$attempt['id']}/submit", ['score' => 100, 'passed' => true])->assertOk()
            ->assertJsonPath('status', 'submitted')->assertJsonPath('result.score', 3)->assertJsonPath('result.percentage', 75)
            ->assertJsonPath('result.passed', true)->assertJsonPath('result.levelCompleted', true)
            ->assertJsonPath('result.nextLevel.state', 'available')->assertJsonPath('questions.3.isCorrect', false);
        $this->assertStringNotContainsString('explanation', $result->getContent());
        $this->assertSame('available', $this->levelState($this->level2));

        // Submitting twice and saving after submit change nothing.
        $this->postJson("/api/v1/game/quiz-attempts/{$attempt['id']}/submit")->assertOk()->assertJsonPath('result.score', 3);
        $this->putJson("/api/v1/game/quiz-attempts/{$attempt['id']}/answers/{$attempt['questions'][3]['id']}", ['answer' => '1'])->assertStatus(409);
        $this->assertSame(1, DB::table('student_game_progress')->whereNotNull('completed_at')->count());
    }

    public function test_failing_keeps_the_next_level_locked_and_retry_draws_a_new_attempt(): void
    {
        $this->actingAs($this->demo('student'));
        DB::table('game_levels')->where('id', $this->level1)->update(['max_attempts' => 2]);
        $first = $this->postJson("/api/v1/game/levels/{$this->level1}/quiz-attempts")->json();
        $this->postJson("/api/v1/game/quiz-attempts/{$first['id']}/submit")->assertOk()
            ->assertJsonPath('result.passed', false)->assertJsonPath('result.percentage', 0)
            ->assertJsonPath('result.levelCompleted', false)->assertJsonPath('result.canRetry', true)
            ->assertJsonPath('result.nextLevel.state', 'locked');
        $this->assertSame('locked', $this->levelState($this->level2));

        $second = $this->postJson("/api/v1/game/levels/{$this->level1}/quiz-attempts")->assertOk()->json();
        $this->assertNotSame($first['id'], $second['id']);
        $this->assertSame(2, $second['attemptNumber']);
        $firstIds = DB::table('game_attempt_questions')->where('attempt_id', $first['id'])->pluck('question_id')->all();
        $secondIds = DB::table('game_attempt_questions')->where('attempt_id', $second['id'])->pluck('question_id')->all();
        $this->assertLessThan(4, count(array_intersect($firstIds, $secondIds)), 'Recently seen questions are deprioritised');

        $this->postJson("/api/v1/game/quiz-attempts/{$second['id']}/submit")->assertJsonPath('result.canRetry', false);
        $this->postJson("/api/v1/game/levels/{$this->level1}/quiz-attempts")->assertStatus(409);
    }

    public function test_the_quiz_cannot_be_skipped_through_any_route(): void
    {
        $student = $this->demo('student');
        $this->actingAs($student);
        $attempt = $this->postJson("/api/v1/game/levels/{$this->level1}/quiz-attempts")->json();

        $quizRoutes = collect(Route::getRoutes())->map(fn ($route) => $route->uri())->filter(fn ($uri) => str_contains($uri, 'quiz'));
        $this->assertTrue($quizRoutes->every(fn ($uri) => ! str_contains($uri, 'skip')));
        $this->postJson("/api/v1/game/quiz-attempts/{$attempt['id']}/skip")->assertStatus(404);
        $this->patchJson("/api/v1/game/levels/{$this->level1}", ['completed' => true])->assertStatus(405);
        $this->assertSame('in_progress', $this->levelState($this->level1));
        $this->assertSame('locked', $this->levelState($this->level2));
    }

    public function test_attempts_are_private_and_unready_levels_refuse_to_start(): void
    {
        $this->actingAs($this->demo('student'));
        $attempt = $this->postJson("/api/v1/game/levels/{$this->level1}/quiz-attempts")->json();
        $peer = User::where('email', 'kavindu@demo.mathpath.lk')->sole();
        $this->actingAs($peer)->getJson("/api/v1/game/quiz-attempts/{$attempt['id']}")->assertNotFound();
        $this->putJson("/api/v1/game/quiz-attempts/{$attempt['id']}/answers/{$attempt['questions'][0]['id']}", ['answer' => '1'])->assertNotFound();
        $this->postJson("/api/v1/game/quiz-attempts/{$attempt['id']}/submit")->assertNotFound();
        $this->actingAs($this->demo('teacher'))->getJson("/api/v1/game/quiz-attempts/{$attempt['id']}")->assertForbidden();

        // A published level whose pool has shrunk below the question count will not start.
        DB::table('game_level_questions')->where('level_id', $this->level1)->update(['is_active' => false]);
        $this->actingAs($peer)->postJson("/api/v1/game/levels/{$this->level1}/quiz-attempts")->assertStatus(409);
        $this->postJson("/api/v1/game/levels/{$this->level1}/quiz-attempts", [], ['Idempotency-Key' => 'bad key!'])->assertStatus(422);
    }

    public function test_teacher_maps_only_approved_auto_marked_questions_for_the_world_grade(): void
    {
        $this->actingAs($this->demo('teacher'));
        $level = DB::table('game_levels')->where('level_number', 3)->value('id');
        $response = $this->getJson("/api/v1/teacher/game/levels/$level/questions")->assertOk()
            ->assertJsonPath('level.poolSize', 0)->assertJsonCount(0, 'mapped');
        $candidates = collect($response->json('candidates'));
        $this->assertNotEmpty($candidates);

        $draft = $this->question('numbers', 'draft');
        $text = $this->question('numbers', 'approved', 'text');
        $this->postJson("/api/v1/teacher/game/levels/$level/questions", ['questionIds' => [$draft]])->assertUnprocessable();
        $this->postJson("/api/v1/teacher/game/levels/$level/questions", ['questionIds' => [$text]])->assertUnprocessable();

        $ids = $candidates->take(3)->pluck('id')->all();
        $this->postJson("/api/v1/teacher/game/levels/$level/questions", ['questionIds' => $ids])->assertOk()
            ->assertJsonCount(3, 'mapped')->assertJsonPath('level.poolSize', 3);
        $this->patchJson("/api/v1/teacher/game/levels/$level/questions/{$ids[0]}", ['active' => false])->assertOk()
            ->assertJsonPath('level.poolSize', 2)->assertJsonPath('mapped.0.active', false);
        $this->assertDatabaseHas('audit_logs', ['action' => 'game.level.questions_mapped']);

        // Deactivating below the count of a published level is refused.
        $mapped = DB::table('game_level_questions')->where('level_id', $this->level2)->value('question_id');
        DB::table('game_level_questions')->where('level_id', $this->level2)->where('question_id', '!=', $mapped)->limit(3)->update(['is_active' => false]);
        $this->patchJson("/api/v1/teacher/game/levels/{$this->level2}/questions/$mapped", ['active' => false])->assertUnprocessable();

        $this->actingAs($this->demo('student'))->getJson("/api/v1/teacher/game/levels/$level/questions")->assertForbidden();
    }

    private function levelState(int $level): string
    {
        $world = DB::table('game_worlds')->value('id');

        return collect($this->getJson("/api/v1/game/worlds/$world/map")->json('nodes'))->firstWhere('id', $level)['state'];
    }

    private function answerFor(int $attemptQuestionId): string
    {
        return json_decode(DB::table('game_attempt_questions')->find($attemptQuestionId)->marking_snapshot, true)['answer'];
    }

    private function pool(int $level, array $topics): void
    {
        foreach ($topics as $slug => $count) {
            foreach (range(1, $count) as $i) {
                $id = $this->question($slug, 'approved', 'number', "$slug $i");
                DB::table('game_level_questions')->insert(['level_id' => $level, 'question_id' => $id, 'topic_id' => DB::table('questions')->find($id)->topic_id]);
            }
        }
    }

    private function question(string $slug, string $status, string $type = 'number', ?string $prompt = null): int
    {
        $topic = DB::table('topics')->where('slug', $slug)->first();

        return DB::table('questions')->insertGetId([
            'institution_id' => $topic->institution_id, 'topic_id' => $topic->id, 'author_id' => $this->demo('teacher')->id,
            'prompt' => $prompt ?? "$slug $status $type", 'type' => $type, 'options' => '[]',
            'answer' => (string) random_int(10, 99), 'marks' => 1, 'status' => $status,
        ]);
    }

    private function demo(string $role): User
    {
        return User::where('email', "$role@demo.mathpath.lk")->sole();
    }
}
