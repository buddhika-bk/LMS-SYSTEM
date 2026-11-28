<?php

namespace App\Http\Controllers;

use App\Domain\PrivateUploads;
use App\Domain\WorkspaceAccess;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rules\File;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

class ProfileController
{
    public function update(Request $request): array
    {
        $access = new WorkspaceAccess($request->user());
        $fields = $request->validate([
            'name' => 'sometimes|required|string|max:120',
            'bio' => 'sometimes|nullable|string|max:350',
            'locale' => 'sometimes|required|in:si,en',
            'theme' => 'sometimes|required|in:light,dark',
        ]);
        $user = $access->user;
        $user->forceFill($fields);
        if ($user->isDirty()) {
            DB::transaction(function () use ($user, $access) {
                $detailsChanged = $user->isDirty(['name', 'bio']);
                $user->save();
                if ($detailsChanged) {
                    $access->audit('profile.updated', 'user:'.$user->id);
                }
            });
        }

        return AuthController::profile($user->refresh());
    }

    public function showPhoto(Request $request): StreamedResponse
    {
        $user = (new WorkspaceAccess($request->user()))->user;
        abort_unless($user->avatar_key && PrivateUploads::disk()->exists($user->avatar_key), 404);

        return PrivateUploads::disk()->response($user->avatar_key, 'profile-photo', [
            'Content-Type' => $user->avatar_mime,
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function uploadPhoto(Request $request): array
    {
        $access = new WorkspaceAccess($request->user());
        $request->validate(['file' => ['required', File::types(['jpeg', 'png'])->max(2 * 1024)]]);
        $file = $request->file('file');
        PrivateUploads::inspect($file, 'photo');
        $mime = $file->getMimeType();
        $disk = config('learning.upload_disk');
        $key = $file->store('profile-photos/'.$access->user->institution_id, ['disk' => $disk, 'visibility' => 'private']);
        abort_unless($key, 503);

        try {
            [$user, $previous] = $this->replacePhoto($access, $key, $mime);
        } catch (Throwable $error) {
            PrivateUploads::disk()->delete($key);

            throw $error;
        }
        if ($previous && $previous !== $key) {
            PrivateUploads::disk()->delete($previous);
        }

        return AuthController::profile($user);
    }

    public function removePhoto(Request $request): array
    {
        [$user, $previous] = $this->replacePhoto(new WorkspaceAccess($request->user()), null, null);
        if ($previous) {
            PrivateUploads::disk()->delete($previous);
        }

        return AuthController::profile($user);
    }

    private function replacePhoto(WorkspaceAccess $access, ?string $key, ?string $mime): array
    {
        return DB::transaction(function () use ($access, $key, $mime) {
            $user = User::whereKey($access->user->id)->lockForUpdate()->firstOrFail();
            $previous = $user->avatar_key;
            if ($previous !== $key) {
                $user->forceFill(['avatar_key' => $key, 'avatar_mime' => $mime])->save();
                $access->audit($key ? 'profile.photo_uploaded' : 'profile.photo_removed', 'user:'.$user->id);
            }

            return [$user, $previous];
        });
    }
}
