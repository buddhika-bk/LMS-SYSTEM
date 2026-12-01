<?php

namespace App\Domain\Tutor;

/** Which language a student wrote in: Sinhala script, English, or Singlish (Sinhala in English letters). */
final class TutorLanguage
{
    public const SINHALA = 'si';

    public const ENGLISH = 'en';

    public const SINGLISH = 'singlish';

    /** Explanation in Sinhala, then the same in English. */
    public const BOTH = 'both';

    /** Everyday Singlish words that rarely appear in English sentences. */
    private const SINGLISH_WORDS = [
        'kohomada', 'kohomda', 'mokakda', 'mokadda', 'monawada', 'karanne', 'karana', 'karanna', 'kiyanne', 'kiyala',
        'kiyanna', 'denna', 'dennako', 'puluwanda', 'puluwan', 'thiyenne', 'thiyena', 'thiyenawa', 'eka', 'ekak', 'eke',
        'ekata', 'ganna', 'gannda', 'hoyanne', 'hoyanna', 'mata', 'mama', 'oya', 'oyage', 'nisa', 'saha', 'neda',
        'nadda', 'wage', 'wenne', 'wenna', 'kiyada', 'kiyak', 'kochchara', 'harida', 'waradi', 'wenas', 'kiyalada',
        'karannada', 'ganan', 'gananaya', 'ganitha', 'ganithaya', 'pahadili', 'paadama', 'padama', 'udaharana',
        'aththa', 'nemei', 'nathnam', 'naththam', 'ithin', 'hari', 'machan', 'aiyo', 'deka', 'thuna', 'hatara', 'paha',
        'hadanne', 'hadanna', 'wisadanne', 'wisadanna', 'wisaduma', 'uththaraya', 'uttaraya', 'prashnaya', 'prasnaya', 'kiyanawa',
        'balanna', 'balamu', 'karamu', 'hoyamu', 'oni', 'kalin', 'passe', 'ehenam', 'ethakota', 'kiyannako',
        'denawa', 'gannawa', 'ganne', 'karanawa', 'wenawa', 'thiyanawa', 'kiyana', 'monada', 'mokada', 'kohoma', 'tikak',
    ];

    public static function detect(string $text): string
    {
        if (preg_match('/[\x{0D80}-\x{0DFF}]/u', $text)) {
            return self::SINHALA;
        }
        $words = preg_split('/[^a-z]+/', mb_strtolower($text), -1, PREG_SPLIT_NO_EMPTY);
        $singlish = count(array_intersect($words, self::SINGLISH_WORDS));
        $glossary = 0;
        foreach (MathGlossary::TERMS as [, , $forms]) {
            foreach ($forms as $form) {
                if (! str_contains($form, ' ') && in_array($form, $words, true)) {
                    $glossary++;
                }
            }
        }

        return ($singlish >= 1 && $singlish + $glossary >= 2) || $singlish >= 2 ? self::SINGLISH : self::ENGLISH;
    }

    /** Resolve the reply language: an explicit choice wins, otherwise mirror the question. */
    public static function resolve(?string $choice, string $question): string
    {
        return in_array($choice, [self::SINHALA, self::ENGLISH, self::SINGLISH, self::BOTH], true) ? $choice : self::detect($question);
    }
}
