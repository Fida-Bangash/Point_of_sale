<?php

namespace Tests\Feature;

use App\Models\AccountEntry;
use App\Models\Category;
use App\Models\MoneyAccount;
use App\Models\Product;
use App\Models\Purchase;
use App\Models\PurchaseVoid;
use App\Models\StockMovement;
use App\Models\Supplier;
use App\Models\SupplierLedger;
use App\Models\Unit;
use App\Models\User;
use App\Services\AccountService;
use App\Services\PurchaseReportService;
use App\Services\StockAgeService;
use App\Services\SyncService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/** Editing and cancelling a purchase that was entered wrongly: stock, rates, supplier account, money, reports, sync. */
class PurchaseCorrectionTest extends TestCase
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
        $unit = Unit::query()->first() ?? Unit::forceCreate(['name' => 'Piece', 'short_name' => 'pc', 'is_active' => true]);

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
            'bill_no' => 'B-77',
            'discount' => '0',
            'paid' => '0',
            'items' => [
                ['product_id' => $this->tea->id, 'quantity' => '20', 'unit_cost' => '110', 'selling_price' => '160'],
                ['product_id' => $this->sugar->id, 'quantity' => '5', 'unit_cost' => '50', 'selling_price' => ''],
            ],
        ];
    }

    private function buy(User $admin, array $override = []): Purchase
    {
        $this->actingAs($admin)->post(route('purchases.store'), $this->form($override))->assertSessionHasNoErrors();

        return Purchase::query()->latest('id')->firstOrFail();
    }

    private function item(Product $product, float $quantity, float $cost, ?float $sell = null, array $more = []): array
    {
        return ['product_id' => $product->id, 'quantity' => $quantity, 'unit_cost' => $cost, 'selling_price' => $sell] + $more;
    }

    private function edit(Purchase $purchase, array $form)
    {
        return $this->put(route('purchases.update', $purchase), $form + ['purchased_at' => $purchase->purchased_at->toDateString(), 'reason' => 'Typed wrongly']);
    }

    private function owed(?Supplier $supplier = null): float
    {
        return round((float) SupplierLedger::query()->where('supplier_id', ($supplier ?? $this->supplier)->id)->sum('amount'), 2);
    }

    private function sell(Product $product, float $quantity): void
    {
        $product->refresh();
        $product->quantity = (float) $product->quantity - $quantity;
        $product->stockContext = [StockMovement::SALE, null];
        $product->save();
    }

    private function assertStockMatchesMovements(): void
    {
        foreach (Product::all() as $p) {
            $this->assertEqualsWithDelta((float) $p->quantity, (float) StockMovement::query()->where('product_id', $p->id)->sum('quantity'), 0.001, $p->name);
        }
    }

    public function test_a_wrong_quantity_is_corrected_although_some_goods_are_sold(): void
    {
        $admin = $this->user('admin');
        $wrong = $this->buy($admin, ['items' => [$this->item($this->sugar, 100, 55)]]);
        $this->sell($this->sugar, 6);

        $this->get(route('purchases.edit', $wrong))->assertOk()->assertSee('Edit purchase '.$wrong->purchase_no)->assertSee('Save correction')->assertSee('B-77');

        // 5 is less than what was sold: refused, and nothing is touched
        $this->edit($wrong, $this->form(['items' => [$this->item($this->sugar, 5, 55)]]))->assertSessionHasErrors(['items']);
        $this->assertStringContainsString('at least 6 must stay', session('errors')->first());
        $this->assertSame(1, Purchase::query()->count());
        $this->assertEquals(94, $this->sugar->refresh()->quantity);

        $this->edit($wrong, $this->form(['items' => [$this->item($this->sugar, 10, 55)]]))->assertSessionHasNoErrors();

        $right = Purchase::query()->latest('id')->first();
        $this->assertSame($wrong->purchase_no.'-R1', $right->purchase_no);
        $this->assertEquals(4, $this->sugar->refresh()->quantity);
        $this->assertEquals(55, $this->sugar->purchase_price);
        $this->assertEquals(50, $right->items->first()->previous_cost);
        $this->assertEquals(-90, StockMovement::query()->latest('id')->value('quantity'));
        $this->assertSame(550.0, $this->owed());
        $this->assertEquals(5500, $wrong->fresh()->total, 'The wrong purchase itself is not changed.');
        $this->assertStockMatchesMovements();

        // The list shows the right one only; the history says what happened
        $this->get(route('purchases'))->assertOk()->assertSee($right->purchase_no)->assertSee('>Edited<', false)
            ->assertDontSee(route('purchases.show', $wrong).'"', false);
        $this->get(route('purchases.show', $right))->assertOk()->assertSee('Typed wrongly')->assertSee('Sugar quantity: 100 → 10');
        $this->get(route('purchases.show', $wrong))->assertOk()->assertSee('This is an old version')->assertDontSee('Cancel purchase');

        // A second correction, and never one of an old version
        $this->edit($wrong, $this->form())->assertSessionHasErrors(['purchase']);
        $this->edit($right, $this->form(['items' => [$this->item($this->sugar, 12, 55)]]))->assertSessionHasNoErrors();
        $this->assertDatabaseHas('purchases', ['purchase_no' => $wrong->purchase_no.'-R2', 'voided_at' => null]);
        $this->assertEquals(6, $this->sugar->refresh()->quantity);

        // The next new purchase of the day still gets the next number
        $this->assertStringEndsWith('-0002', $this->buy($admin)->purchase_no);
    }

    public function test_only_the_difference_in_money_moves(): void
    {
        $this->setOpening('bank', 10000);
        $bank = $this->account('bank');
        $wrong = $this->buy($this->user('admin'), ['paid' => 1000, 'money_account_id' => $bank->id, 'items' => [$this->item($this->sugar, 40, 50)]]);
        $this->assertSame(9000.0, $this->balance('bank'));

        // Same money: no entry at all
        $entries = AccountEntry::query()->count();
        $this->edit($wrong, $this->form(['paid' => 1000, 'money_account_id' => $bank->id, 'items' => [$this->item($this->sugar, 30, 50)]]))->assertSessionHasNoErrors();
        $this->assertSame($entries, AccountEntry::query()->count());
        $this->assertSame(500.0, $this->owed());

        // Less was paid
        $second = Purchase::query()->latest('id')->first();
        $this->edit($second, $this->form(['paid' => 700, 'money_account_id' => $bank->id, 'items' => [$this->item($this->sugar, 30, 50)]]))->assertSessionHasNoErrors();
        $this->assertSame(9300.0, $this->balance('bank'));
        $this->assertEquals(300, AccountEntry::query()->latest('id')->value('amount'));
        $this->assertSame(800.0, $this->owed());

        // The wrong supplier: everything moves over
        $other = Supplier::create(['name' => 'Khan Store', 'is_active' => true]);
        $third = Purchase::query()->latest('id')->first();
        $this->edit($third, $this->form(['supplier_id' => $other->id, 'paid' => 700, 'money_account_id' => $bank->id, 'items' => [$this->item($this->sugar, 30, 50)]]))->assertSessionHasNoErrors();
        $this->assertSame(0.0, $this->owed());
        $this->assertSame(800.0, $this->owed($other));
        $this->assertSame(9300.0, $this->balance('bank'));

        $this->post(route('purchases.cancel', Purchase::query()->latest('id')->first()), ['reason' => 'Entered twice'])->assertSessionHasNoErrors();
        $this->assertSame(0.0, $this->owed($other));
        $this->assertSame(10000.0, $this->balance('bank'));
        $this->assertEquals(0, $this->sugar->refresh()->quantity);
        $this->assertStockMatchesMovements();
    }

    public function test_cancelling_puts_stock_and_rates_back(): void
    {
        $admin = $this->user('admin');
        $purchase = $this->buy($admin);   // tea 100 -> 110, sold at 150 -> 160
        $this->assertEquals(160, $this->tea->refresh()->selling_price);

        $this->post(route('purchases.cancel', $purchase), ['reason' => ''])->assertSessionHasErrors(['reason']);
        $this->post(route('purchases.cancel', $purchase), ['reason' => 'Entered twice'])->assertSessionHasNoErrors();

        $this->tea->refresh();
        $this->assertEquals([10, 100, 150], [(float) $this->tea->quantity, (float) $this->tea->purchase_price, (float) $this->tea->selling_price]);
        $this->assertSame(0.0, $this->owed());
        $this->assertStockMatchesMovements();

        $this->get(route('purchases'))->assertOk()->assertSee('>Cancelled<', false);
        $this->get(route('purchases.show', $purchase))->assertOk()->assertSee('This purchase is cancelled.')->assertSee('Entered twice');
        $this->post(route('purchases.cancel', $purchase), ['reason' => 'Again'])->assertSessionHasErrors(['purchase']);
        $this->post(route('purchases.returns.store', $purchase), ['quantities' => [$purchase->items->first()->id => 1], 'reason' => 'other'])
            ->assertSessionHasErrors(['quantities']);

        // Sold goods cannot be taken back
        $sold = $this->buy($admin, ['items' => [$this->item($this->sugar, 5, 50)]]);
        $this->sell($this->sugar, 1);
        $this->post(route('purchases.cancel', $sold), ['reason' => 'x'])->assertSessionHasErrors(['items']);
        $this->assertNull($sold->fresh()->voided_at);
    }

    public function test_a_newer_rate_is_never_replaced_by_correcting_an_older_bill(): void
    {
        $admin = $this->user('admin');
        $first = $this->buy($admin, ['items' => [$this->item($this->sugar, 10, 55)]]);
        $this->travel(1)->hours();
        $second = $this->buy($admin, ['items' => [$this->item($this->sugar, 10, 60)]]);

        $this->edit($first, $this->form(['items' => [$this->item($this->sugar, 8, 56)]]))->assertSessionHasNoErrors();
        $this->assertEquals(60, $this->sugar->refresh()->purchase_price);

        // The second bill is still the newest one, although the correction was written after it
        $this->edit($second, $this->form(['items' => [$this->item($this->sugar, 10, 61)]]))->assertSessionHasNoErrors();
        $this->assertEquals(61, $this->sugar->refresh()->purchase_price);
    }

    public function test_products_can_be_swapped_and_an_old_expiry_date_stays_allowed(): void
    {
        $expiry = now()->addDays(2)->toDateString();
        $wrong = $this->buy($this->user('admin'), ['items' => [$this->item($this->tea, 5, 120, 170), $this->item($this->sugar, 3, 50, null, ['expiry_date' => $expiry])]]);
        $this->travel(5)->days();

        $this->edit($wrong, $this->form(['items' => [$this->item($this->sugar, 4, 50, null, ['expiry_date' => $expiry])]]))->assertSessionHasNoErrors();

        $this->tea->refresh();
        $this->assertEquals([10, 100, 150], [(float) $this->tea->quantity, (float) $this->tea->purchase_price, (float) $this->tea->selling_price]);
        $this->assertEquals(4, $this->sugar->refresh()->quantity);
        $this->assertTrue($wrong->purchased_at->equalTo(Purchase::query()->latest('id')->first()->purchased_at));
    }

    public function test_reports_count_only_the_right_purchase(): void
    {
        $wrong = $this->buy($this->user('admin'), ['items' => [$this->item($this->sugar, 100, 50, null, ['expiry_date' => now()->addDays(5)->toDateString()])]]);
        $this->edit($wrong, $this->form(['items' => [$this->item($this->sugar, 10, 50)]]))->assertSessionHasNoErrors();

        $today = now()->toDateString();
        $report = app(PurchaseReportService::class);
        $this->assertSame([1, 500.0], [$report->totals($today, $today)['count'], $report->totals($today, $today)['total']]);
        $this->assertSame(500.0, $report->bySupplier($today, $today)->first()->total);
        $this->assertSame(10.0, $report->byProduct($today, $today)->first()->qty);
        $balance = $report->supplierBalances($today, $today)->first();
        $this->assertSame([500.0, 0.0, 500.0], [$balance->purchases, $balance->returns, $balance->balance]);
        $this->assertSame(0, app(StockAgeService::class)->expiryLots(30)->count());
        $this->get(route('low-stocks'))->assertOk();
        $this->get(route('suppliers.ledger', $this->supplier))->assertOk()->assertSee('Purchase corrected');
    }

    public function test_who_may_correct_and_what_blocks_it(): void
    {
        $admin = $this->user('admin');
        $purchase = $this->buy($admin);

        $this->actingAs($this->user('cashier'))->get(route('purchases.edit', $purchase))->assertForbidden();
        $this->post(route('purchases.cancel', $purchase), ['reason' => 'x'])->assertForbidden();

        $this->actingAs($admin)->post(route('purchases.returns.store', $purchase), ['quantities' => [$purchase->items->first()->id => 1], 'reason' => 'damaged'])->assertSessionHasNoErrors();
        $this->get(route('purchases.edit', $purchase))->assertRedirect(route('purchases.show', $purchase))->assertSessionHasErrors(['purchase']);
        $this->post(route('purchases.cancel', $purchase), ['reason' => 'x'])->assertSessionHasErrors(['purchase']);
        $this->get(route('purchases.show', $purchase))->assertOk()->assertDontSee('Cancel purchase');

        SyncService::put('device_role', 'counter');
        $this->edit($purchase, $this->form())->assertSessionHasErrors(['purchase']);
    }

    public function test_a_correction_arrives_from_the_office_pc(): void
    {
        $wrong = $this->buy($this->user('admin'));
        $right = $this->buy(auth()->user(), ['items' => [$this->item($this->sugar, 1, 50)]]);
        $row = ['uuid' => (string) Str::uuid(), 'purchase_uuid' => $wrong->uuid, 'replaced_by_uuid' => $right->uuid, 'user_uuid' => null,
            'reason' => 'Wrong', 'voided_at' => '2026-12-31 10:00:00', 'created_at' => '2026-12-31 10:00:00', 'updated_at' => '2026-12-31 10:00:00'];
        $sync = app(SyncService::class);
        $apply = fn (array $r) => $sync->applyChange(['id' => 1, 'table' => 'purchase_voids', 'uuid' => $r['uuid'], 'action' => 'upsert', 'row' => $r]);

        // Its purchase has not arrived yet: it waits
        $this->assertFalse($apply(['uuid' => (string) Str::uuid(), 'purchase_uuid' => (string) Str::uuid()] + $row));
        $this->assertTrue($apply($row));
        $this->assertTrue($apply($row));

        $this->assertSame('2026-12-31 10:00:00', $wrong->fresh()->voided_at->toDateTimeString());
        $this->assertSame(1, PurchaseVoid::query()->count());
        $this->assertTrue($right->corrects()->exists());

        // The purchase sent once more does not bring it back to life
        Purchase::applyFromServer($wrong->toSync(), true);
        $this->assertNotNull($wrong->fresh()->voided_at);
        $this->assertContains('purchase_voids', config('sync.office_only'));
        $order = array_flip(array_keys(SyncService::MODELS));
        $this->assertGreaterThan($order['purchases'], $order['purchase_voids']);
    }
}
