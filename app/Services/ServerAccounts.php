<?php

namespace App\Services;

use App\Models\User;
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
        $url       = $this->url();
        $installId = SyncService::get('install_id');

        if (! $installId) {
            $installId = (string) Str::uuid();
            SyncService::put('install_id', $installId);
        }

        try {
            $res = Http::acceptJson()->timeout(20)->post($url . '/api/auth/login', [
                'email'       => $email,
                'password'    => $password,
                'install_id'  => $installId,
                'device_name' => gethostname() ?: 'POS',
            ]);
        } catch (ConnectionException) {
            throw new RuntimeException('Cannot reach the server. Check your internet connection and try again.');
        }

        if (! $res->successful()) {
            throw new RuntimeException($res->json('message') ?: 'Sign-in failed (HTTP ' . $res->status() . ').');
        }

        SyncService::put('sync_url', $url);
        SyncService::put('sync_token', Crypt::encryptString($res->json('token')));
        SyncService::put('shop_code', $res->json('shop.code'));

        $this->apply($res->json('users', []));
    }

    /** Download the shop's accounts (device token). Best effort: callers may ignore failures when offline. */
    public function pull(): void
    {
        $token = SyncService::get('sync_token');

        if (! $token) {
            return;
        }

        $res = Http::withToken(Crypt::decryptString($token))->acceptJson()->timeout(10)
            ->get($this->url() . '/api/auth/accounts');

        if ($res->successful()) {
            $this->apply($res->json('users', []));
        }
    }

    public function create(User $actor, string $actorPassword, array $data): User
    {
        $res = $this->call('post', '/api/accounts', $actor, $actorPassword, $data);

        return $this->store($res->json('user'));
    }

    public function update(User $actor, string $actorPassword, User $target, array $data): User
    {
        $res = $this->call('put', '/api/accounts/' . $target->uuid, $actor, $actorPassword, $data);

        return $this->store($res->json('user'));
    }

    private function call(string $method, string $path, User $actor, string $password, array $data): Response
    {
        try {
            $res = Http::acceptJson()->timeout(20)->{$method}($this->url() . $path, $data + [
                'actor_email'    => $actor->email,
                'actor_password' => $password,
            ]);
        } catch (ConnectionException) {
            throw new RuntimeException('An internet connection is required to create or edit accounts.');
        }

        if ($res->status() === 422 && $res->json('errors')) {
            throw ValidationException::withMessages($res->json('errors'));
        }

        if (! $res->successful()) {
            throw new RuntimeException($res->json('message') ?: 'The server refused the request (HTTP ' . $res->status() . ').');
        }

        return $res;
    }

    private function store(array $row): User
    {
        $this->apply([$row]);

        return User::where('uuid', $row['uuid'])->firstOrFail();
    }

    private function apply(array $rows): void
    {
        DB::transaction(function () use ($rows) {
            foreach ($rows as $row) {
                // Recovery codes no longer exist: passwords are managed on the server.
                User::applyFromServer($row + ['recovery_code' => null]);
            }
        });
    }

    private function url(): string
    {
        $url = rtrim((string) (SyncService::get('sync_url') ?: config('sync.url')), '/');

        if ($url === '') {
            throw new RuntimeException('SYNC_SERVER_URL is not set in this app.');
        }

        return $url;
    }
}