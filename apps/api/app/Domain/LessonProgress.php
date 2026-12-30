<?php

namespace App\Domain;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Lesson-by-lesson progress for a student, from everything they do in a lesson: practice questions, tute
 * exercises, lesson assignments and practice papers.
 *
 * - progress (0–100): share of the lesson's work done. Practice counts up to 10 questions per lesson.
 * - score (0–100): average of practice accuracy (first tries), reviewed assignment marks and practice paper marks.
 */
final class LessonProgress
{
    public const PRACTICE_TARGET = 10;

    /** Approved, auto-checkable or short-answer questions for practice; the teacher's own questions come first. */
    public static function practiceQuestions(int $institutionId, ?int $topicId = null): Builder
    {
        $query = DB::table('questions')->where('questions.institution_id', $institutionId)->where('questions.status', 'approved')
            ->whereIn('questions.type', ['choice', 'number', 'text'])
            ->select('questions.*')
            ->orderByRaw("case when questions.provenance like '%curriculum_import%' then 1 else 0 end")
            ->orderBy('questions.id');
        if ($topicId) {
            $query->where('questions.topic_id', $topicId);
        }

        return $query;
    }

    /** @return list<array> */
    public static function forStudent(WorkspaceAccess $access): array
    {
        $student = $access->user->id;
        $topics = $access->topics()->orderByRaw('chapter_number is null, chapter_number, id')->get();
        $ids = $topics->pluck('id');

        $questions = self::practiceQuestions($access->user->institution_id)->reorder()->whereIn('questions.topic_id', $ids)
            ->get(['questions.topic_id', 'questions.provenance'])->groupBy('topic_id');
        $answers = DB::table('practice_answers')->where('student_id', $student)->whereIn('topic_id', $ids)->orderBy('id')->get()->groupBy('topic_id');

        $worksheets = $access->lessonWorksheets()->whereIn('lesson_worksheets.topic_id', $ids)->get(['id', 'topic_id', 'kind', 'exercise_count']);
        $done = DB::table('tute_exercise_submissions')->where('student_id', $student)->whereIn('worksheet_id', $worksheets->pluck('id'))
            ->get(['worksheet_id', 'updated_at']);
        $assignments = $access->lessonAssignments()->whereIn('topic_id', $ids)->get(['id', 'topic_id', 'total_marks']);
        $submissions = DB::table('lesson_assignment_submissions')->where('student_id', $student)
            ->whereIn('assignment_id', $assignments->pluck('id'))->get()->keyBy('assignment_id');
        $papers = Progress::finalAttempts($student, $access->user->institution_id)
            ->get(['assignments.topic_id', 'attempts.assignment_id', 'attempts.score', 'attempts.total', 'attempts.submitted_at'])->groupBy('topic_id');

        return $topics->map(function ($topic) use ($questions, $answers, $worksheets, $done, $assignments, $submissions, $papers) {
            $pool = $questions->get($topic->id, collect());
            $mine = $answers->get($topic->id, collect());
            $firstTries = $mine->groupBy('question_id')->map->first();
            $answered = $firstTries->count();
            $correct = $firstTries->where('correct', true)->count();

            $sheets = $worksheets->where('topic_id', $topic->id);
            $tutes = $sheets->where('kind', 'tute');
            $exercises = (int) $tutes->sum('exercise_count');
            $completed = $done->whereIn('worksheet_id', $tutes->pluck('id'))->count();

            $tasks = $assignments->where('topic_id', $topic->id);
            $handedIn = $tasks->filter(fn ($task) => $submissions->has($task->id));
            $marked = $handedIn->filter(fn ($task) => $submissions[$task->id]->score !== null && $task->total_marks);
            $assignmentScore = $marked->isEmpty() ? null
                : round($marked->avg(fn ($task) => 100 * $submissions[$task->id]->score / $task->total_marks), 1);

            $paperRows = $papers->get($topic->id, collect());
            $paperScore = $paperRows->isEmpty() ? null : Progress::summary($paperRows)['mastery'];

            $target = min($pool->count(), self::PRACTICE_TARGET);
            $papersDone = $paperRows->pluck('assignment_id')->unique()->count();
            $items = $target + $exercises + $tasks->count() + $papersDone;
            $doneItems = min($answered, $target) + min($completed, $exercises) + $handedIn->count() + $papersDone;
            $progress = $items ? (int) round(100 * $doneItems / $items) : null;
            $last = collect([
                $mine->last()?->created_at,
                $done->whereIn('worksheet_id', $tutes->pluck('id'))->max('updated_at'),
                $handedIn->map(fn ($task) => $submissions[$task->id]->submitted_at)->max(),
                $paperRows->max('submitted_at'),
            ])->filter()->max();
            $active = $doneItems > 0 || $paperRows->isNotEmpty() || $mine->isNotEmpty();

            return [
                'id' => $topic->id, 'title' => $topic->title, 'titleEn' => $topic->title_en ?? null, 'chapter' => $topic->chapter,
                'chapterNumber' => $topic->chapter_number === null ? null : (int) $topic->chapter_number, 'grade' => (int) $topic->grade,
                'description' => $topic->description, 'hasReading' => trim((string) $topic->reading) !== '',
                'practice' => [
                    'questions' => $pool->count(),
                    'teacherQuestions' => $pool->filter(fn ($q) => (json_decode($q->provenance ?? 'null', true)['source'] ?? null) !== 'curriculum_import')->count(),
                    'answered' => $answered, 'correct' => $correct, 'accuracy' => $answered ? (int) round(100 * $correct / $answered) : null,
                ],
                'tutes' => ['count' => $tutes->count(), 'files' => $sheets->count(), 'exercises' => $exercises, 'completed' => $completed],
                'assignments' => ['count' => $tasks->count(), 'submitted' => $handedIn->count(), 'scorePercent' => $assignmentScore,
                    'pending' => $tasks->count() - $handedIn->count()],
                'papers' => ['count' => $paperRows->count(), 'scorePercent' => $paperScore],
                'progress' => $progress,
                'score' => self::lessonScore($answered, $correct, $assignmentScore, $paperScore),
                'status' => ! $active ? 'not_started' : ($progress !== null && $progress >= 100 ? 'completed' : 'in_progress'),
                'lastActivity' => $last,
            ];
        })->values()->all();
    }

    /** Average of the kinds of work that have a score, or null when none has. */
    private static function lessonScore(int $answered, int $correct, ?float $assignmentScore, ?float $paperScore): ?int
    {
        $scores = array_filter([$answered ? 100 * $correct / $answered : null, $assignmentScore, $paperScore], fn ($value) => $value !== null);

        return $scores ? (int) round(array_sum($scores) / count($scores)) : null;
    }

    /**
     * Average lesson score of many students at once (same rules as forStudent), for class lists.
     *
     * @param  Collection<int, int>  $studentIds
     * @return array<int, int|null> by student id
     */
    public static function averageScores(int $institutionId, Collection $studentIds): array
    {
        $gradeOf = DB::table('topics')->where('institution_id', $institutionId)->where('approved', true)->pluck('grade', 'id');
        $averages = [];
        foreach ($studentIds->unique()->chunk(200) as $ids) {
            $grades = DB::table('class_members')->join('classes', 'classes.id', '=', 'class_members.class_id')
                ->where('classes.institution_id', $institutionId)->whereIn('class_members.user_id', $ids)
                ->get(['class_members.user_id', 'classes.grade'])->groupBy('user_id')->map->pluck('grade');
            $firstTries = DB::table('practice_answers')->whereIn('student_id', $ids)
                ->groupBy('student_id', 'topic_id', 'question_id')->selectRaw('min(id)');
            $practice = DB::table('practice_answers')->whereIn('id', $firstTries)
                ->get(['student_id', 'topic_id', 'correct'])->groupBy(['student_id', 'topic_id']);
            $assignments = DB::table('lesson_assignment_submissions')
                ->join('lesson_assignments', 'lesson_assignments.id', '=', 'lesson_assignment_submissions.assignment_id')
                ->where('lesson_assignments.institution_id', $institutionId)->whereIn('lesson_assignment_submissions.student_id', $ids)
                ->whereNotNull('lesson_assignment_submissions.score')->where('lesson_assignments.total_marks', '>', 0)
                ->get(['lesson_assignment_submissions.student_id', 'lesson_assignments.topic_id', 'lesson_assignments.grade',
                    'lesson_assignment_submissions.score', 'lesson_assignments.total_marks'])->groupBy(['student_id', 'topic_id']);
            $papers = DB::table('attempts')->join('assignments', 'assignments.id', '=', 'attempts.assignment_id')
                ->where('assignments.institution_id', $institutionId)->whereIn('attempts.student_id', $ids)
                ->whereIn('attempts.status', ['completed', 'reviewed'])
                ->get(['attempts.student_id', 'assignments.topic_id', 'attempts.score', 'attempts.total'])->groupBy(['student_id', 'topic_id']);

            foreach ($ids as $id) {
                $own = $grades->get($id, collect());
                $scores = collect([$practice, $assignments, $papers])->flatMap(fn ($work) => $work->get($id, collect())->keys())->unique()
                    ->filter(fn ($topic) => $own->contains($gradeOf->get($topic)))
                    ->map(function ($topic) use ($id, $own, $practice, $assignments, $papers) {
                        $tries = $practice->get($id)?->get($topic) ?? collect();
                        $marked = ($assignments->get($id)?->get($topic) ?? collect())->filter(fn ($item) => $own->contains($item->grade));
                        $done = $papers->get($id)?->get($topic) ?? collect();

                        return self::lessonScore($tries->count(), $tries->where('correct', true)->count(),
                            $marked->isEmpty() ? null : round($marked->avg(fn ($item) => 100 * $item->score / $item->total_marks), 1),
                            $done->isEmpty() ? null : Progress::summary($done)['mastery']);
                    })->filter(fn ($score) => $score !== null);
                $averages[$id] = $scores->isEmpty() ? null : (int) round($scores->avg());
            }
        }

        return $averages;
    }

    /** Summary, weekly activity, best lessons, lessons to improve and recent activity. */
    public static function report(WorkspaceAccess $access): array
    {
        $lessons = collect(self::forStudent($access));
        $student = $access->user->id;
        $scored = $lessons->whereNotNull('score');
        $since = Carbon::now('Asia/Colombo')->startOfWeek()->subWeeks(7);

        $events = collect()
            ->concat(DB::table('practice_answers')->where('student_id', $student)->where('created_at', '>=', $since)->pluck('created_at')->map(fn ($at) => ['practice', $at]))
            ->concat(DB::table('tute_exercise_submissions')->where('student_id', $student)->where('updated_at', '>=', $since)->pluck('updated_at')->map(fn ($at) => ['tute', $at]))
            ->concat(DB::table('lesson_assignment_submissions')->where('student_id', $student)->where('submitted_at', '>=', $since)->pluck('submitted_at')->map(fn ($at) => ['assignment', $at]));
        $weeks = collect(range(0, 7))->map(function ($offset) use ($since, $events) {
            $start = $since->copy()->addWeeks($offset);
            $inWeek = $events->filter(fn ($event) => Carbon::parse($event[1])->between($start, $start->copy()->endOfWeek()));

            return ['weekStart' => $start->toDateString(), 'practice' => $inWeek->where(0, 'practice')->count(),
                'tute' => $inWeek->where(0, 'tute')->count(), 'assignment' => $inWeek->where(0, 'assignment')->count()];
        });

        $practiceAnswered = $lessons->sum('practice.answered');
        $practiceCorrect = $lessons->sum('practice.correct');
        $best = $scored->filter(fn ($lesson) => $lesson['score'] >= 60)->sortByDesc('score')->take(4)->values();
        $improve = $lessons->whereNotIn('id', $best->pluck('id'))->filter(fn ($lesson) => ($lesson['score'] !== null && $lesson['score'] < 75)
            || ($lesson['status'] === 'in_progress' && ($lesson['progress'] ?? 0) < 50))
            ->sortBy(fn ($lesson) => $lesson['score'] ?? 100)->take(4)->values();
        $recent = $lessons->whereNotNull('lastActivity')->sortByDesc('lastActivity')->take(6)->values();

        return [
            'summary' => [
                'lessons' => $lessons->count(),
                'started' => $lessons->where('status', '!=', 'not_started')->count(),
                'completed' => $lessons->where('status', 'completed')->count(),
                'averageScore' => $scored->isEmpty() ? null : (int) round($scored->avg('score')),
                'practiceAnswered' => $practiceAnswered, 'practiceCorrect' => $practiceCorrect,
                'practiceAccuracy' => $practiceAnswered ? (int) round(100 * $practiceCorrect / $practiceAnswered) : null,
                'exercisesCompleted' => $lessons->sum('tutes.completed'), 'exercisesTotal' => $lessons->sum('tutes.exercises'),
                'assignmentsSubmitted' => $lessons->sum('assignments.submitted'), 'assignmentsTotal' => $lessons->sum('assignments.count'),
            ],
            'weeks' => $weeks,
            'lessons' => $lessons->map(fn ($lesson) => collect($lesson)->only(['id', 'title', 'titleEn', 'chapterNumber', 'progress', 'score', 'status', 'practice', 'tutes', 'assignments', 'lastActivity']))->values(),
            'best' => $best,
            'improve' => $improve,
            'recent' => $recent,
        ];
    }
}
