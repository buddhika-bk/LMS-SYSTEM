<?php

namespace App\Domain;

use App\Models\User;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

class WorkspaceAccess
{
    public function __construct(public readonly User $user)
    {
        abort_unless($user->status === 'active' && $user->institution_id, 403);
    }

    public function requireRole(string ...$roles): void
    {
        abort_unless(in_array($this->user->role, $roles, true), 403);
    }

    public function tenantQuery(string $table): Builder
    {
        return DB::table($table)->where("$table.institution_id", $this->user->institution_id);
    }

    public function tenantRecord(string $table, int $id): object
    {
        return $this->tenantQuery($table)->find($id) ?? abort(404);
    }

    public function classes(): Builder
    {
        $query = $this->tenantQuery('classes');
        if ($this->user->role === 'admin') {
            return $query;
        }

        return $query->whereIn('classes.id', DB::table('class_members')
            ->where('user_id', $this->user->id)->select('class_id'));
    }

    public function topics(): Builder
    {
        $query = $this->tenantQuery('topics')->where('approved', true);
        if ($this->user->role === 'student') {
            // Game-only textbook chapters organise the game question bank; they are not reading lessons.
            $query->whereIn('grade', $this->classes()->select('classes.grade'))->where('game_only', false);
        }

        return $query;
    }

    public function assignments(): Builder
    {
        $query = $this->tenantQuery('assignments')
            ->whereIn('assignments.class_id', $this->classes()->select('classes.id'));
        if ($this->user->role === 'student') {
            $query->where('assignments.status', 'published');
        }

        return $query;
    }

    public function lessonWorksheets(): Builder
    {
        return $this->tenantQuery('lesson_worksheets')
            ->whereIn('lesson_worksheets.class_id', $this->classes()->select('classes.id'))
            ->whereIn('lesson_worksheets.topic_id', $this->topics()->select('topics.id'));
    }

    public function attempts(): Builder
    {
        $query = DB::table('attempts')
            ->whereIn('attempts.assignment_id', $this->assignments()->select('assignments.id'));
        if ($this->user->role === 'student') {
            $query->where('attempts.student_id', $this->user->id);
        } else {
            $query->whereNot('attempts.status', 'draft');
        }

        return $query;
    }

    public function students(): Builder
    {
        return $this->tenantQuery('users')->where('users.role', 'student')
            ->where('users.status', 'active')->whereIn('users.id',
                DB::table('class_members')->whereIn('class_id', $this->classes()->select('classes.id'))->select('user_id'));
    }

    public function children(): Builder
    {
        return $this->tenantQuery('users')->where('users.role', 'student')
            ->where('users.status', 'active')
            ->whereIn('users.id', DB::table('guardian_links')
                ->where('guardian_id', $this->user->id)->whereNotNull('verified_at')
                ->whereNotNull('consented_at')->whereNull('revoked_at')->select('student_id'));
    }

    public function textbooks(): Builder
    {
        $query = $this->tenantQuery('textbooks');
        if ($this->user->role === 'teacher') {
            $query->where(fn (Builder $items) => $items->where('uploaded_by', $this->user->id)
                ->orWhere('status', 'approved'));
        }

        return $query;
    }

    public function audit(string $action, string $resource): void
    {
        DB::table('audit_logs')->insert([
            'institution_id' => $this->user->institution_id,
            'actor_id' => $this->user->id,
            'action' => $action,
            'resource' => $resource,
            'created_at' => now(),
        ]);
    }
}
