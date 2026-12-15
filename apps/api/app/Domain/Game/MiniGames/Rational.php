<?php

namespace App\Domain\Game\MiniGames;

/** Exact values as reduced "n/d" strings, so equal numbers always compare equal. */
final class Rational
{
    public static function of(int $numerator, int $denominator = 1): string
    {
        if ($denominator < 0) {
            [$numerator, $denominator] = [-$numerator, -$denominator];
        }
        $divisor = self::gcd(abs($numerator), abs($denominator)) ?: 1;

        return intdiv($numerator, $divisor).'/'.intdiv($denominator, $divisor);
    }

    /** Sinhala/English-neutral minus sign used on tiles and gates. */
    public static function signed(int $value): string
    {
        return $value < 0 ? '(−'.abs($value).')' : (string) $value;
    }

    private static function gcd(int $a, int $b): int
    {
        return $b === 0 ? $a : self::gcd($b, $a % $b);
    }
}
