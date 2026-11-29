<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\PermissionService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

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

    public function update(Request $request, PermissionService $permissions)
    {
        $request->validate([
            'perm'   => ['nullable', 'array'],
            'perm.*' => ['array'],
        ]);

        // Only known roles and known permissions are ever stored (see PermissionService::save).
        $permissions->save((array) $request->input('perm', []));

        return back()->with('status', 'Roles & permissions saved. Changes apply on each user\'s next page.');
    }

    public function reset(Request $request, PermissionService $permissions)
    {
        $data = $request->validate([
            'role' => ['nullable', Rule::in(array_keys($permissions->editableRoles()))],
        ]);

        $permissions->reset($data['role'] ?? null);

        $label = isset($data['role']) ? $permissions->roles()[$data['role']] : 'All roles';

        return back()->with('status', "{$label} reset to the default permissions.");
    }
}
