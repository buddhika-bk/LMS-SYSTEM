<?php

namespace App\Http\Controllers\Game;

use App\Domain\Game\GameAccess;
use App\Domain\Game\GameDefaults;
use App\Domain\Game\GameProgress;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Teachers map existing approved questions from the question bank to a level (report §7, §17).
 * The question bank stays the source of truth; mappings are deactivated, never deleted, so history holds.
 */
class QuestionMappingController
{
    public function index(Request $request, int $levelId): array
    {
        [$game, $level, $world] = $this->context($request, $levelId);
        $data = $request->validate(['topicId' => 'nullable|integer|min:1']);
        $mapped = DB::table('game_level_questions')
            ->join('questions', 'questions.id', '=', 'game_level_questions.question_id')
            ->join('topics', 'topics.id', '=', 'game_level_questions.topic_id')
            ->where('game_level_questions.level_id', $level->id)
            ->orderBy('topics.title')->orderBy('questions.id')
            ->get(['questions.id', 'questions.prompt', 'questions.type', 'questions.status', 'questions.marks', 'questions.difficulty', 'questions.learning_outcome',
                'topics.id as topic_id', 'topics.title as topic_title', 'game_level_questions.is_active', 'game_level_questions.difficulty_weight']);
        $candidates = $this->candidates($game, $world)->whereNotIn('questions.id', $mapped->pluck('id'))
            ->when($data['topicId'] ?? null, fn ($query, $topic) => $query->where('questions.topic_id', $topic))
            ->orderBy('topics.title')->orderBy('questions.id')->limit(300)
            ->get(['questions.id', 'questions.prompt', 'questions.type', 'questions.marks', 'questions.difficulty', 'questions.learning_outcome', 'topics.id as topic_id', 'topics.title as topic_title']);
        $pool = GameProgress::poolSizes(collect([$level->id]))[$level->id] ?? 0;
        $row = fn ($question, bool $isMapped) => [
            'id' => $question->id, 'prompt' => $question->prompt, 'type' => $question->type, 'marks' => $question->marks,
            'difficulty' => $question->difficulty, 'learningOutcome' => $question->learning_outcome, 'topicId' => $question->topic_id, 'topicTitle' => $question->topic_title,
            ...($isMapped ? [
                'active' => (bool) $question->is_active, 'status' => $question->status,
                'eligible' => $question->status === 'approved' && in_array($question->type, GameDefaults::AUTO_MARKED_TYPES, true),
            ] : []),
        ];

        return [
            'world' => ['id' => $world->id, 'grade' => (int) $world->grade, 'name' => $world->name],
            'level' => [
                'id' => $level->id, 'number' => $level->level_number, 'title' => $level->title, 'status' => $level->status,
                'questionCount' => $level->question_count, 'poolSize' => $pool, 'poolTarget' => $level->question_count * 2,
            ],
            'topics' => $game->access->tenantQuery('topics')->where('grade', $world->grade)->where('approved', true)
                ->orderBy('title')->get(['id', 'title']),
            'mapped' => $mapped->map(fn ($question) => $row($question, true))->values(),
            'candidates' => $candidates->map(fn ($question) => $row($question, false))->values(),
        ];
    }

    public function store(Request $request, int $levelId): array
    {
        [$game, $level, $world] = $this->context($request, $levelId);
        $data = $request->validate(['questionIds' => 'required|array|min:1|max:200', 'questionIds.*' => 'required|integer|distinct|min:1']);
        $questions = $this->candidates($game, $world)->whereIn('questions.id', $data['questionIds'])
            ->get(['questions.id', 'questions.topic_id', 'questions.difficulty']);
        if ($questions->count() !== count($data['questionIds'])) {
            throw ValidationException::withMessages(['questionIds' => [
                "Choose approved choice or number questions from Grade {$world->grade} topics.",
            ]]);
        }
        DB::transaction(function () use ($game, $level, $questions) {
            DB::table('game_level_questions')->insertOrIgnore($questions->map(fn ($question) => [
                'level_id' => $level->id, 'question_id' => $question->id, 'topic_id' => $question->topic_id,
                'difficulty_weight' => $question->difficulty ?? 1, 'is_active' => true,
            ])->all());
            DB::table('game_level_questions')->where('level_id', $level->id)->whereIn('question_id', $questions->pluck('id'))
                ->update(['is_active' => true]);
            // New questions change what was signed off, so the mapping goes back for review.
            $reset = CurriculumController::resetFields($level);
            if ($reset) {
                DB::table('game_levels')->where('id', $level->id)->update($reset);
            }
            $game->access->audit('game.level.questions_mapped', "game_level:{$level->id}");
        });

        return $this->index($request, $levelId);
    }

    public function update(Request $request, int $levelId, int $questionId): array
    {
        [$game, $level] = $this->context($request, $levelId);
        $data = $request->validate(['active' => 'required|boolean']);
        DB::transaction(function () use ($game, $level, $questionId, $data) {
            $level = DB::table('game_levels')->lockForUpdate()->find($level->id);
            $query = DB::table('game_level_questions')->where('level_id', $level->id)->where('question_id', $questionId);
            $query->first() ?? abort(404);
            $query->update(['is_active' => $data['active']]);
            if ($level->status === 'published' && (GameProgress::poolSizes(collect([$level->id]))[$level->id] ?? 0) < $level->question_count) {
                throw ValidationException::withMessages(['active' => [
                    "A published level needs at least {$level->question_count} active questions.",
                ]]);
            }
            $game->access->audit($data['active'] ? 'game.level.question_activated' : 'game.level.question_deactivated', "game_level:{$level->id}");
        });

        return $this->index($request, $levelId);
    }

    /** Approved, auto-markable questions from approved topics of the world's grade in this institution. */
    private function candidates(GameAccess $game, object $world)
    {
        return $game->access->tenantQuery('questions')
            ->join('topics', 'topics.id', '=', 'questions.topic_id')
            ->where('topics.grade', $world->grade)->where('topics.approved', true)
            ->where('questions.status', 'approved')
            ->whereIn('questions.type', GameDefaults::AUTO_MARKED_TYPES);
    }

    /** @return array{0: GameAccess, 1: object, 2: object} */
    private function context(Request $request, int $levelId): array
    {
        $game = GameAccess::for($request->user());
        $game->access->requireRole('teacher', 'admin');
        $level = DB::table('game_levels')->where('institution_id', $game->user()->institution_id)->find($levelId) ?? abort(404);
        $world = $game->worlds()->find($level->world_id) ?? abort(404);

        return [$game, $level, $world];
    }
}
