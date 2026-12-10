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
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->trustProxies(env('TRUSTED_PROXIES'));
        $middleware->alias([
            'admin' => \App\Http\Middleware\EnsureAdmin::class,
            'ccpo' => \App\Http\Middleware\EnsureCcpo::class,
            'portal.mode' => \App\Http\Middleware\EnsurePortalMode::class,
            'admin.portal' => \App\Http\Middleware\EnsureAdminPortal::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
