<?php

namespace App\Domain\Game;

use Illuminate\Support\Facades\DB;

/** Whether Game Mode is on for an institution: its own override, else the global GAME_ENABLED setting. */
final class GameRollout
{
    public static function enabledFor(?int $institutionId): bool
    {
        if ($institutionId) {
            $override = DB::table('institutions')->where('id', $institutionId)->value('game_enabled');
            if ($override !== null) {
                return (bool) $override;
            }
        }

        return (bool) config('learning.game_enabled');
    }
}
