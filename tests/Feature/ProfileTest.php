<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use App\Services\ServerAccounts;
use App\Services\SyncService;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class ProfileTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_can_update_name_and_phone(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->put('/profile', ['name' => 'New Name', 'phone' => '0300 1234567', 'details_password' => 'password'])
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('users', ['id' => $user->id, 'name' => 'New Name', 'phone' => '03001234567']);
    }

    public function test_invalid_phone_is_rejected(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->put('/profile', ['name' => 'Ali', 'phone' => '12345', 'details_password' => 'password'])
            ->assertSessionHasErrors('phone');
    }

    public function test_user_can_change_password(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->put('/profile/password', [
            'current_password' => 'password',
            'password' => 'NewPass#2026x',
            'password_confirmation' => 'NewPass#2026x',
        ])->assertSessionHasNoErrors();

        $this->assertTrue(Hash::check('NewPass#2026x', $user->fresh()->password));
    }

    public function test_wrong_current_password_is_rejected(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->put('/profile/password', [
            'current_password' => 'wrong',
            'password' => 'NewPass#2026x',
            'password_confirmation' => 'NewPass#2026x',
        ])->assertSessionHasErrors('current_password', errorBag: 'password');
    }

    /** Links this PC to a fake server that really keeps the account, like the live one does. */
    private function linkToServer(User $user): void
    {
        SyncService::put('sync_url', 'https://server.test');
        SyncService::put('sync_token', Crypt::encryptString('token'));

        $row = $user->fresh()->only('uuid', 'name', 'email', 'phone', 'role', 'is_active', 'password')
            + ['pin_hash' => null, 'created_at' => '2026-01-01 00:00:00', 'updated_at' => '2026-01-01 00:00:00'];

        Http::fake(function ($request) use (&$row) {
            if (str_ends_with($request->url(), '/api/auth/accounts')) {
                return Http::response(['users' => [$row]]);
            }
            if ($request->method() !== 'PUT' || ! str_ends_with($request->url(), '/api/account/profile')) {
                return Http::response(['message' => 'Unexpected call'], 500);
            }
            if (! Hash::check($request['actor_password'], $row['password'])) {
                return Http::response(['message' => 'Your email or password is incorrect.'], 401);
            }
            foreach (['name', 'phone'] as $field) {
                if (array_key_exists($field, $request->data())) {
                    $row[$field] = $request[$field];
                }
            }
            if (isset($request['password'])) {
                $row['password'] = Hash::make($request['password']);
            }

            return Http::response(['user' => $row]);
        });
    }

    public function test_name_and_phone_are_still_there_after_the_next_sync(): void
    {
        $user = User::factory()->create(['name' => 'Old Name', 'phone' => '03111111111']);
        $this->linkToServer($user);

        $this->actingAs($user)
            ->put('/profile', ['name' => 'New Name', 'phone' => '03001234567', 'details_password' => 'password'])
            ->assertSessionHasNoErrors()->assertSessionHas('status');
        app(ServerAccounts::class)->pull();

        $this->assertDatabaseHas('users', ['id' => $user->id, 'name' => 'New Name', 'phone' => '03001234567']);
        $this->assertDatabaseHas('activity_logs', ['action' => 'updated', 'subject_type' => 'user', 'subject_uuid' => $user->uuid]);
    }

    public function test_phone_can_be_removed(): void
    {
        $user = User::factory()->create(['phone' => '03111111111']);
        $this->linkToServer($user);

        $this->actingAs($user)->put('/profile', ['name' => 'Ali', 'phone' => '', 'details_password' => 'password'])
            ->assertSessionHasNoErrors();

        $this->assertNull($user->fresh()->phone);
    }

    public function test_new_password_still_works_after_the_next_sync_and_the_old_one_does_not(): void
    {
        $user = User::factory()->create();
        $this->linkToServer($user);

        $this->actingAs($user)->put('/profile/password', [
            'current_password' => 'password', 'password' => 'NewPass#2026x', 'password_confirmation' => 'NewPass#2026x',
        ])->assertSessionHasNoErrors();
        app(ServerAccounts::class)->pull();
        $this->post('/logout');

        $this->post('/signin', ['email' => $user->email, 'password' => 'password'])->assertSessionHasErrors('email');
        $this->assertGuest();
        $this->post('/signin', ['email' => $user->email, 'password' => 'NewPass#2026x'])->assertRedirect(route('index'));
        $this->assertAuthenticatedAs($user);
        $this->assertStringNotContainsString('NewPass', DB::table('activity_logs')->get()->toJson());
    }

    public function test_details_need_the_current_password(): void
    {
        $user = User::factory()->create(['name' => 'Old Name']);

        $this->actingAs($user)->put('/profile', ['name' => 'X', 'details_password' => 'wrong'])->assertSessionHasErrors('details_password');
        $this->assertSame('Old Name', $user->fresh()->name);
    }

    public function test_nothing_changes_and_the_reason_is_shown_when_the_server_cannot_save(): void
    {
        $user = User::factory()->create(['name' => 'Old Name']);
        SyncService::put('sync_url', 'https://server.test');
        SyncService::put('sync_token', Crypt::encryptString('token'));
        $this->actingAs($user);

        $reply = null;
        Http::fake(function () use (&$reply) {
            return $reply ? Http::response(['message' => 'x'], $reply) : throw new ConnectionException('offline');
        });

        foreach ([null => 'internet connection is required', 404 => 'server is not updated yet', 401 => 'did not accept your current password'] as $status => $text) {
            $reply = $status ?: null;
            $this->from('/profile')->followingRedirects()->put('/profile', ['name' => 'New Name', 'details_password' => 'password'])->assertSee($text);
            $this->from('/profile')->followingRedirects()->put('/profile/password', [
                'current_password' => 'password', 'password' => 'NewPass#2026x', 'password_confirmation' => 'NewPass#2026x',
            ])->assertSee($text);
        }

        $this->assertSame('Old Name', $user->fresh()->name);
        $this->assertTrue(Hash::check('password', $user->fresh()->password));
    }
}
