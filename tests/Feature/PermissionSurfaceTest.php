<?php

namespace Tests\Feature;

use Tests\TestCase;

/**
 * Keeps the Roles & Permissions screen honest: every permission says where it shows up, and every
 * permission that claims a sidebar link really has one in the desktop sidebar.
 */
class PermissionSurfaceTest extends TestCase
{
    /** @return list<string> */
    private function allKeys(): array
    {
        return array_keys(array_merge(...array_values(config('permissions.groups'))));
    }

    public function test_every_permission_says_where_it_shows_up(): void
    {
        foreach ($this->allKeys() as $key) {
            $this->assertContains(
                (config('permissions.surface')[$key] ?? null),
                ['menu', 'page'],
                "Permission $key has no entry in config permissions.surface."
            );
        }
    }

    public function test_every_menu_permission_has_a_link_in_the_desktop_sidebar(): void
    {
        $sidebar = file_get_contents(resource_path('views/partials/sidebar-native.blade.php'));

        foreach ($this->allKeys() as $key) {
            if ((config('permissions.surface')[$key] ?? null) === 'menu') {
                $this->assertStringContainsString("@can('$key')", $sidebar, "The desktop sidebar has no link for $key.");
            }
        }
    }

    public function test_the_default_cashier_only_gets_what_a_cashier_needs(): void
    {
        $this->assertEqualsCanonicalizing(
            ['pos.use', 'sales.view', 'quotations.view', 'customers.view', 'cash.operate', 'purchases.request'],
            config('permissions.defaults.cashier')
        );
    }
}
