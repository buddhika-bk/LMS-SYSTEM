<?php

namespace App\Domain;

use Brick\Math\BigRational;
use Brick\Math\Exception\MathException;

/**
 * Server-side marking shared by assignments and Game Mode quizzes.
 * Returns true/false for auto-markable answers, or null when a teacher must review.
 */
final class AnswerMarker
{
    /** @param array{type: string, answer: string} $question */
    public static function evaluate(array $question, string $answer): ?bool
    {
        if ($question['type'] === 'choice') {
            return $answer === $question['answer'];
        }
        if ($question['type'] !== 'number') {
            return null;
        }
        $normalize = fn (string $value) => preg_replace('/\s+/u', '', strtr($value, ['−' => '-', '⁄' => '/', '÷' => '/']));
        $student = $normalize($answer);
        $expected = $normalize($question['answer']);
        $number = '/^[+-]?(?:\d+(?:\.\d+)?|\.\d+|\d+\/\d+)$/D';
        if (strlen($student) > 80 || strlen($expected) > 80 ||
            ! preg_match($number, $student) || ! preg_match($number, $expected)) {
            return null;
        }
        try {
            return BigRational::of($expected)->isEqualTo(BigRational::of($student));
        } catch (MathException) {
            return null;
        }
    }
}
