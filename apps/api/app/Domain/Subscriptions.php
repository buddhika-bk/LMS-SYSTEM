<?php

namespace App\Domain;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Subscription plans and the rules for a student's subscription.
 *
 * - Plans follow the student's grade: Junior for Grades 6–8, Senior for Grades 9–11. Prices are in rupees and
 *   match the home page (landing.tsx).
 * - Every student starts with a free trial of TRIAL_DAYS from sign-up.
 * - An approved payment adds one month or one year, starting from the later of today and the current expiry,
 *   so renewing early never loses days.
 */
class Subscriptions
{
    public const TRIAL_DAYS = 14;

    public const EXPIRING_DAYS = 7;

    public const PLANS = [
        'junior' => ['grades' => [6, 7, 8], 'name' => ['කනිෂ්ඨ', 'Junior'], 'monthly' => 799, 'annual' => 7998],
        'senior' => ['grades' => [9, 10, 11], 'name' => ['ජ්‍යෙෂ්ඨ', 'Senior'], 'monthly' => 999, 'annual' => 9998],
    ];

    public static function planForGrade(?int $grade): string
    {
        return $grade !== null && $grade >= 9 ? 'senior' : 'junior';
    }

    public static function amount(string $plan, string $billing): int
    {
        return self::PLANS[$plan][$billing];
    }

    /** The student's grade, from the lowest-grade class they belong to (null when they are in no class). */
    public static function grade(int $studentId): ?int
    {
        $grade = DB::table('class_members')->join('classes', 'classes.id', '=', 'class_members.class_id')
            ->where('class_members.user_id', $studentId)->min('classes.grade');

        return $grade === null ? null : (int) $grade;
    }

    /** The student's subscription row, created on first use with a trial counted from sign-up. */
    public static function forStudent(object $student): object
    {
        $row = DB::table('subscriptions')->where('student_id', $student->id)->first();
        $plan = self::planForGrade(self::grade($student->id));
        if (! $row) {
            $start = Carbon::parse($student->registered_at ?? $student->created_at ?? now());
            DB::table('subscriptions')->insertOrIgnore([
                'institution_id' => $student->institution_id, 'student_id' => $student->id, 'plan' => $plan,
                'trial_ends_at' => $start->copy()->addDays(self::TRIAL_DAYS), 'created_at' => now(), 'updated_at' => now(),
            ]);

            return DB::table('subscriptions')->where('student_id', $student->id)->first();
        }
        if ($row->plan !== $plan) {
            // The student moved grade band (for example from Grade 8 to Grade 9): renewals use the new plan.
            DB::table('subscriptions')->where('id', $row->id)->update(['plan' => $plan, 'updated_at' => now()]);
            $row->plan = $plan;
        }

        return $row;
    }

    public static function expiresAt(object $subscription): Carbon
    {
        $trial = Carbon::parse($subscription->trial_ends_at);
        $paid = $subscription->paid_until ? Carbon::parse($subscription->paid_until) : null;

        return $paid && $paid->greaterThan($trial) ? $paid : $trial;
    }

    /** trial, active, expiring (paid or trial, ending within EXPIRING_DAYS) or expired. */
    public static function status(object $subscription): string
    {
        $expires = self::expiresAt($subscription);
        if ($expires->isPast()) {
            return 'expired';
        }
        if (now()->diffInDays($expires) < self::EXPIRING_DAYS) {
            return 'expiring';
        }

        return $subscription->paid_until && Carbon::parse($subscription->paid_until)->isFuture() ? 'active' : 'trial';
    }

    /** True when the student's trial and paid time have both run out (and the lock is on). */
    public static function isLocked(object $student): bool
    {
        if (! config('learning.subscription_lock')) {
            return false;
        }
        $row = DB::table('subscriptions')->where('student_id', $student->id)->first() ?? self::forStudent($student);

        return self::expiresAt($row)->isPast();
    }

    /** The short summary the app shell needs: status, expiry, days left, lock, and any pending payment. */
    public static function brief(object $student): array
    {
        $row = self::forStudent($student);
        $expires = self::expiresAt($row);

        return [
            'studentId' => $student->id, 'name' => $student->name, 'plan' => $row->plan, 'status' => self::status($row),
            'expiresAt' => $expires->toIso8601String(), 'daysLeft' => $expires->isPast() ? 0 : (int) ceil(now()->floatDiffInDays($expires)),
            'locked' => self::isLocked($student),
            'pending' => DB::table('subscription_payments')->where('student_id', $student->id)->where('status', 'pending')->exists(),
        ];
    }

    /** Applies an approved payment: returns [period start, period end] and moves paid_until forward. */
    public static function extend(object $subscription, string $billing): array
    {
        $current = self::expiresAt($subscription);
        $start = $current->isFuture() ? $current->copy() : now();
        $end = $billing === 'annual' ? $start->copy()->addYearNoOverflow() : $start->copy()->addMonthNoOverflow();
        DB::table('subscriptions')->where('id', $subscription->id)->update(['paid_until' => $end, 'billing' => $billing, 'updated_at' => now()]);

        return [$start, $end];
    }

    /** Bank account for transfers, from the BANK_* settings; null until the account number is set. */
    public static function bank(): ?array
    {
        $bank = config('learning.bank_transfer');

        return empty($bank['account_number']) ? null : $bank;
    }
}
