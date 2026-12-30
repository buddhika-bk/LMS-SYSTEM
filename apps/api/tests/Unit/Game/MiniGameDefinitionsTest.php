<?php

namespace Tests\Unit\Game;

use App\Domain\Game\MiniGames\NumberRunner;
use App\Domain\Game\MiniGames\Rational;
use App\Domain\Game\MiniGames\ShapeBuilder;
use App\Domain\Game\MiniGames\StrategyArena;
use Tests\TestCase;

/** Grade-specific mechanics for the Phase 6 mini-games (report §8, roadmap phase 6 exit condition). */
class MiniGameDefinitionsTest extends TestCase
{
    public function test_number_runner_has_exactly_one_correct_gate_per_round_with_grade_appropriate_operations(): void
    {
        $seen = [];
        foreach ([6, 7, 8, 9] as $grade) {
            for ($run = 0; $run < 25; $run++) {
                ['config' => $config, 'secret' => $secret] = (new NumberRunner)->generate($grade);
                $this->assertCount(NumberRunner::ROUNDS, $config['rounds']);
                foreach ($config['rounds'] as $i => $round) {
                    $target = Rational::of((int) str_replace('−', '-', $round['target']));
                    $this->assertCount(3, $round['gates']);
                    $this->assertCount(3, array_unique(array_column($round['gates'], 'label')));
                    foreach ($round['gates'] as $gate) {
                        $value = NumberRunner::value($gate['label']);
                        $this->assertNotNull($value, "Unparseable gate {$gate['label']}");
                        $this->assertSame($gate['id'] === $secret['correct'][$i], $value === $target, "Grade $grade gate {$gate['label']} vs {$round['target']}");
                        $seen[$grade][] = $gate['label'];
                    }
                }
            }
        }
        $grade6 = implode(' ', $seen[6]);
        $this->assertStringNotContainsString('−', str_replace(' − ', '', $grade6), 'Grade 6 uses no negative numbers');
        $this->assertStringNotContainsString('%', $grade6);
        $this->assertStringContainsString('(−', implode(' ', $seen[8]), 'Grades 7–8 use integers');
        $this->assertMatchesRegularExpression('/[²√]/u', implode(' ', $seen[9]), 'Grade 9 uses powers or roots');
        $this->assertDoesNotMatchRegularExpression('/[²√]/u', implode(' ', $seen[7]));
    }

    public function test_number_runner_needs_six_of_eight_and_rejects_foreign_gates(): void
    {
        $game = new NumberRunner;
        ['config' => $config, 'secret' => $secret] = $game->generate(6);
        $right = array_values($secret['correct']);
        $wrong = fn (int $round) => collect($config['rounds'][$round]['gates'])->firstWhere('id', '!=', $secret['correct'][$round])['id'];

        $this->assertNull($game->validate($config, $secret, ['choices' => $right]));
        $six = $right;
        $six[0] = $wrong(0);
        $six[1] = null;
        $this->assertNull($game->validate($config, $secret, ['choices' => $six]));
        $five = $six;
        $five[2] = $wrong(2);
        $this->assertNotNull($game->validate($config, $secret, ['choices' => $five]));
        $foreign = $right;
        $foreign[3] = $config['rounds'][4]['gates'][0]['id'];
        $this->assertNotNull($game->validate($config, $secret, ['choices' => $foreign]));
    }

    public function test_shape_builder_targets_progress_by_grade_and_are_always_buildable(): void
    {
        $game = new ShapeBuilder;
        $kinds = [];
        foreach ([6, 7, 8, 9] as $grade) {
            for ($run = 0; $run < 20; $run++) {
                ['config' => $config] = $game->generate($grade);
                foreach ($config['rounds'] as $round) {
                    $kinds[$grade][] = $round['shape'].(isset($round['perimeter']) ? '+p' : '');
                    $solutions = [];
                    foreach (range(1, ShapeBuilder::WIDTH) as $w) {
                        foreach (range(1, ShapeBuilder::HEIGHT) as $h) {
                            if (ShapeBuilder::meets($round, $w, $h)) {
                                $solutions[] = [$w, $h];
                            }
                        }
                    }
                    $this->assertNotEmpty($solutions, "Grade $grade round ".json_encode($round).' has no solution on the grid');
                }
            }
        }
        $this->assertSame(['rectangle'], array_values(array_unique($kinds[6])));
        $this->assertSame(['rectangle+p'], array_values(array_unique($kinds[7])));
        $this->assertEqualsCanonicalizing(['square', 'triangle'], array_values(array_unique($kinds[8])));
        $this->assertEqualsCanonicalizing(['triangle', 'rectangle+p'], array_values(array_unique($kinds[9])));
    }

    public function test_shape_builder_checks_every_shape(): void
    {
        $game = new ShapeBuilder;
        $config = ['rounds' => [
            ['shape' => 'rectangle', 'area' => 12], ['shape' => 'rectangle', 'area' => 12, 'perimeter' => 14],
            ['shape' => 'square', 'area' => 16], ['shape' => 'triangle', 'area' => 6],
        ]];
        $good = [['w' => 2, 'h' => 6], ['w' => 3, 'h' => 4], ['w' => 4, 'h' => 4], ['w' => 3, 'h' => 4]];
        $this->assertNull($game->validate($config, [], ['shapes' => $good]));
        foreach ([[1, ['w' => 2, 'h' => 6]], [2, ['w' => 2, 'h' => 8]], [3, ['w' => 2, 'h' => 3]], [0, ['w' => 3, 'h' => 5]]] as [$index, $shape]) {
            $bad = $good;
            $bad[$index] = $shape;
            $this->assertNotNull($game->validate($config, [], ['shapes' => $bad]), "Round $index should fail");
        }
    }

    public function test_strategy_arena_cards_and_length_scale_with_grade_and_puzzles_are_solvable(): void
    {
        $game = new StrategyArena;
        $expected = [9 => [['translate', 'reflect_x', 'reflect_y'], 4], 10 => [['translate', 'reflect_x', 'rotate_90'], 5], 11 => [['translate', 'rotate_90', 'rotate_180', 'reflect_yx'], 6]];
        foreach ($expected as $grade => [$kinds, $maxMoves]) {
            for ($run = 0; $run < 20; $run++) {
                ['config' => $config, 'secret' => $secret] = $game->generate($grade);
                $this->assertEqualsCanonicalizing($kinds, array_values(array_unique(array_column($config['cards'], 'kind'))));
                $this->assertSame($maxMoves, $config['maxMoves']);
                $this->assertNotContains($config['target'], $config['blocked']);
                $path = $this->solve($config);
                $this->assertNotNull($path, "Grade $grade puzzle is unsolvable");
                $this->assertNull($game->validate($config, $secret, ['moves' => $path]));
            }
        }
    }

    public function test_strategy_arena_rejects_blocked_out_of_bounds_and_long_routes(): void
    {
        $game = new StrategyArena;
        $config = [
            'limit' => 4, 'start' => [1, 1], 'target' => [3, 2], 'maxMoves' => 3, 'blocked' => [[2, 1]],
            'cards' => [['id' => 'c1', 'kind' => 'translate', 'dx' => 1, 'dy' => 0], ['id' => 'c2', 'kind' => 'translate', 'dx' => 0, 'dy' => 1],
                ['id' => 'c3', 'kind' => 'translate', 'dx' => 3, 'dy' => 0], ['id' => 'c4', 'kind' => 'reflect_y']],
        ];
        $this->assertNull($game->validate($config, [], ['moves' => ['c2', 'c1', 'c1']]));
        $this->assertNotNull($game->validate($config, [], ['moves' => ['c1', 'c2', 'c1']]), 'Lands on blocked (2,1)');
        $this->assertNotNull($game->validate($config, [], ['moves' => ['c3', 'c3']]), 'Leaves the board');
        $this->assertNotNull($game->validate($config, [], ['moves' => ['c4', 'c4', 'c2', 'c1']]), 'Too many moves');
        $this->assertNotNull($game->validate($config, [], ['moves' => ['c9']]));
        $this->assertNotNull($game->validate($config, [], ['moves' => ['c2']]), 'Does not reach target');
    }

    /** Breadth-first search for a route within maxMoves. */
    private function solve(array $config): ?array
    {
        $queue = [[$config['start'], []]];
        $seen = [json_encode($config['start']) => true];
        while ($queue) {
            [$point, $moves] = array_shift($queue);
            if ($point === $config['target']) {
                return $moves;
            }
            if (count($moves) >= $config['maxMoves']) {
                continue;
            }
            foreach ($config['cards'] as $card) {
                $next = StrategyArena::apply($card, $point);
                $key = json_encode($next);
                if (abs($next[0]) <= $config['limit'] && abs($next[1]) <= $config['limit'] && ! in_array($next, $config['blocked'], true) && ! isset($seen[$key])) {
                    $seen[$key] = true;
                    $queue[] = [$next, [...$moves, $card['id']]];
                }
            }
        }

        return null;
    }
}
