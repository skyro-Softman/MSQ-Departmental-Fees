<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware) {
        // Render sits behind a proxy that ends HTTPS, so trust its forwarded headers.
        $middleware->trustProxies(at: '*');

        $middleware->alias([
            'super' => \App\Http\Middleware\EnsureSuperAdmin::class,
            'active' => \App\Http\Middleware\EnsureAccountActive::class,
            'body.scope' => \App\Http\Middleware\EnsureBodyScope::class,
        ]);

        $middleware->appendToGroup('web', \App\Http\Middleware\SecurityHeaders::class);

        // Two kinds of account, one login page. Someone already signed in is sent to their own area.
        $middleware->redirectGuestsTo(fn (Request $request) => route('login'));

        $middleware->redirectUsersTo(fn (Request $request) => \Illuminate\Support\Facades\Auth::guard('admin')->check()
            ? route('admin.dashboard')
            : route('dashboard'));

        // The gateway cannot send a CSRF token. The webhook is protected by its signature instead.
        $middleware->validateCsrfTokens(except: ['webhooks/gateway']);
    })
    ->withExceptions(function (Exceptions $exceptions) {
        //
    })
    ->create();
