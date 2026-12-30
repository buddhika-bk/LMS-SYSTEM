<?php

namespace Tests\Feature;

use App\Domain\Subscriptions;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class SubscriptionTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake(config('learning.upload_disk'));
        $this->withoutMiddleware(\Illuminate\Routing\Middleware\ThrottleRequests::class);
    }

    private function demo(string $role): User
    {
        return User::where('email', "$role@demo.mathpath.lk")->sole();
    }

    private function payment(array $overrides = []): array
    {
        return [
            'studentId' => $this->demo('student')->id, 'billing' => 'monthly', 'reference' => 'BOC-778812',
            'paidOn' => now()->toDateString(), ...$overrides,
        ];
    }

    public function test_a_student_starts_on_a_free_trial_with_the_plan_for_their_grade(): void
    {
        $student = $this->demo('student');
        DB::table('users')->where('id', $student->id)->update(['registered_at' => now()->subDays(3)]);
        $response = $this->actingAs($student)->getJson('/api/v1/subscription')->assertOk()
            ->assertJsonPath('trialDays', 14)
            ->assertJsonPath('plans.0.monthly', 999)->assertJsonPath('plans.0.annual', 9998)->assertJsonCount(1, 'plans')
            ->assertJsonCount(1, 'students')
            ->assertJsonPath('students.0.plan', 'senior')       // Grade 9
            ->assertJsonPath('students.0.status', 'trial')
            ->assertJsonPath('students.0.daysLeft', 11)
            ->assertJsonPath('students.0.pending', null)
            ->assertJsonPath('bank', null);                       // no BANK_ACCOUNT_NUMBER yet
        $this->assertTrue(Carbon::parse($response->json('students.0.trialEndsAt'))->isSameDay(now()->addDays(11)));

        // Grades 9–11 share one plan; a subscription from the old Junior plan moves to it.
        DB::table('classes')->where('id', DB::table('class_members')->where('user_id', $student->id)->value('class_id'))->update(['grade' => 11]);
        DB::table('subscriptions')->where('student_id', $student->id)->update(['plan' => 'junior']);
        $this->getJson('/api/v1/subscription')->assertJsonPath('students.0.plan', 'senior');

        // Staff have no subscription of their own; the bank account shows once it is configured.
        config(['learning.bank_transfer' => ['bank_name' => 'Bank of Ceylon', 'branch' => 'Kandy', 'account_name' => 'S C Pathirana', 'account_number' => '0001234567']]);
        $this->getJson('/api/v1/subscription')->assertJsonPath('bank.account_number', '0001234567');
        $this->actingAs($this->demo('teacher'))->getJson('/api/v1/subscription')->assertForbidden();
    }

    public function test_a_parent_pays_by_bank_transfer_and_a_teacher_approves_it(): void
    {
        $parent = $this->demo('parent');
        $student = $this->demo('student');
        DB::table('users')->where('id', $student->id)->update(['registered_at' => now()->subDays(4)]);
        $this->actingAs($parent)->getJson('/api/v1/subscription')->assertOk()->assertJsonPath('students.0.student.id', $student->id);

        $this->postJson('/api/v1/subscription/payments', $this->payment([
            'reference' => null, 'file' => UploadedFile::fake()->createWithContent('slip.png',
                base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+jR1cAAAAASUVORK5CYII=')),
        ]))->assertOk()->assertJsonPath('pending.status', 'pending')->assertJsonPath('pending.amount', 999)
            ->assertJsonPath('pending.billing', 'monthly');
        $payment = DB::table('subscription_payments')->sole();
        $this->assertSame($parent->id, (int) $payment->submitted_by);
        Storage::disk(config('learning.upload_disk'))->assertExists($payment->slip_key);
        $this->assertTrue(DB::table('notifications')->where('recipient_id', $this->demo('teacher')->id)->where('event_key', 'subscription.payment')->exists());
        $this->assertTrue(DB::table('notifications')->where('recipient_id', $this->demo('admin')->id)->where('event_key', 'subscription.payment')->exists());

        // One pending payment at a time.
        $this->postJson('/api/v1/subscription/payments', $this->payment())->assertStatus(409);
        // Families cannot approve their own payment, and the student can see the slip.
        $this->postJson("/api/v1/subscription/payments/{$payment->id}/approve")->assertForbidden();
        $this->actingAs($student)->get("/api/v1/subscription/payments/{$payment->id}/slip")->assertOk();
        $this->postJson("/api/v1/subscription/payments/{$payment->id}/approve")->assertForbidden();

        $teacher = $this->demo('teacher');
        $this->actingAs($teacher)->getJson('/api/v1/subscription/payments')->assertOk()
            ->assertJsonPath('counts.pending', 1)->assertJsonPath('payments.0.student.name', $student->name)
            ->assertJsonPath('payments.0.payer.role', 'parent')->assertJsonPath('payments.0.slipUrl', "/api/v1/subscription/payments/{$payment->id}/slip");
        $this->get("/api/v1/subscription/payments/{$payment->id}/slip")->assertOk();
        $this->postJson("/api/v1/subscription/payments/{$payment->id}/approve")->assertOk()->assertJsonPath('payment.status', 'approved');
        $this->postJson("/api/v1/subscription/payments/{$payment->id}/approve")->assertStatus(409);

        // Paid early: the month starts when the trial ends (10 days from now), so no trial days are lost.
        $trialEnd = now()->addDays(10);
        $subscription = DB::table('subscriptions')->where('student_id', $student->id)->sole();
        $this->assertTrue(Carbon::parse($subscription->paid_until)->isSameDay($trialEnd->copy()->addMonthNoOverflow()));
        $this->assertSame('monthly', $subscription->billing);
        foreach ([$parent->id, $student->id] as $recipient) {
            $this->assertTrue(DB::table('notifications')->where('recipient_id', $recipient)->where('event_key', 'subscription.approved')->exists());
        }
        $this->assertTrue(DB::table('audit_logs')->where('action', 'subscription.payment_approved')->exists());
        $this->actingAs($parent)->getJson('/api/v1/subscription')->assertJsonPath('students.0.status', 'active')
            ->assertJsonPath('students.0.payments.0.status', 'approved')->assertJsonPath('students.0.pending', null);
    }

    public function test_an_expired_subscription_renews_from_today_and_annual_adds_a_year(): void
    {
        $student = $this->demo('student');
        DB::table('users')->where('id', $student->id)->update(['registered_at' => now()->subDays(40)]);
        $this->actingAs($student)->getJson('/api/v1/subscription')->assertJsonPath('students.0.status', 'expired')->assertJsonPath('students.0.daysLeft', 0);
        $this->postJson('/api/v1/subscription/payments', $this->payment(['billing' => 'annual']))->assertOk()->assertJsonPath('pending.amount', 9998);
        $id = DB::table('subscription_payments')->value('id');

        $this->actingAs($this->demo('admin'))->postJson("/api/v1/subscription/payments/$id/approve", ['note' => 'Checked with the bank'])->assertOk();
        $paidUntil = Carbon::parse(DB::table('subscriptions')->where('student_id', $student->id)->value('paid_until'));
        $this->assertTrue($paidUntil->isSameDay(now()->addYearNoOverflow()));
        $this->actingAs($student)->getJson('/api/v1/subscription')->assertJsonPath('students.0.status', 'active')->assertJsonPath('students.0.billing', 'annual');
    }

    public function test_a_rejected_payment_needs_a_reason_and_tells_the_family(): void
    {
        $student = $this->demo('student');
        $this->actingAs($student)->postJson('/api/v1/subscription/payments', $this->payment())->assertOk();
        $id = DB::table('subscription_payments')->value('id');
        $teacher = $this->demo('teacher');
        $this->actingAs($teacher)->postJson("/api/v1/subscription/payments/$id/reject")->assertUnprocessable()->assertJsonValidationErrors('note');
        $this->postJson("/api/v1/subscription/payments/$id/reject", ['note' => 'No transfer with this reference'])->assertOk()->assertJsonPath('payment.status', 'rejected');
        $this->assertTrue(DB::table('notifications')->where('recipient_id', $this->demo('parent')->id)->where('event_key', 'subscription.rejected')->exists());
        $this->assertNull(DB::table('subscriptions')->where('student_id', $student->id)->value('paid_until'));
        $this->getJson('/api/v1/subscription/payments?status=rejected')->assertJsonPath('counts.rejected', 1)
            ->assertJsonPath('payments.0.note', 'No transfer with this reference');
        // After a rejection the family can send a corrected payment.
        $this->actingAs($student)->postJson('/api/v1/subscription/payments', $this->payment(['reference' => 'BOC-778813']))->assertOk();
    }

    public function test_payments_are_limited_to_the_family_and_to_the_students_teachers(): void
    {
        $other = User::where('email', 'kavindu@demo.mathpath.lk')->sole();
        // A parent cannot pay for a child they are not linked to; a student only for themself.
        $this->actingAs($this->demo('parent'))->postJson('/api/v1/subscription/payments', $this->payment(['studentId' => $other->id]))->assertNotFound();
        $this->actingAs($other)->postJson('/api/v1/subscription/payments', $this->payment())->assertNotFound();
        // Proof of payment is required, and the date must be real.
        $this->actingAs($this->demo('student'))->postJson('/api/v1/subscription/payments', $this->payment(['reference' => null]))
            ->assertUnprocessable()->assertJsonValidationErrors(['reference', 'file']);
        $this->postJson('/api/v1/subscription/payments', $this->payment(['paidOn' => now()->addDay()->toDateString()]))->assertUnprocessable();
        $this->postJson('/api/v1/subscription/payments', $this->payment(['file' => UploadedFile::fake()->create('slip.exe', 10)]))->assertUnprocessable();
        $this->postJson('/api/v1/subscription/payments', $this->payment())->assertOk();
        $id = DB::table('subscription_payments')->value('id');

        // A teacher without this student in a class neither sees nor approves the payment.
        $outsider = User::create(['name' => 'Other Teacher', 'email' => 'other.teacher@demo.mathpath.lk', 'password' => 'MathpathDemo!26',
            'role' => 'teacher', 'institution_id' => $this->demo('teacher')->institution_id]);
        $this->actingAs($outsider)->getJson('/api/v1/subscription/payments')->assertOk()->assertJsonPath('counts.pending', 0);
        $this->postJson("/api/v1/subscription/payments/$id/approve")->assertNotFound();
        $this->actingAs($other)->get("/api/v1/subscription/payments/$id/slip")->assertNotFound();
    }

    public function test_an_expired_student_is_locked_out_of_learning_until_a_payment_is_approved(): void
    {
        $student = $this->demo('student');
        DB::table('users')->where('id', $student->id)->update(['registered_at' => now()->subDays(20)]);
        $student->refresh();
        $topic = DB::table('topics')->where('approved', true)->value('id');

        // Locked: lessons, the tutor and Game Mode answer 402; the workspace still loads, without lesson content.
        $this->actingAs($student)->getJson('/api/v1/workspace')->assertOk()
            ->assertJsonPath('subscription.locked', true)->assertJsonPath('subscription.status', 'expired')
            ->assertJsonPath('topics', [])->assertJsonPath('assignments', []);
        $this->getJson("/api/v1/practice/lessons/$topic")->assertStatus(402)->assertJsonPath('code', 'subscription_expired');
        $this->getJson('/api/v1/tutor/conversations')->assertStatus(402);
        $this->getJson('/api/v1/game/dashboard')->assertStatus(402);

        // Still open: profile, subscription, payments, messages and notifications.
        $this->getJson('/api/v1/me')->assertOk();
        $this->getJson('/api/v1/subscription')->assertOk()->assertJsonPath('students.0.status', 'expired');
        $this->getJson('/api/v1/messages/contacts')->assertOk();
        $this->postJson('/api/v1/subscription/payments', $this->payment())->assertOk();
        $this->getJson('/api/v1/workspace')->assertJsonPath('subscription.pending', true)->assertJsonPath('subscription.locked', true);

        // Teachers, parents and admins are never locked.
        $this->actingAs($this->demo('teacher'))->getJson('/api/v1/workspace')->assertOk()->assertJsonPath('subscription', null);
        $this->actingAs($this->demo('parent'))->getJson('/api/v1/workspace')->assertOk()
            ->assertJsonPath('childSubscriptions.0.locked', true)->assertJsonPath('childSubscriptions.0.studentId', $student->id);

        // Approval unlocks straight away.
        $this->actingAs($this->demo('admin'))->postJson('/api/v1/subscription/payments/'.DB::table('subscription_payments')->value('id').'/approve')->assertOk();
        $this->actingAs($student)->getJson('/api/v1/workspace')->assertJsonPath('subscription.locked', false)->assertJsonPath('subscription.status', 'active');
        $this->assertNotEmpty($this->getJson('/api/v1/workspace')->json('topics'));
        $this->assertNotSame(402, $this->getJson("/api/v1/practice/lessons/$topic")->status());

        // The lock can be switched off.
        DB::table('subscriptions')->where('student_id', $student->id)->update(['paid_until' => now()->subDay()]);
        $this->getJson('/api/v1/game/dashboard')->assertStatus(402);
        config(['learning.subscription_lock' => false]);
        $this->getJson('/api/v1/workspace')->assertJsonPath('subscription.locked', false);
    }

    public function test_registration_starts_the_trial(): void
    {
        $this->postJson('/api/v1/auth/register', [
            'signInAs' => 'student', 'locale' => 'en', 'classInterest' => 'group', 'consent' => true,
            'student' => ['name' => 'Nimal Perera', 'email' => 'nimal@example.com', 'password' => 'maths2026x', 'password_confirmation' => 'maths2026x', 'grade' => 11],
            'parent' => ['name' => 'Kamala Perera', 'relationship' => 'mother', 'email' => 'kamala@example.com', 'phone' => '0779011752',
                'password' => 'parent2026x', 'password_confirmation' => 'parent2026x'],
        ])->assertOk();
        $subscription = DB::table('subscriptions')->where('student_id', DB::table('users')->where('email', 'nimal@example.com')->value('id'))->sole();
        $this->assertSame('senior', $subscription->plan);
        $this->assertTrue(Carbon::parse($subscription->trial_ends_at)->isSameDay(now()->addDays(Subscriptions::TRIAL_DAYS)));
    }
}
