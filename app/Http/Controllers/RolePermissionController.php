<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\PermissionService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use App\Services\ServerAccounts;
use RuntimeException;

/**
 * The Super Admin decides which role can see and do what.
 * Route access is limited to the `roles.manage` permission, which only the Super Admin holds.
 */
class RolePermissionController extends Controller
{
    public function index(PermissionService $permissions)
    {
        return view('pages.roles-permissions', [
            'groups'    => $permissions->groups(),
            'roles'     => $permissions->editableRoles(),
            'matrix'    => $permissions->matrix(),
            'userCount' => User::query()->selectRaw('role, COUNT(*) AS total')->groupBy('role')->pluck('total', 'role'),
        ]);
    }

   public function update(Request $request, PermissionService $permissions, ServerAccounts $server)
{
    $request->validate([
        'perm'   => ['nullable', 'array'],
        'perm.*' => ['array'],
    ]);

    $granted = (array) $request->input('perm', []);

    $rows = [];
    foreach (array_keys($permissions->editableRoles()) as $role) {
        foreach ($permissions->keys() as $permission) {
            if ($permissions->isSuperOnly($permission)) {
                continue;
            }

            $rows[] = [
                'role'       => $role,
                'permission' => $permission,
                'allowed'    => ! empty($granted[$role][$permission]),
            ];
        }
    }

    // The server is the source of truth: save there first, then keep a local copy.
    try {
        $server->savePermissions($rows);
    } catch (RuntimeException $e) {
        return back()->withErrors(['perm' => $e->getMessage()]);
    }

    $permissions->save($granted);

    return back()->with('status', 'Saved on the server. Every shop PC gets the new permissions on its next sync.');
}

    public function reset(Request $request, PermissionService $permissions, ServerAccounts $server)
{
    $data = $request->validate([
        'role' => ['nullable', Rule::in(array_keys($permissions->editableRoles()))],
    ]);

    try {
        $server->resetPermissions($data['role'] ?? null);
    } catch (RuntimeException $e) {
        return back()->withErrors(['perm' => $e->getMessage()]);
    }

    $permissions->reset($data['role'] ?? null);

    $label = isset($data['role']) ? $permissions->roles()[$data['role']] : 'All roles';

    return back()->with('status', "{$label} reset to the default permissions.");
}
}
