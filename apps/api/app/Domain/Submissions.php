<?php

namespace App\Domain;

use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** Work students hand in: files by class for teachers, and one child's assignments and tutes for a parent. */
final class Submissions
{
    /** Days after the due date on which a parent is reminded about an assignment that was not handed in. */
    public const REMIND_AFTER_DAYS = [1, 4];

    /** Every PDF or photo handed in by students of this teacher's classes, newest first. */
    public static function files(WorkspaceAccess $access, int $classId): array
    {
        $class = $access->classes()->find($classId) ?? abort(404);
        $students = DB::table('class_members')->where('class_id', $class->id)->select('user_id');
        $assignments = DB::table('lesson_assignment_submissions as work')
            ->join('lesson_assignments as task', 'task.id', '=', 'work.assignment_id')->join('topics', 'topics.id', '=', 'task.topic_id')
            ->join('users', 'users.id', '=', 'work.student_id')->where('users.role', 'student')->where('users.status', 'active')
            ->whereIn('task.id', $access->lessonAssignments()->where('lesson_assignments.grade', $class->grade)->select('lesson_assignments.id'))
            ->whereIn('work.student_id', $students)->whereNotNull('work.object_key')
            ->orderByDesc('work.submitted_at')->limit(1000)
            ->get(['work.*', 'users.name as student_name', 'task.title', 'task.due_date', 'topics.title as topic_title', 'topics.title_en as topic_title_en',
                'topics.chapter_number'])
            ->map(fn ($row) => [
                'key' => "assignment-$row->id", 'kind' => 'assignment', 'studentId' => $row->student_id, 'studentName' => $row->student_name,
                'groupId' => "assignment-$row->assignment_id", 'title' => $row->title, 'titleEn' => null, 'exercise' => null,
                'topicTitle' => $row->topic_title, 'topicTitleEn' => $row->topic_title_en, 'chapterNumber' => $row->chapter_number,
                'fileName' => $row->file_name, 'isPdf' => $row->file_mime === 'application/pdf', 'submittedAt' => $row->submitted_at,
                'late' => $row->due_date && self::day($row->submitted_at) > $row->due_date, 'reviewed' => $row->reviewed_at !== null,
                'fileUrl' => "/api/v1/lesson-assignment-submissions/$row->id/file",
            ]);
        $tutes = DB::table('tute_exercise_submissions as work')
            ->join('lesson_worksheets as sheet', 'sheet.id', '=', 'work.worksheet_id')->join('topics', 'topics.id', '=', 'sheet.topic_id')
            ->join('users', 'users.id', '=', 'work.student_id')->where('users.role', 'student')->where('users.status', 'active')
            ->whereIn('sheet.id', $access->lessonWorksheets()->where('lesson_worksheets.grade', $class->grade)
                ->where(fn ($query) => $query->whereNull('lesson_worksheets.class_id')->orWhere('lesson_worksheets.class_id', $class->id))->select('lesson_worksheets.id'))
            ->whereIn('work.student_id', $students)->whereNotNull('work.object_key')
            ->orderByDesc('work.updated_at')->limit(1000)
            ->get(['work.*', 'users.name as student_name', 'sheet.title', 'sheet.title_en', 'topics.title as topic_title', 'topics.title_en as topic_title_en',
                'topics.chapter_number'])
            ->map(fn ($row) => [
                'key' => "tute-$row->id", 'kind' => 'tute', 'studentId' => $row->student_id, 'studentName' => $row->student_name,
                'groupId' => "tute-$row->worksheet_id", 'title' => $row->title, 'titleEn' => $row->title_en, 'exercise' => (int) $row->exercise_number,
                'topicTitle' => $row->topic_title, 'topicTitleEn' => $row->topic_title_en, 'chapterNumber' => $row->chapter_number,
                'fileName' => $row->file_name, 'isPdf' => $row->file_mime === 'application/pdf', 'submittedAt' => $row->updated_at,
                'late' => false, 'reviewed' => null, 'fileUrl' => "/api/v1/tutes/$row->worksheet_id/submissions/$row->id/attachment",
            ]);

        return [
            'class' => ['id' => $class->id, 'name' => $class->name, 'grade' => (int) $class->grade],
            'files' => $assignments->concat($tutes)->sortByDesc('submittedAt')->values(),
        ];
    }

    /** What one child was asked to do and what they handed in, for their parent. */
    public static function forChild(WorkspaceAccess $child): array
    {
        $studentId = $child->user->id;
        $tasks = $child->lessonAssignments()->join('topics', 'topics.id', '=', 'lesson_assignments.topic_id')
            ->orderByDesc('lesson_assignments.due_date')->orderByDesc('lesson_assignments.id')->limit(200)
            ->get(['lesson_assignments.*', 'topics.title as topic_title', 'topics.title_en as topic_title_en']);
        $done = DB::table('lesson_assignment_submissions')->where('student_id', $studentId)
            ->whereIn('assignment_id', $tasks->pluck('id'))->get()->keyBy('assignment_id');
        $today = now('Asia/Colombo')->toDateString();
        $tutes = $child->lessonWorksheets()->join('topics', 'topics.id', '=', 'lesson_worksheets.topic_id')
            ->where('lesson_worksheets.kind', 'tute')->orderByDesc('lesson_worksheets.id')->limit(200)
            ->get(['lesson_worksheets.*', 'topics.title as topic_title', 'topics.title_en as topic_title_en']);
        $exercises = DB::table('tute_exercise_submissions')->where('student_id', $studentId)
            ->whereIn('worksheet_id', $tutes->pluck('id'))->get()->groupBy('worksheet_id');

        return [
            'assignments' => $tasks->map(function ($task) use ($done, $today) {
                $work = $done->get($task->id);

                return [
                    'id' => $task->id, 'title' => $task->title, 'topicTitle' => $task->topic_title, 'topicTitleEn' => $task->topic_title_en,
                    'dueDate' => $task->due_date, 'totalMarks' => $task->total_marks === null ? null : (int) $task->total_marks,
                    'status' => $work ? ($work->reviewed_at ? 'reviewed' : 'submitted') : ($task->due_date < $today ? 'missing' : 'todo'),
                    'submittedAt' => $work?->submitted_at, 'late' => $work && self::day($work->submitted_at) > $task->due_date,
                    'score' => $work?->score === null ? null : (float) $work->score, 'feedback' => $work?->feedback,
                    'fileName' => $work?->file_name, 'fileUrl' => $work?->object_key ? "/api/v1/lesson-assignment-submissions/$work->id/file" : null,
                ];
            })->values(),
            'tutes' => $tutes->map(function ($tute) use ($exercises) {
                $rows = $exercises->get($tute->id, collect());
                $marked = $rows->whereNotNull('score');

                return [
                    'id' => $tute->id, 'title' => $tute->title, 'titleEn' => $tute->title_en, 'topicTitle' => $tute->topic_title,
                    'topicTitleEn' => $tute->topic_title_en, 'exercises' => (int) $tute->exercise_count, 'completed' => $rows->count(),
                    'score' => $marked->isEmpty() ? null : (int) $marked->sum('score'), 'total' => $marked->isEmpty() ? null : (int) $marked->sum('total'),
                    'lastAt' => $rows->max('updated_at'),
                    'files' => $rows->whereNotNull('object_key')->sortBy('exercise_number')->map(fn ($row) => [
                        'exercise' => (int) $row->exercise_number, 'name' => $row->file_name,
                        'url' => "/api/v1/tutes/$tute->id/submissions/$row->id/attachment",
                    ])->values(),
                ];
            })->values(),
        ];
    }

    /**
     * Tells each parent, once per reminder day, about assignments their child has not handed in. Safe to run any number
     * of times a day; assignments more than two weeks overdue and those set before the student joined are left alone.
     *
     * @return int reminders that were due (already sent ones are not repeated)
     */
    public static function remindParents(): int
    {
        $today = Carbon::now('Asia/Colombo')->startOfDay();
        $sent = 0;
        foreach (self::links() as $link) {
            $tasks = DB::table('lesson_assignments')->where('institution_id', $link->institution_id)
                ->whereIn('grade', DB::table('class_members')->join('classes', 'classes.id', '=', 'class_members.class_id')
                    ->where('class_members.user_id', $link->student_id)->select('classes.grade'))
                ->whereBetween('due_date', [$today->copy()->subDays(14)->toDateString(), $today->copy()->subDays(self::REMIND_AFTER_DAYS[0])->toDateString()])
                ->when($link->joined_at, fn ($query, $joined) => $query->where('due_date', '>=', self::day($joined)))
                ->whereNotIn('id', DB::table('lesson_assignment_submissions')->where('student_id', $link->student_id)->select('assignment_id'))
                ->get(['id', 'title', 'due_date']);
            foreach ($tasks as $task) {
                $late = (int) Carbon::parse($task->due_date, 'Asia/Colombo')->diffInDays($today);
                $step = collect(self::REMIND_AFTER_DAYS)->filter(fn ($days) => $days <= $late)->max();
                Notifications::send([$link->guardian_id], "assignment_missing:$task->id:student:$link->student_id:day:$step",
                    'පැවරුමක් ඉදිරිපත් කර නැත · Assignment not handed in', "$link->student_name · $task->title · $task->due_date", "/children/$link->student_id/work", email: true);
                $sent++;
            }
        }

        return $sent;
    }

    /** Active, verified and consented parent–student links. */
    public static function links(): Collection
    {
        return DB::table('guardian_links')
            ->join('users as guardians', 'guardian_links.guardian_id', '=', 'guardians.id')
            ->join('users as students', 'guardian_links.student_id', '=', 'students.id')
            ->whereColumn('guardians.institution_id', 'students.institution_id')
            ->where('guardians.role', 'parent')->where('guardians.status', 'active')
            ->where('students.role', 'student')->where('students.status', 'active')
            ->whereNotNull('guardian_links.verified_at')->whereNotNull('guardian_links.consented_at')->whereNull('guardian_links.revoked_at')
            ->get(['guardian_links.guardian_id', 'guardian_links.student_id', 'students.institution_id', 'students.name as student_name',
                DB::raw('coalesce(students.registered_at, students.created_at) as joined_at')]);
    }

    /** The Sri Lankan calendar day of a stored UTC time. */
    public static function day(string $at): string
    {
        return Carbon::parse($at, 'UTC')->setTimezone('Asia/Colombo')->toDateString();
    }
}
