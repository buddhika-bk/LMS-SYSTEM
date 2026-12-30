<?php

namespace App\Http\Controllers\Game;

use App\Domain\Game\GameAccess;
use App\Domain\Game\GameDefaults;
use App\Domain\Game\GameProgress;
use App\Domain\Game\GameQuestionDraft;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Teachers write bilingual game questions by grade → textbook lesson (level).
 * New questions are drafts in the shared question bank, filed under the lesson's chapter topic and
 * mapped to the level; they reach students only after the author approves them (existing approve route).
 */
class QuestionAuthoringController
{
    /** Grades 9–11, each with the teacher's world for that grade if they can manage it. */
    public function index(Request $request): array
    {
        $game = $this->teacher($request);
        $worlds = $game->worlds()->get(['id', 'grade', 'name', 'status'])->keyBy('grade');

        return ['grades' => collect(\App\Domain\Grades::ALL)->map(fn ($grade) => [
            'grade' => $grade,
            'world' => ($world = $worlds->get($grade)) ? ['id' => $world->id, 'name' => $world->name, 'status' => $world->status] : null,
        ])->values()];
    }

    /** Levels of one world in textbook order, each with the chapter topic(s) it covers and question counts. */
    public function lessons(Request $request, int $worldId): array
    {
        $game = $this->teacher($request);
        $world = $game->worlds()->find($worldId) ?? abort(404);
        $levels = $game->levels($world->id)->where('status', '!=', 'archived')->orderBy('level_number')->get();
        $links = DB::table('game_level_topics')->join('topics', 'topics.id', '=', 'game_level_topics.topic_id')
            ->whereIn('game_level_topics.level_id', $levels->pluck('id'))
            ->orderBy('game_level_topics.sequence')
            ->get(['game_level_topics.level_id', 'topics.id', 'topics.title', 'topics.title_en', 'topics.chapter_number', 'topics.textbook_part'])
            ->groupBy('level_id');
        $counts = DB::table('game_level_questions')->join('questions', 'questions.id', '=', 'game_level_questions.question_id')
            ->whereIn('game_level_questions.level_id', $levels->pluck('id'))->where('game_level_questions.is_active', true)
            ->groupBy('game_level_questions.level_id', 'questions.status')
            ->selectRaw('game_level_questions.level_id as level_id, questions.status as status, count(*) as total')->get()
            ->groupBy('level_id');
        $pools = GameProgress::poolSizes($levels->pluck('id'));

        return [
            'world' => ['id' => $world->id, 'grade' => (int) $world->grade, 'name' => $world->name],
            // Grade topics for levels not yet linked to textbook chapters.
            'topics' => $game->access->tenantQuery('topics')->where('grade', $world->grade)->where('approved', true)
                ->orderByRaw('chapter_number is null')->orderBy('chapter_number')->orderBy('title')
                ->get(['id', 'title', 'title_en as titleEn', 'chapter_number as chapterNumber']),
            'levels' => $levels->map(fn ($level) => [
                'id' => $level->id, 'number' => (int) $level->level_number, 'title' => $level->title, 'titleEn' => $level->title_en,
                'status' => $level->status, 'questionCount' => (int) $level->question_count, 'poolSize' => $pools[$level->id] ?? 0,
                'drafts' => (int) ($counts->get($level->id)?->firstWhere('status', 'draft')->total ?? 0),
                'chapters' => ($links->get($level->id) ?? collect())->map(fn ($topic) => [
                    'topicId' => $topic->id, 'title' => $topic->title, 'titleEn' => $topic->title_en,
                    'chapterNumber' => $topic->chapter_number !== null ? (int) $topic->chapter_number : null,
                    'part' => $topic->textbook_part !== null ? (int) $topic->textbook_part : null,
                ])->values(),
            ])->values(),
        ];
    }

    /** Questions mapped to a level (optionally one chapter), with answer keys for the teacher. */
    public function questions(Request $request, int $levelId): array
    {
        [$game, $level] = $this->context($request, $levelId);
        $data = $request->validate(['topicId' => 'nullable|integer|min:1']);

        return $this->list($game, $level, $data['topicId'] ?? null);
    }

    private function list(GameAccess $game, object $level, ?int $topicId): array
    {
        $rows = DB::table('game_level_questions')->join('questions', 'questions.id', '=', 'game_level_questions.question_id')
            ->leftJoin('users', 'users.id', '=', 'questions.author_id')
            ->where('game_level_questions.level_id', $level->id)
            ->when($topicId, fn ($query, $topic) => $query->where('questions.topic_id', $topic))
            ->orderByDesc('questions.id')
            ->get(['questions.*', 'users.name as author_name', 'game_level_questions.is_active']);

        return ['questions' => $rows->map(fn ($question) => [
            ...GameQuestionDraft::present($question),
            'active' => (bool) $question->is_active,
            'authorName' => $question->author_name,
            'mine' => (int) $question->author_id === (int) $game->user()->id,
            'eligible' => $question->status === 'approved' && in_array($question->type, GameDefaults::AUTO_MARKED_TYPES, true),
        ])->values()];
    }

    public function store(Request $request, int $levelId): array
    {
        [$game, $level, $world] = $this->context($request, $levelId);
        $topic = $this->topicFor($request, $game, $level, $world);
        $columns = GameQuestionDraft::columns($request->all());

        $id = DB::transaction(function () use ($game, $level, $topic, $columns) {
            $id = DB::table('questions')->insertGetId([
                ...$columns, 'institution_id' => $game->user()->institution_id, 'topic_id' => $topic->id,
                'author_id' => $game->user()->id, 'status' => 'draft',
                'provenance' => json_encode(['source' => 'game_authoring', 'level' => $level->id], JSON_UNESCAPED_UNICODE),
            ]);
            DB::table('game_level_questions')->insert([
                'level_id' => $level->id, 'question_id' => $id, 'topic_id' => $topic->id,
                'difficulty_weight' => $columns['difficulty'] ?? 1, 'is_active' => true,
            ]);
            if ($reset = CurriculumController::resetFields($level)) {
                DB::table('game_levels')->where('id', $level->id)->update($reset);
            }
            $game->access->audit('question.created', 'question:'.$id);

            return $id;
        });

        return ['id' => $id, ...$this->list($game, $level, $topic->id)];
    }

    /** Authors edit their own drafts. Approved questions are deactivated and replaced, so attempt history holds. */
    public function update(Request $request, int $levelId, int $questionId): array
    {
        [$game, $level, $world] = $this->context($request, $levelId);
        $question = DB::table('game_level_questions')->join('questions', 'questions.id', '=', 'game_level_questions.question_id')
            ->where('game_level_questions.level_id', $level->id)->where('questions.id', $questionId)
            ->first(['questions.*']) ?? abort(404);
        if ((int) $question->author_id !== (int) $game->user()->id || $question->status !== 'draft') {
            throw ValidationException::withMessages(['question' => ['Only the author can edit a question, and only while it is a draft.']]);
        }
        $topic = $this->topicFor($request, $game, $level, $world);
        $columns = GameQuestionDraft::columns($request->all());
        DB::transaction(function () use ($game, $level, $question, $topic, $columns) {
            DB::table('questions')->where('id', $question->id)->update([...$columns, 'topic_id' => $topic->id]);
            DB::table('game_level_questions')->where('level_id', $level->id)->where('question_id', $question->id)
                ->update(['topic_id' => $topic->id, 'difficulty_weight' => $columns['difficulty'] ?? 1]);
            $game->access->audit('question.updated', 'question:'.$question->id);
        });

        return $this->list($game, $level, $topic->id);
    }

    /** The chapter a question is filed under: one of the level's chapters, or any approved topic of the grade. */
    private function topicFor(Request $request, GameAccess $game, object $level, object $world): object
    {
        $topicId = (int) $request->input('topicId');
        $chapters = DB::table('game_level_topics')->where('level_id', $level->id)->pluck('topic_id');
        $topic = $game->access->tenantQuery('topics')->where('grade', $world->grade)->where('approved', true)->find($topicId);
        if (! $topic || ($chapters->isNotEmpty() && ! $chapters->contains($topic->id))) {
            throw ValidationException::withMessages(['topicId' => ["Choose a lesson from this level of Grade {$world->grade}."]]);
        }

        return $topic;
    }

    private function teacher(Request $request): GameAccess
    {
        $game = GameAccess::for($request->user());
        $game->access->requireRole('teacher');

        return $game;
    }

    /** @return array{0: GameAccess, 1: object, 2: object} */
    private function context(Request $request, int $levelId): array
    {
        $game = $this->teacher($request);
        $level = DB::table('game_levels')->where('institution_id', $game->user()->institution_id)->find($levelId) ?? abort(404);
        $world = $game->worlds()->find($level->world_id) ?? abort(404);

        return [$game, $level, $world];
    }
}
