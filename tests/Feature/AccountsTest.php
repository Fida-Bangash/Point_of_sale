<?php

namespace Tests\Feature;

use App\Models\AccountEntry;
use App\Models\CashSession;
use App\Models\Category;
use App\Models\ExpenseCategory;
use App\Models\MoneyAccount;
use App\Models\Product;
use App\Models\Unit;
use App\Services\AccountService;
use App\Services\CashSessionService;
use App\Services\CashSummaryService;
use App\Services\SaleService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use LogicException;
use Tests\TestCase;

/** Accounts (till / bank / wallets): balances, transfers, expenses, corrections and the drawer link. */
class AccountsTest extends TestCase
{
    use RefreshDatabase;

    private AccountService $accounts;

    protected function setUp(): void
    {
        parent::setUp();

        config(['pos.require_open_day' => true]);

        $this->accounts = app(AccountService::class);
        $this->accounts->ensureDefaults();

        ExpenseCategory::createNamed('Rent');
        ExpenseCategory::createNamed('Electricity');
    }

    private function account(string $code): MoneyAccount
    {
        return MoneyAccount::query()->where('code', $code)->firstOrFail();
    }

    private function balance(string $code): float
    {
        return collect($this->accounts->balances())
            ->first(fn (array $b) => $b['account']->code === $code)['balance'];
    }

    private function setOpening(string $code, float $amount): void
    {
        $a = $this->account($code);

        $this->accounts->save([
            'name' => $a->name, 'type' => $a->type, 'methods' => $a->methodList(),
            'opening_balance' => $amount, 'is_active' => true,
        ], $a);
    }

    private function sell(string $method): void
    {
        $category = Category::firstOrCreate(['name' => 'Food'], ['slug' => 'food', 'is_active' => true]);
        $unit     = Unit::query()->first()
            ?? Unit::forceCreate(['name' => 'Piece', 'short_name' => 'pc', 'is_active' => true]);

        $product = Product::create([
            'name' => 'Biscuit ' . $method, 'barcode' => 'B' . $method, 'category_id' => $category->id,
            'unit_id' => $unit->id, 'purchase_price' => 60, 'selling_price' => 100,
            'quantity' => 100, 'alert_quantity' => 2, 'is_active' => true,
        ]);

        app(SaleService::class)->create([
            'items'          => [['product_id' => $product->id, 'quantity' => 1]],
            'paid'           => 100,
            'payment_method' => $method,
        ], null);
    }

    private function assertRejected(callable $action, string $field): void
    {
        try {
            $action();
            $this->fail('Expected a validation error on ' . $field);
        } catch (ValidationException $e) {
            $this->assertArrayHasKey($field, $e->errors());
        }
    }

    public function test_default_accounts_are_created_once(): void
    {
        $this->accounts->ensureDefaults();

        $this->assertSame(['bank', 'easypaisa', 'jazzcash', 'till'], MoneyAccount::query()->orderBy('code')->pluck('code')->all());
        $this->assertTrue($this->account('till')->holdsCash());
        $this->assertSame($this->account('till')->id, MoneyAccount::cashAccount()?->id);
    }

    public function test_sales_land_in_the_account_of_their_payment_method(): void
    {
        $this->setOpening('till', 1000);
        app(CashSessionService::class)->open(1000, null);

        $this->sell('cash');
        $this->sell('card');
        $this->sell('easypaisa');

        $this->assertSame(1100.0, $this->balance('till'));
        $this->assertSame(100.0, $this->balance('bank'));
        $this->assertSame(100.0, $this->balance('easypaisa'));
        $this->assertSame(0.0, $this->balance('jazzcash'));
    }

    public function test_a_transfer_from_the_till_moves_the_money_and_the_drawer_follows(): void
    {
        $this->setOpening('till', 1000);
        $session = app(CashSessionService::class)->open(1000, null);

        $this->accounts->transfer($this->account('till'), $this->account('bank'), 300, 'Bank deposit', null);

        $this->assertSame(700.0, $this->balance('till'));
        $this->assertSame(300.0, $this->balance('bank'));
        $this->assertSame(
            $this->balance('till'),
            app(CashSummaryService::class)->forSession($session)['expected'],
            'The till balance and the cash drawer must agree.'
        );
    }

    public function test_closing_the_day_counts_account_entries(): void
    {
        $this->setOpening('till', 1000);
        $service = app(CashSessionService::class);
        $session = $service->open(1000, null);

        $this->accounts->transfer($this->account('till'), $this->account('bank'), 300, null, null);

        $closed = $service->close($session, 700, null, null);   // 1000 - 300 deposited = 700, no difference

        $this->assertSame('0.00', (string) $closed->difference);
    }

    public function test_cash_account_entries_need_an_open_day(): void
    {
        $this->setOpening('till', 1000);

        $this->assertRejected(
            fn () => $this->accounts->transfer($this->account('till'), $this->account('bank'), 100, null, null),
            'cash_session'
        );
    }

    public function test_money_cannot_leave_an_account_that_does_not_hold_it(): void
    {
        $this->assertRejected(
            fn () => $this->accounts->transfer($this->account('bank'), $this->account('easypaisa'), 50, null, null),
            'amount'
        );
        $this->assertRejected(
            fn () => $this->accounts->expense($this->account('bank'), 50, 'Rent', null, null),
            'amount'
        );
    }

    public function test_an_expense_reduces_the_account(): void
    {
        app(CashSessionService::class)->open(0, null);
        $this->sell('card');                                   // bank +100

        $entry = $this->accounts->expense($this->account('bank'), 40, 'Electricity', 'November bill', null);

        $this->assertSame(60.0, $this->balance('bank'));
        $this->assertSame('-40.00', (string) $entry->amount);
        $this->assertSame(AccountEntry::EXPENSE, $entry->type);
    }

    public function test_a_payment_method_can_belong_to_one_account_only(): void
    {
        $easypaisa = $this->account('easypaisa');

        $this->assertRejected(fn () => $this->accounts->save([
            'name' => 'Easypaisa', 'type' => 'wallet', 'methods' => ['easypaisa', 'card'],
            'opening_balance' => 0, 'is_active' => true,
        ], $easypaisa), 'methods');
    }

    public function test_a_correction_needs_a_reason_and_entries_cannot_be_edited(): void
    {
        $bank = $this->account('bank');

        $this->assertRejected(fn () => $this->accounts->adjust($bank, 50, '  ', null), 'reason');
        $this->assertRejected(fn () => $this->accounts->adjust($bank, 0, 'x', null), 'amount');

        $entry = $this->accounts->adjust($bank, 50, 'Found in the bank statement', null);
        $this->assertSame(50.0, $this->balance('bank'));

        $this->expectException(LogicException::class);
        $entry->update(['note' => 'changed']);
    }

    public function test_activity_before_the_opening_date_is_ignored(): void
    {
        app(CashSessionService::class)->open(0, null);
        $this->sell('card');

        $bank = $this->account('bank');
        MoneyAccount::query()->whereKey($bank->id)->update(['opening_date' => now()->addMinute()]);

        $this->assertSame(0.0, $this->balance('bank'));
    }
}
