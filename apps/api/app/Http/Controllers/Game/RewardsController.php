<?php

namespace App\Http\Controllers\Game;

use App\Domain\Game\GameAccess;
use App\Domain\Game\RewardLedger;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Student achievements, XP history and coin summary for the current grade profile (report §10, §16). */
class RewardsController
{
    public function index(Request $request): array
    {
        $game = GameAccess::for($request->user());
        $game->requireStudent();
        $world = $game->currentWorld() ?? abort(404, 'No game world is available for your grade yet.');
        $profile = $game->profile($world);
        $earned = DB::table('student_achievements')->where('profile_id', $profile->id)->pluck('achieved_at', 'achievement_id');
        $rewards = DB::table('game_rewards')->pluck('reward_value', 'id');
        $ledger = DB::table('game_transactions')->where('profile_id', $profile->id);

        return [
            'world' => ['id' => $world->id, 'grade' => (int) $world->grade, 'name' => $world->name],
            'totalXp' => (int) $profile->total_xp,
            'achievements' => DB::table('game_achievements')->where('status', 'active')->orderBy('id')->get()->map(function ($achievement) use ($earned, $rewards) {
                $value = json_decode($rewards[$achievement->reward_id] ?? '{}', true);

                return [
                    'code' => $achievement->code, 'title' => $achievement->title, 'criteria' => json_decode($achievement->criteria, true),
                    'xp' => (int) ($value['xp'] ?? 0), 'coins' => (int) ($value['coins'] ?? 0),
                    'earned' => $earned->has($achievement->id), 'achievedAt' => $earned[$achievement->id] ?? null,
                ];
            })->values(),
            'xpHistory' => (clone $ledger)->where('currency', RewardLedger::XP)->orderByDesc('id')->limit(20)
                ->get(['amount', 'transaction_type', 'created_at'])
                ->map(fn ($row) => ['amount' => (int) $row->amount, 'type' => $row->transaction_type, 'createdAt' => $row->created_at]),
            'coins' => [
                'balance' => (int) $profile->coin_balance_cache,
                'earned' => (int) (clone $ledger)->where('currency', RewardLedger::COIN)->where('amount', '>', 0)->sum('amount'),
                'spent' => (int) abs((clone $ledger)->where('currency', RewardLedger::COIN)->where('amount', '<', 0)->sum('amount')),
            ],
            'items' => [
                'owned' => DB::table('student_avatar_items')->where('profile_id', $profile->id)->count(),
                'purchased' => DB::table('student_avatar_items')->where('profile_id', $profile->id)->where('source_type', 'purchase')->count(),
            ],
        ];
    }
}
