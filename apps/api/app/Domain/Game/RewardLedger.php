<?php

namespace App\Domain\Game;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

/**
 * Append-only XP and coin ledger (report §13, §16). Every change is a game_transactions row with an
 * idempotency key unique per profile, so replays and double submits can never pay twice. The profile's
 * total_xp / coin_balance_cache are display caches that must always equal the ledger sums.
 * Callers must already be inside a DB transaction.
 */
class RewardLedger
{
    public const XP = 'xp';

    public const COIN = 'coin';

    /** Credit (positive) or debit (negative). Returns false when this key was already applied. */
    public static function post(int $profileId, string $currency, int $amount, string $type, string $sourceType, ?int $sourceId, string $key): bool
    {
        if ($amount === 0) {
            return false;
        }
        $profile = DB::table('student_game_profiles')->lockForUpdate()->find($profileId) ?? abort(404);
        if (DB::table('game_transactions')->where('profile_id', $profileId)->where('idempotency_key', $key)->exists()) {
            return false;
        }
        $column = $currency === self::XP ? 'total_xp' : 'coin_balance_cache';
        $balance = (int) $profile->{$column} + $amount;
        if ($balance < 0) {
            throw ValidationException::withMessages(['coins' => ['You do not have enough coins yet.']]);
        }
        DB::table('game_transactions')->insert([
            'profile_id' => $profileId, 'currency' => $currency, 'transaction_type' => $type, 'amount' => $amount,
            'balance_after' => $balance, 'source_type' => $sourceType, 'source_id' => $sourceId,
            'idempotency_key' => $key, 'created_at' => now(),
        ]);
        DB::table('student_game_profiles')->where('id', $profileId)->update([$column => $balance, 'updated_at' => now()]);
        if ($currency === self::COIN && $amount > 0) {
            self::watch($profileId, $amount, $type, $key);
        }

        return true;
    }

    /** Report §21: log unusual reward activity for review (large single credit or a high daily total). */
    private static function watch(int $profileId, int $amount, string $type, string $key): void
    {
        $limit = (int) config('learning.game_daily_coin_alert', 400);
        $today = (int) DB::table('game_transactions')->where('profile_id', $profileId)->where('currency', self::COIN)
            ->where('amount', '>', 0)->where('created_at', '>=', now()->startOfDay())->sum('amount');
        if ($amount > $limit / 2 || $today > $limit) {
            Log::warning('game.reward_anomaly', [
                'profile_id' => $profileId, 'amount' => $amount, 'today' => $today, 'limit' => $limit, 'type' => $type, 'key' => $key,
            ]);
        }
    }

    /** XP and coins in one go, each with its own derived key. Returns what was actually credited. */
    public static function award(int $profileId, int $xp, int $coins, string $type, string $sourceType, ?int $sourceId, string $key): array
    {
        return [
            'xp' => self::post($profileId, self::XP, $xp, $type, $sourceType, $sourceId, "$key:xp") ? $xp : 0,
            'coins' => self::post($profileId, self::COIN, $coins, $type, $sourceType, $sourceId, "$key:coin") ? $coins : 0,
        ];
    }

    /** Profiles whose caches differ from their ledger sums. */
    public static function mismatches(): array
    {
        $sums = DB::table('game_transactions')->groupBy('profile_id', 'currency')
            ->selectRaw('profile_id, currency, sum(amount) as total')->get()
            ->groupBy('profile_id')->map(fn ($rows) => $rows->pluck('total', 'currency'));

        return DB::table('student_game_profiles')->get(['id', 'total_xp', 'coin_balance_cache'])
            ->map(fn ($profile) => [
                'profileId' => $profile->id,
                'xpCache' => (int) $profile->total_xp, 'xpLedger' => (int) ($sums[$profile->id][self::XP] ?? 0),
                'coinCache' => (int) $profile->coin_balance_cache, 'coinLedger' => (int) ($sums[$profile->id][self::COIN] ?? 0),
            ])
            ->filter(fn ($row) => $row['xpCache'] !== $row['xpLedger'] || $row['coinCache'] !== $row['coinLedger'])
            ->values()->all();
    }
}
