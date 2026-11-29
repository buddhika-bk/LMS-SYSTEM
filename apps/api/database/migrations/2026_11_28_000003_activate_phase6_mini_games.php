<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/** Phase 6: Number Runner, Shape Builder and Strategy Arena become playable. */
return new class extends Migration
{
    private const CODES = ['number_runner' => 'number-runner', 'shape_builder' => 'shape-builder', 'strategy_arena' => 'strategy-arena'];

    public function up(): void
    {
        foreach (self::CODES as $code => $asset) {
            DB::table('game_mini_games')->where('code', $code)->update([
                'status' => 'active', 'asset_manifest' => "mini-games/$asset/v1", 'updated_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        DB::table('game_mini_games')->whereIn('code', array_keys(self::CODES))->update(['status' => 'planned', 'asset_manifest' => null]);
    }
};
