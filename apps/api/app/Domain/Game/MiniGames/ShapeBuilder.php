<?php

namespace App\Domain\Game\MiniGames;

/**
 * Shape Builder (grades 6–9): draw a shape on a 10 × 8 grid that meets the target. Grade 6 builds rectangles
 * by area; grade 7 by area and perimeter; grade 8 builds squares and right-angled triangles by area;
 * grade 9 mixes triangles with area-and-perimeter rectangles. Many answers are possible; every one is checked.
 */
final class ShapeBuilder implements MiniGameDefinition
{
    public const WIDTH = 10;

    public const HEIGHT = 8;

    public const ROUNDS = 4;

    public function generate(int $grade): array
    {
        $rounds = [];
        for ($i = 0; $i < self::ROUNDS; $i++) {
            $w = random_int(2, 8);
            $h = random_int(2, 6);
            $rounds[] = match (true) {
                $grade <= 6 => ['shape' => 'rectangle', 'area' => $w * $h],
                $grade === 7 => ['shape' => 'rectangle', 'area' => $w * $h, 'perimeter' => 2 * ($w + $h)],
                $grade === 8 => $i % 2 === 0
                    ? ['shape' => 'square', 'area' => ($s = random_int(2, 7)) * $s]
                    : $this->triangle(),
                default => $i % 2 === 0 ? $this->triangle() : ['shape' => 'rectangle', 'area' => $w * $h, 'perimeter' => 2 * ($w + $h)],
            };
        }

        return ['config' => ['grid' => ['width' => self::WIDTH, 'height' => self::HEIGHT], 'rounds' => $rounds], 'secret' => []];
    }

    private function triangle(): array
    {
        do {
            $w = random_int(2, 9);
            $h = random_int(2, 7);
        } while (($w * $h) % 2 !== 0);

        return ['shape' => 'triangle', 'area' => intdiv($w * $h, 2)];
    }

    public function evidenceRules(): array
    {
        return [
            'evidence.shapes' => 'required|array|size:'.self::ROUNDS,
            'evidence.shapes.*.w' => 'required|integer|between:1,'.self::WIDTH,
            'evidence.shapes.*.h' => 'required|integer|between:1,'.self::HEIGHT,
        ];
    }

    public static function meets(array $round, int $w, int $h): bool
    {
        return match ($round['shape']) {
            'rectangle' => $w * $h === $round['area'] && (! isset($round['perimeter']) || 2 * ($w + $h) === $round['perimeter']),
            'square' => $w === $h && $w * $h === $round['area'],
            'triangle' => $w * $h === 2 * $round['area'],
            default => false,
        };
    }

    public function validate(array $config, array $secret, array $evidence): ?string
    {
        foreach (array_values($evidence['shapes']) as $i => $shape) {
            if (! self::meets($config['rounds'][$i], (int) $shape['w'], (int) $shape['h'])) {
                return 'Shape '.($i + 1).' does not meet its target.';
            }
        }

        return null;
    }
}
