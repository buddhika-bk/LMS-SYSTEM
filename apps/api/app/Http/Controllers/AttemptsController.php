<?php

namespace App\Http\Controllers;

use App\Domain\Notifications;
use App\Domain\PrivateUploads;
use App\Domain\WorkspaceAccess;
use Brick\Math\BigRational;
use Brick\Math\Exception\MathException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rules\File;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;

class AttemptsController
{
    public function start(Request $request, int $id): array
    {
        $access = new WorkspaceAccess($request->user());
        $access->requireRole('student');

        return DB::transaction(function () use ($access, $id) {
            $assignment = $access->assignments()->lockForUpdate()->find($id) ?? abort(404);
            $lookup = DB::table('attempts')->where('assignment_id', $id)->where('student_id', $access->user->id);
            if ($existing = $lookup->first()) {
                return ['id' => $existing->id];
            }
            $this->checkDeadline($assignment);
            $snapshots = DB::table('assignment_questions')->where('assignment_id', $id)->pluck('snapshot');
            abort_if($snapshots->isEmpty(), 409, 'There are no questions in this assignment.');
            $total = $snapshots->sum(fn ($snapshot) => json_decode($snapshot, true)['marks']);
            DB::table('attempts')->insertOrIgnore([
                'assignment_id' => $id, 'student_id' => $access->user->id, 'status' => 'draft', 'total' => $total,
            ]);

            return ['id' => $lookup->value('id')];
        });
    }

    public function detail(Request $request, int $id): array
    {
        $access = new WorkspaceAccess($request->user());
        $access->requireRole('student', 'teacher');
        $attempt = $access->attempts()->find($id) ?? abort(404);

        return $this->present($attempt, $access->user->role);
    }

    public function submit(Request $request, int $id): array
    {
        $access = new WorkspaceAccess($request->user());
        $access->requireRole('student');
        $data = $request->validate([
            'responses' => 'required|array|min:1|max:50',
            'responses.*.questionId' => 'required|integer|distinct',
            'responses.*.answer' => 'nullable|string|max:1500',
        ]);
        $attempt = DB::transaction(function () use ($access, $id, $data) {
            $attempt = $access->attempts()->lockForUpdate()->find($id) ?? abort(404);
            if ($attempt->status !== 'draft') {
                return $attempt;
            }
            $assignment = DB::table('assignments')->find($attempt->assignment_id);
            $this->checkDeadline($assignment);
            $items = DB::table('assignment_questions')->where('assignment_id', $attempt->assignment_id)->get();
            $answers = collect($data['responses'])->keyBy('questionId');
            if ($answers->keys()->diff($items->pluck('id'))->isNotEmpty()) {
                throw ValidationException::withMessages(['responses' => ['An answer does not belong to this assignment.']]);
            }
            $uploads = DB::table('responses')->where('attempt_id', $id)->whereNotNull('object_key')->pluck('object_key', 'question_id');
            $requiresReview = false;
            $score = 0;
            foreach ($items as $item) {
                $snapshot = json_decode($item->snapshot, true);
                $answer = trim($answers->get($item->id)['answer'] ?? '');
                if ($answer === '' && ! $uploads->has($item->id)) {
                    throw ValidationException::withMessages(['responses' => ['සෑම ප්‍රශ්නයකටම පිළිතුරක් හෝ ඡායාරූපයක් එකතු කරන්න.']]);
                }
                $correct = $uploads->has($item->id) ? null : $this->evaluate($snapshot, $answer);
                $requiresReview = $requiresReview || $correct === null;
                $score += $correct ? $snapshot['marks'] : 0;
                DB::table('responses')->updateOrInsert(
                    ['attempt_id' => $id, 'question_id' => $item->id],
                    ['answer' => $answer, 'correct' => $correct, 'feedback' => $correct === null ?
                        'ගුරුවරයා ඔබේ පිළිතුර පරීක්ෂා කරයි.' : $snapshot['explanation']]
                );
            }
            DB::table('attempts')->where('id', $id)->update([
                'status' => $requiresReview ? 'needs_review' : 'completed',
                'score' => $requiresReview ? null : $score, 'submitted_at' => now(),
                'feedback' => $requiresReview ? 'ඔබේ පිළිතුරු ගුරුවරයාගේ පරීක්ෂාවට යවා ඇත.' :
                    'පිළිතුරු සමාලෝචනය කර නැවත පුහුණු වන්න.',
            ]);
            if ($requiresReview) {
                $this->notifyReview($assignment, $id);
            }

            return DB::table('attempts')->find($id);
        });

        return $this->present($attempt, 'student');
    }

    private function checkDeadline(object $assignment): void
    {
        abort_if($assignment->due_date && $assignment->due_date < now('Asia/Colombo')->toDateString(),
            409, 'මෙම අභ්‍යාසයේ භාරදීමේ දිනය අවසන් වී ඇත.');
    }

    private function evaluate(array $question, string $answer): ?bool
    {
        if ($question['type'] === 'choice') {
            return $answer === $question['answer'];
        }
        if ($question['type'] !== 'number') {
            return null;
        }
        $normalize = fn (string $value) => preg_replace('/\s+/u', '', strtr($value, ['−' => '-', '⁄' => '/', '÷' => '/']));
        $student = $normalize($answer);
        $expected = $normalize($question['answer']);
        $number = '/^[+-]?(?:\d+(?:\.\d+)?|\.\d+|\d+\/\d+)$/D';
        if (strlen($student) > 80 || strlen($expected) > 80 ||
            ! preg_match($number, $student) || ! preg_match($number, $expected)) {
            return null;
        }
        try {
            return BigRational::of($expected)->isEqualTo(BigRational::of($student));
        } catch (MathException) {
            return null;
        }
    }

    public function requestReview(Request $request, int $id): array
    {
        $access = new WorkspaceAccess($request->user());
        $access->requireRole('student');
        DB::transaction(function () use ($access, $id) {
            $attempt = $access->attempts()->lockForUpdate()->find($id) ?? abort(404);
            abort_unless(in_array($attempt->status, ['completed', 'needs_review'], true), 409);
            if ($attempt->status === 'completed') {
                DB::table('attempts')->where('id', $id)->update(['status' => 'needs_review', 'score' => null]);
                $access->audit('attempt.review_requested', 'attempt:'.$id);
                $this->notifyReview(DB::table('assignments')->find($attempt->assignment_id), $id);
            }
        });

        return $this->detail($request, $id);
    }

    public function review(Request $request, int $id): array
    {
        $access = new WorkspaceAccess($request->user());
        $access->requireRole('teacher');
        $data = $request->validate(['score' => 'required|numeric|decimal:0,2|min:0', 'feedback' => 'required|string|max:2500']);
        DB::transaction(function () use ($access, $id, $data) {
            $attempt = $access->attempts()->lockForUpdate()->find($id) ?? abort(404);
            abort_unless($attempt->status === 'needs_review', 409);
            if ($data['score'] > $attempt->total) {
                throw ValidationException::withMessages(['score' => ['The score cannot exceed the available marks.']]);
            }
            DB::table('attempts')->where('id', $id)->update([
                ...$data, 'status' => 'reviewed', 'reviewed_at' => now(), 'reviewed_by' => $access->user->id,
            ]);
            $access->audit('attempt.reviewed', 'attempt:'.$id);
            Notifications::send([$attempt->student_id], 'reviewed:'.$id, 'ඔබේ පිළිතුර සමාලෝචනය කළා',
                'ගුරුවරයාගේ ප්‍රතිචාරය ඔබේ පුහුණු පත්‍රයේ බලන්න.', '/practice/'.$id);
        });

        return $this->detail($request, $id);
    }

    private function notifyReview(object $assignment, int $attemptId): void
    {
        $teachers = Notifications::classUsers($assignment->class_id, $assignment->institution_id, 'teacher');
        Notifications::send($teachers, 'review:'.$attemptId, 'පිළිතුරක් සමාලෝචනයට',
            'පිළිතුරු සමාලෝචන පෝලිම පරීක්ෂා කරන්න.', '/reviews');
    }

    public function photo(Request $request, int $id): array
    {
        $access = new WorkspaceAccess($request->user());
        $access->requireRole('student');
        $data = $request->validate(['questionId' => 'required|integer', 'file' => ['required', File::types(['jpeg', 'png'])->max(5 * 1024)]]);
        $attempt = $access->attempts()->find($id) ?? abort(404);
        abort_unless($attempt->status === 'draft', 409);
        DB::table('assignment_questions')->where('assignment_id', $attempt->assignment_id)->find($data['questionId']) ?? abort(404);
        $file = $request->file('file');
        PrivateUploads::inspect($file, 'photo');
        $key = $file->store('answer-photos/'.$access->user->institution_id, config('learning.upload_disk'));
        abort_unless($key, 503);
        try {
            $previous = DB::transaction(function () use ($access, $data, $file, $id, $key) {
                $attempt = $access->attempts()->lockForUpdate()->find($id) ?? abort(404);
                abort_unless($attempt->status === 'draft', 409);
                $this->checkDeadline(DB::table('assignments')->find($attempt->assignment_id));
                $selector = ['attempt_id' => $id, 'question_id' => $data['questionId']];
                $previous = DB::table('responses')->where($selector)->value('object_key');
                DB::table('responses')->updateOrInsert($selector, ['object_key' => $key, 'file_mime' => $file->getMimeType()]);

                return $previous;
            });
        } catch (\Throwable $error) {
            PrivateUploads::disk()->delete($key);
            throw $error;
        }
        if ($previous) {
            PrivateUploads::disk()->delete($previous);
        }

        return $this->detail($request, $id);
    }

    public function attachment(Request $request, int $id, int $question): Response
    {
        $access = new WorkspaceAccess($request->user());
        $access->requireRole('student', 'teacher');
        $attempt = $access->attempts()->find($id) ?? abort(404);
        $item = DB::table('responses')->where('attempt_id', $attempt->id)->where('question_id', $question)
            ->whereNotNull('object_key')->first() ?? abort(404);
        $extension = $item->file_mime === 'image/png' ? 'png' : 'jpg';

        return PrivateUploads::disk()->response($item->object_key, 'answer.'.$extension,
            ['Content-Type' => $item->file_mime, 'X-Content-Type-Options' => 'nosniff']);
    }

    private function present(object $attempt, string $role): array
    {
        $assignment = DB::table('assignments')->find($attempt->assignment_id);
        $items = DB::table('assignment_questions')->where('assignment_id', $assignment->id)->orderBy('id')->get();
        $responses = DB::table('responses')->where('attempt_id', $attempt->id)->get()->keyBy('question_id');

        return [
            'id' => $attempt->id, 'title' => $assignment->title, 'status' => $attempt->status,
            'score' => $attempt->score === null ? null : (float) $attempt->score,
            'total' => $attempt->total, 'feedback' => $attempt->feedback,
            'questions' => $items->map(function ($item) use ($attempt, $responses, $role) {
                $snapshot = json_decode($item->snapshot, true);
                $response = $responses->get($item->id);

                return [
                    'id' => $item->id,
                    ...array_intersect_key($snapshot, array_flip(['prompt', 'type', 'options', 'marks'])),
                    'response' => $response?->answer, 'correct' => $response?->correct === null ? null : (bool) $response->correct,
                    'feedback' => $response?->feedback,
                    'expectedAnswer' => $role === 'teacher' ? $snapshot['answer'] : null,
                    'attachment' => $response?->object_key ? "/api/v1/attempts/$attempt->id/photo/$item->id" : null,
                ];
            }),
        ];
    }
}
