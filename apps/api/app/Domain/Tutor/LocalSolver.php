<?php

namespace App\Domain\Tutor;

use Brick\Math\BigRational;
use Brick\Math\Exception\MathException;
use Brick\Math\RoundingMode;

/**
 * Exact, step-by-step working for simple number questions, used when the AI tutor is not configured (and as a
 * cross-check): arithmetic with brackets and fractions (order of operations), "p% of n", and linear equations
 * "ax + b = c". Explanations come in Sinhala, English or Singlish.
 */
final class LocalSolver
{
    /** @return array{answer: string, steps: list<string>}|null */
    public static function solve(string $question, string $language): ?array
    {
        $text = strtr(mb_strtolower($question), ['×' => '*', '÷' => '/', '−' => '-', '–' => '-', ' x ' => ' * ', '%' => ' % ', 'ක්' => '']);

        if (preg_match('/(\d+(?:\.\d+)?)\s*%\s*(?:of|න්|ක|ke|ka)?\s*(\d+(?:\.\d+)?)/u', $text, $m)) {
            return self::percent($m[1], $m[2], $language);
        }
        // A single mixed number ("2 3/4 as an improper fraction"): whole × denominator + numerator.
        if (preg_match('/^\D*?(?<!\d)(\d+)\s+(\d+)\s*\/\s*(\d+)(?![\d\/])\D*$/u', $text, $m) && (int) $m[3] > 0) {
            return self::mixed((int) $m[1], (int) $m[2], (int) $m[3], $language);
        }
        // ax + b = c only when that is the whole equation: no powers (x², x^2) and no other terms on either side,
        // so "x² - 5x + 6 = 0" is never taken for "5x + 6 = 0".
        if (! preg_match('/[²³^]/u', $text)
            && preg_match('/(?<![a-z0-9+\-*\/.)])(?<![0-9+\-*\/.)]\s)(-?\d*)\s*([a-z])\s*([+-])\s*(\d+)\s*=\s*(-?\d+)(?!\.\d)(?!\s*[*\/(+\-]\s*[0-9a-z(])(?!\s*[a-z](?![a-z]))/u', $text, $m)) {
            return self::linear($m, $language);
        }
        if (preg_match('/^\D*?(\d+)\s*\/\s*(\d+)\s*([+-])\s*(\d+)\s*\/\s*(\d+)\D*$/', $text, $m)) {
            return self::fractions($m, $language);
        }
        // Plain arithmetic only: never when the question has algebra (2x, x^2, a + 3, x²), whose letters would be dropped.
        $algebra = preg_match('/[\^²³]|\d\s*[a-z](?![a-z])|(?<![a-z])[a-z]\s*[-+*\/=]|[-+*\/=]\s*[a-z](?![a-z])/u', $text);
        if (! $algebra && preg_match('/[\d)]\s*[-+*\/]\s*[\d(]/', $text) && preg_match('/^[\d\s+\-*\/().=?]+$/', $expr = trim(preg_replace('/[^\d+\-*\/(). ]/', ' ', $text)))) {
            return self::arithmetic($expr, $language);
        }

        return null;
    }

    private static function say(string $language, string $si, string $en, string $singlish): string
    {
        return match ($language) { 'si' => $si, 'singlish' => $singlish, 'both' => "$si / $en", default => $en };
    }

    private static function fmt(BigRational $value): string
    {
        $value = $value->simplified();
        if ($value->getDenominator()->isEqualTo(1)) {
            return (string) $value->getNumerator();
        }
        $decimal = $value->toScale(4, RoundingMode::HALF_UP)->strippedOfTrailingZeros();

        return $value->getNumerator().'/'.$value->getDenominator().(BigRational::of((string) $decimal)->isEqualTo($value) ? " (= $decimal)" : '');
    }

    private static function percent(string $p, string $n, string $language): array
    {
        $result = BigRational::of($p)->multipliedBy(BigRational::of($n))->dividedBy(100);
        $answer = self::fmt($result);

        return ['answer' => $answer, 'steps' => [
            self::say($language, "ප්‍රතිශතය භාගයක් ලෙස ලියන්න: $p% = $p/100", "Write the percentage as a fraction: $p% = $p/100", "Percentage eka bhagayak widihata liyanna: $p% = $p/100"),
            self::say($language, "එය $n න් ගුණ කරන්න: $p/100 × $n", "Multiply by $n: $p/100 × $n", "Eka $n gen guna karanna: $p/100 × $n"),
            self::say($language, "පිළිතුර: $answer", "Answer: $answer", "Uththaraya: $answer"),
        ]];
    }

    /** a/b ± c/d through a common denominator, as the textbook does it. */
    private static function fractions(array $m, string $language): ?array
    {
        [, $a, $b, $op, $c, $d] = $m;
        if ((int) $b === 0 || (int) $d === 0) {
            return null;
        }
        $lcd = (int) ((int) $b * (int) $d / self::gcd((int) $b, (int) $d));
        $left = (int) $a * intdiv($lcd, (int) $b);
        $right = (int) $c * intdiv($lcd, (int) $d);
        $top = $op === '+' ? $left + $right : $left - $right;
        $result = self::fmt(BigRational::of("$top/$lcd"));
        $sym = $op === '+' ? '+' : '−';

        return ['answer' => $result, 'steps' => [
            self::say($language, "හර $b සහ $d වල කුඩා පොදු ගුණාකාරය $lcd යි. එය පොදු හරය ලෙස ගන්න.", "The least common multiple of the denominators $b and $d is $lcd. Use it as the common denominator.",
                "Hara $b saha $d wala kuda podu gunakaraya $lcd. Eka podu haraya widihata ganna."),
            "$a/$b = $left/$lcd, $c/$d = $right/$lcd",
            self::say($language, 'හරය එලෙසම තබා ලව '.($op === '+' ? 'එකතු' : 'අඩු')." කරන්න: ($left $sym $right)/$lcd = $top/$lcd", ($op === '+' ? 'Add' : 'Subtract')." the numerators and keep the denominator: ($left $sym $right)/$lcd = $top/$lcd",
                "Haraya ehemama thiyala lawa ".($op === '+' ? 'ekathu' : 'adu')." karanna: ($left $sym $right)/$lcd = $top/$lcd"),
            self::say($language, "සරලම ආකාරයෙන් පිළිතුර: $result", "Answer in simplest form: $result", "Saralama widihata uththaraya: $result"),
        ]];
    }

    private static function mixed(int $whole, int $top, int $bottom, string $language): array
    {
        $product = $whole * $bottom;
        $numerator = $product + $top;

        return ['answer' => "$numerator/$bottom", 'steps' => [
            self::say($language, "පූර්ණ සංඛ්‍යාව හරයෙන් ගුණ කරන්න: $whole × $bottom = $product", "Multiply the whole number by the denominator: $whole × $bottom = $product",
                "Whole number eka denominator eken guna karanna: $whole × $bottom = $product"),
            self::say($language, "එයට ලවය එකතු කරන්න: $product + $top = $numerator", "Add the numerator: $product + $top = $numerator",
                "Eekata numerator eka ekathu karanna: $product + $top = $numerator"),
            self::say($language, "හරය එලෙසම තබන්න: $whole $top/$bottom = $numerator/$bottom", "Keep the same denominator: $whole $top/$bottom = $numerator/$bottom",
                "Denominator eka ehemama thiyanna: $whole $top/$bottom = $numerator/$bottom"),
        ]];
    }

    private static function gcd(int $a, int $b): int
    {
        return $b === 0 ? abs($a) : self::gcd($b, $a % $b);
    }

    private static function linear(array $m, string $language): ?array
    {
        [$a, $variable, $sign, $b, $c] = [$m[1] === '' ? '1' : ($m[1] === '-' ? '-1' : $m[1]), $m[2], $m[3], $m[4], $m[5]];
        try {
            $a = BigRational::of($a);
            $b = BigRational::of($b)->multipliedBy($sign === '-' ? -1 : 1);
            $c = BigRational::of($c);
            if ($a->isZero()) {
                return null;
            }
            $right = $c->minus($b);
            $value = $right->dividedBy($a);
        } catch (MathException) {
            return null;
        }
        $ax = ($a->isEqualTo(1) ? '' : self::fmt($a)).$variable;
        $op = $b->isNegative() ? '+' : '−';
        $abs = self::fmt($b->abs());

        return ['answer' => "$variable = ".self::fmt($value), 'steps' => [
            self::say($language, "දෙපැත්තෙන්ම $abs $op කරන්න (".($b->isNegative() ? 'එකතු' : 'අඩු').' කරන්න).', "Do the same to both sides: $op$abs on each side.", "Depaththatama $op$abs karanna."),
            "$ax = ".self::fmt($c)." $op $abs = ".self::fmt($right),
            ...($a->isEqualTo(1) ? [] : [self::say($language, 'දෙපැත්තම '.self::fmt($a)." න් බෙදන්න.", 'Divide both sides by '.self::fmt($a).'.', 'Depaththama '.self::fmt($a).' walin bedanna.'),
                "$variable = ".self::fmt($right).' ÷ '.self::fmt($a)]),
            self::say($language, "පිළිතුර: $variable = ".self::fmt($value), "Answer: $variable = ".self::fmt($value), "Uththaraya: $variable = ".self::fmt($value)),
            self::say($language, "පරීක්ෂාව: $variable = ".self::fmt($value)." ආදේශ කළ විට වම් පැත්ත ".self::fmt($c)." වේ.", "Check: putting $variable = ".self::fmt($value).' back gives '.self::fmt($c).'.',
                "Check karanna: $variable = ".self::fmt($value).' damma ama '.self::fmt($c).' enawa.'),
        ]];
    }

    /** Evaluate with brackets first, then × and ÷, then + and −, recording each reduction. */
    private static function arithmetic(string $expr, string $language): ?array
    {
        $expr = rtrim(preg_replace('/\s+/', '', $expr), '=?');
        if ($expr === '' || strlen($expr) > 80) {
            return null;
        }
        $steps = [];
        try {
            $guard = 0;
            while (preg_match('/\(([^()]+)\)/', $expr, $m) && $guard++ < 20) {
                $inner = self::flat($m[1]);
                $steps[] = self::say($language, "වරහන් ඇතුළත කොටස මුලින්: ({$m[1]}) = ".self::show($inner), "Brackets first: ({$m[1]}) = ".self::show($inner), "Mulinma warahan athule: ({$m[1]}) = ".self::show($inner));
                $expr = str_replace($m[0], self::token($inner), $expr);
            }
            if (preg_match('/[*\/]/', $expr) && preg_match('/[+\-]/', ltrim($expr, '-'))) {
                $expr = preg_replace_callback('/(-?[\d.]+(?:_\d+)?)([*\/])(-?[\d.]+(?:_\d+)?)/', function ($m) use (&$steps, $language) {
                    $value = self::apply(self::read($m[1]), $m[2], self::read($m[3]));
                    $steps[] = self::say($language, 'ගුණ කිරීම/බෙදීම මුලින්: '.self::show(self::read($m[1])).' '.self::sym($m[2]).' '.self::show(self::read($m[3])).' = '.self::show($value),
                        'Multiply/divide before adding: '.self::show(self::read($m[1])).' '.self::sym($m[2]).' '.self::show(self::read($m[3])).' = '.self::show($value),
                        'Mulinma guna/bedima: '.self::show(self::read($m[1])).' '.self::sym($m[2]).' '.self::show(self::read($m[3])).' = '.self::show($value));

                    return self::token($value);
                }, $expr);
            }
            $result = self::flat($expr);
        } catch (\Throwable) {
            return null;
        }
        $answer = self::fmt($result);
        $steps[] = self::say($language, "පිළිතුර: $answer", "Answer: $answer", "Uththaraya: $answer");

        return ['answer' => $answer, 'steps' => $steps];
    }

    /** Fractions travel through the string as "n_d". */
    private static function token(BigRational $value): string
    {
        $value = $value->simplified();

        return $value->getDenominator()->isEqualTo(1) ? (string) $value->getNumerator() : $value->getNumerator().'_'.$value->getDenominator();
    }

    private static function read(string $token): BigRational
    {
        return str_contains($token, '_') ? BigRational::of(str_replace('_', '/', $token)) : BigRational::of($token);
    }

    private static function show(BigRational $value): string
    {
        $value = $value->simplified();

        return $value->getDenominator()->isEqualTo(1) ? (string) $value->getNumerator() : $value->getNumerator().'/'.$value->getDenominator();
    }

    private static function sym(string $op): string
    {
        return ['*' => '×', '/' => '÷', '+' => '+', '-' => '−'][$op];
    }

    private static function apply(BigRational $a, string $op, BigRational $b): BigRational
    {
        return match ($op) { '+' => $a->plus($b), '-' => $a->minus($b), '*' => $a->multipliedBy($b), '/' => $a->dividedBy($b) };
    }

    /** Evaluate a bracket-free expression left to right with × ÷ before + −. */
    private static function flat(string $expr): BigRational
    {
        preg_match_all('/(-?[\d.]+(?:_\d+)?)|([+\-*\/])/', $expr, $parts, PREG_SET_ORDER);
        $tokens = [];
        foreach ($parts as $part) {
            if (($part[1] ?? '') !== '' && ! (count($tokens) && ! in_array(end($tokens), ['+', '-', '*', '/'], true) && str_starts_with($part[1], '-'))) {
                $tokens[] = self::read($part[1]);
            } elseif (($part[1] ?? '') !== '') { // "5-3" tokenised as 5, -3: treat as minus
                $tokens[] = '-';
                $tokens[] = self::read(ltrim($part[1], '-'));
            } else {
                $tokens[] = $part[2];
            }
        }
        $stack = [array_shift($tokens)];
        while ($tokens) {
            $op = array_shift($tokens);
            $next = array_shift($tokens);
            if ($op === '*' || $op === '/') {
                $stack[] = self::apply(array_pop($stack), $op, $next);
            } else {
                $stack[] = $op;
                $stack[] = $next;
            }
        }
        $result = array_shift($stack);
        while ($stack) {
            $op = array_shift($stack);
            $result = self::apply($result, $op, array_shift($stack));
        }

        return $result;
    }
}
