<?php

use App\Http\Middleware\ApplyTheme;
use App\Http\Middleware\EnsureUnlocked;
use App\Http\Middleware\EnsureUserIsActive;
use App\Http\Middleware\RoleMiddleware;
use App\Http\Middleware\SetLanguage;
use App\Models\User;
use App\Support\DarkTheme;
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
        $middleware->alias(['role' => RoleMiddleware::class]);
        $middleware->redirectGuestsTo(fn (Request $request) => $request->cookie(User::PIN_COOKIE) ? '/pin' : '/signin');
        $middleware->redirectUsersTo('/');
        // Written by the Theme button in the browser
        $middleware->encryptCookies(except: [DarkTheme::COOKIE, DarkTheme::ACCENT_COOKIE]);
        $middleware->web(append: [
            SetLanguage::class,
            EnsureUserIsActive::class,
            EnsureUnlocked::class,
            ApplyTheme::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
