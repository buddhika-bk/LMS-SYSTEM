<?php

namespace Tests\Feature\Game;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class CharacterTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    protected function setUp(): void
    {
        parent::setUp();
        config(['learning.game_enabled' => true]);
    }

    public function test_setup_grants_starters_and_equips_a_default_outfit(): void
    {
        $this->actingAs($this->demo('student'));
        $this->getJson('/api/v1/game/character')->assertOk()->assertJsonPath('needsSetup', true);
        $this->putJson('/api/v1/game/avatar-equipment/hair', ['itemId' => $this->item('hair_short_black')])->assertStatus(409);

        $dress = $this->item('outfit_dress_yellow');
        $this->putJson('/api/v1/game/character', ['basePresentation' => 'female', 'characterName' => 'ශනුලි', 'outfitItemId' => $dress])
            ->assertOk()->assertJsonPath('needsSetup', false)->assertJsonPath('basePresentation', 'female')
            ->assertJsonPath('characterName', 'ශනුලි')->assertJsonPath('equipped.clothing.code', 'outfit_dress_yellow')
            ->assertJsonPath('equipped.hair.code', 'hair_short_black')->assertJsonPath('equipped.shoes.code', 'shoes_canvas');

        $starterCount = DB::table('game_avatar_items')->where('is_starter', true)->count();
        $this->assertSame($starterCount, DB::table('student_avatar_items')->count());
        $this->getJson('/api/v1/game/dashboard')->assertOk()->assertJsonPath('profile.characterReady', true)
            ->assertJsonPath('profile.equipped.clothing.code', 'outfit_dress_yellow');
    }

    public function test_only_owned_and_compatible_items_can_be_equipped(): void
    {
        $this->actingAs($this->demo('student'));
        $this->setUpCharacter('male');

        $this->putJson('/api/v1/game/avatar-equipment/hair', ['itemId' => $this->item('hair_curly_black')])->assertOk()
            ->assertJsonPath('equipped.hair.code', 'hair_curly_black');
        $this->putJson('/api/v1/game/avatar-equipment/outerwear', ['itemId' => $this->item('jacket_denim')])->assertUnprocessable();
        $this->putJson('/api/v1/game/avatar-equipment/clothing', ['itemId' => $this->item('outfit_dress_yellow')])->assertUnprocessable();
        $this->putJson('/api/v1/game/avatar-equipment/clothing', ['itemId' => $this->item('hair_long_black')])->assertNotFound();
        $this->putJson('/api/v1/game/avatar-equipment/base', ['itemId' => $this->item('base_female')])->assertNotFound();
        $this->putJson('/api/v1/game/avatar-equipment/clothing', ['itemId' => null])->assertUnprocessable();

        $this->putJson('/api/v1/game/avatar-equipment/eyewear', ['itemId' => $this->item('glasses_round')])->assertOk()
            ->assertJsonPath('equipped.eyewear.code', 'glasses_round');
        $this->putJson('/api/v1/game/avatar-equipment/eyewear', ['itemId' => null])->assertOk()
            ->assertJsonMissingPath('equipped.eyewear');

        $items = collect($this->getJson('/api/v1/game/avatar-items')->assertOk()->json('items'))->keyBy('code');
        $this->assertTrue($items['hair_curly_black']['equipped']);
        $this->assertFalse($items['jacket_denim']['owned']);
        $this->assertSame(40, $items['jacket_denim']['priceCoins']);
        $this->assertFalse($items['outfit_dress_yellow']['compatible']);
        $this->assertArrayNotHasKey('base_male', $items->all());
    }

    public function test_switching_base_keeps_owned_items_and_progress(): void
    {
        $student = $this->demo('student');
        $this->actingAs($student);
        $this->setUpCharacter('female', 'outfit_dress_yellow');
        $profile = DB::table('student_game_profiles')->where('student_id', $student->id)->first();
        DB::table('student_game_profiles')->where('id', $profile->id)->update(['total_xp' => 120]);
        $owned = DB::table('student_avatar_items')->where('profile_id', $profile->id)->count();

        $this->putJson('/api/v1/game/character', ['basePresentation' => 'male', 'characterName' => 'Shanu'])->assertOk()
            ->assertJsonPath('basePresentation', 'male')->assertJsonPath('equipped.clothing.code', 'outfit_explorer_blue')
            ->assertJsonPath('equipped.hair.code', 'hair_short_black');
        $this->assertSame($owned, DB::table('student_avatar_items')->where('profile_id', $profile->id)->count());
        $this->getJson('/api/v1/game/dashboard')->assertJsonPath('profile.totalXp', 120);

        // Switching back does not lose the dress either.
        $this->putJson('/api/v1/game/character', ['basePresentation' => 'female', 'characterName' => 'Shanu'])->assertOk();
        $this->putJson('/api/v1/game/avatar-equipment/clothing', ['itemId' => $this->item('outfit_dress_yellow')])->assertOk();
    }

    public function test_each_grade_has_its_own_character_profile(): void
    {
        $student = $this->demo('student');
        $this->actingAs($student);
        $this->setUpCharacter('female');

        $institution = $student->institution_id;
        $grade10 = DB::table('game_worlds')->insertGetId([
            'institution_id' => $institution, 'grade' => 10, 'slug' => 'modern-engineering-city', 'name' => 'Modern Engineering City',
            'status' => 'published', 'published_at' => now(),
        ]);
        $class10 = DB::table('classes')->insertGetId(['institution_id' => $institution, 'name' => '10 A', 'grade' => 10]);
        DB::table('class_members')->insert(['class_id' => $class10, 'user_id' => $student->id]);

        $this->getJson('/api/v1/game/character')->assertOk()->assertJsonPath('world.grade', 10)->assertJsonPath('needsSetup', true);
        $this->setUpCharacter('male');
        $this->assertSame(2, DB::table('student_game_profiles')->where('student_id', $student->id)->count());
        $grade9 = DB::table('student_game_profiles')->where('student_id', $student->id)->where('world_id', '!=', $grade10)->first();
        $this->assertSame('female', $grade9->base_presentation);
    }

    public function test_wardrobe_v2_adds_skin_hats_and_bottoms(): void
    {
        $this->actingAs($this->demo('student'));
        $this->setUpCharacter('male');
        $catalogue = $this->getJson('/api/v1/game/avatar-items')->assertOk()->json();
        $this->assertSame(\App\Domain\Game\AvatarCatalog::WARDROBE_CATEGORIES, $catalogue['categories']);
        $this->assertContains('headwear', $catalogue['optionalCategories']);
        $this->assertContains('bottoms', $catalogue['optionalCategories']);
        $this->assertNotContains('skin', $catalogue['optionalCategories']);
        $this->assertSame('headwear', collect($catalogue['items'])->firstWhere('code', 'hat_explorer')['category']);

        // A new character gets the default skin tone; skin is required, hats and bottoms are not.
        $this->getJson('/api/v1/game/character')->assertJsonPath('equipped.skin.code', 'skin_tan');
        $this->putJson('/api/v1/game/avatar-equipment/skin', ['itemId' => $this->item('skin_deep')])->assertOk()->assertJsonPath('equipped.skin.code', 'skin_deep');
        $this->putJson('/api/v1/game/avatar-equipment/skin', ['itemId' => null])->assertUnprocessable();
        $this->putJson('/api/v1/game/avatar-equipment/headwear', ['itemId' => $this->item('cap_blue')])->assertOk()->assertJsonPath('equipped.headwear.code', 'cap_blue');
        $this->putJson('/api/v1/game/avatar-equipment/bottoms', ['itemId' => $this->item('bottom_skirt_plaid')])->assertOk();
        $this->putJson('/api/v1/game/avatar-equipment/bottoms', ['itemId' => null])->assertOk()->assertJsonMissingPath('equipped.bottoms');
        $this->putJson('/api/v1/game/avatar-equipment/headwear', ['itemId' => $this->item('crown_gold')])->assertUnprocessable();
        $this->putJson('/api/v1/game/avatar-equipment/headwear', ['itemId' => $this->item('skin_light')])->assertNotFound();
    }

    public function test_wardrobe_migration_upgrades_existing_characters(): void
    {
        $student = $this->demo('student');
        $this->actingAs($student);
        $this->setUpCharacter('female');
        $profile = DB::table('student_game_profiles')->where('student_id', $student->id)->first();
        $hat = $this->item('hat_explorer');
        $v2 = DB::table('game_avatar_items')->whereIn('item_code', collect(\App\Domain\Game\AvatarCatalog::WARDROBE_V2_ITEMS)->pluck(0));

        // Recreate the pre-upgrade state: no v2 items, the hat as an accessory and being worn.
        DB::table('student_avatar_equipment')->whereIn('item_id', (clone $v2)->pluck('id'))->delete();
        DB::table('student_avatar_items')->whereIn('item_id', (clone $v2)->pluck('id'))->delete();
        (clone $v2)->delete();
        DB::table('game_avatar_items')->where('id', $hat)->update(['category' => 'accessories', 'asset_key' => 'accessories/hat-explorer']);
        DB::table('student_avatar_items')->insert(['profile_id' => $profile->id, 'item_id' => $hat, 'acquired_at' => now(), 'source_type' => 'purchase']);
        DB::table('student_avatar_equipment')->insert(['profile_id' => $profile->id, 'category' => 'accessories', 'item_id' => $hat]);

        (require database_path('migrations/2026_11_30_000001_expand_avatar_wardrobe.php'))->up();

        $this->getJson('/api/v1/game/character')->assertOk()->assertJsonPath('equipped.skin.code', 'skin_tan')
            ->assertJsonPath('equipped.headwear.code', 'hat_explorer')->assertJsonMissingPath('equipped.accessories');
        $starters = collect(\App\Domain\Game\AvatarCatalog::WARDROBE_V2_ITEMS)->where(5, true)->count();
        $this->assertSame($starters, DB::table('student_avatar_items')->where('profile_id', $profile->id)
            ->whereIn('item_id', DB::table('game_avatar_items')->whereIn('item_code', collect(\App\Domain\Game\AvatarCatalog::WARDROBE_V2_ITEMS)->pluck(0))->select('id'))->count());
    }

    public function test_wardrobe_v3_adds_pro_items_pets_and_new_slots(): void
    {
        $student = $this->demo('student');
        $this->actingAs($student);
        $this->setUpCharacter('female', 'frock_floral_pink');
        $catalogue = $this->getJson('/api/v1/game/avatar-items')->assertOk()->json();
        foreach (['makeup', 'eyewear', 'neckwear', 'wrist', 'pet'] as $slot) {
            $this->assertContains($slot, $catalogue['categories']);
            $this->assertContains($slot, $catalogue['optionalCategories']);
        }
        $items = collect($catalogue['items'])->keyBy('code');
        $this->assertTrue($items['pet_dog_corgi']['pro']);
        $this->assertFalse($items['pet_dog_brown']['pro']);
        $this->assertTrue($items['pet_dog_brown']['owned']);
        $this->assertSame('eyewear', $items['sunglasses']['category']);
        $this->assertSame(['female'], $items['frock_party_purple']['compatibleWith']);
        $this->assertSame(0, $items->where('pro', true)->where('starter', true)->count(), 'Pro items are never free starters.');

        // Free starters in every new slot can be worn together, and taken off again.
        foreach (['makeup' => 'lipstick_pink', 'eyewear' => 'sunglasses_aviator', 'neckwear' => 'necklace_heart',
            'wrist' => 'watch_sport_black', 'pet' => 'pet_cat_ginger', 'headwear' => 'cap_snapback_black', 'bottoms' => 'denim_skirt'] as $slot => $code) {
            $this->putJson("/api/v1/game/avatar-equipment/$slot", ['itemId' => $this->item($code)])->assertOk()->assertJsonPath("equipped.$slot.code", $code);
        }
        $this->putJson('/api/v1/game/avatar-equipment/pet', ['itemId' => null])->assertOk()->assertJsonMissingPath('equipped.pet');

        // A Pro item must be bought first; with enough coins the purchase works once and it can be worn.
        $corgi = $this->item('pet_dog_corgi');
        $this->putJson('/api/v1/game/avatar-equipment/pet', ['itemId' => $corgi])->assertUnprocessable();
        $this->postJson("/api/v1/game/avatar-items/$corgi/purchase")->assertUnprocessable();
        $profile = DB::table('student_game_profiles')->where('student_id', $student->id)->first();
        DB::transaction(fn () => \App\Domain\Game\RewardLedger::post($profile->id, \App\Domain\Game\RewardLedger::COIN, 100, 'test', 'test', null, 'test:coins'));
        $this->postJson("/api/v1/game/avatar-items/$corgi/purchase")->assertOk()->assertJsonPath('coins', 10);
        $this->postJson("/api/v1/game/avatar-items/$corgi/purchase")->assertOk()->assertJsonPath('coins', 10);
        $this->putJson('/api/v1/game/avatar-equipment/pet', ['itemId' => $corgi])->assertOk()->assertJsonPath('equipped.pet.code', 'pet_dog_corgi');

        // Girl-only frocks come off when switching to the boy rig; owned items stay.
        $this->putJson('/api/v1/game/character', ['basePresentation' => 'male', 'characterName' => 'Explorer'])->assertOk()
            ->assertJsonPath('equipped.pet.code', 'pet_dog_corgi')->assertJsonPath('equipped.clothing.code', 'outfit_explorer_blue');
    }

    public function test_wardrobe_v3_migration_upgrades_existing_characters(): void
    {
        $student = $this->demo('student');
        $this->actingAs($student);
        $this->setUpCharacter('male');
        $profile = DB::table('student_game_profiles')->where('student_id', $student->id)->first();
        $glasses = $this->item('glasses_round');
        $v3 = DB::table('game_avatar_items')->whereIn('item_code', collect(\App\Domain\Game\AvatarCatalog::WARDROBE_V3_ITEMS)->pluck(0));

        // Pre-upgrade state: no v3 items and the glasses worn in the accessories slot.
        DB::table('student_avatar_equipment')->whereIn('item_id', (clone $v3)->pluck('id'))->delete();
        DB::table('student_avatar_items')->whereIn('item_id', (clone $v3)->pluck('id'))->delete();
        (clone $v3)->delete();
        DB::table('game_avatar_items')->where('id', $glasses)->update(['category' => 'accessories', 'asset_key' => 'accessories/glasses-round']);
        DB::table('student_avatar_equipment')->insert(['profile_id' => $profile->id, 'category' => 'accessories', 'item_id' => $glasses]);

        (require database_path('migrations/2026_11_30_000002_wardrobe_pro_pets.php'))->up();

        $this->getJson('/api/v1/game/character')->assertOk()->assertJsonPath('equipped.eyewear.code', 'glasses_round')
            ->assertJsonMissingPath('equipped.accessories')->assertJsonMissingPath('equipped.pet');
        $items = collect($this->getJson('/api/v1/game/avatar-items')->json('items'))->keyBy('code');
        $this->assertTrue($items['pet_dog_brown']['owned']);
        $this->assertFalse($items['pet_dog_corgi']['owned']);
        $this->assertTrue($items['bg_space']['pro']);
    }

    public function test_names_are_validated_and_other_roles_are_refused(): void
    {
        $this->actingAs($this->demo('student'));
        foreach (['a', str_repeat('x', 31), 'visit http://x.example', '<b>hi</b>'] as $name) {
            $this->putJson('/api/v1/game/character', ['basePresentation' => 'female', 'characterName' => $name])->assertUnprocessable();
        }
        $this->putJson('/api/v1/game/character', ['basePresentation' => 'robot', 'characterName' => 'Robo'])->assertUnprocessable();

        $this->actingAs($this->demo('teacher'))->getJson('/api/v1/game/character')->assertForbidden();
        $this->actingAs($this->demo('parent'))->getJson('/api/v1/game/avatar-items')->assertForbidden();
    }

    private function setUpCharacter(string $base, ?string $outfit = null): void
    {
        $this->putJson('/api/v1/game/character', [
            'basePresentation' => $base, 'characterName' => 'Explorer', 'outfitItemId' => $outfit ? $this->item($outfit) : null,
        ])->assertOk();
    }

    private function item(string $code): int
    {
        return DB::table('game_avatar_items')->where('item_code', $code)->value('id');
    }

    private function demo(string $role): User
    {
        return User::where('email', "$role@demo.mathpath.lk")->sole();
    }
}
