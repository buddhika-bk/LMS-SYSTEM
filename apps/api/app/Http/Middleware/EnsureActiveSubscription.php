<?php

namespace App\Http\Middleware;

use App\Domain\Subscriptions;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Locks learning for a student whose subscription (trial or paid) has expired: lessons, practice, tutes, the maths
 * tutor, assignments and Game Mode answer 402 with code "subscription_expired" until a payment is approved.
 *
 * Still open, so the family can renew and keep in touch: signing in and out, the profile, the workspace summary
 * (the app needs it to show the lock screen), subscription and payments, notifications, preferences and messages.
 * Teachers, parents and administrators are never locked. Set SUBSCRIPTION_LOCK=false to turn the lock off.
 */
class EnsureActiveSubscription
{
    private const OPEN = [
        'api/v1/auth', 'api/v1/me', 'api/v1/workspace', 'api/v1/subscription', 'api/v1/notifications',
        'api/v1/preferences', 'api/v1/messages',
    ];

    public function handle(Request $request, Closure $next): Response
    {
        if (! config('learning.subscription_lock') || ! $request->is('api/v1/*')) {
            return $next($request);
        }
        $path = $request->path();
        foreach (self::OPEN as $open) {
            if ($path === $open || str_starts_with($path, $open.'/')) {
                return $next($request);
            }
        }
        $user = $request->user();
        if ($user && $user->role === 'student' && $user->status === 'active' && Subscriptions::isLocked($user)) {
            return response()->json([
                'message' => 'Your subscription has expired. Renew it from My profile → Subscription to keep learning.',
                'code' => 'subscription_expired',
            ], 402, ['Cache-Control' => 'no-store']);
        }

        return $next($request);
    }
}
