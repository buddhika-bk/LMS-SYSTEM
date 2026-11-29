<?php

namespace Database\Seeders;

use App\Domain\Game\GameDefaults;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Synthetic Game Mode fixtures for the demo institution: the Grade 6 world, 20 draft levels with the
 * report's default question counts, and free placeholder starter cosmetics. Safe to run repeatedly.
 */
class GameSeeder extends Seeder
{
    public function run(): void
    {
        if (! app()->environment(['local', 'testing'])) {
            throw new \RuntimeException('Synthetic fixtures are available only in local and test environments.');
        }
        $institution = DB::table('institutions')->where('demo', true)->value('id');
        if (! $institution) {
            return;
        }
        DB::transaction(function () use ($institution) {
            [$slug, $name] = GameDefaults::WORLDS[6];
            DB::table('game_worlds')->insertOrIgnore([
                'institution_id' => $institution, 'grade' => 6, 'slug' => $slug, 'name' => $name,
                'curriculum_version' => 'synthetic-demo', 'theme_config' => json_encode(['palette' => 'forest', 'style' => 'playful']),
                'status' => 'published', 'published_at' => now(), 'created_at' => now(), 'updated_at' => now(),
            ]);
            $world = DB::table('game_worlds')->where(['institution_id' => $institution, 'grade' => 6])->value('id');
            foreach (range(1, GameDefaults::LEVELS_PER_WORLD) as $number) {
                DB::table('game_levels')->insertOrIgnore([
                    'institution_id' => $institution, 'world_id' => $world, 'level_number' => $number,
                    'title' => "Level $number", 'question_count' => GameDefaults::questionCount($number),
                    'pass_percentage' => GameDefaults::PASS_PERCENTAGE, 'xp_reward' => 50 + 5 * $number,
                    'status' => 'draft', 'created_at' => now(), 'updated_at' => now(),
                ]);
            }

            // [code, category, title, asset key, price, starter, rig compatibility (null = both)]
            $catalogue = [
                ['base_female', 'base', 'Base character (female)', 'base/female', 0, true, ['female']],
                ['base_male', 'base', 'Base character (male)', 'base/male', 0, true, ['male']],
                ['hair_short_black', 'hair', 'Short hair · black', 'hair/short-black', 0, true, null],
                ['hair_short_brown', 'hair', 'Short hair · brown', 'hair/short-brown', 0, true, null],
                ['hair_long_black', 'hair', 'Long hair · black', 'hair/long-black', 0, true, null],
                ['hair_curly_black', 'hair', 'Curly hair · black', 'hair/curly-black', 0, true, null],
                ['hair_braids_brown', 'hair', 'Braids · brown', 'hair/braids-brown', 30, false, null],
                ['face_smile', 'face', 'Big smile', 'face/smile', 0, true, null],
                ['face_calm', 'face', 'Calm', 'face/calm', 0, true, null],
                ['face_wink', 'face', 'Wink', 'face/wink', 20, false, null],
                ['outfit_explorer_blue', 'clothing', 'Explorer outfit · blue', 'clothing/explorer-blue', 0, true, null],
                ['outfit_school_white', 'clothing', 'School uniform', 'clothing/school-white', 0, true, null],
                ['outfit_tshirt_green', 'clothing', 'T-shirt · green', 'clothing/tshirt-green', 0, true, null],
                ['outfit_dress_yellow', 'clothing', 'Dress · yellow', 'clothing/dress-yellow', 0, true, ['female']],
                ['outfit_kurta_maroon', 'clothing', 'Kurta · maroon', 'clothing/kurta-maroon', 0, true, ['male']],
                ['jacket_denim', 'outerwear', 'Denim jacket', 'outerwear/denim', 40, false, null],
                ['hoodie_grey', 'outerwear', 'Grey hoodie', 'outerwear/hoodie-grey', 35, false, null],
                ['coat_lab_white', 'outerwear', 'Lab coat', 'outerwear/lab-coat', 60, false, null],
                ['shoes_canvas', 'shoes', 'Canvas shoes', 'shoes/canvas', 0, true, null],
                ['shoes_sandals', 'shoes', 'Sandals', 'shoes/sandals', 0, true, null],
                ['shoes_boots', 'shoes', 'Explorer boots', 'shoes/boots', 30, false, null],
                ['glasses_round', 'accessories', 'Round glasses', 'accessories/glasses-round', 0, true, null],
                ['sunglasses', 'accessories', 'Sunglasses', 'accessories/sunglasses', 25, false, null],
                ['hat_explorer', 'accessories', 'Explorer hat', 'accessories/hat-explorer', 30, false, null],
                ['badge_star', 'accessories', 'Star badge', 'accessories/badge-star', 20, false, null],
                ['bg_forest', 'background', 'Forest', 'background/forest', 0, true, null],
                ['bg_ocean', 'background', 'Ocean', 'background/ocean', 50, false, null],
                ['bg_city', 'background', 'City', 'background/city', 50, false, null],
            ];
            DB::table('game_avatar_items')->insertOrIgnore(collect($catalogue)->map(fn ($item) => [
                'institution_id' => null, 'item_code' => $item[0], 'category' => $item[1], 'title' => $item[2],
                'asset_key' => $item[3], 'price_coins' => $item[4], 'is_starter' => $item[5],
                'compatibility' => $item[6] ? json_encode(['base' => $item[6]]) : null, 'status' => 'active',
            ])->all());
        });
    }
}
