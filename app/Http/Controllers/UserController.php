<?php

namespace App\Http\Controllers;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

class UserController extends Controller
{
  public function index()
{
    return view('pages.users', ['users' => User::orderBy('name')->get()]);
}

public function store(Request $request)
{
    $request->merge(['email' => strtolower(trim((string) $request->email))]);
    $data = $request->validate([
        'name'     => ['required', 'string', 'max:255'],
        'email'    => ['required', 'email:rfc', 'max:255', 'unique:users,email'],
        'phone' => ['nullable', 'regex:/^03\d{9}$/'],
        // Only the Super Admin may create another Super Admin.
        'role'     => ['required', Rule::in($request->user()->assignableRoles())],
        'password' => ['required', 'confirmed', Password::defaults()],
    ]);

    $user = new User(Arr::only($data, ['name', 'email', 'phone', 'password']));
    $user->role = $data['role'];
    $user->save();

    return back()->with('status', 'User created successfully.');
}

public function update(Request $request, User $user)
{
    // Only a Super Admin can touch a Super Admin account (edit, reset password, deactivate).
    abort_if($user->isSuperAdmin() && ! $request->user()->isSuperAdmin(), 403);

    $request->merge(['email' => strtolower(trim((string) $request->email))]);
    $data = $request->validate([
        'name'      => ['required', 'string', 'max:255'],
        'email'     => ['required', 'email:rfc', 'max:255', Rule::unique('users', 'email')->ignore($user->id)],
        'phone'     => ['nullable', 'regex:/^03\d{9}$/', 'string', 'max:20'],
        'role'      => ['required', Rule::in($request->user()->assignableRoles())],
        'is_active' => ['required', 'boolean'],
        'password'  => ['nullable', 'confirmed', Password::defaults()],
    ]);

// Nobody can change their own role or deactivate themselves (so the Super Admin can never lock themselves out).
    if ($user->is($request->user()) && ($data['role'] !== $user->role || ! $data['is_active'])) {
        return back()->withErrors(['role' => 'You cannot change your own role or deactivate your own account.']);
    }

    $user->fill(Arr::only($data, ['name', 'email', 'phone']));
    $user->role = $data['role'];
    $user->is_active = (bool) $data['is_active'];
    if (! empty($data['password'])) {
        $user->password = $data['password'];   // The model cast will automatically hash the password.
    }
    $user->save();

    return back()->with('status', 'User updated successfully.');
}

}