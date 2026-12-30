<?php

namespace Tests\Feature;

use App\Http\Controllers\RegistrationController;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class RegistrationTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    private function form(array $overrides = []): array
    {
        return array_replace_recursive([
            'signInAs' => 'student', 'locale' => 'en', 'classInterest' => 'group', 'consent' => true,
            'student' => ['name' => 'Nimal Perera', 'email' => 'Nimal@Example.com', 'password' => 'maths2026x', 'password_confirmation' => 'maths2026x',
                'grade' => 10, 'school' => 'Royal College', 'phone' => null],
            'parent' => ['name' => 'Kamala Perera', 'relationship' => 'mother', 'email' => 'kamala@example.com', 'phone' => '077 901 1752',
                'password' => 'parent2026x', 'password_confirmation' => 'parent2026x'],
        ], $overrides);
    }

    public function test_a_student_registers_with_a_parent_and_both_accounts_are_created_and_linked(): void
    {
        $response = $this->postJson('/api/v1/auth/register', $this->form())->assertOk()
            ->assertJsonPath('user.role', 'student')->assertJsonPath('user.email', 'nimal@example.com');
        $student = DB::table('users')->where('email', 'nimal@example.com')->first();
        $parent = DB::table('users')->where('email', 'kamala@example.com')->first();
        $this->assertSame('parent', $parent->role);
        $this->assertSame('+94779011752', $parent->phone, 'Phone numbers are stored in international form');
        $this->assertSame('mother', $parent->relationship);
        $this->assertSame('group', $student->class_interest);
        $this->assertSame('Royal College', $student->school);
        $this->assertSame($student->institution_id, $parent->institution_id);
        $this->assertTrue(DB::table('guardian_links')->where(['guardian_id' => $parent->id, 'student_id' => $student->id])->whereNotNull('consented_at')->exists());
        $this->assertSame(10, (int) DB::table('class_members')->join('classes', 'classes.id', '=', 'class_members.class_id')->where('user_id', $student->id)->value('classes.grade'));
        $this->assertTrue(DB::table('notifications')->where('event_key', 'registration')->exists(), 'Staff hear about the new family');
        $this->assertTrue(DB::table('audit_logs')->where('action', 'guardian.linked')->exists());

        // The student is signed in and gets a Grade 10 workspace; the parent can sign in and sees the child.
        $this->getJson('/api/v1/workspace')->assertOk()->assertJsonPath('user.role', 'student');
        $this->postJson('/api/v1/auth/logout')->assertOk();
        $this->postJson('/api/v1/auth/login', ['email' => 'kamala@example.com', 'password' => 'parent2026x'])->assertOk()->assertJsonPath('user.role', 'parent');
        $this->assertStringContainsString('Nimal Perera', $this->getJson('/api/v1/workspace')->assertOk()->getContent());
        $this->assertSame($response->json('parentId'), $parent->id);
    }

    public function test_a_parent_can_register_and_is_signed_in_as_the_parent(): void
    {
        $this->postJson('/api/v1/auth/register', $this->form(['signInAs' => 'parent', 'classInterest' => 'individual']))->assertOk()
            ->assertJsonPath('user.role', 'parent')->assertJsonPath('user.email', 'kamala@example.com');
    }

    public function test_parent_details_are_mandatory_and_checked(): void
    {
        $this->withoutMiddleware(\Illuminate\Routing\Middleware\ThrottleRequests::class); // many attempts in one test
        $form = $this->form();
        unset($form['parent']);
        $this->postJson('/api/v1/auth/register', $form)->assertUnprocessable()
            ->assertJsonValidationErrors(['parent.name', 'parent.email', 'parent.phone', 'parent.password', 'parent.relationship']);
        $this->postJson('/api/v1/auth/register', $this->form(['parent' => ['phone' => '12345']]))->assertUnprocessable()->assertJsonValidationErrors('parent.phone');
        $this->postJson('/api/v1/auth/register', $this->form(['parent' => ['email' => 'nimal@example.com']]))->assertUnprocessable()->assertJsonValidationErrors('student.email');
        $this->postJson('/api/v1/auth/register', $this->form(['consent' => false]))->assertUnprocessable()->assertJsonValidationErrors('consent');
        $this->postJson('/api/v1/auth/register', $this->form(['student' => ['grade' => 12]]))->assertUnprocessable()->assertJsonValidationErrors('student.grade');
        $this->postJson('/api/v1/auth/register', $this->form(['student' => ['password' => 'short', 'password_confirmation' => 'short']]))->assertUnprocessable()->assertJsonValidationErrors('student.password');
        $this->assertSame(0, DB::table('users')->whereIn('email', ['nimal@example.com', 'kamala@example.com'])->count(), 'Nothing is created when the form is invalid');
    }

    public function test_a_second_child_links_to_the_existing_parent_only_with_the_parent_password(): void
    {
        $this->postJson('/api/v1/auth/register', $this->form())->assertOk();
        $this->postJson('/api/v1/auth/logout');
        $sibling = ['student' => ['name' => 'Sunil Perera', 'email' => 'sunil@example.com', 'grade' => 11]];

        $this->postJson('/api/v1/auth/register', $this->form([...$sibling, 'parent' => ['password' => 'wrongpass99', 'password_confirmation' => 'wrongpass99']]))
            ->assertUnprocessable()->assertJsonValidationErrors('parent.email');
        $this->postJson('/api/v1/auth/register', $this->form($sibling))->assertOk()->assertJsonPath('parentLinkedToExisting', true);
        $parent = DB::table('users')->where('email', 'kamala@example.com')->value('id');
        $this->assertSame(2, DB::table('guardian_links')->where('guardian_id', $parent)->count());
        $this->assertSame(1, DB::table('users')->where('email', 'kamala@example.com')->count());

        // A teacher's email can never be taken over as a "parent".
        $this->postJson('/api/v1/auth/logout');
        $this->postJson('/api/v1/auth/register', $this->form(['student' => ['email' => 'x@example.com'], 'parent' => ['email' => 'teacher@demo.mathpath.lk']]))
            ->assertUnprocessable()->assertJsonValidationErrors('parent.email');
    }

    public function test_registration_can_be_closed_and_phone_numbers_are_normalised(): void
    {
        $this->assertSame('+94771234567', RegistrationController::phone('077 123 4567'));
        $this->assertSame('+94771234567', RegistrationController::phone('+94 77 123 4567'));
        $this->assertSame('+94771234567', RegistrationController::phone('0094771234567'));
        config(['learning.registration_enabled' => false]);
        $this->postJson('/api/v1/auth/register', $this->form())->assertForbidden();
    }
}
