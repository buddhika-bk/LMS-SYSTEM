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

    /** Everyday Singlish words (and common spellings) that rarely appear in English sentences. */
    private const SINGLISH_WORDS = [
        'kohomada', 'kohomda', 'kohomd', 'mokakda', 'mokadda', 'mokda', 'monawada', 'monwada', 'karanne', 'karana', 'karanna', 'kranna',
        'kiyanne', 'kiyala', 'kiyla', 'kiyanna', 'denna', 'dennako', 'dennko', 'puluwanda', 'puluwan', 'puluwand', 'thiyenne', 'thiyena',
        'thiyenawa', 'tiyenne', 'tiyena', 'tiyenawa', 'eka', 'ekak', 'eke', 'ekata', 'ekath', 'ekka', 'ganna', 'gannda', 'hoyanne', 'hoyanna',
        'mata', 'mama', 'oya', 'oyage', 'oyata', 'nisa', 'saha', 'neda', 'nadda', 'wage', 'wenne', 'wenna', 'kiyada', 'kiyak', 'kochchara',
        'kochchra', 'harida', 'hariyata', 'waradi', 'waradida', 'wenas', 'kiyalada', 'karannada', 'ganan', 'gananaya', 'ganitha', 'ganithaya',
        'pahadili', 'pahadiliwa', 'paadama', 'padama', 'padame', 'udaharana', 'udaharanayak', 'aththa', 'nemei', 'nathnam', 'naththam', 'ithin',
        'hari', 'machan', 'aiyo', 'deka', 'thuna', 'hatara', 'paha', 'hadanne', 'hadanna', 'wisadanne', 'wisadanna', 'wisaduma', 'visadanna',
        'uththaraya', 'uttaraya', 'uththare', 'prashnaya', 'prasnaya', 'prashnayak', 'kiyanawa', 'balanna', 'balamu', 'karamu', 'hoyamu', 'oni',
        'one', 'kalin', 'passe', 'ehenam', 'ethakota', 'kiyannako', 'denawa', 'gannawa', 'ganne', 'karanawa', 'wenawa', 'thiyanawa', 'kiyana',
        'monada', 'mokada', 'kohoma', 'tikak', 'thawa', 'tawa', 'ayeth', 'aye', 'therenne', 'therune', 'therenawa', 'teruna', 'therenna',
        'theruma', 'baha', 'bari', 'puluwanne', 'igena', 'igenaganna', 'kiyadenna', 'kiyala', 'wenna', 'liyanna', 'liyamu', 'gamu', 'api',
        'meka', 'mekata', 'meke', 'ara', 'arake', 'dan', 'mulinma', 'issella', 'ekathu', 'adu', 'guna', 'bedanna', 'samana', 'nadda', 'ne',
    ];

    /** English words that a Singlish list entry also spells (so "one" alone is not Singlish). */
    private const AMBIGUOUS = ['one', 'ne', 'ara', 'dan', 'adu', 'api', 'saha', 'hari'];

    public static function detect(string $text): string
    {
        if (preg_match('/[\x{0D80}-\x{0DFF}]/u', $text)) {
            return self::SINHALA;
        }
        $words = preg_split('/[^a-z]+/', mb_strtolower($text), -1, PREG_SPLIT_NO_EMPTY);
        $hits = array_values(array_intersect($words, self::SINGLISH_WORDS));
        $strong = count(array_diff($hits, self::AMBIGUOUS));
        $singlish = count($hits);
        $glossary = 0;
        foreach (MathGlossary::TERMS as [, , $forms]) {
            foreach ($forms as $form) {
                if (! str_contains($form, ' ') && in_array($form, $words, true)) {
                    $glossary++;
                }
            }
        }

        return ($strong >= 1 && $singlish + $glossary >= 2) || $strong >= 2 || ($strong >= 1 && count($words) <= 3) ? self::SINGLISH : self::ENGLISH;
    }

    /**
     * Resolve the reply language: an explicit choice wins, otherwise mirror the question. A short follow-up with no
     * clear language of its own ("ok next", "2x + 5 = 9") keeps the language the student was already using.
     */
    public static function resolve(?string $choice, string $question, ?string $previous = null): string
    {
        if (in_array($choice, [self::SINHALA, self::ENGLISH, self::SINGLISH, self::BOTH], true)) {
            return $choice;
        }
        $detected = self::detect($question);
        if ($detected === self::ENGLISH && in_array($previous, [self::SINHALA, self::SINGLISH, self::BOTH], true)) {
            $words = preg_split('/[^a-z]+/', mb_strtolower($question), -1, PREG_SPLIT_NO_EMPTY);
            if (count(array_filter($words, fn ($w) => mb_strlen($w) > 1)) <= 4) {
                return $previous;
            }
        }

        return $detected;
    }
}
