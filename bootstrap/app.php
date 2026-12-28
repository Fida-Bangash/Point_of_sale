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
        $middleware->redirectGuestsTo(fn (Request $request) => $request->cookie(\App\Models\User::PIN_COOKIE) ? '/pin' : '/signin');
        $middleware->redirectUsersTo('/'); 
        // Written by the Theme button in the browser
        $middleware->encryptCookies(except: [\App\Support\DarkTheme::COOKIE, \App\Support\DarkTheme::ACCENT_COOKIE]);
        $middleware->web(append: [
        \App\Http\Middleware\EnsureUserIsActive::class,
        \App\Http\Middleware\EnsureUnlocked::class,
        \App\Http\Middleware\ApplyTheme::class,
]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
