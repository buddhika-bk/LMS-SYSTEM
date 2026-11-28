<?php

namespace App\Domain;

use Illuminate\Support\Facades\DB;

class Notifications
{
    public static function classUsers(int $classId, int $institutionId, string $role): array
    {
        return DB::table('class_members')->join('users', 'class_members.user_id', '=', 'users.id')
            ->where('class_members.class_id', $classId)->where('users.institution_id', $institutionId)
            ->where('users.role', $role)->where('users.status', 'active')->pluck('users.id')->all();
    }

    public static function send(array $recipientIds, string $event, string $title, string $message, string $path): void
    {
        if (! $recipientIds) {
            return;
        }
        $recipients = DB::table('users')->whereIn('users.id', $recipientIds)->where('users.status', 'active')
            ->leftJoin('notification_preferences', 'users.id', '=', 'notification_preferences.user_id')
            ->where(fn ($query) => $query->whereNull('notification_preferences.user_id')->orWhere('notification_preferences.in_app', true))
            ->pluck('users.id');

        foreach ($recipients->chunk(100) as $ids) {
            DB::table('notifications')->insertOrIgnore($ids->map(fn ($id) => [
                'recipient_id' => $id, 'event_key' => $event, 'title' => $title, 'message' => $message,
                'path' => $path, 'created_at' => now(),
            ])->values()->all());
        }
    }

    public static function recent(int $recipientId): array
    {
        return DB::table('notifications')->where('recipient_id', $recipientId)->orderByDesc('created_at')
            ->orderByDesc('id')->limit(20)->get()->map(fn ($item) => [
                'id' => $item->id, 'title' => $item->title, 'message' => $item->message, 'path' => $item->path,
                'createdAt' => $item->created_at, 'readAt' => $item->read_at,
            ])->all();
    }
}
