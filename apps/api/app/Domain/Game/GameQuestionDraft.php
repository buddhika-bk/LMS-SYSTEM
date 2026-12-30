<?php

namespace App\Domain\Game;

use App\Domain\AnswerMarker;
use Illuminate\Validation\ValidationException;

/**
 * Validates one bilingual game question and turns it into `questions` columns.
 * Shared by the teacher authoring screen and the curriculum import so both enforce the same rules.
 *
 * Formats, all marked instantly by the server (Phase 0 decision D5):
 * - mcq: four options in Sinhala and English, one correct (index 0–3)
 * - true_false: fixed True/False options, one correct (0 = true, 1 = false)
 * - numeric: a typed answer such as 12, 0.75 or 3/4, marked with AnswerMarker number equivalence
 *
 * A choice answer is stored as the Sinhala option text (unchanged marking); the English option at the
 * same index is its translation, so students can read either language and submit the same value.
 */
final class GameQuestionDraft
{
    public const FORMATS = ['mcq', 'true_false', 'numeric'];

    public const TRUE_FALSE_SI = ['සත්‍යයි', 'අසත්‍යයි'];

    public const TRUE_FALSE_EN = ['True', 'False'];

    /**
     * @param  array{format?: string, prompt?: string, promptEn?: string, options?: array, optionsEn?: array, correct?: int|string|null,
     *               answer?: string|null, explanation?: string|null, explanationEn?: string|null, difficulty?: int|null, learningOutcome?: string|null}  $input
     * @return array<string, mixed> columns for the questions table (without ids, author or status)
     */
    public static function columns(array $input): array
    {
        $errors = [];
        $format = (string) ($input['format'] ?? '');
        $prompt = trim((string) ($input['prompt'] ?? ''));
        $promptEn = trim((string) ($input['promptEn'] ?? ''));
        if (! in_array($format, self::FORMATS, true)) {
            $errors['format'][] = 'Choose multiple choice, true/false or numeric answer.';
        }
        if ($prompt === '' || mb_strlen($prompt) > 1800) {
            $errors['prompt'][] = 'Enter the question in Sinhala (up to 1800 characters).';
        }
        if ($promptEn === '' || mb_strlen($promptEn) > 1800) {
            $errors['promptEn'][] = 'Enter the question in English (up to 1800 characters).';
        }

        $options = $optionsEn = [];
        $answer = '';
        if ($format === 'mcq') {
            $options = self::clean($input['options'] ?? []);
            $optionsEn = self::clean($input['optionsEn'] ?? []);
            foreach (['options' => $options, 'optionsEn' => $optionsEn] as $field => $list) {
                if (count($list) !== 4 || in_array('', $list, true) || max(array_map('mb_strlen', $list ?: [''])) > 300) {
                    $errors[$field][] = 'Enter all four answer options A–D (up to 300 characters each).';
                } elseif (count(array_unique($list)) !== 4) {
                    $errors[$field][] = 'The four answer options must all be different.';
                }
            }
            $correct = self::index($input['correct'] ?? null, 4);
            if ($correct === null) {
                $errors['correct'][] = 'Select the correct answer.';
            } elseif (count($options) === 4) {
                $answer = $options[$correct];
            }
        } elseif ($format === 'true_false') {
            $options = self::TRUE_FALSE_SI;
            $optionsEn = self::TRUE_FALSE_EN;
            $correct = self::index($input['correct'] ?? null, 2);
            $correct === null ? $errors['correct'][] = 'Select True or False as the correct answer.' : $answer = $options[$correct];
        } elseif ($format === 'numeric') {
            $answer = trim((string) ($input['answer'] ?? ''));
            if ($answer === '' || mb_strlen($answer) > 60 || AnswerMarker::evaluate(['type' => 'number', 'answer' => $answer], $answer) !== true) {
                $errors['answer'][] = 'Enter the correct answer as a number, decimal or fraction (for example 12, 0.75 or 3/4).';
            }
        }

        $difficulty = $input['difficulty'] ?? null;
        if ($difficulty !== null && $difficulty !== '' && ! in_array((int) $difficulty, [1, 2, 3], true)) {
            $errors['difficulty'][] = 'Difficulty must be 1 (easy), 2 (medium) or 3 (hard).';
        }
        foreach (['explanation', 'explanationEn'] as $field) {
            if (mb_strlen((string) ($input[$field] ?? '')) > 2500) {
                $errors[$field][] = 'Keep the explanation under 2500 characters.';
            }
        }
        if (mb_strlen((string) ($input['learningOutcome'] ?? '')) > 255) {
            $errors['learningOutcome'][] = 'Keep the learning outcome under 255 characters.';
        }
        if ($errors) {
            throw ValidationException::withMessages($errors);
        }

        $blank = fn ($value) => ($value = trim((string) $value)) === '' ? null : $value;

        return [
            'format' => $format,
            'type' => $format === 'numeric' ? 'number' : 'choice',
            'prompt' => $prompt,
            'prompt_en' => $promptEn,
            'options' => json_encode($options, JSON_UNESCAPED_UNICODE),
            'options_en' => json_encode($optionsEn, JSON_UNESCAPED_UNICODE),
            'answer' => $answer,
            'explanation' => $blank($input['explanation'] ?? null),
            'explanation_en' => $blank($input['explanationEn'] ?? null),
            'difficulty' => $difficulty === null || $difficulty === '' ? null : (int) $difficulty,
            'learning_outcome' => $blank($input['learningOutcome'] ?? null),
            'marks' => 1,
        ];
    }

    /** Teacher-facing view of a stored question, including the answer key (never sent to students). */
    public static function present(object $question): array
    {
        $options = json_decode($question->options ?? '[]', true) ?: [];
        $format = $question->format ?? ($question->type === 'number' ? 'numeric' : 'mcq');
        $correct = array_search($question->answer, $options, true);

        return [
            'id' => (int) $question->id,
            'topicId' => (int) $question->topic_id,
            'format' => $format,
            'type' => $question->type,
            'prompt' => $question->prompt,
            'promptEn' => $question->prompt_en,
            'options' => $options,
            'optionsEn' => json_decode($question->options_en ?? '[]', true) ?: [],
            'correct' => $correct === false ? null : $correct,
            'answer' => $question->answer,
            'explanation' => $question->explanation,
            'explanationEn' => $question->explanation_en,
            'difficulty' => $question->difficulty !== null ? (int) $question->difficulty : null,
            'learningOutcome' => $question->learning_outcome,
            'status' => $question->status,
        ];
    }

    /** @return list<string> */
    private static function clean(mixed $list): array
    {
        return is_array($list) ? array_map(fn ($item) => trim((string) $item), array_values($list)) : [];
    }

    private static function index(mixed $value, int $count): ?int
    {
        if ($value === null || $value === '' || ! is_numeric($value)) {
            return null;
        }
        $index = (int) $value;

        return $index >= 0 && $index < $count ? $index : null;
    }
}
