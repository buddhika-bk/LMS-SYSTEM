<?php

use App\Domain\Game\AvatarCatalog;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Wardrobe v3: a Pro tier column, new slots (makeup, eyewear, neckwear, wrist, pet) and the v3 items.
 * Fresh installs get the items from GameSeeder, so the data part does nothing on an empty catalogue.
 * Existing characters receive the new free starter items (nothing is equipped for them), and the round
 * glasses and sunglasses move from accessories to eyewear together with anyone wearing them.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('game_avatar_items', 'tier')) {
            Schema::table('game_avatar_items', fn (Blueprint $table) => $table->string('tier', 12)->default('standard'));
        }
        if (! DB::table('game_avatar_items')->exists()) {
            return;
        }
        DB::transaction(function () {
            DB::table('game_avatar_items')->insertOrIgnore(AvatarCatalog::rows(AvatarCatalog::WARDROBE_V3_ITEMS));

            foreach (AvatarCatalog::MOVED_TO_EYEWEAR as $code => $asset) {
                $item = DB::table('game_avatar_items')->where('item_code', $code)->first();
                if (! $item || $item->category !== 'accessories') {
                    continue;
                }
                DB::table('game_avatar_items')->where('id', $item->id)->update(['category' => 'eyewear', 'asset_key' => $asset]);
                foreach (DB::table('student_avatar_equipment')->where('item_id', $item->id)->get() as $row) {
                    $taken = DB::table('student_avatar_equipment')->where('profile_id', $row->profile_id)->where('category', 'eyewear')->exists();
                    $taken ? DB::table('student_avatar_equipment')->where('id', $row->id)->delete()
                        : DB::table('student_avatar_equipment')->where('id', $row->id)->update(['category' => 'eyewear']);
                }
            }

            $codes = collect(AvatarCatalog::WARDROBE_V3_ITEMS)->where(5, true)->pluck(0);
            $starters = DB::table('game_avatar_items')->whereIn('item_code', $codes)->pluck('id');
            DB::table('student_game_profiles')->whereNotNull('base_presentation')->orderBy('id')
                ->each(fn ($profile) => DB::table('student_avatar_items')->insertOrIgnore($starters->map(fn ($id) => [
                    'profile_id' => $profile->id, 'item_id' => $id, 'acquired_at' => now(), 'source_type' => 'starter',
                ])->all()));
        });
    }

    public function down(): void
    {
        $ids = DB::table('game_avatar_items')->whereIn('item_code', collect(AvatarCatalog::WARDROBE_V3_ITEMS)->pluck(0))->pluck('id');
        // Items students bought are kept (the ledger references them); only untouched new items are removed.
        $bought = DB::table('student_avatar_items')->whereIn('item_id', $ids)->where('source_type', '!=', 'starter')->pluck('item_id');
        $remove = $ids->diff($bought);
        DB::table('student_avatar_equipment')->whereIn('item_id', $remove)->delete();
        DB::table('student_avatar_items')->whereIn('item_id', $remove)->delete();
        DB::table('game_avatar_items')->whereIn('id', $remove)->delete();
        foreach (array_keys(AvatarCatalog::MOVED_TO_EYEWEAR) as $code) {
            $id = DB::table('game_avatar_items')->where('item_code', $code)->value('id');
            if ($id) {
                DB::table('game_avatar_items')->where('id', $id)->update(['category' => 'accessories', 'asset_key' => 'accessories/'.str_replace('_', '-', $code === 'glasses_round' ? 'glasses-round' : $code)]);
                DB::table('student_avatar_equipment')->where('item_id', $id)->delete();
            }
        }
        DB::table('student_avatar_equipment')->whereIn('category', ['makeup', 'eyewear', 'neckwear', 'wrist', 'pet'])->delete();
        Schema::table('game_avatar_items', fn (Blueprint $table) => $table->dropColumn('tier'));
    }
};
