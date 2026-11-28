<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class TuteProgressTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    public function test_progress_tracks_actual_exercises_separately_for_each_tute_and_student(): void
    {
        Storage::fake('local');
        $teacher = $this->demo('teacher');
        $student = $this->demo('student');
        $classId = DB::table('classes')->value('id');
        $fractions = DB::table('topics')->where('slug', 'fractions')->value('id');
        $numbers = DB::table('topics')->where('slug', 'numbers')->value('id');
        $this->actingAs($teacher);
        $tute = $this->publish($classId, $fractions, 'Fractions tute', 2);
        $secondTute = $this->publish($classId, $fractions, 'Additional fractions tute', 1);
        $thirdTute = $this->publish($classId, $numbers, 'Place values tute', 3);

        $this->actingAs($student)->getJson("/api/v1/tutes?topicId=$fractions")->assertOk()
            ->assertJsonCount(2, 'tutes')->assertJsonPath('tutes.0.id', $secondTute)
            ->assertJsonPath('tutes.1.completedExercises', 0);
        $this->getJson("/api/v1/tutes/$tute")->assertOk()
            ->assertJsonPath('tute.percent', 0)->assertJsonCount(2, 'exercises')
            ->assertJsonPath('exercises.0.submittedAt', null);
        $this->assertDatabaseCount('tute_exercise_submissions', 0);

        $this->postJson("/api/v1/tutes/$tute/exercises/0", ['answer' => '1/3'])->assertNotFound();
        $this->postJson("/api/v1/tutes/$tute/exercises/3", ['answer' => '1/3'])->assertNotFound();
        $this->postJson("/api/v1/tutes/$tute/exercises/1", ['answer' => '   '])->assertUnprocessable();
        $this->postJson("/api/v1/tutes/$tute/exercises/1", ['answer' => '1/3'])->assertOk()
            ->assertJsonPath('tute.completedExercises', 1)->assertJsonPath('tute.percent', 50);
        $this->postJson("/api/v1/tutes/$tute/exercises/1", ['answer' => '2/6'])->assertOk()
            ->assertJsonPath('exercises.0.answer', '2/6')->assertJsonPath('tute.percent', 50);
        $this->postJson("/api/v1/tutes/$tute/exercises/1", ['answer' => null])->assertUnprocessable();
        $this->postJson("/api/v1/tutes/$tute/exercises/2", ['answer' => '5/8'])->assertOk()
            ->assertJsonPath('tute.completedExercises', 2)->assertJsonPath('tute.percent', 100);
        $this->getJson("/api/v1/tutes/$secondTute")->assertOk()->assertJsonPath('tute.percent', 0);
        $this->getJson("/api/v1/tutes?topicId=$numbers")->assertOk()->assertJsonCount(1, 'tutes')
            ->assertJsonPath('tutes.0.id', $thirdTute)->assertJsonPath('tutes.0.completedExercises', 0);
        $this->assertDatabaseCount('tute_exercise_submissions', 2);

        $peer = User::where('email', 'kavindu@demo.mathpath.lk')->sole();
        $this->actingAs($peer)->getJson("/api/v1/tutes/$tute")->assertOk()
            ->assertJsonPath('tute.percent', 0)->assertJsonPath('exercises.0.answer', null);
        $this->actingAs($teacher)->getJson("/api/v1/tutes/$tute/class-progress?studentId=$student->id")->assertOk()
            ->assertJsonFragment(['id' => $peer->id, 'name' => $peer->name, 'completedExercises' => 0, 'percent' => 0])
            ->assertJsonPath('student.percent', 100)->assertJsonPath('student.exercises.0.answer', '2/6');
        $this->postJson("/api/v1/tutes/$tute/exercises/1", ['answer' => 'Forbidden'])->assertForbidden();
        $this->actingAs($student)->getJson("/api/v1/tutes/$tute/class-progress")->assertForbidden();
    }

    public function test_submitted_files_stay_private_and_replacing_work_does_not_increment_progress(): void
    {
        Storage::fake('local');
        $teacher = $this->demo('teacher');
        $student = $this->demo('student');
        $classId = DB::table('classes')->value('id');
        $topic = DB::table('topics')->where('slug', 'fractions')->value('id');
        $this->actingAs($teacher);
        $tute = $this->publish($classId, $topic, 'Show your working', 2);
        $exercise = "/api/v1/tutes/$tute/exercises/1";

        $this->actingAs($student)->post($exercise, [
            'file' => UploadedFile::fake()->createWithContent('unsupported.txt', 'Unsupported'),
        ], ['Accept' => 'application/json'])->assertUnprocessable();
        $url = $this->post($exercise, ['file' => $this->samplePdf('exercise.pdf')], ['Accept' => 'application/json'])->assertOk()
            ->assertJsonPath('tute.percent', 50)->assertJsonPath('exercises.0.attachment.name', 'exercise.pdf')
            ->json('exercises.0.attachment.url');
        $this->assertStringStartsWith("/api/v1/tutes/$tute/submissions/", $url);
        $this->get($url)->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $oldKey = DB::table('tute_exercise_submissions')->value('object_key');
        $this->postJson($exercise, ['answer' => 'See the photo.'])->assertOk()
            ->assertJsonPath('tute.percent', 50)->assertJsonPath('exercises.0.attachment.url', $url);
        Storage::disk('local')->assertExists($oldKey);
        $this->post($exercise, ['file' => $this->samplePdf('new-working.pdf')], ['Accept' => 'application/json'])->assertOk()
            ->assertJsonPath('tute.percent', 50)->assertJsonPath('exercises.0.answer', 'See the photo.')
            ->assertJsonPath('exercises.0.attachment.name', 'new-working.pdf');
        Storage::disk('local')->assertMissing($oldKey);

        $classPeer = User::where('email', 'kavindu@demo.mathpath.lk')->sole();
        $this->actingAs($classPeer)->getJson($url)->assertNotFound();
        $outsideTeacher = User::factory()->create(['institution_id' => $teacher->institution_id, 'role' => 'teacher']);
        $this->actingAs($outsideTeacher)->getJson("/api/v1/tutes/$tute/class-progress")->assertNotFound();
        $this->getJson($url)->assertNotFound();
        DB::table('class_members')->insert(['class_id' => $classId, 'user_id' => $outsideTeacher->id]);
        $this->getJson("/api/v1/tutes/$tute/class-progress?studentId=$student->id")->assertOk()
            ->assertJsonPath('student.exercises.0.attachment.url', $url);
        $this->get($url)->assertOk()->assertHeader('Content-Disposition', 'attachment; filename=new-working.pdf');

        $otherStudent = User::factory()->create(['institution_id' => $teacher->institution_id, 'role' => 'student']);
        $otherClass = DB::table('classes')->insertGetId(['institution_id' => $teacher->institution_id, 'name' => 'Grade 6 B', 'grade' => 6]);
        DB::table('class_members')->insert(['class_id' => $otherClass, 'user_id' => $otherStudent->id]);
        $this->getJson("/api/v1/tutes/$tute/class-progress?studentId=$otherStudent->id")->assertNotFound();
        $this->actingAs($otherStudent)->getJson("/api/v1/tutes/$tute")->assertNotFound();
        $this->postJson($exercise, ['answer' => 'Out of scope'])->assertNotFound();
        $this->getJson($url)->assertNotFound();
        DB::table('class_members')->where(['class_id' => $classId, 'user_id' => $student->id])->delete();
        $this->actingAs($teacher)->getJson($url)->assertNotFound();
        $this->getJson("/api/v1/tutes/$tute/class-progress?studentId=$student->id")->assertNotFound();
    }

    private function publish(int $classId, int $topicId, string $title, int $count): int
    {
        return $this->post('/api/v1/lesson-worksheets', [
            'classId' => $classId, 'topicId' => $topicId, 'title' => $title,
            'kind' => 'tute', 'exerciseCount' => $count, 'file' => $this->samplePdf('tute.pdf'),
        ], ['Accept' => 'application/json'])->assertOk()->json('id');
    }

    private function samplePdf(string $name): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($name, "%PDF-1.4\n%%EOF");
    }

    private function demo(string $role): User
    {
        return User::where('email', "$role@demo.mathpath.lk")->sole();
    }
}
