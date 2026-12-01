<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class LessonHubTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    private function demo(string $role): User
    {
        return User::where('email', "$role@demo.mathpath.lk")->sole();
    }

    private function chapter(int $grade = 6, int $number = 9): object
    {
        return DB::table('topics')->where('grade', $grade)->where('chapter_number', $number)->first()
            ?? DB::table('topics')->where('grade', $grade)->orderBy('id')->first();
    }

    private function pdf(string $name = 'file.pdf'): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($name, "%PDF-1.4\n1 0 obj<<>>endobj\n%%EOF");
    }

    public function test_teacher_builds_the_question_bank_by_grade_lesson_and_type(): void
    {
        $topic = $this->chapter();
        $teacher = $this->demo('teacher');
        $this->actingAs($teacher);
        $before = DB::table('questions')->where('topic_id', $topic->id)->where('author_id', $teacher->id)->count();
        $beforeText = DB::table('questions')->where('topic_id', $topic->id)->where('author_id', $teacher->id)->where('type', 'text')->count();
        $mcq = $this->postJson('/api/v1/question-bank', [
            'grade' => 6, 'topicId' => $topic->id, 'type' => 'choice', 'prompt' => '1/2 + 1/4 = ?',
            'options' => ['3/4', '2/6', '1/8'], 'answer' => '3/4', 'marks' => 1,
        ])->assertOk()->assertJsonPath('status', 'approved')->assertJsonPath('source', 'teacher')->json();
        $short = $this->postJson('/api/v1/question-bank', [
            'grade' => 6, 'topicId' => $topic->id, 'type' => 'text', 'prompt' => 'What do we call the top number of a fraction?',
            'answer' => 'Numerator', 'explanation' => 'The numerator counts the parts.', 'marks' => 2,
        ])->assertOk()->json();
        $this->postJson('/api/v1/question-bank', ['grade' => 6, 'topicId' => $topic->id, 'type' => 'choice', 'prompt' => 'x',
            'options' => ['a', 'b'], 'answer' => 'c', 'marks' => 1])->assertUnprocessable();
        $this->postJson('/api/v1/question-bank', ['grade' => 7, 'topicId' => $topic->id, 'type' => 'text', 'prompt' => 'x',
            'answer' => 'y', 'marks' => 1])->assertNotFound();

        $mine = $this->getJson("/api/v1/question-bank?grade=6&topicId={$topic->id}&source=mine")->assertOk();
        $this->assertSame($before + 2, $mine->json('total'));
        $this->assertSame($beforeText + 1, $this->getJson("/api/v1/question-bank?grade=6&topicId={$topic->id}&source=mine&type=text")->json('total'));
        $this->assertSame(DB::table('questions')->join('topics', 'topics.id', '=', 'questions.topic_id')->where('topics.grade', 6)
            ->where('questions.status', 'approved')->where('questions.provenance->source', 'curriculum_import')->count(),
            $this->getJson('/api/v1/question-bank?grade=6&source=textbook')->json('total'));

        $this->putJson("/api/v1/question-bank/{$short['id']}", [
            'grade' => 6, 'topicId' => $topic->id, 'type' => 'text', 'prompt' => 'Name the top number of a fraction.',
            'answer' => 'numerator', 'marks' => 2,
        ])->assertOk()->assertJsonPath('prompt', 'Name the top number of a fraction.');
        $this->deleteJson("/api/v1/question-bank/{$mcq['id']}")->assertOk()->assertJsonPath('archived', false);
        $other = DB::table('questions')->where('author_id', '!=', $teacher->id)->where('status', 'approved')->value('id');
        if ($other) {
            $this->deleteJson("/api/v1/question-bank/$other")->assertForbidden();
        }
        $this->actingAs($this->demo('student'))->getJson('/api/v1/question-bank')->assertForbidden();
    }

    public function test_student_practises_lesson_questions_and_answers_are_checked_on_the_server(): void
    {
        $topic = $this->chapter();
        $teacher = $this->demo('teacher');
        $this->actingAs($teacher)->postJson('/api/v1/question-bank', [
            'grade' => 6, 'topicId' => $topic->id, 'type' => 'choice', 'prompt' => 'Teacher question', 'options' => ['A', 'B', 'C'],
            'answer' => 'B', 'marks' => 1,
        ])->assertOk();
        $this->actingAs($teacher)->postJson('/api/v1/question-bank', [
            'grade' => 6, 'topicId' => $topic->id, 'type' => 'text', 'prompt' => 'Short one', 'answer' => 'Numerator', 'marks' => 1,
        ])->assertOk();

        $this->actingAs($this->demo('student'));
        $practice = $this->getJson("/api/v1/practice/lessons/{$topic->id}")->assertOk()->json();
        $sources = array_column($practice['questions'], 'source');
        $firstTextbook = array_search('textbook', $sources, true);
        $mineAt = array_search('Teacher question', array_column($practice['questions'], 'prompt'), true);
        $this->assertNotFalse($mineAt);
        $this->assertTrue($firstTextbook === false || $mineAt < $firstTextbook, 'Teacher questions come before textbook ones.');
        foreach ($practice['questions'] as $item) {
            $this->assertArrayNotHasKey('answer', $item);
        }

        $choice = $practice['questions'][$mineAt];
        $this->postJson("/api/v1/practice/questions/{$choice['id']}/answer", ['answer' => '0'])->assertOk()->assertJsonPath('correct', false)->assertJsonPath('answer', 'B');
        $this->postJson("/api/v1/practice/questions/{$choice['id']}/answer", ['answer' => '1'])->assertOk()->assertJsonPath('correct', true);
        $this->postJson("/api/v1/practice/questions/{$choice['id']}/answer", ['answer' => '9'])->assertUnprocessable();
        $short = collect($practice['questions'])->firstWhere('prompt', 'Short one');
        $this->postJson("/api/v1/practice/questions/{$short['id']}/answer", ['answer' => '  numerator '])->assertOk()->assertJsonPath('correct', true);

        $lesson = collect($this->getJson('/api/v1/student/lessons')->assertOk()->json('lessons'))->firstWhere('id', $topic->id);
        $this->assertSame(2, $lesson['practice']['answered']);
        $this->assertSame(1, $lesson['practice']['correct'], 'Only the first try counts.');
        $this->assertSame('in_progress', $lesson['status']);
        $this->assertSame(50, $lesson['practice']['accuracy']);
    }

    public function test_teacher_uploads_a_grade_tute_edits_it_and_students_of_that_grade_see_it(): void
    {
        Storage::fake(config('learning.upload_disk'));
        $topic = $this->chapter();
        $this->actingAs($this->demo('teacher'));
        $tute = $this->post('/api/v1/lesson-worksheets', [
            'grade' => 6, 'topicId' => $topic->id, 'title' => 'Fractions tute', 'kind' => 'tute', 'exerciseCount' => 4, 'file' => $this->pdf(),
        ], ['Accept' => 'application/json'])->assertOk()->assertJsonPath('classId', null)->assertJsonPath('grade', 6)->json();

        $this->patchJson("/api/v1/lesson-worksheets/{$tute['id']}", [
            'topicId' => $topic->id, 'title' => 'Fractions tute 1', 'kind' => 'tute', 'exerciseCount' => 5, 'instructions' => 'Show working.',
        ])->assertOk()->assertJsonPath('title', 'Fractions tute 1')->assertJsonPath('exerciseCount', 5);
        $old = DB::table('lesson_worksheets')->where('id', $tute['id'])->value('object_key');
        $this->post("/api/v1/lesson-worksheets/{$tute['id']}/file", ['file' => $this->pdf('v2.pdf')], ['Accept' => 'application/json'])->assertOk();
        Storage::disk(config('learning.upload_disk'))->assertMissing($old);

        $student = $this->demo('student');
        $this->actingAs($student)->getJson("/api/v1/topics/{$topic->id}/files")->assertOk()->assertJsonPath('worksheets.0.title', 'Fractions tute 1');
        $this->actingAs($student)->postJson("/api/v1/tutes/{$tute['id']}/exercises/1", ['answer' => '3/4'])->assertOk();
        $this->actingAs($this->demo('teacher'))->getJson("/api/v1/tutes/{$tute['id']}/class-progress")->assertOk()->assertJsonPath('students.0.completedExercises', 1);
        $this->deleteJson("/api/v1/lesson-worksheets/{$tute['id']}")->assertUnprocessable();
        $this->patchJson("/api/v1/lesson-worksheets/{$tute['id']}", ['topicId' => $topic->id, 'title' => 'x', 'kind' => 'quiz'])->assertUnprocessable();
    }

    public function test_lesson_assignment_with_guide_submission_and_review(): void
    {
        Storage::fake(config('learning.upload_disk'));
        $topic = $this->chapter();
        $this->actingAs($this->demo('teacher'));
        $assignment = $this->post('/api/v1/lesson-assignments', [
            'grade' => 6, 'topicId' => $topic->id, 'title' => 'Fraction poster', 'details' => 'Make a poster.', 'totalMarks' => 20,
            'dueDate' => now()->addWeek()->toDateString(), 'guide' => $this->pdf('guide.pdf'),
        ], ['Accept' => 'application/json'])->assertOk()->assertJsonPath('title', 'Fraction poster')->json();
        $this->assertNotNull($assignment['guideUrl']);
        $this->get($assignment['guideUrl'])->assertOk();

        $student = $this->demo('student');
        $this->actingAs($student)->getJson('/api/v1/lesson-assignments')->assertOk()->assertJsonPath('assignments.0.submission', null);
        $this->actingAs($student)->get($assignment['guideUrl'])->assertOk();
        $this->actingAs($student)->postJson("/api/v1/lesson-assignments/{$assignment['id']}/submission", [])->assertUnprocessable();
        $submission = $this->actingAs($student)->post("/api/v1/lesson-assignments/{$assignment['id']}/submission", [
            'note' => 'My poster is attached.', 'file' => $this->pdf('poster.pdf'),
        ], ['Accept' => 'application/json'])->assertOk()->assertJsonPath('submission.status', 'submitted')->json('submission');
        $this->actingAs($student)->get($submission['fileUrl'])->assertOk();

        $this->actingAs($this->demo('teacher'));
        $list = $this->getJson('/api/v1/lesson-assignments')->assertOk()->json('assignments.0');
        $this->assertSame(1, $list['submitted']);
        $this->getJson("/api/v1/lesson-assignments/{$assignment['id']}/submissions")->assertOk()
            ->assertJsonPath('students.0.submission.note', 'My poster is attached.');
        $this->postJson("/api/v1/lesson-assignment-submissions/{$submission['id']}/review", ['score' => 25, 'feedback' => 'x'])->assertUnprocessable();
        $this->postJson("/api/v1/lesson-assignment-submissions/{$submission['id']}/review", ['score' => 18, 'feedback' => 'Great poster!'])
            ->assertOk()->assertJsonPath('submission.status', 'reviewed');
        $this->deleteJson("/api/v1/lesson-assignments/{$assignment['id']}")->assertUnprocessable();
        $this->post("/api/v1/lesson-assignments/{$assignment['id']}", [
            'topicId' => $topic->id, 'title' => 'Fraction poster (final)', 'dueDate' => now()->addWeeks(2)->toDateString(), 'totalMarks' => 20,
        ], ['Accept' => 'application/json'])->assertOk()->assertJsonPath('title', 'Fraction poster (final)');

        $this->actingAs($student)->postJson("/api/v1/lesson-assignments/{$assignment['id']}/submission", ['note' => 'again'])->assertStatus(409);
        $lesson = $this->actingAs($student)->getJson("/api/v1/student/lessons/{$topic->id}")->assertOk()->json();
        $this->assertSame(90, (int) $lesson['lesson']['assignments']['scorePercent']);
        $this->assertSame('reviewed', $lesson['assignments'][0]['submission']['status']);
    }

    public function test_students_see_textbook_chapters_as_lessons_and_get_a_progress_report(): void
    {
        $student = $this->demo('student');
        $this->actingAs($student);
        $lessons = $this->getJson('/api/v1/student/lessons')->assertOk()->json('lessons');
        $this->assertSame(DB::table('topics')->where('grade', 6)->where('approved', true)->count(), count($lessons));
        $numbers = collect($lessons)->pluck('chapterNumber')->filter()->values()->all();
        $sorted = $numbers;
        sort($sorted);
        $this->assertSame($sorted, $numbers, 'Textbook chapters are listed in order.');
        $report = $this->getJson('/api/v1/student/progress')->assertOk()->json();
        $this->assertCount(8, $report['weeks']);
        $this->assertArrayHasKey('practiceAccuracy', $report['summary']);
        $this->actingAs($this->demo('teacher'))->getJson('/api/v1/student/progress')->assertForbidden();
    }
}
