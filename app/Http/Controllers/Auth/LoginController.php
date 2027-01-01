<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\ServerAccounts;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cookie;
use RuntimeException;

class LoginController extends Controller
{
    public function show()
    {
        return view('pages.signin', ['canRegister' => ! User::exists()]);
    }

    public function store(Request $request, ServerAccounts $accounts)
    {
        $credentials = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required'],
        ]);
        $credentials['email'] = strtolower(trim($credentials['email']));

        // A brand-new PC has no users yet: the first sign-in goes through the server.
        if (! User::exists()) {
            try {
                $accounts->provision($credentials['email'], $credentials['password']);
            } catch (RuntimeException $e) {
                return back()->withErrors(['email' => $e->getMessage()])->onlyInput('email');
            }
        }

        $attempt = fn () => Auth::attempt([...$credentials, 'is_active' => true], $request->boolean('remember'));

        if (! $attempt()) {
            // The account may have been created or changed on the website: refresh once and retry.
            try {
                $accounts->pull();
            } catch (\Throwable) {
                // offline: fall through to the error below
            }

            if (! $attempt()) {
                return back()->withErrors(['email' => __('Invalid email or password.')])->onlyInput('email');
            }
        }

        // Super Admin: get a fresh device token from the server on every sign-in.
        if (Auth::user()->role === 'super_admin') {
            try {
                $accounts->provision($credentials['email'], $credentials['password']);
            } catch (RuntimeException $e) {
                session()->flash('error', $e->getMessage());
                logger()->warning('Super Admin link failed: '.$e->getMessage());
            }
        }

        $request->session()->regenerate();

        return redirect()->intended(route('index'));
    }

    public function destroy(Request $request)
    {

        Auth::logout();
        Cookie::queue(Cookie::forget(User::PIN_COOKIE));
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('signin');
    }
}
