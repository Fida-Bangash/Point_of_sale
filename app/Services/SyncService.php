<?php

namespace App\Services;

use App\Models\Brand;
use App\Models\Category;
use App\Models\Customer;
use App\Models\CustomerLedger;
use App\Models\Product;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\SaleReturn;        
use App\Models\SaleReturnItem;
use App\Models\ShopSetting;
use App\Models\Exchange;
use App\Models\MoneyAccount;
use App\Models\StockMovement;
use App\Models\Unit;
use App\Support\DeviceIdentity;
use App\Models\User;
use App\Models\Quotation;
use App\Models\QuotationItem;
use App\Models\AccountEntry;
use App\Models\CashAdjustment;
use App\Models\CashMovement;
use App\Models\CashSession;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

class SyncService
{
    // Order important: products ko category/brand/unit pehle chahiye
    public const MODELS = [
        'units'      => Unit::class,
        'categories' => Category::class,
        'brands'     => Brand::class,
        'products'   => Product::class,
        'stock_movements' => StockMovement::class,
        'users'      => User::class,
        'shop_settings' => ShopSetting::class,
        'customers'     => Customer::class,   
        'sales'         => Sale::class,
        'sale_items'    => SaleItem::class,
        'sale_returns'      => SaleReturn::class,
        'sale_return_items' => SaleReturnItem::class,
        'exchanges'         => Exchange::class,
        'customer_ledger'   => CustomerLedger::class, 
        'quotations'      => Quotation::class,
        'quotation_items' => QuotationItem::class,
        'cash_sessions'   => CashSession::class,   
        'cash_movements'  => CashMovement::class,
        'cash_adjustments' => CashAdjustment::class,
        'money_accounts'  => MoneyAccount::class,
        'account_entries' => AccountEntry::class,
    ];

    public const IMAGE_COLUMNS = ['products' => 'image', 'shop_settings' => 'logo'];

    public static function queue(string $table, string $uuid, string $action): void
    {
        // A counter PC never uploads master data, so it is not even queued.
        if (! DeviceIdentity::pushes($table)) {
            return;
        }

        DB::table('sync_queue')->upsert(
            [['table_name' => $table, 'uuid' => $uuid, 'action' => $action, 'tries' => 0,
              'last_error' => null, 'created_at' => now(), 'updated_at' => now()]],
            ['table_name', 'uuid'],
            ['action', 'tries', 'last_error', 'updated_at']
        );
    }

    public static function get(string $key): ?string
    {
        return DB::table('settings')->where('key', $key)->value('value');
    }

    public static function put(string $key, ?string $value): void
    {
        DB::table('settings')->upsert([['key' => $key, 'value' => $value]], ['key'], ['value']);
    }

    public function saveSettings(string $url, string $token): void
    {
        self::put('sync_url', rtrim($url, '/'));
        self::put('sync_token', Crypt::encryptString($token));
    }

    /** Shop code from SYNC_SHOP_CODE in .env; null when not set. */
    private function shopCode(): ?string
    {
        $code = trim((string) (self::get('shop_code') ?: config('sync.shop_code')));

        return $code !== '' ? strtoupper($code) : null;
    }

    private function client(): ?\Closure
    {
        $url = self::get('sync_url') ?: config('sync.url');
        $enc = self::get('sync_token');
        if (! $url || ! $enc) {
            return null;
        }
        $token = Crypt::decryptString($enc);

        return fn () => Http::withToken($token)->acceptJson()->timeout(20)->baseUrl($url . '/api/sync');
    }

        // First run: register this PC with the server and keep the token it returns
    private function enroll(): bool
    {
        $url = rtrim((string) (self::get('sync_url') ?: config('sync.url')), '/');
        $key = config('sync.enroll_key');
        if (! $url || ! $key) {
            return false;
        }

        $id = self::get('install_id');
        if (! $id) {
            $id = (string) Str::uuid();
            self::put('install_id', $id);
        }

        try {
            $res = Http::withHeaders(['X-Enroll-Key' => $key])
                ->acceptJson()->timeout(10)
                ->post($url . '/api/sync/enroll', array_filter([
                    'install_id' => $id,
                    'name'       => gethostname() ?: 'POS',
                    // Groups the PCs of one shop on the server (optional)
                    'shop_code'  => $this->shopCode(),
                ], fn ($v) => $v !== null && $v !== ''));
        } catch (\Throwable) {
            return false;
        }

        if (! $res->successful()) {
            return false;
        }

        if ($token = $res->json('token')) {
            self::put('sync_token', Crypt::encryptString($token));

            return true;
        }

        // Server knows this id but we never got the token: start over with a new id
        self::put('install_id', null);

        return false;
    }

    public function run(int $maxBatches = 5): array
{
    $client = $this->client();
    if (! $client) {
        if (! $this->enroll() || ! ($client = $this->client())) {
            return ['status' => 'not_configured'];
        }
    }

    $lock = Cache::lock('sync-run', 120);
    if (! $lock->get()) {
        return ['status' => 'busy'];
    }

    try {
        try {
            $client()->timeout(5)->get('ping')->throw();
        } catch (\Illuminate\Http\Client\RequestException $e) {
            // 401 = this device is not approved yet (or was disabled)
            return ['status' => $e->response->status() === 401 ? 'not_approved' : 'offline'];
        } catch (\Throwable) {
            return ['status' => 'offline']; // no net/server: quietly go back
        }

        // Keep the local copy of the shop's accounts current (best effort).
        try {
            app(\App\Services\ServerAccounts::class)->pull();
            } catch (\Throwable) {
        }

        $sent = 0;
        foreach (self::MODELS as $table => $class) {
            for ($i = 0; $i < $maxBatches; $i++) {
                $items = DB::table('sync_queue')->where('table_name', $table)
                    ->where('tries', '<', 10)->orderBy('id')->limit(100)->get();
                if ($items->isEmpty()) {
                    break;
                }

                $upserts = [];
                $deletes = [];
                foreach ($items as $q) {
                    $m = $q->action === 'upsert' ? $class::where('uuid', $q->uuid)->first() : null;
                    if ($m) {
                        $upserts[] = $m->toSync();
                    } else {
                        $deletes[] = $q->uuid;
                    }
                }

                $rejected = [];
                try {
                    $imageColumn = self::IMAGE_COLUMNS[$table] ?? null;
                    if ($imageColumn) {
                        foreach ($upserts as $row) {
                            $this->pushImage($client, $row[$imageColumn] ?? null);
                            }
                        }
                    $res = $client()->post('push', compact('table', 'upserts', 'deletes'))->throw();
                    $rejected = collect($res->json('rejected', []))
                        ->filter(fn ($x) => ! empty($x['uuid']))
                        ->pluck('reason', 'uuid')
                        ->all(); // [uuid => reason]
                } catch (\Throwable $e) {
                    DB::table('sync_queue')->whereIn('id', $items->pluck('id'))->update([
                        'tries'      => DB::raw('tries + 1'),
                        'last_error' => substr($e->getMessage(), 0, 250),
                    ]);
                    return ['status' => 'error', 'message' => $e->getMessage(), 'sent' => $sent];
                }

                foreach ($items as $q) {
    if (array_key_exists($q->uuid, $rejected)) {
        DB::table('sync_queue')->where('id', $q->id)->update([
            'tries'      => 10,
            'last_error' => substr(
                'Rejected: ' . ($rejected[$q->uuid] ?: 'Unknown reason'),
                0,
                250
            ),
        ]);

        continue;
    }

    DB::table('sync_queue')->where('id', $q->id)
        ->where('updated_at', $q->updated_at)
        ->delete();
}
                $sent += $items->count();
            }
        }

        // Download what the shop's other PCs changed. A download problem must not hide a good upload.
        $received  = 0;
        $pullError = null;

        try {
            $received = $this->pull($client);
        } catch (\Throwable $e) {
            $pullError = $e->getMessage();
        }

        self::put('last_sync_at', now()->toDateTimeString());

        return ['status' => 'ok', 'sent' => $sent, 'received' => $received]
            + ($pullError !== null ? ['pull_error' => $pullError] : []);
    } finally {
        $lock->release();
    }
}

    /** After this many failed attempts a waiting record is left alone (it shows as "stuck" on the sync page). */
    public const DEFER_LIMIT = 30;

    /**
     * Download and apply what the shop's other PCs changed since the last pull.
     * Returns how many records were applied. Safe to call again at any time.
     */
    public function pull(?\Closure $client = null, int $maxPages = 20): int
    {
        $client ??= $this->client() ?? throw new \RuntimeException('Sync is not set up in this app.');

        $images  = [];
        $applied = $this->retryDeferred($images);
        $cursor  = (int) (self::get('pull_cursor') ?: 0);
        $order   = array_flip(array_keys(self::MODELS));

        for ($page = 0; $page < $maxPages; $page++) {
            $res     = $client()->get('changes', ['after' => $cursor, 'limit' => 200])->throw()->json();
            $changes = $res['changes'] ?? [];

            // Parents before children: categories before products, sales before their items...
            usort($changes, fn (array $a, array $b) => [$order[$a['table']] ?? 99, $a['id'] ?? 0]
                <=> [$order[$b['table']] ?? 99, $b['id'] ?? 0]);

            foreach ($changes as $change) {
                if ($this->applyChange($change, $images)) {
                    $applied++;
                }
            }

            // Saved after every page: a dropped connection never repeats finished work.
            $cursor = (int) ($res['last_id'] ?? $cursor);
            self::put('pull_cursor', (string) $cursor);

            if (empty($res['more'])) {
                break;
            }
        }

        foreach (array_unique($images) as $image) {
            $this->pullImage($client, $image);
        }

        self::put('last_pull_at', now()->toDateTimeString());

        return $applied;
    }

    /**
     * Apply one change that came from another PC. A record that cannot be stored yet (its parent has not
     * arrived) is parked and retried on the next pull. Returns true when the change was applied.
     *
     * @param  array{table?: string, uuid?: string, action?: string, row?: array|null}  $change
     * @param  list<string>  $images  collects picture paths to download afterwards
     */
    public function applyChange(array $change, array &$images = []): bool
    {
        $table = (string) ($change['table'] ?? '');
        $class = self::MODELS[$table] ?? null;
        $uuid  = $change['uuid'] ?? null;

        if (! $class || ! $uuid) {
            return false;
        }

        try {
            if (($change['action'] ?? 'upsert') === 'delete') {
                $class::where('uuid', $uuid)->first()?->deleteQuietly();
            } else {
                $row = (array) ($change['row'] ?? []);

                if ($row === []) {
                    return false;
                }

                DB::transaction(fn () => $class::applyFromServer($row, true));

                $column = self::IMAGE_COLUMNS[$table] ?? null;

                if ($column && ! empty($row[$column])) {
                    $images[] = $row[$column];
                }
            }
        } catch (\Throwable $e) {
            $this->defer($table, (string) $uuid, $change, $e->getMessage());

            return false;
        }

        // A newer version arrived (or the retry worked): an old parked copy must never be applied later.
        DB::table('sync_deferred')->where('table_name', $table)->where('uuid', $uuid)->delete();

        return true;
    }

    private function defer(string $table, string $uuid, array $change, string $error): void
    {
        $values = ['payload' => json_encode($change), 'last_error' => substr($error, 0, 250), 'updated_at' => now()];

        $updated = DB::table('sync_deferred')->where('table_name', $table)->where('uuid', $uuid)
            ->update($values + ['tries' => DB::raw('tries + 1')]);

        if (! $updated) {
            DB::table('sync_deferred')->insert($values + [
                'table_name' => $table, 'uuid' => $uuid, 'tries' => 1, 'created_at' => now(),
            ]);
        }
    }

    /** @param list<string> $images */
    private function retryDeferred(array &$images): int
    {
        $order   = array_flip(array_keys(self::MODELS));
        $applied = 0;

        $waiting = DB::table('sync_deferred')->where('tries', '<', self::DEFER_LIMIT)->orderBy('id')->get()
            ->sortBy(fn ($r) => $order[$r->table_name] ?? 99);

        foreach ($waiting as $row) {
            $change = json_decode($row->payload, true);

            if (is_array($change) && $this->applyChange($change, $images)) {
                $applied++;
            }
        }

        return $applied;
    }

    /** @return array{last_pull: ?string, waiting: int, stuck: int} */
    public static function pullStatus(): array
    {
        return [
            'last_pull' => self::get('last_pull_at'),
            'waiting'   => DB::table('sync_deferred')->where('tries', '<', self::DEFER_LIMIT)->count(),
            'stuck'     => DB::table('sync_deferred')->where('tries', '>=', self::DEFER_LIMIT)->count(),
        ];
    }

    private function pushImage(\Closure $client, ?string $image): void
    {
        $disk = Storage::disk('public');
        if (! $image || ! $disk->exists($image)) {
            return;
        }
        $client()->attach('file', $disk->get($image), basename($image))
            ->post('image', ['path' => $image])->throw();
    }

        public function restoreWithLogin(string $email, string $password, ?int $deviceId = null): array
{
    $url = rtrim((string) (self::get('sync_url') ?: config('sync.url')), '/');
    $key = config('sync.enroll_key');
    if (! $url || ! $key) {
        throw new \RuntimeException('Server URL is not configured in this app.');
    }

    // Pehle se request bhej chuke hain? Ho sakta hai ab approve ho gayi ho.
    if (self::get('sync_token') && self::get('install_id') && ($client = $this->client())) {
        $approved = false;
        try {
            $client()->timeout(5)->get('ping')->throw();
            $approved = true;
        } catch (\Throwable) {
            // abhi approve nahi hui, neeche naya request jayega
        }
        if ($approved) {
            $this->restore();
            return ['status' => 'ok'];
        }
    }

    $installId = self::get('install_id') ?: (string) Str::uuid();
    self::put('install_id', $installId);

    try {
        $res = Http::withHeaders(['X-Enroll-Key' => $key])
            ->acceptJson()->timeout(20)
            ->post($url . '/api/sync/restore-request', array_filter([
                'email'      => $email,
                'password'   => $password,
                'install_id' => $installId,
                'device_id'  => $deviceId,
            ], fn ($v) => $v !== null));
    } catch (\Throwable) {
        throw new \RuntimeException('Cannot reach the server. Check your internet connection and try again.');
    }

    if (! $res->successful()) {
        throw new \RuntimeException($res->json('message') ?: 'Restore failed (HTTP ' . $res->status() . ').');
    }

    if ($res->json('status') === 'choose') {
        return ['status' => 'choose', 'devices' => $res->json('devices', [])];
    }

    $token = $res->json('token');
    if (! $token) {
        throw new \RuntimeException('The server did not return a token.');
    }

    self::put('sync_url', $url);
    self::put('sync_token', Crypt::encryptString($token));

    // Server ne request pending rakhi hai: administrator approve karega
    if ($res->json('status') === 'pending') {
        throw new \RuntimeException('Request bhej di gayi hai. Administrator ke approve karne ke baad dobara Restore dabayein.');
    }

    $this->restore();

    return ['status' => 'ok'];
}

    public function restore(): void
    {
        $client = $this->client() ?? throw new \RuntimeException('Server URL or token is missing.');
        $images = [];

        // All-or-nothing: agar beech mein toota to kuch save nahi hota, dobara try kar sakte hain
        DB::transaction(function () use ($client, &$images) {
            foreach (self::MODELS as $table => $class) {
                $after = 0;
                do {
                    $res = $client()->get('pull', ['table' => $table, 'after' => $after])->throw()->json();
                    foreach ($res['rows'] as $row) {
                        $class::applyFromServer($row);
                        $imageColumn = self::IMAGE_COLUMNS[$table] ?? null;
                            if ($imageColumn && ! empty($row[$imageColumn])) {
                                $images[] = $row[$imageColumn];
                                    }
                                }
                    $after = $res['last_id'] ?? $after;
                } while (count($res['rows']) >= 200);
            }
        });

        DB::table('sync_queue')->delete();
        
        foreach ($images as $image) {
            $this->pullImage($client, $image);
        }

        self::put('last_sync_at', now()->toDateTimeString());
    }

    private function pullImage(\Closure $client, string $image): void
    {
        // Network se aaya hua path kabhi trust nahi karna
        if (! preg_match('#^(products|shop)/[A-Za-z0-9][A-Za-z0-9._-]*$#', $image)) {
            return;
        }

        $disk = Storage::disk('public');
        if ($disk->exists($image)) {
            return;
        }

        try {
            $res = $client()->get('image', ['path' => $image]);
            if ($res->successful()) {
                $disk->put($image, $res->body());
            }
        } catch (\Throwable) {
            // ek photo na aaye to restore na ruke
        }
    }
}