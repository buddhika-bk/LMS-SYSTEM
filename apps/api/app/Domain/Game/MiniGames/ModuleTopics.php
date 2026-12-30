<?php

namespace App\Domain\Game\MiniGames;

/**
 * Question makers for the lesson games of the Grade 6 first-term module (new syllabus), levels 1–35.
 * Same item and sorting-set shapes as LessonTopics, which hands these topics over to this class.
 * Terms follow the module: no degrees for angles, numbers written in groups of three with a small gap.
 */
final class ModuleTopics
{
    public const TOPICS = ['bigplace', 'bignames', 'farmadd', 'farmsub', 'farmmul', 'farmdiv', 'lineread', 'integerline', 'anglewords', 'angletypes',
        'timeunits', 'clock24', 'elapsed', 'round10', 'round100', 'factorpairs', 'multiples', 'divis', 'numbertypes', 'squaretri'];

    private const PLACES = [['එකස්ථානය', 'ones'], ['දහයස්ථානය', 'tens'], ['සියස්ථානය', 'hundreds'], ['දහස්ථානය', 'thousands'],
        ['දස දහස්ථානය', 'ten thousands'], ['සිය දහස්ථානය', 'hundred thousands'], ['මිලියනස්ථානය', 'millions'],
        ['දස මිලියනස්ථානය', 'ten millions'], ['සිය මිලියනස්ථානය', 'hundred millions']];

    private const ANGLES = [['සුළු කෝණය', 'acute'], ['ඍජු කෝණය', 'right'], ['මහා කෝණය', 'obtuse'], ['සරල කෝණය', 'straight'], ['පරාවර්ත කෝණය', 'reflex']];

    /** Turns described with right angles => index in ANGLES. */
    private const TURNS = [[['ඍජු කෝණ ½', '½ right angle'], 0], [['ඍජු කෝණ ¼', '¼ right angle'], 0], [['ඍජු කෝණ ¾', '¾ right angle'], 0],
        [['ඍජු කෝණ 1', '1 right angle'], 1], [['මිනිත්තු කටුව මිනිත්තු 15ක්', 'minute hand, 15 minutes'], 1],
        [['ඍජු කෝණ 1½', '1½ right angles'], 2], [['ඍජු කෝණ 1¼', '1¼ right angles'], 2], [['ඍජු කෝණ 1¾', '1¾ right angles'], 2],
        [['ඍජු කෝණ 2', '2 right angles'], 3], [['මිනිත්තු කටුව මිනිත්තු 30ක්', 'minute hand, 30 minutes'], 3],
        [['ඍජු කෝණ 2½', '2½ right angles'], 4], [['ඍජු කෝණ 3', '3 right angles'], 4], [['ඍජු කෝණ 3½', '3½ right angles'], 4]];

    /** @return array{p: array{0: string, 1: string}, a: string, d: list<string>} */
    public static function item(string $topic): array
    {
        $r = fn (int $a, int $b) => random_int($a, $b);
        $pick = fn (array $list) => $list[array_rand($list)];

        switch ($topic) {
            case 'bigplace':
                do {
                    $s = (string) $r(10000, 999999999);
                    $i = $r(0, strlen($s) - 1);
                } while ($s[$i] === '0' || substr_count($s, $s[$i]) > 1);
                $place = strlen($s) - 1 - $i;
                $n = self::n((int) $s);
                if ($r(0, 1)) {
                    $others = array_values(array_filter(self::PLACES, fn ($p, $k) => $k !== $place && $k < max(5, strlen($s)), ARRAY_FILTER_USE_BOTH));
                    shuffle($others);

                    return self::pick(["{$n} හි {$s[$i]} ඇති ස්ථානය?", "Place of the digit {$s[$i]} in {$n}?"], self::PLACES[$place], $others);
                }
                $v = (int) $s[$i] * 10 ** $place;

                return self::pick(["{$n} හි {$s[$i]} නිරූපණය කරන අගය?", "Value shown by {$s[$i]} in {$n}?"], self::n($v),
                    [self::n($v * 10), $place ? self::n(intdiv($v, 10)) : self::n($v * 100), self::n($v * 1000)]);
            case 'bignames':
                $a = $r(2, 9); $b = $r(2, 9);
                [$si, $en, $value] = $pick([["දහස් {$a}{$b}", "{$a}{$b} thousand", ($a * 10 + $b) * 1000], ["මිලියන {$a}", "{$a} million", $a * 10 ** 6],
                    ["මිලියන {$a}{$b}", "{$a}{$b} million", ($a * 10 + $b) * 10 ** 6], ["බිලියන {$a}", "{$a} billion", $a * 10 ** 9],
                    ["ලක්ෂ {$a}", "{$a} lakhs", $a * 10 ** 5], ["කෝටි {$a}", "{$a} crores", $a * 10 ** 7], ["දහස් {$a} සහ සිය {$b}", "{$a} thousand {$b} hundred", $a * 1000 + $b * 100]]);

                return self::pick(["{$si} ඉලක්කමෙන්?", "{$en} in digits?"], self::n($value), [self::n($value * 10), self::n(intdiv($value, 10)), self::n($value * 100)]);
            case 'farmadd':
                [$a, $b] = [$r(1000, 60000), $r(1000, 40000)];

                return self::near(self::n($a).' + '.self::n($b), $a + $b, [10, 100, 1000]);
            case 'farmsub':
                $b = $r(1000, 40000); $a = $b + $r(1500, 50000);

                return self::near(self::n($a).' − '.self::n($b), $a - $b, [10, 100, 1000]);
            case 'farmmul':
                return $pick([
                    fn () => self::near(self::n($a = $r(21, 480)).' × '.($b = $r(3, 12)), $a * $b, [$b, 10, 2 * $b]),
                    fn () => self::zeros($a = $r(12, 480), $p = $pick([10, 100, 1000]), self::n($a).' × '.self::n($p), $a * $p),
                ])();
            case 'farmdiv':
                return $pick([
                    fn () => self::near(self::n(($q = $r(12, 240)) * ($b = $r(3, 12))).' ÷ '.$b, $q, [1, 10, 2]),
                    fn () => self::zeros($q = $r(12, 480), $p = $pick([10, 100, 1000]), self::n($q * $p).' ÷ '.self::n($p), $q),
                ])();
            case 'lineread':
                $step = $pick([2, 5, 10, 20, 50]); $from = $r(0, 12) * $step; $k = $r(2, 6);

                return self::near(["{$from}, ".($from + $step).", … රේඛාවේ {$from}ට පසු {$k} වන ලකුණ?", "Line {$from}, ".($from + $step).", …: mark {$k} after {$from}?"], $from + $k * $step, [$step, 2 * $step, 1]);
            case 'integerline':
                $a = $r(-12, 12); $k = $r(2, 9); $right = (bool) $r(0, 1); $v = $right ? $a + $k : $a - $k;
                if ($r(0, 2) === 0) {
                    do {
                        $list = [$r(-20, 10), $r(-20, 10), $r(-20, 10), $r(-20, 10)];
                    } while (count(array_unique($list)) < 4 || min($list) >= 0);
                    $big = (bool) $r(0, 1);
                    $best = $big ? max($list) : min($list);
                    $names = implode(', ', array_map(self::n(...), $list));

                    return self::pick([($big ? 'විශාල ම' : 'කුඩා ම')." නිඛිලය? {$names}", ($big ? 'Greatest' : 'Smallest')." integer? {$names}"], self::n($best), array_map(self::n(...), array_diff($list, [$best])));
                }

                return self::pick([self::n($a)." සිට ඒකක {$k}ක් ".($right ? 'දකුණට' : 'වමට').'?', self::n($a).", then {$k} units ".($right ? 'right' : 'left').'?'], self::n($v),
                    array_map(self::n(...), array_values(array_unique([$right ? $a - $k : $a + $k, $v + 1, $v - 1, -$v]))));
            case 'anglewords':
                [$p, $a, $d] = $pick([
                    [['කෝණයක බාහු හමුවන ලක්ෂ්‍යය?', 'Where the arms of an angle meet?'], ['ශීර්ෂය', 'vertex'], [['බාහුව', 'arm'], ['අරය', 'radius'], ['කේන්ද්‍රය', 'centre']]],
                    [['කෝණයක් සාදන සරල රේඛා?', 'The straight lines that make an angle?'], ['බාහු', 'arms'], [['ශීර්ෂ', 'vertices'], ['චාප', 'arcs'], ['තල', 'planes']]],
                    [['ඔරලෝසු කටු කැරකෙන දිශාව?', 'Direction clock hands turn?'], ['දක්ෂිණාවර්ත', 'clockwise'], [['වාමාවර්ත', 'anti-clockwise'], ['සිරස්', 'vertical'], ['තිරස්', 'horizontal']]],
                    [['දක්ෂිණාවර්තයට විරුද්ධ දිශාව?', 'Opposite of clockwise?'], ['වාමාවර්ත', 'anti-clockwise'], [['තිරස්', 'horizontal'], ['සිරස්', 'vertical'], ['සමාන්තර', 'parallel']]],
                    [['වෙනස් නොවන කෝණයක්?', 'An angle that does not change?'], ['ස්ථිතික', 'static'], [['ගතික', 'dynamic'], ['පරාවර්ත', 'reflex'], ['වාමාවර්ත', 'anti-clockwise']]],
                    [['භ්‍රමණයෙන් වෙනස් වන කෝණයක්?', 'An angle that changes by turning?'], ['ගතික', 'dynamic'], [['ස්ථිතික', 'static'], ['සරල', 'straight'], ['සමාන', 'equal']]],
                    [['PQR කෝණයේ ශීර්ෂය?', 'Vertex of angle PQR?'], 'Q', ['P', 'R', 'PR']],
                    [['KLM කෝණයේ ශීර්ෂය?', 'Vertex of angle KLM?'], 'L', ['K', 'M', 'KM']],
                    [['ශීර්ෂය B වන කෝණය?', 'Which angle has vertex B?'], 'ABC', ['BAC', 'ACB', 'BCA']],
                    [['සරල කෝණයක ඍජු කෝණ ගණන?', 'Right angles in a straight angle?'], '2', ['1', '3', '4']],
                    [['සම්පූර්ණ වටයක ඍජු කෝණ ගණන?', 'Right angles in a full turn?'], '4', ['1', '2', '3']],
                ]);

                return self::pick($p, $a, $d);
            case 'angletypes':
                [$label, $type] = self::TURNS[array_rand(self::TURNS)];
                $others = array_values(array_filter(self::ANGLES, fn ($i) => $i !== $type, ARRAY_FILTER_USE_KEY));
                shuffle($others);

                return self::pick(["{$label[0]} — වර්ගය?", ucfirst($label[1]).' — which type?'], self::ANGLES[$type], $others);
            case 'timeunits':
                [$big, $small, $k] = $pick([[['මිනිත්තු', 'min'], ['තත්පර', 's'], 60], [['පැය', 'h'], ['මිනිත්තු', 'min'], 60], [['දින', 'days'], ['පැය', 'h'], 24]]);
                $n = $r(2, 12); $x = $r(0, 1) * $r(1, 5) * ($k === 60 ? 10 : 4); $t = $n * $k + $x;
                $q = ["{$big[0]} {$n}".($x ? "යි {$small[0]} {$x}" : '')." = {$small[0]} ?", "{$n} {$big[1]}".($x ? " {$x} {$small[1]}" : '')." = ? {$small[1]}"];

                return self::near($q, $t, [$k, 10, 2 * $k]);
            case 'clock24':
                $m = $r(1, 287) * 5; $h = intdiv($m, 60);
                $twelve = fn (int $h) => [($h % 24 < 12 ? 'පෙ.ව. ' : 'ප.ව. ').(($h + 11) % 12 + 1).sprintf('.%02d', $m % 60), (($h + 11) % 12 + 1).sprintf('.%02d ', $m % 60).($h % 24 < 12 ? 'a.m.' : 'p.m.')];
                $day = fn (int $h) => sprintf('%02d:%02d', $h % 24, $m % 60);

                return $r(0, 1)
                    ? self::pick(["{$day($h)} පැය 12 ඔරලෝසුවෙන්?", "{$day($h)} in 12-hour time?"], $twelve($h), [$twelve($h + 12), $twelve($h + 1), $twelve($h + 13)])
                    : self::pick(["{$twelve($h)[0]} පැය 24 ඔරලෝසුවෙන්?", "{$twelve($h)[1]} in 24-hour time?"], $day($h), [$day($h + 12), $day($h + 1), $day($h + 13)]);
            case 'elapsed':
                $a = $r(72, 200) * 5; $d = $r(3, 40) * 5; $clock = fn (int $m) => sprintf('%02d:%02d', intdiv($m, 60), $m % 60);
                $span = fn (int $m) => intdiv($m, 60) ? ['පැය '.intdiv($m, 60).($m % 60 ? 'යි මිනි. '.($m % 60) : ''), intdiv($m, 60).' h'.($m % 60 ? ' '.($m % 60).' min' : '')] : ["මිනි. {$m}", "{$m} min"];

                return self::pick(["{$clock($a)} සිට {$clock($a + $d)} දක්වා?", "From {$clock($a)} to {$clock($a + $d)}?"], $span($d), [$span($d + 60), $span($d + 10), $span($d > 60 ? $d - 60 : $d + 30)]);
            case 'round10': case 'round100':
                $b = $topic === 'round10' ? 10 : 100;
                do {
                    $n = $r($b + 1, 989);
                } while ($n % $b === 0);
                $v = intdiv($n + $b / 2, $b) * $b;

                return self::pick(["{$n} ආසන්න ".($b === 10 ? 'දහයට' : 'සියයට').'?', "{$n} to the nearest ".($b === 10 ? 'ten' : 'hundred').'?'], (string) $v,
                    array_map(strval(...), array_values(array_filter([$v > $n ? $v - $b : $v + $b, $v + 2 * $b, $n], fn ($x) => $x > 0))));
            case 'factorpairs':
                $a = $r(2, 12); $b = $r(2, 12); $n = $a * $b;

                return self::near(["{$a} × ? = {$n}", "{$a} × ? = {$n}"], $b, [1, 2, 3]);
            case 'multiples':
                $m = $r(3, 15); $k = $r(3, 12);

                return self::pick(["{$m} හි ගුණාකාරයක්?", "A multiple of {$m}?"], (string) ($m * $k), [(string) ($m * $k + 1), (string) ($m * $k - 1), (string) ($m * $k + ($m === 3 ? 4 : 2))]);
            case 'divis':
                $d = $pick([2, 3, 4, 5, 6, 9, 10]); $good = $r(12, 99) * $d; $wrong = [];
                while (count($wrong) < 3) {
                    $x = $good + $r(-20, 20);
                    if ($x > 9 && $x % $d !== 0) {
                        $wrong[$x] = (string) $x;
                    }
                }

                return self::pick(["{$d}න් බෙදෙන සංඛ්‍යාව?", "Which divides by {$d}?"], (string) $good, array_values($wrong));
            case 'numbertypes':
                // Each decade from 11–19 to 91–99 has at least one prime and three numbers that are not.
                [$name, $yes] = $pick([[['ප්‍රථමක', 'prime'], self::prime(...)], [['ප්‍රථමක', 'prime'], self::prime(...)],
                    [['ඔත්තේ', 'odd'], fn ($n) => $n % 2 === 1], [['ඉරට්ටේ', 'even'], fn ($n) => $n % 2 === 0]]);
                $low = $r(1, 9) * 10;
                $all = range($low + 1, $low + 9);
                shuffle($all);
                $good = array_values(array_filter($all, $yes))[0];
                $wrong = array_values(array_filter($all, fn ($n) => ! $yes($n)));

                return self::pick(["{$low} සහ ".($low + 10)." අතර {$name[0]} සංඛ්‍යාව?", 'The '.$name[1]." number between {$low} and ".($low + 10).'?'], (string) $good, array_map(strval(...), array_slice($wrong, 0, 3)));
            case 'squaretri':
                $k = $r(3, 12); $t = intdiv($k * ($k + 1), 2);

                return $pick([
                    fn () => self::near(["{$k} වන සමචතුරස්‍ර සංඛ්‍යාව?", "Square number {$k}?"], $k * $k, [$k, 1, 2]),
                    fn () => self::near(["{$k} වන ත්‍රිකෝණ සංඛ්‍යාව?", "Triangular number {$k}?"], $t, [$k, 1, 2]),
                    fn () => self::near(["{$t}ට පසු ත්‍රිකෝණ සංඛ්‍යාව?", "Triangular number after {$t}?"], $t + $k + 1, [1, 2, 3]),
                    fn () => self::near(['1, 3, 5, … '.$k.' වන පදය?', '1, 3, 5, … term '.$k.'?'], 2 * $k - 1, [1, 2, 3]),
                ])();
        }

        throw new \InvalidArgumentException("Unknown module topic $topic.");
    }

    /** Sorting sets, or null when the topic has none. */
    public static function sort(string $topic): ?array
    {
        switch ($topic) {
            case 'integerline':
                $n = random_int(-30, 30) ?: 7;

                return ['bins' => [['සෘණ නිඛිල', 'negative integers'], ['ධන නිඛිල', 'positive integers']], 'label' => self::n($n), 'bin' => $n > 0 ? 1 : 0];
            case 'angletypes':
                [$label, $bin] = self::TURNS[array_rand(self::TURNS)];

                return ['bins' => self::ANGLES, 'label' => $label, 'bin' => $bin];
            case 'divis':
                $kind = random_int(0, 2); $n = random_int(2, 60) * 10 + [0, 5, [1, 3, 7, 9][random_int(0, 3)]][$kind];

                return ['bins' => [['10න් බෙදේ', 'divides by 10'], ['5න් පමණක් බෙදේ (10න් නොබෙදේ)', 'divides by 5, not by 10'], ['5න් නොබෙදේ', 'does not divide by 5']], 'label' => (string) $n, 'bin' => $kind];
            case 'numbertypes':
                $n = random_int(1, 500);

                return ['bins' => [['ඔත්තේ', 'odd'], ['ඉරට්ටේ', 'even']], 'label' => (string) $n, 'bin' => $n % 2 === 0 ? 1 : 0];
        }

        return null;
    }

    /** Standard form: groups of three digits with a small gap. */
    private static function n(int $v): string
    {
        return ($v < 0 ? '−' : '').number_format(abs($v), 0, '.', "\u{00A0}");
    }

    private static function near(array|string $p, int $answer, array $steps): array
    {
        $d = [];
        foreach ($steps as $i => $step) {
            $d[] = self::n($i % 2 && $answer > $step ? $answer - $step : $answer + $step);
        }

        return self::pick(is_array($p) ? $p : [$p, $p], self::n($answer), $d);
    }

    /** Multiplying or dividing by 10, 100, 1000: the slips are one or two zeros too many. */
    private static function zeros(int $n, int $power, string $p, int $answer): array
    {
        return self::pick([$p, $p], self::n($answer), [self::n($answer * 10), self::n($answer * 100), $answer % 10 === 0 ? self::n(intdiv($answer, 10)) : self::n($answer + $power)]);
    }

    private static function pick(array $p, array|string $answer, array $distractors): array
    {
        $flat = fn ($x) => is_array($x) ? implode('|', $x) : (string) $x;
        $a = $flat($answer);

        return ['p' => [$p[0], $p[1]], 'a' => $a, 'd' => array_slice(array_values(array_unique(array_filter(array_map($flat, $distractors), fn ($x) => $x !== $a))), 0, 3)];
    }

    private static function prime(int $n): bool
    {
        for ($i = 2; $i * $i <= $n; $i++) {
            if ($n % $i === 0) {
                return false;
            }
        }

        return $n > 1;
    }
}
