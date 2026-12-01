<?php

namespace App\Domain\Game\MiniGames;

use Illuminate\Support\Str;

/**
 * Lesson games: one per level (LessonCatalog), built from that lesson's topics (LessonTopics). Three ways to
 * play, each with its own look on the client: pick the answer (balloons, runner, chests, rockets), match
 * pairs (match) and sort into bins (sort). The answer key never leaves the server: the client sends each move
 * to `move()`, which records the first answer per round and reveals whether it was right. Completion is
 * judged only from those recorded moves.
 */
final class LessonGame implements MiniGameDefinition
{
    public const ROUNDS = 8;

    public const REQUIRED = 6;

    public const PAIRS = 6;

    public const SORT_ITEMS = 10;

    public const SORT_REQUIRED = 8;

    public function generate(int $grade): array
    {
        return $this->generateFor($grade, ['style' => 'balloons', 'topics' => ['wholeops'], 'si' => 'ගණිත ක්‍රීඩාව', 'en' => 'Maths game']);
    }

    /** @param array{style: string, topics: list<string>, si?: string, en?: string} $lesson */
    public function generateFor(int $grade, array $lesson): array
    {
        $style = in_array($lesson['style'] ?? '', LessonCatalog::STYLES, true) ? $lesson['style'] : 'balloons';
        $topics = $lesson['topics'] ?: ['wholeops'];
        $base = ['style' => $style, 'title' => ['si' => $lesson['si'] ?? '', 'en' => $lesson['en'] ?? ''], 'topics' => $topics];

        if ($style === 'sort' && LessonTopics::sort($topics[0], $grade) !== null) {
            return $this->sortBoard($grade, $topics, $base);
        }
        if ($style === 'match') {
            return $this->matchBoard($grade, $topics, $base);
        }

        $rounds = [];
        $correct = [];
        $seen = [];
        for ($tries = 0; count($rounds) < self::ROUNDS && $tries < 200; $tries++) {
            $item = LessonTopics::item($topics[$tries % count($topics)], $grade);
            $key = implode('|', $item['p']);
            if (isset($seen[$key]) || count($item['d']) < 2) {
                continue;
            }
            $seen[$key] = true;
            $choices = collect([$item['a'], ...array_slice($item['d'], 0, 3)])->unique()
                ->map(fn ($label) => ['id' => Str::lower(Str::random(8)), 'label' => $label]);
            $correct[] = $choices[0]['id'];
            $rounds[] = ['prompt' => ['si' => $item['p'][0], 'en' => $item['p'][1]], 'choices' => $choices->shuffle()->values()->all()];
        }

        return ['config' => [...$base, 'mode' => 'choice', 'rounds' => $rounds, 'required' => min(self::REQUIRED, count($rounds))],
            'secret' => ['correct' => $correct]];
    }

    private function matchBoard(int $grade, array $topics, array $base): array
    {
        $cards = [];
        $pairOf = [];
        $answers = [];
        $prompts = [];
        for ($tries = 0; count($answers) < self::PAIRS && $tries < 200; $tries++) {
            $item = LessonTopics::item($topics[$tries % count($topics)], $grade);
            $prompt = implode('|', $item['p']);
            if (isset($answers[$item['a']]) || isset($prompts[$prompt])) {
                continue;
            }
            $answers[$item['a']] = $prompts[$prompt] = true;
            $pair = count($answers);
            foreach ([['si' => $item['p'][0], 'en' => $item['p'][1], 'kind' => 'prompt'], ['label' => $item['a'], 'kind' => 'answer']] as $face) {
                $id = Str::lower(Str::random(8));
                $cards[] = ['id' => $id, ...$face];
                $pairOf[$id] = $pair;
            }
        }
        shuffle($cards);

        return ['config' => [...$base, 'style' => 'match', 'mode' => 'match', 'cards' => $cards, 'pairs' => count($answers)], 'secret' => ['pairOf' => $pairOf]];
    }

    private function sortBoard(int $grade, array $topics, array $base): array
    {
        $bins = null;
        $items = [];
        $binOf = [];
        $seen = [];
        $counts = [];
        for ($tries = 0; count($items) < self::SORT_ITEMS && $tries < 300; $tries++) {
            $entry = LessonTopics::sort($topics[0], $grade);
            $bins ??= $entry['bins'];
            $label = is_array($entry['label']) ? implode('|', $entry['label']) : $entry['label'];
            // Keep bins balanced so guessing one bin cannot pass.
            if (isset($seen[$label]) || ($counts[$entry['bin']] ?? 0) >= (int) ceil(self::SORT_ITEMS / max(2, count($bins)) + 1)) {
                continue;
            }
            $seen[$label] = true;
            $counts[$entry['bin']] = ($counts[$entry['bin']] ?? 0) + 1;
            $id = Str::lower(Str::random(8));
            $items[] = ['id' => $id, 'label' => $label];
            $binOf[$id] = $entry['bin'];
        }

        return ['config' => [...$base, 'mode' => 'sort', 'bins' => array_map(fn ($bin) => ['si' => $bin[0], 'en' => $bin[1]], $bins),
            'items' => $items, 'required' => min(self::SORT_REQUIRED, count($items))], 'secret' => ['binOf' => $binOf]];
    }

    /**
     * Apply one move to the attempt state. Only the first answer to a round/item counts; later ones are
     * rejected as already answered. Returns the updated state and the response for the client.
     *
     * @return array{0: array, 1: array}
     */
    public function move(array $state, array $move): array
    {
        $config = $state['config'];
        $secret = $state['secret'];
        $moves = $state['moves'] ?? ['answers' => [], 'matched' => [], 'mistakes' => 0];

        if ($config['mode'] === 'choice') {
            $round = (int) ($move['round'] ?? -1);
            $choice = (string) ($move['choice'] ?? '');
            abort_unless(isset($config['rounds'][$round]) && in_array($choice, array_column($config['rounds'][$round]['choices'], 'id'), true), 422, 'That move does not belong to this game.');
            $correctId = $secret['correct'][$round];
            if (! array_key_exists((string) $round, $moves['answers'])) {
                $moves['answers'][(string) $round] = $choice === $correctId;
                $moves['mistakes'] += $choice === $correctId ? 0 : 1;
            }
            $response = ['correct' => $choice === $correctId, 'answer' => $correctId];
        } elseif ($config['mode'] === 'sort') {
            $item = (string) ($move['item'] ?? '');
            $bin = (int) ($move['bin'] ?? -1);
            abort_unless(isset($secret['binOf'][$item]) && isset($config['bins'][$bin]), 422, 'That move does not belong to this game.');
            $right = $secret['binOf'][$item] === $bin;
            if (! array_key_exists($item, $moves['answers'])) {
                $moves['answers'][$item] = $right;
                $moves['mistakes'] += $right ? 0 : 1;
            }
            $response = ['correct' => $right, 'answer' => $secret['binOf'][$item]];
        } else {
            [$a, $b] = [(string) ($move['a'] ?? ''), (string) ($move['b'] ?? '')];
            abort_unless($a !== $b && isset($secret['pairOf'][$a], $secret['pairOf'][$b]), 422, 'That move does not belong to this game.');
            $right = $secret['pairOf'][$a] === $secret['pairOf'][$b];
            if ($right) {
                $moves['matched'][(string) $secret['pairOf'][$a]] = true;
            } else {
                $moves['mistakes']++;
            }
            $response = ['correct' => $right];
        }
        $state['moves'] = $moves;
        $score = $config['mode'] === 'match' ? count($moves['matched']) : count(array_filter($moves['answers']));

        return [$state, [...$response, 'score' => $score, 'answered' => $config['mode'] === 'match' ? $score : count($moves['answers']), 'mistakes' => $moves['mistakes']]];
    }

    public function evidenceRules(): array
    {
        return [];
    }

    /** Judged from the recorded moves (passed in as evidence by MiniGameService); the client's own claim is ignored. */
    public function validate(array $config, array $secret, array $evidence): ?string
    {
        $moves = ($evidence['moves'] ?? []) + ['answers' => [], 'matched' => []];
        if ($config['mode'] === 'match') {
            return count($moves['matched']) >= $config['pairs'] ? null : 'Match every pair to finish.';
        }
        $total = $config['mode'] === 'sort' ? count($config['items']) : count($config['rounds']);
        if (count($moves['answers']) < $total) {
            return 'Answer every round to finish.';
        }

        return count(array_filter($moves['answers'])) >= $config['required'] ? null : "Get at least {$config['required']} right to finish.";
    }
}
