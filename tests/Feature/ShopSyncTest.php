<?php

namespace Tests\Feature;

use App\Models\CashSession;
use App\Models\Category;
use App\Models\Product;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\StockMovement;
use App\Models\Unit;
use App\Models\User;
use App\Services\CashSessionService;
use App\Services\CashSummaryService;
use App\Services\ReturnService;
use App\Services\SaleService;
use App\Services\SyncService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/** Shop-wide two-way sync: stock movements, ownership, pulling the other PCs' changes, per-PC cash drawer. */
class ShopSyncTest extends TestCase
{
    use RefreshDatabase;

    private function unit(): Unit
    {
        return Unit::query()->first()
            ?? Unit::forceCreate(['name' => 'Piece', 'short_name' => 'pc', 'is_active' => true]);
    }

    private function product(float $quantity = 0, string $name = 'Biscuit'): Product
    {
        $category = Category::firstOrCreate(['name' => 'Food'], ['slug' => 'food', 'is_active' => true]);

        return Product::create([
            'name' => $name, 'barcode' => Str::random(8), 'category_id' => $category->id,
            'unit_id' => $this->unit()->id, 'purchase_price' => 60, 'selling_price' => 100,
            'quantity' => $quantity, 'alert_quantity' => 2, 'is_active' => true,
        ]);
    }

    private function sell(Product $product, int $qty = 1, string $method = 'cash'): Sale
    {
        return app(SaleService::class)->create([
            'items' => [['product_id' => $product->id, 'quantity' => $qty]],
            'paid' => 100 * $qty,
            'payment_method' => $method,
        ], null);
    }

    private function connect(): void
    {
        SyncService::put('sync_url', 'https://shop.test');
        SyncService::put('sync_token', Crypt::encryptString('token'));
    }

    private function movementRow(Product $product, float $quantity, string $type = 'adjustment'): array
    {
        return [
            'uuid' => (string) Str::uuid(), 'product_uuid' => $product->uuid, 'user_uuid' => null,
            'type' => $type, 'quantity' => $quantity, 'ref_type' => null, 'ref_uuid' => null, 'note' => null,
            'moved_at' => now()->toDateTimeString(),
            'created_at' => now()->toDateTimeString(), 'updated_at' => now()->toDateTimeString(),
        ];
    }

    // ------------------------------------------------------------------ stock movements

    public function test_every_stock_change_is_written_as_a_movement(): void
    {
        $product = $this->product(10);

        $product->quantity = 15;
        $product->save();

        $movements = StockMovement::query()->where('product_id', $product->id)->orderBy('id')->get();

        $this->assertSame(['opening', 'adjustment'], $movements->pluck('type')->all());
        $this->assertSame([10.0, 5.0], $movements->map(fn ($m) => (float) $m->quantity)->all());
        $this->assertSame(15.0, (float) $movements->sum('quantity'));
    }

    public function test_a_sale_and_a_return_write_movements_with_their_reference(): void
    {
        $product = $this->product(10);
        $sale = $this->sell($product, 2);

        $item = SaleItem::query()->where('sale_id', $sale->id)->firstOrFail();
        $return = app(ReturnService::class)->create($sale, [
            'items' => [['sale_item_id' => $item->id, 'quantity' => 1, 'restock' => true]],
            'refund_method' => 'cash',
        ], null);

        $sold = StockMovement::query()->where('type', 'sale')->firstOrFail();
        $returned = StockMovement::query()->where('type', 'return')->firstOrFail();

        $this->assertSame(-2.0, (float) $sold->quantity);
        $this->assertSame($sale->uuid, $sold->ref_uuid);
        $this->assertSame(1.0, (float) $returned->quantity);
        $this->assertSame($return->uuid, $returned->ref_uuid);
        $this->assertSame(9.0, (float) $product->fresh()->quantity);
    }

    public function test_a_movement_from_another_pc_is_applied_to_the_stock_exactly_once(): void
    {
        $product = $this->product(10);
        $row = $this->movementRow($product, 5);
        $before = StockMovement::query()->count();

        StockMovement::applyFromServer($row, true);
        StockMovement::applyFromServer($row, true);   // the same movement arriving twice

        $this->assertSame(15.0, (float) $product->fresh()->quantity);
        $this->assertSame($before + 1, StockMovement::query()->count());
    }

    public function test_the_stock_of_a_product_is_never_uploaded_as_a_number(): void
    {
        $this->assertNotContains('quantity', Product::SYNC_COLUMNS);
    }

    // ------------------------------------------------------------------ ownership and numbers

    public function test_a_counter_pc_does_not_queue_master_data_but_still_queues_its_sales(): void
    {
        SyncService::put('device_role', 'counter');

        $product = $this->product(5);
        $this->sell($product);

        $queued = DB::table('sync_queue')->pluck('table_name')->unique()->all();

        $this->assertNotContains('products', $queued);
        $this->assertNotContains('categories', $queued);
        $this->assertContains('sales', $queued);
        $this->assertContains('stock_movements', $queued);
    }

    public function test_an_office_pc_queues_master_data(): void
    {
        SyncService::put('device_role', 'office');

        Category::create(['name' => 'Drinks', 'slug' => 'drinks', 'is_active' => true]);

        $this->assertTrue(DB::table('sync_queue')->where('table_name', 'categories')->exists());
    }

    public function test_document_numbers_carry_the_code_of_the_pc(): void
    {
        SyncService::put('device_code', 'B');

        $sale = $this->sell($this->product(5));

        $this->assertStringStartsWith('INV-B-'.now()->format('Ymd').'-', $sale->invoice_no);
    }

    // ------------------------------------------------------------------ pulling

    public function test_pull_applies_changes_parents_first_and_remembers_where_it_stopped(): void
    {
        $this->connect();

        $unit = (string) Str::uuid();
        $cat = (string) Str::uuid();
        $prod = (string) Str::uuid();
        $now = now()->toDateTimeString();

        // The feed delivers the product BEFORE its category and unit: pull must sort that out.
        Http::fake(['shop.test/api/sync/changes*' => Http::response([
            'changes' => [
                ['id' => 1, 'table' => 'products', 'uuid' => $prod, 'action' => 'upsert', 'row' => [
                    'uuid' => $prod, 'name' => 'Juice', 'sku' => null, 'barcode' => '999', 'purchase_price' => 40,
                    'selling_price' => 60, 'alert_quantity' => 2, 'description' => null, 'image' => null,
                    'is_active' => 1, 'category_uuid' => $cat, 'brand_uuid' => null, 'unit_uuid' => $unit,
                    'created_at' => $now, 'updated_at' => $now,
                ]],
                ['id' => 2, 'table' => 'categories', 'uuid' => $cat, 'action' => 'upsert', 'row' => [
                    'uuid' => $cat, 'name' => 'Drinks', 'slug' => 'drinks', 'is_active' => 1,
                    'created_at' => $now, 'updated_at' => $now,
                ]],
                ['id' => 3, 'table' => 'units', 'uuid' => $unit, 'action' => 'upsert', 'row' => [
                    'uuid' => $unit, 'name' => 'Bottle', 'short_name' => 'btl', 'is_active' => 1,
                    'created_at' => $now, 'updated_at' => $now,
                ]],
            ],
            'last_id' => 3,
            'more' => false,
        ])]);

        $queuedBefore = DB::table('sync_queue')->count();

        $applied = app(SyncService::class)->pull();

        $product = Product::query()->where('uuid', $prod)->firstOrFail();

        $this->assertSame(3, $applied);
        $this->assertSame('Drinks', $product->category->name);
        $this->assertSame('Bottle', $product->unit->name);
        $this->assertSame('3', SyncService::get('pull_cursor'));
        $this->assertSame($queuedBefore, DB::table('sync_queue')->count(), 'Downloaded rows must not be uploaded again.');
    }

    public function test_a_change_that_arrives_before_its_parent_waits_and_is_applied_later(): void
    {
        $this->connect();

        $uuid = (string) Str::uuid();
        $ghost = new Product;
        $ghost->uuid = (string) Str::uuid();          // a product that has not been downloaded yet
        $change = [
            'table' => 'stock_movements', 'uuid' => $uuid, 'action' => 'upsert',
            'row' => $this->movementRow($ghost, 7) + [],
        ];
        $change['row']['uuid'] = $uuid;

        $this->assertFalse(app(SyncService::class)->applyChange($change));
        $this->assertSame(1, DB::table('sync_deferred')->count());

        // The product arrives, then the next pull retries the waiting movement.
        $product = Product::forceCreate([
            'uuid' => $ghost->uuid, 'name' => 'Late', 'barcode' => 'L1', 'category_id' => $this->product()->category_id,
            'unit_id' => $this->unit()->id, 'purchase_price' => 1, 'selling_price' => 2,
            'quantity' => 0, 'alert_quantity' => 1, 'is_active' => true,
        ]);

        Http::fake(['shop.test/api/sync/changes*' => Http::response(['changes' => [], 'last_id' => 0, 'more' => false])]);
        app(SyncService::class)->pull();

        $this->assertSame(7.0, (float) $product->fresh()->quantity);
        $this->assertSame(0, DB::table('sync_deferred')->count());
    }

    // ------------------------------------------------------------------ one cash drawer per PC

    public function test_a_day_opened_on_another_pc_does_not_block_this_pc(): void
    {
        $uuid = (string) Str::uuid();
        $now = now()->toDateTimeString();

        CashSession::applyFromServer([
            'uuid' => $uuid, 'opened_by_uuid' => null, 'closed_by_uuid' => null, 'opened_at' => $now, 'closed_at' => null,
            'status' => 'open', 'opening_cash' => 500, 'opening_note' => null, 'cash_sales' => 0, 'customer_payments' => 0,
            'payments_reversed' => 0, 'cash_refunds' => 0, 'cash_in' => 0, 'cash_out' => 0, 'expected_cash' => 0,
            'counted_cash' => null, 'difference' => null, 'closing_note' => null,
            'created_at' => $now, 'updated_at' => $now,
        ], true);

        $this->assertNull(CashSession::current(), "The other PC's open day is not this PC's day.");

        $own = app(CashSessionService::class)->open(100, null);

        $this->assertSame($own->id, CashSession::current()?->id);
    }

    public function test_this_pcs_drawer_ignores_sales_that_came_from_another_pc(): void
    {
        $product = $this->product(20);
        $session = app(CashSessionService::class)->open(100, null);

        $this->sell($product, 1);                              // done here: counted
        $remote = $this->sell($product, 2);                    // pretend this one came from the other PC
        DB::table('sales')->where('id', $remote->id)->update(['is_remote' => true]);

        $summary = app(CashSummaryService::class)->forSession($session);

        $this->assertSame(100.0, $summary['cash_sales']);
        $this->assertSame(200.0, $summary['expected']);
    }

    private function dayFromOtherPc(string $status = 'open', ?string $uuid = null, ?string $openerUuid = null): string
    {
        $uuid ??= (string) Str::uuid();
        $now = now()->toDateTimeString();

        CashSession::applyFromServer([
            'uuid' => $uuid, 'opened_by_uuid' => $openerUuid, 'closed_by_uuid' => null, 'opened_at' => $now,
            'closed_at' => $status === 'closed' ? $now : null, 'status' => $status, 'opening_cash' => 500, 'opening_note' => null,
            'cash_sales' => 0, 'customer_payments' => 0, 'payments_reversed' => 0, 'cash_refunds' => 0, 'cash_in' => 0,
            'cash_out' => 0, 'expected_cash' => 0, 'counted_cash' => $status === 'closed' ? 500 : null,
            'difference' => $status === 'closed' ? 0 : null, 'closing_note' => null, 'created_at' => $now, 'updated_at' => $now,
        ], true);

        return $uuid;
    }

    public function test_a_day_opened_on_another_pc_lets_this_pc_sell_with_its_own_drawer(): void
    {
        config(['pos.require_open_day' => true]);
        $product = $this->product(20);
        $cashier = User::factory()->create(['name' => 'Asad Cashier', 'role' => 'cashier']);
        $admin = User::factory()->create(['role' => 'admin']);
        $uuid = $this->dayFromOtherPc('open', null, $cashier->uuid);

        $this->actingAs($admin)->get('/cash-drawer')->assertOk()
            ->assertSeeText("The shop's day is open")->assertSeeText('Asad Cashier')->assertSeeText('You can sell on this PC now');
        $this->assertNull(CashSession::current(), 'Only looking at the page opens nothing.');

        $this->actingAs($admin)->postJson(route('pos.checkout'), [
            'items' => [['product_id' => $product->id, 'quantity' => 1]], 'paid' => 100, 'payment_method' => 'cash',
        ])->assertSuccessful();
        $this->sell($product, 1);

        $own = CashSession::current();
        $this->assertSame(1, CashSession::where('is_remote', false)->count(), 'The drawer is started once.');
        $this->assertSame($admin->id, $own->opened_by);
        $this->assertStringContainsString('Asad Cashier', $own->opening_note);
        // The other PC's 500 opening cash is not in this drawer
        $this->assertSame(200.0, app(CashSummaryService::class)->forSession($own)['expected']);
        $this->assertDatabaseHas('cash_sessions', ['uuid' => $uuid, 'status' => 'open', 'is_remote' => true]);

        $this->actingAs($admin)->get('/cash-drawer')->assertOk()->assertSeeText("Close this PC's drawer too");
    }

    public function test_selling_stops_again_when_the_other_pc_closed_the_day(): void
    {
        config(['pos.require_open_day' => true]);
        $product = $this->product(20);
        $uuid = $this->dayFromOtherPc();
        $this->dayFromOtherPc('closed', $uuid);

        $this->expectException(ValidationException::class);
        $this->sell($product, 1);
    }

    // ------------------------------------------------------------------ uploads that failed

    public function test_a_sale_does_not_make_the_product_look_edited(): void
    {
        $product = $this->product(10);
        DB::table('sync_queue')->delete();
        $edited = $product->fresh()->updated_at;

        $this->travel(5)->minutes();
        $this->sell($product);

        $this->assertEquals(9, $product->fresh()->quantity);
        $this->assertEquals($edited, $product->fresh()->updated_at);

        $product->fresh()->update(['selling_price' => 120, 'quantity' => 8]);

        $this->assertTrue($product->fresh()->updated_at->gt($edited));
        $this->assertDatabaseHas('sync_queue', ['table_name' => 'products', 'uuid' => $product->uuid]);
    }

    public function test_a_failed_upload_is_retried_by_itself_without_holding_back_the_others(): void
    {
        $this->connect();
        $good = Category::create(['name' => 'Good', 'slug' => 'good', 'is_active' => true]);
        $bad = Category::create(['name' => 'Bad', 'slug' => 'bad', 'is_active' => true]);
        DB::table('sync_queue')->whereNotIn('uuid', [$good->uuid, $bad->uuid])->delete();
        DB::table('sync_queue')->update(['tries' => SyncService::UPLOAD_LIMIT, 'last_error' => 'HTTP 500']);

        Http::fake([
            '*/api/sync/push' => fn ($request) => in_array($bad->uuid, array_column($request['upserts'], 'uuid'), true)
                ? Http::response(['message' => 'Server Error'], 500)
                : Http::response(['ok' => true, 'rejected' => []]),
            '*/api/sync/changes*' => Http::response(['changes' => [], 'last_id' => 0, 'more' => false]),
            '*' => Http::response(['ok' => true]),
        ]);
        $pushes = fn () => Http::recorded(fn ($r) => str_ends_with($r->url(), '/api/sync/push'))->count();

        app(SyncService::class)->run();
        $this->assertSame(0, $pushes(), 'Failed a moment ago: not yet.');

        $this->travel(SyncService::STUCK_RETRY_MINUTES + 1)->minutes();
        app(SyncService::class)->run();

        $this->assertDatabaseMissing('sync_queue', ['uuid' => $good->uuid]);
        $this->assertDatabaseHas('sync_queue', ['uuid' => $bad->uuid, 'tries' => SyncService::UPLOAD_LIMIT + 1]);
        $this->assertSame(1, SyncService::problems()['upload'], 'Still shown as failed.');

        app(SyncService::class)->run();
        $this->assertSame(2, $pushes(), 'Not again before the time is up.');
    }
}
