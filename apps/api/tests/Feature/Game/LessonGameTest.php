<?php

namespace Tests\Feature\Game;

use App\Domain\Game\LessonGames;
use App\Domain\Game\MiniGames\LessonCatalog;
use App\Domain\Game\MiniGames\LessonGame;
use App\Domain\Game\MiniGames\LessonTopics;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class LessonGameTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    public function test_every_level_has_its_own_distinct_lesson_game_that_build_valid_boards(): void
    {
        $game = new LessonGame;
        $names = [];
        foreach (\App\Domain\Grades::ALL as $grade) {
            $count = 100;
            $this->assertCount($count, LessonCatalog::games($grade), "Grade $grade");
            $gradeNames = [];
            foreach (range(1, $count) as $number) {
                $lesson = LessonCatalog::for($grade, $number);
                $this->assertNotNull($lesson, "Grade $grade level $number");
                $gradeNames[] = $lesson['en'];
                $names[] = $lesson['si'];
                foreach ($lesson['topics'] as $topic) {
                    $this->assertNotSame('', (string) LessonTopics::item($topic, $grade)['a'], "Grade $grade level $number topic $topic");
                }
                if ($lesson['style'] === 'sort') {
                    $this->assertNotNull(LessonTopics::sort($lesson['topics'][0], $grade), "{$lesson['en']} needs a sorting set");
                }
                foreach (range(1, $number % 10 === 1 ? 2 : 1) as $run) { // boards are random; build some twice
                    $board = $game->generateFor($grade, $lesson);
                    $config = $board['config'];
                    $json = json_encode($config);
                    $this->assertStringNotContainsString('correct', $json);
                    $this->assertStringNotContainsString('binOf', $json);
                    $this->assertStringNotContainsString('pairOf', $json);
                    match ($config['mode']) {
                        'choice' => $this->assertChoiceBoard($config, $board['secret'], $lesson['en']),
                        'match' => $this->assertMatchBoard($config, $lesson['en']),
                        'sort' => $this->assertSortBoard($config, $lesson['en']),
                    };
                }
            }
            $this->assertCount($count, array_unique($gradeNames), "Each Grade $grade level has its own game name.");
        }
        $this->assertCount(300, $names);
    }

    private function assertChoiceBoard(array $config, array $secret, string $name): void
    {
        $this->assertCount(LessonGame::ROUNDS, $config['rounds'], $name);
        foreach ($config['rounds'] as $i => $round) {
            $labels = array_column($round['choices'], 'label');
            $this->assertGreaterThanOrEqual(3, count($labels), "$name round $i: ".json_encode($round));
            $this->assertSame(count($labels), count(array_unique($labels)), "$name duplicate choices: ".json_encode($round));
            $this->assertContains($secret['correct'][$i], array_column($round['choices'], 'id'));
            $this->assertNotSame('', trim($round['prompt']['en']));
        }
    }

    private function assertMatchBoard(array $config, string $name): void
    {
        $this->assertSame(LessonGame::PAIRS, $config['pairs'], $name);
        $this->assertCount(2 * LessonGame::PAIRS, $config['cards']);
        $answers = array_column(array_filter($config['cards'], fn ($card) => $card['kind'] === 'answer'), 'label');
        $this->assertSame(count($answers), count(array_unique($answers)), $name);
    }

    private function assertSortBoard(array $config, string $name): void
    {
        $this->assertGreaterThanOrEqual(2, count($config['bins']), $name);
        $this->assertGreaterThanOrEqual(7, count($config['items']), $name);
        $this->assertLessThanOrEqual(count($config['items']), $config['required']);
    }

    public function test_answers_are_checked_on_the_server_and_only_the_first_answer_counts(): void
    {
        $game = new LessonGame;
        $board = $game->generateFor(9, LessonCatalog::for(9, 1)); // a pick-the-answer (balloon) level
        $state = ['config' => $board['config'], 'secret' => $board['secret']];

        foreach ($board['config']['rounds'] as $i => $round) {
            $right = $board['secret']['correct'][$i];
            $wrong = collect($round['choices'])->firstWhere(fn ($choice) => $choice['id'] !== $right)['id'];
            if ($i < 2) {
                [$state, $response] = $game->move($state, ['round' => $i, 'choice' => $wrong]);
                $this->assertFalse($response['correct']);
                $this->assertSame($right, $response['answer']);
            }
            [$state, $response] = $game->move($state, ['round' => $i, 'choice' => $right]);
            $this->assertTrue($response['correct']);
        }
        $this->assertSame(6, $response['score'], 'Two rounds were answered wrong first, so they stay wrong.');
        $this->assertNull($game->validate($board['config'], $board['secret'], ['moves' => $state['moves']]));

        $state['moves']['answers']['2'] = false;
        $this->assertNotNull($game->validate($board['config'], $board['secret'], ['moves' => $state['moves']]));
    }

    public function test_student_plays_a_lesson_game_end_to_end_and_cannot_fake_completion(): void
    {
        config(['learning.game_enabled' => true]);
        $this->assertGreaterThan(0, LessonGames::assignAll());
        $level = DB::table('game_levels')->orderBy('level_number')->first();
        DB::table('game_levels')->where('id', $level->id)->update(['status' => 'published', 'published_at' => now()]);
        $student = User::where('email', 'student@demo.mathpath.lk')->sole();
        $this->actingAs($student)->getJson('/api/v1/game/dashboard')->assertOk();
        $profile = DB::table('student_game_profiles')->value('id');
        DB::table('student_game_progress')->insert(['profile_id' => $profile, 'level_id' => $level->id, 'state' => 'completed',
            'best_percentage' => 100, 'quiz_passed_at' => now(), 'completed_at' => now()]);

        $lesson = LessonCatalog::for(9, (int) $level->level_number);
        $session = $this->postJson("/api/v1/game/levels/{$level->id}/mini-game-attempts")->assertOk()
            ->assertJsonPath('miniGame.code', 'lesson_game')->assertJsonPath('miniGame.title', $lesson['en'])
            ->assertJsonPath('miniGame.titleSi', $lesson['si'])->assertJsonPath('config.style', $lesson['style'])->json();
        $this->assertArrayNotHasKey('secret', $session['config']);
        $base = "/api/v1/game/mini-game-attempts/{$session['attemptId']}";
        $token = $session['sessionToken'];

        // Claiming completion without playing is refused.
        $this->postJson("$base/complete", ['sessionToken' => $token, 'evidence' => ['done' => true]])->assertUnprocessable();
        $this->postJson("$base/moves", ['sessionToken' => 'wrong', 'round' => 0, 'choice' => 'x'])->assertUnprocessable();

        $secret = json_decode(DB::table('game_mini_game_attempts')->where('id', $session['attemptId'])->value('objective_state'), true)['secret'];
        $config = $session['config'];
        match ($config['mode']) {
            'choice' => collect($config['rounds'])->each(fn ($round, $i) => $this->postJson("$base/moves", ['sessionToken' => $token, 'round' => $i, 'choice' => $secret['correct'][$i]])
                ->assertOk()->assertJsonPath('correct', true)),
            'sort' => collect($config['items'])->each(fn ($item) => $this->postJson("$base/moves", ['sessionToken' => $token, 'item' => $item['id'], 'bin' => $secret['binOf'][$item['id']]])
                ->assertOk()->assertJsonPath('correct', true)),
            'match' => collect($secret['pairOf'])->groupBy(fn ($pair) => $pair, true)->each(fn ($ids) => $this->postJson("$base/moves", ['sessionToken' => $token, 'a' => $ids->keys()[0], 'b' => $ids->keys()[1]])
                ->assertOk()->assertJsonPath('correct', true)),
        };
        $this->postJson("$base/complete", ['sessionToken' => $token, 'evidence' => ['done' => true]])->assertOk()
            ->assertJsonPath('rewards.xp', 20)->assertJsonPath('rewards.coins', 10);
        $this->getJson('/api/v1/game/worlds/'.$level->world_id.'/map')->assertJsonPath('nodes.0.miniGame', 'completed');
    }

    public function test_migration_gives_every_level_its_own_lesson_game(): void
    {
        $levels = DB::table('game_levels')->join('game_worlds', 'game_worlds.id', '=', 'game_levels.world_id')
            ->get(['grade', 'level_number'])->filter(fn ($level) => LessonCatalog::for((int) $level->grade, (int) $level->level_number) !== null)->count();
        $this->assertGreaterThan(0, $levels);
        (require database_path('migrations/2026_11_30_000003_lesson_games.php'))->up();
        $game = DB::table('game_mini_games')->where('code', 'lesson_game')->value('id');
        $active = DB::table('game_level_mini_games')->where('is_active', true)->get();
        $this->assertCount($levels, $active);
        $this->assertTrue($active->every(fn ($row) => (int) $row->mini_game_id === (int) $game));
    }
}
