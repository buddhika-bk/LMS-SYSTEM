<?php

namespace Tests\Feature;

use App\Domain\Tutor\FmSinhala;
use App\Domain\Tutor\GeminiClient;
use App\Domain\Tutor\LocalSolver;
use App\Domain\Tutor\MathTutor;
use App\Domain\Tutor\SyllabusImporter;
use App\Domain\Tutor\TutorLanguage;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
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
        // A tiny Grade 9 "textbook": front matter, then two chapters, one page per form feed.
        $this->root = storage_path('framework/testing/tutor-'.uniqid());
        File::ensureDirectoryExists("$this->root/grade-9/text");
        file_put_contents("$this->root/grade-9/text/en-p1.txt", implode("\f", [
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
        $summary = (new SyllabusImporter)->import($this->root, [9]);
        $this->assertSame(['chapters' => 2, 'pages' => 3, 'sinhalaPages' => 0], $summary[9]);
        $fractions = DB::table('syllabus_chapters')->where('grade', 9)->where('number', 9)->first();
        $this->assertStringContainsString('add and subtract proper fractions', $fractions->objectives);
        $this->assertSame(112, (int) $fractions->first_page);
        $this->assertSame(113, (int) $fractions->last_page);
        $this->assertNotNull(DB::table('syllabus_chapters')->where('grade', 9)->where('number', 25)->first(), 'A chapter printed with only its number is still found.');
        $this->assertSame(0, DB::table('syllabus_pages')->where('text', 'like', '%Preface%')->count(), 'Front matter is skipped.');
        $this->assertStringContainsString('Grade 9 mathematics', MathTutor::outline(9));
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
        $this->assertSame('11/4', LocalSolver::solve('2 3/4 improper fraction ekak widihata liyanne kohomada?', 'singlish')['answer']);
        $this->assertSame('5/4 (= 1.25)', LocalSolver::solve('3/4 + 1/2', 'en')['answer'], 'Two fractions are not read as a mixed number.');
    }

    public function test_student_asks_in_singlish_and_sinhala_and_conversations_are_saved(): void
    {
        (new SyllabusImporter)->import($this->root, [9]);
        $student = $this->demo('student');
        $this->actingAs($student);
        $this->getJson('/api/v1/tutor/status')->assertOk()->assertJsonPath('aiEnabled', false)->assertJsonPath('provider', null)->assertJsonPath('grades', [9])->assertJsonPath('chapters', 2);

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
        (new SyllabusImporter)->import($this->root, [9]);
        $this->actingAs($this->demo('student'));
        $reply = $this->postJson('/api/v1/tutor/ask', ['message' => 'How do I find the area of a rectangle?'])->assertOk()->json('messages.1');
        $this->assertSame('en', $reply['language']);
        $this->assertSame(25, $reply['sources'][0]['chapter']);
        $this->assertSame(153, $reply['sources'][0]['page']);
        $this->assertStringContainsString('length multiplied by breadth', $reply['content']);
    }

    public function test_gemini_answers_in_sinhala_and_english_and_falls_back_to_the_next_model(): void
    {
        (new SyllabusImporter)->import($this->root, [9]);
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

    /** A Grade 9 "Fractions" lesson (chapter 9) with one approved bank question and a tute. */
    private function fractionsLesson(User $student): int
    {
        $teacher = $this->demo('teacher');
        $topic = DB::table('topics')->insertGetId([
            'institution_id' => $student->institution_id, 'grade' => 9, 'slug' => 'g6-fractions-test', 'title' => 'භාග', 'title_en' => 'Fractions',
            'description' => '', 'chapter' => 'පාඩම 9', 'chapter_number' => 9, 'reading' => '', 'example' => '', 'approved' => true,
        ]);
        DB::table('questions')->insert([
            'institution_id' => $student->institution_id, 'topic_id' => $topic, 'author_id' => $teacher->id, 'type' => 'choice', 'format' => 'mcq', 'marks' => 1, 'status' => 'approved',
            'prompt' => 'භාගයක පහළ සංඛ්‍යාව හඳුන්වන නම කුමක්ද?', 'prompt_en' => 'What is the bottom number of a fraction called?',
            'options' => json_encode(['ලවය', 'හරය'], JSON_UNESCAPED_UNICODE), 'options_en' => json_encode(['numerator', 'denominator']), 'answer' => 'හරය',
            'explanation' => 'භාගයක ඉරට පහළින් ඇති සංඛ්‍යාව හරයයි.', 'explanation_en' => 'The number below the line of a fraction is the denominator.',
        ]);
        DB::table('lesson_worksheets')->insert([
            'institution_id' => $student->institution_id, 'class_id' => null, 'topic_id' => $topic, 'uploaded_by' => $teacher->id, 'title' => 'Fractions tute 1',
            'kind' => 'tute', 'instructions' => 'Adding fractions with the same denominator', 'object_key' => 'x.pdf', 'grade' => 9, 'created_at' => now(),
        ]);

        return $topic;
    }

    public function test_student_chooses_any_grade_and_a_lesson_and_gets_the_question_bank_answer(): void
    {
        (new SyllabusImporter)->import($this->root, [9]);
        $student = $this->demo('student');
        $this->fractionsLesson($student);
        $this->actingAs($student);

        $status = $this->getJson('/api/v1/tutor/status')->assertOk()->json();
        $this->assertContains(9, $status['grades']);
        $this->assertSame('භාග', collect($status['lessons']['9'])->firstWhere('chapter', 9)['titleSi']);
        $this->assertContains('add and subtract proper fractions', collect($status['lessons']['9'])->firstWhere('chapter', 9)['objectives']);

        // Without AI, the lesson's checked bank answer and its explanation come back, cited as a question-bank source.
        $reply = $this->postJson('/api/v1/tutor/ask', ['message' => '2/5 + 1/5 ගණනය කරන්න', 'grade' => 9, 'chapter' => 9])->assertOk()->json();
        $this->assertSame(9, $reply['conversation']['chapter']);
        $answer = $reply['messages'][1];
        $this->assertSame('3/5 (= 0.6)', $answer['finalAnswer'], 'Calculations get the exact working.');
        $this->assertStringContainsString('3/5', $answer['content']);

        $bank = $this->postJson('/api/v1/tutor/ask', ['message' => 'What is the bottom number of a fraction called?', 'grade' => 9, 'chapter' => 9, 'language' => 'en'])->assertOk()->json('messages.1');
        $this->assertSame('denominator', $bank['finalAnswer']);
        $this->assertStringContainsString('below the line', $bank['content']);
        $this->assertSame('question', $bank['sources'][0]['kind']);
        $si = $this->postJson('/api/v1/tutor/ask', ['message' => 'භාගයක පහළ සංඛ්‍යාව හඳුන්වන නම කුමක්ද?', 'grade' => 9, 'chapter' => 9])->assertOk()->json('messages.1');
        $this->assertSame('හරය', $si['finalAnswer']);

        // Any grade can be chosen, not only the student's class grade.
        $this->postJson('/api/v1/tutor/ask', ['message' => 'What is a fraction?', 'grade' => 11])->assertOk()->assertJsonPath('conversation.grade', 11);
        $this->postJson('/api/v1/tutor/ask', ['message' => 'What is a fraction?', 'grade' => 8])->assertUnprocessable();
        $old = DB::table('tutor_conversations')->insertGetId(['institution_id' => $student->institution_id, 'user_id' => $student->id, 'grade' => 6, 'title' => 'Old', 'created_at' => now(), 'updated_at' => now()]);
        $this->postJson('/api/v1/tutor/ask', ['message' => 'What is a fraction?', 'grade' => 9, 'conversationId' => $old])->assertOk();
    }

    public function test_gemini_gets_the_lesson_material_and_a_wrong_final_answer_is_corrected(): void
    {
        (new SyllabusImporter)->import($this->root, [9]);
        $student = $this->demo('student');
        $this->fractionsLesson($student);
        config(['learning.gemini_key' => 'test-key', 'learning.tutor_provider' => 'gemini', 'learning.gemini_models' => 'good-model']);
        $answer = json_encode(['answer' => "Hari, meka lesi!\n1. **Denominators** samana karamu: 3/4 = 3/4, 1/2 = 2/4\n2. Numerators ekathu karamu: 3 + 2 = 5",
            'finalAnswer' => '6/4', 'sources' => ['S1', 'Q1', 'M1'], 'followUps' => ['Dan 1/3 + 1/6 try karamuda?'], 'lesson' => 9]);
        Http::fake(['*' => Http::response(['candidates' => [['content' => ['parts' => [['text' => $answer]]]]]])]);
        $this->actingAs($student);

        $reply = $this->postJson('/api/v1/tutor/ask', ['message' => '3/4 + 1/2 kiyada?', 'grade' => 9, 'chapter' => 9])->assertOk()->json();
        $message = $reply['messages'][1];
        $this->assertSame('singlish', $message['language']);
        $this->assertSame('5/4 (= 1.25)', $message['finalAnswer'], 'The exact result replaces a wrong final answer.');
        $this->assertStringNotContainsString('**', $message['content']);
        $this->assertEqualsCanonicalizing(['page', 'question', 'tute'], collect($message['sources'])->pluck('kind')->all());

        Http::assertSent(function ($request) {
            $prompt = $request['contents'][0]['parts'][0]['text'];
            $system = $request['systemInstruction']['parts'][0]['text'];

            return str_contains($prompt, 'Lesson the student chose: Lesson 9 "Fractions" / "භාග"')
                && str_contains($prompt, '[Q1] භාගයක පහළ') && str_contains($prompt, 'Correct answer: හරය (English: denominator)')
                && str_contains($prompt, '[M1] Tute: Fractions tute 1')
                && str_contains($prompt, 'CHECKED RESULTS') && str_contains($prompt, 'MUST equal 5/4')
                && str_contains($prompt, 'Reply language: Singlish')
                && str_contains($system, 'REPLY LANGUAGE: SINGLISH') && ! str_contains($system, 'REPLY LANGUAGE: SINHALA')
                && str_contains($system, 'fraction = භාග (bhaga)')
                // The system already worked out 5/4, so Gemini only explains: quick thinking.
                && $request['generationConfig']['thinkingConfig']['thinkingLevel'] === 'low'
                && ! isset($request['generationConfig']['temperature']);
        });

        // A short follow-up keeps the language the student was using.
        $next = $this->postJson('/api/v1/tutor/ask', ['message' => 'ok next', 'conversationId' => $reply['conversation']['id']])->assertOk()->json('messages.1');
        $this->assertSame('singlish', $next['language']);
    }

    public function test_an_answer_is_translated_to_sinhala_and_saved(): void
    {
        (new SyllabusImporter)->import($this->root, [9]);
        $student = $this->demo('student');
        $this->actingAs($student);
        // Without AI the answer still comes, but translation explains it needs the AI tutor.
        $reply = $this->postJson('/api/v1/tutor/ask', ['message' => 'How do I find the area of a rectangle?', 'grade' => 9, 'language' => 'en'])->assertOk()->json('messages.1');
        $this->postJson("/api/v1/tutor/messages/{$reply['id']}/translate", ['to' => 'si'])->assertStatus(422);

        config(['learning.gemini_key' => 'test-key', 'learning.tutor_provider' => 'gemini', 'learning.gemini_models' => 'good-model']);
        $translated = json_encode(['answer' => 'සෘජුකෝණාස්‍රයේ වර්ගඵලය = දිග × පළල', 'finalAnswer' => '', 'followUps' => ['සමචතුරස්‍රයක වර්ගඵලය?']], JSON_UNESCAPED_UNICODE);
        Http::fake(['*' => Http::response(['candidates' => [['content' => ['parts' => [['text' => $translated]]]]]])]);

        $result = $this->postJson("/api/v1/tutor/messages/{$reply['id']}/translate", ['to' => 'si'])->assertOk()->json('translation');
        $this->assertSame('සෘජුකෝණාස්‍රයේ වර්ගඵලය = දිග × පළල', $result['answer']);
        $this->assertNull($result['finalAnswer']);
        Http::assertSent(fn ($request) => str_contains($request['systemInstruction']['parts'][0]['text'], 'TARGET: SINHALA')
            && str_contains($request['contents'][0]['parts'][0]['text'], 'length multiplied by breadth'));

        // Saved: asking again doesn't call the AI, and reopening the conversation includes it.
        Http::fake(fn () => throw new \RuntimeException('should not be called'));
        $this->postJson("/api/v1/tutor/messages/{$reply['id']}/translate", ['to' => 'si'])->assertOk();
        $conversation = $this->getJson('/api/v1/tutor/conversations')->json('conversations.0.id');
        $this->assertSame($result['answer'], $this->getJson("/api/v1/tutor/conversations/$conversation")->json('messages.1.translations.si.answer'));

        // Only the owner can translate, and only answers.
        $this->actingAs($this->demo('teacher'))->postJson("/api/v1/tutor/messages/{$reply['id']}/translate", ['to' => 'en'])->assertNotFound();
        $this->actingAs($student)->postJson('/api/v1/tutor/messages/'.($reply['id'] - 1).'/translate', ['to' => 'en'])->assertNotFound();
    }

    public function test_language_detection_handles_more_singlish(): void
    {
        $this->assertSame('singlish', TutorLanguage::detect('meka therenne na'));
        $this->assertSame('singlish', TutorLanguage::detect('2x + 3 = 11 wisadanna'));
        $this->assertSame('singlish', TutorLanguage::detect('area eka hoyanne kohomada'));
        $this->assertSame('en', TutorLanguage::detect('I need one more example'));
        $this->assertSame('si', TutorLanguage::resolve('auto', 'next', 'si'));
        $this->assertSame('en', TutorLanguage::resolve('auto', 'Can you explain how to find the perimeter of a square?', 'singlish'));
        $this->assertTrue(MathTutor::sameValue('x = 4', 'x = 4'));
        $this->assertTrue(MathTutor::sameValue('1 1/4', '5/4 (= 1.25)'));
        $this->assertFalse(MathTutor::sameValue('6/4', '5/4 (= 1.25)'));
        $this->assertSame("Steps 3k thiyenawa.\n1. Guna karanna: 2 × 4 = 8.\n2. Ekathu karanna: 8 + 3 = 11.",
            MathTutor::clean('Steps 3k thiyenawa. 1. Guna karanna: 2 × 4 = 8. 2. Ekathu karanna: 8 + 3 = 11.'));
        $this->assertSame('0.5 + 0.25 = 0.75', MathTutor::clean('0.5 + 0.25 = 0.75'));
    }

    public function test_fm_font_text_from_the_sinhala_textbooks_becomes_unicode(): void
    {
        $cases = [
            'jD;a;' => 'වෘත්ත', 'fldgi' => 'කොටස', 'fYa%Ksh' => 'ශ්‍රේණිය', 'ls%hdldrlu' => 'ක්‍රියාකාරකම', 'md¾;fïka;=j' => 'පාර්තමේන්තුව',
            'fuu mdvu wOHhkh lsÍfuka Tng' => 'මෙම පාඩම අධ්‍යයනය කිරීමෙන් ඔබට', 'uqøKh' => 'මුද්‍රණය', 'ish¨' => 'සියලු',
            'ms<sn`o' => 'පිළිබඳ', 'fndaâ' => 'බෝඩ්', "1'2" => '1.2', '60]la' => '60%ක්', 'ISBN' => 'ISBN', '(a + b)' => '(a + b)',
            '2x + 3 = 11' => '2x + 3 = 11', 'rEmh' => 'රූපය', 'm,;=re' => 'පලතුරු',
        ];
        foreach ($cases as $fm => $unicode) {
            $this->assertSame($unicode, FmSinhala::convert($fm), "FM text \"$fm\"");
        }
        // Text comes from pdftotext -enc Latin1: bytes above 0x7F are the ligatures (Í = රී).
        $this->assertSame('කිරීම', FmSinhala::fromLatin1("ls\xCDu"));
        // English words of the book are kept when they are in the English edition's vocabulary.
        $this->assertSame('Educational Publications', FmSinhala::convert('Educational Publications', ['educational' => true, 'publications' => true]));
    }

    public function test_sinhala_textbook_pages_are_imported_and_used_for_sinhala_questions(): void
    {
        file_put_contents("$this->root/grade-9/text/si-p1.latin1.txt", mb_convert_encoding(implode("\f", [
            "wOHdmk m%ldYk fomd¾;fïka;=j",
            "112\n9 Nd.\nfuu mdvu wOHhkh lsÍfuka Tng\n² Nd. y÷kd .ekSug\n9'1 Nd.\nNd.hl by< ixLHdj ,jh o my< ixLHdj yrh o fõ'",
        ]), 'ISO-8859-1', 'UTF-8'));
        $summary = (new SyllabusImporter)->import($this->root, [9]);
        $this->assertSame(1, $summary[9]['sinhalaPages']);
        $page = DB::table('syllabus_pages')->where('part', 'si-p1')->sole();
        $this->assertSame(9, (int) $page->chapter_number);
        $this->assertSame(112, (int) $page->page);
        $this->assertStringContainsString('භාගයක ඉහළ සංඛ්‍යාව ලවය ද පහළ සංඛ්‍යාව හරය ද වේ.', $page->text);

        $this->actingAs($this->demo('student'));
        $reply = $this->postJson('/api/v1/tutor/ask', ['message' => 'භාගයක ලවය කියන්නේ මොකක්ද?', 'grade' => 9])->assertOk()->json('messages.1');
        $this->assertContains('si', collect($reply['sources'])->pluck('medium')->all());
        $this->assertStringContainsString('ලවය', $reply['content']);
    }

    public function test_quadratics_are_not_taken_for_linear_equations(): void
    {
        $this->assertNull(LocalSolver::solve('x² - 5x + 6 = 0 විසඳන්න', 'si'));
        $this->assertNull(LocalSolver::solve('solve x^2 + 5x + 6 = 0', 'en'));
        $this->assertNull(LocalSolver::solve('2x + 3x + 5 = 20', 'en'));
        $this->assertSame('x = 4', LocalSolver::solve('Solve 2x + 3 = 11.', 'en')['answer']);
        $this->assertSame('x = 4', LocalSolver::solve('if 2x+3=11 find x', 'en')['answer']);
        $this->assertSame('x = 5', LocalSolver::solve('3x + 7 = 22 විසඳන්න', 'si')['answer']);
    }

    public function test_answers_stream_and_google_search_is_used_when_the_textbook_has_no_answer(): void
    {
        // No textbook imported and no bank question: the tutor may search the web.
        config(['learning.gemini_key' => 'test-key', 'learning.tutor_provider' => 'gemini', 'learning.gemini_models' => 'good-model']);
        $json = json_encode(['answer' => "Pythagoras: a² + b² = c²\nExample: 3, 4, 5", 'finalAnswer' => '', 'sources' => [], 'followUps' => ['Try 6, 8?'], 'lesson' => 0]);
        [$first, $second] = [mb_substr($json, 0, 30), mb_substr($json, 30)];
        $chunk = fn (string $text, array $extra = []) => 'data: '.json_encode(['candidates' => [['content' => ['parts' => [['text' => $text]]]] + $extra]])."\n\n";
        Http::fake(['*good-model:streamGenerateContent*' => Http::response($chunk($first).$chunk($second, ['finishReason' => 'STOP',
            'groundingMetadata' => ['groundingChunks' => [['web' => ['uri' => 'https://example.org/pythagoras', 'title' => 'example.org']]]]]), 200,
            ['Content-Type' => 'text/event-stream'])]);
        $this->actingAs($this->demo('student'));

        $response = $this->post('/api/v1/tutor/ask/stream', ['message' => 'Who discovered the Pythagoras theorem?', 'grade' => 11, 'language' => 'en'],
            ['Accept' => 'application/json'])->assertOk();
        $this->assertStringContainsString('text/event-stream', $response->headers->get('Content-Type'));
        $body = $response->streamedContent();
        $this->assertStringContainsString('event: delta', $body);
        preg_match('/event: done\ndata: (.+)\n/', $body, $done);
        $message = json_decode($done[1], true)['messages'][1];
        $this->assertSame("Pythagoras: a² + b² = c²\nExample: 3, 4, 5", $message['content']);
        // Equal, not identical: MySQL stores JSON object keys in its own order.
        $this->assertEquals(['kind' => 'web', 'url' => 'https://example.org/pythagoras'],
            collect($message['sources'])->firstWhere('kind', 'web') ? array_intersect_key(collect($message['sources'])->firstWhere('kind', 'web'), ['kind' => 1, 'url' => 1]) : null);
        Http::assertSent(fn ($request) => isset($request['tools'][0]['google_search']) && str_contains($request['contents'][0]['parts'][0]['text'], 'WEB SEARCH'));

        // A bad request is an ordinary validation error, not a stream.
        $this->postJson('/api/v1/tutor/ask/stream', ['message' => ''])->assertUnprocessable();
    }

    public function test_a_model_that_rejects_a_thinking_level_is_retried_at_low(): void
    {
        config(['learning.gemini_key' => 'test-key', 'learning.gemini_models' => 'picky-model']);
        Http::fake(['*picky-model:generateContent' => Http::sequence()
            ->push(['error' => ['message' => 'Thinking level MINIMAL is not supported for this model.']], 400)
            ->push(['candidates' => [['content' => ['parts' => [['text' => '{"ok":true}']]]]]])]);
        $result = (new GeminiClient)->generate('system', [['role' => 'user', 'text' => 'hi']], ['type' => 'OBJECT'], 100, 'minimal');
        $this->assertSame('{"ok":true}', $result['text']);
        Http::assertSent(fn ($request) => $request['generationConfig']['thinkingConfig']['thinkingLevel'] === 'low');
    }

    public function test_answers_come_as_teacher_style_steps(): void
    {
        config(['learning.gemini_key' => 'test-key', 'learning.tutor_provider' => 'gemini', 'learning.gemini_models' => 'good-model']);
        $answer = json_encode(['answer' => 'BODMAS පිළිවෙළට සුළු කරමු.', 'steps' => [
            ['title' => '1. වරහන්', 'work' => '10 + 3 × 3² − 4', 'note' => '6 ÷ 2 = 3'],
            ['title' => 'දර්ශක', 'work' => '10 + 3 × 9 − 4', 'note' => '3² = 9'],
            ['title' => '**ගුණ කිරීම**', 'work' => '10 + 27 − 4', 'note' => '3 × 9 = 27'],
            ['title' => '', 'work' => '', 'note' => ''],
        ], 'check' => '10 + 27 − 4 = 33 ✔', 'finalAnswer' => '33', 'tryThis' => '8 + (12 ÷ 4) × 2² = ?', 'sources' => [], 'followUps' => [], 'lesson' => 0],
            JSON_UNESCAPED_UNICODE);
        Http::fake(['*' => Http::response(['candidates' => [['content' => ['parts' => [['text' => $answer]]]]]])]);
        $this->actingAs($this->demo('student'));

        $message = $this->postJson('/api/v1/tutor/ask', ['message' => '10 + (6 ÷ 2) × 3² - 4 සුළු කරන්න', 'grade' => 11])->assertOk()->json('messages.1');
        $this->assertSame('BODMAS පිළිවෙළට සුළු කරමු.', $message['intro']);
        $this->assertSame(['වරහන්', 'දර්ශක', 'ගුණ කිරීම'], array_column($message['steps'], 'title'), 'Numbers, Markdown and empty steps are removed.');
        $this->assertSame('10 + 3 × 9 − 4', $message['steps'][1]['work']);
        $this->assertSame('10 + 27 − 4 = 33 ✔', $message['check']);
        $this->assertSame('8 + (12 ÷ 4) × 2² = ?', $message['tryThis']);
        // The plain-text version (history, translation) has every step too.
        $this->assertStringContainsString("2. දර්ශක\n   10 + 3 × 9 − 4\n   3² = 9", $message['content']);
        $this->assertStringContainsString('පරීක්ෂා කිරීම: 10 + 27 − 4 = 33 ✔', $message['content']);

        // While streaming, the intro and the finished steps are passed on.
        $partial = MathTutor::partialReply('{"answer": "BODMAS", "steps": [{"title": "Brackets", "work": "10 + 3", "note": "6 ÷ 2 = 3"}, {"title": "Ind');
        $this->assertSame(['intro' => 'BODMAS', 'steps' => [['title' => 'Brackets', 'work' => '10 + 3', 'note' => '6 ÷ 2 = 3']]], $partial);
        $this->assertNull(MathTutor::partialReply('{"ans'));
    }

    public function test_without_ai_an_exact_result_is_shown_as_steps(): void
    {
        $this->actingAs($this->demo('student'));
        $message = $this->postJson('/api/v1/tutor/ask', ['message' => '3x + 7 = 22 විසඳන්න', 'grade' => 10])->assertOk()->json('messages.1');
        $this->assertSame('x = 5', $message['finalAnswer']);
        $this->assertGreaterThanOrEqual(3, count($message['steps']));
        $this->assertContains('3x = 22 − 7 = 15', array_column($message['steps'], 'work'));
        $this->assertNotNull($message['check']);
    }

    public function test_a_photo_of_a_problem_is_read_solved_and_kept_privately(): void
    {
        Storage::fake('local');
        config(['learning.gemini_key' => 'test-key', 'learning.tutor_provider' => 'gemini', 'learning.gemini_models' => 'good-model']);
        $answer = json_encode(['answer' => 'Solve the equation in your photo.', 'steps' => [['title' => 'Subtract 3', 'work' => '2x = 8', 'note' => '11 − 3 = 8'],
            ['title' => 'Divide by 2', 'work' => 'x = 4', 'note' => '8 ÷ 2 = 4']], 'check' => '2 × 4 + 3 = 11 ✔', 'finalAnswer' => 'x = 4',
            'tryThis' => '3x + 1 = 10', 'sources' => [], 'followUps' => [], 'lesson' => 0]);
        Http::fake(['*good-model:generateContent' => Http::sequence()
            ->push(['candidates' => [['content' => ['parts' => [['text' => '{"text": "Solve: 2x + 3 = 11"}']]]]]])
            ->push(['candidates' => [['content' => ['parts' => [['text' => $answer]]]]]])]);
        $student = $this->demo('student');
        $this->actingAs($student);

        $reply = $this->post('/api/v1/tutor/ask', ['message' => '', 'grade' => 11, 'language' => 'en', 'files' => [self::png('homework.png')]],
            ['Accept' => 'application/json'])->assertOk()->json();
        [$question, $message] = $reply['messages'];
        $this->assertSame('Please solve the problem in the attached file, step by step.', $question['content']);
        $this->assertSame('homework.png', $question['attachments'][0]['name']);
        $this->assertSame('x = 4', $message['finalAnswer']);
        // The image went to Gemini, and the text read from it found the exact result.
        Http::assertSent(fn ($request) => isset($request['contents'][0]['parts'][0]['inlineData']) && str_contains(json_encode($request->data()), 'MUST equal x = 4')
            && str_contains($request['contents'][0]['parts'][1]['text'], 'UPLOADED FILES'));

        // Only its owner can open the file; deleting the conversation deletes it.
        $this->get($question['attachments'][0]['url'])->assertOk()->assertHeader('Content-Type', 'image/png');
        $this->actingAs($this->demo('teacher'))->get($question['attachments'][0]['url'])->assertNotFound();
        $this->assertCount(1, Storage::disk('local')->allFiles('tutor-attachments'));
        $this->actingAs($student)->deleteJson('/api/v1/tutor/conversations/'.$reply['conversation']['id'])->assertOk();
        $this->assertCount(0, Storage::disk('local')->allFiles('tutor-attachments'));

        // Only images and PDFs, at most three.
        $this->post('/api/v1/tutor/ask', ['files' => [UploadedFile::fake()->create('notes.exe', 10, 'application/x-msdownload')]], ['Accept' => 'application/json'])
            ->assertUnprocessable();
        $this->post('/api/v1/tutor/ask', ['message' => 'hi', 'files' => array_map(fn ($i) => self::png("a$i.png"), range(1, 4))], ['Accept' => 'application/json'])
            ->assertUnprocessable();
    }

    /** A real (tiny) PNG, so the upload is recognised as image/png without the GD extension. */
    private static function png(string $name): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($name, base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg=='));
    }
}
