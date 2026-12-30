<?php

namespace App\Domain\Game\MiniGames;

use Illuminate\Support\Str;

/**
 * Equation Match (grades 6–10): pair tiles of equal mathematical value — equivalent fractions, products,
 * decimals, sums, percentages and (grade 9+) powers. Every pair has a distinct value.
 */
final class EquationMatch implements MiniGameDefinition
{
    public const PAIRS = 6;

    public function generate(int $grade): array
    {
        $makers = [
            function () { $a = random_int(2, 9); $b = random_int(2, 9);

                return ["$a × $b", (string) ($a * $b), Rational::of($a * $b)]; },
            function () { $b = random_int(2, 6); $a = random_int(1, $b - 1); $k = random_int(2, 3);

                return ["$a/$b", ($a * $k).'/'.($b * $k), Rational::of($a, $b)]; },
            function () { $n = random_int(1, 9);

                return ["$n/10", '0.'.$n, Rational::of($n, 10)]; },
            function () { $a = random_int(4, 30); $b = random_int(3, 20);

                return ["$a + $b", (string) ($a + $b), Rational::of($a + $b)]; },
        ];
        if ($grade >= 7) {
            $makers[] = function () { $p = [10, 20, 25, 50][random_int(0, 3)]; $n = 20 * random_int(1, 5);

                return ["$p% of $n", (string) ($p * $n / 100), Rational::of($p * $n, 100)]; };
        }
        if ($grade >= 9) {
            $makers[] = function () { $a = random_int(2, 12);

                return ["{$a}²", (string) ($a * $a), Rational::of($a * $a)]; };
        }

        $pairs = [];
        $used = [];
        for ($tries = 0; count($pairs) < self::PAIRS && $tries < 500; $tries++) {
            [$left, $right, $value] = $makers[$tries % count($makers)]();
            if ($left === $right || isset($used[$value])) {
                continue;
            }
            $used[$value] = true;
            $pairs[] = [$left, $right, $value];
        }

        $tiles = [];
        $values = [];
        foreach ($pairs as [$left, $right, $value]) {
            foreach ([$left, $right] as $label) {
                $id = Str::lower(Str::random(10));
                $tiles[] = ['id' => $id, 'label' => $label];
                $values[$id] = $value;
            }
        }
        shuffle($tiles);

        return ['config' => ['tiles' => $tiles, 'pairsRequired' => count($pairs)], 'secret' => ['values' => $values]];
    }

    public function evidenceRules(): array
    {
        return [
            'evidence.pairs' => 'required|array|min:1|max:30',
            'evidence.pairs.*' => 'required|array|size:2',
            'evidence.pairs.*.*' => 'required|string|max:20',
        ];
    }

    public function validate(array $config, array $secret, array $evidence): ?string
    {
        $values = $secret['values'];
        $used = [];
        foreach ($evidence['pairs'] as $pair) {
            [$a, $b] = array_values($pair) + [null, null];
            if (! is_string($a) || ! is_string($b) || $a === $b || ! isset($values[$a], $values[$b]) || isset($used[$a]) || isset($used[$b])) {
                return 'The submitted moves do not match this board.';
            }
            if ($values[$a] !== $values[$b]) {
                return 'A submitted pair does not have equal values.';
            }
            $used[$a] = $used[$b] = true;
        }

        return count($evidence['pairs']) === $config['pairsRequired'] ? null : 'Every pair must be matched to finish.';
    }
}
