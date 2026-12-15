<?php

namespace App\Http\Controllers\Game;

use App\Domain\AnswerMarker;
use App\Domain\Game\GameAccess;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Curriculum content tooling (roadmap phase 8). Teachers tag questions with difficulty and learning outcome,
 * and bulk-import draft questions from CSV. Imported questions are drafts: only their author can approve them,
 * matching the existing question-bank rule, and nothing is ever published without that approval.
 */
class QuestionContentController
{
    public const COLUMNS = ['topic', 'type', 'prompt', 'options', 'answer', 'explanation', 'marks', 'difficulty', 'learning_outcome'];

    public const MAX_ROWS = 500;

    /** Tag a question; content and marking are untouched, so attempt snapshots never change. */
    public function metadata(Request $request, int $questionId): array
    {
        $game = $this->teacher($request);
        $data = $request->validate(['difficulty' => 'required|integer|between:1,5', 'learningOutcome' => 'required|string|max:255']);
        DB::transaction(function () use ($game, $questionId, $data) {
            $question = $game->access->tenantQuery('questions')->whereIn('topic_id', $game->access->topics()->select('topics.id'))
                ->lockForUpdate()->find($questionId) ?? abort(404);
            if ((int) $question->difficulty === $data['difficulty'] && $question->learning_outcome === $data['learningOutcome']) {
                return;
            }
            DB::table('questions')->where('id', $question->id)->update(['difficulty' => $data['difficulty'], 'learning_outcome' => $data['learningOutcome']]);
            // Signed-off mappings that use this question go back for review.
            $levels = DB::table('game_levels')->whereIn('id', DB::table('game_level_questions')->where('question_id', $question->id)->select('level_id'))
                ->whereIn('mapping_status', [CurriculumController::APPROVED, CurriculumController::SUBMITTED])->get();
            foreach ($levels as $level) {
                DB::table('game_levels')->where('id', $level->id)->update(CurriculumController::resetFields($level));
            }
            $game->access->audit('question.metadata_updated', 'question:'.$question->id);
        });

        return ['id' => $questionId, 'difficulty' => $data['difficulty'], 'learningOutcome' => $data['learningOutcome']];
    }

    /** Validate (dryRun) or import a CSV of draft questions. All rows must be valid before anything is created. */
    public function import(Request $request): array
    {
        $game = $this->teacher($request);
        $data = $request->validate(['csv' => 'required|string|max:300000', 'dryRun' => 'sometimes|boolean']);
        $topics = $game->access->topics()->get(['id', 'slug', 'title']);
        [$rows, $errors] = $this->parse($data['csv'], $topics);

        if ($errors || ($data['dryRun'] ?? false)) {
            return ['valid' => ! $errors, 'rows' => count($rows), 'errors' => $errors, 'preview' => array_slice($rows, 0, 20), 'created' => []];
        }
        $batch = Str::lower(Str::random(12));
        $ids = DB::transaction(fn () => collect($rows)->map(function ($row) use ($game, $batch) {
            $id = DB::table('questions')->insertGetId([
                'institution_id' => $game->user()->institution_id, 'topic_id' => $row['topicId'], 'author_id' => $game->user()->id,
                'prompt' => $row['prompt'], 'type' => $row['type'], 'options' => json_encode($row['options'], JSON_UNESCAPED_UNICODE),
                'answer' => $row['answer'], 'explanation' => $row['explanation'], 'marks' => $row['marks'], 'status' => 'draft',
                'difficulty' => $row['difficulty'], 'learning_outcome' => $row['learningOutcome'],
                'provenance' => json_encode(['import' => $batch]),
            ]);
            $game->access->audit('question.imported', 'question:'.$id);

            return $id;
        })->all());

        return ['valid' => true, 'rows' => count($rows), 'errors' => [], 'preview' => [], 'created' => $ids, 'batch' => $batch];
    }

    /** Approve the signed-in teacher's own draft questions (the question bank's author-approves rule). */
    public function approve(Request $request): array
    {
        $game = $this->teacher($request);
        $data = $request->validate(['questionIds' => 'required|array|min:1|max:'.self::MAX_ROWS, 'questionIds.*' => 'required|integer|distinct']);
        $approved = DB::transaction(function () use ($game, $data) {
            $ids = $game->access->tenantQuery('questions')->where('author_id', $game->user()->id)->where('status', 'draft')
                ->whereIn('id', $data['questionIds'])->lockForUpdate()->pluck('id');
            DB::table('questions')->whereIn('id', $ids)->update(['status' => 'approved']);
            $ids->each(fn ($id) => $game->access->audit('question.approved', 'question:'.$id));

            return $ids->all();
        });

        return ['approved' => $approved, 'skipped' => array_values(array_diff($data['questionIds'], $approved))];
    }

    /** @return array{0: list<array>, 1: list<array{line: int, message: string}>} */
    private function parse(string $csv, $topics): array
    {
        $stream = fopen('php://temp', 'r+');
        fwrite($stream, preg_replace('/^\xEF\xBB\xBF/', '', $csv));
        rewind($stream);
        $header = array_map(fn ($cell) => Str::of((string) $cell)->trim()->lower()->replace(' ', '_')->toString(), fgetcsv($stream, escape: '') ?: []);
        $missing = array_diff(['topic', 'type', 'prompt', 'answer', 'difficulty', 'learning_outcome'], $header);
        if ($missing) {
            fclose($stream);

            return [[], [['line' => 1, 'message' => 'Missing column(s): '.implode(', ', $missing).'. Expected: '.implode(', ', self::COLUMNS).'.']]];
        }
        $bySlug = $topics->keyBy(fn ($topic) => Str::lower($topic->slug));
        $byTitle = $topics->keyBy(fn ($topic) => trim($topic->title));
        $rows = [];
        $errors = [];
        $line = 1;
        while (($cells = fgetcsv($stream, escape: '')) !== false) {
            $line++;
            if ($cells === [null] || ! array_filter($cells, fn ($cell) => trim((string) $cell) !== '')) {
                continue;
            }
            if (count($rows) >= self::MAX_ROWS) {
                $errors[] = ['line' => $line, 'message' => 'Import at most '.self::MAX_ROWS.' questions at a time.'];
                break;
            }
            $cell = fn (string $name) => trim((string) ($cells[array_search($name, $header, true)] ?? ''));
            $topicKey = $cell('topic');
            $topic = $bySlug[Str::lower($topicKey)] ?? $byTitle[$topicKey] ?? null;
            $type = Str::lower($cell('type'));
            $options = $type === 'choice' ? array_values(array_filter(array_map('trim', explode('|', $cell('options'))), fn ($o) => $o !== '')) : [];
            $answer = $cell('answer');
            $marks = $cell('marks') === '' ? 1 : (int) $cell('marks');
            $difficulty = (int) $cell('difficulty');
            $problem = match (true) {
                ! $topic => "Unknown topic \"$topicKey\". Use a topic slug or exact title.",
                ! in_array($type, ['choice', 'number'], true) => 'Type must be choice or number (Game Mode marks these automatically).',
                $cell('prompt') === '' || mb_strlen($cell('prompt')) > 1800 => 'Enter a prompt (up to 1800 characters).',
                $type === 'choice' && (count($options) < 2 || count($options) > 8) => 'Choice questions need 2–8 options separated by |.',
                $type === 'choice' && count(array_unique($options)) !== count($options) => 'Choice options must be different.',
                $type === 'choice' && ! in_array($answer, $options, true) => 'The answer must match one of the options exactly.',
                $type === 'number' && AnswerMarker::evaluate(['type' => 'number', 'answer' => $answer], $answer) === null => 'Number answers must be a number, decimal or fraction (e.g. 12, 0.5, 3/4).',
                $marks < 1 || $marks > 50 => 'Marks must be between 1 and 50.',
                $difficulty < 1 || $difficulty > 5 => 'Difficulty must be 1–5.',
                $cell('learning_outcome') === '' || mb_strlen($cell('learning_outcome')) > 255 => 'Enter a learning outcome (up to 255 characters).',
                mb_strlen($cell('explanation')) > 2500 => 'Explanation must be at most 2500 characters.',
                default => null,
            };
            if ($problem) {
                $errors[] = ['line' => $line, 'message' => $problem];

                continue;
            }
            $rows[] = [
                'line' => $line, 'topicId' => $topic->id, 'topicTitle' => $topic->title, 'type' => $type, 'prompt' => $cell('prompt'),
                'options' => $options, 'answer' => $answer, 'explanation' => $cell('explanation') ?: null, 'marks' => $marks,
                'difficulty' => $difficulty, 'learningOutcome' => $cell('learning_outcome'),
            ];
        }
        fclose($stream);
        if (! $rows && ! $errors) {
            $errors[] = ['line' => 2, 'message' => 'The file has no question rows.'];
        }

        return [$rows, $errors];
    }

    private function teacher(Request $request): GameAccess
    {
        $game = GameAccess::for($request->user());
        $game->access->requireRole('teacher');

        return $game;
    }
}
