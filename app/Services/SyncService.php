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
    // The order matters: products need their category/brand/unit first
    public const MODELS = [
        'units'      => Unit::class,
        'categories' => Category::class,
        'subcategories' => \App\Models\Subcategory::class,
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
        'expense_categories' => \App\Models\ExpenseCategory::class,
        'suppliers'          => \App\Models\Supplier::class,
        'supplier_ledger'    => \App\Models\SupplierLedger::class,   // after suppliers: each line needs its supplier
        'purchases'             => \App\Models\Purchase::class,
        'purchase_items'        => \App\Models\PurchaseItem::class,
        'purchase_returns'      => \App\Models\PurchaseReturn::class,
        'purchase_return_items' => \App\Models\PurchaseReturnItem::class,
        'purchase_orders'       => \App\Models\PurchaseOrder::class,
        'purchase_order_items'  => \App\Models\PurchaseOrderItem::class,
        'purchase_requests'     => \App\Models\PurchaseRequest::class,
        'stock_adjustments'     => \App\Models\StockAdjustment::class,
        'price_changes'         => \App\Models\PriceChange::class,
        'discount_rules'        => \App\Models\DiscountRule::class,
        'timed_prices'          => \App\Models\TimedPrice::class,
        'company_schemes'       => \App\Models\CompanyScheme::class,
        'scheme_claims'         => \App\Models\SchemeClaim::class,
        'ledger_heads'          => \App\Models\LedgerHead::class,
        'journal_entries'       => \App\Models\JournalEntry::class,
        'account_notes'         => \App\Models\AccountNote::class,
        'cheques'               => \App\Models\Cheque::class,
        'activity_logs'         => \App\Models\ActivityLog::class,
        'held_bill_records'     => \App\Models\HeldBillRecord::class,
        'staff_messages'        => \App\Models\StaffMessage::class,
    ];

    public const LOCK = 'sync-run';

    private ?\Illuminate\Contracts\Cache\Lock $lock = null;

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

    if (! app()->runningInConsole()) {
        @set_time_limit(600);   // a stop at 30 seconds in the middle would leave the lock behind
    }

    $this->lock = $lock = Cache::lock(self::LOCK, 120);
    if (! $lock->get()) {
        return ['status' => 'busy'];
    }

    try {
        try {
            $client()->timeout(5)->get('ping')->throw();
        } catch (\Illuminate\Http\Client\RequestException $e) {
            // 401 = this device is not approved yet (or was disabled)
            if ($e->response->status() === 401) {
                return ['status' => 'not_approved'];
            }

            // Reached, but it cannot work right now: that is not "no internet"
            return ['status' => 'error', 'message' => 'The server has a problem (HTTP ' . $e->response->status() . '). Your data is safe and will upload later.'];
        } catch (\Throwable) {
            return ['status' => 'offline']; // no net/server: quietly go back
        }

        // Keep the local copy of the shop's accounts current (best effort).
        try {
            app(\App\Services\ServerAccounts::class)->pull();
            } catch (\Throwable) {
        }

        $sent      = 0;
        $pushError = null;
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

                $lock->refresh(120);
                $rejected = [];
                try {
                    $res = $client()->post('push', compact('table', 'upserts', 'deletes'))->throw();
                    $rejected = collect($res->json('rejected', []))
                        ->filter(fn ($x) => ! empty($x['uuid']))
                        ->pluck('reason', 'uuid')
                        ->all(); // [uuid => reason]
                } catch (\Throwable $e) {
                    // The server has not been updated yet and does not know this table: not a problem of
                    // these records. They wait, and go up once the server is updated.
                    if (self::unknownTable($e)) {
                        continue 2;
                    }

                    DB::table('sync_queue')->whereIn('id', $items->pluck('id'))->update([
                        'tries'      => DB::raw('tries + 1'),
                        'last_error' => substr($e->getMessage(), 0, 250),
                    ]);
                    // An upload problem must not stop the download: new products still have to reach this PC.
                    $pushError ??= $e->getMessage();

                    // No connection: the next tables would fail the same way, stop here.
                    if ($e instanceof \Illuminate\Http\Client\ConnectionException) {
                        break 2;
                    }

                    // The server refused this one table: carry on with the others (products must still
                    // upload even when, say, units fail). The failed batch is retried on the next sync.
                    continue 2;
                }

                self::noteImages($table, $upserts);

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

        $pictures = $this->pushImages($client);

        self::put('last_sync_at', now()->toDateTimeString());

        return ['status' => $pushError === null ? 'ok' : 'error', 'sent' => $sent, 'received' => $received, 'pictures' => $pictures]
            + ($pushError !== null ? ['message' => $pushError] : [])
            + ($pullError !== null ? ['pull_error' => $pullError] : []);
    } finally {
        $lock->release();
    }
}

    private static function unknownTable(\Throwable $e): bool
    {
        return $e instanceof \Illuminate\Http\Client\RequestException
            && $e->response->status() === 422
            && $e->response->json('errors.table') !== null;
    }

    /** After this many quick attempts a waiting record is marked "stuck" (shown on the sync page and the warning bar). */
    public const DEFER_LIMIT = 30;

    /** A stuck record is not abandoned: it is tried again this often, so it heals once the cause is fixed. */
    public const STUCK_RETRY_MINUTES = 10;

    /** After this many failed tries, a record whose parent the server does not have is stored with a stand-in parent. */
    public const PARENT_FALLBACK_TRIES = 3;

    /**
     * Download and apply what the shop's other PCs changed since the last pull.
     * Returns how many records were applied. Safe to call again at any time.
     */
    public function pull(?\Closure $client = null, int $maxPages = 20): int
    {
        $client ??= $this->client() ?? throw new \RuntimeException('Sync is not set up in this app.');

        $images  = [];
        $applied = $this->retryDeferred($images, $client);
        $cursor  = (int) (self::get('pull_cursor') ?: 0);
        $order   = array_flip(array_keys(self::MODELS));

        for ($page = 0; $page < $maxPages; $page++) {
            $res     = $client()->get('changes', ['after' => $cursor, 'limit' => 200])->throw()->json();
            $changes = $res['changes'] ?? [];

            // Parents before children: categories before products, sales before their items...
            usort($changes, fn (array $a, array $b) => [$order[$a['table']] ?? 99, $a['id'] ?? 0]
                <=> [$order[$b['table']] ?? 99, $b['id'] ?? 0]);

            $this->lock?->refresh(120);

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
    public function applyChange(array $change, array &$images = [], bool $fallbackParents = false): bool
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

                DB::transaction(fn () => $class::applyFromServer($row, true, $fallbackParents));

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
    private function retryDeferred(array &$images, ?\Closure $client = null): int
    {
        $order   = array_flip(array_keys(self::MODELS));
        $applied = 0;

        $waiting = DB::table('sync_deferred')
            ->where(fn ($q) => $q->where('tries', '<', self::DEFER_LIMIT)
                ->orWhere('updated_at', '<=', now()->subMinutes(self::STUCK_RETRY_MINUTES)))
            ->orderBy('id')->get()
            ->sortBy(fn ($r) => $order[$r->table_name] ?? 99);

        foreach ($waiting as $row) {
            $change = json_decode($row->payload, true);

            // "Waiting for Unit ...": ask the server for that parent directly instead of waiting for the feed.
            $goneForGood = false;

            if ($client && $row->last_error) {
                $goneForGood = $this->fetchMissingParent($client, $row->last_error, $images);
            }

            // The server itself does not have the parent (it never arrived there, or was deleted): do not
            // keep the record invisible for ever.
            $fallback = $goneForGood && $row->tries >= self::PARENT_FALLBACK_TRIES;

            if (is_array($change) && $this->applyChange($change, $images, $fallback)) {
                $applied++;
            }
        }

        return $applied;
    }

    /** Fetch the parent named in a "Waiting for Unit <uuid> to arrive" error from the server and store it. True when the server confirmed it does not have it. */
    private function fetchMissingParent(\Closure $client, string $error, array &$images): bool
    {
        if (! preg_match('/^Waiting for (\w+) ([0-9a-f-]{36})/i', $error, $m)) {
            return false;
        }

        $table = null;

        foreach (self::MODELS as $name => $class) {
            if (class_basename($class) === $m[1]) {
                $table = $name;
                break;
            }
        }

        if ($table === null) {
            return false;
        }

        try {
            $res = $client()->get('record', ['table' => $table, 'uuid' => $m[2]]);
        } catch (\Throwable) {
            return false;   // offline: the next pull tries again
        }

        if ($res->successful() && is_array($res->json('row'))) {
            $this->applyChange(['table' => $table, 'uuid' => $m[2], 'action' => 'upsert', 'row' => $res->json('row')], $images);

            return false;
        }

        // Only the server's own answer counts. Any other failure proves nothing, and neither does a 404 from
        // a server that does not have this route yet (its message is different).
        return $res->status() === 404 && $res->json('message') === 'Not on the server.';
    }

    /**
     * Upload the catalogue (units, categories, sub categories, brands, products) again, parents first. For the office PC that
     * holds the real data when other PCs are missing some of it. A counter PC queues nothing (see queue()).
     */
    public static function requeueCatalogue(): int
    {
        $count = 0;
        self::put('sent_images', null);   // the pictures too

        foreach (['units', 'categories', 'subcategories', 'brands', 'products'] as $table) {
            foreach (self::MODELS[$table]::query()->whereNotNull('uuid')->pluck('uuid') as $uuid) {
                self::queue($table, $uuid, 'upsert');
                $count++;
            }
        }

        return $count;
    }

    /** @return array{last_pull: ?string, waiting: int, stuck: int, errors: list<array{table: string, error: ?string, tries: int}>} */
    public static function pullStatus(): array
    {
        return [
            'last_pull' => self::get('last_pull_at'),
            'waiting'   => DB::table('sync_deferred')->where('tries', '<', self::DEFER_LIMIT)->count(),
            'stuck'     => DB::table('sync_deferred')->where('tries', '>=', self::DEFER_LIMIT)->count(),
            'errors'    => DB::table('sync_deferred')->orderByDesc('updated_at')->limit(5)
                ->get(['table_name', 'last_error', 'tries'])
                ->map(fn ($r) => ['table' => $r->table_name, 'error' => $r->last_error, 'tries' => (int) $r->tries])
                ->all(),
        ];
    }

    /**
     * Everything that is not syncing right now, for the warning bar. It is meant for every user, so a
     * cashier sees it too (the sync page itself is for administrators only).
     *
     * @return array{count: int, download: int, upload: int, errors: list<string>}
     */
    public static function problems(): array
    {
        $download = DB::table('sync_deferred')->count();
        $upload   = DB::table('sync_queue')->where('tries', '>=', 10)->count();

        $errors = DB::table('sync_deferred')->whereNotNull('last_error')->orderByDesc('updated_at')->limit(3)
            ->get(['table_name', 'last_error'])
            ->map(fn ($r) => $r->table_name . ': ' . $r->last_error)
            ->all();

        if ($upload > 0) {
            $row = DB::table('sync_queue')->where('tries', '>=', 10)->whereNotNull('last_error')
                ->orderByDesc('updated_at')->first(['table_name', 'last_error']);

            if ($row) {
                $errors[] = $row->table_name . ': ' . $row->last_error;
            }
        }

        return ['count' => $download + $upload, 'download' => $download, 'upload' => $upload, 'errors' => $errors];
    }

    /** Give every waiting / stuck / failed record a fresh start (the "Retry" button). */
    public static function resetStuck(): void
    {
        DB::table('sync_deferred')->update(['tries' => 0, 'updated_at' => now()]);

        DB::table('sync_queue')->where('tries', '>=', 10)->update(['tries' => 0, 'last_error' => null]);
    }

    /** Pictures the server already has from this PC. Starts empty again when the PC is linked anew. */
    private static function sentImages(): array
    {
        $saved = json_decode((string) self::get('sent_images'), true);

        return ($saved['link'] ?? null) === self::linkKey() ? (array) ($saved['paths'] ?? []) : [];
    }

    private static function linkKey(): string
    {
        return md5(self::get('sync_url') . '|' . self::get('sync_token'));
    }

    /** @return array<string, array{string, string}> picture => [table, uuid of its record], not on the server yet */
    private static function waitingImages(): array
    {
        return (array) json_decode((string) self::get('waiting_images'), true);
    }

    /** These records went up; their pictures follow at the end of the sync (each new picture has a new name, so once). */
    private static function noteImages(string $table, array $rows): void
    {
        $column = self::IMAGE_COLUMNS[$table] ?? null;
        $new    = [];

        foreach ($column ? $rows : [] as $row) {
            if (! empty($row[$column])) {
                $new[$row[$column]] = [$table, $row['uuid']];
            }
        }

        if ($new = array_diff_key($new, array_flip(self::sentImages()))) {
            self::put('waiting_images', json_encode($new + self::waitingImages()));
        }
    }

    /**
     * Pictures go last and only for a while: on a slow line one takes many seconds, and bills and stock must
     * never wait for them. What is left goes with the next sync. Returns how many are still waiting.
     */
    private function pushImages(\Closure $client): int
    {
        $waiting = self::waitingImages();
        $until   = microtime(true) + (app()->runningInConsole() ? 45 : 10);
        $disk    = Storage::disk('public');

        foreach ($waiting as $image => [$table, $uuid]) {
            if (microtime(true) > $until) {
                break;
            }

            $this->lock?->refresh(120);

            if ($disk->exists($image)) {
                try {
                    $client()->timeout(60)->attach('file', $disk->get($image), basename($image))
                        ->post('image', ['path' => $image])->throw();
                } catch (\Throwable $e) {
                    // The server does not want this file (too big, not a picture): asking again would not help
                    $refused = $e instanceof \Illuminate\Http\Client\RequestException && in_array($e->response->status(), [413, 422], true);

                    if (! $refused) {
                        break;   // the line or the server: the next sync goes on from here
                    }

                    report($e);
                }

                self::put('sent_images', json_encode(['link' => self::linkKey(), 'paths' => [...self::sentImages(), $image]]));
                self::queue($table, $uuid, 'upsert');   // the other PCs fetch a picture when its record changes
            }

            unset($waiting[$image]);
            self::put('waiting_images', json_encode($waiting));
        }

        return count($waiting);
    }

        public function restoreWithLogin(string $email, string $password, ?int $deviceId = null): array
{
    $url = rtrim((string) (self::get('sync_url') ?: config('sync.url')), '/');
    $key = config('sync.enroll_key');
    if (! $url || ! $key) {
        throw new \RuntimeException('Server URL is not configured in this app.');
    }

    // Was a request sent before? It may be approved by now.
    if (self::get('sync_token') && self::get('install_id') && ($client = $this->client())) {
        $approved = false;
        try {
            $client()->timeout(5)->get('ping')->throw();
            $approved = true;
        } catch (\Throwable) {
            // not approved yet: a new request is sent below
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

    // The server keeps the request pending until an administrator approves it
    if ($res->json('status') === 'pending') {
        throw new \RuntimeException('The request has been sent. Press Restore again after an administrator approves it.');
    }

    $this->restore();

    return ['status' => 'ok'];
}

    public function restore(): void
    {
        $client = $this->client() ?? throw new \RuntimeException('Server URL or token is missing.');
        $images = [];

        // All or nothing: if it breaks halfway nothing is saved, and it can be tried again
        DB::transaction(function () use ($client, &$images) {
            foreach (self::MODELS as $table => $class) {
                $after = 0;
                do {
                    try {
                        $res = $client()->get('pull', ['table' => $table, 'after' => $after])->throw()->json();
                    } catch (\Illuminate\Http\Client\RequestException $e) {
                        if (self::unknownTable($e)) {
                            break;   // an older server has nothing of this kind to give back
                        }
                        throw $e;
                    }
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
        // Never trust a path that came over the network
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
            // one missing photo must not stop the restore
        }
    }
}