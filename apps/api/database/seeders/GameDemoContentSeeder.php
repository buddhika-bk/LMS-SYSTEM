<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * LOCAL DEMO ONLY: synthetic, teacher-attributed practice questions so the first three Grade 6 levels can be
 * played. Real deployments must use teacher-created, curriculum-mapped questions (report §7, §9).
 * Not run in the test environment, so feature tests control their own pools.
 */
class GameDemoContentSeeder extends Seeder
{
    public function run(): void
    {
        if (! app()->environment('local')) {
            return;
        }
        $institution = DB::table('institutions')->where('demo', true)->value('id');
        $world = DB::table('game_worlds')->where(['institution_id' => $institution, 'grade' => 6])->first();
        if (! $world || DB::table('questions')->where('institution_id', $institution)->whereNotNull('provenance->synthetic')->exists()) {
            return;
        }
        $teacher = DB::table('users')->where('institution_id', $institution)->where('role', 'teacher')->value('id');
        $topics = DB::table('topics')->where('institution_id', $institution)->pluck('id', 'slug');
        mt_srand(6);

        $make = [
            'numbers' => function () { $a = mt_rand(12, 89); $b = mt_rand(11, 60);

                return ["අගය සොයන්න: $a + $b", 'number', [], (string) ($a + $b), 'Add two-digit whole numbers']; },
            'decimals' => function () { $a = mt_rand(1, 8); $b = mt_rand(1, 9 - $a);

                return ["0.$a + 0.$b කීයද?", 'number', [], '0.'.($a + $b), 'Add tenths']; },
            'fractions' => function () { $d = [4, 5, 6, 8, 10][mt_rand(0, 4)]; $a = mt_rand(1, $d - 2); $b = mt_rand(1, $d - 1 - $a);

                return ["$a/$d + $b/$d ගණනය කරන්න.", 'number', [], ($a + $b)."/$d", 'Add fractions with equal denominators']; },
            'measurement' => function () { $m = mt_rand(2, 60);

                return ["මීටර $m ක් සෙන්ටිමීටර කීයද?", 'number', [], (string) ($m * 100), 'Convert metres to centimetres']; },
            'geometry' => function () { $angle = mt_rand(0, 3) === 0 ? 90 : 5 * mt_rand(2, 34);
                $answer = $angle < 90 ? 'සුළු කෝණය' : ($angle === 90 ? 'සෘජු කෝණය' : 'මහා කෝණය');

                return ["අංශක $angle ක කෝණයක් කුමන වර්ගයේද?", 'choice', ['සුළු කෝණය', 'සෘජු කෝණය', 'මහා කෝණය'], $answer, 'Classify angles']; },
            'data' => function () { $a = mt_rand(10, 40); $b = mt_rand(2, $a - 1);

                return ["තීරු ප්‍රස්තාරයේ අගයන් $a සහ $b අතර වෙනස කීයද?", 'number', [], (string) ($a - $b), 'Compare values in a bar chart']; },
        ];
        $levels = DB::table('game_levels')->where('world_id', $world->id)->orderBy('level_number')->pluck('id');
        $plan = [0 => ['numbers', 'decimals'], 1 => ['fractions', 'measurement'], 2 => ['geometry', 'data']];

        DB::transaction(function () use ($make, $plan, $levels, $topics, $institution, $teacher) {
            foreach ($plan as $levelIndex => $slugs) {
                foreach ($slugs as $slug) {
                    $seen = [];
                    // Bounded so a generator with too few unique prompts can never loop forever.
                    for ($tries = 0; count($seen) < 24 && $tries < 1000; $tries++) {
                        [$prompt, $type, $options, $answer, $outcome] = $make[$slug]();
                        if (isset($seen[$prompt])) {
                            continue;
                        }
                        $seen[$prompt] = true;
                        $question = DB::table('questions')->insertGetId([
                            'institution_id' => $institution, 'topic_id' => $topics[$slug], 'author_id' => $teacher,
                            'prompt' => $prompt, 'type' => $type, 'options' => json_encode($options, JSON_UNESCAPED_UNICODE),
                            'answer' => $answer, 'marks' => 1, 'status' => 'approved', 'difficulty' => 1,
                            'learning_outcome' => $outcome, 'provenance' => json_encode(['synthetic' => true]),
                        ]);
                        DB::table('game_level_questions')->insert([
                            'level_id' => $levels[$levelIndex], 'question_id' => $question, 'topic_id' => $topics[$slug],
                        ]);
                    }
                }
            }
            DB::table('game_levels')->whereIn('id', $levels->take(3))->update(['status' => 'published', 'published_at' => now()]);
            $equationMatch = DB::table('game_mini_games')->where('code', 'equation_match')->value('id');
            DB::table('game_level_mini_games')->insert($levels->take(3)->map(fn ($level) => [
                'level_id' => $level, 'mini_game_id' => $equationMatch, 'bonus_xp' => 20, 'bonus_coins' => 10, 'is_active' => true,
            ])->all());
        });
    }
}
