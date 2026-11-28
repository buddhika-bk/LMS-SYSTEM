<?php

namespace App\Domain;

use Illuminate\Database\Query\Builder;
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

    public static function report(object $student, int $institutionId): array
    {
        $class = DB::table('classes')->where('institution_id', $institutionId)
            ->whereIn('id', DB::table('class_members')->where('user_id', $student->id)->select('class_id'))->first();
        $attempts = self::finalAttempts($student->id, $institutionId)
            ->get(['assignments.topic_id', 'attempts.score', 'attempts.total']);
        $byTopic = $attempts->groupBy('topic_id');
        $topics = DB::table('topics')->where('institution_id', $institutionId)
            ->where('grade', $class?->grade ?? 6)->where('approved', true)->orderBy('id')->get(['id', 'title']);

        return [
            'id' => $student->id,
            'name' => $student->name,
            'grade' => $class?->grade ?? 6,
            ...self::summary($attempts),
            'topics' => $topics->map(fn ($topic) => [
                'id' => $topic->id,
                'title' => $topic->title,
                'mastery' => self::summary($byTopic->get($topic->id, collect()))['mastery'],
            ])->values(),
        ];
    }
}
