<?php

namespace App\Http\Controllers;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use App\Services\ServerAccounts;
use RuntimeException;

class UserController extends Controller
{
  public function index()
{
    // Last login and last change of each person, from the activity log
    $last = fn (array $actions) => \App\Models\ActivityLog::query()->whereNotNull('user_id')
        ->when($actions, fn ($q) => $q->whereIn('action', $actions), fn ($q) => $q->whereNotIn('action', ['login', 'logout']))
        ->selectRaw('user_id, MAX(logged_at) AS at')->groupBy('user_id')->pluck('at', 'user_id');

    return view('pages.users', [
        'users'      => User::orderBy('name')->get(),
        'lastLogin'  => $last(['login']),
        'lastChange' => $last([]),
        'roleHelp'   => config('permissions.role_help', []),
    ]);
}

public function store(Request $request, ServerAccounts $accounts)
{
    abort_if($request->user()->isSuperAdmin(), 403, 'The Super Admin manages shops from the Shops page.');
    $request->merge(['email' => strtolower(trim((string) $request->email))]);

    $data = $request->validate([
        'name'           => ['required', 'string', 'max:255'],
        'email'          => ['required', 'email:rfc', 'max:255'],   // uniqueness is checked by the server
        'phone'          => ['nullable', 'regex:/^03\d{9}$/'],
        'role'           => ['required', Rule::in($request->user()->assignableRoles())],
        'password'       => ['required', 'confirmed', Password::defaults()],
        'actor_password' => ['required', 'current_password'],
    ]);

    try {
        $accounts->create($request->user(), $data['actor_password'], Arr::only($data, ['name', 'email', 'phone', 'role', 'password']));
    } catch (RuntimeException $e) {
        return back()->withErrors(['email' => $e->getMessage()])->withInput();
    }

    return back()->with('status', 'User created successfully.');
}

public function update(Request $request, User $user, ServerAccounts $accounts)
{
    abort_if($request->user()->isSuperAdmin(), 403, 'The Super Admin manages shops from the Shops page.');
    abort_if($user->isSuperAdmin() && ! $request->user()->isSuperAdmin(), 403);

    $request->merge(['email' => strtolower(trim((string) $request->email))]);

    $data = $request->validate([
        'name'           => ['required', 'string', 'max:255'],
        'email'          => ['required', 'email:rfc', 'max:255'],
        'phone'          => ['nullable', 'regex:/^03\d{9}$/', 'string', 'max:20'],
        'role'           => ['required', Rule::in($request->user()->assignableRoles())],
        'is_active'      => ['required', 'boolean'],
        'password'       => ['nullable', 'confirmed', Password::defaults()],
        'actor_password' => ['required', 'current_password'],
    ]);

    if ($user->is($request->user()) && ($data['role'] !== $user->role || ! $data['is_active'])) {
        return back()->withErrors(['role' => 'You cannot change your own role or deactivate your own account.']);
    }

    $payload = [
        'name'      => $data['name'],
        'email'     => $data['email'],
        'phone'     => $data['phone'] ?? null,
        'role'      => $data['role'],
        'is_active' => (bool) $data['is_active'],
    ];

    if (! empty($data['password'])) {
        $payload['password'] = $data['password'];
    }

    try {
        $accounts->update($request->user(), $data['actor_password'], $user, $payload);
    } catch (RuntimeException $e) {
        return back()->withErrors(['email' => $e->getMessage()])->withInput();
    }

    return back()->with('status', 'User updated successfully.');
}

}