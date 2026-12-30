<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class LearningFlowTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    public function test_session_login_returns_role_specific_workspace(): void
    {
        $this->getJson('/api/v1/workspace')->assertUnauthorized();
        $this->getJson('/api/v1/auth/csrf')->assertOk()->assertJsonStructure(['csrfToken']);
        $this->postJson('/api/v1/auth/login', [
            'email' => 'student@demo.mathpath.lk', 'password' => 'MathpathDemo!26',
        ])->assertOk()->assertJsonPath('user.role', 'student');
        $this->getJson('/api/v1/workspace')->assertOk()->assertJsonPath('institution.demo', true)
            ->assertJsonCount(6, 'topics')->assertJsonCount(0, 'questions')->assertJsonPath('stats.mastery', 50);
        $this->postJson('/api/v1/auth/logout')->assertOk();
        $this->getJson('/api/v1/workspace')->assertUnauthorized();
    }

    public function test_approval_publication_working_review_and_parent_progress(): void
    {
        $teacher = $this->demo('teacher');
        $student = $this->demo('student');
        $this->actingAs($teacher);
        $topic = DB::table('topics')->where('slug', 'fractions')->value('id');
        $class = DB::table('classes')->value('id');

        $question = $this->postJson('/api/v1/questions', [
            'topicId' => $topic, 'prompt' => 'Simplify 3/6.', 'type' => 'number',
            'answer' => '1/2', 'explanation' => 'Divide both terms by 3.', 'marks' => 2,
        ])->assertOk()->json('id');
        $draft = [
            'classId' => $class, 'topicId' => $topic, 'title' => 'Fractions practice',
            'questionIds' => [$question],
        ];
        $this->postJson('/api/v1/assessments', $draft)->assertUnprocessable();
        $this->postJson("/api/v1/questions/$question/approve")->assertOk();
        $assignment = $this->postJson('/api/v1/assessments', $draft)->assertOk()->json('id');
        $this->actingAs($student)->postJson("/api/v1/assignments/$assignment/attempts")->assertNotFound();
        $this->actingAs($teacher)->postJson("/api/v1/assessments/$assignment/publish")->assertOk();

        $this->actingAs($student);
        $attempt = $this->postJson("/api/v1/assignments/$assignment/attempts")->assertOk()->json('id');
        $item = $this->getJson("/api/v1/attempts/$attempt")->assertOk()
            ->assertJsonPath('questions.0.expectedAnswer', null)->json('questions.0.id');
        $this->postJson("/api/v1/attempts/$attempt/submit", ['responses' => [['questionId' => $item, 'answer' => '0.5']]])
            ->assertOk()->assertJsonPath('status', 'completed')->assertJsonPath('score', 2);
        $this->postJson("/api/v1/attempts/$attempt/request-review")->assertOk()->assertJsonPath('status', 'needs_review');

        $this->actingAs($teacher)->postJson("/api/v1/attempts/$attempt/review", ['score' => 2, 'feedback' => 'Correct working.'])
            ->assertOk()->assertJsonPath('status', 'reviewed');
        $notification = $this->actingAs($student)->getJson('/api/v1/workspace')->assertOk()
            ->assertJsonPath('notifications.0.path', '/practice/'.$attempt)->json('notifications.0.id');
        $this->actingAs($teacher)->patchJson("/api/v1/notifications/$notification/read")->assertNotFound();
        $this->actingAs($student)->patchJson("/api/v1/notifications/$notification/read")->assertOk();
        $this->assertNotNull($this->getJson('/api/v1/workspace')->assertOk()->json('notifications.0.readAt'));
        $this->actingAs($this->demo('parent'))->getJson("/api/v1/parent/children/$student->id/weekly-report")
            ->assertOk()->assertJsonPath('work.papers', 3)->assertJsonPath('weekly.work.papers', 3)->assertJsonPath('weekly.mastery', 75);
    }

    public function test_attempts_classes_and_reports_enforce_relationships(): void
    {
        $otherTenant = DB::table('institutions')->insertGetId(['name' => 'Other school']);
        $otherTeacher = User::factory()->create(['institution_id' => $otherTenant, 'role' => 'teacher']);
        $unassignedTeacher = User::factory()->create([
            'institution_id' => $this->demo('teacher')->institution_id, 'role' => 'teacher',
        ]);
        $attempt = DB::table('attempts')->value('id');
        $class = DB::table('classes')->value('id');
        foreach ([$otherTeacher, $unassignedTeacher] as $teacher) {
            $this->actingAs($teacher)->getJson("/api/v1/attempts/$attempt")->assertNotFound();
            $this->postJson("/api/v1/classes/$class/students", ['email' => $this->demo('student')->email])->assertNotFound();
        }
        $secondStudent = User::where('email', 'kavindu@demo.mathpath.lk')->sole();
        $this->actingAs($this->demo('parent'))->getJson("/api/v1/parent/children/$secondStudent->id/weekly-report")->assertNotFound();
        $this->actingAs($this->demo('student'))->postJson('/api/v1/classes', ['name' => 'Forbidden', 'grade' => 9])->assertForbidden();
    }

    public function test_teacher_approval_controls_pdf_visibility_in_tutor(): void
    {
        Storage::fake('local');
        config(['learning.ai_token' => 'test-token']);
        $pdf = "%PDF-1.4\n%%EOF";
        Http::fake(function ($request) use ($pdf) {
            if (str_ends_with($request->url(), '/textbooks/extract')) {
                return Http::response([
                    'checksum' => hash('sha256', $pdf), 'pageCount' => 1, 'modelVersion' => 'test-extract',
                    'pages' => [['page' => 1, 'text' => 'Source text', 'needsReview' => true]],
                ]);
            }
            $chunk = collect($request['chunks'])->firstWhere('text', 'Teacher-approved source text');
            $this->assertNotNull($chunk);

            return Http::response([
                'answer' => 'Teacher-approved source text', 'status' => 'grounded', 'confidenceBand' => 'medium',
                'teacherReviewRequired' => false, 'modelVersion' => 'test-tutor',
                'sourceRefs' => [['textbookVersionId' => $chunk['textbookVersionId'], 'page' => 1]],
            ]);
        });
        $teacher = $this->demo('teacher');
        $this->actingAs($teacher);
        $book = $this->post('/api/v1/textbooks', [
            'file' => UploadedFile::fake()->createWithContent('lesson.pdf', $pdf),
            'title' => 'New lesson', 'edition' => 'Test 1', 'permission' => '1',
        ], ['Accept' => 'application/json'])->assertOk()->assertJsonPath('status', 'review')->json('id');
        $this->getJson('/api/v1/workspace')->assertOk()->assertJsonPath('textbooks.0.pageCount', 1)
            ->assertJsonCount(0, 'textbooks.0.pages');
        $this->getJson("/api/v1/textbooks/$book")->assertOk()->assertJsonPath('pages.0.text', 'Source text');

        $topic = DB::table('topics')->where('slug', 'fractions')->value('id');
        $this->actingAs($this->demo('student'))->getJson("/api/v1/textbooks/$book/file")->assertNotFound();
        $this->getJson("/api/v1/topics/$topic/files")->assertOk()->assertJsonCount(0, 'textbooks');
        $this->actingAs($teacher);
        $this->postJson("/api/v1/textbooks/$book/approve", [
            'topicId' => $topic, 'pages' => [['page' => 1, 'text' => 'Teacher-approved source text']],
        ])->assertOk()->assertJsonPath('status', 'approved');
        $this->actingAs($this->demo('student'))->get("/api/v1/textbooks/$book/file")
            ->assertOk()->assertHeader('Content-Disposition', 'inline; filename=textbook.pdf');
        $this->getJson("/api/v1/topics/$topic/files")->assertOk()->assertJsonPath('textbooks.0.id', $book);
        $this->postJson('/api/v1/ai/tutor', ['message' => 'Show a fraction example.', 'topicId' => $topic])
            ->assertOk()->assertJsonPath('sourceRefs.0.title', 'New lesson · Test 1');
    }

    public function test_only_the_uploading_teacher_can_revise_an_approved_textbook(): void
    {
        $teacher = $this->demo('teacher');
        $topic = DB::table('topics')->where('slug', 'fractions')->sole();
        $book = DB::table('textbooks')->where('topic_id', $topic->id)->sole();
        $page = DB::table('textbook_pages')->where('textbook_id', $book->id)->sole();
        $otherTeacher = User::factory()->create(['institution_id' => $teacher->institution_id, 'role' => 'teacher']);
        $changes = [
            'revision' => $book->revision,
            'title' => 'Reviewed Fractions',
            'pages' => [['page' => $page->page, 'text' => 'Updated learning text']],
        ];
        $path = "/api/v1/textbooks/$book->id/review";
        $this->actingAs($this->demo('student'))->patchJson($path, $changes)->assertForbidden();
        $this->actingAs($this->demo('admin'))->patchJson($path, $changes)->assertForbidden();
        $this->actingAs($otherTeacher)->patchJson($path, $changes)->assertNotFound();
        $this->actingAs($teacher)->patchJson($path, $changes)->assertOk()
            ->assertJsonPath('revision', (int) $book->revision + 1)
            ->assertJsonPath('pages.0.text', 'Updated learning text');
        $this->patchJson($path, $changes)->assertConflict();
        $this->assertDatabaseHas('topics', ['id' => $topic->id, 'reading' => 'Updated learning text']);
    }

    public function test_worksheet_upload_is_scoped_to_the_selected_lesson_and_class(): void
    {
        Storage::fake('local');
        $teacher = $this->demo('teacher');
        $student = $this->demo('student');
        $topic = DB::table('topics')->where('slug', 'fractions')->sole();
        $classId = DB::table('classes')->value('id');
        $otherClass = DB::table('classes')->insertGetId([
            'institution_id' => $teacher->institution_id, 'name' => 'Alternate classroom', 'grade' => $topic->grade,
        ]);
        $sameGradeStudent = User::factory()->create(['institution_id' => $teacher->institution_id, 'role' => 'student']);
        DB::table('class_members')->insert(['class_id' => $otherClass, 'user_id' => $sameGradeStudent->id]);
        $file = fn () => UploadedFile::fake()->createWithContent('worksheet.pdf', "%PDF-1.4\n%%EOF");
        $payload = ['classId' => $classId, 'topicId' => $topic->id, 'title' => 'Fractions quiz', 'kind' => 'quiz'];
        $this->actingAs($teacher)->post('/api/v1/lesson-worksheets', [
            ...$payload, 'classId' => $otherClass, 'file' => $file(),
        ], ['Accept' => 'application/json'])->assertNotFound();
        $path = $this->post('/api/v1/lesson-worksheets', [
            ...$payload, 'file' => $file(),
        ], ['Accept' => 'application/json'])->assertOk()->assertJsonPath('kind', 'quiz')->json('fileUrl');
        $this->getJson('/api/v1/lesson-worksheets')->assertOk()->assertJsonPath('worksheets.0.fileUrl', $path);
        $this->get($path)->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->actingAs($student)->getJson("/api/v1/topics/$topic->id/files")->assertOk()->assertJsonPath('worksheets.0.fileUrl', $path);
        $this->get($path)->assertOk()->assertHeader('Content-Disposition', 'inline; filename=worksheet.pdf');
        $this->post('/api/v1/lesson-worksheets', [...$payload, 'file' => $file()], ['Accept' => 'application/json'])->assertForbidden();
        $this->actingAs($sameGradeStudent)->getJson("/api/v1/topics/$topic->id/files")->assertOk()->assertJsonCount(0, 'worksheets');
        $this->getJson($path)->assertNotFound();
    }

    public function test_photo_submission_is_private_and_waits_for_teacher_marking(): void
    {
        Storage::fake('local');
        $student = $this->demo('student');
        $this->actingAs($student);
        $assignment = DB::table('assignments')->where('topic_id', DB::table('topics')->where('slug', 'measurement')->value('id'))->value('id');
        $attempt = $this->postJson("/api/v1/assignments/$assignment/attempts")->assertOk()->json('id');
        $item = $this->getJson("/api/v1/attempts/$attempt")->assertOk()->json('questions.0.id');
        $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+jR1cAAAAASUVORK5CYII=');
        $path = $this->post("/api/v1/attempts/$attempt/photo", [
            'questionId' => $item, 'file' => UploadedFile::fake()->createWithContent('answer.png', $png),
        ], ['Accept' => 'application/json'])->assertOk()->json('questions.0.attachment');
        $this->postJson("/api/v1/attempts/$attempt/submit", ['responses' => [['questionId' => $item, 'answer' => '']]])
            ->assertOk()->assertJsonPath('status', 'needs_review')->assertJsonPath('score', null);
        $this->actingAs($this->demo('parent'))->getJson($path)->assertForbidden();
        $this->actingAs($this->demo('teacher'))->get($path)->assertOk()->assertHeader('Content-Type', 'image/png');
    }

    public function test_weekly_digest_respects_consent_opt_in_and_is_idempotent(): void
    {
        $parent = $this->demo('parent');
        $this->actingAs($parent)->patchJson('/api/v1/preferences', ['inApp' => false, 'email' => false])->assertOk();
        $this->artisan('learning:weekly-digests')->assertExitCode(0);
        $this->assertDatabaseMissing('notifications', ['recipient_id' => $parent->id]);
        $this->patchJson('/api/v1/preferences', ['inApp' => true, 'email' => false])->assertOk();
        $this->artisan('learning:weekly-digests')->assertExitCode(0);
        $this->artisan('learning:weekly-digests')->assertExitCode(0);
        $this->getJson('/api/v1/workspace')->assertOk()->assertJsonCount(1, 'notifications');
    }

    private function demo(string $role): User
    {
        return User::where('email', "$role@demo.mathpath.lk")->sole();
    }
}
