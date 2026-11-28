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

            $starter = [
                ['base_female', 'base', 'Base character (female)', 'avatar/base/female'],
                ['base_male', 'base', 'Base character (male)', 'avatar/base/male'],
                ['hair_short_black', 'hair', 'Short hair · black', 'avatar/hair/short-black'],
                ['hair_long_black', 'hair', 'Long hair · black', 'avatar/hair/long-black'],
                ['outfit_explorer_blue', 'clothing', 'Explorer outfit · blue', 'avatar/clothing/explorer-blue'],
                ['outfit_school_white', 'clothing', 'School uniform', 'avatar/clothing/school-white'],
                ['shoes_canvas', 'shoes', 'Canvas shoes', 'avatar/shoes/canvas'],
            ];
            DB::table('game_avatar_items')->insertOrIgnore(collect($starter)->map(fn ($item) => [
                'institution_id' => null, 'item_code' => $item[0], 'category' => $item[1], 'title' => $item[2],
                'asset_key' => $item[3], 'price_coins' => 0, 'is_starter' => true, 'status' => 'active',
            ])->all());
        });
    }
}
