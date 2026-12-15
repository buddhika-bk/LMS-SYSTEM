<?php

use App\Http\Middleware\RequestMetadata;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware) {
        $middleware->append(RequestMetadata::class);
        // After the session starts, so the signed-in student is known (app/Http/Middleware/EnsureActiveSubscription.php).
        $middleware->web(append: [\App\Http\Middleware\EnsureActiveSubscription::class]);
        $middleware->redirectGuestsTo(fn (Request $request) => $request->is('api/*') ? null : '/');
    })
    ->withExceptions(function (Exceptions $exceptions) {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson()
        );
        $exceptions->respond(function (Response $response, Throwable $error, Request $request) {
            if ($request->is('api/*')) {
                $response->headers->set('X-Request-ID', $request->attributes->get('requestId', 'unknown'));
                $response->headers->set('Cache-Control', 'no-store');
            }

            return $response;
        });
    })->create();
