<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\PermissionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RolePermissionTest extends TestCase
{
    use RefreshDatabase;

    private function user(string $role): User
    {
        return User::factory()->create(['role' => $role]);
    }

    /** Everything ticked for the given role => permissions, nothing else. */
    private function savePermissions(array $perm): void
    {
        $this->actingAs($this->user('super_admin'))
            ->put('/roles-permissions', ['perm' => $perm])
            ->assertSessionHasNoErrors();
    }

    // ---- who may open the screen -------------------------------------------------

    public function test_only_super_admin_can_open_roles_and_permissions(): void
    {
        $this->actingAs($this->user('super_admin'))->get('/roles-permissions')->assertOk();

        foreach (['admin', 'manager', 'cashier', 'stock'] as $role) {
            $this->actingAs($this->user($role))->get('/roles-permissions')->assertForbidden();
            $this->actingAs($this->user($role))->put('/roles-permissions', ['perm' => []])->assertForbidden();
        }
    }

    public function test_super_admin_reaches_every_area(): void
    {
        $super = $this->user('super_admin');

        foreach (['/pos', '/sales-list', '/customers', '/customer-report', '/product-list', '/category-list',
                  '/users', '/backup', '/company-settings', '/sales-dashboard', '/employees-list'] as $url) {
            $this->actingAs($super)->get($url)->assertOk();
        }
    }

    // ---- defaults keep the old behaviour -----------------------------------------

    public function test_default_permissions_match_the_old_role_rules(): void
    {
        $this->actingAs($this->user('cashier'))->get('/pos')->assertOk();
        $this->actingAs($this->user('cashier'))->get('/sales-returns')->assertForbidden();
        $this->actingAs($this->user('cashier'))->get('/users')->assertForbidden();

        $this->actingAs($this->user('stock'))->get('/pos')->assertForbidden();
        $this->actingAs($this->user('stock'))->get('/product-list')->assertOk();

        $this->actingAs($this->user('manager'))->get('/sales-returns')->assertOk();
        $this->actingAs($this->user('manager'))->get('/backup')->assertForbidden();

        $this->actingAs($this->user('admin'))->get('/backup')->assertOk();
        $this->actingAs($this->user('admin'))->get('/roles-permissions')->assertForbidden();
    }

    // ---- the Super Admin changes what a role can do ------------------------------

    public function test_super_admin_can_take_a_permission_away_from_a_role(): void
    {
        $this->savePermissions(['cashier' => ['sales.view' => '1', 'customers.view' => '1']]); // no pos.use

        $this->actingAs($this->user('cashier'))->get('/pos')->assertForbidden();
        $this->actingAs($this->user('cashier'))->get('/sales-list')->assertOk();
    }

    public function test_super_admin_can_give_a_permission_to_a_role(): void
    {
        $this->savePermissions(['stock' => ['pos.use' => '1', 'products.view' => '1']]);

        $this->actingAs($this->user('stock'))->get('/pos')->assertOk();
        $this->actingAs($this->user('stock'))->get('/product-list')->assertOk();
        $this->actingAs($this->user('stock'))->get('/add-product')->assertForbidden(); // unticked now
    }

    public function test_unticking_everything_really_removes_everything(): void
    {
        $this->savePermissions(['cashier' => []]);

        $cashier = $this->user('cashier');
        $this->actingAs($cashier)->get('/pos')->assertForbidden();
        $this->actingAs($cashier)->get('/customers')->assertForbidden();
        $this->actingAs($cashier)->get('/sales-list')->assertForbidden();
    }

    public function test_reset_goes_back_to_the_defaults(): void
    {
        $this->savePermissions(['cashier' => []]);

        $this->actingAs($this->user('super_admin'))
            ->post('/roles-permissions/reset', ['role' => 'cashier'])
            ->assertSessionHasNoErrors();

        $this->actingAs($this->user('cashier'))->get('/pos')->assertOk();
    }

    public function test_the_roles_permission_can_never_be_given_to_another_role(): void
    {
        $this->savePermissions(['admin' => ['roles.manage' => '1', 'users.manage' => '1']]);

        $this->assertFalse(app(PermissionService::class)->allows('admin', 'roles.manage'));
        $this->actingAs($this->user('admin'))->get('/roles-permissions')->assertForbidden();
    }

    public function test_menu_hides_what_the_role_may_not_open(): void
    {
        $this->savePermissions(['cashier' => ['pos.use' => '1']]);

        $this->actingAs($this->user('cashier'))->get('/profile')
            ->assertOk()
            ->assertDontSee(url('/sales-list'))
            ->assertDontSee(url('/users'));
    }

    // ---- users ---------------------------------------------------------------------

    public function test_admin_cannot_create_a_super_admin(): void
    {
        $this->actingAs($this->user('admin'))->post('/users', [
            'name' => 'Sneaky', 'email' => 'sneaky@example.com', 'phone' => '03001234567',
            'role' => 'super_admin', 'password' => 'Str0ng!Passw0rd', 'password_confirmation' => 'Str0ng!Passw0rd',
        ])->assertSessionHasErrors('role');

        $this->assertDatabaseMissing('users', ['email' => 'sneaky@example.com']);
    }

    public function test_super_admin_can_create_a_super_admin(): void
    {
        $this->actingAs($this->user('super_admin'))->post('/users', [
            'name' => 'Second Owner', 'email' => 'owner2@example.com', 'phone' => '03001234567',
            'role' => 'super_admin', 'password' => 'Str0ng!Passw0rd', 'password_confirmation' => 'Str0ng!Passw0rd',
        ])->assertSessionHasNoErrors();

        $this->assertDatabaseHas('users', ['email' => 'owner2@example.com', 'role' => 'super_admin']);
    }

    public function test_admin_cannot_edit_a_super_admin(): void
    {
        $super = $this->user('super_admin');

        $this->actingAs($this->user('admin'))->put("/users/{$super->id}", [
            'name' => 'Hacked', 'email' => $super->email, 'phone' => '03001234567',
            'role' => 'cashier', 'is_active' => 0,
        ])->assertForbidden();

        $this->assertSame('super_admin', $super->fresh()->role);
        $this->assertTrue($super->fresh()->is_active);
    }

    public function test_admin_cannot_promote_a_user_to_super_admin(): void
    {
        $cashier = $this->user('cashier');

        $this->actingAs($this->user('admin'))->put("/users/{$cashier->id}", [
            'name' => $cashier->name, 'email' => $cashier->email, 'phone' => '03001234567',
            'role' => 'super_admin', 'is_active' => 1,
        ])->assertSessionHasErrors('role');

        $this->assertSame('cashier', $cashier->fresh()->role);
    }

    public function test_super_admin_cannot_demote_or_deactivate_themselves(): void
    {
        $super = $this->user('super_admin');

        $this->actingAs($super)->put("/users/{$super->id}", [
            'name' => $super->name, 'email' => $super->email, 'phone' => '03001234567',
            'role' => 'admin', 'is_active' => 1,
        ])->assertSessionHasErrors('role');

        $this->assertSame('super_admin', $super->fresh()->role);
    }

    public function test_first_registered_user_becomes_super_admin(): void
    {
        $this->post('/register', [
            'name' => 'Shop Owner', 'email' => 'owner@gmail.com', 'phone' => '03001234567',
            'password' => 'Str0ng!Passw0rd', 'password_confirmation' => 'Str0ng!Passw0rd', 'terms' => '1',
        ]);

        $this->assertDatabaseHas('users', ['email' => 'owner@gmail.com', 'role' => 'super_admin']);
    }
}
