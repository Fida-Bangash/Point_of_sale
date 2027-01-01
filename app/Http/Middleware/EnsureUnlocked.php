<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureUnlocked
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->user() && $request->session()->get('pin_locked')
            && ! $request->routeIs('pin.show', 'pin.unlock', 'language.update', 'language.script', 'logout')) {
            return $request->expectsJson()
                ? response()->json(['message' => __('Screen is locked.')], 423)
                : redirect()->route('pin.show');
        }

        return $next($request);
    }
}
