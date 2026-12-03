<?php

namespace App\Http\Controllers;

use App\Domain\Notifications;
use App\Domain\Subscriptions;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;

/**
 * Public sign-up from the home page. A student always registers together with a parent or guardian: both
 * accounts are created in one transaction, linked (guardian_links, consent recorded), and the student joins a
 * class for their grade. If the parent already has an account (a brother or sister registered earlier), the new
 * student is linked to it, but only after the parent's existing password is confirmed. Whoever filled in the
 * form (student or parent) is signed in afterwards. Teachers of the class and administrators are notified.
 */
class RegistrationController
{
    public const GRADES = [6, 7, 8, 9, 10, 11];

    public function register(Request $request): array
    {
        abort_unless(config('learning.registration_enabled'), 403, 'Online registration is closed. Please contact the teacher.');
        abort_if(Auth::check(), 409, 'You are already signed in. Sign out to register a new student.');
        foreach (['student.email', 'parent.email'] as $field) {
            $request->merge([explode('.', $field)[0] => [...(array) $request->input(explode('.', $field)[0]), 'email' => Str::lower(trim((string) $request->input($field)))]]);
        }
        foreach (['student.phone', 'parent.phone'] as $field) {
            $value = $request->input($field);
            if ($value !== null) {
                [$who] = explode('.', $field);
                $request->merge([$who => [...(array) $request->input($who), 'phone' => self::phone((string) $value)]]);
            }
        }
        $passwords = Password::min(8)->letters()->numbers();
        $lkPhone = 'regex:/^\+947\d{8}$/';
        $data = $request->validate([
            'signInAs' => 'required|in:student,parent',
            'locale' => 'nullable|in:si,en',
            'classInterest' => 'required|in:group,individual,both',
            'consent' => 'accepted',
            'student.name' => 'required|string|min:3|max:120',
            'student.email' => 'required|email:rfc|max:255|unique:users,email|different:parent.email',
            'student.password' => ['required', 'string', 'max:64', 'confirmed', $passwords],
            'student.grade' => 'required|integer|in:'.implode(',', self::GRADES),
            'student.school' => 'nullable|string|max:160',
            'student.phone' => ['nullable', 'string', $lkPhone],
            'parent.name' => 'required|string|min:3|max:120',
            'parent.relationship' => 'required|in:mother,father,guardian',
            'parent.email' => 'required|email:rfc|max:255',
            'parent.phone' => ['required', 'string', $lkPhone],
            'parent.password' => ['required', 'string', 'max:64', $passwords],
        ], [
            'student.phone.regex' => 'Enter a Sri Lankan mobile number such as 077 123 4567.',
            'parent.phone.regex' => 'Enter a Sri Lankan mobile number such as 077 123 4567.',
            'student.email.different' => 'The student and the parent need different email addresses.',
            'consent.accepted' => 'The parent or guardian must agree before the accounts are created.',
        ]);
        $institution = self::institution();
        $existingParent = User::where('email', $data['parent']['email'])->first();
        if ($existingParent) {
            // Only a parent account in this institution can be reused, and only with its own password.
            if ($existingParent->role !== 'parent' || (int) $existingParent->institution_id !== $institution
                || $existingParent->status !== 'active' || ! Hash::check($data['parent']['password'], $existingParent->password)) {
                throw ValidationException::withMessages(['parent.email' => [
                    'This email already has an account. If it is your parent account, enter its current password to add this child.',
                ]]);
            }
        } else {
            $request->validate(['parent.password' => 'confirmed']);
        }

        [$student, $parent] = DB::transaction(function () use ($data, $institution, $existingParent) {
            $locale = $data['locale'] ?? 'si';
            $student = new User(['name' => trim($data['student']['name']), 'email' => $data['student']['email'], 'password' => $data['student']['password'],
                'institution_id' => $institution, 'role' => 'student', 'locale' => $locale, 'status' => 'active']);
            $student->forceFill(['phone' => $data['student']['phone'] ?? null, 'school' => $data['student']['school'] ?? null,
                'class_interest' => $data['classInterest'], 'registered_at' => now()])->save();
            $parent = $existingParent;
            if (! $parent) {
                $parent = new User(['name' => trim($data['parent']['name']), 'email' => $data['parent']['email'], 'password' => $data['parent']['password'],
                    'institution_id' => $institution, 'role' => 'parent', 'locale' => $locale, 'status' => 'active']);
                $parent->forceFill(['phone' => $data['parent']['phone'], 'relationship' => $data['parent']['relationship'], 'registered_at' => now()])->save();
            }
            DB::table('guardian_links')->insert(['guardian_id' => $parent->id, 'student_id' => $student->id, 'verified_at' => now(), 'consented_at' => now()]);

            $grade = (int) $data['student']['grade'];
            $class = DB::table('classes')->where('institution_id', $institution)->where('grade', $grade)->orderBy('id')->value('id')
                ?? DB::table('classes')->insertGetId(['institution_id' => $institution, 'name' => "Grade $grade", 'grade' => $grade]);
            DB::table('class_members')->insertOrIgnore(['class_id' => $class, 'user_id' => $student->id]);
            Subscriptions::forStudent(DB::table('users')->find($student->id)); // the 14-day free trial starts now

            foreach ([[$student, 'registration.student_created'], ...($existingParent ? [] : [[$parent, 'registration.parent_created']])] as [$user, $action]) {
                DB::table('audit_logs')->insert(['institution_id' => $institution, 'actor_id' => $user->id, 'action' => $action, 'resource' => 'user:'.$user->id, 'created_at' => now()]);
            }
            DB::table('audit_logs')->insert(['institution_id' => $institution, 'actor_id' => $parent->id, 'action' => 'guardian.linked',
                'resource' => 'guardian:'.$parent->id.'/student:'.$student->id, 'created_at' => now()]);

            $staff = array_unique([...Notifications::classUsers($class, $institution, 'teacher'),
                ...DB::table('users')->where('institution_id', $institution)->where('role', 'admin')->where('status', 'active')->pluck('id')->all()]);
            $interest = ['group' => 'group classes', 'individual' => 'individual classes', 'both' => 'group and individual classes'][$data['classInterest']];
            Notifications::send($staff, 'registration', 'New student registered',
                "{$student->name} (Grade $grade) signed up with parent {$parent->name} ({$parent->phone}). Interested in $interest.", '/classes');

            return [$student, $parent];
        });

        $user = $data['signInAs'] === 'parent' ? $parent : $student;
        Auth::login($user);
        $request->session()->regenerate();

        return ['user' => AuthController::profile($user), 'csrfToken' => $request->session()->token(),
            'studentId' => $student->id, 'parentId' => $parent->id, 'parentLinkedToExisting' => (bool) $existingParent];
    }

    /** Normalise a Sri Lankan mobile number (077 123 4567, 0771234567, +94 77…) to +947XXXXXXXX. */
    public static function phone(string $value): string
    {
        $digits = preg_replace('/[^\d+]/', '', $value);
        if (str_starts_with($digits, '00')) {
            $digits = '+'.substr($digits, 2);
        }
        if (preg_match('/^0(7\d{8})$/', $digits, $m)) {
            return '+94'.$m[1];
        }
        if (preg_match('/^94(7\d{8})$/', $digits, $m)) {
            return '+94'.$m[1];
        }

        return $digits;
    }

    /** New families join the institution set by REGISTRATION_INSTITUTION_ID, else the first one. */
    public static function institution(): int
    {
        $configured = (int) config('learning.registration_institution');
        $id = $configured ? DB::table('institutions')->where('id', $configured)->value('id') : DB::table('institutions')->orderBy('id')->value('id');

        return (int) ($id ?? abort(503, 'Registration is not set up yet.'));
    }
}
