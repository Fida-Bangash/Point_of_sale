<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class PinLockTest extends TestCase
{
    use RefreshDatabase;

    private array $staff = [];

    protected function setUp(): void
    {
        parent::setUp();

        Cache::put('pin:refresh', true, 300); // never call the sync server from here

        foreach (['admin', 'manager', 'cashier', 'stock'] as $i => $role) {
            $this->staff[$role] = $this->makeUser($role, '735' . $i);
        }
    }

    private function makeUser(string $role, ?string $pin): User
    {
        $user = User::factory()->create(['name' => "Person {$role}", 'role' => $role]);
        $user->forceFill(['pin_hash' => $pin ? Hash::make($pin) : null])->save();

        return $user;
    }

    public static function limitedRoles(): array
    {
        return [['manager'], ['cashier'], ['stock']];
    }

    #[DataProvider('limitedRoles')]
    public function test_lock_screen_shows_only_the_signed_in_account(string $role): void
    {
        $this->actingAs($this->staff[$role])->post('/pin/lock')->assertRedirect(route('pin.show'));

        $page = $this->get('/pin')->assertOk()->assertSee("Person {$role}");
        foreach (array_diff(array_keys($this->staff), [$role]) as $other) {
            $page->assertDontSee("Person {$other}");
        }
    }

    #[DataProvider('limitedRoles')]
    public function test_another_account_cannot_unlock_even_with_its_correct_pin(string $role): void
    {
        $this->actingAs($this->staff[$role])->post('/pin/lock');

        $this->post('/pin', ['user_id' => $this->staff['admin']->id, 'pin' => '7350'])->assertNotFound();
        $this->assertAuthenticatedAs($this->staff[$role]);
        $this->get('/')->assertRedirect(route('pin.show'));
    }

    public function test_own_pin_unlocks_and_wrong_pin_does_not(): void
    {
        $cashier = $this->staff['cashier'];
        $this->actingAs($cashier)->post('/pin/lock');

        $this->post('/pin', ['user_id' => $cashier->id, 'pin' => '9999'])->assertSessionHasErrors('pin');
        $this->get('/profile')->assertRedirect(route('pin.show'));

        $this->post('/pin', ['user_id' => $cashier->id, 'pin' => '7352'])->assertRedirect(route('index'));
        $this->get('/profile')->assertOk();
    }

    public function test_admin_pc_shows_everyone_and_anyone_can_unlock_it(): void
    {
        $this->actingAs($this->staff['admin'])->post('/pin/lock');

        $page = $this->get('/pin')->assertOk();
        foreach (array_keys($this->staff) as $role) {
            $page->assertSee("Person {$role}");
        }

        $this->post('/pin', ['user_id' => $this->staff['cashier']->id, 'pin' => '7352'])->assertRedirect(route('index'));
        $this->assertAuthenticatedAs($this->staff['cashier']);
    }

    public function test_guest_sees_no_names_and_cannot_use_a_pin(): void
    {
        $this->get('/pin')->assertRedirect(route('signin'));
        $this->post('/pin', ['user_id' => $this->staff['cashier']->id, 'pin' => '7352'])->assertNotFound();
        $this->assertGuest();
    }

    public function test_expired_session_still_shows_only_this_pcs_account(): void
    {
        $cashier = $this->staff['cashier'];
        $this->withCookie(User::PIN_COOKIE, $cashier->uuid);

        $this->get('/')->assertRedirect('/pin');
        $this->get('/pin')->assertOk()->assertSee('Person cashier')->assertDontSee('Person admin');
        $this->post('/pin', ['user_id' => $cashier->id, 'pin' => '7352'])->assertRedirect(route('index'));
        $this->assertAuthenticatedAs($cashier);
    }

    public function test_cookie_that_was_not_made_by_the_app_is_ignored(): void
    {
        $this->withUnencryptedCookie(User::PIN_COOKIE, $this->staff['admin']->uuid)
            ->get('/pin')->assertRedirect(route('signin'));
    }

    public function test_sign_in_remembers_the_account_and_logout_forgets_it(): void
    {
        $cashier = $this->staff['cashier'];

        $this->post('/signin', ['email' => $cashier->email, 'password' => 'password'])
            ->assertCookie(User::PIN_COOKIE, $cashier->uuid);
        $this->post('/logout')->assertCookieExpired(User::PIN_COOKIE);
    }

    public function test_user_without_a_pin_is_asked_to_set_one_and_is_not_locked(): void
    {
        $user = $this->makeUser('cashier', null);

        $this->actingAs($user)->post('/pin/lock')->assertRedirect(route('pin.manage'))->assertSessionHasErrors('pin');
        $this->get('/pin/manage')->assertOk();
    }

    public function test_pin_removed_while_locked_goes_to_sign_in(): void
    {
        $cashier = $this->staff['cashier'];
        $this->actingAs($cashier)->post('/pin/lock');
        $cashier->forceFill(['pin_hash' => null])->save();

        $this->get('/pin')->assertRedirect(route('signin'));
        $this->assertGuest();
    }
}
