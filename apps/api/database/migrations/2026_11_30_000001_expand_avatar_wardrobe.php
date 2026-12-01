<?php

use App\Domain\Game\AvatarCatalog;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Wardrobe v2 for existing installs: skin tones, headwear and bottoms categories plus new items.
 * Fresh installs get the same items from GameSeeder, so this does nothing on an empty catalogue.
 * Existing characters receive the new free starter items and the default skin tone; the explorer hat
 * moves from accessories to headwear, together with anyone wearing it.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! DB::table('game_avatar_items')->exists()) {
            return;
        }
        DB::transaction(function () {
            DB::table('game_avatar_items')->insertOrIgnore(collect(AvatarCatalog::WARDROBE_V2_ITEMS)->map(fn ($item) => [
                'institution_id' => null, 'item_code' => $item[0], 'category' => $item[1], 'title' => $item[2],
                'asset_key' => $item[3], 'price_coins' => $item[4], 'is_starter' => $item[5],
                'compatibility' => $item[6] ? json_encode(['base' => $item[6]]) : null, 'status' => 'active',
            ])->all());

            $hat = DB::table('game_avatar_items')->where('item_code', 'hat_explorer')->first();
            if ($hat && $hat->category === 'accessories') {
                DB::table('game_avatar_items')->where('id', $hat->id)->update(['category' => 'headwear', 'asset_key' => 'headwear/hat-explorer']);
                // A student wearing the hat keeps it on, now in the headwear slot (unless that slot is taken).
                foreach (DB::table('student_avatar_equipment')->where('item_id', $hat->id)->get() as $row) {
                    $taken = DB::table('student_avatar_equipment')->where('profile_id', $row->profile_id)->where('category', 'headwear')->exists();
                    $taken ? DB::table('student_avatar_equipment')->where('id', $row->id)->delete()
                        : DB::table('student_avatar_equipment')->where('id', $row->id)->update(['category' => 'headwear']);
                }
            }

            $codes = collect(AvatarCatalog::WARDROBE_V2_ITEMS)->where(5, true)->pluck(0);
            $starters = DB::table('game_avatar_items')->whereIn('item_code', $codes)->pluck('id');
            $skin = DB::table('game_avatar_items')->where('item_code', 'skin_tan')->value('id');
            DB::table('student_game_profiles')->whereNotNull('base_presentation')->orderBy('id')
                ->each(function ($profile) use ($starters, $skin) {
                    DB::table('student_avatar_items')->insertOrIgnore($starters->map(fn ($id) => [
                        'profile_id' => $profile->id, 'item_id' => $id, 'acquired_at' => now(), 'source_type' => 'starter',
                    ])->all());
                    if (! DB::table('student_avatar_equipment')->where('profile_id', $profile->id)->where('category', 'skin')->exists()) {
                        DB::table('student_avatar_equipment')->insert(['profile_id' => $profile->id, 'category' => 'skin', 'item_id' => $skin]);
                    }
                });
        });
    }

    public function down(): void
    {
        $codes = collect(AvatarCatalog::WARDROBE_V2_ITEMS)->pluck(0);
        $ids = DB::table('game_avatar_items')->whereIn('item_code', $codes)->pluck('id');
        // Items students bought are kept (the ledger references them); only untouched new items are removed.
        $bought = DB::table('student_avatar_items')->whereIn('item_id', $ids)->where('source_type', '!=', 'starter')->pluck('item_id');
        DB::table('student_avatar_equipment')->whereIn('item_id', $ids->diff($bought))->delete();
        DB::table('student_avatar_items')->whereIn('item_id', $ids->diff($bought))->delete();
        DB::table('game_avatar_items')->whereIn('id', $ids->diff($bought))->delete();
        DB::table('game_avatar_items')->where('item_code', 'hat_explorer')->update(['category' => 'accessories', 'asset_key' => 'accessories/hat-explorer']);
        DB::table('student_avatar_equipment')->where('category', 'headwear')->delete();
    }
};
