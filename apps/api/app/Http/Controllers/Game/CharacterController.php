<?php

namespace App\Http\Controllers\Game;

use App\Domain\Game\AvatarCatalog;
use App\Domain\Game\GameAccess;
use App\Domain\Game\RewardLedger;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Character setup and wardrobe for the student's current grade profile (report §6, §14). */
class CharacterController
{
    /** Bottoms are optional because every top or dress has default trousers or a skirt drawn with it. */
    private const OPTIONAL = AvatarCatalog::OPTIONAL;

    public function show(Request $request): array
    {
        [$game, $world, $profile] = $this->context($request);

        return AvatarCatalog::character($profile, $world);
    }

    public function update(Request $request): array
    {
        [$game, $world, $profile] = $this->context($request);
        $data = $request->validate([
            'basePresentation' => ['required', Rule::in(AvatarCatalog::BASES)],
            'characterName' => ['required', 'string', 'min:2', 'max:30', 'regex:/^[\p{L}\p{M}\p{N} ._\'-]+$/u'],
            'outfitItemId' => 'nullable|integer|min:1',
        ]);

        DB::transaction(function () use ($game, $profile, $data) {
            $current = DB::table('student_game_profiles')->lockForUpdate()->find($profile->id);
            DB::table('student_game_profiles')->where('id', $profile->id)->update([
                'base_presentation' => $data['basePresentation'],
                'character_name' => trim($data['characterName']),
                'updated_at' => now(),
            ]);
            if ($current->base_presentation === null) {
                AvatarCatalog::grantStarters($current, $data['basePresentation'], $game->user()->institution_id, $data['outfitItemId'] ?? null);
            } elseif ($current->base_presentation !== $data['basePresentation']) {
                AvatarCatalog::unequipIncompatible($current, $data['basePresentation']);
                AvatarCatalog::grantStarters($current, $data['basePresentation'], $game->user()->institution_id, null);
            }
        });

        return AvatarCatalog::character(DB::table('student_game_profiles')->find($profile->id), $world);
    }

    public function items(Request $request): array
    {
        [$game, $world, $profile] = $this->context($request);
        $owned = DB::table('student_avatar_items')->where('profile_id', $profile->id)->pluck('item_id')->flip();
        $equipped = DB::table('student_avatar_equipment')->where('profile_id', $profile->id)->pluck('item_id')->flip();

        return [
            'basePresentation' => $profile->base_presentation,
            'coins' => (int) $profile->coin_balance_cache,
            'categories' => AvatarCatalog::WARDROBE_CATEGORIES,
            'optionalCategories' => self::OPTIONAL,
            'items' => AvatarCatalog::items($game->user()->institution_id)
                ->filter(fn ($item) => in_array($item->category, AvatarCatalog::WARDROBE_CATEGORIES, true))
                ->map(fn ($item) => [
                    'id' => $item->id, 'code' => $item->item_code, 'category' => $item->category, 'title' => $item->title,
                    'assetKey' => $item->asset_key, 'priceCoins' => (int) $item->price_coins, 'starter' => (bool) $item->is_starter,
                    'pro' => ($item->tier ?? 'standard') === 'pro',
                    'owned' => $owned->has($item->id), 'equipped' => $equipped->has($item->id),
                    'compatible' => AvatarCatalog::compatible($item, $profile->base_presentation),
                    'compatibleWith' => json_decode($item->compatibility ?? 'null', true)['base'] ?? AvatarCatalog::BASES,
                ])->values(),
        ];
    }

    public function equip(Request $request, string $category): array
    {
        [$game, $world, $profile] = $this->context($request);
        abort_unless(in_array($category, AvatarCatalog::WARDROBE_CATEGORIES, true), 404);
        abort_if($profile->base_presentation === null, 409, 'Create your character first.');
        $data = $request->validate(['itemId' => 'present|nullable|integer|min:1']);

        DB::transaction(function () use ($game, $profile, $category, $data) {
            DB::table('student_game_profiles')->lockForUpdate()->find($profile->id);
            $selector = ['profile_id' => $profile->id, 'category' => $category];
            if ($data['itemId'] === null) {
                if (! in_array($category, self::OPTIONAL, true)) {
                    throw ValidationException::withMessages(['itemId' => ['Choose an item for this category.']]);
                }
                DB::table('student_avatar_equipment')->where($selector)->delete();

                return;
            }
            $item = AvatarCatalog::items($game->user()->institution_id)->firstWhere('id', $data['itemId']);
            abort_unless($item && $item->category === $category, 404);
            if (! DB::table('student_avatar_items')->where(['profile_id' => $profile->id, 'item_id' => $item->id])->exists()) {
                throw ValidationException::withMessages(['itemId' => ['You do not own this item yet.']]);
            }
            if (! AvatarCatalog::compatible($item, $profile->base_presentation)) {
                throw ValidationException::withMessages(['itemId' => ['This item does not fit the selected base character.']]);
            }
            DB::table('student_avatar_equipment')->updateOrInsert($selector, ['item_id' => $item->id]);
        });

        return AvatarCatalog::character(DB::table('student_game_profiles')->find($profile->id), $world);
    }

    /**
     * Atomic cosmetic purchase (report §16): balance check, ledger debit and inventory grant in one transaction
     * with the profile row locked. The ledger key is per item, so a replayed purchase can never spend twice.
     */
    public function purchase(Request $request, int $itemId): array
    {
        [$game, $world, $profile] = $this->context($request);
        abort_if($profile->base_presentation === null, 409, 'Create your character first.');
        DB::transaction(function () use ($game, $profile, $itemId) {
            DB::table('student_game_profiles')->lockForUpdate()->find($profile->id);
            $item = AvatarCatalog::items($game->user()->institution_id)->firstWhere('id', $itemId) ?? abort(404);
            if (DB::table('student_avatar_items')->where(['profile_id' => $profile->id, 'item_id' => $item->id])->exists()) {
                return;
            }
            if ($item->is_starter || (int) $item->price_coins <= 0 || $item->unlock_rule !== null) {
                throw ValidationException::withMessages(['item' => ['This item cannot be bought.']]);
            }
            RewardLedger::post($profile->id, RewardLedger::COIN, -(int) $item->price_coins, 'purchase', 'avatar_item', $item->id, "purchase:{$item->id}");
            DB::table('student_avatar_items')->insert([
                'profile_id' => $profile->id, 'item_id' => $item->id, 'acquired_at' => now(), 'source_type' => 'purchase',
            ]);
        });

        return $this->items($request);
    }

    /** @return array{0: GameAccess, 1: object, 2: object} */
    private function context(Request $request): array
    {
        $game = GameAccess::for($request->user());
        $game->requireStudent();
        $world = $game->currentWorld() ?? abort(404, 'No game world is available for your grade yet.');

        return [$game, $world, $game->profile($world)];
    }
}
