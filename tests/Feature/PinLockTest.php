<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\ServerAccounts;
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

    private function lockAs(string $role): void
    {
        $user = $this->staff[$role];
        $this->withCookie(User::PIN_COOKIE, $user->uuid)->actingAs($user)->post('/pin/lock')->assertRedirect(route('pin.show'));
    }

    public function test_the_lock_screen_shows_no_name_to_anyone(): void
    {
        foreach (array_keys($this->staff) as $role) {
            $this->lockAs($role);

            $this->get('/pin')->assertOk()->assertSee('Enter your PIN')->assertDontSee('Person')->assertDontSee('user_id');
        }
    }

    #[DataProvider('limitedRoles')]
    public function test_only_the_pcs_own_pin_opens_it(string $role): void
    {
        $this->lockAs($role);

        $this->post('/pin', ['pin' => '7350'])->assertSessionHasErrors('pin');   // the admin's PIN
        $this->assertAuthenticatedAs($this->staff[$role]);
        $this->get('/')->assertRedirect(route('pin.show'));

        $this->post('/pin', ['pin' => '735' . array_search($role, array_keys($this->staff))])->assertRedirect(route('index'));
        $this->get('/profile')->assertOk();
    }

    public function test_on_the_admins_pc_a_pin_opens_the_account_it_belongs_to(): void
    {
        foreach (array_keys($this->staff) as $i => $role) {
            $this->lockAs('admin');

            $this->post('/pin', ['pin' => "735{$i}"])->assertRedirect(route('index'));
            $this->assertAuthenticatedAs($this->staff[$role]);
        }
    }

    public function test_the_admin_can_open_their_pc_again_after_a_cashier_used_it(): void
    {
        $this->lockAs('admin');
        $this->post('/pin', ['pin' => '7352']);
        $this->assertAuthenticatedAs($this->staff['cashier']);

        $this->post('/pin/lock');
        $this->post('/pin', ['pin' => '7350'])->assertRedirect(route('index'));
        $this->assertAuthenticatedAs($this->staff['admin']);
    }

    public function test_five_wrong_pins_stop_the_guessing_even_with_a_right_one_in_between(): void
    {
        $this->lockAs('admin');
        foreach (['9001', '9002', '9003', '9004'] as $pin) {
            $this->post('/pin', ['pin' => $pin])->assertSessionHasErrors(['pin' => 'Incorrect PIN.']);
        }

        $this->post('/pin', ['pin' => '7352'])->assertRedirect(route('index'));
        $this->post('/pin/lock');
        $this->post('/pin', ['pin' => '9005']);

        $this->post('/pin', ['pin' => '7350'])->assertSessionHasErrors('pin');
        $this->assertAuthenticatedAs($this->staff['cashier']);
    }

    public function test_a_pin_that_two_people_have_opens_neither(): void
    {
        $this->staff['cashier']->forceFill(['pin_hash' => Hash::make('7350')])->save();
        $this->lockAs('admin');

        $this->post('/pin', ['pin' => '7350'])->assertSessionHasErrors('pin');
        $this->get('/')->assertRedirect(route('pin.show'));
    }

    public function test_a_pin_that_someone_else_has_cannot_be_set(): void
    {
        $this->mock(ServerAccounts::class)->shouldReceive('setPin')->once();
        $this->actingAs($this->staff['admin']);
        $url = '/pin/' . $this->staff['cashier']->id;

        $this->put($url, ['pin' => '7351', 'pin_confirmation' => '7351', 'password' => 'password'])->assertSessionHasErrors('pin');
        $this->put($url, ['pin' => '7352', 'pin_confirmation' => '7352', 'password' => 'password'])->assertSessionHasNoErrors();
    }

    public function test_guest_cannot_use_a_pin(): void
    {
        $this->get('/pin')->assertRedirect(route('signin'));
        $this->post('/pin', ['pin' => '7352'])->assertRedirect(route('signin'));
        $this->assertGuest();
    }

    public function test_expired_session_still_belongs_to_this_pcs_account(): void
    {
        $cashier = $this->staff['cashier'];
        $this->withCookie(User::PIN_COOKIE, $cashier->uuid);

        $this->get('/')->assertRedirect('/pin');
        $this->get('/pin')->assertOk()->assertDontSee('Person');
        $this->post('/pin', ['pin' => '7350'])->assertSessionHasErrors('pin');
        $this->assertGuest();
        $this->post('/pin', ['pin' => '7352'])->assertRedirect(route('index'));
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
