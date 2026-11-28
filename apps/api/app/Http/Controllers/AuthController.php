<?php

namespace App\Http\Controllers;

use App\Domain\WorkspaceAccess;
use App\Models\User;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class AuthController
{
    public function csrf(Request $request): array
    {
        return ['csrfToken' => $request->session()->token()];
    }

    public function login(Request $request): array
    {
        $credentials = $request->validate([
            'email' => 'required|email|max:255',
            'password' => 'required|string|max:128',
        ]);
        $credentials['email'] = Str::lower($credentials['email']);
        $credentials['status'] = 'active';
        if (! Auth::attempt($credentials)) {
            throw ValidationException::withMessages(['email' => ['විද්‍යුත් තැපෑල හෝ මුරපදය පරීක්ෂා කරන්න.']]);
        }
        /** @var User $user */
        $user = $request->user();
        $request->session()->regenerate();
        $access = new WorkspaceAccess($user);
        $access->audit('auth.login', 'user:'.$user->id);

        return ['user' => self::profile($user), 'csrfToken' => $request->session()->token()];
    }

    public function logout(Request $request): array
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return ['csrfToken' => $request->session()->token()];
    }

    public function me(Request $request): array
    {
        return self::profile((new WorkspaceAccess($request->user()))->user);
    }

    public static function profile(User $user): array
    {
        return [
            ...$user->only(['id', 'name', 'email', 'role', 'locale']),
            'theme' => $user->theme ?? 'light',
            'bio' => $user->bio ?? '',
            'avatarUrl' => $user->avatar_key ? '/api/v1/me/photo?v='.substr(hash('sha256', $user->avatar_key), 0, 16) : null,
        ];
    }

    public function forgot(Request $request): array
    {
        $email = Str::lower($request->validate(['email' => 'required|email|max:255'])['email']);
        if (config('mail.default') !== 'log') {
            ResetPassword::createUrlUsing(fn (User $user, string $token) => rtrim(config('app.url'), '/').'/reset-password?'.http_build_query([
                'token' => $token, 'email' => $user->email,
            ]));
            Password::sendResetLink(['email' => $email, 'status' => 'active']);
        }

        return ['message' => 'If the account exists, a reset link will be sent.'];
    }

    public function reset(Request $request): array
    {
        $data = $request->validate([
            'email' => 'required|email|max:255',
            'password' => 'required|string|min:12|max:64|confirmed',
            'token' => 'required|string',
        ]);
        $data['email'] = Str::lower($data['email']);
        $data['status'] = 'active';
        $result = Password::reset($data, function (User $user, string $password) {
            $user->forceFill(['password' => $password, 'remember_token' => Str::random(60)])->save();
            if (config('session.driver') === 'database') {
                DB::table('sessions')->where('user_id', $user->id)->delete();
            }
            event(new PasswordReset($user));
        });
        if ($result !== Password::PASSWORD_RESET) {
            throw ValidationException::withMessages(['token' => ['The reset link is invalid or expired.']]);
        }

        return ['message' => 'Password updated.'];
    }
}
