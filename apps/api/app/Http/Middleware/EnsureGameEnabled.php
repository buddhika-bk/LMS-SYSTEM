<?php

namespace App\Http\Middleware;

use App\Domain\Game\GameRollout;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureGameEnabled
{
    public function handle(Request $request, Closure $next): Response
    {
        abort_unless(GameRollout::enabledFor($request->user()?->institution_id), 404);

        return $next($request);
    }
}
