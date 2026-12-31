<?php

use App\Http\Middleware\AdminIdleTimeout;
use App\Http\Middleware\EnsureActiveClient;
use App\Http\Middleware\EnsureAdmin;
use App\Http\Middleware\EnsureClientPermission;
use App\Http\Middleware\SecurityHeaders;
use App\Http\Middleware\StaffAccess;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->alias(['admin' => EnsureAdmin::class, 'client.active' => EnsureActiveClient::class, 'client.can' => EnsureClientPermission::class, 'admin.idle' => AdminIdleTimeout::class, 'staff' => StaffAccess::class]);
        $middleware->append(SecurityHeaders::class);
        $middleware->redirectGuestsTo('/login');
        // Gateways and mail apps (one-click unsubscribe) post here from their own servers and carry no CSRF token; mobile endpoints authenticate via device token.
        $middleware->validateCsrfTokens(except: ['pay/*', 'greetings/unsubscribe/*', 'api/mobile/session', 'api/mobile/device-token', 'api/mobile/notifications']);
        // A password or token is kept exactly as typed; spaces can be part of it.
        $middleware->trimStrings(except: ['credentials', 'api_key']);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(fn ($request) => $request->is('api/*'));
    })->create();
