<?php

namespace Tests\Feature;

use App\Domain\Game\CurriculumImport;
use App\Domain\LessonRemoval;
use App\Domain\TuteQuestions;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** Tutes answered on screen, and the removal of a grade's earlier lessons. */
class TuteQuestionsTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    private int $institution;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->institution = (int) DB::table('institutions')->where('demo', true)->value('id');
        CurriculumImport::run(database_path('curriculum/grade-9'), $this->institution, $this->demo('teacher')->id);
    }

    public function test_the_prepared_tute_keeps_each_language_apart(): void
    {
        $data = json_decode((string) file_get_contents(base_path('tests/Fixtures/tutes/sample-tute/tute.json')), true);
        $this->assertCount(8, $data['exercises']);
        foreach ($data['exercises'] as $exercise) {
            $this->assertSame(['choice' => 5, 'short' => 5], collect($exercise['questions'])->countBy(fn ($q) => $q['type'] === 'choice' ? 'choice' : 'short')->sortKeys()->all());
            foreach ($exercise['questions'] as $question) {
                $this->assertDoesNotMatchRegularExpression('/\p{Sinhala}/u', implode(' ', [$question['promptEn'], $question['explanationEn'], ...$question['optionsEn'] ?? []]));
                $this->assertDoesNotMatchRegularExpression('/[A-Za-z]{2}/', implode(' ', [$question['prompt'], $question['explanation'], ...$question['options'] ?? []]));
            }
        }
    }

    public function test_a_student_answers_on_screen_and_sees_the_correct_answers_only_afterwards(): void
    {
        $tute = $this->publish();
        $this->assertSame(80, DB::table('tute_questions')->where('worksheet_id', $tute)->count());
        $student = $this->demo('student');
        $this->actingAs($student);
        $detail = $this->getJson("/api/v1/tutes/$tute")->assertOk()->assertJsonCount(10, 'exercises.0.questions')->assertJsonPath('exercises.0.questions.0.result', null);
        $this->assertStringNotContainsString('correctAnswer', $detail->getContent());
        $this->assertStringNotContainsString('explanation"', $detail->getContent());

        $questions = DB::table('tute_questions')->where(['worksheet_id' => $tute, 'exercise_number' => 1])->orderBy('position')->get();
        $answers = $questions->pluck('answer', 'id')->all();
        $path = "/api/v1/tutes/$tute/exercises/1/answers";
        $this->postJson($path, ['answers' => array_slice($answers, 1, null, true)])->assertUnprocessable();
        $this->assertDatabaseCount('tute_answers', 0);

        // Thousands may be written with a space or a comma; one answer is wrong.
        $wrong = $questions->firstWhere('type', 'choice');
        $answers[$wrong->id] = (string) (((int) $wrong->answer + 1) % 4);
        $answers[$questions[5]->id] = '80 306';
        $answers[$questions[6]->id] = '52,441';
        $this->postJson($path, ['answers' => $answers])->assertOk()
            ->assertJsonPath('exercises.0.score', 9)->assertJsonPath('exercises.0.total', 10)->assertJsonPath('tute.completedExercises', 1)
            ->assertJsonPath('exercises.0.questions.0.result.correct', false)->assertJsonPath('exercises.0.questions.0.result.correctAnswer', $wrong->answer)
            ->assertJsonPath('exercises.1.questions.0.result', null);

        // The first submission is final.
        $answers[$wrong->id] = $wrong->answer;
        $this->postJson($path, ['answers' => $answers])->assertOk()->assertJsonPath('exercises.0.score', 9);
        $this->postJson("/api/v1/tutes/$tute/exercises/1", ['answer' => 'text'])->assertUnprocessable();
        $this->postJson("/api/v1/tutes/$tute/exercises/9/answers", ['answers' => $answers])->assertNotFound();

        $peer = User::where('email', 'kavindu@demo.mathpath.lk')->sole();
        $this->actingAs($peer)->getJson("/api/v1/tutes/$tute")->assertOk()->assertJsonPath('exercises.0.questions.0.result', null);
        $this->actingAs($this->demo('teacher'))->getJson("/api/v1/tutes/$tute/class-progress?studentId=$student->id")->assertOk()
            ->assertJsonPath('student.exercises.0.score', 9)->assertJsonPath('student.exercises.0.questions.0.result.correct', false);
        $this->postJson($path, ['answers' => $answers])->assertForbidden();

        // Publishing again keeps the questions a student has already answered.
        $this->assertTrue($this->publishResult()['kept']);
    }

    public function test_negative_numbers_and_times_are_marked_however_they_are_typed(): void
    {
        $tute = $this->publish();
        $this->actingAs($this->demo('student'));
        foreach ([[3, '-4', '−4'], [5, '19:15', '19.15']] as [$exercise, $expected, $typed]) {
            $questions = DB::table('tute_questions')->where(['worksheet_id' => $tute, 'exercise_number' => $exercise])->get();
            $answers = $questions->mapWithKeys(fn ($q) => [$q->id => $q->answer === $expected ? $typed : $q->answer])->all();
            $this->postJson("/api/v1/tutes/$tute/exercises/$exercise/answers", ['answers' => $answers])->assertOk()->assertJsonPath('exercises.'.($exercise - 1).'.score', 10);
        }
    }

    public function test_each_language_has_its_own_pdf(): void
    {
        $tute = $this->publish();
        $this->actingAs($this->demo('student'));
        $si = $this->get("/api/v1/lesson-worksheets/$tute/file")->assertOk()->streamedContent();
        $en = $this->get("/api/v1/lesson-worksheets/$tute/file?lang=en")->assertOk()->streamedContent();
        $this->assertSame(md5_file(base_path('tests/Fixtures/tutes/sample-tute/si.pdf')), md5($si));
        $this->assertSame(md5_file(base_path('tests/Fixtures/tutes/sample-tute/en.pdf')), md5($en));
    }

    public function test_removing_old_lessons_keeps_the_module_and_other_grades(): void
    {
        $others = DB::table('topics')->where('grade', '!=', 9)->count();
        $old = DB::table('topics')->where('grade', 9)->where('slug', 'not like', 'g9-ch%')->pluck('id');
        $this->assertNotEmpty($old);
        $module = DB::table('questions')->whereIn('topic_id', DB::table('topics')->where('slug', 'like', 'g9-ch%')->select('id'))->count();

        LessonRemoval::run($this->institution, 9, 'g9-ch', false);
        $this->assertSame($old->count(), DB::table('topics')->whereIn('id', $old)->count(), 'A dry run changes nothing');

        LessonRemoval::run($this->institution, 9, 'g9-ch', true);
        $this->assertSame(0, DB::table('topics')->whereIn('id', $old)->count());
        $this->assertSame(0, DB::table('questions')->whereIn('topic_id', $old)->count());
        $this->assertSame($module, DB::table('questions')->whereIn('topic_id', DB::table('topics')->where('slug', 'like', 'g9-ch%')->select('id'))->count());
        $this->assertSame($others, DB::table('topics')->where('grade', '!=', 9)->count());
        $this->actingAs($this->demo('student'));
        $this->assertCount(28, $this->getJson('/api/v1/workspace')->assertOk()->json('topics'));

        $this->expectException(\RuntimeException::class);
        LessonRemoval::run($this->institution, 9, 'nothing-', true);
    }

    private function publish(): int
    {
        return $this->publishResult()['id'];
    }

    private function publishResult(): array
    {
        return TuteQuestions::publish(base_path('tests/Fixtures/tutes/sample-tute'), $this->institution, $this->demo('teacher')->id);
    }

    private function demo(string $role): User
    {
        return User::where('email', "$role@demo.mathpath.lk")->sole();
    }
}
