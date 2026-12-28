<?php

namespace Tests\Feature;

use App\Models\AccountNote;
use App\Models\Category;
use App\Models\Cheque;
use App\Models\CompanyScheme;
use App\Models\Customer;
use App\Models\JournalEntry;
use App\Models\LedgerHead;
use App\Models\MoneyAccount;
use App\Models\Product;
use App\Models\Supplier;
use App\Models\SupplierLedger;
use App\Models\TimedPrice;
use App\Models\Unit;
use App\Models\User;
use App\Services\AccountingService;
use App\Services\AccountService;
use App\Services\LedgerService;
use App\Services\NoteChequeService;
use App\Services\SaleService;
use App\Services\SchemeService;
use App\Services\SyncService;
use App\Services\TimedPriceService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/** Timed prices, company schemes, accounting, credit / debit notes and the cheque register. */
class SchemesAccountingTest extends TestCase
{
    use RefreshDatabase;

    private Category $drinks;
    private Product $cola;
    private Product $juice;
    private Supplier $supplier;
    private Customer $customer;
    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        app(AccountService::class)->ensureDefaults();

        $this->drinks = Category::create(['name' => 'Drinks', 'slug' => 'drinks', 'is_active' => true]);
        $unit = Unit::query()->first() ?? Unit::forceCreate(['name' => 'Piece', 'short_name' => 'pc', 'is_active' => true]);

        $make = fn (string $name, float $price) => Product::create([
            'name' => $name, 'barcode' => strtoupper($name), 'category_id' => $this->drinks->id, 'unit_id' => $unit->id,
            'purchase_price' => 80, 'selling_price' => $price, 'quantity' => 500, 'alert_quantity' => 1, 'is_active' => true,
        ]);
        $this->cola  = $make('Cola', 100);
        $this->juice = $make('Juice', 200);

        $this->supplier = Supplier::create(['name' => 'Pepsi Dealer', 'phone' => '03001111111', 'is_active' => true]);
        $this->customer = Customer::create(['name' => 'Hamid', 'phone' => '03003333333', 'is_active' => true]);

        $this->admin = User::factory()->create();
        $this->admin->forceFill(['role' => 'admin'])->save();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function account(string $code): MoneyAccount
    {
        return MoneyAccount::query()->where('code', $code)->firstOrFail();
    }

    private function balance(string $code): float
    {
        return (float) app(AccountService::class)->statement($this->account($code))['balance'];
    }

    private function fundBank(float $amount): void
    {
        $a = $this->account('bank');
        app(AccountService::class)->save([
            'name' => $a->name, 'type' => $a->type, 'methods' => $a->methodList(), 'opening_balance' => $amount, 'is_active' => true,
        ], $a);
    }

    private function sell(Product $product, float $qty): void
    {
        app(SaleService::class)->create([
            'items' => [['product_id' => $product->id, 'quantity' => $qty]], 'paid' => 999999, 'payment_method' => 'cash',
        ], null);
    }

    // ------------------------------------------------------------------ timed prices

    public function test_timed_price_runs_only_in_its_hours_and_days(): void
    {
        // Monday 2026-12-14
        TimedPrice::create(['name' => 'Happy hour', 'scope' => 'product', 'product_id' => $this->cola->id, 'mode' => 'fixed', 'value' => 80,
            'days' => '1,2,3,4,5', 'start_time' => '16:00', 'end_time' => '18:00', 'is_active' => true]);
        $timed = app(TimedPriceService::class);

        $at = fn (string $when) => tap($timed)->forget()->priceFor($this->cola, Carbon::parse($when))[0];

        $this->assertSame(80.0, (float) $at('2026-12-14 16:30'));
        $this->assertSame(100.0, (float) $at('2026-12-14 18:30'));       // after hours
        $this->assertSame(100.0, (float) $at('2026-12-13 16:30'));       // Sunday
    }

    public function test_night_rate_crosses_midnight_and_product_rule_beats_category_rule(): void
    {
        TimedPrice::create(['name' => 'Night', 'scope' => 'category', 'category_id' => $this->drinks->id, 'mode' => 'percent', 'value' => 10,
            'start_time' => '22:00', 'end_time' => '02:00', 'is_active' => true]);
        TimedPrice::create(['name' => 'Cola night', 'scope' => 'product', 'product_id' => $this->cola->id, 'mode' => 'fixed', 'value' => 120,
            'start_time' => '22:00', 'end_time' => '02:00', 'is_active' => true]);
        $timed = app(TimedPriceService::class);

        $timed->forget();
        [$juice, $rule] = $timed->priceFor($this->juice, Carbon::parse('2026-12-15 01:00'));
        $this->assertSame(220.0, (float) $juice);
        $this->assertSame('Night', $rule->name);

        $timed->forget();
        $this->assertSame(120.0, (float) $timed->priceFor($this->cola, Carbon::parse('2026-12-14 23:00'))[0]);

        $timed->forget();
        $this->assertNull($timed->priceFor($this->cola, Carbon::parse('2026-12-14 12:00'))[1]);
    }

    public function test_sale_is_billed_at_the_timed_price(): void
    {
        Carbon::setTestNow('2026-12-14 17:00');
        TimedPrice::create(['name' => 'Happy hour', 'scope' => 'all', 'mode' => 'percent', 'value' => -20,
            'start_time' => '16:00', 'end_time' => '18:00', 'is_active' => true]);

        $this->sell($this->juice, 2);

        $this->assertDatabaseHas('sale_items', ['product_id' => $this->juice->id, 'unit_price' => 160]);
    }

    public function test_timed_price_page_saves_and_validates(): void
    {
        $this->actingAs($this->admin)->get('/timed-prices')->assertOk()->assertSee('Timed Prices');

        $this->actingAs($this->admin)->post('/timed-prices', [
            'name' => 'Weekend', 'scope' => 'category', 'category_id' => $this->drinks->id, 'mode' => 'fixed', 'value' => 50,
        ])->assertSessionHasErrors('mode');

        $this->actingAs($this->admin)->post('/timed-prices', [
            'name' => 'Weekend', 'scope' => 'category', 'category_id' => $this->drinks->id, 'mode' => 'percent', 'value' => 5,
            'days' => [6, 7], 'is_active' => 1,
        ])->assertRedirect();

        $this->assertSame('6,7', TimedPrice::query()->value('days'));
    }

    // ------------------------------------------------------------------ company schemes

    public function test_scheme_counts_what_was_sold_in_its_dates_and_tracks_claims(): void
    {
        $scheme = CompanyScheme::create([
            'name' => 'Cola Rs 5', 'company' => 'Pepsi', 'supplier_id' => $this->supplier->id, 'scope' => 'category', 'category_id' => $this->drinks->id,
            'basis' => 'sale', 'claim_type' => 'per_unit', 'claim_value' => 5, 'starts_on' => '2026-12-01', 'ends_on' => '2026-12-31', 'is_active' => true,
        ]);

        Carbon::setTestNow('2026-11-30 12:00');
        $this->sell($this->cola, 10);              // before the scheme
        Carbon::setTestNow('2026-12-10 12:00');
        $this->sell($this->cola, 6);
        $this->sell($this->juice, 4);

        $service = app(SchemeService::class);
        $f = $service->figures($scheme);
        $this->assertSame(10.0, $f['quantity']);
        $this->assertSame(50.0, $f['earned']);

        $bankBefore = $this->balance('bank');
        $service->receive($scheme, ['amount' => 30, 'method' => 'account', 'money_account_id' => $this->account('bank')->id], $this->admin->id);
        $service->receive($scheme, ['amount' => 15, 'method' => 'supplier'], $this->admin->id);

        $this->assertSame($bankBefore + 30, $this->balance('bank'));
        $this->assertSame(-15.0, (float) $this->supplier->fresh()->currentBalance());
        $this->assertSame(5.0, $service->figures($scheme->fresh())['due']);
    }

    public function test_percent_scheme_and_pages(): void
    {
        Carbon::setTestNow('2026-12-10 12:00');
        $this->sell($this->juice, 5);   // 1000

        $this->actingAs($this->admin)->post('/schemes', [
            'name' => 'Juice 2%', 'scope' => 'product', 'product_id' => $this->juice->id, 'basis' => 'sale',
            'claim_type' => 'percent', 'claim_value' => 2, 'starts_on' => '2026-12-01', 'ends_on' => '2026-12-31', 'is_active' => 1,
        ])->assertRedirect();

        $scheme = CompanyScheme::query()->firstOrFail();
        $this->assertSame(20.0, app(SchemeService::class)->figures($scheme)['earned']);

        $this->actingAs($this->admin)->get('/schemes')->assertOk()->assertSee('Juice 2%');
        $this->actingAs($this->admin)->get('/schemes/' . $scheme->id)->assertOk()->assertSee('Claim earned');
    }

    // ------------------------------------------------------------------ accounting

    public function test_entries_move_money_and_head_balances_and_can_be_reversed(): void
    {
        $capital = LedgerHead::create(['name' => 'Owner capital', 'type' => 'equity', 'opening_balance' => 0, 'is_active' => true]);
        $loan    = LedgerHead::create(['name' => 'Loan from Ali', 'type' => 'liability', 'opening_balance' => 0, 'is_active' => true]);
        $fridge  = LedgerHead::create(['name' => 'Fridge', 'type' => 'asset', 'opening_balance' => 0, 'is_active' => true]);
        $acc     = app(AccountingService::class);
        $bank    = $this->account('bank')->id;
        $before  = $this->balance('bank');

        $acc->record(['kind' => 'receive', 'credit_head_id' => $capital->id, 'money_account_id' => $bank, 'amount' => 50000], $this->admin->id);
        $acc->record(['kind' => 'receive', 'credit_head_id' => $loan->id, 'money_account_id' => $bank, 'amount' => 20000], $this->admin->id);
        $pay = $acc->record(['kind' => 'pay', 'debit_head_id' => $fridge->id, 'money_account_id' => $bank, 'amount' => 30000], $this->admin->id);
        $acc->record(['kind' => 'journal', 'debit_head_id' => $loan->id, 'credit_head_id' => $capital->id, 'amount' => 5000], $this->admin->id);

        $this->assertSame($before + 40000, $this->balance('bank'));
        $heads = $acc->heads()->keyBy(fn ($r) => $r->head->name);
        $this->assertSame(55000.0, $heads['Owner capital']->balance);
        $this->assertSame(15000.0, $heads['Loan from Ali']->balance);
        $this->assertSame(30000.0, $heads['Fridge']->balance);

        $acc->reverse($pay, $this->admin->id);
        $this->assertSame($before + 70000, $this->balance('bank'));
        $this->assertSame(0.0, $acc->heads()->firstWhere('head.name', 'Fridge')->balance);

        $this->expectException(ValidationException::class);
        $acc->reverse($pay->fresh(), $this->admin->id);
    }

    public function test_paying_more_than_the_account_holds_is_refused(): void
    {
        $rent = LedgerHead::create(['name' => 'Old debt', 'type' => 'liability', 'opening_balance' => 0, 'is_active' => true]);

        $this->expectException(ValidationException::class);
        app(AccountingService::class)->record(['kind' => 'pay', 'debit_head_id' => $rent->id, 'money_account_id' => $this->account('bank')->id, 'amount' => 999999], null);
    }

    public function test_balance_sheet_adds_up(): void
    {
        $capital = LedgerHead::create(['name' => 'Owner capital', 'type' => 'equity', 'opening_balance' => 0, 'is_active' => true]);
        app(AccountingService::class)->record(['kind' => 'receive', 'credit_head_id' => $capital->id, 'money_account_id' => $this->account('bank')->id, 'amount' => 10000], null);
        $this->sell($this->cola, 2);

        $response = $this->actingAs($this->admin)->get('/balance-sheet')->assertOk()->assertSee('Owner capital')->assertSee('Stock at cost');
        $b = $response->viewData('b');
        $this->assertEqualsWithDelta($b['total_assets'], $b['total_liabilities'] + $b['total_capital'] + $b['retained'], 0.01);
        $this->assertSame(10000.0, $b['total_capital']);

        $this->actingAs($this->admin)->get('/accounting')->assertOk()->assertSee('Owner capital');
    }

    // ------------------------------------------------------------------ notes

    public function test_credit_and_debit_notes_change_the_ledger(): void
    {
        app(LedgerService::class)->adjust($this->customer, 1000, 'Old credit');
        SupplierLedger::create(['supplier_id' => $this->supplier->id, 'type' => SupplierLedger::TYPE_OPENING, 'amount' => 5000, 'entry_date' => now()]);

        $service = app(NoteChequeService::class);
        $cn = $service->issueNote(['kind' => 'credit', 'party' => 'customer', 'customer_id' => $this->customer->id, 'amount' => 200, 'reason' => 'Rate difference'], null);
        $service->issueNote(['kind' => 'debit', 'party' => 'customer', 'customer_id' => $this->customer->id, 'amount' => 50, 'reason' => 'Bank charges'], null);
        $service->issueNote(['kind' => 'debit', 'party' => 'supplier', 'supplier_id' => $this->supplier->id, 'amount' => 700, 'reason' => 'Short supply'], null);

        $this->assertSame(850.0, (float) $this->customer->fresh()->currentBalance());
        $this->assertSame(4300.0, (float) $this->supplier->fresh()->currentBalance());
        $this->assertStringStartsWith('CN-', $cn->note_no);

        $this->actingAs($this->admin)->get('/account-notes/' . $cn->id)->assertOk()->assertSee('Rate difference');
        $this->actingAs($this->admin)->post('/account-notes', ['kind' => 'credit', 'party' => 'supplier', 'amount' => 10, 'reason' => 'x'])
            ->assertSessionHasErrors('supplier_id');
        $this->expectException(\LogicException::class);
        $cn->delete();
    }

    // ------------------------------------------------------------------ cheques

    public function test_customer_cheque_counts_only_when_it_clears(): void
    {
        app(LedgerService::class)->adjust($this->customer, 3000, 'Credit');
        $service = app(NoteChequeService::class);
        $bankBefore = $this->balance('bank');

        $bounce = $service->addCheque(['direction' => 'in', 'party' => 'customer', 'customer_id' => $this->customer->id, 'cheque_no' => '111', 'amount' => 1000, 'cheque_date' => '2026-12-01'], null);
        $good   = $service->addCheque(['direction' => 'in', 'party' => 'customer', 'customer_id' => $this->customer->id, 'cheque_no' => '222', 'amount' => 2000, 'cheque_date' => '2026-12-01'], null);
        $this->assertSame(3000.0, (float) $this->customer->fresh()->currentBalance());
        $this->assertTrue($good->isDue());

        $service->setStatus($bounce, Cheque::BOUNCED, null, null);
        $service->setStatus($good, Cheque::DEPOSITED, null, null);
        $service->setStatus($good->fresh(), Cheque::CLEARED, null, null);

        $this->assertSame(1000.0, (float) $this->customer->fresh()->currentBalance());
        $this->assertSame($bankBefore + 2000, $this->balance('bank'));
        $this->assertNotNull($good->fresh()->posted_uuid);

        $this->expectException(ValidationException::class);
        $service->setStatus($good->fresh(), Cheque::BOUNCED, null, null);
    }

    public function test_supplier_and_other_cheques_move_the_bank_account(): void
    {
        $this->fundBank(10000);
        SupplierLedger::create(['supplier_id' => $this->supplier->id, 'type' => SupplierLedger::TYPE_OPENING, 'amount' => 5000, 'entry_date' => now()]);
        $service = app(NoteChequeService::class);
        $bank = $this->account('bank')->id;

        $out = $service->addCheque(['direction' => 'out', 'party' => 'supplier', 'supplier_id' => $this->supplier->id, 'cheque_no' => '9001', 'amount' => 4000, 'cheque_date' => '2026-12-20', 'money_account_id' => $bank], null);
        $rent = $service->addCheque(['direction' => 'out', 'party' => 'other', 'party_name' => 'Landlord', 'cheque_no' => '9002', 'amount' => 1500, 'cheque_date' => '2026-12-20'], null);

        $service->setStatus($out, Cheque::CLEARED, null, null);
        $service->setStatus($rent, Cheque::CLEARED, $bank, null);

        $this->assertSame(1000.0, (float) $this->supplier->fresh()->currentBalance());
        $this->assertSame(4500.0, $this->balance('bank'));

        $this->actingAs($this->admin)->get('/cheques?status=all')->assertOk()->assertSee('9001')->assertSee('Landlord');
    }

    public function test_customer_cheque_must_be_received(): void
    {
        $this->expectException(ValidationException::class);
        app(NoteChequeService::class)->addCheque(['direction' => 'out', 'party' => 'customer', 'customer_id' => $this->customer->id, 'cheque_no' => '1', 'amount' => 5, 'cheque_date' => '2026-12-01'], null);
    }

    // ------------------------------------------------------------------ access and sync

    public function test_cashier_cannot_open_the_new_office_pages(): void
    {
        $cashier = User::factory()->create();
        $cashier->forceFill(['role' => 'cashier'])->save();

        foreach (['/accounting', '/balance-sheet', '/cheques', '/account-notes', '/schemes'] as $path) {
            $this->actingAs($cashier)->get($path)->assertForbidden();
        }
    }

    public function test_new_tables_sync_from_the_office(): void
    {
        $models = SyncService::MODELS;
        foreach ([TimedPrice::class, CompanyScheme::class, \App\Models\SchemeClaim::class, LedgerHead::class, JournalEntry::class, AccountNote::class, Cheque::class] as $class) {
            $this->assertContains($class, $models);
            $this->assertContains((new $class)->getTable(), config('sync.office_only'));
        }
    }
}
