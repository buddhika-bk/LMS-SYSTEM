<?php

namespace App\Http\Controllers\Game;

use App\Domain\Game\GameAccess;
use App\Domain\Game\GameDefaults;
use App\Domain\Game\GameProgress;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Report §17. Admins create and publish grade worlds for their institution; teachers and admins configure
 * levels for worlds in their scope. Published content is archived, never deleted.
 */
class GameManagementController
{
    public function createWorld(Request $request): array
    {
        $game = GameAccess::for($request->user());
        $game->access->requireRole('admin');
        $data = $request->validate([
            'grade' => ['required', 'integer', Rule::in(array_keys(GameDefaults::WORLDS))],
            'name' => 'nullable|string|max:120',
            'curriculumVersion' => 'nullable|string|max:40',
        ]);
        $institution = $game->user()->institution_id;
        if (DB::table('game_worlds')->where(['institution_id' => $institution, 'grade' => $data['grade']])->exists()) {
            throw ValidationException::withMessages(['grade' => ['This grade already has a world.']]);
        }
        [$slug, $name] = GameDefaults::WORLDS[$data['grade']];

        $id = DB::transaction(function () use ($game, $data, $institution, $slug, $name) {
            $id = DB::table('game_worlds')->insertGetId([
                'institution_id' => $institution, 'grade' => $data['grade'], 'slug' => $slug,
                'name' => $data['name'] ?? $name, 'curriculum_version' => $data['curriculumVersion'] ?? null,
                'status' => 'draft', 'created_at' => now(), 'updated_at' => now(),
            ]);
            DB::table('game_levels')->insert(collect(range(1, GameDefaults::LEVELS_PER_WORLD))->map(fn ($number) => [
                'institution_id' => $institution, 'world_id' => $id, 'level_number' => $number,
                'title' => "Level $number", 'question_count' => GameDefaults::questionCount($number),
                'pass_percentage' => GameDefaults::PASS_PERCENTAGE, 'xp_reward' => 50 + 5 * $number,
                'status' => 'draft', 'created_at' => now(), 'updated_at' => now(),
            ])->all());
            $game->access->audit('game.world.created', 'game_world:'.$id);

            return $id;
        });

        return $this->world($request, $id);
    }

    public function updateWorld(Request $request, int $id): array
    {
        $game = GameAccess::for($request->user());
        $game->access->requireRole('admin');
        $data = $request->validate([
            'name' => 'sometimes|required|string|max:120',
            'curriculumVersion' => 'sometimes|nullable|string|max:40',
            'status' => 'sometimes|required|in:draft,published,archived',
        ]);
        DB::transaction(function () use ($game, $data, $id) {
            $world = $game->worlds()->lockForUpdate()->find($id) ?? abort(404);
            if (isset($data['status']) && $data['status'] === 'draft' && $world->published_at !== null) {
                throw ValidationException::withMessages(['status' => ['A world that has been published can only be archived.']]);
            }
            $changes = array_filter([
                'name' => $data['name'] ?? null,
                'status' => $data['status'] ?? null,
            ], fn ($value) => $value !== null);
            if (array_key_exists('curriculumVersion', $data)) {
                $changes['curriculum_version'] = $data['curriculumVersion'];
            }
            if (($data['status'] ?? null) === 'published' && $world->published_at === null) {
                $changes['published_at'] = now();
            }
            DB::table('game_worlds')->where('id', $id)->update([...$changes, 'updated_at' => now()]);
            $game->access->audit('game.world.'.($data['status'] ?? 'updated'), 'game_world:'.$id);
        });

        return $this->world($request, $id);
    }

    /** World configuration with each level's eligible question pool. */
    public function world(Request $request, int $id): array
    {
        $game = GameAccess::for($request->user());
        $game->access->requireRole('teacher', 'admin');
        $world = $game->worlds()->find($id) ?? abort(404);
        $levels = DB::table('game_levels')->where('world_id', $id)->orderBy('level_number')->get();
        $pools = GameProgress::poolSizes($levels->pluck('id'));

        return [
            'world' => [
                'id' => $world->id, 'grade' => (int) $world->grade, 'name' => $world->name, 'slug' => $world->slug,
                'curriculumVersion' => $world->curriculum_version, 'status' => $world->status,
                'publishedAt' => $world->published_at,
            ],
            'levels' => $levels->map(fn ($level) => self::level($level, $pools[$level->id] ?? 0))->values(),
        ];
    }

    public function updateLevel(Request $request, int $id): array
    {
        $game = GameAccess::for($request->user());
        $game->access->requireRole('teacher', 'admin');
        $data = $request->validate([
            'title' => 'sometimes|required|string|max:160',
            'topicSummary' => 'sometimes|nullable|string|max:1000',
            'questionCount' => 'sometimes|required|integer|between:1,100',
            'passPercentage' => 'sometimes|required|integer|between:1,100',
            'xpReward' => 'sometimes|required|integer|between:0,1000',
            'maxAttempts' => 'sometimes|nullable|integer|between:1,50',
            'status' => 'sometimes|required|in:draft,published,archived',
        ]);

        $level = DB::transaction(function () use ($game, $data, $id) {
            $level = DB::table('game_levels')->where('institution_id', $game->user()->institution_id)
                ->lockForUpdate()->find($id) ?? abort(404);
            $world = $game->worlds()->find($level->world_id) ?? abort(404);
            $status = $data['status'] ?? $level->status;
            $questionCount = $data['questionCount'] ?? $level->question_count;
            if ($status === 'draft' && $level->published_at !== null) {
                throw ValidationException::withMessages(['status' => ['A level that has been published can only be archived.']]);
            }
            if ($status === 'published') {
                abort_if($world->status === 'archived', 422, 'This world is archived.');
                $pool = GameProgress::poolSizes(collect([$level->id]))[$level->id] ?? 0;
                if ($pool < $questionCount) {
                    throw ValidationException::withMessages(['status' => [
                        "Map at least $questionCount approved choice or number questions before publishing (currently $pool). Aim for "
                        .($questionCount * 2).'–'.($questionCount * 3).'.',
                    ]]);
                }
            }
            $changes = collect([
                'title' => 'title', 'topicSummary' => 'topic_summary', 'questionCount' => 'question_count',
                'passPercentage' => 'pass_percentage', 'xpReward' => 'xp_reward', 'maxAttempts' => 'max_attempts',
                'status' => 'status',
            ])->filter(fn ($column, $field) => array_key_exists($field, $data))
                ->mapWithKeys(fn ($column, $field) => [$column => $data[$field]])->all();
            if ($status === 'published' && $level->published_at === null) {
                $changes['published_at'] = now();
            }
            DB::table('game_levels')->where('id', $id)->update([...$changes, 'updated_at' => now()]);
            $game->access->audit($level->status !== $status ? "game.level.$status" : 'game.level.updated', 'game_level:'.$id);

            return DB::table('game_levels')->find($id);
        });

        return ['level' => self::level($level, GameProgress::poolSizes(collect([$level->id]))[$level->id] ?? 0)];
    }

    private static function level(object $level, int $pool): array
    {
        return [
            'id' => $level->id, 'number' => $level->level_number, 'title' => $level->title,
            'topicSummary' => $level->topic_summary, 'questionCount' => $level->question_count,
            'passPercentage' => $level->pass_percentage, 'xpReward' => $level->xp_reward,
            'maxAttempts' => $level->max_attempts, 'status' => $level->status,
            'poolSize' => $pool, 'poolTarget' => $level->question_count * 2,
            'canPublish' => $pool >= $level->question_count,
        ];
    }
}
