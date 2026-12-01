<?php

namespace App\Domain\Game\MiniGames;

/** Registry of playable mini-games by catalogue code. Codes without a definition stay "planned". */
final class MiniGames
{
    public const DEFINITIONS = [
        'equation_match' => EquationMatch::class,
        'number_runner' => NumberRunner::class,
        'shape_builder' => ShapeBuilder::class,
        'strategy_arena' => StrategyArena::class,
        'lesson_game' => LessonGame::class,
    ];

    public static function for(string $code): MiniGameDefinition
    {
        $class = self::DEFINITIONS[$code] ?? abort(404, 'This bonus game is not available yet.');

        return new $class;
    }
}
