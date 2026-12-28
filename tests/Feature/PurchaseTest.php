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
use App\Services\SyncService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use RuntimeException;
use Tests\TestCase;

/** Steps 2 and 3 of purchases: buying stock, rate update, paying suppliers, sending goods back. */
class PurchaseTest extends TestCase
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

    // ------------------------------------------------------------------ step 2: purchase

    public function test_a_purchase_on_credit_adds_stock_updates_rates_and_the_supplier_balance(): void
    {
        $admin = $this->user('admin');

        $this->actingAs($admin)->post(route('purchases.store'), $this->form())->assertSessionHasNoErrors();

        $purchase = Purchase::firstOrFail();
        $this->assertSame(2450.0, (float) $purchase->total);   // 20 x 110 + 5 x 50
        $this->assertSame(0.0, (float) $purchase->paid);
        $this->assertStringStartsWith('PUR-', $purchase->purchase_no);

        // stock and the rate update (last purchase rate)
        $this->tea->refresh();
        $this->assertSame(30.0, (float) $this->tea->quantity);
        $this->assertSame(110.0, (float) $this->tea->purchase_price);
        $this->assertSame(160.0, (float) $this->tea->selling_price);
        $this->assertSame(5.0, (float) $this->sugar->refresh()->quantity);
        $this->assertSame(70.0, (float) $this->sugar->selling_price);   // left empty: price kept

        $item = PurchaseItem::where('product_id', $this->tea->id)->firstOrFail();
        $this->assertSame(100.0, (float) $item->previous_cost);

        $this->assertDatabaseHas('stock_movements', [
            'product_id' => $this->tea->id, 'type' => StockMovement::PURCHASE, 'quantity' => 20, 'ref_uuid' => $purchase->uuid,
        ]);

        // the whole bill went on credit, no money moved
        $this->assertSame(2450.0, $this->supplier->currentBalance());
        $this->assertDatabaseCount('account_entries', 0);

        foreach (['purchases', 'purchase_items', 'supplier_ledger', 'stock_movements', 'products'] as $table) {
            $this->assertDatabaseHas('sync_queue', ['table_name' => $table]);
        }

        $this->actingAs($admin)->get(route('purchases.show', $purchase))->assertOk()
            ->assertSee($purchase->purchase_no)->assertSee('B-77')->assertSee('Tea');
        $this->actingAs($admin)->get(route('purchases'))->assertOk()->assertSee($purchase->purchase_no);
        $this->actingAs($admin)->get(route('purchases.create'))->assertOk()->assertSee('Ali Traders');
    }

    public function test_paying_part_of_a_purchase_from_the_bank(): void
    {
        $this->setOpening('bank', 5000);

        $this->actingAs($this->user('admin'))->post(route('purchases.store'), $this->form([
            'discount' => '50', 'paid' => '1000', 'money_account_id' => $this->account('bank')->id,
        ]))->assertSessionHasNoErrors();

        $purchase = Purchase::firstOrFail();
        $this->assertSame(2400.0, (float) $purchase->total);
        $this->assertSame(1400.0, $purchase->due());
        $this->assertSame(1400.0, $this->supplier->currentBalance());   // + 2400 purchase, - 1000 paid
        $this->assertSame(4000.0, $this->balance('bank'));
        $this->assertDatabaseHas('account_entries', ['type' => AccountEntry::SUPPLIER_PAYMENT, 'amount' => -1000]);
    }

    public function test_paying_from_the_till_needs_an_open_day_and_enough_cash(): void
    {
        $admin = $this->user('admin');
        $till  = $this->account('till')->id;

        $this->actingAs($admin)->post(route('purchases.store'), $this->form(['paid' => '500', 'money_account_id' => $till]))
            ->assertSessionHasErrors();
        $this->assertDatabaseCount('purchases', 0);   // nothing half-saved
        $this->assertSame(10.0, (float) $this->tea->refresh()->quantity);

        app(CashSessionService::class)->open(300, null);
        $this->setOpening('till', 1000);   // the account has enough, but the drawer only holds 300

        $this->actingAs($admin)->post(route('purchases.store'), $this->form(['paid' => '500', 'money_account_id' => $till]))
            ->assertSessionHasErrors('amount');
        $this->assertDatabaseCount('purchases', 0);

        $this->actingAs($admin)->post(route('purchases.store'), $this->form(['paid' => '200', 'money_account_id' => $till]))
            ->assertSessionHasNoErrors();
        $this->assertSame(2250.0, $this->supplier->currentBalance());
    }

    public function test_wrong_purchases_are_refused(): void
    {
        $admin = $this->user('admin');
        $inactive = Supplier::create(['name' => 'Gone', 'is_active' => false]);

        $cases = [
            'supplier_id'  => ['supplier_id' => $inactive->id],
            'items'        => ['items' => [['product_id' => $this->tea->id, 'quantity' => '0', 'unit_cost' => '10']]],
            'discount'     => ['discount' => '99999'],
            'paid'         => ['paid' => '99999', 'money_account_id' => $this->account('bank')->id],
            'purchased_at' => ['purchased_at' => now()->addDays(2)->toDateString()],
        ];

        foreach ($cases as $field => $override) {
            $this->actingAs($admin)->post(route('purchases.store'), $this->form($override))->assertSessionHasErrors($field);
        }

        // the same product twice
        $this->actingAs($admin)->post(route('purchases.store'), $this->form(['items' => [
            ['product_id' => $this->tea->id, 'quantity' => '1', 'unit_cost' => '10'],
            ['product_id' => $this->tea->id, 'quantity' => '2', 'unit_cost' => '10'],
        ]]))->assertSessionHasErrors('items');

        $this->assertDatabaseCount('purchases', 0);
        $this->assertDatabaseCount('supplier_ledger', 0);
    }

    public function test_a_past_bill_date_is_kept(): void
    {
        $this->actingAs($this->user('admin'))->post(route('purchases.store'), $this->form([
            'purchased_at' => now()->subDays(3)->toDateString(),
        ]))->assertSessionHasNoErrors();

        $this->assertSame(now()->subDays(3)->toDateString(), Purchase::firstOrFail()->purchased_at->toDateString());
    }

    // ------------------------------------------------------------------ step 3: payments

    public function test_paying_a_supplier_lowers_the_supplier_balance_and_the_account(): void
    {
        $admin = $this->user('admin');
        $this->setOpening('bank', 3000);
        SupplierLedger::create(['supplier_id' => $this->supplier->id, 'type' => 'opening', 'amount' => 2000, 'entry_date' => now()]);

        $this->actingAs($admin)->post(route('suppliers.payments.store', $this->supplier), [
            'amount' => '1500', 'money_account_id' => $this->account('bank')->id, 'note' => 'cheque 44',
        ])->assertSessionHasNoErrors();

        $this->assertSame(500.0, $this->supplier->currentBalance());
        $this->assertSame(1500.0, $this->balance('bank'));

        $line  = SupplierLedger::where('type', 'payment')->firstOrFail();
        $entry = AccountEntry::where('type', AccountEntry::SUPPLIER_PAYMENT)->firstOrFail();
        $this->assertSame($line->uuid, $entry->transfer_uuid);
        $this->assertStringContainsString('cheque 44', $entry->note);

        // more than the account holds
        $this->actingAs($admin)->post(route('suppliers.payments.store', $this->supplier), [
            'amount' => '5000', 'money_account_id' => $this->account('bank')->id,
        ])->assertSessionHasErrors('amount');
        $this->assertSame(500.0, $this->supplier->currentBalance());

        $this->actingAs($admin)->get(route('suppliers.ledger', $this->supplier))->assertOk()
            ->assertSee('Pay supplier')->assertSee('Payment: cheque 44');
    }

    // ------------------------------------------------------------------ step 3: returns

    public function test_returning_goods_takes_stock_out_and_lowers_the_supplier_balance(): void
    {
        $admin = $this->user('admin');
        $this->setOpening('bank', 1000);

        // 20 tea at 110 and 5 sugar at 50 = 2450, 10% discount -> 2205
        $this->actingAs($admin)->post(route('purchases.store'), $this->form(['discount' => '245']))->assertSessionHasNoErrors();
        $purchase = Purchase::firstOrFail();
        $teaLine  = $purchase->items()->where('product_id', $this->tea->id)->firstOrFail();

        $this->actingAs($admin)->post(route('purchases.returns.store', $purchase), [
            'quantities' => [$teaLine->id => '4'],
            'refund' => '200', 'money_account_id' => $this->account('bank')->id, 'reason' => 'damaged', 'note' => 'packets torn',
        ])->assertSessionHasNoErrors();

        $return = PurchaseReturn::firstOrFail();
        $this->assertSame('damaged', $return->reason);
        $this->assertDatabaseHas('supplier_ledger', ['type' => 'return', 'note' => 'Returned ' . $return->return_no . ' (' . $purchase->purchase_no . '), damaged / broken']);
        $this->assertSame(396.0, (float) $return->total);   // 4 x 99 (110 less the 10% discount)
        $this->assertSame(26.0, (float) $this->tea->refresh()->quantity);
        $this->assertDatabaseHas('stock_movements', ['type' => StockMovement::PURCHASE_RETURN, 'quantity' => -4, 'ref_uuid' => $return->uuid]);

        // account: 2205 - 396 returned + 200 handed back = 2009
        $this->assertSame(2009.0, $this->supplier->currentBalance());
        $this->assertSame(1200.0, $this->balance('bank'));

        // cannot send back more than was bought
        $this->actingAs($admin)->post(route('purchases.returns.store', $purchase), ['quantities' => [$teaLine->id => '17'], 'reason' => 'extra'])
            ->assertSessionHasErrors('quantities');
        // nor take back more money than the goods are worth
        $this->actingAs($admin)->post(route('purchases.returns.store', $purchase), [
            'quantities' => [$teaLine->id => '1'], 'refund' => '500', 'money_account_id' => $this->account('bank')->id, 'reason' => 'extra',
        ])->assertSessionHasErrors('refund');
        // the reason must be given, and be one of the list
        $this->actingAs($admin)->post(route('purchases.returns.store', $purchase), ['quantities' => [$teaLine->id => '1']])
            ->assertSessionHasErrors('reason');
        $this->actingAs($admin)->post(route('purchases.returns.store', $purchase), ['quantities' => [$teaLine->id => '1'], 'reason' => 'gift'])
            ->assertSessionHasErrors('reason');
        $this->assertSame(1, PurchaseReturn::count());

        $this->actingAs($admin)->get(route('purchases.show', $purchase))->assertOk()->assertSee($return->return_no)->assertSee('Damaged / broken')->assertSee('packets torn');
    }

    public function test_goods_already_sold_cannot_be_sent_back(): void
    {
        $admin = $this->user('admin');
        $this->actingAs($admin)->post(route('purchases.store'), $this->form())->assertSessionHasNoErrors();
        $sugarLine = Purchase::firstOrFail()->items()->where('product_id', $this->sugar->id)->firstOrFail();

        $this->sugar->refresh()->update(['quantity' => 2]);   // 3 of the 5 were sold

        $this->actingAs($admin)->post(route('purchases.returns.store', $sugarLine->purchase_id), ['quantities' => [$sugarLine->id => '3'], 'reason' => 'expired'])
            ->assertSessionHasErrors('quantities');
        $this->assertSame(0, PurchaseReturn::count());
    }

    public function test_the_purchase_returns_page_lists_and_filters_returns(): void
    {
        $admin = $this->user('admin');
        $this->actingAs($admin)->post(route('purchases.store'), $this->form())->assertSessionHasNoErrors();
        $purchase  = Purchase::firstOrFail();
        $teaLine   = $purchase->items()->where('product_id', $this->tea->id)->firstOrFail();
        $sugarLine = $purchase->items()->where('product_id', $this->sugar->id)->firstOrFail();

        $this->actingAs($admin)->post(route('purchases.returns.store', $purchase), ['quantities' => [$teaLine->id => '2'], 'reason' => 'damaged', 'note' => 'wet boxes'])
            ->assertSessionHasNoErrors();
        $this->actingAs($admin)->post(route('purchases.returns.store', $purchase), ['quantities' => [$sugarLine->id => '1'], 'reason' => 'extra'])
            ->assertSessionHasNoErrors();
        [$damaged, $extra] = PurchaseReturn::orderBy('id')->get()->all();

        $this->actingAs($admin)->get(route('purchase-returns'))->assertOk()
            ->assertSee($damaged->return_no)->assertSee($extra->return_no)->assertSee('wet boxes')
            ->assertSee('Damaged / broken')->assertSee('Extra (more than ordered)')->assertSee($purchase->purchase_no);

        $this->actingAs($admin)->get(route('purchase-returns', ['reason' => 'extra']))->assertOk()
            ->assertSee($extra->return_no)->assertDontSee($damaged->return_no);

        $this->actingAs($admin)->get(route('purchase-returns', ['reason' => 'gift']))->assertSessionHasErrors('reason');

        // the report splits returns by reason
        $this->actingAs($admin)->get(route('purchase-report'))->assertOk()->assertSee('Returns by reason')->assertSee('Damaged / broken');

        // a cashier may not see purchases
        $this->actingAs($this->user('cashier'))->get(route('purchase-returns'))->assertForbidden();
    }

    // ------------------------------------------------------------------ who may do what

    public function test_roles_and_the_counter_pc(): void
    {
        $this->actingAs($this->user('cashier'))->get(route('purchases'))->assertForbidden();
        $this->actingAs($this->user('cashier'))->post(route('purchases.store'), $this->form())->assertForbidden();

        // stock keeper: may buy, may not pay
        $stock = $this->user('stock');
        $this->actingAs($stock)->get(route('purchases.create'))->assertOk()->assertDontSee('Paid now');
        $this->actingAs($stock)->post(route('purchases.store'), $this->form(['paid' => '100', 'money_account_id' => $this->account('bank')->id]))
            ->assertSessionHasErrors('paid');
        $this->actingAs($stock)->post(route('purchases.store'), $this->form())->assertSessionHasNoErrors();
        $this->actingAs($stock)->post(route('suppliers.payments.store', $this->supplier), ['amount' => '1', 'money_account_id' => 1])
            ->assertForbidden();

        // counter PC: view only
        $admin = $this->user('admin');
        SyncService::put('device_role', 'counter');
        $this->actingAs($admin)->get(route('purchases'))->assertOk()->assertSee('recorded on the office PC')->assertDontSee('New purchase');
        $this->actingAs($admin)->get(route('purchases.create'))->assertForbidden();
        $this->actingAs($admin)->post(route('purchases.store'), $this->form())->assertSessionHasErrors('purchase');

        $this->assertSame(1, Purchase::count());
    }

    // ------------------------------------------------------------------ sync

    public function test_a_purchase_arrives_from_the_office_pc(): void
    {
        $stamp = '2026-12-17 10:00:00';
        $purchaseUuid = (string) Str::uuid();
        $itemUuid = (string) Str::uuid();

        $item = [
            'uuid' => $itemUuid, 'purchase_uuid' => $purchaseUuid, 'product_uuid' => $this->tea->uuid,
            'product_name' => 'Tea', 'quantity' => '20.000', 'unit_cost' => '110.00', 'line_total' => '2200.00',
            'previous_cost' => '100.00', 'selling_price' => null, 'created_at' => $stamp, 'updated_at' => $stamp,
        ];

        try {
            PurchaseItem::applyFromServer($item, true);
            $this->fail('A purchase line was saved without its purchase.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('Waiting for Purchase', $e->getMessage());
        }

        Purchase::applyFromServer([
            'uuid' => $purchaseUuid, 'purchase_no' => 'PUR-A20261217-0001', 'supplier_uuid' => $this->supplier->uuid,
            'user_uuid' => null, 'money_account_uuid' => null, 'bill_no' => 'B1', 'subtotal' => '2200.00', 'discount' => '0.00',
            'total' => '2200.00', 'paid' => '0.00', 'note' => null, 'purchased_at' => $stamp,
            'created_at' => $stamp, 'updated_at' => $stamp,
        ], true);
        PurchaseItem::applyFromServer($item, true);

        $this->assertSame(1, Purchase::firstOrFail()->items()->count());
        // stock comes only through stock movements, so a synced purchase line never adds stock twice
        $this->assertSame(10.0, (float) $this->tea->refresh()->quantity);
        $this->assertDatabaseMissing('sync_queue', ['table_name' => 'purchases']);
    }

    public function test_purchase_tables_sync_in_order_and_only_from_the_office(): void
    {
        $tables = array_keys(SyncService::MODELS);
        $order  = ['suppliers', 'supplier_ledger', 'purchases', 'purchase_items', 'purchase_returns', 'purchase_return_items'];

        foreach (array_slice($order, 1) as $i => $table) {
            $this->assertGreaterThan(array_search($order[$i], $tables, true), array_search($table, $tables, true), $table);
            $this->assertContains($table, config('sync.office_only'));
        }

        $this->assertGreaterThan(array_search('products', $tables, true), array_search('purchase_items', $tables, true));
        $this->assertGreaterThan(array_search('money_accounts', $tables, true), array_search('purchases', $tables, true));
    }
}
