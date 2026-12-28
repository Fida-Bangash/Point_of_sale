<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Customer;
use App\Models\Product;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\ShopSetting;
use App\Models\Supplier;
use App\Models\Unit;
use App\Models\User;
use App\Services\AccountService;
use App\Services\PurchaseOrderService;
use App\Services\PurchaseService;
use App\Services\ReturnService;
use App\Services\SaleService;
use App\Services\StockService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/** Invoices, tax report, purchase order report and Manage Stock (the stock movement book). */
class OperationsReportTest extends TestCase
{
    use RefreshDatabase;

    private Product $rice;
    private Product $oil;
    private Supplier $supplier;
    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        app(AccountService::class)->ensureDefaults();

        $cat  = Category::create(['name' => 'Grocery', 'slug' => 'grocery', 'is_active' => true]);
        $unit = Unit::query()->first() ?? Unit::forceCreate(['name' => 'Piece', 'short_name' => 'pc', 'is_active' => true]);
        $make = fn (string $name, float $qty) => Product::create([
            'name' => $name, 'barcode' => strtoupper($name), 'category_id' => $cat->id, 'unit_id' => $unit->id,
            'purchase_price' => 100, 'selling_price' => 200, 'quantity' => $qty, 'alert_quantity' => 0, 'is_active' => true,
        ]);
        $this->rice = $make('Rice', 50);
        $this->oil  = $make('Oil', 20);

        $this->supplier = Supplier::create(['name' => 'Grain Van', 'phone' => '03001111111', 'is_active' => true]);
        $this->admin = User::factory()->create();
        $this->admin->forceFill(['role' => 'admin'])->save();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function sell(Product $product, float $qty, array $extra = []): Sale
    {
        return app(SaleService::class)->create(array_merge([
            'items' => [['product_id' => $product->id, 'quantity' => $qty]], 'paid' => 999999, 'payment_method' => 'cash',
        ], $extra), $this->admin->id);
    }

    private function giveBack(Sale $sale, float $qty): void
    {
        $item = SaleItem::query()->where('sale_id', $sale->id)->firstOrFail();

        app(ReturnService::class)->create($sale, [
            'items' => [['sale_item_id' => $item->id, 'quantity' => $qty, 'restock' => true]], 'refund_method' => 'cash',
        ], $this->admin->id);
    }

    // ------------------------------------------------------------------ invoices

    public function test_invoices_show_paid_credit_and_returned_bills_with_totals(): void
    {
        $customer = Customer::create(['name' => 'Ali Traders', 'phone' => '03009999999', 'credit_limit' => 100000, 'is_active' => true]);

        $paid     = $this->sell($this->rice, 2);                                                         // 400 cash
        $credit   = $this->sell($this->rice, 3, ['customer_id' => $customer->id, 'paid' => 0, 'payment_method' => 'credit']);  // 600 on credit
        $returned = $this->sell($this->oil, 2);                                                          // 400, 1 back
        $this->giveBack($returned, 1);

        $page = $this->actingAs($this->admin)->get('/invoice-report')->assertOk();
        $page->assertSee($paid->invoice_no)->assertSee($credit->invoice_no)->assertSee($returned->invoice_no)
            ->assertSee('Ali Traders')->assertSee('On credit')->assertSee('Partly returned')
            ->assertDontSee('Thomas');   // no theme demo data left

        $totals = $page->viewData('totals');
        $this->assertSame(3, $totals['bills']);
        $this->assertEqualsWithDelta(1400, $totals['total'], 0.001);
        $this->assertEqualsWithDelta(600, $totals['credit'], 0.001);
        $this->assertEqualsWithDelta(200, $totals['returned'], 0.001);
        $this->assertEqualsWithDelta(1200, $totals['net'], 0.001);

        $account = $this->actingAs($this->admin)->get('/invoice-report?status=credit')->assertOk();
        $this->assertSame([$credit->id], collect($account->viewData('invoices')->items())->pluck('id')->all());

        $search = $this->actingAs($this->admin)->get('/invoice-report?q=' . urlencode($paid->invoice_no))->assertOk();
        $this->assertSame([$paid->id], collect($search->viewData('invoices')->items())->pluck('id')->all());

        $csv = $this->actingAs($this->admin)->get('/invoice-report.csv')->assertOk()->streamedContent();
        $this->assertStringContainsString($credit->invoice_no, $csv);
        $this->assertStringContainsString('On credit', $csv);
    }

    // ------------------------------------------------------------------ tax

    public function test_tax_report_counts_bill_tax_and_takes_off_the_share_returned(): void
    {
        ShopSetting::current()->update(['tax_name' => 'GST', 'tax_rate' => 10, 'tax_mode' => 'exclusive']);

        $sale = $this->sell($this->rice, 5);            // 1000 + 10% = 1100, tax 100
        $this->assertEqualsWithDelta(100, (float) $sale->tax_amount, 0.001);
        $this->giveBack($sale, 1);                       // refund 220 → 20 tax back

        ShopSetting::current()->update(['tax_mode' => 'off']);
        $this->sell($this->oil, 1);                      // no tax: counted in "all bills" only

        $page   = $this->actingAs($this->admin)->get('/tax-reports')->assertOk()->assertSee('GST 10%');
        $totals = $page->viewData('totals');

        $this->assertSame(1, $totals['bills']);
        $this->assertSame(2, $totals['all_bills']);
        $this->assertEqualsWithDelta(1000, $totals['taxable'], 0.001);
        $this->assertEqualsWithDelta(100, $totals['tax'], 0.001);
        $this->assertEqualsWithDelta(20, $totals['tax_back'], 0.001);
        $this->assertEqualsWithDelta(80, $totals['net'], 0.001);

        $month = $this->actingAs($this->admin)->get('/tax-reports?group=month')->assertOk();
        $this->assertCount(1, $month->viewData('periods'));
        $this->assertSame(now()->format('M Y'), $month->viewData('periods')->first()->label);

        $csv = $this->actingAs($this->admin)->get('/tax-reports.csv')->assertOk()->streamedContent();
        $this->assertStringContainsString($sale->invoice_no, $csv);
        $this->assertStringContainsString('80.00', $csv);
    }

    // ------------------------------------------------------------------ purchase orders

    public function test_purchase_order_report_shows_what_arrived_what_is_due_and_late_orders(): void
    {
        Carbon::setTestNow('2026-12-01 10:00');
        $order = app(PurchaseOrderService::class)->create([
            'supplier_id' => $this->supplier->id, 'expected_on' => '2026-12-05',
            'items' => [['product_id' => $this->rice->id, 'quantity' => 10, 'unit_cost' => 100],
                        ['product_id' => $this->oil->id, 'quantity' => 4, 'unit_cost' => 250]],
        ], null);

        // 6 rice arrive against the order
        Carbon::setTestNow('2026-12-03 10:00');
        $this->actingAs($this->admin)->post('/purchases', [
            'supplier_id' => $this->supplier->id, 'purchase_order_id' => $order->id, 'paid' => 0,
            'items' => [['product_id' => $this->rice->id, 'quantity' => 6, 'unit_cost' => 100]],
        ])->assertRedirect();

        Carbon::setTestNow('2026-12-10 10:00');   // expected on the 5th: 5 days late
        $page = $this->actingAs($this->admin)->get('/purchase-order-report?from=2026-12-01&to=2026-12-10')->assertOk()
            ->assertSee($order->order_no)->assertSee('5 days late')->assertSee('Grain Van');

        $totals = $page->viewData('totals');
        $this->assertSame(1, $totals['orders']);
        $this->assertSame(1, $totals['late']);
        $this->assertEqualsWithDelta(2000, $totals['value'], 0.001);    // 1000 rice + 1000 oil
        $this->assertEqualsWithDelta(600, $totals['got'], 0.001);
        $this->assertEqualsWithDelta(1400, $totals['pending'], 0.001);

        $pending = $page->viewData('pending')->keyBy('name');
        $this->assertEqualsWithDelta(4, $pending['Rice']->qty, 0.001);
        $this->assertEqualsWithDelta(4, $pending['Oil']->qty, 0.001);

        $late = $this->actingAs($this->admin)->get('/purchase-order-report?from=2026-12-01&to=2026-12-10&status=late')->assertOk();
        $this->assertCount(1, $late->viewData('orders'));
        $received = $this->actingAs($this->admin)->get('/purchase-order-report?from=2026-12-01&to=2026-12-10&status=received')->assertOk();
        $this->assertCount(0, $received->viewData('orders'));

        $this->actingAs($this->admin)->get('/purchase-order-report.csv?from=2026-12-01&to=2026-12-10')->assertOk();
    }

    // ------------------------------------------------------------------ manage stock

    public function test_manage_stock_lists_every_movement_with_the_balance_after_it(): void
    {
        // The products were added (with their opening stock) before any of this
        \Illuminate\Support\Facades\DB::table('stock_movements')->where('type', 'opening')->update(['moved_at' => '2026-11-20 09:00:00']);

        Carbon::setTestNow('2026-12-01 09:00');
        app(PurchaseService::class)->create([
            'supplier_id' => $this->supplier->id, 'paid' => 0,
            'items' => [['product_id' => $this->rice->id, 'quantity' => 10, 'unit_cost' => 100]],
        ], null);                                                     // 50 → 60
        Carbon::setTestNow('2026-12-02 09:00');
        $sale = $this->sell($this->rice, 4);                          // 60 → 56
        Carbon::setTestNow('2026-12-03 09:00');
        $this->giveBack($sale, 1);                                    // 56 → 57

        $url  = '/manage-stocks?from=2026-12-01&to=2026-12-03&product_id=' . $this->rice->id;
        $page = $this->actingAs($this->admin)->get($url)->assertOk()
            ->assertSee($sale->invoice_no)->assertSee('Purchase')->assertSee('Return');

        $rows = collect($page->viewData('movements')->items());
        $this->assertSame([57.0, 56.0, 60.0], $rows->pluck('balance_after')->map(fn ($v) => (float) $v)->all());
        $this->assertSame(['opening' => 50.0, 'closing' => 57.0], $page->viewData('balances'));
        $this->assertEqualsWithDelta(11, $page->viewData('totals')['in'], 0.001);
        $this->assertEqualsWithDelta(4, $page->viewData('totals')['out'], 0.001);

        // A change made later still leaves these balances right (they are worked back from today's stock)
        Carbon::setTestNow('2026-12-05 09:00');
        app(StockService::class)->adjust($this->rice->id, StockService::MODE_OUT, 3, 'damaged', null, $this->admin->id);
        $again = collect($this->actingAs($this->admin)->get($url)->assertOk()->viewData('movements')->items());
        $this->assertSame([57.0, 56.0, 60.0], $again->pluck('balance_after')->map(fn ($v) => (float) $v)->all());

        $out = $this->actingAs($this->admin)->get('/manage-stocks?from=2026-12-01&to=2026-12-05&direction=out')->assertOk();
        $this->assertTrue(collect($out->viewData('movements')->items())->every(fn ($m) => (float) $m->quantity < 0));

        $csv = $this->actingAs($this->admin)->get('/manage-stocks.csv?from=2026-12-01&to=2026-12-05')->assertOk()->streamedContent();
        $this->assertStringContainsString('Rice', $csv);
    }

    // ------------------------------------------------------------------ permissions

    public function test_each_page_needs_its_permission(): void
    {
        $cashier = User::factory()->create();
        $cashier->forceFill(['role' => 'cashier'])->save();

        foreach (['/tax-reports', '/purchase-order-report'] as $url) {
            $this->actingAs($cashier)->get($url)->assertForbidden();
            $this->actingAs($this->admin)->get($url)->assertOk();
        }

        $this->actingAs($this->admin)->get('/manage-stocks')->assertOk();
        $this->actingAs($this->admin)->get('/invoice-report')->assertOk();
    }
}
