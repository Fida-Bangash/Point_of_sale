<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Rules\QuickPin;
use App\Services\ServerAccounts;
use App\Support\ActivityLogger;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use RuntimeException;

class PinController extends Controller
{
    public function show(Request $request, ServerAccounts $accounts)
    {
        // Nobody is signed in on this PC: show no names, ask for the email instead.
        if (! $this->owner($request)) {
            return redirect()->route('signin');
        }

        // Refresh accounts at most every 5 minutes; ignored when offline.
        if (Cache::add('pin:refresh', true, 300)) {
            rescue(fn () => $accounts->pull(), report: false);
        }

        if ($this->unlockUsers($request)->exists()) {
            return view('pin.lock');   // no names on this page: the PIN alone says who it is
        }

        // The PIN was removed while the screen was locked: only a full sign-in can open it now.
        if ($request->session()->get('pin_locked')) {
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();
        }

        return redirect()->route('signin');
    }

    public function unlock(Request $request)
    {
        $data = $request->validate(['pin' => ['required', 'digits_between:4,6']]);
        $owner = $this->owner($request);

        if (! $owner) {
            return redirect()->route('signin');
        }

        // Counted per PC, not per person: a wrong PIN belongs to nobody
        $key = 'pin:'.$owner->id;

        if (RateLimiter::tooManyAttempts($key, 5)) {
            return back()->withErrors(['pin' => __('Too many attempts. Try again in :seconds seconds.', ['seconds' => RateLimiter::availableIn($key)])]);
        }

        $matches = $this->matching($this->unlockUsers($request), $data['pin']);

        if ($matches->count() > 1) {
            return back()->withErrors(['pin' => __('More than one person has this PIN. Sign in with email and set a new one.')]);
        }

        if (! $user = $matches->first()) {
            RateLimiter::hit($key, 300);
            ActivityLogger::record('pin_failed', 'user', $owner->uuid, $owner->name, user: $owner);

            return back()->withErrors(['pin' => __('Incorrect PIN.')]);
        }

        // Only the PC's own account clears the count, so nobody can use their own PIN to get more guesses
        if ($user->is($owner)) {
            RateLimiter::clear($key);
        }

        if (Auth::id() === $user->id) {
            $request->session()->forget('pin_locked');
        } else {
            Auth::logout();
            $request->session()->invalidate();
            Auth::login($user);
            // It stays the same person's PC: an admin can open the admin's PC again after a cashier used it
            Cookie::queue(Cookie::forever(User::PIN_COOKIE, (string) $owner->uuid));
        }

        $request->session()->regenerate();
        ActivityLogger::record('pin_login', 'user', $user->uuid, $user->name);

        return redirect()->route('index');
    }

    public function lock(Request $request)
    {
        if (! $request->user()->canLockScreen()) {
            return $request->user()->isSuperAdmin()
                ? back()
                : redirect()->route('pin.manage')->withErrors(['pin' => __('Set your PIN first, then you can lock the screen.')]);
        }

        $request->session()->put('pin_locked', true);

        return redirect()->route('pin.show');
    }

    public function manage(Request $request)
    {
        $actor = $request->user();
        abort_if($actor->role === 'super_admin', 403);

        $users = User::where('is_active', true)
            ->where('role', '!=', 'super_admin')
            ->when($actor->role !== 'admin', fn ($query) => $query->whereKey($actor->id))
            ->orderBy('name')
            ->get();

        return view('pin.manage', compact('users'));
    }

    public function update(Request $request, User $user, ServerAccounts $accounts)
    {
        $actor = $request->user();

        abort_if($actor->role === 'super_admin' || $user->role === 'super_admin', 403);
        abort_unless($actor->is($user) || $actor->role === 'admin', 403);

        $data = $request->validate([
            'pin' => ['nullable', 'confirmed', new QuickPin],
            'password' => ['required', 'current_password'],
        ]);

        // The lock screen knows people by their PIN only, so no two may have the same one
        if (filled($data['pin'] ?? null) && $this->matching(User::canUsePin()->whereKeyNot($user->id), $data['pin'])->isNotEmpty()) {
            return back()->withErrors(['pin' => __('This PIN cannot be used. Please choose a different one.')]);
        }

        try {
            $accounts->setPin($actor, $data['password'], $user, $data['pin'] ?? null);
        } catch (RuntimeException $e) {
            return back()->withErrors(['pin' => $e->getMessage()]);
        }

        return back()->with('status', __('PIN updated for :user.', ['user' => $user->name]));
    }

    /** The account this PC belongs to: the last one that signed in here with email and password. */
    private function owner(Request $request): ?User
    {
        return User::where('is_active', true)->where('uuid', (string) $request->cookie(User::PIN_COOKIE))->first()
            ?? $request->user();
    }

    /** The people among $users who have this PIN (two at most: that is already one too many). */
    private function matching($users, string $pin): Collection
    {
        return $users->get()->lazy()->filter(fn (User $user) => Hash::check($pin, $user->pin_hash))->take(2)->collect();
    }

    /** Who may unlock this PC: everyone on an admin's PC, otherwise only the PC's own account. */
    private function unlockUsers(Request $request)
    {
        $owner = $this->owner($request);

        return User::canUsePin()
            ->when(! $owner?->hasRole('admin'), fn ($query) => $query->whereKey($owner?->id));
    }
}
