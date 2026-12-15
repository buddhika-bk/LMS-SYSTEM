<?php

namespace App\Domain\Game\MiniGames;

/**
 * Strategy Arena (grades 9–11): a turn-based coordinate puzzle. Move a token from start to target by playing
 * transformation cards (translations, reflections, rotations about the origin) without leaving the board or
 * landing on a blocked point. Grade 9 uses translations and axis reflections; grade 10 adds a 90° rotation;
 * grade 11 adds 180° rotation and reflection in y = x, with longer solutions. Every puzzle is generated from a
 * real solution, so it is always solvable.
 */
final class StrategyArena implements MiniGameDefinition
{
    public const LIMIT = 4;

    public function generate(int $grade): array
    {
        $length = match (true) { $grade <= 9 => 3, $grade === 10 => 4, default => 5 };
        for ($attempt = 0; $attempt < 200; $attempt++) {
            $cards = $this->hand($grade);
            $start = [random_int(-self::LIMIT, self::LIMIT), random_int(-self::LIMIT, self::LIMIT)];
            if ($start === [0, 0]) {
                continue;
            }
            $path = [$start];
            for ($step = 0; $step < $length * 10 && count($path) <= $length; $step++) {
                $next = self::apply($cards[array_rand($cards)], end($path));
                if (self::inBounds($next) && ! in_array($next, $path, true)) {
                    $path[] = $next;
                }
            }
            if (count($path) !== $length + 1) {
                continue;
            }
            $blocked = [];
            while (count($blocked) < 7) {
                $cell = [random_int(-self::LIMIT, self::LIMIT), random_int(-self::LIMIT, self::LIMIT)];
                if (! in_array($cell, $path, true) && ! in_array($cell, $blocked, true)) {
                    $blocked[] = $cell;
                }
            }

            return ['config' => [
                'limit' => self::LIMIT, 'start' => $start, 'target' => end($path), 'blocked' => $blocked,
                'cards' => $cards, 'maxMoves' => $length + 1,
            ], 'secret' => ['solution' => count($path) - 1]];
        }
        throw new \RuntimeException('Could not generate a Strategy Arena puzzle.');
    }

    private function hand(int $grade): array
    {
        $translations = [];
        while (count($translations) < 2) {
            [$dx, $dy] = [random_int(-3, 3), random_int(-3, 3)];
            if (($dx !== 0 || $dy !== 0) && ! in_array([$dx, $dy], $translations, true)) {
                $translations[] = [$dx, $dy];
            }
        }
        $cards = array_map(fn ($t) => ['kind' => 'translate', 'dx' => $t[0], 'dy' => $t[1]], $translations);
        $extra = match (true) {
            $grade <= 9 => ['reflect_x', 'reflect_y'],
            $grade === 10 => ['reflect_x', 'rotate_90'],
            default => ['rotate_90', 'rotate_180', 'reflect_yx'],
        };
        foreach ($extra as $kind) {
            $cards[] = ['kind' => $kind];
        }

        return array_map(fn ($card, $i) => ['id' => 'c'.($i + 1), ...$card], $cards, array_keys($cards));
    }

    /** @param array{kind: string, dx?: int, dy?: int} $card */
    public static function apply(array $card, array $point): array
    {
        [$x, $y] = $point;

        return match ($card['kind']) {
            'translate' => [$x + $card['dx'], $y + $card['dy']],
            'reflect_x' => [$x, -$y],
            'reflect_y' => [-$x, $y],
            'rotate_90' => [$y, -$x],
            'rotate_180' => [-$x, -$y],
            'reflect_yx' => [$y, $x],
        };
    }

    private static function inBounds(array $point): bool
    {
        return abs($point[0]) <= self::LIMIT && abs($point[1]) <= self::LIMIT;
    }

    public function evidenceRules(): array
    {
        return ['evidence.moves' => 'required|array|min:1|max:12', 'evidence.moves.*' => 'required|string|max:5'];
    }

    public function validate(array $config, array $secret, array $evidence): ?string
    {
        if (count($evidence['moves']) > $config['maxMoves']) {
            return 'Reach the target within '.$config['maxMoves'].' moves.';
        }
        $cards = collect($config['cards'])->keyBy('id');
        $point = $config['start'];
        foreach ($evidence['moves'] as $id) {
            $card = $cards->get($id) ?? null;
            if (! $card) {
                return 'The submitted moves do not match this board.';
            }
            $point = self::apply($card, $point);
            if (! self::inBounds($point) || in_array($point, $config['blocked'], true)) {
                return 'A move leaves the board or lands on a blocked point.';
            }
        }

        return $point === $config['target'] ? null : 'The token did not reach the target.';
    }
}
