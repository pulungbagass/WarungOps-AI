<?php

use App\Http\Middleware\EnsureBoothAccess;
use App\Http\Middleware\EnsureRole;
use App\Http\Middleware\TrackUserActivity;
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
        $middleware->web(append: [
            TrackUserActivity::class,
        ]);

        $middleware->alias([
            'role' => EnsureRole::class,
            'booth.access' => EnsureBoothAccess::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // Default Laravel exception handling is intentionally retained.
    })
    ->create();
