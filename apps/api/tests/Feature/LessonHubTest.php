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

    private function chapter(int $grade = 9, int $number = 9): object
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
            'grade' => 9, 'topicId' => $topic->id, 'type' => 'choice', 'prompt' => '1/2 + 1/4 = ?',
            'options' => ['3/4', '2/6', '1/8'], 'answer' => '3/4', 'marks' => 1,
        ])->assertOk()->assertJsonPath('status', 'approved')->assertJsonPath('source', 'teacher')->json();
        $short = $this->postJson('/api/v1/question-bank', [
            'grade' => 9, 'topicId' => $topic->id, 'type' => 'text', 'prompt' => 'What do we call the top number of a fraction?',
            'answer' => 'Numerator', 'explanation' => 'The numerator counts the parts.', 'marks' => 2,
        ])->assertOk()->json();
        $this->postJson('/api/v1/question-bank', ['grade' => 9, 'topicId' => $topic->id, 'type' => 'choice', 'prompt' => 'x',
            'options' => ['a', 'b'], 'answer' => 'c', 'marks' => 1])->assertUnprocessable();
        $this->postJson('/api/v1/question-bank', ['grade' => 10, 'topicId' => $topic->id, 'type' => 'text', 'prompt' => 'x',
            'answer' => 'y', 'marks' => 1])->assertNotFound();

        $mine = $this->getJson("/api/v1/question-bank?grade=9&topicId={$topic->id}&source=mine")->assertOk();
        $this->assertSame($before + 2, $mine->json('total'));
        $this->assertSame($beforeText + 1, $this->getJson("/api/v1/question-bank?grade=9&topicId={$topic->id}&source=mine&type=text")->json('total'));
        $this->assertSame(DB::table('questions')->join('topics', 'topics.id', '=', 'questions.topic_id')->where('topics.grade', 6)
            ->where('questions.status', 'approved')->where('questions.provenance->source', 'curriculum_import')->count(),
            $this->getJson('/api/v1/question-bank?grade=9&source=textbook')->json('total'));

        $this->putJson("/api/v1/question-bank/{$short['id']}", [
            'grade' => 9, 'topicId' => $topic->id, 'type' => 'text', 'prompt' => 'Name the top number of a fraction.',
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
            'grade' => 9, 'topicId' => $topic->id, 'type' => 'choice', 'prompt' => 'Teacher question', 'options' => ['A', 'B', 'C'],
            'answer' => 'B', 'marks' => 1,
        ])->assertOk();
        $this->actingAs($teacher)->postJson('/api/v1/question-bank', [
            'grade' => 9, 'topicId' => $topic->id, 'type' => 'text', 'prompt' => 'Short one', 'answer' => 'Numerator', 'marks' => 1,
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
            'grade' => 9, 'topicId' => $topic->id, 'title' => 'Fractions tute', 'kind' => 'tute', 'exerciseCount' => 4, 'file' => $this->pdf(),
        ], ['Accept' => 'application/json'])->assertOk()->assertJsonPath('classId', null)->assertJsonPath('grade', 9)->json();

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
            'grade' => 9, 'topicId' => $topic->id, 'title' => 'Fraction poster', 'details' => 'Make a poster.', 'totalMarks' => 20,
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
        $this->assertSame(DB::table('topics')->where('grade', 9)->where('approved', true)->count(), count($lessons));
        $numbers = collect($lessons)->pluck('chapterNumber')->filter()->values()->all();
        $sorted = $numbers;
        sort($sorted);
        $this->assertSame($sorted, $numbers, 'Textbook chapters are listed in order.');
        $report = $this->getJson('/api/v1/student/progress')->assertOk()->json();
        $this->assertCount(8, $report['weeks']);
        $this->assertArrayHasKey('practiceAccuracy', $report['summary']);
        $this->actingAs($this->demo('teacher'))->getJson('/api/v1/student/progress')->assertForbidden();
    }

    public function test_parent_sees_the_same_progress_as_the_student_from_all_kinds_of_work(): void
    {
        config(['learning.game_enabled' => true]);
        $student = $this->demo('student');
        $parent = $this->demo('parent');
        $institution = $student->institution_id;
        $teacher = $this->demo('teacher')->id;
        $topic = $this->chapter();
        DB::table('attempts')->where('student_id', $student->id)->delete();
        $url = "/api/v1/parent/children/{$student->id}/weekly-report";
        $this->actingAs($parent)->getJson($url)->assertOk()->assertJsonPath('mastery', null)->assertJsonPath('weekly.mastery', null);
        $this->actingAs($student)->getJson('/api/v1/workspace')->assertJsonPath('stats.mastery', null)->assertJsonPath('stats.streak', 0);

        $this->travelTo(now('Asia/Colombo')->setTime(12, 0)->utc()); // midday, so days are clear in Sri Lanka
        // Two questions: one right, one wrong then right (the first try counts). An older answer is outside the week.
        $questions = collect(range(1, 3))->map(fn ($n) => DB::table('questions')->insertGetId([
            'institution_id' => $institution, 'topic_id' => $topic->id, 'author_id' => $teacher, 'prompt' => "Q$n", 'type' => 'number',
            'options' => '[]', 'answer' => '1', 'explanation' => '', 'marks' => 1, 'status' => 'approved',
        ]));
        foreach ([[0, true, 1], [1, false, 1], [1, true, 0], [2, true, 20]] as [$index, $correct, $daysAgo]) {
            DB::table('practice_answers')->insert(['student_id' => $student->id, 'topic_id' => $topic->id,
                'question_id' => $questions[$index], 'answer' => 'x', 'correct' => $correct, 'created_at' => now()->subDays($daysAgo)->subMinute()]);
        }
        $assignment = DB::table('lesson_assignments')->insertGetId(['institution_id' => $institution, 'topic_id' => $topic->id, 'grade' => 9,
            'title' => 'Homework', 'total_marks' => 20, 'due_date' => now()->addWeek()->toDateString(), 'author_id' => $teacher,
            'created_at' => now(), 'updated_at' => now()]);
        DB::table('lesson_assignment_submissions')->insert(['assignment_id' => $assignment, 'student_id' => $student->id, 'note' => 'Done',
            'score' => 18, 'submitted_at' => now()->subDay()]);
        $tute = DB::table('lesson_worksheets')->insertGetId(['institution_id' => $institution, 'topic_id' => $topic->id, 'grade' => 9,
            'title' => 'Tute', 'kind' => 'tute', 'exercise_count' => 2, 'object_key' => 'tutes/test.pdf', 'uploaded_by' => $teacher, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('tute_exercise_submissions')->insert(['worksheet_id' => $tute, 'student_id' => $student->id, 'exercise_number' => 1,
            'answer' => 'x', 'created_at' => now(), 'updated_at' => now()]);

        $own = $this->actingAs($student)->getJson('/api/v1/student/progress')->assertOk()->json();
        $report = $this->actingAs($parent)->getJson($url)->assertOk()
            ->assertJsonPath('work.practice', 3)->assertJsonPath('work.tutes', 1)->assertJsonPath('work.assignments', 1)
            ->assertJsonMissingPath('work.gameLevels')
            ->assertJsonPath('weekly.work.practice', 2)->assertJsonPath('weekly.work.tutes', 1)->assertJsonPath('weekly.work.assignments', 1)
            ->assertJsonPath('weekly.mastery', 70)->json(); // average of 1 of 2 first tries and 18 of 20 marks
        $this->assertSame($own['summary']['averageScore'], $report['mastery']);
        $this->assertSame(collect($own['lessons'])->pluck('score', 'id')->all(), collect($report['topics'])->pluck('mastery', 'id')->all());
        $this->assertSame($report['topics'], $this->getJson('/api/v1/workspace')->assertOk()->json('children.0.topics'));

        // Student Home and the teacher's class list show the same score, and Home counts all work.
        $home = $this->actingAs($student)->getJson('/api/v1/workspace')->assertOk()->assertJsonPath('stats.mastery', $report['mastery'])
            ->assertJsonPath('stats.completed', 1)->assertJsonPath('stats.streak', 2)->json();
        $this->assertSame($own['summary']['assignmentsTotal'], $home['stats']['assigned']);
        $classList = collect($this->actingAs($this->demo('teacher'))->getJson('/api/v1/workspace')->assertOk()->json('students'));
        $this->assertSame($report['mastery'], $classList->firstWhere('id', $student->id)['mastery']);
        foreach ($classList as $row) {
            $lessons = collect(\App\Domain\LessonProgress::forStudent(new \App\Domain\WorkspaceAccess(User::find($row['id']))))->whereNotNull('score');
            $this->assertSame($lessons->isEmpty() ? null : (int) round($lessons->avg('score')), $row['mastery'], $row['name']);
        }
        $this->actingAs($parent);

        $level = DB::table('game_levels')->value('id');
        DB::table('game_levels')->where('id', $level)->update(['status' => 'published']);
        DB::table('game_worlds')->update(['status' => 'published']);
        $profile = DB::table('student_game_profiles')->insertGetId(['institution_id' => $institution, 'student_id' => $student->id,
            'world_id' => DB::table('game_levels')->where('id', $level)->value('world_id'), 'created_at' => now(), 'updated_at' => now()]);
        DB::table('student_game_progress')->insert(['profile_id' => $profile, 'level_id' => $level, 'state' => 'completed',
            'completed_at' => now()->subDays(30), 'created_at' => now(), 'updated_at' => now()]);
        // Games never change the progress report; they have their own.
        $this->assertSame($report, $this->getJson($url)->assertOk()->json());
        $this->getJson("/api/v1/parent/children/{$student->id}/game-report")->assertOk()->assertJsonPath('summary.levelsCompleted', 1);

        // The weekly notice counts the same work: 2 questions, 1 exercise and 1 assignment.
        $this->artisan('learning:weekly-digests')->assertExitCode(0);
        $this->assertStringContainsString(' 4 ', DB::table('notifications')->where('recipient_id', $parent->id)->where('event_key', 'like', 'weekly:%')->value('message'));
        config(['learning.game_enabled' => false]);
        $this->getJson("/api/v1/parent/children/{$student->id}/game-report")->assertOk()->assertJsonPath('enabled', false);
        $this->actingAs($student)->getJson($url)->assertForbidden();
    }
}
