<?php

namespace Tests\Feature;

use App\Domain\LessonRemoval;
use App\Http\Controllers\LessonMediaController;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;

use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** Lesson videos, online classes, students' files by class, the parent's view, reminders and grade removal. */
class ClassMaterialsTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    private User $teacher;

    private User $student;

    private User $parent;

    private object $topic;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        [$this->teacher, $this->student, $this->parent] = array_map(fn ($role) => User::where('email', "$role@demo.mathpath.lk")->sole(), ['teacher', 'student', 'parent']);
        $this->topic = DB::table('topics')->where('grade', 9)->where('approved', true)->orderBy('id')->first();
    }

    private function pdf(string $name = 'work.pdf'): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($name, "%PDF-1.4\n1 0 obj<<>>endobj\n%%EOF");
    }

    private function assignment(string $due, array $values = []): int
    {
        return DB::table('lesson_assignments')->insertGetId(['institution_id' => $this->teacher->institution_id, 'topic_id' => $this->topic->id, 'grade' => 9,
            'title' => 'Homework', 'total_marks' => 20, 'due_date' => $due, 'author_id' => $this->teacher->id, 'created_at' => now(), 'updated_at' => now(), ...$values]);
    }

    /** A student of another grade, in a class of their own. */
    private function outsider(int $grade = 10): User
    {
        $user = User::factory()->create(['role' => 'student', 'status' => 'active', 'institution_id' => $this->teacher->institution_id]);
        $class = DB::table('classes')->insertGetId(['institution_id' => $this->teacher->institution_id, 'name' => "Other $grade", 'grade' => $grade]);
        DB::table('class_members')->insert(['class_id' => $class, 'user_id' => $user->id]);

        return $user;
    }

    public function test_youtube_links_are_recognised(): void
    {
        $id = 'dQw4w9WgXcQ';
        foreach (["https://www.youtube.com/watch?v=$id&t=4s", "https://youtu.be/$id?si=x", "https://m.youtube.com/shorts/$id", "https://youtube.com/live/$id", "https://www.youtube.com/embed/$id"] as $link) {
            $this->assertSame($id, LessonMediaController::youtubeId($link), $link);
        }
        foreach (['https://youtube.com.evil.test/watch?v='.$id, 'https://www.youtube.com/playlist?list=PL1', 'https://vimeo.com/1', 'javascript:alert(1)', "https://youtu.be/$id\"><x", 'https://www.youtube.com/watch?v[]=a', null] as $link) {
            $this->assertNull(LessonMediaController::youtubeId($link), (string) $link);
        }
    }

    public function test_teacher_publishes_videos_that_only_that_grade_can_watch(): void
    {
        $fields = ['grade' => 9, 'topicId' => $this->topic->id, 'title' => 'Fractions video'];
        $this->actingAs($this->teacher);
        $this->postJson('/api/v1/lesson-videos', $fields)->assertUnprocessable();
        $this->postJson('/api/v1/lesson-videos', [...$fields, 'youtubeUrl' => 'https://example.com/x'])->assertUnprocessable();
        $this->postJson('/api/v1/lesson-videos', [...$fields, 'youtubeUrl' => 'https://youtu.be/dQw4w9WgXcQ'])->assertOk();
        $this->post('/api/v1/lesson-videos', [...$fields, 'file' => UploadedFile::fake()->createWithContent('x.mp4', 'not a video')], ['Accept' => 'application/json'])->assertUnprocessable();
        $mp4 = "\x00\x00\x00\x18ftypmp42\x00\x00\x00\x00mp42isom".str_repeat('0123456789', 100);
        $file = $this->post('/api/v1/lesson-videos', [...$fields, 'file' => UploadedFile::fake()->createWithContent('lesson.mp4', $mp4)], ['Accept' => 'application/json'])->assertOk()->json('id');
        $this->assertSame(2, DB::table('notifications')->where('recipient_id', $this->student->id)->where('event_key', 'like', 'lesson_video:%')->count());

        $this->actingAs($this->student);
        $this->getJson("/api/v1/lesson-videos?topicId={$this->topic->id}")->assertOk()->assertJsonCount(2, 'videos')->assertJsonPath('videos.1.youtubeId', 'dQw4w9WgXcQ');
        $this->get("/api/v1/lesson-videos/$file/file", ['Range' => 'bytes=4-7'])->assertStatus(206)->assertHeader('Content-Type', 'video/mp4');
        $this->postJson('/api/v1/lesson-videos', $fields)->assertForbidden();
        $this->deleteJson("/api/v1/lesson-videos/$file")->assertForbidden();

        $this->actingAs($this->outsider());
        $this->getJson('/api/v1/lesson-videos')->assertOk()->assertJsonCount(0, 'videos');
        $this->getJson("/api/v1/lesson-videos/$file/file")->assertNotFound();

        $this->actingAs($this->teacher)->deleteJson("/api/v1/lesson-videos/$file")->assertOk();
        $this->assertSame([], Storage::disk('local')->allFiles('lesson-videos'));
    }

    public function test_online_class_links_reach_only_the_right_class(): void
    {
        $class = DB::table('classes')->where('grade', 9)->value('id');
        $fields = ['grade' => 9, 'title' => 'Live lesson', 'url' => 'https://meet.google.com/abc', 'minutes' => 60];
        $soon = now('Asia/Colombo')->addDay()->setTime(16, 30);
        $this->actingAs($this->teacher);
        $this->postJson('/api/v1/online-classes', [...$fields, 'url' => 'javascript:alert(1)', 'startsAt' => $soon->format('Y-m-d\TH:i')])->assertUnprocessable();
        $this->postJson('/api/v1/online-classes', [...$fields, 'startsAt' => now('Asia/Colombo')->subDay()->format('Y-m-d\TH:i')])->assertUnprocessable();
        $all = $this->postJson('/api/v1/online-classes', [...$fields, 'startsAt' => $soon->format('Y-m-d\TH:i')])->assertOk()->json('id');
        $this->postJson('/api/v1/online-classes', [...$fields, 'classId' => $class, 'startsAt' => $soon->format('Y-m-d\TH:i')])->assertOk();

        $this->actingAs($this->student)->getJson('/api/v1/online-classes')->assertOk()->assertJsonCount(2, 'classes')
            ->assertJsonPath('classes.0.startsAt', $soon->copy()->utc()->toIso8601String())->assertJsonPath('classes.0.status', 'upcoming');
        $this->actingAs($this->outsider(10))->getJson('/api/v1/online-classes')->assertOk()->assertJsonCount(0, 'classes');
        $this->actingAs($this->outsider(9))->getJson('/api/v1/online-classes')->assertOk()->assertJsonCount(1, 'classes');

        $this->travelTo($soon->copy()->subMinutes(10));
        $this->actingAs($this->student)->getJson('/api/v1/online-classes')->assertJsonPath('classes.0.status', 'live');
        $this->travelTo($soon->copy()->addHours(2));
        $this->getJson('/api/v1/online-classes')->assertJsonCount(0, 'classes');
        $this->actingAs($this->teacher)->getJson('/api/v1/online-classes')->assertJsonPath('classes.0.status', 'ended');
        $this->deleteJson("/api/v1/online-classes/$all")->assertOk();
    }

    public function test_submitted_files_are_listed_by_class_and_open_for_the_childs_parent_only(): void
    {
        $id = $this->assignment(now('Asia/Colombo')->addDay()->toDateString());
        $missing = $this->assignment(now('Asia/Colombo')->subDays(2)->toDateString(), ['title' => 'Old homework']);
        $this->actingAs($this->student)->post("/api/v1/lesson-assignments/$id/submission", ['file' => $this->pdf()], ['Accept' => 'application/json'])->assertOk();
        $class = DB::table('class_members')->where('user_id', $this->student->id)->value('class_id');
        $other = DB::table('classes')->where('grade', 9)->where('id', $class)->value('id');

        $files = $this->actingAs($this->teacher)->getJson("/api/v1/classes/$class/student-files")->assertOk()->assertJsonCount(1, 'files')
            ->assertJsonPath('files.0.studentName', $this->student->name)->assertJsonPath('files.0.isPdf', true)->assertJsonPath('files.0.reviewed', false)->json('files');
        $this->assertSame($class, $other);
        $url = $files[0]['fileUrl'];
        $this->get($url)->assertOk();
        $this->actingAs($this->student)->getJson("/api/v1/classes/$class/student-files")->assertForbidden();

        $work = $this->actingAs($this->parent)->getJson("/api/v1/parent/children/{$this->student->id}/work")->assertOk()->json('assignments');
        $status = collect($work)->pluck('status', 'id');
        $this->assertSame('submitted', $status[$id]);
        $this->assertSame('missing', $status[$missing]);
        $this->get($url)->assertOk();

        $stranger = User::factory()->create(['role' => 'parent', 'status' => 'active', 'institution_id' => $this->parent->institution_id]);
        $this->actingAs($stranger)->getJson("/api/v1/parent/children/{$this->student->id}/work")->assertNotFound();
        $this->getJson("/api/v1/parent/children/{$this->student->id}/game-report")->assertNotFound();
        $this->getJson($url)->assertNotFound();
    }

    public function test_written_work_can_be_added_after_the_on_screen_answers(): void
    {
        $sheet = DB::table('lesson_worksheets')->insertGetId(['institution_id' => $this->teacher->institution_id, 'topic_id' => $this->topic->id, 'grade' => 9, 'title' => 'Tute',
            'kind' => 'tute', 'exercise_count' => 1, 'object_key' => 'tutes/x.pdf', 'uploaded_by' => $this->teacher->id, 'created_at' => now(), 'updated_at' => now()]);
        $columns = array_flip(DB::getSchemaBuilder()->getColumnListing('tute_questions'));
        $question = DB::table('tute_questions')->insertGetId(array_intersect_key(['worksheet_id' => $sheet, 'exercise_number' => 1, 'position' => 1, 'type' => 'number', 'prompt' => '1+1', 'prompt_en' => '1+1',
            'options' => '[]', 'options_en' => '[]', 'answer' => '2', 'explanation' => '', 'explanation_en' => '', 'created_at' => now(), 'updated_at' => now()], $columns));
        $url = "/api/v1/tutes/$sheet/exercises/1";
        $this->actingAs($this->student)->post($url, ['file' => $this->pdf()], ['Accept' => 'application/json'])->assertUnprocessable();
        $this->postJson("$url/answers", ['answers' => [$question => '2']])->assertOk();
        $before = DB::table('tute_exercise_submissions')->where('worksheet_id', $sheet)->sole();
        $this->post($url, ['answer' => 'changed', 'file' => $this->pdf('working.pdf')], ['Accept' => 'application/json'])->assertOk();
        $after = DB::table('tute_exercise_submissions')->where('worksheet_id', $sheet)->sole();
        $this->assertSame([$before->answer, $before->score, 'working.pdf'], [$after->answer, $after->score, $after->file_name]);

        $tute = collect($this->actingAs($this->parent)->getJson("/api/v1/parent/children/{$this->student->id}/work")->json('tutes'))->firstWhere('id', $sheet);
        $this->get($tute['files'][0]['url'])->assertOk();
        $class = DB::table('class_members')->where('user_id', $this->student->id)->value('class_id');
        $this->actingAs($this->teacher)->getJson("/api/v1/classes/$class/student-files")->assertJsonPath('files.0.kind', 'tute');
    }

    public function test_parents_are_reminded_once_per_step_about_work_not_handed_in(): void
    {
        DB::table('users')->where('id', $this->student->id)->update(['created_at' => now()->subYear(), 'registered_at' => null]);
        DB::table('lesson_assignments')->delete();
        $today = now('Asia/Colombo');
        $late = $this->assignment($today->copy()->subDay()->toDateString());
        $done = $this->assignment($today->copy()->subDay()->toDateString());
        $this->assignment($today->toDateString());                       // due today: not late yet
        $this->assignment($today->copy()->subDays(40)->toDateString());  // too old to chase
        DB::table('lesson_assignment_submissions')->insert(['assignment_id' => $done, 'student_id' => $this->student->id, 'submitted_at' => now()]);
        DB::table('notification_preferences')->updateOrInsert(['user_id' => $this->parent->id], ['in_app' => true, 'email' => true]);
        $sent = fn () => DB::table('notifications')->where('recipient_id', $this->parent->id)->where('event_key', 'like', 'assignment_missing:%')->pluck('event_key')->all();
        $mails = fn () => app('mailer')->getSymfonyTransport()->messages()->count();

        $this->artisan('learning:assignment-reminders')->assertExitCode(0);
        $this->artisan('learning:assignment-reminders')->assertExitCode(0);
        $this->assertCount(1, $sent());
        $this->assertStringStartsWith("assignment_missing:$late:", $sent()[0]);
        $this->assertSame(1, $mails());

        $this->travel(3)->days();
        DB::table('notification_preferences')->where('user_id', $this->parent->id)->update(['email' => false]);
        DB::table('lesson_assignment_submissions')->insert(DB::table('lesson_assignments')->where('id', '!=', $late)->where('id', '!=', $done)->pluck('id')
            ->map(fn ($id) => ['assignment_id' => $id, 'student_id' => $this->student->id, 'submitted_at' => now()])->all());
        $this->artisan('learning:assignment-reminders')->assertExitCode(0);
        $this->assertCount(2, $sent());
        $this->assertSame(1, $mails());

        // Students who joined after the due date, and unlinked parents, are not chased.
        DB::table('guardian_links')->where('guardian_id', $this->parent->id)->update(['revoked_at' => now()]);
        $this->assertSame(0, \App\Domain\Submissions::remindParents());
    }

    public function test_only_grades_9_to_11_can_be_used_and_other_grades_can_be_removed(): void
    {
        $this->actingAs($this->teacher)->postJson('/api/v1/classes', ['name' => 'Grade 8 A', 'grade' => 8])->assertUnprocessable();
        $institution = $this->teacher->institution_id;
        $topic = DB::table('topics')->insertGetId([...collect((array) $this->topic)->except('id')->all(), 'slug' => 'g8-test', 'grade' => 8]);
        $question = DB::table('questions')->insertGetId(['institution_id' => $institution, 'topic_id' => $topic, 'author_id' => $this->teacher->id, 'prompt' => 'Q', 'type' => 'number',
            'options' => '[]', 'answer' => '1', 'explanation' => '', 'marks' => 1, 'status' => 'approved']);
        $student = $this->outsider(8);

        try {
            LessonRemoval::removeGrade($institution, 8, true);
            $this->fail('A grade with students was removed.');
        } catch (\RuntimeException) {
            $this->assertTrue(DB::table('topics')->where('id', $topic)->exists());
        }
        DB::table('class_members')->where('user_id', $student->id)->delete();
        $this->artisan('grades:remove', ['grades' => [8], '--institution' => $institution])->assertExitCode(0);
        $this->assertTrue(DB::table('topics')->where('id', $topic)->exists(), 'Only a dry run without --force');
        $this->artisan('grades:remove', ['grades' => [8], '--institution' => $institution, '--force' => true])->assertExitCode(0);
        $this->assertFalse(DB::table('topics')->where('id', $topic)->exists());
        $this->assertFalse(DB::table('questions')->where('id', $question)->exists());
        $this->assertFalse(DB::table('classes')->where('grade', 8)->exists());
        $this->artisan('grades:remove', ['grades' => [9], '--institution' => $institution, '--force' => true])->assertExitCode(1);
        $this->assertTrue(DB::table('topics')->where('id', $this->topic->id)->exists());
    }
}
