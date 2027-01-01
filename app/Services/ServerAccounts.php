<?php

namespace App\Services;

use App\Models\User;
use App\Support\DeviceIdentity;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;

/**
 * Accounts live on the server. This class signs a new PC in, keeps the local copy of the
 * shop's accounts up to date and forwards account changes to the server.
 */
class ServerAccounts
{
    /** First sign-in of a new PC: authenticate on the server, link this PC to the shop, download the accounts. */
    public function provision(string $email, string $password): void
    {
        $url = $this->url();
        $installId = SyncService::get('install_id');

        if (! $installId) {
            $installId = (string) Str::uuid();
            SyncService::put('install_id', $installId);
        }

        try {
            $res = Http::acceptJson()->timeout(20)->post($url.'/api/auth/login', [
                'email' => $email,
                'password' => $password,
                'install_id' => $installId,
                'device_name' => gethostname() ?: 'POS',
            ]);
        } catch (ConnectionException) {
            throw new RuntimeException(__('Cannot reach the server. Check your internet connection and try again.'));
        }

        if (! $res->successful()) {
            throw new RuntimeException($res->json('message') ?: __('Sign-in failed (HTTP :status).', ['status' => $res->status()]));
        }

        SyncService::put('sync_url', $url);
        SyncService::put('sync_token', Crypt::encryptString($res->json('token')));
        SyncService::put('shop_code', $res->json('shop.code'));
        DeviceIdentity::apply($res->json('device'));

        $this->apply($res->json('users', []));

        $this->applyPermissions($res->json());
    }

    /** Download the shop's accounts (device token). Best effort: callers may ignore failures when offline. */
    public function pull(): void
    {
        $token = SyncService::get('sync_token');

        if (! $token) {
            return;
        }

        $res = Http::withToken(Crypt::decryptString($token))->acceptJson()->timeout(10)
            ->get($this->url().'/api/auth/accounts');

        if ($res->successful()) {
            DeviceIdentity::apply($res->json('device'));

            $this->apply($res->json('users', []));

            $this->applyPermissions($res->json());
        }
    }

    public function create(User $actor, string $actorPassword, array $data): User
    {
        $res = $this->call('post', '/api/accounts', $actor, $actorPassword, $data);

        return $this->store($res->json('user'));
    }

    public function update(User $actor, string $actorPassword, User $target, array $data): User
    {
        $res = $this->call('put', '/api/accounts/'.$target->uuid, $actor, $actorPassword, $data);

        return $this->store($res->json('user'));
    }

    /**
     * The signed-in person changes their own name, phone and / or password. The server keeps the account, so
     * it is changed there first: a change made only on this PC would be undone by the next sync.
     */
    public function updateOwn(User $user, string $currentPassword, array $data): User
    {
        if (! SyncService::get('sync_token')) {
            $user->update($data);   // not linked to a server: this PC's copy is the only one

            return $user;
        }

        return $this->store($this->call('put', '/api/account/profile', $user, $currentPassword, $data, [
            401 => __('The server did not accept your current password. It may have been changed on another PC: sign out, sign in again and retry.'),
            404 => __('The server is not updated yet, so your profile cannot be changed. Please contact support.'),
        ])->json('user'));
    }

    private function call(string $method, string $path, User $actor, string $password, array $data, array $messages = []): Response
    {
        try {
            $res = Http::acceptJson()->timeout(20)->{$method}($this->url().$path, $data + [
                'actor_email' => $actor->email,
                'actor_password' => $password,
            ]);
        } catch (ConnectionException) {
            throw new RuntimeException(__('An internet connection is required to create or edit accounts.'));
        }

        if ($res->status() === 422 && $res->json('errors')) {
            throw ValidationException::withMessages($res->json('errors'));
        }

        if (! $res->successful()) {
            throw new RuntimeException($messages[$res->status()] ?? $res->json('message') ?: __('The server refused the request (HTTP :status).', ['status' => $res->status()]));
        }

        return $res;
    }

    private function store(array $row): User
    {
        $this->apply([$row]);

        return User::where('uuid', $row['uuid'])->firstOrFail();
    }

    public function setPin(User $actor, string $password, User $target, ?string $pin): void
    {
        $response = $this->call('put', "/api/accounts/{$target->uuid}/pin", $actor, $password, ['pin' => $pin]);

        $this->store($response->json('user'));
    }

    private function apply(array $rows): void
    {
        DB::transaction(function () use ($rows) {
            foreach ($rows as $row) {
                User::applyFromServer($row + ['recovery_code' => null]);

                // Query builder keeps the PIN hash out of table sync.
                if (array_key_exists('pin_hash', $row)) {
                    DB::table('users')->where('uuid', $row['uuid'])->update(['pin_hash' => $row['pin_hash']]);
                }
            }
        });
    }

    /** Super Admin PC only: calls the Super Admin API with this PC's device token. */
    private function superCall(string $method, string $path, array $data = []): Response
    {
        $token = SyncService::get('sync_token');

        if (! $token) {
            throw new RuntimeException(__('This PC is not linked to the server. Sign in again.'));
        }

        try {
            $res = Http::withToken(Crypt::decryptString($token))->acceptJson()->timeout(20)
                ->{$method}($this->url().$path, $data);
        } catch (ConnectionException) {
            throw new RuntimeException(__('An internet connection is required for this action.'));
        }

        if ($res->status() === 422 && $res->json('errors')) {
            throw ValidationException::withMessages($res->json('errors'));
        }

        if (! $res->successful()) {
            throw new RuntimeException($res->json('message') ?: __('The server refused the request (HTTP :status).', ['status' => $res->status()]), $res->status());
        }

        return $res;
    }

    public function shops(): array
    {
        return $this->superCall('get', '/api/super/shops')->json('shops', []);
    }

    /** One part of a client's shop, read only (see ShopViewController). */
    public function shopView(int $shopId, string $section, array $filters): array
    {
        return $this->lookAt("/api/super/shops/{$shopId}/view/{$section}", $filters);
    }

    public function shopSale(int $shopId, string $uuid): array
    {
        return $this->lookAt("/api/super/shops/{$shopId}/view/sale/{$uuid}");
    }

    private function lookAt(string $path, array $filters = []): array
    {
        try {
            $data = $this->superCall('get', $path, array_filter($filters, fn ($v) => $v !== null && $v !== ''))->json();
        } catch (RuntimeException $e) {
            // A server from before this feature does not know the address
            throw $e->getCode() === 404 && str_contains($e->getMessage(), 'route')
                ? new RuntimeException(__('The server is not updated yet, so shops cannot be opened. Please update the server first.'))
                : $e;
        }

        if (! is_array($data) || ! isset($data['shop'])) {
            throw new RuntimeException(__('The server sent an answer that could not be read. Please try again.'));
        }

        return $data;
    }

    /**
     * Demo records for testing, into a shop (see the demo:shop command).
     *
     * @param  array<string, string>  $accounts  uuid => code of this PC's default accounts (Till, Bank...)
     * @return list<array{uuid: string, reason: string}> what the server refused
     */
    public function sendDemo(int $shopId, string $table, string $userUuid, array $accounts, array $rows): array
    {
        return $this->superCall('post', "/api/super/shops/{$shopId}/demo", ['table' => $table, 'user_uuid' => $userUuid, 'accounts' => $accounts, 'upserts' => $rows])->json('rejected', []);
    }

    /** @return array{removed: int, more: bool} one part of them; called again while there is more */
    public function removeDemo(int $shopId): array
    {
        return $this->superCall('delete', "/api/super/shops/{$shopId}/demo")->json();
    }

    public function createShop(array $data): void
    {
        $this->superCall('post', '/api/super/shops', $data);
    }

    public function toggleShop(int $shopId): void
    {
        $this->superCall('post', "/api/super/shops/{$shopId}/toggle");
    }

    public function resetShopPassword(int $shopId, string $password): void
    {
        $this->superCall('put', "/api/super/shops/{$shopId}/password", ['password' => $password]);
    }

    public function savePermissions(array $rows): void
    {
        $this->superCall('put', '/api/super/permissions', ['rows' => $rows]);
    }

    public function resetPermissions(?string $role): void
    {
        $this->superCall('post', '/api/super/permissions/reset', ['role' => $role]);
    }

    /** The server is the source of truth: replace the local role_permissions with its copy. */
    private function applyPermissions(mixed $payload): void
    {
        if (! is_array($payload) || ! array_key_exists('permissions', $payload)) {
            return;
        }

        $now = now();
        $rows = collect($payload['permissions'])->map(fn ($p) => [
            'role' => $p['role'],
            'permission' => $p['permission'],
            'allowed' => (bool) $p['allowed'],
            'created_at' => $now,
            'updated_at' => $now,
        ])->all();

        DB::transaction(function () use ($rows) {
            DB::table('role_permissions')->delete();

            if ($rows) {
                DB::table('role_permissions')->insert($rows);
            }
        });
    }

    private function url(): string
    {
        $url = rtrim((string) (SyncService::get('sync_url') ?: config('sync.url')), '/');

        if ($url === '') {
            throw new RuntimeException(__('SYNC_SERVER_URL is not set in this app.'));
        }

        return $url;
    }
}
