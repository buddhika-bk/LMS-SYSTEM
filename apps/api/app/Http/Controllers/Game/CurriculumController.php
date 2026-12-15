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
 * Level curriculum mapping and sign-off (report §9, roadmap phase 8). A teacher records the curriculum version,
 * textbook edition, chapter and learning outcomes, then submits; a different teacher or an administrator approves
 * or requests changes. Editing an approved or submitted mapping sends it back to draft.
 */
class CurriculumController
{
    public const DRAFT = 'draft';

    public const SUBMITTED = 'submitted';

    public const APPROVED = 'approved';

    public const CHANGES = 'changes_requested';

    public function show(Request $request, int $levelId): array
    {
        [$game, $level] = $this->context($request, $levelId);

        return $this->present($game, $level);
    }

    public function update(Request $request, int $levelId): array
    {
        [$game, $level] = $this->context($request, $levelId);
        $data = $request->validate([
            'curriculumVersion' => 'present|nullable|string|max:100',
            'textbookEdition' => 'present|nullable|string|max:200',
            'chapter' => 'present|nullable|string|max:180',
            'learningOutcomes' => 'present|array|max:10',
            'learningOutcomes.*' => 'required|string|max:255|distinct',
        ]);
        DB::transaction(function () use ($game, $level, $data) {
            DB::table('game_levels')->where('id', $level->id)->update([
                'curriculum_version' => $data['curriculumVersion'], 'textbook_edition' => $data['textbookEdition'],
                'chapter' => $data['chapter'], 'learning_outcomes' => json_encode(array_values($data['learningOutcomes']), JSON_UNESCAPED_UNICODE),
                'updated_at' => now(), ...self::resetFields($level),
            ]);
            $game->access->audit('game.curriculum.updated', 'game_level:'.$level->id);
        });

        return $this->present($game, DB::table('game_levels')->find($level->id));
    }

    public function submit(Request $request, int $levelId): array
    {
        [$game, $level] = $this->context($request, $levelId);
        DB::transaction(function () use ($game, $level) {
            $level = DB::table('game_levels')->lockForUpdate()->find($level->id);
            abort_if($level->mapping_status === self::APPROVED, 409, 'This mapping is already approved.');
            $problems = self::checklist($level)['problems'];
            if ($problems) {
                throw ValidationException::withMessages(['mapping' => $problems]);
            }
            DB::table('game_levels')->where('id', $level->id)->update([
                'mapping_status' => self::SUBMITTED, 'mapping_submitted_by' => $game->user()->id, 'mapping_submitted_at' => now(),
                'mapping_reviewed_by' => null, 'mapping_reviewed_at' => null, 'updated_at' => now(),
            ]);
            $game->access->audit('game.curriculum.submitted', 'game_level:'.$level->id);
        });

        return $this->present($game, DB::table('game_levels')->find($level->id));
    }

    public function review(Request $request, int $levelId): array
    {
        [$game, $level] = $this->context($request, $levelId);
        $data = $request->validate([
            'decision' => ['required', Rule::in(['approve', 'request_changes'])],
            'notes' => 'nullable|required_if:decision,request_changes|string|max:2000',
        ]);
        DB::transaction(function () use ($game, $level, $data) {
            $level = DB::table('game_levels')->lockForUpdate()->find($level->id);
            abort_unless($level->mapping_status === self::SUBMITTED, 409, 'Only a submitted mapping can be reviewed.');
            abort_if($game->user()->role !== 'admin' && (int) $level->mapping_submitted_by === (int) $game->user()->id, 403,
                'A different teacher or an administrator must review this mapping.');
            $approve = $data['decision'] === 'approve';
            if ($approve && ($problems = self::checklist($level)['problems'])) {
                throw ValidationException::withMessages(['mapping' => $problems]);
            }
            DB::table('game_levels')->where('id', $level->id)->update([
                'mapping_status' => $approve ? self::APPROVED : self::CHANGES, 'mapping_reviewed_by' => $game->user()->id,
                'mapping_reviewed_at' => now(), 'mapping_notes' => $data['notes'] ?? null, 'updated_at' => now(),
            ]);
            $game->access->audit($approve ? 'game.curriculum.approved' : 'game.curriculum.changes_requested', 'game_level:'.$level->id);
        });

        return $this->present($game, DB::table('game_levels')->find($level->id));
    }

    /** Columns that send an approved or submitted mapping back to draft after an edit. */
    public static function resetFields(object $level): array
    {
        return in_array($level->mapping_status, [self::APPROVED, self::SUBMITTED], true)
            ? ['mapping_status' => self::DRAFT, 'mapping_reviewed_by' => null, 'mapping_reviewed_at' => null]
            : [];
    }

    /** What still blocks submission or approval. */
    public static function checklist(object $level): array
    {
        $outcomes = json_decode($level->learning_outcomes ?? '[]', true) ?: [];
        $pool = GameProgress::poolSizes(collect([$level->id]))[$level->id] ?? 0;
        $missing = DB::table('game_level_questions')->join('questions', 'questions.id', '=', 'game_level_questions.question_id')
            ->where('game_level_questions.level_id', $level->id)->where('game_level_questions.is_active', true)
            ->where(fn ($query) => $query->whereNull('questions.difficulty')->orWhereNull('questions.learning_outcome')->orWhere('questions.learning_outcome', ''))
            ->count();
        // Codes let the interface show each item in Sinhala or English; messages are the English fallback.
        $items = array_values(array_filter([
            blank($level->curriculum_version) ? ['code' => 'version', 'message' => 'Enter the curriculum version.'] : null,
            blank($level->textbook_edition) ? ['code' => 'edition', 'message' => 'Enter the textbook or module edition.'] : null,
            blank($level->chapter) ? ['code' => 'chapter', 'message' => 'Enter the chapter or topic.'] : null,
            $outcomes ? null : ['code' => 'outcomes', 'message' => 'Add at least one learning outcome.'],
            $pool < $level->question_count ? ['code' => 'pool', 'need' => (int) $level->question_count, 'have' => $pool,
                'message' => "Map at least {$level->question_count} approved choice or number questions (currently $pool)."] : null,
            $missing ? ['code' => 'metadata', 'count' => $missing, 'message' => "$missing mapped question(s) still need a difficulty and learning outcome."] : null,
        ]));

        return ['problems' => array_column($items, 'message'), 'items' => $items, 'pool' => $pool, 'missingMetadata' => $missing, 'outcomes' => $outcomes];
    }

    private function present(GameAccess $game, object $level): array
    {
        $check = self::checklist($level);
        $names = DB::table('users')->whereIn('id', array_filter([$level->mapping_submitted_by, $level->mapping_reviewed_by]))->pluck('name', 'id');
        $user = $game->user();

        return [
            'level' => ['id' => $level->id, 'number' => $level->level_number, 'title' => $level->title, 'status' => $level->status, 'questionCount' => $level->question_count],
            'mapping' => [
                'curriculumVersion' => $level->curriculum_version, 'textbookEdition' => $level->textbook_edition,
                'chapter' => $level->chapter, 'learningOutcomes' => $check['outcomes'],
                'status' => $level->mapping_status,
                'submittedBy' => $names[$level->mapping_submitted_by] ?? null, 'submittedAt' => $level->mapping_submitted_at,
                'reviewedBy' => $names[$level->mapping_reviewed_by] ?? null, 'reviewedAt' => $level->mapping_reviewed_at,
                'notes' => $level->mapping_notes,
            ],
            'checklist' => ['problems' => $check['problems'], 'items' => $check['items'], 'poolSize' => $check['pool'], 'missingMetadata' => $check['missingMetadata']],
            'canReview' => $level->mapping_status === self::SUBMITTED && ($user->role === 'admin' || (int) $level->mapping_submitted_by !== (int) $user->id),
            'signoffRequired' => (bool) config('learning.game_require_curriculum_signoff'),
            'history' => DB::table('audit_logs')->leftJoin('users', 'users.id', '=', 'audit_logs.actor_id')
                ->where('audit_logs.institution_id', $user->institution_id)->where('audit_logs.resource', 'game_level:'.$level->id)
                ->where('audit_logs.action', 'like', 'game.curriculum.%')->orderByDesc('audit_logs.id')->limit(20)
                ->get(['audit_logs.action', 'audit_logs.created_at', 'users.name'])
                ->map(fn ($row) => ['action' => str_replace('game.curriculum.', '', $row->action), 'actor' => $row->name, 'at' => $row->created_at]),
        ];
    }

    /** @return array{0: GameAccess, 1: object} */
    private function context(Request $request, int $levelId): array
    {
        $game = GameAccess::for($request->user());
        $game->access->requireRole('teacher', 'admin');
        $level = DB::table('game_levels')->where('institution_id', $game->user()->institution_id)->find($levelId) ?? abort(404);
        $game->worlds()->find($level->world_id) ?? abort(404);

        return [$game, $level];
    }
}
