<?php

namespace App\Services;

use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

/**
 * Answers "may this role do this?".
 *
 * Order of rules:
 *  1. super_admin can always do everything.
 *  2. 'super_only' permissions belong to super_admin alone.
 *  3. A saved row in role_permissions (set by the Super Admin) wins.
 *  4. Otherwise the default from config/permissions.php applies.
 */
class PermissionService
{
    public const SUPER = 'super_admin';

    /** @var array<string,bool>|null  "role|permission" => allowed */
    private ?array $overrides = null;

    /** @return array<string,array<string,string>> group => [key => label] */
    public function groups(): array
    {
        return config('permissions.groups');
    }

    /** @return list<string> */
    public function keys(): array
    {
        return array_keys($this->labels());
    }

    /** @return array<string,string> key => label */
    public function labels(): array
    {
        return array_merge(...array_values($this->groups()));
    }

    public function exists(string $permission): bool
    {
        return array_key_exists($permission, $this->labels());
    }

    public function isSuperOnly(string $permission): bool
    {
        return in_array($permission, config('permissions.super_only', []), true);
    }

    /** @return array<string,string> role => label, every role */
    public function roles(): array
    {
        return config('permissions.roles');
    }

    /** Roles whose permissions the Super Admin can edit. @return array<string,string> */
    public function editableRoles(): array
    {
        return array_diff_key($this->roles(), [self::SUPER => true]);
    }

    public function default(string $role, string $permission): bool
    {
        if ($this->isSuperOnly($permission)) {
            return false;
        }

        $list = config("permissions.defaults.{$role}", []);

        return in_array('*', $list, true) || in_array($permission, $list, true);
    }

    public function allows(?string $role, string $permission): bool
    {
        if ($role === null || ! $this->exists($permission)) {
            return false;
        }

        if ($role === self::SUPER) {
            return true;
        }

        if ($this->isSuperOnly($permission) || ! array_key_exists($role, $this->roles())) {
            return false;
        }

        return $this->overrides()["{$role}|{$permission}"] ?? $this->default($role, $permission);
    }

    /** @return array<string,array<string,bool>> role => [permission => allowed] for editable roles */
    public function matrix(): array
    {
        $out = [];
        foreach (array_keys($this->editableRoles()) as $role) {
            foreach ($this->keys() as $permission) {
                $out[$role][$permission] = $this->allows($role, $permission);
            }
        }

        return $out;
    }

    /** Path such as "/pos" or "/sales-list" => permission that opens it (null = open to everyone). */
    public function permissionForPath(string $path): ?string
    {
        $path = '/' . ltrim($path, '/');
        $map  = config('permissions.routes', []);

        foreach (config('permissions.pages', []) as $name => $permission) {
            $map['/' . $name] = $permission;
        }

        return $map[$path] ?? null;
    }

    /**
     * Save what the Super Admin ticked.
     *
     * @param array<string,array<string,mixed>> $granted  role => [permission => truthy]
     */
    public function save(array $granted): void
    {
        $now  = now();
        $rows = [];

        foreach (array_keys($this->editableRoles()) as $role) {
            foreach ($this->keys() as $permission) {
                if ($this->isSuperOnly($permission)) {
                    continue;
                }

                $rows[] = [
                    'role'       => $role,
                    'permission' => $permission,
                    'allowed'    => ! empty($granted[$role][$permission]),
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }
        }

        DB::transaction(function () use ($rows) {
            DB::table('role_permissions')->upsert($rows, ['role', 'permission'], ['allowed', 'updated_at']);
        });

        $this->overrides = null;
    }

    /** Back to the defaults, for one role or for all of them. */
    public function reset(?string $role = null): void
    {
        $query = DB::table('role_permissions');
        if ($role !== null) {
            $query->where('role', $role);
        }
        $query->delete();

        $this->overrides = null;
    }

    /** @return array<string,bool> */
    private function overrides(): array
    {
        if ($this->overrides !== null) {
            return $this->overrides;
        }

        try {
            $rows = DB::table('role_permissions')->get(['role', 'permission', 'allowed']);
        } catch (QueryException) {
            // Table not migrated yet: behave like a fresh install (defaults only).
            return $this->overrides = [];
        }

        $map = [];
        foreach ($rows as $row) {
            $map["{$row->role}|{$row->permission}"] = (bool) $row->allowed;
        }

        return $this->overrides = $map;
    }
}
