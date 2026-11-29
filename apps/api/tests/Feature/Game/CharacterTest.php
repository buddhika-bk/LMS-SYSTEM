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

        $this->putJson('/api/v1/game/avatar-equipment/accessories', ['itemId' => $this->item('glasses_round')])->assertOk()
            ->assertJsonPath('equipped.accessories.code', 'glasses_round');
        $this->putJson('/api/v1/game/avatar-equipment/accessories', ['itemId' => null])->assertOk()
            ->assertJsonMissingPath('equipped.accessories');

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
        $grade7 = DB::table('game_worlds')->insertGetId([
            'institution_id' => $institution, 'grade' => 7, 'slug' => 'mountain-expedition', 'name' => 'Mountain Expedition',
            'status' => 'published', 'published_at' => now(),
        ]);
        $class7 = DB::table('classes')->insertGetId(['institution_id' => $institution, 'name' => '7 A', 'grade' => 7]);
        DB::table('class_members')->insert(['class_id' => $class7, 'user_id' => $student->id]);

        $this->getJson('/api/v1/game/character')->assertOk()->assertJsonPath('world.grade', 7)->assertJsonPath('needsSetup', true);
        $this->setUpCharacter('male');
        $this->assertSame(2, DB::table('student_game_profiles')->where('student_id', $student->id)->count());
        $grade6 = DB::table('student_game_profiles')->where('student_id', $student->id)->where('world_id', '!=', $grade7)->first();
        $this->assertSame('female', $grade6->base_presentation);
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
