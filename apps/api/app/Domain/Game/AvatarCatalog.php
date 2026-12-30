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
    public const CATEGORIES = ['background', 'base', 'skin', 'bottoms', 'shoes', 'clothing', 'outerwear', 'neckwear', 'wrist', 'face', 'makeup',
        'hair', 'eyewear', 'headwear', 'accessories', 'pet'];

    public const WARDROBE_CATEGORIES = ['skin', 'hair', 'face', 'makeup', 'eyewear', 'headwear', 'clothing', 'bottoms', 'outerwear', 'shoes',
        'neckwear', 'wrist', 'accessories', 'pet', 'background'];

    /** Categories a student may leave empty; the rest always show something. */
    public const OPTIONAL = ['makeup', 'eyewear', 'headwear', 'bottoms', 'outerwear', 'neckwear', 'wrist', 'accessories', 'pet', 'background'];

    /** Item tiers. Pro items are premium cosmetics bought with coins; like every cosmetic they never affect marks. */
    public const TIERS = ['standard', 'pro'];

    /** Items that move from the old single accessories slot to the new eyewear slot. */
    public const MOVED_TO_EYEWEAR = ['glasses_round' => 'eyewear/glasses-round', 'sunglasses' => 'eyewear/sunglasses'];

    /**
     * Third wardrobe set: modern boy and girl styles, eyewear, lipstick, necklaces, watches, headsets, pets, more
     * scenes and a Pro tier. [code, category, title, asset key, price, starter, rig compatibility, tier].
     */
    public const WARDROBE_V3_ITEMS = [
        ['hair_quiff_brown', 'hair', 'Quiff · brown', 'hair/quiff-brown', 0, true, null, 'standard'],
        ['hair_fade_black', 'hair', 'Fade cut · black', 'hair/fade-black', 0, true, null, 'standard'],
        ['hair_straight_brown', 'hair', 'Long straight · brown', 'hair/straight-brown', 0, true, null, 'standard'],
        ['hair_buns_black', 'hair', 'Space buns · black', 'hair/buns-black', 0, true, null, 'standard'],
        ['hair_spiky_blonde', 'hair', 'Spiky · blonde', 'hair/spiky-blonde', 25, false, null, 'standard'],
        ['hair_afro_black', 'hair', 'Afro puff · black', 'hair/afro-black', 25, false, null, 'standard'],
        ['hair_straight_pink', 'hair', 'Long straight · pink', 'hair/straight-pink', 60, false, null, 'pro'],
        ['hair_quiff_blue', 'hair', 'Quiff · electric blue', 'hair/quiff-blue', 60, false, null, 'pro'],
        ['hair_buns_purple', 'hair', 'Space buns · purple', 'hair/buns-purple', 60, false, null, 'pro'],
        ['face_cool', 'face', 'Cool smile', 'face/cool', 20, false, null, 'standard'],
        ['face_hearts', 'face', 'Heart eyes', 'face/hearts', 60, false, null, 'pro'],
        ['lipstick_pink', 'makeup', 'Lipstick · pink', 'makeup/lip-pink', 0, true, null, 'standard'],
        ['lipstick_red', 'makeup', 'Lipstick · red', 'makeup/lip-red', 15, false, null, 'standard'],
        ['lipstick_coral', 'makeup', 'Lip gloss · coral', 'makeup/lip-coral', 20, false, null, 'standard'],
        ['lipstick_glitter', 'makeup', 'Glitter gloss · berry', 'makeup/lip-glitter', 55, false, null, 'pro'],
        ['sunglasses_aviator', 'eyewear', 'Aviator sunglasses', 'eyewear/aviator', 0, true, null, 'standard'],
        ['sunglasses_sport', 'eyewear', 'Sport shades · blue', 'eyewear/sport', 25, false, null, 'standard'],
        ['sunglasses_heart', 'eyewear', 'Heart sunglasses', 'eyewear/heart', 30, false, null, 'standard'],
        ['sunglasses_star', 'eyewear', 'Star shades · gold', 'eyewear/star', 65, false, null, 'pro'],
        ['sunglasses_neon', 'eyewear', 'Neon visor', 'eyewear/visor', 70, false, null, 'pro'],
        ['cap_snapback_black', 'headwear', 'Snapback · black', 'headwear/snapback-black', 0, true, null, 'standard'],
        ['cap_backwards_red', 'headwear', 'Backwards cap · red', 'headwear/backwards-red', 20, false, null, 'standard'],
        ['cap_pink', 'headwear', 'Cap · pink', 'headwear/cap-pink', 20, false, null, 'standard'],
        ['bucket_hat_yellow', 'headwear', 'Bucket hat · yellow', 'headwear/bucket-yellow', 30, false, null, 'standard'],
        ['cap_gold', 'headwear', 'Gold snapback', 'headwear/snapback-gold', 70, false, null, 'pro'],
        ['tee_graphic_white', 'clothing', 'Graphic T-shirt · π', 'clothing/tee-pi', 0, true, null, 'standard'],
        ['tee_black_star', 'clothing', 'T-shirt · black star', 'clothing/tee-star', 20, false, null, 'standard'],
        ['shirt_check_red', 'clothing', 'Check shirt · red', 'clothing/check-red', 30, false, null, 'standard'],
        ['shirt_denim', 'clothing', 'Denim shirt', 'clothing/shirt-denim', 35, false, null, 'standard'],
        ['tee_tiedye', 'clothing', 'Tie-dye T-shirt', 'clothing/tee-tiedye', 60, false, null, 'pro'],
        ['frock_floral_pink', 'clothing', 'Frock · pink flowers', 'clothing/frock-floral', 0, true, ['female'], 'standard'],
        ['frock_dots_red', 'clothing', 'Frock · red polka dots', 'clothing/frock-dots', 30, false, ['female'], 'standard'],
        ['frock_party_purple', 'clothing', 'Party frock · sparkle', 'clothing/frock-party', 85, false, ['female'], 'pro'],
        ['denim_shorts', 'bottoms', 'Denim shorts', 'bottoms/denim-shorts', 0, true, null, 'standard'],
        ['denim_skirt', 'bottoms', 'Denim skirt', 'bottoms/denim-skirt', 0, true, null, 'standard'],
        ['jeans_black', 'bottoms', 'Jeans · black', 'bottoms/jeans-black', 20, false, null, 'standard'],
        ['jeans_ripped', 'bottoms', 'Ripped jeans', 'bottoms/jeans-ripped', 30, false, null, 'standard'],
        ['jeans_wide_light', 'bottoms', 'Wide-leg jeans · light', 'bottoms/jeans-wide', 55, false, null, 'pro'],
        ['sneakers_white', 'shoes', 'Sneakers · white', 'shoes/sneakers-white', 0, true, null, 'standard'],
        ['flats_pink', 'shoes', 'Ballet flats · pink', 'shoes/flats-pink', 20, false, null, 'standard'],
        ['boots_ankle_black', 'shoes', 'Ankle boots · black', 'shoes/ankle-black', 30, false, null, 'standard'],
        ['sneakers_neon', 'shoes', 'Neon sneakers', 'shoes/sneakers-neon', 70, false, null, 'pro'],
        ['necklace_heart', 'neckwear', 'Heart necklace', 'neckwear/heart', 0, true, null, 'standard'],
        ['chain_silver', 'neckwear', 'Silver chain', 'neckwear/chain-silver', 25, false, null, 'standard'],
        ['bowtie_red', 'neckwear', 'Bow tie · red', 'neckwear/bowtie-red', 20, false, null, 'standard'],
        ['necklace_pearl', 'neckwear', 'Pearl necklace', 'neckwear/pearl', 35, false, null, 'standard'],
        ['necklace_diamond', 'neckwear', 'Diamond pendant', 'neckwear/diamond', 85, false, null, 'pro'],
        ['watch_sport_black', 'wrist', 'Sports watch · black', 'wrist/sport-black', 0, true, null, 'standard'],
        ['bracelet_beads', 'wrist', 'Bead bracelet', 'wrist/beads', 20, false, null, 'standard'],
        ['watch_smart_blue', 'wrist', 'Smartwatch · blue', 'wrist/smart-blue', 40, false, null, 'standard'],
        ['watch_gold', 'wrist', 'Gold watch', 'wrist/gold', 80, false, null, 'pro'],
        ['headset_gaming', 'accessories', 'Gaming headset', 'accessories/headset-gaming', 70, false, null, 'pro'],
        ['headset_cat_ears', 'accessories', 'Cat-ear headset', 'accessories/headset-cat', 75, false, null, 'pro'],
        ['pet_dog_brown', 'pet', 'Puppy · brown', 'pet/dog-brown', 0, true, null, 'standard'],
        ['pet_cat_ginger', 'pet', 'Kitten · ginger', 'pet/cat-ginger', 0, true, null, 'standard'],
        ['pet_dog_dalmatian', 'pet', 'Puppy · spotty', 'pet/dog-dalmatian', 40, false, null, 'standard'],
        ['pet_cat_black', 'pet', 'Kitten · black', 'pet/cat-black', 40, false, null, 'standard'],
        ['pet_dog_corgi', 'pet', 'Corgi with bandana', 'pet/dog-corgi', 90, false, null, 'pro'],
        ['pet_cat_white', 'pet', 'Fluffy white cat with bow', 'pet/cat-white', 90, false, null, 'pro'],
        ['bg_park', 'background', 'Sunny park', 'background/park', 0, true, null, 'standard'],
        ['bg_beach', 'background', 'Beach', 'background/beach', 30, false, null, 'standard'],
        ['bg_bedroom', 'background', 'My room', 'background/bedroom', 30, false, null, 'standard'],
        ['bg_stadium', 'background', 'Stadium', 'background/stadium', 40, false, null, 'standard'],
        ['bg_city_night', 'background', 'City at night', 'background/city-night', 70, false, null, 'pro'],
        ['bg_space', 'background', 'Outer space', 'background/space', 80, false, null, 'pro'],
    ];

    /** Database rows for a catalogue list ([code, category, title, asset, price, starter, compat, tier?]). */
    public static function rows(array $items): array
    {
        return collect($items)->map(fn ($item) => [
            'institution_id' => null, 'item_code' => $item[0], 'category' => $item[1], 'title' => $item[2],
            'asset_key' => $item[3], 'price_coins' => $item[4], 'is_starter' => $item[5],
            'compatibility' => $item[6] ? json_encode(['base' => $item[6]]) : null, 'status' => 'active', 'tier' => $item[7] ?? 'standard',
        ])->all();
    }

    /**
     * Second wardrobe set: skin tones, more hair, headwear, tops, bottoms, shoes, accessories and school scenes.
     * [code, category, title, asset key, price, starter, rig compatibility (null = both)]. Used by GameSeeder for new
     * installs and by the 2026_11_30 migration for existing ones. The first skin tone is the default for new characters.
     */
    public const WARDROBE_V2_ITEMS = [
        ['skin_tan', 'skin', 'Skin tone · warm brown', 'skin/tan', 0, true, null],
        ['skin_light', 'skin', 'Skin tone · light', 'skin/light', 0, true, null],
        ['skin_medium', 'skin', 'Skin tone · medium', 'skin/medium', 0, true, null],
        ['skin_deep', 'skin', 'Skin tone · deep brown', 'skin/deep', 0, true, null],
        ['hair_wavy_auburn', 'hair', 'Wavy hair · auburn', 'hair/wavy-auburn', 0, true, null],
        ['hair_ponytail_brown', 'hair', 'Ponytail · brown', 'hair/ponytail-brown', 0, true, null],
        ['hair_bob_black', 'hair', 'Bob · black', 'hair/bob-black', 0, true, null],
        ['hair_long_auburn', 'hair', 'Long hair · auburn', 'hair/long-auburn', 25, false, null],
        ['hair_short_blonde', 'hair', 'Short hair · blonde', 'hair/short-blonde', 25, false, null],
        ['hair_ponytail_blonde', 'hair', 'Ponytail · blonde', 'hair/ponytail-blonde', 30, false, null],
        ['face_cheerful', 'face', 'Cheerful', 'face/cheerful', 0, true, null],
        ['face_grin', 'face', 'Big grin', 'face/grin', 15, false, null],
        ['face_starry', 'face', 'Starry eyes', 'face/starry', 30, false, null],
        ['cap_blue', 'headwear', 'Cap · blue', 'headwear/cap-blue', 0, true, null],
        ['beanie_red', 'headwear', 'Beanie · red', 'headwear/beanie-red', 25, false, null],
        ['headband_bow', 'headwear', 'Bow headband', 'headwear/bow-pink', 20, false, null],
        ['crown_gold', 'headwear', 'Maths champion crown', 'headwear/crown-gold', 80, false, null],
        ['top_shirt_tie', 'clothing', 'School shirt and tie', 'clothing/shirt-tie', 0, true, null],
        ['top_stripes_orange', 'clothing', 'Striped T-shirt · orange', 'clothing/stripes-orange', 0, true, null],
        ['top_sweater_pink', 'clothing', 'Sweater · pink', 'clothing/sweater-pink', 30, false, null],
        ['top_polo_yellow', 'clothing', 'Polo shirt · yellow', 'clothing/polo-yellow', 25, false, null],
        ['top_frock_blue', 'clothing', 'Frock · sky blue', 'clothing/frock-blue', 35, false, ['female']],
        ['bottom_jeans', 'bottoms', 'Jeans', 'bottoms/jeans', 0, true, null],
        ['bottom_trousers_navy', 'bottoms', 'School trousers · navy', 'bottoms/trousers-navy', 0, true, null],
        ['bottom_skirt_plaid', 'bottoms', 'Pleated skirt · plaid', 'bottoms/skirt-plaid', 0, true, null],
        ['bottom_shorts_red', 'bottoms', 'Shorts · red', 'bottoms/shorts-red', 20, false, null],
        ['bottom_cargo_green', 'bottoms', 'Cargo trousers · green', 'bottoms/cargo-green', 25, false, null],
        ['bottom_skirt_frill', 'bottoms', 'Frill skirt · blue', 'bottoms/skirt-frill', 25, false, null],
        ['jacket_bomber_yellow', 'outerwear', 'Bomber jacket · yellow', 'outerwear/bomber-yellow', 45, false, null],
        ['shoes_sneakers_red', 'shoes', 'Sneakers · red', 'shoes/sneakers-red', 0, true, null],
        ['shoes_school_black', 'shoes', 'School shoes · black', 'shoes/school-black', 0, true, null],
        ['shoes_hightops_purple', 'shoes', 'High-tops · purple', 'shoes/hightops-purple', 30, false, null],
        ['book_maths', 'accessories', 'Maths book', 'accessories/book-maths', 0, true, null],
        ['backpack_blue', 'accessories', 'Backpack · blue', 'accessories/backpack-blue', 25, false, null],
        ['headphones_green', 'accessories', 'Headphones · green', 'accessories/headphones-green', 35, false, null],
        ['bg_school', 'background', 'School corridor', 'background/school', 0, true, null],
        ['bg_classroom', 'background', 'Maths classroom', 'background/classroom', 40, false, null],
    ];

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
        foreach (['skin', 'hair', 'face', 'clothing', 'shoes'] as $category) {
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
