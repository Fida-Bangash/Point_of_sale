<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\PermissionService;
use App\Services\ServerAccounts;
use App\Support\ActivityLogger;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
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
            'groups' => collect($permissions->groups())->mapWithKeys(fn (array $labels, string $group) => [__($group) => array_map('__', $labels)])->all(),
            'roles' => $permissions->editableRoles(),
            'matrix' => $permissions->matrix(),
            'roleHelp' => array_map('__', config('permissions.role_help', [])),
            'userCount' => User::query()->selectRaw('role, COUNT(*) AS total')->groupBy('role')->pluck('total', 'role'),
        ]);
    }

    public function update(Request $request, PermissionService $permissions, ServerAccounts $server)
    {
        $request->validate([
            'perm' => ['nullable', 'array'],
            'perm.*' => ['array'],
        ]);

        $granted = (array) $request->input('perm', []);
        $before = $permissions->matrix();

        $rows = [];
        foreach (array_keys($permissions->editableRoles()) as $role) {
            foreach ($permissions->keys() as $permission) {
                if ($permissions->isSuperOnly($permission)) {
                    continue;
                }

                $rows[] = [
                    'role' => $role,
                    'permission' => $permission,
                    'allowed' => ! empty($granted[$role][$permission]),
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
        $this->logChanges($permissions, $before);

        return back()->with('status', __('Saved on the server. Every shop PC gets the new permissions on its next sync.'));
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

        $before = $permissions->matrix();
        $permissions->reset($data['role'] ?? null);
        $this->logChanges($permissions, $before, 'reset to defaults');

        $label = isset($data['role']) ? __($permissions->roles()[$data['role']]) : __('All roles');

        return back()->with('status', __(':label reset to the default permissions.', ['label' => $label]));
    }

    /** Activity log: "Manager: Today's rates allowed → not allowed". */
    private function logChanges(PermissionService $permissions, array $before, string $label = 'Roles & permissions'): void
    {
        $after = (new PermissionService)->matrix();
        $roles = $permissions->roles();
        $labels = $permissions->labels();
        $changes = [];

        foreach ($after as $role => $perms) {
            foreach ($perms as $key => $allowed) {
                if (($before[$role][$key] ?? false) !== $allowed) {
                    $changes[($roles[$role] ?? $role).': '.($labels[$key] ?? $key)] = [
                        ($before[$role][$key] ?? false) ? 'allowed' : 'not allowed',
                        $allowed ? 'allowed' : 'not allowed',
                    ];
                }
            }
        }

        if ($changes) {
            ActivityLogger::record('permissions', 'roles', null, ucfirst($label), $changes);
        }
    }
}
