<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Cheque;
use App\Models\Customer;
use App\Models\CustomerLedger;
use App\Models\MoneyAccount;
use App\Models\Product;
use App\Models\Sale;
use App\Models\Unit;
use App\Models\User;
use App\Services\AccountService;
use App\Services\CashSessionService;
use App\Services\CashSummaryService;
use App\Services\LedgerService;
use App\Services\NoteChequeService;
use App\Services\ReturnService;
use App\Services\SyncService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** A bank or wallet the shop adds itself can be chosen when a payment is taken, and holds that money. */
class OwnAccountPaymentTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private Product $product;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->create();
        $this->admin->forceFill(['role' => 'admin'])->save();
        $this->actingAs($this->admin);
        app(AccountService::class)->ensureDefaults();

        $category = Category::create(['name' => 'Food', 'slug' => 'food', 'is_active' => true]);
        $unit = Unit::query()->first() ?? Unit::forceCreate(['name' => 'Piece', 'short_name' => 'pc', 'is_active' => true]);
        $this->product = Product::create([
            'name' => 'Biscuit', 'barcode' => '123456', 'category_id' => $category->id, 'unit_id' => $unit->id,
            'purchase_price' => 60, 'selling_price' => 100, 'quantity' => 100, 'alert_quantity' => 2, 'is_active' => true,
        ]);
    }

    private function add(string $name = 'Meezan', string $type = 'bank'): MoneyAccount
    {
        $this->post(route('accounts.store'), ['name' => $name, 'type' => $type, 'opening_balance' => 0, 'is_active' => 1])
            ->assertSessionHasNoErrors();

        return MoneyAccount::query()->where('name', $name)->firstOrFail();
    }

    private function sell(string $method): Sale
    {
        $this->postJson(route('pos.checkout'), [
            'items' => [['product_id' => $this->product->id, 'quantity' => 1]], 'paid' => 100, 'payment_method' => $method,
        ])->assertSuccessful();

        return Sale::query()->latest('id')->firstOrFail();
    }

    private function balance(MoneyAccount $account): float
    {
        return app(AccountService::class)->statement($account->fresh())['balance'];
    }

    public function test_a_sale_paid_into_an_added_bank_lands_there_and_nowhere_else(): void
    {
        $meezan = $this->add();
        $this->get(route('pos'))->assertOk()->assertSee('data-m="'.$meezan->ownMethod().'">Meezan<', false);

        $session = app(CashSessionService::class)->open(0, $this->admin->id);
        $sale = $this->sell($meezan->ownMethod());

        $this->assertSame(100.0, $this->balance($meezan));
        $this->assertSame(0.0, $this->balance(MoneyAccount::query()->where('code', 'bank')->firstOrFail()));
        $this->assertSame('Meezan', $sale->methodLabel());

        $summaries = app(CashSummaryService::class);
        $this->assertEquals(0, $summaries->forSession($session)['expected']);
        $this->assertSame('Meezan', $summaries->paymentBreakdown($session)['sales'][$meezan->ownMethod()]['label']);
    }

    public function test_a_customer_payment_and_a_refund_use_the_added_wallet(): void
    {
        $wallet = $this->add('SadaPay', 'wallet');
        $customer = Customer::create(['name' => 'Ali', 'phone' => '03001234567', 'is_active' => true]);
        app(LedgerService::class)->receivePayment($customer, 250, null, $this->admin->id, null, $wallet->ownMethod());

        $entry = CustomerLedger::query()->latest('id')->firstOrFail();
        $this->assertSame('SadaPay', $entry->methodLabel());
        $this->assertLessThanOrEqual(20, strlen($entry->payment_method));   // the column on both sides holds 20
        $this->assertSame(250.0, $this->balance($wallet));

        // Nothing chosen: the money goes back the way it came
        $sale = $this->sell($wallet->ownMethod());
        $return = app(ReturnService::class)->create($sale, ['items' => [['sale_item_id' => $sale->items()->first()->id, 'quantity' => 1]]], $this->admin->id);
        $this->assertSame('SadaPay', $return->refundMethodLabel());
        $this->assertSame(250.0, $this->balance($wallet));
    }

    public function test_renaming_keeps_the_money_and_switching_off_only_removes_the_choice(): void
    {
        $meezan = $this->add();
        $sale = $this->sell($meezan->ownMethod());
        $save = fn (string $name, int $active) => $this->put(route('accounts.update', $meezan), [
            'name' => $name, 'type' => 'bank', 'opening_balance' => 0, 'is_active' => $active,
        ])->assertSessionHasNoErrors();

        $save('Meezan Saddar', 1);
        $this->assertSame('Meezan Saddar', $sale->fresh()->methodLabel());
        $this->assertSame(100.0, $this->balance($meezan));

        $save('Meezan Saddar', 0);
        $this->assertArrayNotHasKey($meezan->ownMethod(), Sale::paymentMethods());
        $this->assertArrayHasKey($meezan->ownMethod(), Sale::reportMethods());
        $this->assertSame('Meezan Saddar', $sale->fresh()->methodLabel());
        $this->postJson(route('pos.checkout'), [
            'items' => [['product_id' => $this->product->id, 'quantity' => 1]], 'paid' => 100, 'payment_method' => $meezan->ownMethod(),
        ])->assertUnprocessable();
    }

    public function test_the_default_bank_shows_its_new_name_and_an_extra_cash_box_is_no_payment_method(): void
    {
        $bank = MoneyAccount::query()->where('code', 'bank')->firstOrFail();
        $this->assertSame('Bank Transfer', Sale::paymentMethods()['bank']);

        $bank->update(['name' => 'HBL']);
        $this->assertSame('HBL', Sale::paymentMethods()['bank']);

        $safe = $this->add('Safe', 'cash');
        $this->assertArrayNotHasKey($safe->ownMethod(), Sale::paymentMethods());
    }

    public function test_a_cleared_customer_cheque_goes_into_the_bank_chosen_for_it(): void
    {
        $meezan = $this->add();
        $customer = Customer::create(['name' => 'Ali', 'phone' => '03001234567', 'is_active' => true]);
        $cheque = Cheque::create([
            'direction' => 'in', 'party' => 'customer', 'customer_id' => $customer->id, 'cheque_no' => '77', 'amount' => 500,
            'cheque_date' => now()->toDateString(), 'status' => Cheque::PENDING, 'money_account_id' => $meezan->id,
        ]);

        app(NoteChequeService::class)->setStatus($cheque, Cheque::CLEARED, null, null, $this->admin->id);

        $this->assertSame(500.0, $this->balance($meezan));
    }

    public function test_a_counter_pc_cannot_add_an_account(): void
    {
        SyncService::put('device_role', 'counter');

        $this->post(route('accounts.store'), ['name' => 'Meezan', 'type' => 'bank', 'opening_balance' => 0, 'is_active' => 1])->assertForbidden();
    }
}
