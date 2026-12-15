<?php

namespace Tests\Feature\Game;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Roadmap phase 8: curriculum mapping, sign-off, question metadata and CSV import. */
class CurriculumTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    private int $level;

    protected function setUp(): void
    {
        parent::setUp();
        config(['learning.game_enabled' => true, 'learning.game_require_curriculum_signoff' => true]);
        $this->level = DB::table('game_levels')->where('level_number', 1)->value('id');
        DB::table('game_levels')->where('id', $this->level)->update(['question_count' => 2]);
    }

    public function test_mapping_needs_complete_details_and_a_second_reviewer_before_publication(): void
    {
        $author = $this->demo('teacher');
        $reviewer = $this->secondTeacher();
        $url = "/api/v1/teacher/game/levels/{$this->level}/curriculum";
        $this->actingAs($author);

        $this->postJson("$url/submit")->assertUnprocessable()->assertJsonValidationErrors('mapping');
        $questions = $this->mapQuestions(2, tagged: false);
        $this->putJson($url, ['curriculumVersion' => '2015 (revised)', 'textbookEdition' => 'Grade 6 Part I, 2024', 'chapter' => 'Whole numbers',
            'learningOutcomes' => ['Reads and writes numbers up to 1 000 000']])->assertOk()
            ->assertJsonPath('mapping.status', 'draft')->assertJsonPath('checklist.missingMetadata', 2);
        $this->postJson("$url/submit")->assertUnprocessable();

        foreach ($questions as $id) {
            $this->patchJson("/api/v1/teacher/game/questions/$id/metadata", ['difficulty' => 2, 'learningOutcome' => 'Place value'])->assertOk();
        }
        $this->postJson("$url/submit")->assertOk()->assertJsonPath('mapping.status', 'submitted')
            ->assertJsonPath('mapping.submittedBy', $author->name)->assertJsonPath('canReview', false);

        // The author cannot sign off their own mapping, and the level cannot publish yet.
        $this->postJson("$url/review", ['decision' => 'approve'])->assertForbidden();
        $this->patchJson("/api/v1/teacher/game/levels/{$this->level}", ['status' => 'published'])->assertUnprocessable();

        $this->actingAs($reviewer)->postJson("$url/review", ['decision' => 'request_changes'])->assertUnprocessable();
        $this->postJson("$url/review", ['decision' => 'request_changes', 'notes' => 'Add the second outcome.'])->assertOk()
            ->assertJsonPath('mapping.status', 'changes_requested')->assertJsonPath('mapping.notes', 'Add the second outcome.');

        $this->actingAs($author)->postJson("$url/submit")->assertOk();
        $this->actingAs($reviewer)->getJson($url)->assertJsonPath('canReview', true);
        $this->postJson("$url/review", ['decision' => 'approve', 'notes' => 'Matches the syllabus.'])->assertOk()
            ->assertJsonPath('mapping.status', 'approved')->assertJsonPath('mapping.reviewedBy', $reviewer->name);
        $this->actingAs($author)->patchJson("/api/v1/teacher/game/levels/{$this->level}", ['status' => 'published'])->assertOk();

        $actions = DB::table('audit_logs')->where('resource', "game_level:{$this->level}")->where('action', 'like', 'game.curriculum.%')->pluck('action')->all();
        $this->assertEqualsCanonicalizing(['game.curriculum.updated', 'game.curriculum.submitted', 'game.curriculum.changes_requested',
            'game.curriculum.submitted', 'game.curriculum.approved'], $actions);
        $this->getJson($url)->assertJsonCount(5, 'history');
    }

    public function test_edits_after_approval_send_the_mapping_back_to_draft(): void
    {
        $this->approve();
        $url = "/api/v1/teacher/game/levels/{$this->level}/curriculum";
        $this->actingAs($this->demo('teacher'))->putJson($url, ['curriculumVersion' => '2015 (revised)', 'textbookEdition' => 'Grade 6 Part I, 2024',
            'chapter' => 'Whole numbers and place value', 'learningOutcomes' => ['Reads and writes numbers']])->assertJsonPath('mapping.status', 'draft');

        $this->approve();
        $extra = $this->question('approved', tagged: true);
        $this->actingAs($this->demo('teacher'))->postJson("/api/v1/teacher/game/levels/{$this->level}/questions", ['questionIds' => [$extra]])->assertOk();
        $this->assertSame('draft', DB::table('game_levels')->find($this->level)->mapping_status);

        $this->approve();
        $mapped = DB::table('game_level_questions')->where('level_id', $this->level)->value('question_id');
        $this->actingAs($this->demo('teacher'))->patchJson("/api/v1/teacher/game/questions/$mapped/metadata", ['difficulty' => 5, 'learningOutcome' => 'Changed'])->assertOk();
        $this->assertSame('draft', DB::table('game_levels')->find($this->level)->mapping_status);
    }

    public function test_admin_can_sign_off_and_the_gate_can_be_disabled(): void
    {
        $this->mapQuestions(2, tagged: true);
        $url = "/api/v1/teacher/game/levels/{$this->level}/curriculum";
        $this->actingAs($this->demo('admin'))->putJson($url, ['curriculumVersion' => 'v', 'textbookEdition' => 'e', 'chapter' => 'c', 'learningOutcomes' => ['o']])->assertOk();
        $this->postJson("$url/submit")->assertOk();
        $this->postJson("$url/review", ['decision' => 'approve'])->assertOk()->assertJsonPath('mapping.status', 'approved');

        $level2 = DB::table('game_levels')->where('level_number', 2)->value('id');
        DB::table('game_levels')->where('id', $level2)->update(['question_count' => 1]);
        $this->mapQuestions(1, tagged: true, level: $level2);
        $this->actingAs($this->demo('teacher'))->patchJson("/api/v1/teacher/game/levels/$level2", ['status' => 'published'])->assertUnprocessable();
        config(['learning.game_require_curriculum_signoff' => false]);
        $this->patchJson("/api/v1/teacher/game/levels/$level2", ['status' => 'published'])->assertOk();
        $this->actingAs($this->demo('student'))->getJson($url)->assertForbidden();
    }

    public function test_metadata_edits_never_change_attempt_snapshots(): void
    {
        $id = $this->question('approved', tagged: true);
        DB::table('game_attempt_questions')->insert([
            'attempt_id' => DB::table('game_attempts')->insertGetId([
                'profile_id' => DB::table('student_game_profiles')->insertGetId(['institution_id' => $this->demo('student')->institution_id,
                    'student_id' => $this->demo('student')->id, 'world_id' => DB::table('game_worlds')->value('id')]),
                'level_id' => $this->level, 'attempt_number' => 1, 'total_questions' => 1, 'total_marks' => 1, 'started_at' => now(),
            ]),
            'question_id' => $id, 'content_snapshot' => '{"prompt":"frozen"}', 'marking_snapshot' => '{"answer":"1"}', 'display_order' => 1, 'marks_available' => 1,
        ]);
        $this->actingAs($this->demo('teacher'))->patchJson("/api/v1/teacher/game/questions/$id/metadata", ['difficulty' => 4, 'learningOutcome' => 'New outcome'])->assertOk();
        $this->assertSame(['prompt' => 'frozen'], json_decode(DB::table('game_attempt_questions')->value('content_snapshot'), true));
        $this->assertSame(4, (int) DB::table('questions')->find($id)->difficulty);
        $this->patchJson("/api/v1/teacher/game/questions/$id/metadata", ['difficulty' => 9, 'learningOutcome' => 'x'])->assertUnprocessable();
    }

    public function test_csv_import_validates_every_row_then_creates_drafts_the_author_approves(): void
    {
        $teacher = $this->demo('teacher');
        $this->actingAs($teacher);
        $bad = "topic,type,prompt,options,answer,explanation,marks,difficulty,learning_outcome\n"
            ."numbers,number,25 + 14,,39,,1,2,Add two-digit numbers\n"
            ."nowhere,number,1 + 1,,2,,1,1,x\n"
            ."numbers,text,Explain,,anything,,1,1,x\n"
            ."geometry,choice,Right angle?,45|90|180,95,,1,1,Angles\n"
            ."fractions,number,1/4 + 2/4,,three quarters,,1,2,Fractions\n"
            ."numbers,number,\"Multi-line\nprompt\",,7,,1,6,x\n";
        $result = $this->postJson('/api/v1/teacher/game/question-imports', ['csv' => $bad, 'dryRun' => true])->assertOk()
            ->assertJsonPath('valid', false)->assertJsonPath('rows', 1)->json();
        $this->assertSame([3, 4, 5, 6, 7], array_column($result['errors'], 'line'));
        $this->postJson('/api/v1/teacher/game/question-imports', ['csv' => $bad])->assertOk()->assertJsonPath('created', []);
        $this->assertSame(0, DB::table('questions')->whereNotNull('provenance->import')->count());
        $this->postJson('/api/v1/teacher/game/question-imports', ['csv' => "prompt,answer\nx,1"])->assertOk()->assertJsonPath('errors.0.line', 1);

        $good = "\xEF\xBB\xBFTopic,Type,Prompt,Options,Answer,Explanation,Marks,Difficulty,Learning outcome\n"
            ."numbers,number,25 + 14,,39,Add tens then ones,1,2,Add two-digit numbers\n"
            ."සෘජු කෝණය,choice,Right angle?,45|90|180,90,,2,1,Classify angles\n"
            ."fractions,number,1/4 + 2/4,,3/4,,1,2,Add fractions\n";
        DB::table('topics')->where('slug', 'geometry')->update(['title' => 'සෘජු කෝණය']);
        $created = $this->postJson('/api/v1/teacher/game/question-imports', ['csv' => $good])->assertOk()
            ->assertJsonPath('valid', true)->assertJsonCount(3, 'created')->json('created');
        $rows = DB::table('questions')->whereIn('id', $created)->orderBy('id')->get();
        $this->assertSame(['draft'], $rows->pluck('status')->unique()->values()->all());
        $this->assertSame(['45', '90', '180'], json_decode($rows[1]->options, true));
        $this->assertSame('Classify angles', $rows[1]->learning_outcome);
        $this->assertSame(2, (int) $rows[1]->marks);

        $this->actingAs($this->secondTeacher())->postJson('/api/v1/teacher/game/question-imports/approve', ['questionIds' => $created])->assertOk()
            ->assertJsonPath('approved', []);
        $this->actingAs($teacher)->postJson('/api/v1/teacher/game/question-imports/approve', ['questionIds' => $created])->assertOk()
            ->assertJsonCount(3, 'approved');
        $this->assertSame(3, DB::table('questions')->whereIn('id', $created)->where('status', 'approved')->count());
        $this->actingAs($this->demo('student'))->postJson('/api/v1/teacher/game/question-imports', ['csv' => $good])->assertForbidden();
    }

    private function approve(): void
    {
        if (! DB::table('game_level_questions')->where('level_id', $this->level)->exists()) {
            $this->mapQuestions(2, tagged: true);
        }
        $url = "/api/v1/teacher/game/levels/{$this->level}/curriculum";
        $this->actingAs($this->demo('teacher'))->putJson($url, ['curriculumVersion' => 'v1', 'textbookEdition' => 'e1', 'chapter' => 'c1', 'learningOutcomes' => ['o1']])->assertOk();
        $this->postJson("$url/submit")->assertOk();
        $this->actingAs($this->demo('admin'))->postJson("$url/review", ['decision' => 'approve'])->assertOk();
    }

    private function mapQuestions(int $count, bool $tagged, ?int $level = null): array
    {
        return array_map(function () use ($tagged, $level) {
            $id = $this->question('approved', $tagged);
            DB::table('game_level_questions')->insert(['level_id' => $level ?? $this->level, 'question_id' => $id, 'topic_id' => DB::table('questions')->find($id)->topic_id]);

            return $id;
        }, range(1, $count));
    }

    private function question(string $status, bool $tagged): int
    {
        $topic = DB::table('topics')->where('slug', 'numbers')->first();

        return DB::table('questions')->insertGetId([
            'institution_id' => $topic->institution_id, 'topic_id' => $topic->id, 'author_id' => $this->demo('teacher')->id,
            'prompt' => 'Q '.uniqid(), 'type' => 'number', 'options' => '[]', 'answer' => '1', 'marks' => 1, 'status' => $status,
            'difficulty' => $tagged ? 2 : null, 'learning_outcome' => $tagged ? 'Place value' : null,
        ]);
    }

    private function secondTeacher(): User
    {
        $teacher = User::create(['name' => 'Second Teacher', 'email' => 'second@demo.mathpath.lk', 'password' => 'MathpathDemo!26',
            'role' => 'teacher', 'institution_id' => $this->demo('teacher')->institution_id]);
        DB::table('class_members')->insert(['class_id' => DB::table('classes')->value('id'), 'user_id' => $teacher->id]);

        return $teacher;
    }

    private function demo(string $role): User
    {
        return User::where('email', "$role@demo.mathpath.lk")->sole();
    }
}
