<?php

namespace App\Http\Controllers;

use App\Domain\Progress;
use App\Domain\WorkspaceAccess;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class PeopleController
{
    public function createClass(Request $request): array
    {
        $access = new WorkspaceAccess($request->user());
        $access->requireRole('teacher', 'admin');
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120', Rule::unique('classes', 'name')
                ->where('institution_id', $access->user->institution_id)],
            'grade' => 'required|integer|between:1,13',
        ]);

        return DB::transaction(function () use ($access, $data) {
            $id = DB::table('classes')->insertGetId([...$data, 'institution_id' => $access->user->institution_id]);
            if ($access->user->role === 'teacher') {
                DB::table('class_members')->insert(['class_id' => $id, 'user_id' => $access->user->id]);
            }
            $access->audit('class.created', 'class:'.$id);

            return ['id' => $id];
        });
    }

    public function addStudent(Request $request, int $id): array
    {
        return $this->enroll($request, $id, 'student');
    }

    public function addTeacher(Request $request, int $id): array
    {
        return $this->enroll($request, $id, 'teacher');
    }

    private function enroll(Request $request, int $id, string $role): array
    {
        $access = new WorkspaceAccess($request->user());
        $access->requireRole(...($role === 'teacher' ? ['admin'] : ['teacher', 'admin']));
        $class = $access->classes()->find($id) ?? abort(404);
        $email = Str::lower($request->validate(['email' => 'required|email|max:255'])['email']);
        $user = $access->tenantQuery('users')->where('role', $role)->where('status', 'active')
            ->where('email', $email)->first() ?? abort(404, 'No eligible account was found.');
        DB::transaction(function () use ($access, $class, $user, $role) {
            if (DB::table('class_members')->insertOrIgnore(['class_id' => $class->id, 'user_id' => $user->id])) {
                $access->audit('class.enrolled_'.$role, 'class:'.$class->id.'/user:'.$user->id);
            }
        });

        return ['id' => $user->id];
    }

    public function createUser(Request $request): array
    {
        $access = new WorkspaceAccess($request->user());
        $access->requireRole('admin');
        $request->merge(['email' => Str::lower((string) $request->input('email'))]);
        $data = $request->validate([
            'name' => 'required|string|max:120', 'email' => 'required|email|max:255|unique:users,email',
            'role' => 'required|in:student,teacher,parent,admin', 'password' => 'required|string|min:12|max:64',
        ]);

        return DB::transaction(function () use ($access, $data) {
            $user = User::create([...$data, 'institution_id' => $access->user->institution_id, 'status' => 'active']);
            $access->audit('user.created', 'user:'.$user->id);

            return ['id' => $user->id];
        });
    }

    public function linkGuardian(Request $request): array
    {
        $access = new WorkspaceAccess($request->user());
        $access->requireRole('admin');
        $data = $request->validate([
            'guardianId' => 'required|integer|min:1', 'studentId' => 'required|integer|min:1', 'consent' => 'required|accepted',
        ]);
        $guardian = $access->tenantRecord('users', $data['guardianId']);
        $student = $access->tenantRecord('users', $data['studentId']);
        if ($guardian->role !== 'parent' || $student->role !== 'student') {
            throw ValidationException::withMessages(['studentId' => ['Choose a guardian and a student.']]);
        }
        DB::transaction(function () use ($access, $guardian, $student) {
            DB::table('guardian_links')->updateOrInsert(
                ['guardian_id' => $guardian->id, 'student_id' => $student->id],
                ['verified_at' => now(), 'consented_at' => now(), 'revoked_at' => null]
            );
            $access->audit('guardian.linked', 'guardian:'.$guardian->id.'/student:'.$student->id);
        });

        return ['success' => true];
    }

    public function revokeGuardian(Request $request, int $guardian, int $student): array
    {
        $access = new WorkspaceAccess($request->user());
        $access->requireRole('admin');
        $access->tenantRecord('users', $guardian);
        $access->tenantRecord('users', $student);
        DB::transaction(function () use ($access, $guardian, $student) {
            $updated = DB::table('guardian_links')->where('guardian_id', $guardian)
                ->where('student_id', $student)->whereNull('revoked_at')->update(['revoked_at' => now()]);
            if ($updated) {
                $access->audit('guardian.revoked', 'guardian:'.$guardian.'/student:'.$student);
            }
        });

        return ['success' => true];
    }

    public function preferences(Request $request): array
    {
        $access = new WorkspaceAccess($request->user());
        $data = $request->validate(['inApp' => 'required|boolean', 'email' => 'required|boolean']);
        DB::table('notification_preferences')->updateOrInsert(['user_id' => $access->user->id],
            ['in_app' => $data['inApp'], 'email' => $data['email']]);

        return ['inApp' => (bool) $data['inApp'], 'email' => (bool) $data['email']];
    }

    public function readNotification(Request $request, int $id): array
    {
        $access = new WorkspaceAccess($request->user());
        $notification = DB::table('notifications')->where('recipient_id', $access->user->id)->where('id', $id);
        abort_unless($notification->exists(), 404);
        $notification->whereNull('read_at')->update(['read_at' => now()]);

        return ['success' => true];
    }

    public function report(Request $request, int $id): array
    {
        $access = new WorkspaceAccess($request->user());
        $access->requireRole('parent');
        $child = $access->children()->find($id) ?? abort(404);
        $report = Progress::report($child, $access->user->institution_id);
        $end = now();
        $start = $end->copy()->subDays(7);
        $recent = Progress::finalAttempts($id, $access->user->institution_id)
            ->whereBetween('submitted_at', [$start, $end])->get(['attempts.total', 'attempts.score']);

        return [...$report, 'weekly' => [
            ...Progress::summary($recent),
            'from' => $start->toDateString(),
            'through' => $end->toDateString(),
        ]];
    }
}
