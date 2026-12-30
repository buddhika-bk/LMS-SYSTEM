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
            // Students see every lesson of their grade, including the textbook chapters (පාඩම 1, 2, …), which
            // carry the teacher's tutes, questions and assignments even when they have no reading text.
            $query->whereIn('grade', $this->classes()->select('classes.grade'));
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
        // A tute belongs to one class, or (class_id null) to every class of its grade.
        return $this->tenantQuery('lesson_worksheets')
            ->where(fn (Builder $query) => $query->whereIn('lesson_worksheets.class_id', $this->classes()->select('classes.id'))
                ->orWhere(fn (Builder $shared) => $shared->whereNull('lesson_worksheets.class_id')
                    ->whereIn('lesson_worksheets.grade', $this->classes()->select('classes.grade'))))
            ->whereIn('lesson_worksheets.topic_id', $this->topics()->select('topics.id'));
    }

    /** Lesson assignments for the grades this user teaches or learns in. */
    public function lessonAssignments(): Builder
    {
        return $this->tenantQuery('lesson_assignments')
            ->whereIn('lesson_assignments.grade', $this->classes()->select('classes.grade'))
            ->whereIn('lesson_assignments.topic_id', $this->topics()->select('topics.id'));
    }

    /** Lesson videos for the grades this user teaches or learns in. */
    public function lessonVideos(): Builder
    {
        return $this->tenantQuery('lesson_videos')
            ->whereIn('lesson_videos.grade', $this->classes()->select('classes.grade'))
            ->whereIn('lesson_videos.topic_id', $this->topics()->select('topics.id'));
    }

    /** Online classes for this user's own classes, or (class_id null) for every class of their grades. */
    public function onlineClasses(): Builder
    {
        return $this->tenantQuery('online_classes')
            ->where(fn (Builder $query) => $query->whereIn('online_classes.class_id', $this->classes()->select('classes.id'))
                ->orWhere(fn (Builder $shared) => $shared->whereNull('online_classes.class_id')
                    ->whereIn('online_classes.grade', $this->classes()->select('classes.grade'))));
    }

    /** Active students in this user's classes of one grade. */
    public function gradeStudents(int $grade): Builder
    {
        return $this->students()->whereIn('users.id', DB::table('class_members')
            ->whereIn('class_id', $this->classes()->where('classes.grade', $grade)->select('classes.id'))->select('user_id'));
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
