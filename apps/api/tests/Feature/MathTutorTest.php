<?php

namespace Tests\Feature;

use App\Domain\Tutor\LocalSolver;
use App\Domain\Tutor\MathTutor;
use App\Domain\Tutor\SyllabusImporter;
use App\Domain\Tutor\TutorLanguage;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class MathTutorTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    private string $root;

    protected function setUp(): void
    {
        parent::setUp();
        config(['learning.anthropic_key' => null, 'learning.gemini_key' => null]);
        // A tiny Grade 6 "textbook": front matter, then two chapters, one page per form feed.
        $this->root = storage_path('framework/testing/tutor-'.uniqid());
        File::ensureDirectoryExists("$this->root/grade-6/text");
        file_put_contents("$this->root/grade-6/text/en-p1.txt", implode("\f", [
            "Preface\nThis book is for free distribution in all schools of Sri Lanka.",
            "9                                 Fractions\n\nBy studying this lesson, you will be able to,\n\n   identify proper fractions,\n   add and subtract proper fractions.\n\n9.1 Fractions\nA part of a whole is called a fraction. In 3/4 the number 3 is the numerator and 4 is the denominator.\n\n For free distribution 112",
            "To add fractions with different denominators, first write equivalent fractions that have the same denominator. Then add the numerators and keep the denominator.\nExample: 1/2 + 1/4 = 2/4 + 1/4 = 3/4.\n\n 113 For free distribution",
            "              25\n\nBy studying this lesson you will be able to\n\n find the area of a square and a rectangle.\n\n25.1 Area\nThe area of a rectangle is length multiplied by breadth. Area is measured in square centimetres.\n\n For free distribution 153",
        ]));
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->root);
        parent::tearDown();
    }

    private function demo(string $role): User
    {
        return User::where('email', "$role@demo.mathpath.lk")->sole();
    }

    public function test_importer_builds_chapters_with_objectives_and_pages(): void
    {
        $summary = (new SyllabusImporter)->import($this->root, [6]);
        $this->assertSame(['chapters' => 2, 'pages' => 3], $summary[6]);
        $fractions = DB::table('syllabus_chapters')->where('grade', 6)->where('number', 9)->first();
        $this->assertStringContainsString('add and subtract proper fractions', $fractions->objectives);
        $this->assertSame(112, (int) $fractions->first_page);
        $this->assertSame(113, (int) $fractions->last_page);
        $this->assertNotNull(DB::table('syllabus_chapters')->where('grade', 6)->where('number', 25)->first(), 'A chapter printed with only its number is still found.');
        $this->assertSame(0, DB::table('syllabus_pages')->where('text', 'like', '%Preface%')->count(), 'Front matter is skipped.');
        $this->assertStringContainsString('Grade 6 mathematics syllabus', MathTutor::outline(6));
    }

    public function test_language_detection_and_step_by_step_solver(): void
    {
        $this->assertSame('si', TutorLanguage::detect('භාග එකතු කරන්නේ කොහොමද?'));
        $this->assertSame('singlish', TutorLanguage::detect('bhaga ekathu karanne kohomada'));
        $this->assertSame('en', TutorLanguage::detect('How do I add fractions?'));
        $this->assertSame('en', TutorLanguage::resolve('en', 'bhaga ekathu karanne kohomada'), 'An explicit choice wins.');

        $this->assertSame('5/4 (= 1.25)', LocalSolver::solve('3/4 + 1/2', 'en')['answer']);
        $this->assertSame('11', LocalSolver::solve('2 + 3 × (4 − 1)', 'en')['answer']);
        $this->assertSame('20', LocalSolver::solve('25% of 80', 'en')['answer']);
        $this->assertSame('x = 4', LocalSolver::solve('Solve 2x + 3 = 11', 'si')['answer']);
        $this->assertStringContainsString('පොදු හරය', implode(' ', LocalSolver::solve('3/4 + 1/2', 'si')['steps']));
        $this->assertNull(LocalSolver::solve('What is a fraction?', 'en'));
    }

    public function test_student_asks_in_singlish_and_sinhala_and_conversations_are_saved(): void
    {
        (new SyllabusImporter)->import($this->root, [6]);
        $student = $this->demo('student');
        $this->actingAs($student);
        $this->getJson('/api/v1/tutor/status')->assertOk()->assertJsonPath('aiEnabled', false)->assertJsonPath('provider', null)->assertJsonPath('grades', [6])->assertJsonPath('chapters', 2);

        $first = $this->postJson('/api/v1/tutor/ask', ['message' => 'bhaga ekathu karanne kohomada', 'language' => 'auto'])->assertOk()->json();
        $this->assertSame('singlish', $first['messages'][1]['language']);
        $this->assertSame('textbook', $first['messages'][1]['mode']);
        $this->assertSame(9, $first['messages'][1]['sources'][0]['chapter']);
        $this->assertStringContainsString('padame', $first['messages'][1]['content']);

        $second = $this->postJson('/api/v1/tutor/ask', ['message' => '3/4 + 1/2 කීයද?', 'conversationId' => $first['conversation']['id']])->assertOk()->json();
        $this->assertSame($first['conversation']['id'], $second['conversation']['id']);
        $this->assertStringContainsString('5/4', $second['messages'][1]['content']);
        $this->assertSame('si', $second['messages'][1]['language']);

        $this->getJson('/api/v1/tutor/conversations')->assertOk()->assertJsonCount(1, 'conversations');
        $this->getJson("/api/v1/tutor/conversations/{$first['conversation']['id']}")->assertOk()->assertJsonCount(4, 'messages');

        // Other people can't read it; parents can't use the tutor; it can be deleted by its owner.
        $this->actingAs($this->demo('teacher'))->getJson("/api/v1/tutor/conversations/{$first['conversation']['id']}")->assertNotFound();
        $this->actingAs($this->demo('parent'))->postJson('/api/v1/tutor/ask', ['message' => 'hi'])->assertForbidden();
        $this->actingAs($student)->deleteJson("/api/v1/tutor/conversations/{$first['conversation']['id']}")->assertOk();
        $this->assertSame(0, DB::table('tutor_messages')->count());
    }

    public function test_english_question_finds_the_right_lesson_and_page(): void
    {
        (new SyllabusImporter)->import($this->root, [6]);
        $this->actingAs($this->demo('student'));
        $reply = $this->postJson('/api/v1/tutor/ask', ['message' => 'How do I find the area of a rectangle?'])->assertOk()->json('messages.1');
        $this->assertSame('en', $reply['language']);
        $this->assertSame(25, $reply['sources'][0]['chapter']);
        $this->assertSame(153, $reply['sources'][0]['page']);
        $this->assertStringContainsString('length multiplied by breadth', $reply['content']);
    }

    public function test_gemini_answers_in_sinhala_and_english_and_falls_back_to_the_next_model(): void
    {
        (new SyllabusImporter)->import($this->root, [6]);
        config(['learning.gemini_key' => 'test-key', 'learning.tutor_provider' => 'gemini', 'learning.gemini_models' => 'busy-model,good-model']);
        $answer = json_encode(['answer' => "සෘජුකෝණාස්‍රයේ වර්ගඵලය = දිග × පළල\n--- English ---\nArea = length × breadth", 'sources' => ['S1'], 'followUps' => ['සමචතුරස්‍රයක වර්ගඵලය?'], 'lesson' => 25], JSON_UNESCAPED_UNICODE);
        Http::fake([
            '*busy-model:generateContent' => Http::response(['error' => ['message' => 'overloaded']], 503),
            '*good-model:generateContent' => Http::response(['candidates' => [['content' => ['parts' => [['text' => $answer]]]]]]),
        ]);
        $this->actingAs($this->demo('student'));
        $this->getJson('/api/v1/tutor/status')->assertJsonPath('provider', 'gemini')->assertJsonPath('aiEnabled', true);

        $reply = $this->postJson('/api/v1/tutor/ask', ['message' => 'How do I find the area of a rectangle?', 'language' => 'both'])->assertOk()->json('messages.1');
        $this->assertSame('ai', $reply['mode']);
        $this->assertSame('both', $reply['language']);
        $this->assertStringContainsString('--- English ---', $reply['content']);
        $this->assertSame(25, $reply['sources'][0]['chapter']);
        Http::assertSent(fn ($request) => str_contains($request->url(), 'good-model') && $request->hasHeader('x-goog-api-key', 'test-key')
            && ! str_contains($request->url(), 'test-key') && str_contains($request['contents'][0]['parts'][0]['text'], 'Sinhala and English'));

        // When every model fails, the student still gets the textbook answer.
        config(['learning.gemini_models' => 'busy-model']);
        $fallback = $this->postJson('/api/v1/tutor/ask', ['message' => 'How do I find the area of a rectangle?', 'language' => 'en'])->assertOk()->json('messages.1');
        $this->assertSame('textbook', $fallback['mode']);
    }
}
