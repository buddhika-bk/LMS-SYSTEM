<?php

namespace App\Http\Controllers;

use App\Domain\Notifications;
use App\Domain\Progress;
use App\Domain\Subscriptions;
use App\Domain\WorkspaceAccess;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class WorkspaceController
{
    public function __invoke(Request $request): array
    {
        $access = new WorkspaceAccess($request->user());
        $user = $access->user;
        $institution = DB::table('institutions')->find($user->institution_id);
        $teacher = $user->role === 'teacher';
        $admin = $user->role === 'admin';
        $student = $user->role === 'student';
        $parent = $user->role === 'parent';
        $access->requireRole('teacher', 'admin', 'student', 'parent');

        $attempts = $student || $teacher ? $access->attempts()
            ->join('assignments', 'assignments.id', '=', 'attempts.assignment_id')
            ->join('users', 'users.id', '=', 'attempts.student_id')
            ->orderByDesc('attempts.id')
            ->get(['attempts.*', 'assignments.title', 'assignments.topic_id', 'users.name as student_name']) : collect();
        $final = $student ? $attempts->whereIn('status', ['completed', 'reviewed']) : collect();
        $topicProgress = $final->groupBy('topic_id');
        $assignments = $student || $teacher ? $access->assignments()
            ->join('classes', 'classes.id', '=', 'assignments.class_id')
            ->orderByDesc('assignments.published_at')->orderBy('assignments.id')
            ->get(['assignments.*', 'classes.name as class_name']) : collect();
        $counts = DB::table('assignment_questions')->whereIn('assignment_id', $assignments->pluck('id'))
            ->groupBy('assignment_id')->selectRaw('assignment_id, count(*) as total')->pluck('total', 'assignment_id');
        $ownAttemptIds = $student ? $attempts->pluck('id', 'assignment_id') : collect();
        $preferences = DB::table('notification_preferences')->where('user_id', $user->id)->first();
        $classes = $student || $teacher || $admin ? $access->classes()->orderBy('name')->get() : collect();
        $students = $teacher || $admin ? $access->students()->orderBy('name')->get() : collect();
        $members = DB::table('class_members')->whereIn('class_id', $classes->pluck('id'))
            ->whereIn('user_id', $student ? [$user->id] : $students->pluck('id'))->get();

        $payload = [
            'user' => AuthController::profile($user),
            'institution' => ['id' => $institution->id, 'name' => $institution->name, 'demo' => (bool) $institution->demo],
            'topics' => $student || $teacher ? $access->topics()->orderBy('id')->get()->map(function ($topic) use ($topicProgress) {
                return [
                    'id' => $topic->id, 'title' => $topic->title, 'subtitle' => $topic->subtitle, 'grade' => $topic->grade,
                    'titleEn' => $topic->title_en ?? null, 'chapterNumber' => $topic->chapter_number === null ? null : (int) $topic->chapter_number,
                    'description' => $topic->description, 'slug' => $topic->slug, 'chapter' => $topic->chapter,
                    'page' => $topic->page, 'reading' => $topic->reading, 'example' => $topic->example,
                    'minutes' => $topic->minutes,
                    'mastery' => Progress::summary($topicProgress->get($topic->id, collect()))['mastery'],
                    'sourceTitle' => DB::table('textbooks')->where('topic_id', $topic->id)->where('status', 'approved')
                        ->orderByDesc('approved_at')->orderByDesc('id')->value('title'),
                ];
            }) : [],
            'assignments' => $assignments->map(fn ($item) => [
                'id' => $item->id, 'title' => $item->title, 'description' => $item->description,
                'status' => $item->status, 'classId' => $item->class_id, 'className' => $item->class_name,
                'topicId' => $item->topic_id, 'dueDate' => $item->due_date,
                'questionCount' => $counts->get($item->id, 0), 'attemptId' => $ownAttemptIds->get($item->id),
            ]),
            'attempts' => $attempts->map(fn ($item) => [
                'id' => $item->id, 'assignmentId' => $item->assignment_id, 'title' => $item->title,
                'status' => $item->status, 'score' => $item->score === null ? null : (float) $item->score,
                'total' => $item->total, 'submittedAt' => $item->submitted_at,
                'studentName' => $item->student_name, 'feedback' => $item->feedback,
            ]),
            'classes' => $classes->map(fn ($class) => [
                'id' => $class->id, 'name' => $class->name, 'grade' => $class->grade,
                'studentCount' => $members->where('class_id', $class->id)->count(),
            ]),
            'students' => $students->map(fn ($stud) => [
                'id' => $stud->id, 'name' => $stud->name, 'email' => $stud->email,
                'classIds' => $members->where('user_id', $stud->id)->pluck('class_id')->values(),
                'mastery' => Progress::summary(Progress::finalAttempts($stud->id, $institution->id)
                    ->whereIn('assignments.class_id', $access->classes()->select('classes.id'))
                    ->get(['attempts.total', 'attempts.score']))['mastery'],
            ]),
            'children' => $parent ? $access->children()->orderBy('users.name')->get()
                ->map(fn ($child) => Progress::report($child, $institution->id)) : [],
            'questions' => $teacher ? $access->tenantQuery('questions')->where(fn ($query) => $query->where('author_id', $user->id)->orWhere('status', 'approved'))
                ->orderByDesc('id')->limit(100)->get()->map(fn ($question) => [
                    'id' => $question->id, 'topicId' => $question->topic_id, 'prompt' => $question->prompt,
                    'type' => $question->type, 'options' => json_decode($question->options, true),
                    'answer' => $question->answer, 'explanation' => $question->explanation,
                    'marks' => $question->marks, 'status' => $question->status,
                ]) : [],
            'textbooks' => $teacher || $admin ? $access->textbooks()->orderByDesc('id')->limit(25)->get()
                ->map(fn ($textbook) => [
                    ...self::textbook($textbook, includePages: false),
                    'canEdit' => $teacher && (int) $textbook->uploaded_by === (int) $user->id,
                ]) : [],
            'audit' => $admin ? $access->tenantQuery('audit_logs')->leftJoin('users', 'users.id', '=', 'audit_logs.actor_id')
                ->orderByDesc('audit_logs.id')->limit(100)
                ->get(['audit_logs.*', 'users.name as actor_name'])
                ->map(fn ($audit) => [
                    'id' => $audit->id, 'action' => $audit->action, 'resource' => $audit->resource,
                    'actor' => $audit->actor_name, 'createdAt' => $audit->created_at,
                ]) : [],
            'preferences' => ['inApp' => (bool) ($preferences?->in_app ?? true), 'email' => (bool) ($preferences?->email ?? false)],
            'notifications' => Notifications::recent($user->id),
            'features' => ['game' => \App\Domain\Game\GameRollout::enabledFor($user->institution_id) && ! $parent],
            'stats' => [
                ...Progress::summary($final), 'assigned' => $assignments->count(),
                'streak' => self::streak($final), 'studyMinutes' => null,
                'reviewCount' => $attempts->where('status', 'needs_review')->count(),
            ],
            'users' => $admin ? $access->tenantQuery('users')->orderBy('name')
                ->limit(200)->get(['id', 'name', 'email', 'role', 'status']) : [],
            'guardianLinks' => $admin ? DB::table('guardian_links')
                ->join('users as guardians', 'guardian_links.guardian_id', '=', 'guardians.id')
                ->join('users as learners', 'guardian_links.student_id', '=', 'learners.id')
                ->where('guardians.institution_id', $institution->id)->where('learners.institution_id', $institution->id)
                ->whereNull('guardian_links.revoked_at')->orderBy('guardians.name')->limit(200)
                ->get(['guardian_links.*', 'guardians.name as guardian_name', 'learners.name as student_name'])
                ->map(fn ($link) => [
                    'guardianId' => $link->guardian_id, 'guardianName' => $link->guardian_name,
                    'studentId' => $link->student_id, 'studentName' => $link->student_name,
                    'verifiedAt' => $link->verified_at, 'consentedAt' => $link->consented_at,
                ]) : [],
            // Students: their own subscription; parents: each child's (for renewal reminders and the lock screen).
            'subscription' => $student ? Subscriptions::brief($user) : null,
            'childSubscriptions' => $parent ? $access->children()->orderBy('users.name')->get()
                ->map(fn ($child) => Subscriptions::brief($child))->values() : [],
        ];
        if ($payload['subscription']['locked'] ?? false) {
            // An expired student gets no lesson content until the subscription is renewed.
            $payload['topics'] = [];
            $payload['assignments'] = [];
        }

        return $payload;
    }

    public static function textbook(object $textbook, bool $includePages = true): array
    {
        $query = DB::table('textbook_pages')->where('textbook_id', $textbook->id);
        $pages = $includePages ? $query->orderBy('page')->get() : collect();

        return [
            'id' => $textbook->id, 'title' => $textbook->title, 'edition' => $textbook->edition,
            'status' => $textbook->status, 'pageCount' => $includePages ? $pages->count() : $query->count(),
            'error' => $textbook->processing_error,
            'grade' => $textbook->grade, 'revision' => $textbook->revision,
            'topicId' => $textbook->topic_id, 'hasFile' => $textbook->object_key !== null,
            'pages' => $pages->map(fn ($page) => [
                'page' => $page->page, 'text' => $page->text, 'needsReview' => (bool) $page->needs_review,
            ]),
        ];
    }

    private static function streak(Collection $attempts): int
    {
        $dates = $attempts->pluck('submitted_at')->filter()->map(fn ($at) => substr($at, 0, 10))->unique();
        $day = today();
        if (! $dates->contains($day->toDateString())) {
            $day->subDay();
        }
        $streak = 0;
        while ($dates->contains($day->toDateString())) {
            $streak++;
            $day->subDay();
        }

        return $streak;
    }
}
