<?php

namespace App\Http\Controllers;

use App\Domain\Notifications;
use App\Domain\PrivateUploads;
use App\Domain\WorkspaceAccess;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rules\File;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;

class DirectMessagesController
{
    private const PAGE_SIZE = 40;

    public function contacts(Request $request): array
    {
        $access = $this->access($request);
        $data = $request->validate(['q' => 'nullable|string|max:120']);
        $contactQuery = $this->eligibleContacts($access)->select(['users.id', 'users.name']);
        if (! empty($data['q'])) {
            $contactQuery->where('users.name', 'like', '%'.$data['q'].'%');
        }
        $unread = $access->tenantQuery('direct_messages')->selectRaw('count(*)')
            ->where('recipient_id', $access->user->id)->whereColumn('sender_id', 'users.id')->whereNull('read_at');
        $lastActivity = $access->tenantQuery('direct_messages')->select('created_at')
            ->where(function (Builder $pair) use ($access) {
                $pair->where(fn (Builder $outgoing) => $outgoing
                    ->where('sender_id', $access->user->id)->whereColumn('recipient_id', 'users.id'))
                    ->orWhere(fn (Builder $incoming) => $incoming
                        ->where('recipient_id', $access->user->id)->whereColumn('sender_id', 'users.id'));
            })->orderByDesc('id')->limit(1);
        $contacts = $contactQuery->selectSub($unread, 'unread_count')->selectSub($lastActivity, 'last_activity')
            ->orderByDesc('last_activity')->orderBy('users.name')->limit(100)->get();

        return ['contacts' => $contacts->map(fn ($contact) => [
            'id' => $contact->id,
            'name' => $contact->name,
            'unreadCount' => (int) $contact->unread_count,
            'lastActivity' => $contact->last_activity ? $this->formatDate($contact->last_activity) : null,
        ])];
    }

    public function thread(Request $request, int $contact): array
    {
        $access = $this->access($request);
        $person = $this->contact($access, $contact);
        $data = $request->validate([
            'before' => 'nullable|integer|min:1|prohibits:after',
            'after' => 'nullable|integer|min:1',
        ]);
        $after = $data['after'] ?? null;
        $conversation = $this->conversation($access, $contact);
        $rows = $conversation->when($data['before'] ?? null, fn (Builder $query, $before) => $query->where('id', '<', $before))
            ->when($after, fn (Builder $query, $id) => $query->where('id', '>', $id))
            ->orderBy('id', $after ? 'asc' : 'desc')->limit(self::PAGE_SIZE + 1)->get();
        $page = $rows->take(self::PAGE_SIZE);
        if (! $after) {
            $page = $page->reverse()->values();
        }

        return [
            'contact' => ['id' => $person->id, 'name' => $person->name],
            'messages' => $page->map(fn ($message) => $this->present($message)),
            'nextBefore' => ! $after && $rows->count() > self::PAGE_SIZE ? $page->first()->id : null,
        ];
    }

    public function send(Request $request, int $contact): JsonResponse
    {
        $access = $this->access($request);
        $person = $this->contact($access, $contact);
        $data = $request->validate([
            'body' => 'nullable|string|max:2000|required_without:file',
            'file' => ['nullable', 'required_without:body', File::types(['pdf', 'jpeg', 'png', 'txt'])->max(8 * 1024)],
        ]);
        $file = $request->file('file');
        $attachment = $file ? $this->storeAttachment($file, $access->user->institution_id) : [];

        try {
            $message = DB::transaction(function () use ($access, $contact, $person, $data, $attachment) {
                $id = DB::table('direct_messages')->insertGetId([
                    'institution_id' => $access->user->institution_id,
                    'sender_id' => $access->user->id,
                    'recipient_id' => $contact,
                    'body' => $data['body'] ?? null,
                    'created_at' => now(),
                    ...$attachment,
                ]);
                $english = $person->locale === 'en';
                Notifications::send([$contact], 'direct-message:'.$id,
                    $english ? 'New message' : 'නව පණිවිඩයක්',
                    $english ? 'You received a direct message.' : 'ඔබට පෞද්ගලික පණිවිඩයක් ලැබී ඇත.',
                    '/messages?contact='.$access->user->id);

                return DB::table('direct_messages')->find($id);
            });
        } catch (\Throwable $error) {
            if ($attachment) {
                PrivateUploads::disk()->delete($attachment['object_key']);
            }
            throw $error;
        }

        return response()->json($this->present($message), 201);
    }

    public function read(Request $request, int $contact): array
    {
        $access = $this->access($request);
        $this->contact($access, $contact);
        $data = $request->validate(['through' => 'required|integer|min:1']);
        $unread = $access->tenantQuery('direct_messages')
            ->where('sender_id', $contact)->where('recipient_id', $access->user->id)
            ->where('id', '<=', $data['through'])->whereNull('read_at');
        $unread->update(['read_at' => now()]);

        return ['success' => true];
    }

    public function attachment(Request $request, int $message): Response
    {
        $access = $this->access($request);
        $user = $access->user->id;
        $item = $access->tenantQuery('direct_messages')
            ->where(fn (Builder $pair) => $pair->where('sender_id', $user)->orWhere('recipient_id', $user))
            ->whereNotNull('object_key')->find($message) ?? abort(404);
        $this->contact($access, (int) ((int) $item->sender_id === $user ? $item->recipient_id : $item->sender_id));
        $disk = PrivateUploads::disk();
        abort_unless($disk->exists($item->object_key), 404);

        return $disk->download($item->object_key, $item->file_name, [
            'Content-Type' => $item->file_mime,
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    private function access(Request $request): WorkspaceAccess
    {
        $access = new WorkspaceAccess($request->user());
        $access->requireRole('student', 'teacher');

        return $access;
    }

    private function eligibleContacts(WorkspaceAccess $access): Builder
    {
        $role = $access->user->role === 'student' ? 'teacher' : 'student';

        return $access->tenantQuery('users')->where('users.role', $role)->where('users.status', 'active')
            ->whereIn('users.id', DB::table('class_members')
                ->whereIn('class_id', $access->classes()->select('classes.id'))->select('user_id'));
    }

    private function contact(WorkspaceAccess $access, int $id): object
    {
        return $this->eligibleContacts($access)->find($id, ['users.id', 'users.name', 'users.locale']) ?? abort(404);
    }

    private function conversation(WorkspaceAccess $access, int $contact): Builder
    {
        $user = $access->user->id;

        return $access->tenantQuery('direct_messages')->where(fn (Builder $pair) => $pair
            ->where(fn (Builder $outgoing) => $outgoing->where('sender_id', $user)->where('recipient_id', $contact))
            ->orWhere(fn (Builder $incoming) => $incoming->where('recipient_id', $user)->where('sender_id', $contact)));
    }

    private function storeAttachment(UploadedFile $file, int $institution): array
    {
        $mime = $file->getMimeType();
        [$kind, $extension] = match ($mime) {
            'application/pdf' => ['pdf', 'pdf'],
            'image/jpeg' => ['photo', 'jpg'],
            'image/png' => ['photo', 'png'],
            'text/plain' => ['text', 'txt'],
            default => throw ValidationException::withMessages(['file' => ['Choose a PDF, JPEG, PNG, or text file.']]),
        };
        PrivateUploads::inspect($file, $kind);
        $original = pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME);
        $name = trim(str_replace(['/', '\\'], '_', preg_replace('/[[:cntrl:]]/u', '', $original) ?? ''), ' .');
        $key = $file->store('message-attachments/'.$institution, config('learning.upload_disk'));
        abort_unless($key, 503, 'Attachment storage is temporarily unavailable.');

        return [
            'object_key' => $key,
            'file_name' => mb_substr($name ?: 'attachment', 0, 150).'.'.$extension,
            'file_mime' => $mime,
            'file_size' => $file->getSize(),
        ];
    }

    private function present(object $message): array
    {
        return [
            'id' => $message->id,
            'senderId' => $message->sender_id,
            'body' => $message->body,
            'createdAt' => $this->formatDate($message->created_at),
            'readAt' => $message->read_at ? $this->formatDate($message->read_at) : null,
            'attachment' => $message->object_key ? [
                'url' => '/api/v1/messages/'.$message->id.'/attachment',
                'name' => $message->file_name,
                'size' => (int) $message->file_size,
            ] : null,
        ];
    }

    private function formatDate(string $date): string
    {
        return Carbon::parse($date, 'UTC')->toIso8601String();
    }
}
