<?php

namespace App\Http\Controllers;

use App\Services\ServerAccounts;
use App\Support\ActivityLogger;
use Illuminate\Http\Request;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use RuntimeException;

class ProfileController extends Controller
{
    public function show(Request $request)
    {
        return view('pages.profile', ['user' => $request->user()]);
    }

    public function update(Request $request, ServerAccounts $accounts)
    {
        $request->merge([
            'name'  => trim((string) $request->name),
            'phone' => preg_replace('/[\s\-]/', '', (string) $request->phone) ?: null,
        ]);

        $data = $request->validate([
            'name'             => ['required', 'string', 'max:255'],
            'phone'            => ['nullable', 'regex:/^03\d{9}$/'],
            'details_password' => ['required', 'current_password'],
        ], [
            'phone.regex'                       => 'Phone number must be 11 digits and start with 03 (e.g. 03XXXXXXXXX).',
            'details_password.required'         => 'Enter your current password to save the changes.',
            'details_password.current_password' => 'Your current password is incorrect.',
        ]);

        $user   = $request->user();
        $before = $user->only('name', 'phone');
        $after  = ['name' => $data['name'], 'phone' => $data['phone']];

        try {
            $accounts->updateOwn($user, $data['details_password'], $after);
        } catch (RuntimeException $e) {
            return back()->withErrors(['profile' => $e->getMessage()])->withInput($after);
        }

        $changes = [];
        foreach ($after as $field => $value) {
            if ($before[$field] !== $value) {
                $changes[$field] = [$before[$field], $value];
            }
        }
        if ($changes) {
            ActivityLogger::record('updated', 'user', $user->uuid, $after['name'], $changes);
        }

        return back()->with('status', 'Profile updated successfully.');
    }

    public function updatePassword(Request $request, ServerAccounts $accounts)
    {
        $data = $request->validateWithBag('password', [
            'current_password' => ['required', 'current_password'],
            'password'         => ['required', 'confirmed', 'max:255', Password::defaults(), 'different:current_password'],
        ], [
            'current_password.current_password' => 'Your current password is incorrect.',
            'password.different'                => 'The new password must be different from the current one.',
        ]);

        $user = $request->user();

        try {
            $accounts->updateOwn($user, $data['current_password'], ['password' => $data['password']]);
        } catch (ValidationException $e) {
            throw $e->errorBag('password');
        } catch (RuntimeException $e) {
            return back()->withErrors(['password' => $e->getMessage()], 'password');
        }

        ActivityLogger::record('updated', 'user', $user->uuid, $user->name . ' (password)');

        return back()->with('status', 'Password changed successfully.');
    }
}
