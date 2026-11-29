<?php

namespace App\Domain\Game\MiniGames;

use Illuminate\Support\Str;

/**
 * Number Runner (grades 6–9): each round shows a target value and three gates; steer through the gate whose
 * expression equals the target. Grade 6 uses whole-number operations; grades 7–8 add integers and
 * percentages; grade 9 adds powers and square roots. At least 6 of 8 gates must be correct.
 */
final class NumberRunner implements MiniGameDefinition
{
    public const ROUNDS = 8;

    public const REQUIRED = 6;

    public function generate(int $grade): array
    {
        $rounds = [];
        $correct = [];
        for ($round = 0; $round < self::ROUNDS; $round++) {
            $target = match (true) {
                $grade <= 6 => random_int(6, 60),
                $grade <= 8 => random_int(-20, 20),
                default => [random_int(-20, 30), random_int(2, 12) ** 2][random_int(0, 1)],
            };
            $labels = [];
            $answer = $this->expression($target, $grade, []);
            $labels[] = $answer;
            for ($tries = 0; count($labels) < 3 && $tries < 50; $tries++) {
                $offset = [-10, -3, -2, -1, 1, 2, 3, 10][random_int(0, 7)];
                if ($grade <= 6 && $target + $offset < 1) {
                    continue;
                }
                $label = $this->expression($target + $offset, $grade, $labels);
                if ($label !== null) {
                    $labels[] = $label;
                }
            }
            $gates = collect($labels)->map(fn ($label) => ['id' => Str::lower(Str::random(8)), 'label' => $label]);
            $correct[$round] = $gates[0]['id'];
            $rounds[] = ['target' => $target < 0 ? '−'.abs($target) : (string) $target, 'gates' => $gates->shuffle()->values()->all()];
        }

        return ['config' => ['rounds' => $rounds, 'requiredCorrect' => self::REQUIRED], 'secret' => ['correct' => $correct]];
    }

    /** An expression whose value is exactly $value, using operations suited to the grade. */
    private function expression(int $value, int $grade, array $avoid): ?string
    {
        $s = fn (int $n) => Rational::signed($n);
        $makers = [];
        if ($grade <= 6) {
            if ($value >= 2) {
                $makers[] = function () use ($value) { $a = random_int(1, $value - 1);

                    return "$a + ".($value - $a); };
            }
            $makers[] = function () use ($value) { $b = random_int(2, 20);

                return ($value + $b)." − $b"; };
            $makers[] = function () use ($value) { $b = random_int(2, 9);

                return ($value * $b)." ÷ $b"; };
            $factors = array_values(array_filter(range(2, 9), fn ($f) => $value % $f === 0 && intdiv($value, $f) >= 2));
            if ($factors) {
                $makers[] = function () use ($value, $factors) { $f = $factors[array_rand($factors)];

                    return "$f × ".intdiv($value, $f); };
            }
        } else {
            $makers[] = function () use ($value, $s) { $a = random_int(-15, 15);

                return $s($a).' + '.$s($value - $a); };
            $makers[] = function () use ($value, $s) { $a = random_int(-10, 10);

                return $s($a).' − '.$s($a - $value); };
            $factors = array_values(array_filter([2, 3, 4, 5], fn ($f) => $value !== 0 && $value % $f === 0));
            if ($factors) {
                $makers[] = function () use ($value, $factors, $s) { $f = $factors[array_rand($factors)] * (random_int(0, 1) ? 1 : -1);

                    return $s($f).' × '.$s(intdiv($value, $f)); };
            }
            if ($value > 0) {
                foreach ([10, 20, 25, 50] as $p) {
                    if (($value * 100) % $p === 0 && $value * 100 / $p <= 200) {
                        $makers[] = fn () => "$p% of ".($value * 100 / $p);
                    }
                }
            }
            if ($grade >= 9 && $value > 0) {
                $root = (int) round(sqrt($value));
                if ($root * $root === $value) {
                    $makers[] = fn () => "{$root}²";
                }
                if ($value <= 15) {
                    $makers[] = fn () => '√'.($value * $value);
                }
            }
        }
        for ($tries = 0; $tries < 20; $tries++) {
            $label = $makers[array_rand($makers)]();
            if (! in_array($label, $avoid, true)) {
                return $label;
            }
        }

        return null;
    }

    /** Exact value of a gate label (reduced fraction string), or null if the label is not recognised. */
    public static function value(string $label): ?string
    {
        $text = preg_replace('/\(−(\d+)\)/u', '-$1', trim($label));
        if (preg_match('/^(\d+)% of (\d+)$/u', $text, $m)) {
            return Rational::of((int) $m[1] * (int) $m[2], 100);
        }
        if (preg_match('/^(\d+)²$/u', $text, $m)) {
            return Rational::of((int) $m[1] ** 2);
        }
        if (preg_match('/^√(\d+)$/u', $text, $m)) {
            $root = (int) round(sqrt((int) $m[1]));

            return $root * $root === (int) $m[1] ? Rational::of($root) : null;
        }
        if (preg_match('/^(-?\d+) ([+−×÷]) (-?\d+)$/u', $text, $m)) {
            [$a, $b] = [(int) $m[1], (int) $m[3]];

            return match ($m[2]) {
                '+' => Rational::of($a + $b),
                '−' => Rational::of($a - $b),
                '×' => Rational::of($a * $b),
                '÷' => $b === 0 ? null : Rational::of($a, $b),
            };
        }

        return null;
    }

    public function evidenceRules(): array
    {
        return [
            'evidence.choices' => 'required|array|size:'.self::ROUNDS,
            'evidence.choices.*' => 'present|nullable|string|max:20',
        ];
    }

    public function validate(array $config, array $secret, array $evidence): ?string
    {
        $score = 0;
        foreach (array_values($evidence['choices']) as $round => $gateId) {
            $gates = array_column($config['rounds'][$round]['gates'] ?? [], 'id');
            if ($gateId !== null && ! in_array($gateId, $gates, true)) {
                return 'The submitted moves do not match this course.';
            }
            $score += $gateId === ($secret['correct'][$round] ?? false) ? 1 : 0;
        }

        return $score >= self::REQUIRED ? null : 'Reach at least '.self::REQUIRED.' correct gates to finish.';
    }
}
