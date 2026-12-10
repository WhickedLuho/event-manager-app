<?php

use App\Exceptions\ApiException;
use App\Exceptions\ApiExceptionRenderer;
use App\Http\Middleware\AuthenticateApi;
use App\Http\Middleware\EnsureAgent;
use App\Http\Middleware\EnsurePasswordChanged;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
    )
    // POST /api/broadcasting/auth with the same JWT auth as the API (no session, no CSRF).
    ->withBroadcasting(__DIR__.'/../routes/channels.php', [
        'prefix' => 'api',
        'middleware' => ['auth.api', 'throttle:api', 'password.changed'],
    ])
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->alias([
            'auth.api' => AuthenticateApi::class,
            'password.changed' => EnsurePasswordChanged::class,
            'agent' => EnsureAgent::class,
        ]);

        // WebRTC setup messages are relayed unchanged: a trimmed SDP (no final CRLF) is rejected by browsers.
        $isCallSignal = fn (Request $request) => $request->is('api/helpdesk/conversations/*/call/signal');
        $middleware->trimStrings(except: [$isCallSignal]);
        $middleware->convertEmptyStringsToNull(except: [$isCallSignal]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // Expected API errors (e.g. PASSWORD_CHANGE_REQUIRED) are not application faults.
        $exceptions->dontReport(ApiException::class);

        $exceptions->render(function (Throwable $e, Request $request) {
            if ($request->is('api', 'api/*')) {
                return app(ApiExceptionRenderer::class)->render($e);
            }
        });
    })->create();
