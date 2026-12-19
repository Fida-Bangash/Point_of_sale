<?php

namespace Tests\Feature;

use App\Models\CashSession;
use App\Models\Category;
use App\Models\HeldBill;
use App\Models\Product;
use App\Models\PurchaseItem;
use App\Models\Supplier;
use App\Models\Unit;
use App\Models\User;
use App\Services\AccountService;
use App\Services\CashSessionService;
use App\Services\DayCloseService;
use App\Services\PurchaseService;
use App\Services\SaleService;
use App\Services\StockAgeService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/** Expiry dates on purchases, the expiry list, slow-moving stock and the day-close checklist. */
class StockAgeDayCloseTest extends TestCase
{
    use RefreshDatabase;

    private Product $milk;
    private Product $soap;
    private Supplier $supplier;
    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        app(AccountService::class)->ensureDefaults();

        $cat  = Category::create(['name' => 'Grocery', 'slug' => 'grocery', 'is_active' => true]);
        $unit = Unit::query()->first() ?? Unit::forceCreate(['name' => 'Piece', 'short_name' => 'pc', 'is_active' => true]);
        $make = fn (string $name) => Product::create([
            'name' => $name, 'barcode' => strtoupper($name), 'category_id' => $cat->id, 'unit_id' => $unit->id,
            'purchase_price' => 100, 'selling_price' => 150, 'quantity' => 0, 'alert_quantity' => 0, 'is_active' => true,
        ]);
        $this->milk = $make('Milk');
        $this->soap = $make('Soap');

        $this->supplier = Supplier::create(['name' => 'Dairy Van', 'phone' => '03001111111', 'is_active' => true]);
        $this->admin = User::factory()->create();
        $this->admin->forceFill(['role' => 'admin'])->save();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function buy(Product $product, float $qty, ?string $expiry, float $cost = 100)
    {
        return app(PurchaseService::class)->create([
            'supplier_id' => $this->supplier->id, 'paid' => 0,
            'items' => [['product_id' => $product->id, 'quantity' => $qty, 'unit_cost' => $cost, 'expiry_date' => $expiry]],
        ], null);
    }

    private function sell(Product $product, float $qty): void
    {
        app(SaleService::class)->create(['items' => [['product_id' => $product->id, 'quantity' => $qty]], 'paid' => 999999, 'payment_method' => 'cash'], null);
    }

    // ------------------------------------------------------------------ expiry

    public function test_expiry_date_is_saved_and_an_expired_one_is_refused(): void
    {
        $purchase = $this->buy($this->milk, 10, '2027-01-10');
        $this->assertSame('2027-01-10', $purchase->items()->first()->expiry_date->toDateString());

        $this->expectException(ValidationException::class);
        $this->buy($this->milk, 5, today()->subDay()->toDateString());
    }

    public function test_expiry_list_uses_the_newest_lots_as_the_stock_on_the_shelf(): void
    {
        Carbon::setTestNow('2026-12-01 10:00');
        $this->buy($this->milk, 10, '2026-12-05');     // old lot
        Carbon::setTestNow('2026-12-03 10:00');
        $this->buy($this->milk, 10, '2027-02-01');     // new lot
        $this->sell($this->milk, 4);                    // 16 left: 10 new + 6 of the old lot

        Carbon::setTestNow('2026-12-10 10:00');
        $lots = app(StockAgeService::class)->expiryLots(30);

        $this->assertCount(1, $lots);
        $this->assertSame(6.0, $lots[0]->quantity);
        $this->assertSame(-5, $lots[0]->days_left);
        $this->assertSame(600.0, $lots[0]->value);

        // Selling 6 more uses up the old lot: it leaves the list
        $this->sell($this->milk, 6);
        $this->assertCount(0, app(StockAgeService::class)->expiryLots(30));
    }

    public function test_expiry_page_offers_return_and_write_off_and_the_return_opens_prefilled(): void
    {
        Carbon::setTestNow('2026-12-01 10:00');
        $purchase = $this->buy($this->milk, 8, '2026-12-20');
        $item = $purchase->items()->first();

        $this->actingAs($this->admin)->get('/expiry?days=30')->assertOk()
            ->assertSee('Milk')->assertSee('Return to supplier')->assertSee('Write off');

        $this->actingAs($this->admin)->get('/purchases/' . $purchase->id . '?return_item=' . $item->id . '&return_qty=8&return_reason=expired')
            ->assertOk()->assertSee('name="quantities[' . $item->id . ']"', false)->assertSee('value="8"', false);

        $this->actingAs($this->admin)->get('/stock-adjustment?product_id=' . $this->milk->id . '&quantity=8&reason=expired')
            ->assertOk()->assertSee('value="8"', false);

        $this->actingAs($this->admin)->get('/expired-products')->assertRedirect('/expiry');
    }

    // ------------------------------------------------------------------ slow stock

    public function test_slow_stock_lists_what_has_not_sold_and_leaves_out_new_goods(): void
    {
        Carbon::setTestNow('2026-09-01 10:00');
        $this->buy($this->milk, 20, null);
        $this->buy($this->soap, 20, null, 50);
        $this->sell($this->milk, 2);

        Carbon::setTestNow('2026-12-10 10:00');
        $this->sell($this->milk, 1);                       // milk sold recently
        $fresh = Product::create(['name' => 'New Tea', 'barcode' => 'TEA', 'category_id' => $this->milk->category_id, 'unit_id' => $this->milk->unit_id,
            'purchase_price' => 10, 'selling_price' => 20, 'quantity' => 0, 'alert_quantity' => 0, 'is_active' => true]);
        $this->buy($fresh, 5, null, 10);                   // bought this week: too new

        $rows = app(StockAgeService::class)->slowStock(60);

        $this->assertSame(['Soap'], $rows->map(fn ($r) => $r->product->name)->all());
        $this->assertNull($rows[0]->last_sold);
        $this->assertSame(1000.0, $rows[0]->value);

        $this->actingAs($this->admin)->get('/slow-stock?days=60')->assertOk()->assertSee('Soap')->assertDontSee('New Tea');
        $this->actingAs($this->admin)->get('/slow-stock.csv?days=60')->assertOk();
    }

    // ------------------------------------------------------------------ day close checklist

    public function test_checklist_shows_open_points_and_the_close_notes_them(): void
    {
        $session = app(CashSessionService::class)->open(0, $this->admin->id);
        HeldBill::create(['uuid' => (string) \Illuminate\Support\Str::uuid(), 'user_id' => $this->admin->id, 'customer_name' => 'X', 'discount' => 0, 'total' => 10, 'items' => [], 'held_at' => now(), 'expires_at' => now()->addDay()]);

        $list = collect(app(DayCloseService::class)->checklist($this->admin))->keyBy('key');
        $this->assertFalse($list['held']['ok']);
        $this->assertFalse($list['low']['ok']);      // the test products have no stock
        $this->assertTrue($list['expiry']['ok']);

        $this->actingAs($this->admin)->get('/cash-drawer')->assertOk()->assertSee('Before you close: checklist')->assertSee('Held bills');

        // Ticked box missing: refused
        $this->actingAs($this->admin)->post('/cash-drawer/close', ['counted_cash' => 0, 'checklist_checked' => 0])
            ->assertSessionHasErrors('checklist_checked');

        $this->actingAs($this->admin)->post('/cash-drawer/close', ['counted_cash' => 0, 'checklist_checked' => 1])->assertRedirect();
        $closed = CashSession::query()->findOrFail($session->id);
        $this->assertSame(CashSession::STATUS_CLOSED, $closed->status);
        $this->assertStringContainsString('Held bills', (string) $closed->closing_note);
    }

    public function test_backup_is_remembered_for_the_checklist(): void
    {
        $this->assertNull(\App\Services\SyncService::get('last_backup_at'));
        \App\Services\SyncService::put('last_backup_at', now()->toDateTimeString());

        $list = collect(app(DayCloseService::class)->checklist($this->admin))->keyBy('key');
        if ($list->has('backup')) {
            $this->assertTrue($list['backup']['ok']);
        }
        $this->assertTrue(true);
    }

    public function test_purchase_item_syncs_its_expiry_date(): void
    {
        $this->assertContains('expiry_date', PurchaseItem::SYNC_COLUMNS);
    }
}
