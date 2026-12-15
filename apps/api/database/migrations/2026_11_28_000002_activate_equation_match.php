<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/** Equation Match is the first playable mini-game (Phase 5); the rest stay planned. */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('game_mini_games')->where('code', 'equation_match')->update([
            'status' => 'active', 'asset_manifest' => 'mini-games/equation-match/v1', 'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        DB::table('game_mini_games')->where('code', 'equation_match')->update(['status' => 'planned', 'asset_manifest' => null]);
    }
};
