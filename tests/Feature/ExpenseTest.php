<?php

namespace Tests\Feature;

use App\Models\AccountEntry;
use App\Models\Category;
use App\Models\ExpenseCategory;
use App\Models\MoneyAccount;
use App\Models\Product;
use App\Models\Unit;
use App\Models\User;
use App\Services\AccountService;
use App\Services\CashSessionService;
use App\Services\ExpenseService;
use App\Services\ProfitLossService;
use App\Services\SaleService;
use App\Services\SyncService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/** Expenses, expense categories, the expense report, profit & loss and the dashboard figures. */
class ExpenseTest extends TestCase
{
    use RefreshDatabase;

    private AccountService $accounts;
    private ExpenseService $expenses;
    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-12-10 12:00:00');
        config(['pos.require_open_day' => true]);

        $this->accounts = app(AccountService::class);
        $this->expenses = app(ExpenseService::class);
        $this->accounts->ensureDefaults();
        $this->admin = User::factory()->create(['role' => 'admin']);

        ExpenseCategory::createNamed('Rent');
        ExpenseCategory::createNamed('Electricity');

        app(CashSessionService::class)->open(0, null);
    }

    private function bank(): MoneyAccount
    {
        return MoneyAccount::query()->where('code', 'bank')->firstOrFail();
    }

    /** One card sale: the bank gets the money. Cost 60, price 100. */
    private function sell(float $price = 100, float $cost = 60): void
    {
        $category = Category::firstOrCreate(['name' => 'Food'], ['slug' => 'food', 'is_active' => true]);
        $unit = Unit::query()->first() ?? Unit::forceCreate(['name' => 'Piece', 'short_name' => 'pc', 'is_active' => true]);

        $product = Product::create([
            'name' => 'Item ' . uniqid(), 'barcode' => 'B' . uniqid(), 'category_id' => $category->id,
            'unit_id' => $unit->id, 'purchase_price' => $cost, 'selling_price' => $price,
            'quantity' => 100, 'alert_quantity' => 2, 'is_active' => true,
        ]);

        app(SaleService::class)->create([
            'items' => [['product_id' => $product->id, 'quantity' => 1]], 'paid' => $price, 'payment_method' => 'card',
        ], null);
    }

    private function spend(float $amount, string $category = 'Rent'): AccountEntry
    {
        return $this->accounts->expense($this->bank(), $amount, $category, null, $this->admin->id);
    }

    private function errorsOf(callable $action): array
    {
        try {
            $action();
        } catch (ValidationException $e) {
            return $e->errors();
        }

        $this->fail('Expected a validation error.');
    }

    // ------------------------------------------------------------------ voids and totals

    public function test_a_void_in_a_later_month_takes_the_expense_out_of_its_own_month(): void
    {
        // Paid on 20 November (stored directly: the bank account only opens in December in this test).
        AccountEntry::create([
            'money_account_id' => $this->bank()->id, 'type' => 'expense', 'amount' => -40,
            'category' => 'Rent', 'entry_date' => '2026-11-20 10:00:00',
        ]);
        $this->assertSame(40.0, $this->expenses->totalBetween('2026-11-01', '2026-11-30'));

        $this->travelTo('2026-12-05 10:00:00');
        $this->expenses->void(AccountEntry::query()->where('type', 'expense')->firstOrFail(), $this->admin->id);

        $this->assertSame(0.0, $this->expenses->totalBetween('2026-11-01', '2026-11-30'));
        $this->assertSame(0.0, $this->expenses->totalBetween('2026-12-01', '2026-12-31'));
        // Not -0.0, which would show as "-0.00".
        $this->assertSame('0.00', number_format($this->expenses->totalBetween('2026-11-01', '2026-11-30'), 2));
    }

    public function test_totals_leave_voided_expenses_out_and_group_by_category(): void
    {
        $this->sell();
        $this->spend(30, 'Rent');
        $this->spend(20, 'Electricity');
        $voided = $this->spend(10, 'Rent');
        $this->expenses->void($voided, null);

        $filters = ['from' => '2026-12-01', 'to' => '2026-12-31'];
        $this->assertSame(50.0, $this->expenses->total($filters));
        $this->assertSame(
            ['Rent' => 30.0, 'Electricity' => 20.0],
            $this->expenses->byCategory($filters)->pluck('total', 'category')->all()
        );
        $this->assertSame(20.0, $this->expenses->total($filters + ['category' => 'Electricity']));
    }

    public function test_the_money_comes_back_when_an_expense_is_voided(): void
    {
        $this->sell();
        $entry = $this->spend(40);

        $void = $this->expenses->void($entry, null);

        $this->assertSame('40.00', (string) $void->amount);
        $this->assertSame($entry->uuid, $void->transfer_uuid);
        $this->assertSame(100.0, collect($this->accounts->balances())->first(fn ($b) => $b['account']->code === 'bank')['balance']);
    }

    public function test_an_expense_can_be_voided_once_and_only_an_expense(): void
    {
        $this->sell();
        $entry = $this->spend(40);
        $void = $this->expenses->void($entry, null);

        $this->assertArrayHasKey('expense', $this->errorsOf(fn () => $this->expenses->void($entry, null)));
        $this->assertArrayHasKey('expense', $this->errorsOf(fn () => $this->expenses->void($void, null)));
    }

    // ------------------------------------------------------------------ categories

    public function test_an_expense_needs_an_active_category_from_the_list(): void
    {
        $this->sell();

        $this->assertArrayHasKey('category', $this->errorsOf(fn () => $this->spend(10, 'Tea')));

        ExpenseCategory::findByName('Rent')->update(['is_active' => false]);
        $this->assertArrayHasKey('category', $this->errorsOf(fn () => $this->spend(10, 'Rent')));

        // Spelling is taken from the list.
        $this->assertSame('Electricity', $this->spend(10, ' electricity ')->category);
    }

    public function test_the_accounts_page_uses_the_category_list_too(): void
    {
        $this->sell();

        $this->actingAs($this->admin)->post(route('accounts.expense'), [
            'account_id' => $this->bank()->id, 'amount' => 10, 'category' => 'Typed freely',
        ])->assertSessionHasErrors('category');

        $this->assertSame(0, AccountEntry::query()->where('type', 'expense')->count());
        $this->assertNull(ExpenseCategory::findByName('Typed freely'));
    }

    public function test_the_same_name_gets_the_same_uuid_on_every_pc(): void
    {
        $this->assertSame(ExpenseCategory::uuidFor(' RENT '), ExpenseCategory::findByName('Rent')->uuid);
    }

    public function test_categories_are_unique_ignoring_case(): void
    {
        $this->actingAs($this->admin)->post(route('expense-categories.store'), ['name' => ' rent '])
            ->assertSessionHasErrors('name');
        $this->actingAs($this->admin)->post(route('expense-categories.store'), ['name' => 'Tea'])
            ->assertSessionHasNoErrors();

        $this->assertSame(3, ExpenseCategory::query()->count());
    }

    public function test_an_unused_category_can_be_renamed_and_deleted(): void
    {
        $tea = ExpenseCategory::createNamed('Tea');

        $this->actingAs($this->admin)->put(route('expense-categories.update', $tea), ['name' => 'Tea & snacks'])
            ->assertSessionHasNoErrors();
        $this->assertSame('Tea & snacks', $tea->fresh()->name);

        $this->actingAs($this->admin)->delete(route('expense-categories.destroy', $tea))->assertSessionHasNoErrors();
        $this->assertNull($tea->fresh());
        $this->assertDatabaseHas('sync_queue', ['table_name' => 'expense_categories', 'uuid' => $tea->uuid, 'action' => 'delete']);
    }

    public function test_a_used_category_can_only_be_switched_off(): void
    {
        $this->sell();
        $this->spend(10, 'Rent');
        $rent = ExpenseCategory::findByName('Rent');

        $this->actingAs($this->admin)->put(route('expense-categories.update', $rent), ['name' => 'House rent'])
            ->assertSessionHasErrors('name');
        $this->actingAs($this->admin)->delete(route('expense-categories.destroy', $rent))
            ->assertSessionHasErrors('name');
        $this->actingAs($this->admin)->post(route('expense-categories.toggle', $rent))->assertSessionHasNoErrors();

        $this->assertSame('Rent', $rent->fresh()->name);
        $this->assertFalse($rent->fresh()->is_active);
    }

    public function test_the_import_migration_turns_old_typed_names_into_categories(): void
    {
        AccountEntry::create([
            'money_account_id' => $this->bank()->id, 'type' => 'expense', 'amount' => -5,
            'category' => 'Tea', 'entry_date' => now(),
        ]);

        (require database_path('migrations/2026_12_16_100000_import_expense_categories.php'))->up();
        (require database_path('migrations/2026_12_16_100000_import_expense_categories.php'))->up();

        $this->assertSame(1, ExpenseCategory::query()->where('name', 'Tea')->count());
        $this->assertSame(ExpenseCategory::uuidFor('Tea'), ExpenseCategory::findByName('Tea')->uuid);
    }

    // ------------------------------------------------------------------ counter PC

    public function test_a_counter_pc_cannot_record_or_void_expenses_or_change_categories(): void
    {
        $this->sell();
        $entry = $this->spend(10);
        SyncService::put('device_role', 'counter');

        $this->assertArrayHasKey('expense', $this->errorsOf(fn () => $this->spend(10)));
        $this->assertArrayHasKey('expense', $this->errorsOf(fn () => $this->expenses->void($entry, null)));

        $this->actingAs($this->admin)->post(route('expense-categories.store'), ['name' => 'Tea'])
            ->assertSessionHasErrors('expense');
        $this->actingAs($this->admin)->get(route('expense-list'))->assertOk()
            ->assertSee('Expenses are recorded on the office PC');
    }

    // ------------------------------------------------------------------ pages

    public function test_the_pages_show_real_figures(): void
    {
        $this->sell();
        $this->spend(30, 'Rent');
        $this->expenses->void($this->spend(10, 'Electricity'), null);

        $this->actingAs($this->admin)->get(route('expense-list'))->assertOk()->assertSee('Voided');
        $this->actingAs($this->admin)->get(route('expense-category'))->assertOk()->assertSee('Electricity');
        $this->actingAs($this->admin)->get(route('expense-report', ['category' => 'Rent']))->assertOk()
            ->assertSee('Rent')->assertDontSee('<td>Electricity</td>', false);
        $this->actingAs($this->admin)->get(route('profit-and-loss'))->assertOk()->assertSee('Net profit');
        $this->actingAs($this->admin)->get(route('index'))->assertOk()->assertSee('Total Expense Amount');
    }

    public function test_the_csv_export_lists_counted_expenses(): void
    {
        $this->sell();
        $this->spend(30, 'Rent');
        $this->expenses->void($this->spend(10, 'Electricity'), null);

        $csv = $this->actingAs($this->admin)->get(route('expenses.export'))->assertOk()->streamedContent();

        $this->assertStringContainsString('Rent', $csv);
        $this->assertStringContainsString('30.00', $csv);
        $this->assertStringNotContainsString('Electricity', $csv);
    }

    public function test_a_cashier_sees_no_money_figures_on_the_dashboard(): void
    {
        $cashier = User::factory()->create(['role' => 'cashier']);

        $this->actingAs($cashier)->get(route('index'))->assertOk()->assertDontSee('Total Expense Amount');
        $this->actingAs($cashier)->get(route('profit-and-loss'))->assertForbidden();
    }

    // ------------------------------------------------------------------ profit & loss

    public function test_profit_and_loss_adds_up(): void
    {
        $this->sell(100, 60);
        $this->sell(50, 20);
        $this->spend(30, 'Rent');
        $this->expenses->void($this->spend(15, 'Electricity'), null);

        $pl = app(ProfitLossService::class)->forPeriod('2026-12-01', '2026-12-31');

        $this->assertSame(150.0, $pl['net_sales']);
        $this->assertSame(80.0, $pl['cost_of_goods']);
        $this->assertSame(70.0, $pl['gross_profit']);
        $this->assertSame(30.0, $pl['expenses']);
        $this->assertSame(40.0, $pl['net_profit']);
        $this->assertSame(2, $pl['invoices']);
    }

    public function test_profit_and_loss_takes_restocked_returns_off_sales_and_cost(): void
    {
        $this->sell(100, 60);
        $sale = \App\Models\Sale::query()->firstOrFail();

        // A return worth 100 whose goods went back on the shelf.
        $return = DB::table('sale_returns')->insertGetId([
            'uuid' => (string) \Illuminate\Support\Str::uuid(), 'return_no' => 'R-1', 'sale_id' => $sale->id,
            'refund_total' => 100, 'refund_method' => 'card', 'returned_at' => now(),
            'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('sale_return_items')->insert([
            'uuid' => (string) \Illuminate\Support\Str::uuid(), 'sale_return_id' => $return,
            'product_name' => 'x', 'quantity' => 1, 'unit_price' => 100, 'purchase_price' => 60,
            'refund_amount' => 100, 'restocked' => true, 'created_at' => now(), 'updated_at' => now(),
        ]);

        $pl = app(ProfitLossService::class)->forPeriod('2026-12-01', '2026-12-31');

        $this->assertSame(0.0, $pl['net_sales']);
        $this->assertSame(0.0, $pl['cost_of_goods']);
        $this->assertSame(0.0, $pl['net_profit']);
    }
}
