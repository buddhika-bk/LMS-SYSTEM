<?php

namespace App\Domain\Tutor;

/**
 * Converts text in the legacy "FM" Sinhala fonts (FMAbhaya, FMSamantha, FMBindumathi …, all on the Wijesekara
 * layout) to Unicode Sinhala. The Sinhala-medium national textbooks are typeset in these fonts, so the text in
 * their PDFs is ASCII/Latin-1 letters that only look Sinhala on screen ("jD;a;" is වෘත්ත).
 *
 * Input: the PDF text extracted with `pdftotext -enc Latin1`, read as Latin-1 (see fromLatin1()). The books also
 * contain English words, maths (2x + 3 = 11, AB, XYZ) and numbers set in Times; those tokens are left as they are.
 *
 * The glyph table was built from the fonts embedded in the textbooks and checked against words of known
 * spelling (lesson names, glossary terms).
 */
final class FmSinhala
{
    /** Single glyphs. Vowel signs stay in visual order here (ෙ before its consonant) and are reordered after. */
    private const MAP = [
        // lower case
        'a' => "\u{0DCA}", 'b' => 'ඉ', 'c' => 'ජ', 'd' => "\u{0DCF}", 'e' => "\u{0DD0}", 'f' => "\u{0DD9}", 'g' => 'ට', 'h' => 'ය',
        'i' => 'ස', 'j' => 'ව', 'k' => 'න', 'l' => 'ක', 'm' => 'ප', 'n' => 'බ', 'o' => 'ද', 'p' => 'ච', 'q' => "\u{0DD4}", 'r' => 'ර',
        's' => "\u{0DD2}", 't' => 'එ', 'u' => 'ම', 'v' => 'ඩ', 'w' => 'අ', 'x' => "\u{0D82}", 'y' => 'හ', 'z' => '‘',
        // upper case
        'A' => "\u{0DCA}", 'B' => 'ඊ', 'C' => 'ඣ', 'D' => "\u{0DD8}", 'E' => "\u{0DD1}", 'F' => 'ෆ', 'G' => 'ඨ', 'H' => "\u{0DCA}\u{200D}ය",
        'I' => 'ෂ', 'J' => 'ඦ', 'K' => 'ණ', 'L' => 'ඛ', 'M' => 'ඵ', 'N' => 'භ', 'O' => 'ධ', 'P' => 'ඡ', 'Q' => "\u{0DD6}", 'R' => 'ඍ',
        'S' => "\u{0DD3}", 'T' => 'ඔ', 'U' => 'ඹ', 'V' => 'ඪ', 'W' => 'උ', 'X' => 'ඞ', 'Y' => 'ශ', 'Z' => '’',
        // punctuation keys that carry Sinhala in FM fonts
        '!' => "\u{0DDF}", '"' => ',', '#' => "\u{0D83}", '$' => '/', '%' => "\u{0DCA}\u{200D}ර", '&' => ')', "'" => '.', '*' => 'ෆ',
        '+' => "\u{0DD6}", ',' => 'ල', '.' => 'ග', '/' => 'ර'."\u{0DD0}", ':' => 'ථ', ';' => 'ත', '<' => 'ළ', '=' => "\u{0DD4}", '>' => 'ඝ',
        '?' => "\u{200D}ර\u{0DD1}", '@' => '?', ']' => '%', '^' => '(', '|' => 'ඳ', '}' => '=', '~' => ' ',
        // Latin-1 ligatures
        '¢' => 'ඳි', '£' => 'ඳී', '¥' => 'දූ', '¦' => ';', '§' => 'දී', '¨' => 'ලු', 'ª' => 'ඳූ', '«' => '×', '¬' => '+', '±' => 'දැ',
        '²' => '•', '³' => '★', '´' => 'ඕ', '¾' => "ර\u{0DCA}", '¿' => 'ළු', 'Å' => 'ඛි', 'Æ' => 'ලූ', 'Ç' => 'ඛී', 'È' => 'දි',
        'É' => "ච\u{0DCA}", 'Ê' => "ජ\u{0DCA}", 'Í' => 'රී', 'Î' => 'ණී', 'Ñ' => 'චි', 'Ó' => 'ථි', 'Ô' => 'ජී', 'Õ' => 'ඟ', 'Ö' => 'ඞී',
        'Ü' => "ට\u{0DCA}", 'Þ' => 'දා', 'ß' => 'රි', 'à' => 'ටී', 'á' => 'ටි', 'â' => "ඩ\u{0DCA}", 'ã' => 'ඩී', 'ä' => 'ඩි', 'ç' => 'ඬි',
        'ê' => 'ධි', 'ë' => 'ධී', 'ì' => 'බි', 'í' => "බ\u{0DCA}", 'î' => 'බී', 'ï' => "ම\u{0DCA}", 'ð' => 'ජි', 'ñ' => 'මි', 'ò' => "ඹ\u{0DCA}",
        'ó' => 'මී', 'ô' => 'ඹි', 'õ' => "ව\u{0DCA}", 'ö' => 'ඹී', '÷' => 'ඳු', 'ø' => "ද\u{0DCA}\u{200D}ර", 'ù' => 'වී', 'ú' => 'වි',
        'þ' => "ඡ\u{0DCA}", 'ÿ' => 'දු', 'æ' => '', '·' => '', '®' => '',
    ];

    /** Glyph pairs that form one letter: the nasal "`" before ද/ග/ඩ/ජ, and රු/රූ (written r + e/E). */
    private const PAIRS = [
        '`o' => 'ඳ', '`È' => 'ඳි', '`§' => 'ඳී', '`ÿ' => 'ඳු', '`¥' => 'ඳූ', '`.' => 'ඟ', '`v' => 'ඬ', '`c' => 'ඦ', '`' => '',
        'rE' => 'රූ', 're' => 'රු',
    ];

    /** Keys that are punctuation in FM fonts, for tokens with no letters. */
    private const SYMBOLS = ["'" => '.', '"' => ',', ']' => '%', '^' => '(', '&' => ')', '«' => '×', '¬' => '+', '¦' => ';',
        '²' => '•', '$' => '/', '}' => '=', '@' => '?', '~' => ' '];

    private const CONSONANT ='[\x{0D9A}-\x{0DC6}]';

    private const CLUSTER = '(?:\x{0DCA}\x{200D}[\x{0DBB}\x{0DBA}])?';

    /** Text extracted as Latin-1 bytes → Unicode Sinhala. */
    public static function fromLatin1(string $bytes, array $english = []): string
    {
        return self::convert(mb_convert_encoding($bytes, 'UTF-8', 'ISO-8859-1'), $english);
    }

    /**
     * @param  array<string, true>  $english  lower-case English words to keep (from the English-medium book)
     */
    public static function convert(string $text, array $english = []): string
    {
        return preg_replace_callback('/\S+/u', fn ($m) => self::token($m[0], $english), $text);
    }

    private static function token(string $token, array $english): string
    {
        if (! preg_match('/[A-Za-z\x{00A0}-\x{00FF}]/u', $token)) {
            return strtr($token, self::SYMBOLS); // 1'2 → 1.2, 50] → 50%
        }
        if (self::keep($token, $english)) {
            return $token;
        }
        if (preg_match('/\d/', $token)) {
            // Numbers with Sinhala endings ("60]la" = 60%ක්): convert the words, keep numbers and single letters (x, y).
            // Runs of plain letters stay (2x, ax2, 3ab) unless they are a common ending (3la = 3ක්, 5g = 5ට).
            return preg_replace_callback('/[^\d\s]+/u', function ($m) {
                $run = $m[0];
                $plain = preg_match('/^[a-zA-Z]+$/', $run) === 1;

                return ! $plain || strlen($run) >= 3 || in_array($run, ['la', 'ka', 'hs', 'ys', 'lg', 'ls', 'g', 'j'], true)
                    ? self::glyphs($run) : $run;
            }, $token);
        }

        return self::glyphs($token);
    }

    /** English words, labels (AB, XYZ, ISBN) and single letters used as variables stay as they are. */
    private static function keep(string $token, array $english): bool
    {
        // Only brackets and a trailing full stop/comma are stripped: other punctuation keys are FM letters (".,;h").
        $word = preg_replace('/^[(\[]+|[)\].,]+$/', '', $token);
        if ($word === '' || ! preg_match('/[A-Za-z]/', $word)) {
            return false;
        }
        // Algebra around brackets and signs: "(a", "b)(x", "-a", "y)" — single letters only, never two in a row.
        if (preg_match('/^[()\[\]a-zA-Z0-9+\-=×÷\/²³]+[.,]?$/u', $token) && ! preg_match('/[a-zA-Z]{2}/', $token)
            && preg_match('/[()\[\]+\-=×÷\/]/u', $token) && preg_match('/[a-np-zA-Z]/', $token)) {
            return true;
        }
        if (preg_match('/^\(?(?:i{1,3}|iv|vi{0,3}|ix|x)\)?[.,]?$/', $token)) {
            return true; // (i), (ii), (iv) …
        }
        if (preg_match('/^[A-Z]{2,}$/', $word) || (mb_strlen($word) === 1 && $word !== 'o' && preg_match('/^[a-zA-Z]$/', $word))) {
            return true; // AB, ABC, XYZ, x, y
        }
        if (mb_strlen($word) >= 4 && preg_match('/^[A-Za-z][a-z]+$/', $word) && isset($english[mb_strtolower($word)])) {
            return true;
        }

        return false;
    }

    private static function glyphs(string $token): string
    {
        // "{" before a letter is ඥ, "±" before a letter is දැ; otherwise they are maths.
        $token = preg_replace('/\{(?=[A-Za-z])/', "\u{0DA5}", $token);
        $token = preg_replace('/±(?=[A-Za-z])/u', 'දැ', $token);
        $out = '';
        $length = mb_strlen($token);
        for ($i = 0; $i < $length; $i++) {
            $pair = mb_substr($token, $i, 2);
            if (isset(self::PAIRS[$pair])) {
                $out .= self::PAIRS[$pair];
                $i++;

                continue;
            }
            $char = mb_substr($token, $i, 1);
            $out .= self::PAIRS[$char] ?? self::MAP[$char] ?? $char;
        }

        return self::order($out);
    }

    /** Put vowel signs in Unicode (logical) order and join split vowels. */
    public static function order(string $text): string
    {
        $c = self::CONSONANT;
        $k = self::CLUSTER;
        $rules = [
            '/\x{0DCA}(\x{0DCA}\x{200D}[\x{0DBB}\x{0DBA}])/u' => '$1'."\u{0DCA}",       // ශ ් ්‍ර → ශ ්‍ර ්
            '/\x{0DCA}\x{0DCA}/u' => "\u{0DCA}",
            '/([\x{0DD2}-\x{0DD8}])(\x{0DCA}\x{200D}[\x{0DBB}\x{0DBA}])/u' => '$2$1',            // ක ි ්‍ර → ක්‍රි
            "/\u{0DD9}\u{0DD9}($c$k)/u" => '$1'."\u{0DDB}",                                  // ෛ
            "/\u{0DD9}($c$k)\u{0DCF}\u{0DCA}/u" => '$1'."\u{0DDD}",                          // ෝ
            "/\u{0DD9}($c$k)\u{0DCF}/u" => '$1'."\u{0DDC}",                                  // ො
            "/\u{0DD9}($c$k)\u{0DCA}/u" => '$1'."\u{0DDA}",                                  // ේ
            "/\u{0DD9}($c$k)\u{0DDF}/u" => '$1'."\u{0DDE}",                                  // ෞ
            "/\u{0DD9}($c$k)/u" => '$1'."\u{0DD9}",                                          // ෙ
        ];
        $text = preg_replace(array_keys($rules), array_values($rules), $text);

        return strtr($text, [
            "අ\u{0DCF}" => 'ආ', "අ\u{0DD0}" => 'ඇ', "අ\u{0DD1}" => 'ඈ', "එ\u{0DCA}" => 'ඒ', "ඔ\u{0DCA}" => 'ඕ', "ඔ\u{0DDF}" => 'ඖ',
            "උ\u{0DDF}" => 'ඌ', "\u{0DD9}එ" => 'ඓ', "ඔ\u{0DCF}" => 'ඔ',
        ]);
    }
}
