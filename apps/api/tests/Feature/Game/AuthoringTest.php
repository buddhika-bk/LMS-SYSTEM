<?php

namespace Tests\Feature\Game;

use App\Domain\Game\CurriculumImport;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Teacher question authoring by grade → textbook lesson, bilingual questions and the curriculum import. */
class AuthoringTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    private int $institution;

    private int $teacher;

    private int $level1;

    protected function setUp(): void
    {
        parent::setUp();
        config(['learning.game_enabled' => true, 'learning.game_require_curriculum_signoff' => false]);
        $this->institution = (int) DB::table('institutions')->where('demo', true)->value('id');
        $this->teacher = $this->demo('teacher')->id;
        CurriculumImport::run(database_path('curriculum/grade-6'), $this->institution, $this->teacher);
        $this->level1 = (int) DB::table('game_levels')->where('level_number', 1)->value('id');
    }

    public function test_grade_6_curriculum_imports_every_chapter_level_and_question_once(): void
    {
        $this->assertSame(25, DB::table('topics')->where('game_only', true)->where('grade', 6)->count());
        $total = DB::table('questions')->where('provenance->source', 'curriculum_import')->where('status', 'draft')->count();
        $this->assertSame(375, DB::table('questions')->where('provenance->source', 'curriculum_import')->whereNull('provenance->generated')->count(), 'Every textbook question');
        $this->assertGreaterThan(375, $total, 'plus questions generated from the lesson topics');

        // 100 levels in lesson order, each linked to one lesson; a lesson's last level reviews it.
        $levels = DB::table('game_levels')->orderBy('level_number')->get();
        $this->assertCount(100, $levels);
        $this->assertSame(100, DB::table('game_level_topics')->count(), 'Each level is linked to exactly one lesson');
        $this->assertSame(25, DB::table('game_level_topics')->distinct()->count('topic_id'), 'Every lesson has levels');
        $this->assertSame(['Circles · Part 1', 'Circles · Review'], $levels->take(2)->pluck('title_en')->all());
        $this->assertSame('Area · Review', $levels->last()->title_en);
        $this->assertSame('වෘත්ත · 1 කොටස', $levels->first()->title);
        $this->assertTrue($levels->every(fn ($level) => (int) $level->question_count === 10));
        $pools = DB::table('game_level_questions')->selectRaw('level_id, count(*) n')->groupBy('level_id')->pluck('n', 'level_id');
        $this->assertTrue($pools->count() === 100 && $pools->every(fn ($n, $id) => (int) $n === ($levels->firstWhere('id', $id)->level_number <= 10 ? 50 : 12)), 'Levels 1–10 have a bank of 50, later levels a pool of 12');

        // Every imported question is bilingual and every choice question has a matching English option list.
        $questions = DB::table('questions')->where('provenance->source', 'curriculum_import')->get();
        $this->assertTrue($questions->every(fn ($q) => $q->prompt !== '' && $q->prompt_en !== ''));
        $this->assertTrue($questions->where('type', 'choice')->every(fn ($q) => count(json_decode($q->options, true)) === count(json_decode($q->options_en, true))
            && in_array($q->answer, json_decode($q->options, true), true)));

        // Running it again changes nothing.
        $links = DB::table('game_level_questions')->count();
        $again = CurriculumImport::run(database_path('curriculum/grade-6'), $this->institution, $this->teacher);
        $this->assertSame(['topics' => 25, 'levels' => 100, 'questions' => 0], array_diff_key($again, ['skipped' => 0]));
        $this->assertSame($total, DB::table('questions')->where('provenance->source', 'curriculum_import')->count());
        $this->assertSame($links, DB::table('game_level_questions')->count());
    }

    public function test_grade_7_curriculum_imports_into_a_new_grade_7_world(): void
    {
        $this->actingAs(User::where('email', 'admin@demo.mathpath.lk')->sole());
        $this->postJson('/api/v1/admin/game/worlds', ['grade' => 7])->assertOk();
        $result = CurriculumImport::run(database_path('curriculum/grade-7'), $this->institution, $this->teacher);
        $this->assertSame(['topics' => 29, 'levels' => 100], array_intersect_key($result, ['topics' => 0, 'levels' => 0]));
        $world = DB::table('game_worlds')->where('grade', 7)->value('id');
        $this->assertSame(['Symmetry · Part 1', 'Likelihood of an Event Occurring · Review'],
            DB::table('game_levels')->where('world_id', $world)->whereIn('level_number', [1, 100])->orderBy('level_number')->pluck('title_en')->all());
        $this->assertSame(100, DB::table('game_level_topics')->join('game_levels', 'game_levels.id', '=', 'game_level_topics.level_id')->where('game_levels.world_id', $world)->count());
    }

    /** @return array<string, array{int, int}> grade => [chapters, questions] */
    public static function upperGrades(): array
    {
        return ['grade 8' => [8, 30], 'grade 9' => [9, 28], 'grade 10' => [10, 32], 'grade 11' => [11, 25]];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('upperGrades')]
    public function test_grades_8_to_11_import_every_chapter_into_a_hundred_levels(int $grade, int $chapters): void
    {
        $this->actingAs(User::where('email', 'admin@demo.mathpath.lk')->sole());
        $this->postJson('/api/v1/admin/game/worlds', ['grade' => $grade])->assertOk();
        $result = CurriculumImport::run(database_path("curriculum/grade-{$grade}"), $this->institution, $this->teacher);
        $this->assertSame(['topics' => $chapters, 'levels' => 100], array_intersect_key($result, ['topics' => 0, 'levels' => 0]));

        $world = DB::table('game_worlds')->where('grade', $grade)->value('id');
        $levels = DB::table('game_levels')->where('world_id', $world)->pluck('id');
        $this->assertCount(100, $levels);
        $this->assertSame($chapters, DB::table('game_level_topics')->whereIn('level_id', $levels)->distinct()->count('topic_id'));
        $this->assertSame(10 * 50 + 90 * 12, DB::table('game_level_questions')->whereIn('level_id', $levels)->count(), 'Banks of 50 for levels 1–10, pools of 12 after');

        $questions = DB::table('questions')->where('provenance->importKey', 'like', "g{$grade}-%")->get();
        $this->assertCount($chapters * 15, $questions->filter(fn ($q) => ! isset(json_decode($q->provenance)->generated)));
        $this->assertTrue($questions->every(fn ($q) => $q->prompt !== '' && $q->prompt_en !== ''));
        $this->assertTrue($questions->where('type', 'choice')->every(fn ($q) => count(json_decode($q->options, true)) === count(json_decode($q->options_en, true))
            && in_array($q->answer, json_decode($q->options, true), true)));
    }

    public function test_ready_levels_approves_textbook_questions_signs_off_adds_games_and_publishes(): void
    {
        $admin = $this->demo('admin');
        $this->artisan('game:ready-levels', ['grade' => 6, '--institution' => $this->institution, '--reviewer' => $this->teacher])->assertExitCode(1);

        $this->artisan('game:ready-levels', ['grade' => 6, '--levels' => '1-5', '--institution' => $this->institution, '--reviewer' => $admin->id, '--textbook-only' => true])
            ->assertExitCode(0);
        $levels = DB::table('game_levels')->whereIn('level_number', range(1, 5))->orderBy('level_number')->get();
        $this->assertTrue($levels->every(fn ($level) => $level->status === 'published' && $level->mapping_status === 'approved' && (int) $level->mapping_reviewed_by === $admin->id));
        $this->assertSame('draft', DB::table('game_levels')->where('level_number', 6)->value('status'), 'Only the requested levels change');

        // The quiz pool holds only approved textbook questions; other questions are unlinked, not deleted.
        $active = DB::table('game_level_questions')->join('questions', 'questions.id', '=', 'question_id')
            ->whereIn('level_id', $levels->pluck('id'))->where('game_level_questions.is_active', true)->get();
        $this->assertCount(250, $active, 'Levels 1–5 have banks of 50');
        $this->assertTrue($active->every(fn ($q) => $q->status === 'approved' && json_decode($q->provenance)->source === 'curriculum_import'));
        $this->assertSame(0, DB::table('questions')->where('provenance->importKey', 'like', 'g6-ch0%')->where('status', 'draft')
            ->whereIn('id', DB::table('game_level_questions')->whereIn('level_id', $levels->pluck('id'))->select('question_id'))->count());
        $this->assertSame(5, DB::table('game_level_mini_games')->whereIn('level_id', $levels->pluck('id'))->where('is_active', true)->count());
        $this->assertTrue(DB::table('audit_logs')->where('action', 'game.curriculum.approved')->where('actor_id', $admin->id)->exists());

        // A Grade 6 student plays level 1 from textbook questions only.
        $this->actingAs($this->demo('student'));
        $attempt = $this->postJson("/api/v1/game/levels/{$this->level1}/quiz-attempts")->assertOk()->json();
        $this->assertCount(10, $attempt['questions']);
        $this->assertTrue(collect($attempt['questions'])->every(fn ($q) => filled($q['promptEn'])));

        // Running it again changes nothing.
        $this->artisan('game:ready-levels', ['grade' => 6, '--institution' => $this->institution, '--reviewer' => $admin->id, '--textbook-only' => true])->assertExitCode(0);
        $this->assertCount(250, DB::table('game_level_questions')->whereIn('level_id', $levels->pluck('id'))->where('is_active', true)->get());
    }

    public function test_ready_levels_publishes_a_new_grade_world(): void
    {
        $admin = $this->demo('admin');
        $this->actingAs($admin);
        $this->postJson('/api/v1/admin/game/worlds', ['grade' => 11])->assertOk();
        CurriculumImport::run(database_path('curriculum/grade-11'), $this->institution, $this->teacher);
        $this->artisan('game:ready-levels', ['grade' => 11, '--institution' => $this->institution, '--reviewer' => $admin->id])->assertExitCode(0);
        $world = DB::table('game_worlds')->where('grade', 11)->first();
        $this->assertSame('published', $world->status);
        $this->assertSame(5, DB::table('game_levels')->where('world_id', $world->id)->where('status', 'published')->count());
    }

    /** Textbook chapters are real lessons now: they carry tutes, questions and assignments (lesson hub). */
    public function test_textbook_chapters_are_lessons_for_students_of_that_grade_only(): void
    {
        $this->actingAs($this->demo('student'));
        $topics = collect($this->getJson('/api/v1/workspace')->assertOk()->json('topics'));
        $this->assertTrue($topics->contains(fn ($topic) => str_starts_with((string) ($topic['slug'] ?? ''), 'g6-ch')));
        $this->assertSame(DB::table('topics')->where('grade', 6)->where('approved', true)->count(), $topics->count());
        $this->assertTrue($topics->every(fn ($topic) => (int) $topic['grade'] === 6));
        $this->assertSame(25, (new \App\Domain\WorkspaceAccess($this->demo('student')))->topics()->where('game_only', true)->count());
        $this->assertSame(25, (new \App\Domain\WorkspaceAccess($this->demo('teacher')))->topics()->where('game_only', true)->where('grade', 6)->count());
    }

    public function test_teacher_picks_grade_and_lesson_then_writes_a_bilingual_draft(): void
    {
        $this->actingAs($this->demo('teacher'));
        $this->getJson('/api/v1/teacher/game/authoring')->assertOk()
            ->assertJsonPath('grades.0.grade', 6)->assertJsonPath('grades.0.world.name', 'Wonderwood Discovery Island')
            ->assertJsonPath('grades.1.world', null)->assertJsonCount(6, 'grades');
        $world = DB::table('game_worlds')->where('grade', 6)->value('id');
        $lessons = $this->getJson("/api/v1/teacher/game/authoring/worlds/{$world}")->assertOk()
            ->assertJsonCount(100, 'levels')->assertJsonPath('levels.0.chapters.0.titleEn', 'Circles')
            ->assertJsonCount(1, 'levels.4.chapters')->assertJsonPath('levels.0.drafts', 50)->json();
        $chapter = $lessons['levels'][0]['chapters'][0]['topicId'];

        $created = $this->postJson("/api/v1/teacher/game/authoring/levels/{$this->level1}/questions", [
            'topicId' => $chapter, 'format' => 'mcq',
            'prompt' => '**වෘත්තාකාර** හැඩය ඇත්තේ කුමකද?', 'promptEn' => 'Which item is **circular**?',
            'options' => ['කාසිය', 'පොත', 'ගඩොල', 'පෙට්ටිය'], 'optionsEn' => ['A coin', 'A book', 'A brick', 'A box'],
            'correct' => 0, 'difficulty' => 1,
        ])->assertOk()->assertJsonPath('questions.0.status', 'draft')->assertJsonPath('questions.0.correct', 0)
            ->assertJsonPath('questions.0.optionsEn.0', 'A coin')->assertJsonPath('questions.0.mine', true)->json();
        $question = DB::table('questions')->find($created['id']);
        $this->assertSame(['choice', 'mcq', 'කාසිය', 'draft'], [$question->type, $question->format, $question->answer, $question->status]);
        $this->assertTrue(DB::table('game_level_questions')->where(['level_id' => $this->level1, 'question_id' => $question->id])->exists());

        // True/false and numeric formats.
        $this->postJson("/api/v1/teacher/game/authoring/levels/{$this->level1}/questions", [
            'topicId' => $chapter, 'format' => 'true_false', 'prompt' => 'වෘත්තයට කොන් නැත.', 'promptEn' => 'A circle has no corners.', 'correct' => 0,
        ])->assertOk();
        $this->assertSame('සත්‍යයි', DB::table('questions')->latest('id')->value('answer'));
        $this->postJson("/api/v1/teacher/game/authoring/levels/{$this->level1}/questions", [
            'topicId' => $chapter, 'format' => 'numeric', 'prompt' => 'කාසි 3 ක් වටේට ඇඳි වෘත්ත කීයද?', 'promptEn' => 'How many circles do 3 coins make?', 'answer' => '3',
        ])->assertOk();
        $this->assertSame(['number', '3'], [DB::table('questions')->latest('id')->value('type'), DB::table('questions')->latest('id')->value('answer')]);
    }

    public function test_validation_requires_both_languages_four_distinct_options_and_a_lesson_from_the_level(): void
    {
        $this->actingAs($this->demo('teacher'));
        $chapter = (int) DB::table('game_level_topics')->where('level_id', $this->level1)->value('topic_id');
        $otherChapter = (int) DB::table('topics')->where('slug', 'g6-ch25')->value('id');
        $base = ['topicId' => $chapter, 'format' => 'mcq', 'prompt' => 'ප්‍රශ්නය', 'promptEn' => 'Question',
            'options' => ['a', 'b', 'c', 'd'], 'optionsEn' => ['A', 'B', 'C', 'D'], 'correct' => 1];
        $path = "/api/v1/teacher/game/authoring/levels/{$this->level1}/questions";

        $this->postJson($path, [...$base, 'promptEn' => ''])->assertStatus(422)->assertJsonValidationErrors('promptEn');
        $this->postJson($path, [...$base, 'options' => ['a', 'b', 'c']])->assertStatus(422)->assertJsonValidationErrors('options');
        $this->postJson($path, [...$base, 'optionsEn' => ['A', 'A', 'C', 'D']])->assertStatus(422)->assertJsonValidationErrors('optionsEn');
        $this->postJson($path, [...$base, 'correct' => 4])->assertStatus(422)->assertJsonValidationErrors('correct');
        $this->postJson($path, [...$base, 'format' => 'numeric', 'answer' => 'twelve'])->assertStatus(422)->assertJsonValidationErrors('answer');
        $this->postJson($path, [...$base, 'format' => 'essay'])->assertStatus(422)->assertJsonValidationErrors('format');
        $this->postJson($path, [...$base, 'topicId' => $otherChapter])->assertStatus(422)->assertJsonValidationErrors('topicId');

        $this->actingAs($this->demo('student'));
        $this->postJson($path, $base)->assertForbidden();
    }

    public function test_only_the_author_edits_and_only_while_draft_and_approval_adds_to_the_pool(): void
    {
        $this->actingAs($this->demo('teacher'));
        $chapter = (int) DB::table('game_level_topics')->where('level_id', $this->level1)->value('topic_id');
        $draft = (int) DB::table('game_level_questions')->join('questions', 'questions.id', '=', 'game_level_questions.question_id')
            ->where('game_level_questions.level_id', $this->level1)->where('questions.topic_id', $chapter)->orderBy('questions.id')->value('questions.id');
        $edit = ['topicId' => $chapter, 'format' => 'true_false', 'prompt' => 'සංස්කරණය කළා', 'promptEn' => 'Edited', 'correct' => 1];
        $path = "/api/v1/teacher/game/authoring/levels/{$this->level1}/questions";

        $this->putJson("$path/$draft", $edit)->assertOk();
        $this->assertSame(['Edited', 'true_false', 'අසත්‍යයි'], [DB::table('questions')->find($draft)->prompt_en, DB::table('questions')->find($draft)->format, DB::table('questions')->find($draft)->answer]);

        $before = \App\Domain\Game\GameProgress::poolSizes(collect([$this->level1]))[$this->level1] ?? 0;
        $this->postJson('/api/v1/teacher/game/question-imports/approve', ['questionIds' => [$draft]])->assertOk()->assertJsonPath('approved.0', $draft);
        $this->assertSame($before + 1, \App\Domain\Game\GameProgress::poolSizes(collect([$this->level1]))[$this->level1]);
        $this->putJson("$path/$draft", $edit)->assertStatus(422)->assertJsonValidationErrors('question');

        // Another teacher's draft cannot be edited.
        $other = User::factory()->create(['role' => 'teacher', 'institution_id' => $this->institution]);
        DB::table('questions')->where('id', '!=', $draft)->where('topic_id', $chapter)->limit(1)->update(['author_id' => $other->id]);
        $foreign = (int) DB::table('questions')->where('author_id', $other->id)->value('id');
        $this->putJson("$path/$foreign", $edit)->assertStatus(422);
    }

    public function test_students_read_either_language_and_choice_answers_mark_the_same(): void
    {
        $level = DB::table('game_levels')->find($this->level1);
        $ids = DB::table('game_level_questions')->where('level_id', $level->id)->pluck('question_id');
        // Keep only the imported Circles questions in the pool and approve them.
        DB::table('game_level_questions')->where('level_id', $level->id)
            ->whereNotIn('question_id', DB::table('questions')->whereIn('id', $ids)->where('provenance->source', 'curriculum_import')->pluck('id'))->update(['is_active' => false]);
        DB::table('questions')->whereIn('id', $ids)->where('provenance->source', 'curriculum_import')->update(['status' => 'approved']);
        DB::table('game_levels')->where('id', $level->id)->update(['status' => 'published', 'published_at' => now(), 'question_count' => 10]);

        $this->actingAs($this->demo('student'));
        $attempt = $this->postJson("/api/v1/game/levels/{$level->id}/quiz-attempts")->assertOk()->assertJsonCount(10, 'questions')->json();
        $this->assertStringNotContainsString('"correct"', json_encode($attempt));
        $this->assertStringNotContainsString('explanationEn', json_encode($attempt));
        foreach ($attempt['questions'] as $question) {
            $this->assertNotEmpty($question['promptEn']);
            $this->assertSame('Circles', $question['topicTitleEn']);
            if ($question['type'] === 'choice') {
                $this->assertCount(count($question['options']), $question['optionsEn']);
                // English options stay aligned with the shuffled Sinhala options.
                $source = DB::table('questions')->find(DB::table('game_attempt_questions')->find($question['id'])->question_id);
                $si = json_decode($source->options, true);
                $en = json_decode($source->options_en, true);
                foreach ($question['options'] as $i => $option) {
                    $this->assertSame($en[array_search($option, $si, true)], $question['optionsEn'][$i]);
                }
                if ($question['format'] === 'true_false') {
                    $this->assertSame(['True', 'False'], $question['optionsEn']);
                }
            }
            $answer = json_decode(DB::table('game_attempt_questions')->find($question['id'])->marking_snapshot, true)['answer'];
            $this->putJson("/api/v1/game/quiz-attempts/{$attempt['id']}/answers/{$question['id']}", ['answer' => $answer])->assertOk();
        }
        $this->postJson("/api/v1/game/quiz-attempts/{$attempt['id']}/submit")->assertOk()
            ->assertJsonPath('result.percentage', 100)->assertJsonPath('result.topicFeedback.0.canRevise', false)
            ->assertJsonPath('result.topicFeedback.0.titleEn', 'Circles');
    }

    private function demo(string $role): User
    {
        return User::where('email', "$role@demo.mathpath.lk")->sole();
    }
}
