<?php

namespace App\Http\Controllers;

use App\Domain\Notifications;
use App\Domain\PrivateUploads;
use App\Domain\Subscriptions;
use App\Domain\WorkspaceAccess;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rules\File;
use Symfony\Component\HttpFoundation\Response;

/**
 * Subscriptions for students and parents, and payment approval for staff.
 *
 * Students see their own subscription; parents see each linked child's. Either can submit a bank-transfer payment
 * for that student (one pending payment at a time). Only teachers (for students in their classes) and
 * administrators (for every student in the institution) can approve or reject a payment.
 */
class SubscriptionsController
{
    /** Subscription overview for the student, or for each of a parent's children. */
    public function show(Request $request): array
    {
        $access = new WorkspaceAccess($request->user());
        $access->requireRole('student', 'parent');

        return [
            'plans' => $this->plans(), 'trialDays' => Subscriptions::TRIAL_DAYS, 'bank' => Subscriptions::bank(),
            'students' => $this->familyStudents($access)->orderBy('users.name')->get()
                ->map(fn ($student) => $this->summary($student, true))->values(),
        ];
    }

    /** Submit a bank-transfer payment for a student: the transfer reference and/or a photo or PDF of the slip. */
    public function pay(Request $request): array
    {
        $access = new WorkspaceAccess($request->user());
        $access->requireRole('student', 'parent');
        $data = $request->validate([
            'studentId' => 'required|integer',
            'billing' => 'required|in:monthly,annual',
            'reference' => 'nullable|string|max:80|required_without:file',
            'paidOn' => 'required|date|before_or_equal:today|after:-60 days',
            'file' => ['nullable', 'required_without:reference', File::types(['jpeg', 'png', 'pdf'])->max(5 * 1024)],
        ], [
            'reference.required_without' => 'Enter the transfer reference or attach the bank slip.',
            'file.required_without' => 'Attach a photo or PDF of the bank slip, or enter the transfer reference.',
            'paidOn.after' => 'Use the date the transfer was made (within the last 60 days).',
        ]);
        $student = $this->familyStudents($access)->where('users.id', $data['studentId'])->first() ?? abort(404);
        $subscription = Subscriptions::forStudent($student);
        abort_if(DB::table('subscription_payments')->where('student_id', $student->id)->where('status', 'pending')->exists(), 409,
            'A payment for this student is already waiting for approval.');

        $key = null;
        $mime = null;
        if ($file = $request->file('file')) {
            $mime = $file->getMimeType();
            PrivateUploads::inspect($file, $mime === 'application/pdf' ? 'pdf' : 'photo');
            $key = $file->store('payment-slips/'.$access->user->institution_id, config('learning.upload_disk'));
            abort_unless($key, 503);
        }
        try {
            $id = DB::table('subscription_payments')->insertGetId([
                'institution_id' => $access->user->institution_id, 'student_id' => $student->id, 'submitted_by' => $access->user->id,
                'plan' => $subscription->plan, 'billing' => $data['billing'], 'amount' => Subscriptions::amount($subscription->plan, $data['billing']),
                'method' => 'bank_transfer', 'reference' => isset($data['reference']) ? trim($data['reference']) : null, 'paid_on' => $data['paidOn'],
                'slip_key' => $key, 'slip_mime' => $mime, 'status' => 'pending', 'created_at' => now(), 'updated_at' => now(),
            ]);
        } catch (\Throwable $error) {
            if ($key) {
                PrivateUploads::disk()->delete($key);
            }
            throw $error;
        }
        $access->audit('subscription.payment_submitted', 'subscription_payment:'.$id);
        $amount = number_format(Subscriptions::amount($subscription->plan, $data['billing']));
        Notifications::send($this->approvers($student), 'subscription.payment', 'Subscription payment to approve',
            "{$student->name} — Rs. $amount ({$data['billing']}) by bank transfer, submitted by {$access->user->name}.", '/payments');

        return $this->summary(DB::table('users')->find($student->id), true);
    }

    /** The bank slip, for the family who sent it and for the staff who can approve it. */
    public function slip(Request $request, int $id): Response
    {
        $access = new WorkspaceAccess($request->user());
        $payment = $access->tenantRecord('subscription_payments', $id);
        $allowed = match ($access->user->role) {
            'student', 'parent' => $this->familyStudents($access)->where('users.id', $payment->student_id)->exists(),
            'teacher', 'admin' => $this->staffStudents($access)->where('users.id', $payment->student_id)->exists(),
            default => false,
        };
        abort_unless($allowed && $payment->slip_key, 404);
        $extension = ['application/pdf' => 'pdf', 'image/png' => 'png'][$payment->slip_mime] ?? 'jpg';

        return PrivateUploads::disk()->response($payment->slip_key, "bank-slip-$id.$extension",
            ['Content-Type' => $payment->slip_mime, 'X-Content-Type-Options' => 'nosniff']);
    }

    /** Payments for staff to review: pending first, or a chosen status. */
    public function index(Request $request): array
    {
        $access = new WorkspaceAccess($request->user());
        $access->requireRole('teacher', 'admin');
        $status = $request->validate(['status' => 'nullable|in:pending,approved,rejected'])['status'] ?? 'pending';
        $students = $this->staffStudents($access)->select('users.id');
        $base = DB::table('subscription_payments')->where('subscription_payments.institution_id', $access->user->institution_id)
            ->whereIn('subscription_payments.student_id', $students);
        $counts = (clone $base)->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status');
        $payments = $base->where('subscription_payments.status', $status)
            ->join('users as students', 'students.id', '=', 'subscription_payments.student_id')
            ->join('users as payers', 'payers.id', '=', 'subscription_payments.submitted_by')
            ->leftJoin('users as reviewers', 'reviewers.id', '=', 'subscription_payments.reviewed_by')
            ->select('subscription_payments.*', 'students.name as student_name', 'payers.name as payer_name', 'payers.role as payer_role',
                'payers.phone as payer_phone', 'reviewers.name as reviewer_name')
            ->orderBy($status === 'pending' ? 'subscription_payments.created_at' : 'subscription_payments.reviewed_at', $status === 'pending' ? 'asc' : 'desc')
            ->limit(200)->get();

        return [
            'counts' => ['pending' => (int) ($counts['pending'] ?? 0), 'approved' => (int) ($counts['approved'] ?? 0), 'rejected' => (int) ($counts['rejected'] ?? 0)],
            'payments' => $payments->map(function ($payment) {
                $subscription = DB::table('subscriptions')->where('student_id', $payment->student_id)->first();

                return [
                    ...$this->payment($payment),
                    'student' => ['id' => $payment->student_id, 'name' => $payment->student_name, 'grade' => Subscriptions::grade($payment->student_id)],
                    'payer' => ['name' => $payment->payer_name, 'role' => $payment->payer_role, 'phone' => $payment->payer_phone],
                    'reviewer' => $payment->reviewer_name,
                    'currentExpiry' => $subscription ? Subscriptions::expiresAt($subscription)->toIso8601String() : null,
                ];
            })->values(),
        ];
    }

    public function approve(Request $request, int $id): array
    {
        $access = new WorkspaceAccess($request->user());
        $access->requireRole('teacher', 'admin');
        $note = $request->validate(['note' => 'nullable|string|max:300'])['note'] ?? null;
        $result = DB::transaction(function () use ($access, $id, $note) {
            $payment = $this->reviewable($access, $id);
            $student = DB::table('users')->find($payment->student_id);
            $subscription = Subscriptions::forStudent($student);
            DB::table('subscriptions')->where('id', $subscription->id)->lockForUpdate()->first();
            [$start, $end] = Subscriptions::extend($subscription, $payment->billing);
            DB::table('subscription_payments')->where('id', $id)->update([
                'status' => 'approved', 'reviewed_by' => $access->user->id, 'reviewed_at' => now(), 'review_note' => $note,
                'period_start' => $start, 'period_end' => $end, 'updated_at' => now(),
            ]);

            return [$payment, $student, $end];
        });
        [$payment, $student, $end] = $result;
        $access->audit('subscription.payment_approved', 'subscription_payment:'.$id);
        Notifications::send($this->family($student->id, $payment->submitted_by), 'subscription.approved', 'Subscription payment approved',
            "Rs. ".number_format($payment->amount)." received for {$student->name}. The subscription now runs until ".$end->format('j M Y').'.', '/profile?tab=subscription');

        return ['payment' => $this->payment(DB::table('subscription_payments')->find($id))];
    }

    public function reject(Request $request, int $id): array
    {
        $access = new WorkspaceAccess($request->user());
        $access->requireRole('teacher', 'admin');
        $note = $request->validate(['note' => 'required|string|min:3|max:300'], ['note.required' => 'Say why the payment could not be approved.'])['note'];
        $payment = DB::transaction(function () use ($access, $id, $note) {
            $payment = $this->reviewable($access, $id);
            DB::table('subscription_payments')->where('id', $id)->update([
                'status' => 'rejected', 'reviewed_by' => $access->user->id, 'reviewed_at' => now(), 'review_note' => trim($note), 'updated_at' => now(),
            ]);

            return $payment;
        });
        $access->audit('subscription.payment_rejected', 'subscription_payment:'.$id);
        $student = DB::table('users')->find($payment->student_id);
        Notifications::send($this->family($student->id, $payment->submitted_by), 'subscription.rejected', 'Subscription payment not approved',
            "The payment for {$student->name} could not be approved: ".trim($note), '/profile?tab=subscription');

        return ['payment' => $this->payment(DB::table('subscription_payments')->find($id))];
    }

    private function reviewable(WorkspaceAccess $access, int $id): object
    {
        $payment = $access->tenantQuery('subscription_payments')->lockForUpdate()->find($id) ?? abort(404);
        abort_unless($this->staffStudents($access)->where('users.id', $payment->student_id)->exists(), 404);
        abort_unless($payment->status === 'pending', 409, 'This payment has already been reviewed.');

        return $payment;
    }

    /** The student themself, or a parent's linked children. */
    private function familyStudents(WorkspaceAccess $access): Builder
    {
        return $access->user->role === 'student'
            ? $access->tenantQuery('users')->where('users.id', $access->user->id)
            : $access->children();
    }

    /** Students a teacher teaches, or every student for an administrator. */
    private function staffStudents(WorkspaceAccess $access): Builder
    {
        return $access->user->role === 'admin'
            ? $access->tenantQuery('users')->where('users.role', 'student')
            : $access->students();
    }

    /** Teachers of the student's classes and the institution's administrators. */
    private function approvers(object $student): array
    {
        $teachers = DB::table('class_members as mine')->join('class_members as theirs', 'mine.class_id', '=', 'theirs.class_id')
            ->join('users', 'users.id', '=', 'theirs.user_id')->where('mine.user_id', $student->id)
            ->where('users.role', 'teacher')->where('users.status', 'active')->pluck('users.id')->all();
        $admins = DB::table('users')->where('institution_id', $student->institution_id)->where('role', 'admin')->where('status', 'active')->pluck('id')->all();

        return array_values(array_unique([...$teachers, ...$admins]));
    }

    /** The student, their linked parents, and whoever submitted the payment. */
    private function family(int $studentId, int $submittedBy): array
    {
        $parents = DB::table('guardian_links')->where('student_id', $studentId)->whereNull('revoked_at')->pluck('guardian_id')->all();

        return array_values(array_unique([$studentId, $submittedBy, ...$parents]));
    }

    private function plans(): array
    {
        return collect(Subscriptions::PLANS)->map(fn ($plan, $id) => [
            'id' => $id, 'grades' => $plan['grades'], 'name' => $plan['name'], 'monthly' => $plan['monthly'], 'annual' => $plan['annual'],
        ])->values()->all();
    }

    private function summary(object $student, bool $withHistory): array
    {
        $subscription = Subscriptions::forStudent($student);
        $expires = Subscriptions::expiresAt($subscription);
        $payments = DB::table('subscription_payments')->where('student_id', $student->id)->orderByDesc('created_at')->orderByDesc('id')->limit(20)->get();

        return [
            'student' => ['id' => $student->id, 'name' => $student->name, 'grade' => Subscriptions::grade($student->id)],
            'plan' => $subscription->plan,
            'billing' => $subscription->billing,
            'status' => Subscriptions::status($subscription),
            'trialEndsAt' => Carbon::parse($subscription->trial_ends_at)->toIso8601String(),
            'paidUntil' => $subscription->paid_until ? Carbon::parse($subscription->paid_until)->toIso8601String() : null,
            'expiresAt' => $expires->toIso8601String(),
            'daysLeft' => $expires->isPast() ? 0 : (int) ceil(now()->floatDiffInDays($expires)),
            'pending' => ($pending = $payments->firstWhere('status', 'pending')) ? $this->payment($pending) : null,
            'payments' => $withHistory ? $payments->map(fn ($payment) => $this->payment($payment))->values() : [],
        ];
    }

    private function payment(object $payment): array
    {
        return [
            'id' => $payment->id, 'plan' => $payment->plan, 'billing' => $payment->billing, 'amount' => (int) $payment->amount,
            'method' => $payment->method, 'reference' => $payment->reference, 'paidOn' => $payment->paid_on, 'status' => $payment->status,
            'note' => $payment->review_note, 'submittedAt' => Carbon::parse($payment->created_at)->toIso8601String(),
            'reviewedAt' => $payment->reviewed_at ? Carbon::parse($payment->reviewed_at)->toIso8601String() : null,
            'periodStart' => $payment->period_start ? Carbon::parse($payment->period_start)->toIso8601String() : null,
            'periodEnd' => $payment->period_end ? Carbon::parse($payment->period_end)->toIso8601String() : null,
            'slipUrl' => $payment->slip_key ? "/api/v1/subscription/payments/{$payment->id}/slip" : null,
        ];
    }
}
