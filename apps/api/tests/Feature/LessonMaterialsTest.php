<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class LessonMaterialsTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    public function test_teacher_publishes_separate_tutes_and_quizzes_for_the_selected_grade_and_lesson(): void
    {
        Storage::fake('local');
        $teacher = User::where('email', 'teacher@demo.mathpath.lk')->sole();
        $gradeSixStudent = User::where('email', 'student@demo.mathpath.lk')->sole();
        $gradeSevenStudent = User::factory()->create(['institution_id' => $teacher->institution_id, 'role' => 'student']);
        $classmate = User::factory()->create(['institution_id' => $teacher->institution_id, 'role' => 'student']);
        $gradeSixClass = DB::table('classes')->where('grade', 6)->value('id');
        $this->actingAs($teacher);
        $gradeSevenClass = $this->postJson('/api/v1/classes', ['name' => 'Grade 7 B', 'grade' => 7])
            ->assertOk()->json('id');
        DB::table('class_members')->insert([
            ['class_id' => $gradeSevenClass, 'user_id' => $gradeSevenStudent->id],
            ['class_id' => $gradeSevenClass, 'user_id' => $classmate->id],
        ]);
        $topic = $this->postJson('/api/v1/topics', [
            'slug' => 'integers-7', 'title' => 'Integers', 'description' => 'Adding integers',
            'chapter' => 'Integers', 'grade' => 7, 'language' => 'en',
        ])->assertOk()->json('id');

        $payload = ['classId' => $gradeSevenClass, 'topicId' => $topic, 'title' => 'Integers tute', 'kind' => 'tute', 'exerciseCount' => 4];
        $this->upload([...$payload, 'classId' => $gradeSixClass])->assertNotFound();
        $tute = $this->upload($payload)->assertOk()
            ->assertJsonPath('kind', 'tute')->assertJsonPath('exerciseCount', 4)
            ->assertJsonPath('grade', 7)->assertJsonPath('topicId', $topic)
            ->assertJsonPath('classId', $gradeSevenClass)->json();
        $this->upload(['classId' => $gradeSevenClass, 'topicId' => $topic, 'title' => 'Integers quiz', 'kind' => 'quiz'])
            ->assertOk()->assertJsonPath('kind', 'quiz')->assertJsonPath('exerciseCount', null);
        $this->getJson('/api/v1/lesson-worksheets')
            ->assertOk()->assertJsonPath('worksheets.1.exerciseCount', 4)
            ->assertJsonMissingPath('worksheets.1.completedExercises');

        DB::table('tute_exercise_submissions')->insert([
            'worksheet_id' => $tute['id'], 'student_id' => $classmate->id, 'exercise_number' => 1,
            'answer' => '-4', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->actingAs($classmate)->getJson("/api/v1/topics/$topic/files")
            ->assertOk()->assertJsonPath('worksheets.1.completedExercises', 1);
        $this->actingAs($gradeSevenStudent)->getJson("/api/v1/topics/$topic/files")
            ->assertOk()->assertJsonCount(2, 'worksheets')
            ->assertJsonMissingPath('worksheets.0.completedExercises')
            ->assertJsonPath('worksheets.1.id', $tute['id'])
            ->assertJsonPath('worksheets.1.completedExercises', 0);
        $this->get($tute['fileUrl'])->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->actingAs($gradeSixStudent)->getJson("/api/v1/topics/$topic/files")->assertNotFound();
        $this->getJson($tute['fileUrl'])->assertNotFound();
    }

    public function test_tute_requires_a_valid_exercise_count_and_question_papers_remain_supported(): void
    {
        Storage::fake('local');
        $teacher = User::where('email', 'teacher@demo.mathpath.lk')->sole();
        $this->actingAs($teacher);
        $payload = [
            'classId' => DB::table('classes')->where('grade', 6)->value('id'),
            'topicId' => DB::table('topics')->where('slug', 'fractions')->value('id'),
            'title' => 'Fractions exercises',
            'kind' => 'tute',
        ];
        $this->upload($payload)->assertUnprocessable()->assertJsonValidationErrors('exerciseCount');
        foreach ([0, 51, '2.5'] as $count) {
            $this->upload([...$payload, 'exerciseCount' => $count])->assertUnprocessable()->assertJsonValidationErrors('exerciseCount');
        }
        $this->upload([...$payload, 'kind' => 'quiz', 'exerciseCount' => 3])
            ->assertUnprocessable()->assertJsonValidationErrors('exerciseCount');
        $this->upload([...$payload, 'kind' => 'worksheet'])
            ->assertOk()->assertJsonPath('kind', 'worksheet')->assertJsonPath('exerciseCount', null);
    }

    private function upload(array $payload): TestResponse
    {
        return $this->post('/api/v1/lesson-worksheets', [
            ...$payload,
            'file' => UploadedFile::fake()->createWithContent('exercises.pdf', "%PDF-1.4\n%%EOF"),
        ], ['Accept' => 'application/json']);
    }
}
