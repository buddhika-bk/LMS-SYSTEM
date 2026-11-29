<?php

namespace App\Domain\Game;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Layered character catalogue (report §6). Base presentations are visual starting options, not restrictions:
 * an item's `compatibility.base` only says which body rig its art is drawn for. Cosmetics never touch marks,
 * difficulty, hints, timers or progression.
 */
class AvatarCatalog
{
    public const BASES = ['female', 'male'];

    /** Layer order, back to front. `base` is driven by base_presentation, not the wardrobe. */
    public const CATEGORIES = ['background', 'base', 'shoes', 'clothing', 'outerwear', 'face', 'hair', 'accessories'];

    public const WARDROBE_CATEGORIES = ['hair', 'face', 'clothing', 'outerwear', 'shoes', 'accessories', 'background'];

    /** Active items visible to an institution: platform defaults plus its own. */
    public static function items(int $institutionId): Collection
    {
        return DB::table('game_avatar_items')->where('status', 'active')
            ->where(fn ($query) => $query->whereNull('institution_id')->orWhere('institution_id', $institutionId))
            ->orderBy('category')->orderByDesc('is_starter')->orderBy('price_coins')->orderBy('id')->get();
    }

    public static function compatible(object $item, ?string $base): bool
    {
        $allowed = json_decode($item->compatibility ?? 'null', true)['base'] ?? null;

        return $base === null || $allowed === null || in_array($base, $allowed, true);
    }

    /** First setup: grant every starter item and equip a sensible default outfit. Idempotent. */
    public static function grantStarters(object $profile, string $base, int $institutionId, ?int $outfitId): void
    {
        $starters = self::items($institutionId)->where('is_starter', true);
        DB::table('student_avatar_items')->insertOrIgnore($starters->map(fn ($item) => [
            'profile_id' => $profile->id, 'item_id' => $item->id, 'acquired_at' => now(), 'source_type' => 'starter',
        ])->values()->all());

        $equipped = DB::table('student_avatar_equipment')->where('profile_id', $profile->id)->pluck('item_id', 'category');
        foreach (['hair', 'face', 'clothing', 'shoes'] as $category) {
            if ($equipped->has($category)) {
                continue;
            }
            $choice = $starters->where('category', $category)->filter(fn ($item) => self::compatible($item, $base));
            $item = ($category === 'clothing' && $outfitId ? $choice->firstWhere('id', $outfitId) : null) ?? $choice->first();
            if ($item) {
                DB::table('student_avatar_equipment')->insert(['profile_id' => $profile->id, 'category' => $category, 'item_id' => $item->id]);
            }
        }
    }

    /** After a base change, temporarily unequip items whose art does not fit the new rig. Owned items are kept. */
    public static function unequipIncompatible(object $profile, string $base): void
    {
        $rows = DB::table('student_avatar_equipment')
            ->join('game_avatar_items', 'game_avatar_items.id', '=', 'student_avatar_equipment.item_id')
            ->where('student_avatar_equipment.profile_id', $profile->id)
            ->get(['student_avatar_equipment.id', 'game_avatar_items.compatibility']);
        $remove = $rows->reject(fn ($row) => self::compatible($row, $base))->pluck('id');
        DB::table('student_avatar_equipment')->whereIn('id', $remove)->delete();
    }

    public static function character(object $profile, object $world): array
    {
        $equipped = DB::table('student_avatar_equipment')
            ->join('game_avatar_items', 'game_avatar_items.id', '=', 'student_avatar_equipment.item_id')
            ->where('student_avatar_equipment.profile_id', $profile->id)
            ->get(['student_avatar_equipment.category', 'game_avatar_items.id', 'game_avatar_items.item_code', 'game_avatar_items.asset_key', 'game_avatar_items.title']);

        return [
            'world' => ['id' => $world->id, 'grade' => (int) $world->grade, 'name' => $world->name],
            'needsSetup' => $profile->base_presentation === null,
            'basePresentation' => $profile->base_presentation,
            'characterName' => $profile->character_name,
            'equipped' => $equipped->mapWithKeys(fn ($row) => [$row->category => [
                'id' => $row->id, 'code' => $row->item_code, 'assetKey' => $row->asset_key, 'title' => $row->title,
            ]])->all() ?: new \stdClass,
        ];
    }
}
