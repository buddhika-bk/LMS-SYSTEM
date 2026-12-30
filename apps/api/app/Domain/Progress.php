<?php

namespace App\Domain;

use App\Models\User;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class Progress
{
    public static function finalAttempts(int $studentId, int $institutionId): Builder
    {
        return DB::table('attempts')->join('assignments', 'assignments.id', '=', 'attempts.assignment_id')
            ->where('assignments.institution_id', $institutionId)
            ->where('attempts.student_id', $studentId)
            ->whereIn('attempts.status', ['completed', 'reviewed']);
    }

    public static function summary(Collection $attempts): array
    {
        $total = $attempts->sum('total');

        return [
            'mastery' => $total ? (int) round($attempts->sum('score') * 100 / $total) : 0,
            'completed' => $attempts->count(),
        ];
    }

    /** A child's progress for a parent: the same lesson scores as the student's own page. Games have their own report (StudentGameReport). */
    public static function report(User $student): array
    {
        $access = new WorkspaceAccess($student);
        $lessons = collect(LessonProgress::forStudent($access));
        $scored = $lessons->whereNotNull('score');

        return [
            'id' => $student->id,
            'name' => $student->name,
            'grade' => (int) ($access->classes()->orderBy('classes.id')->value('grade') ?? Grades::ALL[0]),
            'mastery' => $scored->isEmpty() ? null : (int) round($scored->avg('score')),
            'work' => [
                'practice' => $lessons->sum('practice.answered'),
                'tutes' => $lessons->sum('tutes.completed'),
                'assignments' => $lessons->sum('assignments.submitted'),
                'papers' => $lessons->sum('papers.count'),
            ],
            'topics' => $lessons->map(fn ($lesson) => [
                'id' => $lesson['id'], 'title' => $lesson['title'], 'titleEn' => $lesson['titleEn'],
                'chapterNumber' => $lesson['chapterNumber'], 'progress' => $lesson['progress'],
                'mastery' => $lesson['score'], 'status' => $lesson['status'],
            ])->values(),
        ];
    }

    /** Everything finished between two moments. The score averages practice (first tries), marked assignments and papers. */
    public static function activity(User $student, Carbon $from, Carbon $to): array
    {
        $firstTries = DB::table('practice_answers')->where('student_id', $student->id)
            ->groupBy('question_id')->selectRaw('min(id)');
        $answers = DB::table('practice_answers')->where('student_id', $student->id)->whereBetween('created_at', [$from, $to]);
        $tries = (clone $answers)->whereIn('id', $firstTries)->pluck('correct');
        $assignments = DB::table('lesson_assignment_submissions')
            ->join('lesson_assignments', 'lesson_assignments.id', '=', 'lesson_assignment_submissions.assignment_id')
            ->where('lesson_assignment_submissions.student_id', $student->id)
            ->whereBetween('lesson_assignment_submissions.submitted_at', [$from, $to])
            ->get(['lesson_assignment_submissions.score', 'lesson_assignments.total_marks']);
        $marked = $assignments->filter(fn ($item) => $item->score !== null && $item->total_marks);
        $papers = self::finalAttempts($student->id, $student->institution_id)
            ->whereBetween('attempts.submitted_at', [$from, $to])->get(['attempts.total', 'attempts.score']);
        $scores = collect([
            $tries->isEmpty() ? null : 100 * $tries->filter()->count() / $tries->count(),
            $marked->isEmpty() ? null : $marked->avg(fn ($item) => 100 * $item->score / $item->total_marks),
            $papers->isEmpty() ? null : self::summary($papers)['mastery'],
        ])->filter(fn ($score) => $score !== null);

        return [
            'mastery' => $scores->isEmpty() ? null : (int) round($scores->avg()),
            'work' => [
                'practice' => $answers->distinct()->count('question_id'),
                'tutes' => DB::table('tute_exercise_submissions')
                    ->join('lesson_worksheets', 'lesson_worksheets.id', '=', 'tute_exercise_submissions.worksheet_id')
                    ->where('tute_exercise_submissions.student_id', $student->id)->where('lesson_worksheets.kind', 'tute')
                    ->whereBetween('tute_exercise_submissions.updated_at', [$from, $to])->count(),
                'assignments' => $assignments->count(),
                'papers' => $papers->count(),
            ],
        ];
    }

    /** Days in a row (Sri Lanka time) with any lesson work, up to today or yesterday. */
    public static function streak(User $student): int
    {
        $days = collect([
            DB::table('practice_answers')->where('student_id', $student->id)->pluck('created_at'),
            DB::table('tute_exercise_submissions')->where('student_id', $student->id)->pluck('updated_at'),
            DB::table('lesson_assignment_submissions')->where('student_id', $student->id)->pluck('submitted_at'),
            DB::table('attempts')->where('student_id', $student->id)->whereNotNull('submitted_at')->pluck('submitted_at'),
        ])->flatten()->filter()->map(fn ($at) => Carbon::parse($at)->setTimezone('Asia/Colombo')->toDateString())->flip();
        $day = Carbon::now('Asia/Colombo');
        if (! $days->has($day->toDateString())) {
            $day->subDay();
        }
        $streak = 0;
        while ($days->has($day->toDateString())) {
            $streak++;
            $day->subDay();
        }

        return $streak;
    }
}
