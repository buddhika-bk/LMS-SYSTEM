<?php

namespace App\Domain\Game;

use App\Http\Controllers\Game\CurriculumController;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Makes a grade's first levels playable from its imported textbook questions, on behalf of a named
 * administrator: approves the curriculum-import drafts mapped to each level, signs off the curriculum
 * mapping, gives the level a bonus game, and publishes the level and its world. Every step is audited
 * under the administrator. Levels that still fail the curriculum checklist are left unpublished.
 */
final class LevelReadiness
{
    /**
     * @param  list<int>  $levelNumbers
     * @return list<array{level: int, title: string, approved: int, pool: int, needed: int, miniGame: ?string, status: string, problems: list<string>}>
     */
    public static function run(int $grade, array $levelNumbers, int $institutionId, int $reviewerId, bool $textbookOnly): array
    {
        $reviewer = DB::table('users')->where('id', $reviewerId)->where('institution_id', $institutionId)->where('role', 'admin')->first()
            ?? throw new RuntimeException('The reviewer must be an administrator of this institution.');
        $world = DB::table('game_worlds')->where('institution_id', $institutionId)->where('grade', $grade)->first()
            ?? throw new RuntimeException("There is no Grade $grade world. Create it and run game:import-curriculum $grade first.");
        abort_if($world->status === 'archived', 422, 'This world is archived.');

        return DB::transaction(function () use ($world, $levelNumbers, $reviewer, $textbookOnly, $grade) {
            $audit = fn (string $action, string $resource) => DB::table('audit_logs')->insert([
                'institution_id' => $reviewer->institution_id, 'actor_id' => $reviewer->id,
                'action' => $action, 'resource' => $resource, 'created_at' => now(),
            ]);
            $games = DB::table('game_mini_games')->where('status', 'active')
                ->where('min_grade', '<=', $grade)->where('max_grade', '>=', $grade)->orderBy('id')->get();
            $results = [];
            $levels = DB::table('game_levels')->where('world_id', $world->id)->whereIn('level_number', $levelNumbers)
                ->orderBy('level_number')->lockForUpdate()->get();

            foreach ($levels as $level) {
                $links = DB::table('game_level_questions')->join('questions', 'questions.id', '=', 'game_level_questions.question_id')
                    ->where('game_level_questions.level_id', $level->id);
                $imported = fn ($query) => $query->where('questions.provenance->source', 'curriculum_import');

                // 1. Approve this level's textbook drafts.
                $drafts = (clone $links)->where($imported)->where('questions.status', 'draft')->pluck('questions.id');
                DB::table('questions')->whereIn('id', $drafts)->update(['status' => 'approved']);
                $drafts->each(fn ($id) => $audit('question.approved', 'question:'.$id));

                // 2. Optionally keep only textbook questions in the quiz pool (other questions stay in the bank).
                if ($textbookOnly) {
                    // A missing "source" key reads as NULL, which != never matches, so test for it explicitly.
                    $others = (clone $links)->where(fn ($query) => $query->whereNull('questions.provenance')
                        ->orWhereNull('questions.provenance->source')
                        ->orWhere('questions.provenance->source', '!=', 'curriculum_import'))
                        ->where('game_level_questions.is_active', true)->pluck('game_level_questions.question_id');
                    if ($others->isNotEmpty()) {
                        DB::table('game_level_questions')->where('level_id', $level->id)->whereIn('question_id', $others)->update(['is_active' => false]);
                        $audit('game.level.questions_unmapped', 'game_level:'.$level->id);
                    }
                }

                // 3. Sign off the curriculum mapping if the checklist passes.
                $level = DB::table('game_levels')->find($level->id);
                $problems = CurriculumController::checklist($level)['problems'];
                if (! $problems && $level->mapping_status !== CurriculumController::APPROVED) {
                    DB::table('game_levels')->where('id', $level->id)->update([
                        'mapping_status' => CurriculumController::APPROVED,
                        'mapping_submitted_by' => $level->mapping_submitted_by ?? $reviewer->id,
                        'mapping_submitted_at' => $level->mapping_submitted_at ?? now(),
                        'mapping_reviewed_by' => $reviewer->id, 'mapping_reviewed_at' => now(),
                        'mapping_notes' => 'Signed off with game:ready-levels from the imported textbook content.', 'updated_at' => now(),
                    ]);
                    $audit('game.curriculum.approved', 'game_level:'.$level->id);
                }

                // 4. Give the level a bonus game if it has none, rotating through this grade's playable games.
                $active = DB::table('game_level_mini_games')->join('game_mini_games', 'game_mini_games.id', '=', 'game_level_mini_games.mini_game_id')
                    ->where('game_level_mini_games.level_id', $level->id)->where('game_level_mini_games.is_active', true)
                    ->where('game_mini_games.status', 'active')->value('game_mini_games.title');
                if (MiniGames\LessonCatalog::for($grade, (int) $level->level_number)) {
                    // Every Grade 6–11 level has its own lesson game (LessonCatalog); keep it current.
                    if ($active !== 'Lesson game') {
                        $audit('game.level.mini_game_updated', 'game_level:'.$level->id);
                    }
                    LessonGames::assign($level, $grade);
                    $active = 'Lesson game';
                } elseif ($active === null && $games->isNotEmpty()) {
                    $choice = $games[($level->level_number - 1) % $games->count()];
                    DB::table('game_level_mini_games')->where('level_id', $level->id)->update(['is_active' => false]);
                    DB::table('game_level_mini_games')->updateOrInsert(
                        ['level_id' => $level->id, 'mini_game_id' => $choice->id],
                        ['is_active' => true, 'bonus_xp' => 20, 'bonus_coins' => 10],
                    );
                    $audit('game.level.mini_game_updated', 'game_level:'.$level->id);
                    $active = $choice->title;
                }

                // 5. Publish when the pool is large enough and the mapping is signed off.
                $level = DB::table('game_levels')->find($level->id);
                $pool = GameProgress::poolSizes(collect([$level->id]))[$level->id] ?? 0;
                $ready = ! $problems && $pool >= $level->question_count;
                if ($ready && $level->status !== 'published') {
                    DB::table('game_levels')->where('id', $level->id)->update([
                        'status' => 'published', 'published_at' => $level->published_at ?? now(), 'updated_at' => now(),
                    ]);
                    $audit('game.level.published', 'game_level:'.$level->id);
                }

                $results[] = [
                    'level' => (int) $level->level_number, 'title' => $level->title_en ?? $level->title, 'approved' => $drafts->count(),
                    'pool' => $pool, 'needed' => (int) $level->question_count, 'miniGame' => $active,
                    'status' => $ready ? 'published' : $level->status, 'problems' => $problems,
                ];
            }

            if ($world->status === 'draft' && collect($results)->contains('status', 'published')) {
                DB::table('game_worlds')->where('id', $world->id)->update(['status' => 'published', 'published_at' => $world->published_at ?? now(), 'updated_at' => now()]);
                $audit('game.world.published', 'game_world:'.$world->id);
            }

            return $results;
        });
    }
}
