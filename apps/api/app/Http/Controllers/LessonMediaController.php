<?php

namespace App\Http\Controllers;

use App\Domain\Grades;
use App\Domain\Notifications;
use App\Domain\PrivateUploads;
use App\Domain\WorkspaceAccess;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rules\File;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;

/** Lesson videos (YouTube links or uploaded files) and online class links, shown to students of that grade or class. */
class LessonMediaController
{
    public function videos(Request $request): array
    {
        $access = new WorkspaceAccess($request->user());
        $access->requireRole('teacher', 'student');
        $data = $request->validate(['topicId' => 'nullable|integer|min:1']);
        $rows = $access->lessonVideos()->join('topics', 'topics.id', '=', 'lesson_videos.topic_id')
            ->when($data['topicId'] ?? null, fn ($query, $topic) => $query->where('lesson_videos.topic_id', $topic))
            ->orderByDesc('lesson_videos.id')->limit(500)
            ->get(['lesson_videos.*', 'topics.title as topic_title', 'topics.title_en as topic_title_en']);

        return ['videos' => $rows->map(self::video(...)), 'maxMegabytes' => self::videoLimit()];
    }

    public function storeVideo(Request $request): array
    {
        $access = new WorkspaceAccess($request->user());
        $access->requireRole('teacher');
        $data = $request->validate([
            'grade' => 'required|'.Grades::rule(), 'topicId' => 'required|integer|min:1',
            'title' => 'required|string|max:180', 'description' => 'nullable|string|max:1500',
            'youtubeUrl' => 'required_without:file|nullable|string|max:500',
            'file' => ['nullable', File::types(['mp4', 'm4v', 'webm'])->max(self::videoLimit() * 1024)],
        ]);
        abort_unless($access->classes()->where('grade', $data['grade'])->exists(), 404);
        $topic = $access->topics()->where('grade', $data['grade'])->find($data['topicId']) ?? abort(404);
        $values = ['youtube_id' => null, 'object_key' => null, 'file_mime' => null, 'file_size' => null];
        if ($file = $request->file('file')) {
            PrivateUploads::inspect($file, 'video');
            $key = $file->store('lesson-videos/'.$access->user->institution_id, config('learning.upload_disk'));
            abort_unless($key, 503);
            $values = [...$values, 'object_key' => $key, 'file_size' => $file->getSize(),
                'file_mime' => $file->getMimeType() === 'video/webm' ? 'video/webm' : 'video/mp4'];
        } else {
            $values['youtube_id'] = self::youtubeId($data['youtubeUrl'])
                ?? throw ValidationException::withMessages(['youtubeUrl' => ['Paste the link of one YouTube video.']]);
        }
        try {
            $id = DB::transaction(function () use ($access, $data, $topic, $values) {
                $id = DB::table('lesson_videos')->insertGetId([
                    'institution_id' => $access->user->institution_id, 'grade' => $data['grade'], 'topic_id' => $topic->id,
                    'author_id' => $access->user->id, 'title' => $data['title'], 'description' => $data['description'] ?? null,
                    'created_at' => now(), ...$values,
                ]);
                $access->audit('lesson_video.published', 'lesson_video:'.$id);
                Notifications::send($access->gradeStudents((int) $data['grade'])->pluck('users.id')->all(), "lesson_video:$id",
                    'නව පාඩම් වීඩියෝවක් · New lesson video', $data['title'], "/topics/$topic->id?tab=videos");

                return $id;
            });
        } catch (\Throwable $error) {
            if ($values['object_key']) {
                PrivateUploads::disk()->delete($values['object_key']);
            }
            throw $error;
        }

        return ['id' => $id];
    }

    public function deleteVideo(Request $request, int $id): array
    {
        $access = new WorkspaceAccess($request->user());
        $access->requireRole('teacher');
        $video = $access->lessonVideos()->find($id) ?? abort(404);
        DB::transaction(function () use ($access, $id) {
            DB::table('lesson_videos')->where('id', $id)->delete();
            DB::table('notifications')->where('event_key', "lesson_video:$id")->delete();
            $access->audit('lesson_video.deleted', 'lesson_video:'.$id);
        });
        if ($video->object_key) {
            PrivateUploads::disk()->delete($video->object_key);
        }

        return ['deleted' => $id];
    }

    public function videoFile(Request $request, int $id): Response
    {
        $access = new WorkspaceAccess($request->user());
        $access->requireRole('teacher', 'student');
        $video = $access->lessonVideos()->find($id) ?? abort(404);
        $disk = PrivateUploads::disk();
        abort_unless($video->object_key && $disk->exists($video->object_key), 404);
        $headers = ['Content-Type' => $video->file_mime, 'X-Content-Type-Options' => 'nosniff'];
        if (config('filesystems.disks.'.config('learning.upload_disk').'.driver') === 'local') {
            // Answers byte ranges, which phones need to play a video and everyone needs to skip within it.
            return response()->file($disk->path($video->object_key), $headers)->setPrivate();
        }

        return $disk->response($video->object_key, null, $headers);
    }

    /* ---------------------------------------------------------------- online classes */

    public function onlineClasses(Request $request): array
    {
        $access = new WorkspaceAccess($request->user());
        $access->requireRole('teacher', 'student');
        // Students see classes that have not finished (up to four hours after the end); teachers also see past ones.
        $rows = $access->onlineClasses()->leftJoin('classes', 'classes.id', '=', 'online_classes.class_id')
            ->leftJoin('topics', 'topics.id', '=', 'online_classes.topic_id')
            ->where('online_classes.starts_at', '>=', $access->user->role === 'student' ? now()->subHours(14) : now()->subDays(60))
            ->orderBy('online_classes.starts_at')->limit(300)
            ->get(['online_classes.*', 'classes.name as class_name', 'topics.title as topic_title', 'topics.title_en as topic_title_en'])
            ->map(function ($row) {
                $start = Carbon::parse($row->starts_at, 'UTC');
                $end = $start->copy()->addMinutes((int) $row->minutes);

                return [
                    'id' => $row->id, 'grade' => (int) $row->grade, 'classId' => $row->class_id, 'className' => $row->class_name,
                    'topicId' => $row->topic_id, 'topicTitle' => $row->topic_title, 'topicTitleEn' => $row->topic_title_en,
                    'title' => $row->title, 'note' => $row->note, 'url' => $row->url, 'minutes' => (int) $row->minutes,
                    'startsAt' => $start->toIso8601String(), 'endsAt' => $end->toIso8601String(),
                    'status' => $end->isPast() ? 'ended' : ($start->copy()->subMinutes(15)->isPast() ? 'live' : 'upcoming'),
                ];
            });

        return ['classes' => ($access->user->role === 'student' ? $rows->where('status', '!=', 'ended') : $rows)->values()];
    }

    public function storeOnlineClass(Request $request): array
    {
        $access = new WorkspaceAccess($request->user());
        $access->requireRole('teacher');
        $data = $request->validate([
            'grade' => 'required|'.Grades::rule(), 'classId' => 'nullable|integer|min:1', 'topicId' => 'nullable|integer|min:1',
            'title' => 'required|string|max:180', 'note' => 'nullable|string|max:1500', 'url' => 'required|url:https|max:500',
            'startsAt' => 'required|date_format:Y-m-d\TH:i', 'minutes' => 'required|integer|between:10,600',
        ]);
        $classes = $access->classes()->where('grade', $data['grade']);
        abort_unless((clone $classes)->exists(), 404);
        $class = ($data['classId'] ?? null) ? ((clone $classes)->find($data['classId']) ?? abort(404)) : null;
        $topic = ($data['topicId'] ?? null) ? ($access->topics()->where('grade', $data['grade'])->find($data['topicId']) ?? abort(404)) : null;
        $start = Carbon::createFromFormat('Y-m-d\TH:i', $data['startsAt'], 'Asia/Colombo');
        if ($start->copy()->addMinutes((int) $data['minutes'])->isPast()) {
            throw ValidationException::withMessages(['startsAt' => ['Choose a time that has not passed.']]);
        }
        $id = DB::transaction(function () use ($access, $data, $class, $topic, $start) {
            $id = DB::table('online_classes')->insertGetId([
                'institution_id' => $access->user->institution_id, 'grade' => $data['grade'], 'class_id' => $class?->id,
                'topic_id' => $topic?->id, 'author_id' => $access->user->id, 'title' => $data['title'], 'note' => $data['note'] ?? null,
                'url' => $data['url'], 'starts_at' => $start->copy()->utc(), 'minutes' => $data['minutes'], 'created_at' => now(),
            ]);
            $access->audit('online_class.created', 'online_class:'.$id);
            $students = $class ? DB::table('class_members')->join('users', 'users.id', '=', 'class_members.user_id')
                ->where('class_id', $class->id)->where('users.role', 'student')->pluck('users.id')->all()
                : $access->gradeStudents((int) $data['grade'])->pluck('users.id')->all();
            Notifications::send($students, "online_class:$id", 'නව මාර්ගගත පන්තියක් · New online class',
                $data['title'].' · '.$start->format('Y-m-d H:i'), '/online-classes');

            return $id;
        });

        return ['id' => $id];
    }

    public function deleteOnlineClass(Request $request, int $id): array
    {
        $access = new WorkspaceAccess($request->user());
        $access->requireRole('teacher');
        $access->onlineClasses()->find($id) ?? abort(404);
        DB::transaction(function () use ($access, $id) {
            DB::table('online_classes')->where('id', $id)->delete();
            DB::table('notifications')->where('event_key', "online_class:$id")->delete();
            $access->audit('online_class.deleted', 'online_class:'.$id);
        });

        return ['deleted' => $id];
    }

    /** The video id of a youtube.com or youtu.be link (watch, share, shorts, live or embed), or null. */
    public static function youtubeId(?string $link): ?string
    {
        $parts = parse_url(trim((string) $link));
        $host = preg_replace('/^(www|m|music)\./', '', strtolower($parts['host'] ?? ''));
        $path = trim($parts['path'] ?? '', '/');
        parse_str($parts['query'] ?? '', $query);
        $id = match (true) {
            $host === 'youtu.be' => explode('/', $path)[0],
            ! in_array($host, ['youtube.com', 'youtube-nocookie.com'], true) => '',
            $path === 'watch' => is_string($query['v'] ?? null) ? $query['v'] : '',
            default => preg_match('~^(?:shorts|live|embed)/([^/]+)~', $path, $match) ? $match[1] : '',
        };

        return preg_match('/^[\w-]{11}$/', $id) ? $id : null;
    }

    /** Largest video file in MB: our own limit, or the server's upload limit when that is lower. */
    public static function videoLimit(): int
    {
        $server = collect(['upload_max_filesize', 'post_max_size'])->map(fn ($name) => ini_parse_quantity((string) ini_get($name)))->filter(fn ($bytes) => $bytes > 0)->min();

        return max(1, min((int) config('learning.video_max_mb'), $server ? intdiv($server, 1024 * 1024) : PHP_INT_MAX));
    }

    private static function video(object $row): array
    {
        return [
            'id' => $row->id, 'grade' => (int) $row->grade, 'topicId' => $row->topic_id, 'topicTitle' => $row->topic_title,
            'topicTitleEn' => $row->topic_title_en, 'title' => $row->title, 'description' => $row->description,
            'youtubeId' => $row->youtube_id, 'fileUrl' => $row->object_key ? "/api/v1/lesson-videos/$row->id/file" : null,
            'createdAt' => $row->created_at,
        ];
    }
}
