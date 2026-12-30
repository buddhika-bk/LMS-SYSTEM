<?php

namespace App\Domain;

use Illuminate\Http\File;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use RuntimeException;

/** The on-screen questions of a tute: publishing a prepared tute, showing an exercise and marking its answers. */
final class TuteQuestions
{
    /**
     * Publish a prepared tute from a folder with tute.json, si.pdf and en.pdf for every class of its grade. Running it
     * again updates the same tute; its questions are only replaced while no student has answered them.
     *
     * @return array{id: int, questions: int, kept: bool}
     */
    public static function publish(string $directory, int $institutionId, int $teacherId): array
    {
        $data = json_decode((string) @file_get_contents("$directory/tute.json"), true) ?: throw new RuntimeException("Cannot read $directory/tute.json.");
        DB::table('users')->where(['id' => $teacherId, 'institution_id' => $institutionId, 'role' => 'teacher'])->first()
            ?? throw new RuntimeException('The teacher must be a teacher in this institution.');
        $topic = DB::table('topics')->where(['institution_id' => $institutionId, 'slug' => $data['topic'], 'grade' => $data['grade'], 'approved' => true])->value('id')
            ?? throw new RuntimeException("Lesson {$data['topic']} is missing. Run game:import-curriculum {$data['grade']} first.");
        $rows = [];
        foreach ($data['exercises'] as $e => $exercise) {
            foreach ($exercise['questions'] as $q => $item) {
                $where = 'Exercise '.($e + 1).' question '.($q + 1);
                $choice = $item['type'] === 'choice';
                $answer = (string) $item['answer'];
                if ($choice && (count($item['options']) < 2 || count($item['options']) !== count($item['optionsEn']) || ! isset($item['options'][(int) $answer]))) {
                    throw new RuntimeException("$where: the options are not valid.");
                }
                if (! $choice && self::correct($item['type'], $answer, $answer) !== true) {
                    throw new RuntimeException("$where: the answer is not valid.");
                }
                $rows[] = [
                    'exercise_number' => $e + 1, 'position' => $q + 1, 'type' => $item['type'], 'prompt' => $item['prompt'], 'prompt_en' => $item['promptEn'],
                    'options' => $choice ? json_encode($item['options'], JSON_UNESCAPED_UNICODE) : null,
                    'options_en' => $choice ? json_encode($item['optionsEn'], JSON_UNESCAPED_UNICODE) : null,
                    'answer' => $answer, 'explanation' => $item['explanation'], 'explanation_en' => $item['explanationEn'], 'figure' => $item['figure'] ?? null,
                ];
            }
        }
        $keys = [];
        foreach (['si', 'en'] as $language) {
            $keys[$language] = PrivateUploads::disk()->putFile("lesson-worksheets/$institutionId", new File("$directory/$language.pdf"))
                ?: throw new RuntimeException('Could not store the PDF.');
        }
        $stale = [];
        try {
            $result = DB::transaction(function () use ($data, $institutionId, $teacherId, $topic, $rows, $keys, &$stale) {
                $sheet = DB::table('lesson_worksheets')->where(['institution_id' => $institutionId, 'import_key' => $data['key']])->lockForUpdate()->first();
                $values = [
                    'topic_id' => $topic, 'grade' => $data['grade'], 'kind' => 'tute', 'title' => $data['title'], 'title_en' => $data['titleEn'],
                    'instructions' => $data['instructions'], 'instructions_en' => $data['instructionsEn'],
                    'object_key' => $keys['si'], 'object_key_en' => $keys['en'], 'exercise_count' => count($data['exercises']),
                ];
                if ($sheet) {
                    DB::table('lesson_worksheets')->where('id', $sheet->id)->update([...$values, 'updated_at' => now()]);
                    $stale = array_filter([$sheet->object_key, $sheet->object_key_en]);
                    $id = (int) $sheet->id;
                } else {
                    $id = DB::table('lesson_worksheets')->insertGetId([...$values, 'institution_id' => $institutionId, 'uploaded_by' => $teacherId,
                        'import_key' => $data['key'], 'created_at' => now()]);
                }
                $kept = DB::table('tute_answers')->whereIn('question_id', DB::table('tute_questions')->where('worksheet_id', $id)->select('id'))->exists();
                if (! $kept) {
                    DB::table('tute_questions')->where('worksheet_id', $id)->delete();
                    DB::table('tute_questions')->insert(array_map(fn ($row) => ['worksheet_id' => $id, ...$row], $rows));
                }
                DB::table('audit_logs')->insert(['institution_id' => $institutionId, 'actor_id' => $teacherId, 'action' => 'worksheet.published',
                    'resource' => 'worksheet:'.$id, 'created_at' => now()]);

                return ['id' => $id, 'questions' => count($rows), 'kept' => $kept];
            });
        } catch (\Throwable $error) {
            PrivateUploads::disk()->delete(array_values($keys));
            throw $error;
        }
        PrivateUploads::disk()->delete($stale);

        return $result;
    }

    /** @return Collection<int, Collection<int, object>> questions by exercise number */
    public static function forTute(int $tuteId): Collection
    {
        return DB::table('tute_questions')->where('worksheet_id', $tuteId)->orderBy('exercise_number')->orderBy('position')->get()->groupBy('exercise_number');
    }

    /**
     * Mark one exercise and store the answers. Every question needs an answer. The first submission is final, because the
     * correct answers are shown right after it.
     *
     * @param  array<int|string, mixed>  $answers  by question id; a choice is answered with its option number (0 = first)
     */
    public static function submit(int $tuteId, int $number, int $studentId, array $answers): void
    {
        $questions = self::forTute($tuteId)->get($number) ?? abort(404);
        $rows = [];
        foreach ($questions as $question) {
            $answer = trim((string) (is_scalar($answers[$question->id] ?? null) ? $answers[$question->id] : ''));
            $valid = $question->type === 'choice' ? ctype_digit($answer) && isset(json_decode($question->options, true)[(int) $answer]) : $answer !== '' && mb_strlen($answer) <= 60;
            if (! $valid) {
                throw ValidationException::withMessages(["answers.$question->id" => ["Answer question $question->position."]]);
            }
            $rows[] = ['question_id' => $question->id, 'student_id' => $studentId, 'answer' => $answer,
                'correct' => self::correct($question->type, $question->answer, $answer) === true, 'created_at' => now()];
        }
        DB::transaction(function () use ($tuteId, $number, $studentId, $rows) {
            DB::table('lesson_worksheets')->where('id', $tuteId)->lockForUpdate()->first(); // one submission at a time
            $done = DB::table('tute_exercise_submissions')->where(['worksheet_id' => $tuteId, 'student_id' => $studentId, 'exercise_number' => $number]);
            if ($done->exists()) {
                return; // sent twice (double click or a second tab): the first one counts
            }
            DB::table('tute_answers')->insert($rows);
            $done->insert(['worksheet_id' => $tuteId, 'student_id' => $studentId, 'exercise_number' => $number, 'created_at' => now(), 'updated_at' => now(),
                'score' => count(array_filter($rows, fn ($row) => $row['correct'])), 'total' => count($rows)]);
        }, 3);
    }

    /** A question for the browser; the correct answer is included only with the student's marked answer. */
    public static function present(object $question, ?object $answer): array
    {
        return [
            'id' => (int) $question->id, 'number' => (int) $question->position, 'type' => $question->type,
            'prompt' => $question->prompt, 'promptEn' => $question->prompt_en,
            'options' => json_decode($question->options ?? '[]', true), 'optionsEn' => json_decode($question->options_en ?? '[]', true),
            'figure' => $question->figure,
            'result' => $answer ? [
                'answer' => $answer->answer, 'correct' => (bool) $answer->correct, 'correctAnswer' => $question->answer,
                'explanation' => $question->explanation, 'explanationEn' => $question->explanation_en,
            ] : null,
        ];
    }

    private static function correct(string $type, string $expected, string $answer): bool
    {
        if ($type === 'number') {
            // Students write thousands as 7 452, 7452 or 7,452.
            $plain = preg_replace('/\s+/u', '', $answer);
            $plain = preg_match('/^[+\-−]?\d{1,3}(,\d{3})+(\.\d+)?$/u', $plain) ? str_replace(',', '', $plain) : $plain;

            return AnswerMarker::evaluate(['type' => 'number', 'answer' => $expected], $plain) === true;
        }
        $clean = fn (string $value) => strtr(mb_strtolower(preg_replace('/\s+/u', '', $value)), ['−' => '-', '.' => ':']);

        return $type === 'choice' ? $answer === $expected : $clean($answer) === $clean($expected);
    }
}
