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
        $middleware->alias(['role' =>\App\Http\Middleware\RoleMiddleware::class]);
        $middleware->redirectGuestsTo(fn () => \App\Models\User::where('is_active', true)->whereNotNull('pin_hash')->exists()
        ? '/pin': '/signin');
        $middleware->redirectUsersTo('/'); 
        $middleware->web(append: [
        \App\Http\Middleware\EnsureUserIsActive::class,
        \App\Http\Middleware\EnsureUnlocked::class,
]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
