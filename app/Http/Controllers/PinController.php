<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Rules\QuickPin;
use App\Services\ServerAccounts;
use App\Support\ActivityLogger;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use RuntimeException;

class PinController extends Controller
{
    public function show(ServerAccounts $accounts)
    {
        // Refresh accounts at most every 5 minutes; ignored when offline.
        if (Cache::add('pin:refresh', true, 300)) {
            rescue(fn () => $accounts->pull(), report: false);
        }

        $users = $this->pinUsers()->orderBy('name')->get();

        return $users->isEmpty() ? redirect()->route('signin') : view('pin.lock', compact('users'));
    }

    public function unlock(Request $request)
    {
        $data = $request->validate([
            'user_id' => ['required', 'integer'],
            'pin'     => ['required', 'digits_between:4,6'],
        ]);

        $user = $this->pinUsers()->findOrFail($data['user_id']);
        $key  = 'pin:' . $user->id;

        if (RateLimiter::tooManyAttempts($key, 5)) {
            return back()->withInput($request->only('user_id'))->withErrors(['pin' => 'Too many attempts. Try again in ' . RateLimiter::availableIn($key) . ' seconds.']);
        }

        if (! Hash::check($data['pin'], $user->pin_hash)) {
            RateLimiter::hit($key, 300);
            ActivityLogger::record('pin_failed', 'user', $user->uuid, $user->name, user: $user);

            return back()->withInput($request->only('user_id'))->withErrors(['pin' => 'Incorrect PIN.']);
        }

        RateLimiter::clear($key);

        if (Auth::id() === $user->id) {
            $request->session()->forget('pin_locked');
        } else {
            Auth::logout();
            $request->session()->invalidate();
            Auth::login($user);
        }

        $request->session()->regenerate();
        ActivityLogger::record('pin_login', 'user', $user->uuid, $user->name);

        return redirect()->route('index');
    }

    public function lock(Request $request)
    {
        if ($this->pinUsers()->exists()) {
            $request->session()->put('pin_locked', true);
        }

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
            'pin'      => ['nullable', 'confirmed', new QuickPin],
            'password' => ['required', 'current_password'],
        ]);

        try {
            $accounts->setPin($actor, $data['password'], $user, $data['pin'] ?? null);
        } catch (RuntimeException $e) {
            return back()->withErrors(['pin' => $e->getMessage()]);
        }

        return back()->with('status', "PIN updated for {$user->name}.");
    }

    private function pinUsers()
    {
        return User::where('is_active', true)
            ->where('role', '!=', 'super_admin')
            ->whereNotNull('pin_hash');
    }
}