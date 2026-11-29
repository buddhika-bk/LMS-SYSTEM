<?php

namespace App\Domain\Game;

use App\Domain\AnswerMarker;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Mandatory level quiz (report §4, §7). Questions are chosen once when the attempt starts and frozen in an
 * immutable snapshot; Laravel alone marks answers and decides pass/fail. There is deliberately no skip path.
 */
class QuizService
{
    /** Approved, active, auto-markable questions mapped to the level. */
    public static function eligible(object $level): Collection
    {
        return DB::table('game_level_questions')
            ->join('questions', 'questions.id', '=', 'game_level_questions.question_id')
            ->join('topics', 'topics.id', '=', 'game_level_questions.topic_id')
            ->where('game_level_questions.level_id', $level->id)
            ->where('game_level_questions.is_active', true)
            ->where('questions.status', 'approved')
            ->where('questions.institution_id', $level->institution_id)
            ->whereIn('questions.type', GameDefaults::AUTO_MARKED_TYPES)
            ->get(['questions.*', 'topics.title as topic_title', 'topics.title_en as topic_title_en', 'game_level_questions.difficulty_weight']);
    }

    /**
     * Topic-balanced random selection: shuffle within each topic, push questions this student saw in recent
     * attempts of the level to the back, then take round-robin across topics. No duplicates by construction.
     */
    public static function select(Collection $pool, int $count, array $recentlySeen): Collection
    {
        $seen = array_flip($recentlySeen);
        $groups = $pool->groupBy('topic_id')->map(fn (Collection $group) => $group->shuffle()
            ->sortBy(fn ($question) => isset($seen[$question->id]) ? 1 : 0)->values())->shuffle()->values();
        $picked = collect();
        for ($round = 0; $picked->count() < $count && $groups->contains(fn ($group) => $group->has($round)); $round++) {
            foreach ($groups as $group) {
                if ($picked->count() < $count && $group->has($round)) {
                    $picked->push($group[$round]);
                }
            }
        }

        return $picked->shuffle()->values();
    }

    /** Start a new attempt or resume the open one. Caller holds a lock on the profile row. */
    public static function start(object $profile, object $level, ?string $idempotencyKey): int
    {
        if ($idempotencyKey !== null) {
            $existing = DB::table('game_attempts')->where('profile_id', $profile->id)->where('idempotency_key', $idempotencyKey)->value('id');
            if ($existing) {
                return $existing;
            }
        }
        $open = DB::table('game_attempts')->where('profile_id', $profile->id)->where('level_id', $level->id)
            ->where('status', 'in_progress')->value('id');
        if ($open) {
            return $open;
        }

        $pool = self::eligible($level);
        abort_if($pool->count() < $level->question_count, 409, 'This level is not ready yet. Ask your teacher.');
        $recent = DB::table('game_attempt_questions')
            ->join('game_attempts', 'game_attempts.id', '=', 'game_attempt_questions.attempt_id')
            ->where('game_attempts.profile_id', $profile->id)->where('game_attempts.level_id', $level->id)
            ->orderByDesc('game_attempts.id')->limit($level->question_count * 2)
            ->pluck('game_attempt_questions.question_id')->all();
        $questions = self::select($pool, $level->question_count, $recent);
        $number = (int) DB::table('game_attempts')->where('profile_id', $profile->id)->where('level_id', $level->id)->max('attempt_number') + 1;

        try {
            $attemptId = DB::table('game_attempts')->insertGetId([
                'profile_id' => $profile->id, 'level_id' => $level->id, 'attempt_number' => $number,
                'status' => 'in_progress', 'total_questions' => $questions->count(),
                'total_marks' => $questions->sum('marks'), 'started_at' => now(), 'idempotency_key' => $idempotencyKey,
            ]);
        } catch (UniqueConstraintViolationException) {
            return DB::table('game_attempts')->where('profile_id', $profile->id)->where('idempotency_key', $idempotencyKey)->value('id') ?? abort(409);
        }

        DB::table('game_attempt_questions')->insert($questions->values()->map(function ($question, $index) use ($attemptId) {
            $options = json_decode($question->options, true) ?: [];
            $english = json_decode($question->options_en ?? '[]', true) ?: [];
            // English options mirror the Sinhala ones; shuffle the pairs together. True/false keeps its order.
            $order = array_keys($options);
            if ($question->type === 'choice' && ($question->format ?? null) !== 'true_false') {
                shuffle($order);
            }
            $optionsEn = count($english) === count($options) ? array_map(fn ($i) => $english[$i], $order) : [];
            $options = array_map(fn ($i) => $options[$i], $order);

            return [
                'attempt_id' => $attemptId, 'question_id' => $question->id, 'display_order' => $index + 1,
                'marks_available' => $question->marks,
                'content_snapshot' => json_encode([
                    'prompt' => $question->prompt, 'type' => $question->type, 'options' => $options,
                    'promptEn' => $question->prompt_en ?? null, 'optionsEn' => $optionsEn, 'format' => $question->format ?? null,
                    'topicId' => $question->topic_id, 'topicTitle' => $question->topic_title, 'topicTitleEn' => $question->topic_title_en ?? null,
                ], JSON_UNESCAPED_UNICODE),
                'marking_snapshot' => json_encode([
                    'answer' => $question->answer, 'explanation' => $question->explanation, 'marks' => $question->marks,
                    'version' => hash('sha256', $question->prompt."\0".$question->options."\0".$question->answer."\0".$question->marks),
                ], JSON_UNESCAPED_UNICODE),
            ];
        })->all());

        return $attemptId;
    }

    public static function saveAnswer(object $attempt, int $attemptQuestionId, string $answer): void
    {
        abort_unless($attempt->status === 'in_progress', 409, 'This quiz has already been submitted.');
        $item = DB::table('game_attempt_questions')->where('attempt_id', $attempt->id)->find($attemptQuestionId) ?? abort(404);
        DB::table('game_attempt_answers')->updateOrInsert(
            ['attempt_question_id' => $item->id],
            ['answer_payload' => json_encode(['value' => $answer], JSON_UNESCAPED_UNICODE), 'answered_at' => now()],
        );
    }

    /**
     * Server-side marking and pass/fail. Idempotent: a second submit returns the stored result and pays nothing.
     *
     * @return list<array{code: string, title: string, xp: int, coins: int}> achievements earned by this submission
     */
    public static function submit(object $attempt, object $level): array
    {
        if ($attempt->status !== 'in_progress') {
            return [];
        }
        $items = DB::table('game_attempt_questions')->where('attempt_id', $attempt->id)->get();
        $answers = DB::table('game_attempt_answers')->whereIn('attempt_question_id', $items->pluck('id'))->get()->keyBy('attempt_question_id');
        $score = 0;
        foreach ($items as $item) {
            $content = json_decode($item->content_snapshot, true);
            $marking = json_decode($item->marking_snapshot, true);
            $value = trim((string) (json_decode($answers->get($item->id)->answer_payload ?? 'null', true)['value'] ?? ''));
            $correct = $value !== '' && AnswerMarker::evaluate(['type' => $content['type'], 'answer' => $marking['answer']], $value) === true;
            $awarded = $correct ? $item->marks_available : 0;
            $score += $awarded;
            DB::table('game_attempt_answers')->updateOrInsert(['attempt_question_id' => $item->id], [
                'answer_payload' => json_encode(['value' => $value], JSON_UNESCAPED_UNICODE),
                'awarded_marks' => $awarded, 'is_correct' => $correct,
                'answered_at' => $answers->get($item->id)->answered_at ?? now(),
            ]);
        }
        $percentage = $attempt->total_marks > 0 ? round($score / $attempt->total_marks * 100, 2) : 0;
        $passed = $percentage >= $level->pass_percentage;
        DB::table('game_attempts')->where('id', $attempt->id)->update([
            'status' => 'submitted', 'score' => $score, 'percentage' => $percentage, 'passed' => $passed, 'submitted_at' => now(),
        ]);

        $selector = ['profile_id' => $attempt->profile_id, 'level_id' => $level->id];
        $progress = DB::table('student_game_progress')->where($selector)->lockForUpdate()->first();
        $best = max((float) ($progress->best_percentage ?? 0), $percentage);
        $completed = $progress?->completed_at ?? ($passed ? now() : null);
        DB::table('student_game_progress')->updateOrInsert($selector, [
            'state' => $completed ? GameProgress::COMPLETED : GameProgress::AVAILABLE,
            'best_percentage' => $best,
            'quiz_passed_at' => $progress?->quiz_passed_at ?? ($passed ? now() : null),
            'completed_at' => $completed,
            'created_at' => $progress->created_at ?? now(), 'updated_at' => now(),
        ]);

        // First pass of this level pays its XP and coins once; the key is per level, so retries never repay.
        if ($passed && $progress?->completed_at === null) {
            RewardLedger::award($attempt->profile_id, (int) $level->xp_reward, GameDefaults::LEVEL_PASS_COINS,
                'level_pass', 'quiz_attempt', $attempt->id, "level-pass:{$level->id}");
        }

        return Achievements::evaluate(DB::table('student_game_profiles')->find($attempt->profile_id));
    }

    /** XP and coins credited by one source (e.g. this attempt), read back from the ledger. */
    public static function rewardsFor(string $sourceType, int $sourceId): array
    {
        $totals = DB::table('game_transactions')->where('source_type', $sourceType)->where('source_id', $sourceId)
            ->where('amount', '>', 0)->groupBy('currency')->selectRaw('currency, sum(amount) as total')->pluck('total', 'currency');

        return ['xp' => (int) ($totals[RewardLedger::XP] ?? 0), 'coins' => (int) ($totals[RewardLedger::COIN] ?? 0)];
    }

    /** Student-facing view. Never includes answer keys, explanations or marking snapshots. */
    public static function present(object $attempt, object $level, object $world): array
    {
        $items = DB::table('game_attempt_questions')->where('attempt_id', $attempt->id)->orderBy('display_order')->get();
        $answers = DB::table('game_attempt_answers')->whereIn('attempt_question_id', $items->pluck('id'))->get()->keyBy('attempt_question_id');
        $submitted = $attempt->status === 'submitted';
        $questions = $items->map(function ($item) use ($answers, $submitted) {
            $content = json_decode($item->content_snapshot, true);
            $answer = $answers->get($item->id);

            return [
                'id' => $item->id, 'displayOrder' => $item->display_order, 'type' => $content['type'],
                'prompt' => $content['prompt'], 'options' => $content['options'], 'marks' => $item->marks_available,
                'promptEn' => $content['promptEn'] ?? null, 'optionsEn' => $content['optionsEn'] ?? [], 'format' => $content['format'] ?? null,
                'topicTitle' => $content['topicTitle'] ?? null, 'topicTitleEn' => $content['topicTitleEn'] ?? null,
                'answer' => $answer ? (json_decode($answer->answer_payload, true)['value'] ?? null) : null,
                'isCorrect' => $submitted && $answer ? (bool) $answer->is_correct : null,
            ];
        });

        $payload = [
            'id' => $attempt->id, 'status' => $attempt->status, 'attemptNumber' => $attempt->attempt_number,
            'canSkip' => false,
            'world' => ['id' => $world->id, 'grade' => (int) $world->grade, 'name' => $world->name],
            'level' => ['id' => $level->id, 'number' => $level->level_number, 'title' => $level->title, 'passPercentage' => $level->pass_percentage],
            'questionCount' => $attempt->total_questions, 'totalMarks' => $attempt->total_marks,
            'answeredCount' => $questions->whereNotNull('answer')->filter(fn ($question) => $question['answer'] !== '')->count(),
            'questions' => $questions->values(),
            'result' => null,
        ];
        if ($submitted) {
            $gameOnly = DB::table('topics')->where('game_only', true)
                ->whereIn('id', $items->map(fn ($item) => json_decode($item->content_snapshot, true)['topicId'] ?? 0))->pluck('id');
            $topics = $items->groupBy(fn ($item) => json_decode($item->content_snapshot, true)['topicId'] ?? 0)
                ->map(function ($group, $topicId) use ($answers, $gameOnly) {
                    $content = json_decode($group->first()->content_snapshot, true);

                    return [
                        'topicId' => (int) $topicId, 'title' => $content['topicTitle'] ?? '', 'titleEn' => $content['topicTitleEn'] ?? null,
                        // Game-only textbook chapters have no reading lesson to revise.
                        'canRevise' => ! $gameOnly->contains((int) $topicId),
                        'correct' => $group->filter(fn ($item) => (bool) ($answers->get($item->id)->is_correct ?? false))->count(),
                        'total' => $group->count(),
                    ];
                })->sortBy(fn ($topic) => $topic['correct'] / max($topic['total'], 1))->values();
            $next = DB::table('game_levels')->where('world_id', $level->world_id)->where('level_number', $level->level_number + 1)->first();
            $profile = DB::table('student_game_profiles')->find($attempt->profile_id);
            $levels = DB::table('game_levels')->where('world_id', $level->world_id)->get();
            $states = GameProgress::states($profile, $levels);
            $attemptsUsed = DB::table('game_attempts')->where('profile_id', $profile->id)->where('level_id', $level->id)->where('status', 'submitted')->count();
            $payload['result'] = [
                'score' => (float) $attempt->score, 'percentage' => (float) $attempt->percentage, 'passed' => (bool) $attempt->passed,
                'levelCompleted' => $states[$level->id]['state'] === GameProgress::COMPLETED,
                'topicFeedback' => $topics,
                'nextLevel' => $next ? ['id' => $next->id, 'number' => $next->level_number, 'state' => $states[$next->id]['state']] : null,
                'canRetry' => $level->max_attempts === null || $attemptsUsed < $level->max_attempts || $states[$level->id]['state'] === GameProgress::COMPLETED,
                'miniGameAvailable' => (bool) $attempt->passed && $states[$level->id]['miniGame'] !== null,
                'rewards' => self::rewardsFor('quiz_attempt', $attempt->id),
            ];
        }

        return $payload;
    }
}
