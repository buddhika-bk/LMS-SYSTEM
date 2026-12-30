<?php

namespace App\Domain\Game\MiniGames;

/**
 * Question makers for lesson games, one per textbook topic. Every maker returns a fresh item:
 *   ['p' => [Sinhala, English] prompt, 'a' => correct answer, 'd' => distractors]
 * Answers are short strings compared exactly on the server. Numbers grow with the grade ($g = 6…11).
 * Topics that also suit sorting define a bin set in SORTS.
 */
final class LessonTopics
{
    /** @return array{p: array{0: string, 1: string}, a: string, d: list<string>} */
    public static function item(string $topic, int $g): array
    {
        if (in_array($topic, ModuleTopics::TOPICS, true)) {
            return ModuleTopics::item($topic);
        }
        $r = fn (int $a, int $b) => random_int($a, $b);
        $pick = fn (array $list) => $list[array_rand($list)];
        $big = $g >= 9;

        switch ($topic) {
            case 'circle':
                $rad = $r(2, 40) * ($big ? 2 : 1);
                return $pick([
                    self::num(["අරය {$rad} cm නම් විෂ්කම්භය?", "Radius {$rad} cm. Diameter?"], 2 * $rad, 'cm'),
                    self::num(['විෂ්කම්භය '.(2 * $rad).' cm නම් අරය?', 'Diameter '.(2 * $rad).' cm. Radius?'], $rad, 'cm'),
                    self::num(["කවකටුව {$rad} cm ට විවෘත කර අඳින වෘත්තයේ විෂ්කම්භය?", "A compass opened to {$rad} cm draws a circle. Its diameter?"], 2 * $rad, 'cm'),
                    self::num(['විෂ්කම්භය '.(2 * $rad).' cm වෘත්තයක් ඇඳීමට කවකටුව විවෘත කළ යුතු දුර?', 'To draw a circle of diameter '.(2 * $rad).' cm, open the compass to…'], $rad, 'cm'),
                    self::text(['කේන්ද්‍රයේ සිට වෘත්තය මත ලක්ෂ්‍යයකට ඇති දුර?', 'The distance from the centre to any point on the circle is the…'], ['අරය', 'radius'], [['විෂ්කම්භය', 'diameter'], ['චාපය', 'arc'], ['ජ්‍යාය', 'chord']]),
                    self::text(['වෘත්තයක දිගම ජ්‍යාය?', 'The longest chord of a circle is the…'], ['විෂ්කම්භය', 'diameter'], [['අරය', 'radius'], ['චාපය', 'arc'], ['කේන්ද්‍රය', 'centre']]),
                    self::text(['වෘත්තයක මැද ලක්ෂ්‍යය?', 'The middle point of a circle is its…'], ['කේන්ද්‍රය', 'centre'], [['අරය', 'radius'], ['චාපය', 'arc'], ['ජ්‍යාය', 'chord']]),
                    self::text(['වෘත්තය මත ලක්ෂ්‍ය දෙකක් යා කරන රේඛා ඛණ්ඩය?', 'A line segment joining two points on a circle is a…'], ['ජ්‍යාය', 'chord'], [['අරය', 'radius'], ['චාපය', 'arc'], ['කේන්ද්‍රය', 'centre']]),
                    self::text(['කේන්ද්‍රය හරහා යන ජ්‍යාය?', 'A chord through the centre is a…'], ['විෂ්කම්භය', 'diameter'], [['අරය', 'radius'], ['චාපය', 'arc'], ['ස්පර්ශකය', 'tangent']]),
                    self::text(['වෘත්තයේ දාරයේ කොටසක්?', 'Part of the edge of a circle?'], ['චාපය', 'arc'], [['අරය', 'radius'], ['කේන්ද්‍රය', 'centre'], ['ජ්‍යාය', 'chord']]),
                ]);
            case 'placevalue':
                // The asked-about digit must appear only once and not be 0, so the question has one answer.
                do {
                    $n = $r(10000, 99999);
                    $digits = str_split((string) $n);
                    $i = $r(0, 3);
                } while ($digits[$i] === '0' || substr_count((string) $n, $digits[$i]) > 1);
                $value = (int) $digits[$i] * 10 ** (4 - $i);
                return self::num(["{$digits[$i]} හි ස්ථානීය අගය: ".number_format($n), "Value of the digit {$digits[$i]} in ".number_format($n)], $value, '', true);
            case 'wholeops':
                $a = $r(12, 99); $b = $r(3, 12);
                return $pick([
                    self::num("{$a} × {$b}", $a * $b),
                    self::num(($a * $b)." ÷ {$b}", $a),
                    self::num("{$a} + ".($b * 7).' − '.$b, $a + 6 * $b),
                    self::num("{$b} × ({$a} − {$b})", $b * ($a - $b)),
                ]);
            case 'time':
                $h1 = $r(1, 5); $m1 = $r(1, 11) * 5; $h2 = $r(1, 3); $m2 = $r(1, 11) * 5;
                $total = ($h1 + $h2) * 60 + $m1 + $m2;
                return $pick([
                    self::text(["{$h1} h {$m1} min + {$h2} h {$m2} min", "{$h1} h {$m1} min + {$h2} h {$m2} min"], self::hm($total),
                        [self::hm($total + 10), self::hm($total - 15), self::hm($total + 60)]),
                    self::num(["{$h1} h {$m1} min = ? min", "{$h1} h {$m1} min = ? min"], $h1 * 60 + $m1, 'min'),
                    self::text(['14:35 = ?', '14:35 in 12-hour time?'], ['2:35 p.m.', '2:35 p.m.'], [['4:35 p.m.', '4:35 p.m.'], ['2:35 a.m.', '2:35 a.m.'], ['12:35 p.m.', '12:35 p.m.']]),
                ]);
            case 'rounding':
                $n = $r(1000, 9999);
                $place = $pick([10, 100, 1000]);
                $label = [10 => ['දහයට', 'ten'], 100 => ['සියයට', 'hundred'], 1000 => ['දහසට', 'thousand']][$place];
                return self::num(["{$n} ආසන්න {$label[0]} වටයන්න", "Round {$n} to the nearest {$label[1]}"], (int) (round($n / $place) * $place));
            case 'angles':
                $angle = $pick([$r(10, 85), 90, $r(95, 175), $r(185, 350)]);
                $type = self::angleType($angle);
                return self::text(["{$angle}° කෝණය?", "A {$angle}° angle is…"], $type, array_values(array_filter(self::ANGLE_TYPES, fn ($t) => $t !== $type)));
            case 'complementary':
                $x = $r(15, 75);
                return $pick([self::num(["{$x}° හි අනුපූරක කෝණය?", "Complement of {$x}°?"], 90 - $x, '°'), self::num(["{$x}° හි පරිපූරක කෝණය?", "Supplement of {$x}°?"], 180 - $x, '°')]);
            case 'directions':
                $dirs = [['උතුර', 'North'], ['නැගෙනහිර', 'East'], ['දකුණ', 'South'], ['බටහිර', 'West']];
                $start = $r(0, 3); $turns = $r(1, 3);
                $turn = $turns * 90;
                $end = $dirs[($start + $turns) % 4];
                return self::text(["{$dirs[$start][0]} සිට දක්ෂිණාවර්තව {$turn}°", "Face {$dirs[$start][1]}, turn {$turn}° clockwise"], $end,
                    array_values(array_filter($dirs, fn ($d) => $d !== $end)));
            case 'fractions':
                $d = $r(3, 9); $a = $r(1, $d - 2); $b = $r(1, $d - $a - 1); $k = $r(2, 4);
                return $pick([
                    self::frac("{$a}/{$d} + {$b}/{$d}", $a + $b, $d),
                    self::frac(($a * $k).'/'.($d * $k).' සරල කරන්න|Simplify '.($a * $k).'/'.($d * $k), $a, $d),
                    self::frac("{$a}/{$d} × ".($g >= 8 ? "{$b}/{$d}" : '2'), $g >= 8 ? $a * $b : 2 * $a, $g >= 8 ? $d * $d : $d),
                    self::frac(($a + $b)."/{$d} − {$b}/{$d}", $a, $d),
                ]);
            case 'decimals':
                $x = $r(11, 89) / 10; $y = $r(11, 99) / 100;
                return $pick([
                    self::num(self::dec($x).' + '.self::dec($y), $x + $y),
                    self::num(self::dec($x).' × 10', $x * 10),
                    self::num(self::dec($x).' ÷ 10', $x / 10),
                    self::num([($n = $r(1, 9)).'/10 දශම ලෙස', "{$n}/10 as a decimal"], $n / 10),
                ]);
            case 'factors':
                $a = $r(2, 9) * $r(2, 6); $b = $r(2, 9) * $r(2, 6);
                return $pick([
                    self::num(["{$a}, {$b} හි මහා පොදු සාධකය", "HCF of {$a} and {$b}"], self::gcd($a, $b)),
                    self::num(["{$a}, {$b} හි කුඩා පොදු ගුණාකාරය", "LCM of {$a} and {$b}"], $a * $b / self::gcd($a, $b)),
                    self::text(['ප්‍රථමක සංඛ්‍යාව කුමක්ද?', 'Which is a prime number?'], (string) $pick([7, 11, 13, 17, 19, 23, 29, 31]), ['9', '15', '21', '27', '33', '49']),
                ]);
            case 'planefig':
                $shapes = [['ත්‍රිකෝණය', 'triangle', 3], ['චතුරස්‍රය', 'quadrilateral', 4], ['පංචාස්‍රය', 'pentagon', 5], ['ෂඩස්‍රය', 'hexagon', 6], ['අෂ්ටාස්‍රය', 'octagon', 8]];
                $s = $pick($shapes);
                $side = $r(3, 15);
                return $pick([
                    self::num(["{$s[0]}ට පාද කීයද?", 'How many sides does '.self::an($s[1]).' have?'], $s[2]),
                    self::num(["පාදය {$side} cm සවිධි {$s[0]}යේ පරිමිතිය", "Perimeter of a regular {$s[1]} with side {$side} cm"], $s[2] * $side, 'cm'),
                    self::num(["{$s[0]}යේ විකර්ණ කීයද?", 'How many diagonals does '.self::an($s[1]).' have?'], $s[2] * ($s[2] - 3) / 2),
                    self::text(['පාද 4ම සමාන, කෝණ 90°', '4 equal sides and 4 right angles'], ['සමචතුරස්‍රය', 'square'], [['රොම්බසය', 'rhombus'], ['සෘජුකෝණාස්‍රය', 'rectangle'], ['ත්‍රපීසියම', 'trapezium']]),
                    self::text(['සමාන්තර පාද යුගල එකක් පමණක්', 'Exactly one pair of parallel sides'], ['ත්‍රපීසියම', 'trapezium'], [['සමාන්තරාස්‍රය', 'parallelogram'], ['සමචතුරස්‍රය', 'square'], ['රොම්බසය', 'rhombus']]),
                    self::text(['පාද 4ම සමාන, කෝණ 90° නොවේ', '4 equal sides, angles not 90°'], ['රොම්බසය', 'rhombus'], [['සමචතුරස්‍රය', 'square'], ['සෘජුකෝණාස්‍රය', 'rectangle'], ['සරුංගලය', 'kite']]),
                ]);
            case 'patterns':
                $start = $r(1, 20); $step = $r(2, 12);
                if ($g >= 8 && random_int(0, 3) === 0) {
                    $from = $r(1, 6);
                    $kind = $pick([['වර්ග', 'square', fn ($i) => $i * $i], ['ත්‍රිකෝණ', 'triangular', fn ($i) => intdiv($i * ($i + 1), 2)]]);
                    $seq = array_map($kind[2], range($from, $from + 3));
                    return self::num(["ඊළඟ {$kind[0]} සංඛ්‍යාව: ".implode(', ', $seq).', …', "Next {$kind[1]} number: ".implode(', ', $seq).', …'], $kind[2]($from + 4));
                }
                $seq = array_map(fn ($i) => $start + $i * $step, range(0, 3));
                $term = $r(6, 15);
                return $pick([
                    self::num(['ඊළඟ පදය: '.implode(', ', $seq).', …', 'Next term: '.implode(', ', $seq).', …'], $start + 4 * $step),
                    self::num(['ඊළඟ පදය: '.implode(', ', array_reverse($seq)).', …', 'Next term: '.implode(', ', array_reverse($seq)).', …'], $start - $step),
                    ...($g >= 8 ? [self::num(["{$term} වන පදය: ".implode(', ', $seq).', …', "Term {$term} of ".implode(', ', $seq).', …'], $start + ($term - 1) * $step),
                        self::text(['සාධාරණ පදය: '.implode(', ', $seq).', …', 'General term of '.implode(', ', $seq).', …'], "{$step}n ".self::signed($start - $step),
                            [($step + 1).'n '.self::signed($start - $step - 1), "{$start}n ".self::signed($step - $start), "{$step}n ".self::signed($start)])] : []),
                ]);
            case 'length':
                $n = $r(2, 95);
                return $pick([
                    self::num(["{$n} m = ? cm", "{$n} m = ? cm"], $n * 100),
                    self::num(["{$n}0 mm = ? cm", "{$n}0 mm = ? cm"], $n),
                    self::num(["{$n} l = ? ml", "{$n} l = ? ml"], $n * 1000),
                    self::num([($n * 1000).' m = ? km', ($n * 1000).' m = ? km'], $n),
                ]);
            case 'mass':
                $n = $r(2, 40);
                return $pick([self::num(["{$n} kg = ? g", "{$n} kg = ? g"], $n * 1000), self::num([($n * 500).' g = ? kg', ($n * 500).' g = ? kg'], $n / 2),
                    self::num(["{$n} kg 250 g = ? g", "{$n} kg 250 g = ? g"], $n * 1000 + 250)]);
            case 'solids':
                $solids = [['ඝනකය', 'cube', 6, 12, 8], ['ඝනකාභය', 'cuboid', 6, 12, 8], ['ත්‍රිකෝණ ප්‍රිස්මය', 'triangular prism', 5, 9, 6], ['සමචතුරස්‍ර පිරමීඩය', 'square pyramid', 5, 8, 5], ['චතුස්තලය', 'tetrahedron', 4, 6, 4]];
                $s = $pick($solids); $what = $r(0, 2);
                $names = [['මුහුණත්', 'faces'], ['දාර', 'edges'], ['ශීර්ෂ', 'vertices']][$what];
                return self::num(["{$s[0]}: {$names[0]} කීයද?", "How many {$names[1]} does ".self::an($s[1]).' have?'], $s[2 + $what]);
            case 'algebra':
                $x = $r(2, 9); $a = $r(2, 7); $b = $r(1, 12);
                return $pick([
                    self::num(["x = {$x} නම් {$a}x + {$b}", "If x = {$x}, {$a}x + {$b} = ?"], $a * $x + $b),
                    self::text(["{$a}x + {$b}x", "Simplify {$a}x + {$b}x"], ($a + $b).'x', [($a * $b).'x', ($a + $b).'x²', "{$a}{$b}x"]),
                    self::text(["{$a}(x + {$b})", "Expand {$a}(x + {$b})"], "{$a}x + ".($a * $b), ["{$a}x + {$b}", 'x + '.($a * $b), ($a + $b).'x']),
                ]);
            case 'ratio':
                $a = $r(1, 5); $b = $r(1, 5); $k = $r(2, 6);
                if ($a === $b) { $b++; }
                $total = ($a + $b) * $k * 10;
                return $pick([
                    self::text([($a * $k).' : '.($b * $k).' සරල කරන්න', 'Simplify '.($a * $k).' : '.($b * $k)], self::ratio($a, $b), [self::ratio($b, $a), self::ratio($a + 1, $b), self::ratio($a * 2, $b + 1)]),
                    self::num(["Rs. {$total}, {$a} : {$b} ලෙස බෙදූ විට විශාල කොටස", "Share Rs. {$total} in {$a} : {$b}. Larger part?"], max($a, $b) * $k * 10),
                ]);
            case 'data':
                $list = array_map(fn () => random_int(2, 12), range(1, 5));
                sort($list);
                $mean = array_sum($list) / 5;
                $which = is_int($mean) || fmod($mean, 1) === 0.0 ? $r(0, 2) : $r(1, 2);
                return [
                    self::num(['මධ්‍යන්‍යය: '.implode(', ', $list), 'Mean of '.implode(', ', $list)], $mean),
                    self::num(['මධ්‍යස්ථය: '.implode(', ', $list), 'Median of '.implode(', ', $list)], $list[2]),
                    self::num(['පරාසය: '.implode(', ', $list), 'Range of '.implode(', ', $list)], $list[4] - $list[0]),
                ][$which];
            case 'indices':
                $b = $r(2, 9); $e = $b <= 3 ? $r(2, 5) : $r(2, 3); $m = $r(2, 7); $n = $r(2, 6);
                $x = $pick(['a', 'x', 'y', 'p', 'm']);
                $items = [self::num("{$b}".self::sup($e), $b ** $e)];
                if ($g >= 7) { // index laws from Grade 7
                    $items[] = self::text("{$x}".self::sup($m)." × {$x}".self::sup($n), $x.self::sup($m + $n), [$x.self::sup($m * $n), $x.self::sup(abs($m - $n) ?: 1), '2'.$x.self::sup($m + $n)]);
                    $items[] = self::text("({$x}".self::sup($m).')'.self::sup($n), $x.self::sup($m * $n), [$x.self::sup($m + $n), $x.self::sup($m), $x.self::sup($n)]);
                    $items[] = self::text("{$x}".self::sup($m + $n)." ÷ {$x}".self::sup($n), $x.self::sup($m), [$x.self::sup($m + 2 * $n), $x.self::sup(($m + $n) * $n), $x.self::sup($n)]);
                    $items[] = self::num(["{$b}".self::sup($m)." × {$b}".self::sup($n)." = {$b}ⁿ, n = ?", "{$b}".self::sup($m)." × {$b}".self::sup($n)." = {$b}ⁿ. n = ?"], $m + $n);
                }
                if ($g >= 9) { // zero and negative indices
                    $items[] = self::num("{$b}⁰", 1);
                    $items[] = self::text("{$b}⁻".self::sup($e), "1/".($b ** $e), ['−'.($b ** $e), '1/'.($b * $e), (string) ($b ** $e)]);
                }
                return $pick($items);
            case 'area':
                $l = $r(3, 15); $w = $r(2, 12);
                return $pick([
                    self::num(["දිග {$l} cm, පළල {$w} cm සෘජුකෝණාස්‍රයේ වර්ගඵලය", "Area of a {$l} cm × {$w} cm rectangle"], $l * $w, 'cm²'),
                    self::num(['පාදම '.(2 * $l)." cm, උස {$w} cm ත්‍රිකෝණයේ වර්ගඵලය", 'Triangle: base '.(2 * $l)." cm, height {$w} cm. Area?"], $l * $w, 'cm²'),
                    self::num(["පාදය {$w} cm සමචතුරස්‍රයේ වර්ගඵලය", "Area of a square with side {$w} cm"], $w * $w, 'cm²'),
                ]);
            case 'perimeter':
                $l = $r(3, 20); $w = $r(2, 15);
                return $pick([self::num(["{$l} cm × {$w} cm සෘජුකෝණාස්‍රයේ පරිමිතිය", "Perimeter of a {$l} cm × {$w} cm rectangle"], 2 * ($l + $w), 'cm'),
                    self::num(["පාදය {$l} cm සමපාද ත්‍රිකෝණයේ පරිමිතිය", "Perimeter of an equilateral triangle, side {$l} cm"], 3 * $l, 'cm')]);
            case 'symmetry':
                // [Sinhala, English, lines of symmetry, order of rotational symmetry]
                $s = $pick([['සමචතුරස්‍රය', 'square', 4, 4], ['සෘජුකෝණාස්‍රය', 'rectangle', 2, 2], ['සමපාද ත්‍රිකෝණය', 'equilateral triangle', 3, 3],
                    ['සමද්විපාද ත්‍රිකෝණය', 'isosceles triangle', 1, 1], ['විෂමපාද ත්‍රිකෝණය', 'scalene triangle', 0, 1], ['සවිධි පංචාස්‍රය', 'regular pentagon', 5, 5],
                    ['සවිධි ෂඩස්‍රය', 'regular hexagon', 6, 6], ['සවිධි අෂ්ටාස්‍රය', 'regular octagon', 8, 8], ['සවිධි දසාස්‍රය', 'regular decagon', 10, 10],
                    ['රොම්බසය', 'rhombus', 2, 2], ['සමාන්තරාස්‍රය', 'parallelogram', 0, 2], ['සරුංගලය', 'kite', 1, 1], ['සමද්විපාද තුන්නාසය', 'isosceles trapezium', 1, 1]]);
                $letter = $pick([['A', 1], ['B', 1], ['C', 1], ['D', 1], ['E', 1], ['H', 2], ['I', 2], ['K', 1], ['M', 1], ['O', 2], ['T', 1], ['U', 1], ['V', 1],
                    ['W', 1], ['X', 2], ['Y', 1], ['F', 0], ['G', 0], ['J', 0], ['L', 0], ['N', 0], ['P', 0], ['Q', 0], ['R', 0], ['S', 0], ['Z', 0]]);
                $sides = $r(3, 12);
                return $pick([
                    self::num(["{$s[0]}: සමමිති අක්ෂ කීයද?", 'Lines of symmetry of '.self::an($s[1]).'?'], $s[2]),
                    self::num(["{$s[0]}: භ්‍රමණ සමමිති ගණය?", 'Order of rotational symmetry of '.self::an($s[1]).'?'], $s[3]),
                    self::num(["'{$letter[0]}' අකුරේ සමමිති අක්ෂ", "Lines of symmetry in the letter '{$letter[0]}'"], $letter[1]),
                    self::num(["සමමිති අක්ෂ {$sides} ක් ඇති සවිධි බහුඅස්‍රයක පාද ගණන?", "A regular polygon has {$sides} lines of symmetry. How many sides?"], $sides),
                    self::num(["පාද {$sides} ක සවිධි බහුඅස්‍රයක සමමිති අක්ෂ?", "Lines of symmetry of a regular polygon with {$sides} sides?"], $sides),
                ]);
            case 'sets':
                $a = $r(5, 15); $b = $r(5, 15); $both = $r(1, min($a, $b) - 1);
                return $pick([
                    self::num(["n(A) = {$a}, n(B) = {$b}, n(A∩B) = {$both}. n(A∪B)?", "n(A) = {$a}, n(B) = {$b}, n(A∩B) = {$both}. n(A∪B)?"], $a + $b - $both),
                    self::num(['A = {1, 2, 3, '.$r(4, 9).'}. n(A)?', 'A = {1, 2, 3, '.$r(4, 9).'}. n(A)?'], 4),
                    self::text('{2, 4, 6} ∩ {4, 6, 8}', '{4, 6}', ['{2, 4, 6, 8}', '{2, 8}', '{6}']),
                ]);
            case 'parallel':
                $x = $r(35, 145);
                $kind = $pick([['අනුරූප', 'corresponding', $x], ['ඒකාන්තර', 'alternate', $x], ['මිත්‍ර', 'co-interior', 180 - $x]]);
                return self::num(["සමාන්තර රේඛා: කෝණය {$x}°. {$kind[0]} කෝණය?", "Parallel lines: one angle is {$x}°. The {$kind[1]} angle?"], $kind[2], '°');
            case 'integers':
                $a = $r(-15, 15); $b = $r(-15, 15);
                return $pick([self::num(self::s($a).' + '.self::s($b), $a + $b), self::num(self::s($a).' − '.self::s($b), $a - $b),
                    self::num(self::s($c = ($r(-9, 9) ?: 3)).' × '.self::s($e = ($b ?: -4)), $c * $e)]);
            case 'equations':
                $x = $r(1, 12) * ($g >= 8 && random_int(0, 3) === 0 ? -1 : 1); $a = $r(2, 9); $b = $r(1, 20);
                return $pick([self::num("{$a}x + {$b} = ".($a * $x + $b).'. x = ?', $x), self::num("x/{$a} = {$x}. x = ?", $a * $x),
                    self::num("{$a}(x − {$b}) = ".($a * ($x - $b)).'. x = ?', $x)]);
            case 'sqrt':
                $n = $r(2, $big ? 30 : 20); $p = $r(1, 9); $q = $r($p + 1, 12);
                return $pick([self::num('√'.($n * $n), $n), self::num("{$n}²", $n * $n),
                    self::text(['√'.($n * $n + 3).' ආසන්න පූර්ණ සංඛ්‍යාව', 'Nearest whole number to √'.($n * $n + 3)], (string) $n, [(string) ($n + 1), (string) ($n - 1), (string) ($n * 2)]),
                    self::text(['√'.($n * $n + 1).' පිහිටන්නේ කුමන පූර්ණ සංඛ්‍යා දෙක අතරද?', '√'.($n * $n + 1).' lies between…'], "{$n} and ".($n + 1),
                        [($n - 1)." and {$n}", ($n + 1).' and '.($n + 2), ($n * 2).' and '.($n * 2 + 1)]),
                    self::num('√'.self::dec(($p / 10) ** 2), $p / 10),
                    self::text('√('.($p * $p).'/'.($q * $q).')', "{$p}/{$q}", [($p * $p)."/{$q}", "{$q}/{$p}", "{$p}/".($q * $q)]),
                ]);
            case 'triangles':
                $a = $r(30, 80); $b = $r(20, 90);
                return $pick([
                    self::num(["ත්‍රිකෝණයක කෝණ {$a}°, {$b}°. තුන්වන කෝණය?", "A triangle has angles {$a}° and {$b}°. Third angle?"], 180 - $a - $b, '°'),
                    self::text(['පාද තුනම සමාන ත්‍රිකෝණය', 'A triangle with three equal sides'], ['සමපාද', 'equilateral'], [['සමද්විපාද', 'isosceles'], ['විෂමපාද', 'scalene'], ['සෘජුකෝණී', 'right-angled']]),
                    self::num(["බාහිර කෝණය = {$a}° + {$b}°", "Exterior angle opposite {$a}° and {$b}°?"], $a + $b, '°'),
                ]);
            case 'percentage':
                $p = $pick([5, 10, 12, 15, 20, 25, 40, 50, 75]); $n = $r(2, 20) * 20;
                return $pick([
                    self::num(["{$n} න් {$p}%", "{$p}% of {$n}"], $p * $n / 100),
                    self::num(["Rs. {$n} ක් {$p}% කින් වැඩි කළ විට", "Rs. {$n} increased by {$p}%"], $n * (100 + $p) / 100),
                    self::num(['3/4 = ?%', '3/4 as a percentage'], 75, '%'),
                ]);
            case 'volume':
                $l = $r(2, 10); $w = $r(2, 8); $h = $r(2, 6);
                return $pick([self::num(["{$l} cm × {$w} cm × {$h} cm ඝනකාභයේ පරිමාව", "Volume of a {$l} × {$w} × {$h} cm cuboid"], $l * $w * $h, 'cm³'),
                    self::num(["පාදය {$w} cm ඝනකයේ පරිමාව", "Volume of a cube with side {$w} cm"], $w ** 3, 'cm³'),
                    self::num([($l * 1000).' cm³ = ? l', ($l * 1000).' cm³ = ? litres'], $l)]);
            case 'cartesian':
                $x = $r(-6, 6) ?: 2; $y = $r(-6, 6) ?: -3;
                $q = $x > 0 ? ($y > 0 ? 1 : 4) : ($y > 0 ? 2 : 3);
                return $pick([
                    self::num(['('.$x.', '.$y.') පිහිටන චතුර්ථකය', 'Quadrant of ('.$x.', '.$y.')'], $q),
                    self::text(["(".(2 * $x).', '.(2 * $y).') සහ (0, 0) හි මධ්‍ය ලක්ෂ්‍යය', 'Midpoint of (0, 0) and ('.(2 * $x).', '.(2 * $y).')'], "({$x}, {$y})", ["({$y}, {$x})", '('.(2 * $x).", {$y})", '('.(-$x).', '.(-$y).')']),
                ]);
            case 'probability':
                $k = $r(1, 5);
                return $pick([
                    self::frac(["දාදු කැටයක {$k} ට වඩා වැඩි අගයක්", "P(a die shows more than {$k})"], 6 - $k, 6),
                    self::frac(['කාසියක් උඩ දැමූ විට "සිරස"', 'P(heads) when tossing a coin'], 1, 2),
                    self::frac(["කාඩ් 10 කින් රතු {$k} ක්. P(රතු)", "{$k} red cards out of 10. P(red)"], $k, 10),
                    self::frac(["රතු බෝල {$k}, නිල් බෝල ".($k + 3).". P(නිල්)", "{$k} red and ".($k + 3).' blue balls. P(blue)'], $k + 3, 2 * $k + 3),
                    self::frac(['දාදු කැටයක ඉරට්ටේ සංඛ්‍යාවක්', 'P(an even number on a die)'], 1, 2),
                    self::frac(['අකුරු '.($k + 5)." න් ස්වර {$k}. P(ස්වර)", "{$k} vowels among ".($k + 5).' letters. P(vowel)'], $k, $k + 5),
                ]);
            case 'binary':
                $n = $r(3, 127);
                return $pick([self::num([decbin($n).'₂ = ?', decbin($n).'₂ in base ten'], $n), self::text(["{$n} දෙකේ පාදයෙන්", "{$n} in binary"], decbin($n).'₂',
                    [decbin($n + 1).'₂', decbin($n - 1).'₂', decbin($n ^ 2).'₂'])]);
            case 'axioms':
                $a = $r(2, 9); $b = $r(2, 9);
                return self::text(["a = {$a} නම් a + {$b} = ?", "If a = b and b = {$a}, then a + {$b} = ?"], (string) ($a + $b), [(string) ($a * $b), (string) $a, (string) ($a + $b + 1)]);
            case 'calculator':
                $a = $r(2, 9); $b = $r(2, 9); $c = $r(2, 9);
                return $pick([self::num("{$a} + {$b} × {$c}", $a + $b * $c), self::num("({$a} + {$b}) × {$c}", ($a + $b) * $c), self::num(($a * $c)." ÷ {$c} + {$b}", $a + $b)]);
            case 'scinot':
                $m = $r(11, 99); $e = $r(3, 7);
                $value = $m * 10 ** ($e - 1);
                return self::text([number_format($value).' විද්‍යාත්මක අංකනයෙන්', number_format($value).' in scientific notation'],
                    self::dec($m / 10).' × 10'.self::sup($e), [self::dec($m / 10).' × 10'.self::sup($e - 1), $m.' × 10'.self::sup($e), self::dec($m / 10).' × 10'.self::sup($e + 1)]);
            case 'loci':
                return $pick([
                    self::text(['ලක්ෂ්‍ය දෙකකට සමදුරින් ඇති ලක්ෂ්‍යවල පථය', 'Locus of points equidistant from two points'], ['ලම්බ සමච්ඡේදකය', 'perpendicular bisector'], [['කෝණ සමච්ඡේදකය', 'angle bisector'], ['වෘත්තය', 'circle'], ['සමාන්තර රේඛාව', 'parallel line']]),
                    self::text(['ලක්ෂ්‍යයකට නියත දුරින් ඇති පථය', 'Locus of points a fixed distance from a point'], ['වෘත්තය', 'circle'], [['සරල රේඛාව', 'straight line'], ['කෝණ සමච්ඡේදකය', 'angle bisector'], ['ත්‍රිකෝණය', 'triangle']]),
                    self::text(['රේඛා දෙකකට සමදුරින් ඇති පථය', 'Locus equidistant from two crossing lines'], ['කෝණ සමච්ඡේදකය', 'angle bisector'], [['ලම්බ සමච්ඡේදකය', 'perpendicular bisector'], ['වෘත්තය', 'circle'], ['ස්පර්ශකය', 'tangent']]),
                    self::text(['සරල රේඛාවකට නියත දුරින් ඇති පථය', 'Locus a fixed distance from a straight line'], ['සමාන්තර රේඛා යුගලය', 'pair of parallel lines'], [['වෘත්තය', 'circle'], ['කෝණ සමච්ඡේදකය', 'angle bisector'], ['ලම්බ රේඛාව', 'perpendicular line']]),
                    self::text(['60° කෝණයක් නිර්මාණයට පළමුව අඳින්නේ', 'To construct a 60° angle, first draw'], ['සමපාද ත්‍රිකෝණය', 'an equilateral triangle'], [['සමචතුරස්‍රය', 'a square'], ['ෂඩස්‍රය', 'a hexagon'], ['ලම්බකය', 'a perpendicular']]),
                    self::text(['90° කෝණයක් සමච්ඡේදනය කළ විට', 'Bisecting a 90° angle gives'], '45°', ['30°', '60°', '22.5°']),
                    self::text(['60° කෝණයක් සමච්ඡේදනය කළ විට', 'Bisecting a 60° angle gives'], '30°', ['45°', '15°', '120°']),
                    self::num(['ලක්ෂ්‍යයක සිට '.($dist = $r(2, 9)).' cm දුරින් ඇති පථයේ විෂ්කම්භය', 'Points '.$dist.' cm from a point form a circle. Its diameter?'], 2 * $dist, 'cm'),
                ]);
            case 'circumference':
                $rad = 7 * $r(1, 6);
                return $pick([self::num(["අරය {$rad} cm වෘත්තයේ පරිධිය (π = 22/7)", "Circumference, radius {$rad} cm (π = 22/7)"], 44 * $rad / 7, 'cm'),
                    self::num(["අරය {$rad} cm වෘත්තයේ වර්ගඵලය (π = 22/7)", "Area of a circle, radius {$rad} cm (π = 22/7)"], 22 * $rad * $rad / 7, 'cm²')]);
            case 'pythagoras':
                [$a, $b, $c] = $pick([[3, 4, 5], [6, 8, 10], [5, 12, 13], [8, 15, 17], [9, 12, 15], [7, 24, 25]]);
                return $pick([self::num(["සෘජුකෝණී ත්‍රිකෝණය: {$a}, {$b}. කර්ණය?", "Right triangle with legs {$a} and {$b}. Hypotenuse?"], $c),
                    self::num(["කර්ණය {$c}, පාදයක් {$a}. අනෙක් පාදය?", "Hypotenuse {$c}, one leg {$a}. Other leg?"], $b)]);
            case 'graphs':
                $m = $r(-5, 5) ?: 2; $c = $r(-9, 9);
                $eq = 'y = '.($m === 1 ? '' : ($m === -1 ? '−' : self::s($m, false))).'x'.($c ? ($c > 0 ? " + {$c}" : ' − '.abs($c)) : '');
                return $pick([self::num([$eq.' : අනුක්‍රමණය?', 'Gradient of '.$eq], $m), self::num([$eq.' : y අන්තඃඛණ්ඩය?', 'y-intercept of '.$eq], $c),
                    self::num([$eq.' : x = 2 විට y?', $eq.' : y when x = 2'], 2 * $m + $c)]);
            case 'inequalities':
                $a = $r(2, 9); $b = $r(1, 15);
                return self::text("x + {$b} > ".($a + $b), "x > {$a}", ["x < {$a}", 'x > '.($a + $b), 'x ≥ '.$a]);
            case 'polygon':
                $n = $pick([5, 6, 8, 9, 10, 12]);
                return $pick([self::num(["පාද {$n} බහුඅස්‍රයේ අභ්‍යන්තර කෝණ එකතුව", "Interior angle sum of a {$n}-sided polygon"], ($n - 2) * 180, '°'),
                    self::num(["පාද {$n} සවිධි බහුඅස්‍රයක බාහිර කෝණය", "Exterior angle of a regular {$n}-gon"], 360 / $n, '°')]);
            case 'algfrac':
                $a = $r(2, 5); $b = $a + $r(1, 3);
                return self::text("x/{$a} + x/{$b}", ($a + $b).'x/'.($a * $b), ['2x/'.($a + $b), 'x/'.($a * $b), ($a + $b).'x/'.($a + $b)]);
            case 'binomial':
                $a = $r(1, 7); $b = $r(1, 7);
                return $pick([self::text("(x + {$a})(x + {$b})", 'x² + '.($a + $b).'x + '.($a * $b), ['x² + '.($a * $b).'x + '.($a + $b), 'x² + '.($a * $b), '2x + '.($a + $b)]),
                    self::text("(x + {$a})²", 'x² + '.(2 * $a)."x + ".($a * $a), ['x² + '.($a * $a), 'x² + '."{$a}x + ".($a * $a), '2x + '.(2 * $a)])]);
            case 'factorquad':
                $a = $r(1, 6); $b = $r($a + 1, 9);
                return $pick([
                    self::text('x² + '.($a + $b).'x + '.($a * $b), "(x + {$a})(x + {$b})", ["(x − {$a})(x − {$b})", '(x + '.($a + 1).')(x + '.($b + 1).')', "(x + {$a})(x − {$b})"]),
                    self::text('x² − '.($a * $a), "(x + {$a})(x − {$a})", ["(x − {$a})²", "(x + {$a})²", '(x − '.($a * $a).')(x + 1)']),
                    self::text('x² + '.($b - $a === 1 ? '' : $b - $a).'x − '.($a * $b), "(x − {$a})(x + {$b})", ["(x + {$a})(x − {$b})", "(x − {$a})(x − {$b})", "(x + {$a})(x + {$b})"]),
                ]);
            case 'congruence':
                $cases = [
                    [['පාද තුනම සමානයි', 'All three sides equal'], 'SSS'],
                    [['පාද දෙකක් හා අතර කෝණය සමානයි', 'Two sides and the included angle equal'], 'SAS'],
                    [['කෝණ දෙකක් හා අනුරූප පාදයක් සමානයි', 'Two angles and a corresponding side equal'], 'AAS'],
                    [['සෘජුකෝණී: කර්ණය හා පාදයක් සමානයි', 'Right triangles: hypotenuse and one side equal'], 'RHS'],
                ];
                if (random_int(0, 2) === 0) {
                    $x = $r(3, 15);
                    return self::num(["ΔABC ≡ ΔPQR, AB = {$x} cm. PQ = ?", "ΔABC ≡ ΔPQR and AB = {$x} cm. PQ = ?"], $x, 'cm');
                }
                $c = $pick($cases);
                return self::text([$c[0][0].' — අංගසම අවස්ථාව?', $c[0][1].': which congruence case?'], $c[1], array_values(array_diff(['SSS', 'SAS', 'AAS', 'RHS'], [$c[1]])));
            case 'inverse':
                $w = $r(2, 6); $d = 2 * $r(2, 6); $options = array_values(array_filter([2, 3, 4, 6, 8, 12], fn ($v) => ($w * $d) % $v === 0 && $v !== $w));
                $w2 = $options[array_rand($options)];
                return self::num(["මිනිසුන් {$w} දෙනෙකුට දින {$d}. මිනිසුන් {$w2} ට දින?", "{$w} workers take {$d} days. How many days for {$w2} workers?"], $w * $d / $w2);
            case 'lcmalg':
                $a = $r(2, 6); $b = $r(2, 6);
                return self::text("{$a}x, {$b}x² : LCM", ($a * $b / self::gcd($a, $b)).'x²', [($a * $b).'x³', self::gcd($a, $b).'x', ($a + $b).'x²']);
            case 'logs':
                $b = $pick([2, 3, 4, 5, 10]); $e = $r(1, $b === 10 ? 5 : ($b >= 4 ? 3 : 6)); $f = $r(1, $b === 10 ? 3 : 2);
                $log = 'log'.self::sub($b);
                return $pick([
                    self::num("$log ".($b ** $e), $e),
                    self::num(["$log x = {$e} නම් x?", "If $log x = {$e}, x = ?"], $b ** $e),
                    self::num(["{$b}".self::sup($e).' = '.($b ** $e).' නම් '.$log.' '.($b ** $e).' = ?', 'If '.$b.self::sup($e).' = '.($b ** $e).", then $log ".($b ** $e).' = ?'], $e),
                    self::num("$log ".($b ** $e)." + $log ".($b ** $f), $e + $f),
                    self::num("$log ".($b ** ($e + $f))." − $log ".($b ** $f), $e),
                    self::text('log a + log b', 'log ab', ['log (a + b)', 'log a × log b', 'log (a/b)']),
                    self::text('log a − log b', 'log (a/b)', ['log (a − b)', 'log a ÷ log b', 'log ab']),
                    self::text("{$e} log a", 'log a'.self::sup($e), ["log {$e}a", '(log a)'.self::sup($e), 'log (a + '.$e.')']),
                    self::num("$log 1", 0),
                    self::num("$log $b", 1),
                ]);
            case 'speed':
                $s = $r(4, 18) * 5; $t = $r(2, 5);
                return $pick([self::num(["{$s} km/h ට පැය {$t} ක දුර", "Distance at {$s} km/h for {$t} hours"], $s * $t, 'km'),
                    self::num(['km '.($s * $t)." පැය {$t} කින්: වේගය", ($s * $t)." km in {$t} hours. Speed?"], $s, 'km/h')]);
            case 'ap':
                $a = $r(1, 10); $d = $r(2, 7); $n = $r(5, 15);
                return $pick([self::num(["{$a}, ".($a + $d).', '.($a + 2 * $d).", … : {$n} වන පදය", "{$n}th term of {$a}, ".($a + $d).', '.($a + 2 * $d).', …'], $a + ($n - 1) * $d),
                    self::num(["{$a}, ".($a + $d).', … : පොදු අන්තරය', "Common difference of {$a}, ".($a + $d).', '.($a + 2 * $d).', …'], $d)]);
            case 'gp':
                $a = $r(1, 5); $q = $r(2, 3);
                return $pick([self::num(["{$a}, ".($a * $q).', '.($a * $q * $q).', … ඊළඟ පදය', 'Next term: '."{$a}, ".($a * $q).', '.($a * $q * $q).', …'], $a * $q ** 3),
                    self::num(["{$a}, ".($a * $q).', … : පොදු අනුපාතය', "Common ratio of {$a}, ".($a * $q).', '.($a * $q * $q).', …'], $q)]);
            case 'frequency':
                $f = [$r(2, 6), $r(5, 12), $r(2, 8)];
                return self::text(['පන්ති 0–10: '.$f[0].', 10–20: '.$f[1].', 20–30: '.$f[2].'. මාත පන්තිය?', 'Classes 0–10: '.$f[0].', 10–20: '.$f[1].', 20–30: '.$f[2].'. Modal class?'],
                    ['0–10', '10–20', '20–30'][array_search(max($f), $f)], array_values(array_diff(['0–10', '10–20', '20–30', '30–40'], [['0–10', '10–20', '20–30'][array_search(max($f), $f)]])));
            case 'chords':
                [$d, $half, $rad] = $pick([[3, 4, 5], [4, 3, 5], [6, 8, 10], [8, 6, 10], [5, 12, 13], [12, 5, 13], [9, 12, 15], [8, 15, 17], [15, 8, 17]]);
                return $pick([self::num(["අරය {$rad}, කේන්ද්‍රයේ සිට දුර {$d}. ජ්‍යායේ දිග?", "Radius {$rad}, chord is {$d} from the centre. Chord length?"], 2 * $half),
                    self::num(['ජ්‍යාය '.(2 * $half).", කේන්ද්‍රයේ සිට දුර {$d}. අරය?", 'Chord '.(2 * $half)." long, {$d} from the centre. Radius?"], $rad),
                    self::num(["අරය {$rad}, ජ්‍යාය ".(2 * $half).'. කේන්ද්‍රයේ සිට දුර?', "Radius {$rad}, chord ".(2 * $half).'. Distance from the centre?'], $d)]);
            case 'surface':
                $a = $r(2, 9);
                return $pick([self::num(["පාදය {$a} cm ඝනකයේ පෘෂ්ඨ වර්ගඵලය", "Surface area of a cube with side {$a} cm"], 6 * $a * $a, 'cm²'),
                    self::num(['අරය 7 cm, උස '.($a * 2).' cm සිලින්ඩරයේ වක්‍ර පෘෂ්ඨය (π = 22/7)', 'Curved surface of a cylinder, r = 7 cm, h = '.($a * 2).' cm (π = 22/7)'], 44 * $a * 2, 'cm²')]);
            case 'circleangles':
                $x = $r(20, 80);
                return $pick([self::num(["පරිධියේ කෝණය {$x}°. කේන්ද්‍රයේ කෝණය?", "Angle at the circumference is {$x}°. Angle at the centre?"], 2 * $x, '°'),
                    self::num(['අර්ධ වෘත්තයේ කෝණය', 'Angle in a semicircle'], 90, '°')]);
            case 'cyclic':
                $x = $r(50, 130);
                return self::num(["වෘත්ත චතුරස්‍රයේ කෝණය {$x}°. සම්මුඛ කෝණය?", "Cyclic quadrilateral: one angle {$x}°. Opposite angle?"], 180 - $x, '°');
            case 'tangents':
                $x = $r(20, 70);
                return $pick([self::num(['අරය හා ස්පර්ශකය අතර කෝණය', 'Angle between a radius and the tangent'], 90, '°'),
                    self::num(["බාහිර ලක්ෂ්‍යයේ සිට ස්පර්ශකයක දිග {$x} cm. අනෙක් ස්පර්ශකයේ දිග?", "One tangent from a point is {$x} cm. The other tangent?"], $x, 'cm')]);
            case 'scale':
                $s = $pick([100, 200, 500, 1000]); $cm = $r(2, 9);
                return self::num(["පරිමාණය 1 : {$s}. {$cm} cm = ? m", "Scale 1 : {$s}. {$cm} cm on the drawing = ? m"], $cm * $s / 100, 'm');
            case 'tessellation':
                $t = $pick([[['සමපාද ත්‍රිකෝණ', 'equilateral triangles'], 60, 6], [['සමචතුරස්‍ර', 'squares'], 90, 4], [['සවිධි ෂඩස්‍ර', 'regular hexagons'], 120, 3]]);
                if (random_int(0, 2) > 0) {
                    return random_int(0, 1)
                        ? self::num(["ලක්ෂ්‍යයක හමු වන {$t[0][0]} ගණන", "How many {$t[0][1]} meet at a point in a tessellation?"], $t[2])
                        : self::num(["{$t[0][0]}ක එක් කෝණයක්", "One angle of the {$t[0][1]}?"], $t[1], '°');
                }
                return self::text(['තනිව ටෙසලාකරණය වන සවිධි බහුඅස්‍රය', 'Which regular polygon tessellates on its own?'], ['ෂඩස්‍රය', 'hexagon'], [['පංචාස්‍රය', 'pentagon'], ['අෂ්ටාස්‍රය', 'octagon'], ['සප්තාස්‍රය', 'heptagon']]);
            case 'bearing':
                $b = $r(1, 17) * 10;
                return self::text(["දිගංශය {$b}°. ප්‍රතිවිරුද්ධ දිගංශය?", "Bearing {$b}°. Back bearing?"], sprintf('%03d°', $b + 180), [sprintf('%03d°', 360 - $b), sprintf('%03d°', $b + 90), sprintf('%03d°', abs(180 - $b))]);
            case 'real':
                $n = $pick([2, 3, 5, 6, 7, 10, 11]); $k = $pick(array_values(array_diff([2, 3, 4, 5, 6], [$n])));
                $a = $r(1, 7); $b = $r(1, 7); $d = $r(1, 8);
                $frac = fn (int $p, int $q) => ($p / self::gcd($p, $q)).'/'.($q / self::gcd($p, $q));
                return $pick([
                    self::text('√'.($k * $k * $n).' සරල කරන්න|Simplify √'.($k * $k * $n), "{$k}√{$n}", [($k * $k)."√{$n}", "{$n}√{$k}", "{$k}√".($n + 1)]),
                    self::text(['අපරිමේය සංඛ්‍යාව?', 'Which is irrational?'], '√'.$n, ['√'.($k * $k), '0.25', '3/7']),
                    self::num("√{$n} × √".($k * $k * $n), $k * $n),
                    self::text("{$k}√{$n} = √?|{$k}√{$n} as a single square root", '√'.($k * $k * $n), ['√'.($k * $n), '√'.($k + $n), '√'.($k * $k + $n)]),
                    self::text("{$a}√{$n} + {$b}√{$n}", ($a + $b)."√{$n}", [($a * $b)."√{$n}", ($a + $b).'√'.(2 * $n), ($a + $b + 1)."√{$n}"]),
                    self::text("0.{$d}̇ භාගයක් ලෙස|0.{$d}̇ as a fraction", $frac($d, 9), [$frac($d, 10), $frac($d, 99), $frac($d + 1, 9)]),
                ]);
            case 'shares':
                $n = $r(2, 10) * 100; $d = $r(1, 6);
                return self::num(["කොටස් {$n} ක්, එකකට ලාභාංශය Rs. {$d}. මුළු ලාභාංශය?", "{$n} shares, dividend Rs. {$d} per share. Total dividend?"], $n * $d, 'Rs.');
            case 'midpoint':
                $c = $r(3, 20) * 2;
                return self::num(["ත්‍රිකෝණයේ පාදයක් {$c} cm. අනෙක් පාද දෙකේ මධ්‍ය ලක්ෂ්‍ය යා කරන රේඛාව?", "Third side {$c} cm. Segment joining the midpoints of the other two sides?"], $c / 2, 'cm');
            case 'similar':
                $k = $r(2, 4); $s = $r(2, 9);
                return self::num(["සමකෝණී ත්‍රිකෝණ, පරිමාණ සාධකය {$k}. පාදය {$s} cm → ?", "Similar triangles, scale factor {$k}. A side of {$s} cm becomes?"], $s * $k, 'cm');
            case 'trig':
                if (random_int(0, 1)) {
                    [$a, $b, $c] = $pick([[3, 4, 5], [5, 12, 13], [8, 15, 17], [7, 24, 25]]);
                    [$fn, $n, $d] = $pick([['sin θ', $a, $c], ['cos θ', $b, $c], ['tan θ', $a, $b]]);
                    return self::frac(["ප්‍රතිමුඛ {$a}, බද්ධ {$b}, කර්ණය {$c}. {$fn}?", "Opposite {$a}, adjacent {$b}, hypotenuse {$c}. {$fn} = ?"], $n, $d);
                }
                [$name, $value] = $pick([['sin 30°', '1/2'], ['cos 60°', '1/2'], ['tan 45°', '1'], ['sin 90°', '1'], ['cos 0°', '1'], ['tan 60°', '√3'], ['sin 60°', '√3/2'], ['cos 30°', '√3/2'], ['sin 0°', '0'], ['cos 90°', '0']]);
                return self::text($name, $value, array_values(array_diff(['1/2', '1', '√3', '√3/2', '0', '√2/2'], [$value])));
            case 'matrices':
                $a = $r(1, 9); $b = $r(1, 9); $c = $r(1, 9); $d = $r(1, 9);
                return $pick([self::num("[{$a} {$b}] + [{$c} {$d}] : පළමු අවයවය|[{$a} {$b}] + [{$c} {$d}]: first element", $a + $c),
                    self::text(['පේළි 2, තීරු 3 න්‍යාසයේ ගණය', 'Order of a matrix with 2 rows and 3 columns'], '2 × 3', ['3 × 2', '2 × 2', '6 × 1'])]);
            case 'parallelogram':
                $x = $r(50, 130);
                return $pick([self::num(["සමාන්තරාස්‍රයේ කෝණයක් {$x}°. සම්මුඛ කෝණය?", "Parallelogram: one angle {$x}°. Opposite angle?"], $x, '°'),
                    self::num(["සමාන්තරාස්‍රයේ කෝණයක් {$x}°. යාබද කෝණය?", "Parallelogram: one angle {$x}°. Adjacent angle?"], 180 - $x, '°')]);
            case 'areaparallel':
                $a = $r(10, 60) * 2;
                return self::num(["එකම පාදම හා සමාන්තර අතර සමාන්තරාස්‍රයේ වර්ගඵලය {$a}. ත්‍රිකෝණය?", "Same base, same parallels: parallelogram area {$a}. Triangle area?"], $a / 2, 'cm²');
            case 'compound':
                $p = $r(1, 20) * 1000; $rate = $pick([5, 10, 20]);
                return $pick([self::num(["Rs. {$p}, {$rate}% වාර්ෂික වැල් පොලියට වසර 2 කට පසු", "Rs. {$p} at {$rate}% compound interest after 2 years"], $p * (1 + $rate / 100) ** 2, 'Rs.'),
                    self::num(["Rs. {$p}, {$rate}% සරල පොලියට වසර 1 ක පොලිය", "Simple interest on Rs. {$p} at {$rate}% for 1 year"], $p * $rate / 100, 'Rs.')]);
            default:
                return self::item('wholeops', $g);
        }
    }

    public const ANGLE_TYPES = [['සුළු කෝණය', 'acute'], ['සෘජු කෝණය', 'right angle'], ['මහා කෝණය', 'obtuse'], ['පරාවර්ත කෝණය', 'reflex']];

    /**
     * Sorting sets: [bins (si, en), items generator returning [label, bin index]].
     * Only topics listed here can use the sorting game.
     */
    public static function sort(string $topic, int $g): ?array
    {
        if (in_array($topic, ModuleTopics::TOPICS, true)) {
            return ModuleTopics::sort($topic);
        }
        $r = fn (int $a, int $b) => random_int($a, $b);
        switch ($topic) {
            case 'angles': case 'complementary': case 'parallel':
                $angle = [$r(5, 89), 90, $r(91, 179), $r(181, 355)][$type = $r(0, 3)];
                return ['bins' => self::ANGLE_TYPES, 'label' => "{$angle}°", 'bin' => $type];
            case 'factors': case 'sqrt': case 'patterns':
                $n = $r(2, 60);
                return ['bins' => [['ප්‍රථමක', 'prime'], ['සංයුක්ත', 'composite']], 'label' => (string) $n, 'bin' => self::isPrime($n) ? 0 : 1];
            case 'fractions': case 'probability':
                $d = $r(3, 12); $n = $r(1, $d - 1);
                $cmp = $n * 2 <=> $d;
                return ['bins' => [['1/2 ට අඩු', 'less than 1/2'], ['1/2 ට සමාන', 'equal to 1/2'], ['1/2 ට වැඩි', 'more than 1/2']], 'label' => "{$n}/{$d}", 'bin' => $cmp + 1];
            case 'integers':
                $n = $r(-30, 30) ?: 7;
                return ['bins' => [['ඍණ', 'negative'], ['ධන', 'positive']], 'label' => self::s($n, false), 'bin' => $n > 0 ? 1 : 0];
            case 'triangles': case 'pythagoras':
                $sets = [[[3, 4, 5], 1], [[5, 12, 13], 1], [[6, 8, 10], 1], [[4, 5, 6], 0], [[5, 6, 7], 0], [[2, 3, 4], 2], [[4, 6, 9], 2], [[7, 8, 9], 0], [[8, 15, 17], 1], [[3, 5, 7], 2]];
                [$sides, $bin] = $sets[array_rand($sets)];
                return ['bins' => [['සුළුකෝණී', 'acute'], ['සෘජුකෝණී', 'right'], ['මහාකෝණී', 'obtuse']], 'label' => implode(', ', $sides), 'bin' => $bin];
            case 'real':
                $items = [['√2', 1], ['√9', 0], ['π', 1], ['0.75', 0], ['√5', 1], ['3/8', 0], ['√16', 0], ['√7', 1], ['−4', 0], ['√3', 1], ['0.3̇', 0]];
                [$label, $bin] = $items[array_rand($items)];
                return ['bins' => [['පරිමේය', 'rational'], ['අපරිමේය', 'irrational']], 'label' => $label, 'bin' => $bin];
            case 'tessellation': case 'polygon':
                $items = [[['ත්‍රිකෝණය', 'triangle'], 0], [['සමචතුරස්‍රය', 'square'], 0], [['ෂඩස්‍රය', 'hexagon'], 0], [['පංචාස්‍රය', 'pentagon'], 1], [['අෂ්ටාස්‍රය', 'octagon'], 1], [['සප්තාස්‍රය', 'heptagon'], 1], [['දශාස්‍රය', 'decagon'], 1]];
                [$label, $bin] = $items[array_rand($items)];
                return ['bins' => [['ටෙසලාකරණය වේ', 'tessellates'], ['නොවේ', 'does not']], 'label' => $label, 'bin' => $bin];
            case 'solids':
                $items = [[['ඝනකය', 'cube'], 0], [['ගෝලය', 'sphere'], 1], [['සිලින්ඩරය', 'cylinder'], 1], [['කේතුව', 'cone'], 1], [['පිරමීඩය', 'pyramid'], 0], [['ප්‍රිස්මය', 'prism'], 0], [['ඝනකාභය', 'cuboid'], 0]];
                [$label, $bin] = $items[array_rand($items)];
                return ['bins' => [['තල මුහුණත් පමණි', 'flat faces only'], ['වක්‍ර පෘෂ්ඨයක් ඇත', 'has a curved surface']], 'label' => $label, 'bin' => $bin];
            case 'cartesian': case 'graphs':
                $x = $r(-9, 9) ?: 3; $y = $r(-9, 9) ?: -2;
                return ['bins' => [['I', 'I'], ['II', 'II'], ['III', 'III'], ['IV', 'IV']], 'label' => "({$x}, {$y})", 'bin' => $x > 0 ? ($y > 0 ? 0 : 3) : ($y > 0 ? 1 : 2)];
            case 'decimals': case 'percentage':
                $p = $r(5, 95);
                $label = [(string) $p.'%', self::dec($p / 100), $p % 5 === 0 ? ($p / 5).'/20' : $p.'/100'][$r(0, 2)];
                return ['bins' => [['අඩකට අඩු', 'less than half'], ['අඩකට වැඩි', 'half or more']], 'label' => $label, 'bin' => $p >= 50 ? 1 : 0];
            default:
                return null;
        }
    }

    /* ---------- builders ---------- */

    private static function prompt(array|string $p): array
    {
        if (is_string($p) && str_contains($p, '|')) {
            return explode('|', $p, 2);
        }

        return is_string($p) ? [$p, $p] : [$p[0], $p[1] === '' ? $p[0] : $p[1]];
    }

    /** Numeric answer with automatic near-miss distractors. */
    private static function num(array|string $p, float|int $answer, string $unit = '', bool $grouped = false): array
    {
        $fmt = fn ($v) => trim(($unit === 'Rs.' ? 'Rs. ' : '').($grouped ? number_format($v) : self::dec($v)).($unit && $unit !== 'Rs.' ? (in_array($unit, ['°', '%'], true) ? $unit : ' '.$unit) : ''));
        $a = $fmt($answer);
        $d = [];
        $abs = abs($answer) ?: 1;
        $steps = $abs >= 1000 ? [$abs / 10, $abs * 9, 100, 1000] : ($abs >= 20 ? [1, 2, 10, $abs / 2, $abs] : [1, 2, 3, 4]);
        foreach ([1, -1, 2, -2, 3, 4, -3] as $i => $sign) {
            $v = $answer + ($sign > 0 ? 1 : -1) * $steps[$i % count($steps)];
            $candidate = $fmt(is_float($v) && fmod($v, 1) !== 0.0 ? round($v, 2) : (int) $v);
            if ($candidate !== $a && ! in_array($candidate, $d, true) && ($answer < 0 || $v >= 0)) {
                $d[] = $candidate;
            }
            if (count($d) === 3) {
                break;
            }
        }

        return ['p' => self::prompt($p), 'a' => $a, 'd' => $d];
    }

    private static function frac(array|string $p, int $n, int $d): array
    {
        $g = self::gcd($n, $d) ?: 1;
        [$n, $d] = [intdiv($n, $g), intdiv($d, $g)];
        $show = fn ($a, $b) => $b === 1 ? (string) $a : "{$a}/{$b}";
        $a = $show($n, $d);
        $wrong = array_values(array_unique(array_filter([$show($n + 1, $d), $show($n, $d + 1), $show($d, $n === 0 ? 1 : $n), $show($n * 2, $d + 2)], fn ($x) => $x !== $a)));

        return ['p' => self::prompt($p), 'a' => $a, 'd' => array_slice($wrong, 0, 3)];
    }

    /** Text answer; answer and distractors may be plain strings or [si, en] pairs (stored as "si|en"). */
    private static function text(array|string $p, array|string $answer, array $distractors): array
    {
        $flat = fn ($x) => is_array($x) ? implode('|', $x) : (string) $x;

        $a = $flat($answer);
        $d = array_values(array_unique(array_filter(array_map($flat, $distractors), fn ($x) => $x !== $a && $x !== '')));

        return ['p' => self::prompt($p), 'a' => $a, 'd' => array_slice($d, 0, 3)];
    }

    private static function an(string $noun): string
    {
        return (preg_match('/^[aeiou]/i', $noun) ? 'an ' : 'a ').$noun;
    }

    private static function angleType(int $angle): array
    {
        return self::ANGLE_TYPES[$angle < 90 ? 0 : ($angle === 90 ? 1 : ($angle < 180 ? 2 : 3))];
    }

    private static function hm(int $minutes): string
    {
        return intdiv($minutes, 60).' h '.($minutes % 60).' min';
    }

    private static function ratio(int $a, int $b): string
    {
        $g = self::gcd($a, $b) ?: 1;

        return ($a / $g).' : '.($b / $g);
    }

    public static function dec(float|int $v): string
    {
        $v = round((float) $v, 3);
        $text = rtrim(rtrim(number_format(abs($v), 3, '.', ''), '0'), '.');

        return ($v < 0 ? '−' : '').$text;
    }

    private static function s(int $n, bool $brackets = true): string
    {
        return $n < 0 ? ($brackets ? '(−'.abs($n).')' : '−'.abs($n)) : (string) $n;
    }

    /** "+ 3", "− 3" or "" for 0, for writing a general term like 3n + 2. */
    private static function signed(int $n): string
    {
        return $n === 0 ? '' : ($n > 0 ? "+ $n" : '− '.abs($n));
    }

    private static function sup(int $n): string
    {
        return strtr((string) $n, ['0' => '⁰', '1' => '¹', '2' => '²', '3' => '³', '4' => '⁴', '5' => '⁵', '6' => '⁶', '7' => '⁷', '8' => '⁸', '9' => '⁹']);
    }

    private static function sub(int $n): string
    {
        return strtr((string) $n, ['0' => '₀', '1' => '₁', '2' => '₂', '3' => '₃', '4' => '₄', '5' => '₅', '6' => '₆', '7' => '₇', '8' => '₈', '9' => '₉']);
    }

    public static function gcd(int $a, int $b): int
    {
        return $b === 0 ? abs($a) : self::gcd($b, $a % $b);
    }

    private static function isPrime(int $n): bool
    {
        if ($n < 2) {
            return false;
        }
        for ($i = 2; $i * $i <= $n; $i++) {
            if ($n % $i === 0) {
                return false;
            }
        }

        return true;
    }
}
