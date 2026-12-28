<?php

namespace Tests\Feature;

use App\Models\AccountEntry;
use App\Models\Category;
use App\Models\MoneyAccount;
use App\Models\Product;
use App\Models\Purchase;
use App\Models\PurchaseItem;
use App\Models\PurchaseReturn;
use App\Models\StockMovement;
use App\Models\Supplier;
use App\Models\SupplierLedger;
use App\Models\Unit;
use App\Models\User;
use App\Services\AccountService;
use App\Services\CashSessionService;
use App\Services\PurchaseReportService;
use App\Services\SyncService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use RuntimeException;
use Tests\TestCase;

/** Step 4 of purchases: the purchase report, the supplier report and the dashboard. */
class PurchaseReportTest extends TestCase
{
    use RefreshDatabase;

    private AccountService $accounts;
    private Supplier $supplier;
    private Product $tea;
    private Product $sugar;

    protected function setUp(): void
    {
        parent::setUp();

        config(['pos.require_open_day' => true]);

        $this->accounts = app(AccountService::class);
        $this->accounts->ensureDefaults();

        $category = Category::firstOrCreate(['name' => 'Food'], ['slug' => 'food', 'is_active' => true]);
        $unit     = Unit::query()->first() ?? Unit::forceCreate(['name' => 'Piece', 'short_name' => 'pc', 'is_active' => true]);

        $this->tea = Product::create([
            'name' => 'Tea', 'barcode' => 'T1', 'category_id' => $category->id, 'unit_id' => $unit->id,
            'purchase_price' => 100, 'selling_price' => 150, 'quantity' => 10, 'alert_quantity' => 2, 'is_active' => true,
        ]);
        $this->sugar = Product::create([
            'name' => 'Sugar', 'barcode' => 'S1', 'category_id' => $category->id, 'unit_id' => $unit->id,
            'purchase_price' => 50, 'selling_price' => 70, 'quantity' => 0, 'alert_quantity' => 2, 'is_active' => true,
        ]);

        $this->supplier = Supplier::create(['name' => 'Ali Traders', 'is_active' => true]);
    }

    private function user(string $role): User
    {
        $user = User::factory()->create();
        $user->forceFill(['role' => $role])->save();

        return $user;
    }

    private function account(string $code): MoneyAccount
    {
        return MoneyAccount::query()->where('code', $code)->firstOrFail();
    }

    private function balance(string $code): float
    {
        return collect($this->accounts->balances())->first(fn (array $b) => $b['account']->code === $code)['balance'];
    }

    private function setOpening(string $code, float $amount): void
    {
        $a = $this->account($code);
        $this->accounts->save([
            'name' => $a->name, 'type' => $a->type, 'methods' => $a->methodList(),
            'opening_balance' => $amount, 'is_active' => true,
        ], $a);
    }

    private function form(array $override = []): array
    {
        return $override + [
            'supplier_id' => $this->supplier->id,
            'bill_no'     => 'B-77',
            'discount'    => '0',
            'paid'        => '0',
            'items'       => [
                ['product_id' => $this->tea->id, 'quantity' => '20', 'unit_cost' => '110', 'selling_price' => '160'],
                ['product_id' => $this->sugar->id, 'quantity' => '5', 'unit_cost' => '50', 'selling_price' => ''],
            ],
        ];
    }

    /** One purchase of 20 tea (110) + 5 sugar (50) = 2450, 50 discount = 2400, 1000 paid from the bank. */
    private function buy(): Purchase
    {
        $this->setOpening('bank', 5000);

        $this->actingAs($this->user('admin'))->post(route('purchases.store'), $this->form([
            'discount' => '50', 'paid' => '1000', 'money_account_id' => $this->account('bank')->id,
        ]))->assertSessionHasNoErrors();

        return Purchase::firstOrFail();
    }

    public function test_the_purchase_report_adds_up(): void
    {
        $purchase = $this->buy();
        $teaLine  = $purchase->items()->where('product_id', $this->tea->id)->firstOrFail();
        $admin    = $this->user('admin');

        $this->actingAs($admin)->post(route('purchases.returns.store', $purchase), ['quantities' => [$teaLine->id => '2'], 'reason' => 'damaged'])
            ->assertSessionHasNoErrors();
        $returned = (float) PurchaseReturn::firstOrFail()->total;   // 2 x 110 less the bill discount

        $other = Supplier::create(['name' => 'Bilal Sons', 'is_active' => true]);
        $this->actingAs($admin)->post(route('purchases.store'), $this->form([
            'supplier_id' => $other->id, 'items' => [['product_id' => $this->sugar->id, 'quantity' => '10', 'unit_cost' => '40']],
        ]))->assertSessionHasNoErrors();

        $t = app(PurchaseReportService::class)->totals(now()->startOfMonth()->toDateString(), now()->toDateString());
        $this->assertSame(2, $t['count']);
        $this->assertSame(2800.0, $t['total']);                       // 2400 + 400
        $this->assertSame(1000.0, $t['paid']);
        $this->assertSame(1800.0, $t['on_credit']);
        $this->assertSame(round(2800 - $returned, 2), $t['net']);

        $products = app(PurchaseReportService::class)->byProduct(now()->startOfMonth()->toDateString(), now()->toDateString());
        $sugar = $products->firstWhere('name', 'Sugar');
        $this->assertSame(15.0, $sugar->qty);
        $this->assertSame(650.0, $sugar->total);
        $this->assertSame(43.33, $sugar->avg_rate);
        $this->assertSame(2.0, $products->firstWhere('name', 'Tea')->returned_qty);

        $this->actingAs($admin)->get(route('purchase-report'))->assertOk()
            ->assertSee('Purchase Report')->assertSee('Bilal Sons')->assertSee('Ali Traders')->assertSee('Sugar');

        // one supplier only
        $this->actingAs($admin)->get(route('purchase-report', ['supplier_id' => $other->id]))->assertOk()
            ->assertSee('Sugar')->assertDontSee('>Tea<', false);

        // last month: nothing
        $t = app(PurchaseReportService::class)->totals(now()->subMonthNoOverflow()->startOfMonth()->toDateString(), now()->subMonthNoOverflow()->endOfMonth()->toDateString());
        $this->assertSame(0, $t['count']);
    }

    public function test_the_supplier_report_shows_every_supplier(): void
    {
        $this->buy();   // Ali: + 2400 - 1000 = 1400
        $admin = $this->user('admin');

        $advance = Supplier::create(['name' => 'Zafar', 'is_active' => true]);
        SupplierLedger::create(['supplier_id' => $advance->id, 'type' => 'payment', 'amount' => -300, 'entry_date' => now()]);
        Supplier::create(['name' => 'Nothing Yet', 'is_active' => true]);

        $rows = app(PurchaseReportService::class)->supplierBalances(now()->startOfMonth()->toDateString(), now()->toDateString());
        $this->assertSame(['Ali Traders', 'Nothing Yet', 'Zafar'], $rows->map(fn ($r) => $r->supplier->name)->all());   // biggest debt first

        $ali = $rows->first();
        $this->assertSame(1400.0, $ali->balance);
        $this->assertSame(2400.0, $ali->purchases);
        $this->assertSame(1000.0, $ali->payments);
        $this->assertNotNull($ali->last_bought);
        $this->assertSame(-300.0, $rows->last()->balance);

        $this->assertSame(1400.0, app(PurchaseReportService::class)->totalOwed());

        $this->actingAs($admin)->get(route('supplier-report'))->assertOk()
            ->assertSee('Rs 1,400.00')->assertSee('Rs 300.00 advance');

        $csv = $this->actingAs($admin)->get(route('supplier-report.csv'))->assertOk()->streamedContent();
        $this->assertStringContainsString('Ali Traders', $csv);
        $this->assertStringContainsString('1400.00', $csv);
    }

    public function test_the_dashboard_shows_real_purchases(): void
    {
        $this->buy();

        $this->actingAs($this->user('admin'))->get(route('index'))->assertOk()
            ->assertSee('Purchases (this month)')->assertDontSee('<h4>150</h4>', false)
            ->assertSee('purchase_sales_chart')->assertSee('You owe suppliers')->assertSee('Rs 1,400.00');

        $chart = app(PurchaseReportService::class)->monthly(12);
        $this->assertCount(12, $chart);
        $this->assertSame(2400.0, end($chart));

        // no money figures for people who may not see reports
        $this->actingAs($this->user('cashier'))->get(route('index'))->assertOk()->assertDontSee('purchase_sales_chart');
    }

    public function test_only_report_viewers_open_the_reports(): void
    {
        foreach (['purchase-report', 'supplier-report', 'supplier-report.csv'] as $route) {
            $this->actingAs($this->user('cashier'))->get(route($route))->assertForbidden();
            $this->actingAs($this->user('manager'))->get(route($route))->assertOk();
        }
    }
}
