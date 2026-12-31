<?php

namespace Tests\Feature;

use App\Models\CashAdjustment;
use App\Models\CashSession;
use App\Models\Category;
use App\Models\Customer;
use App\Models\Product;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\Unit;
use App\Models\User;
use App\Services\CashSessionService;
use App\Services\CashSummaryService;
use App\Services\LedgerService;
use App\Services\NotificationService;
use App\Services\ReturnService;
use App\Services\SaleService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use LogicException;
use Tests\TestCase;

/**
 * Day-open enforcement, closed-day corrections, and the per-cashier / non-cash breakdowns.
 * phpunit.xml turns POS_REQUIRE_OPEN_DAY off for the older tests; here it is switched on.
 */
class CashDayRulesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config(['pos.require_open_day' => true]);
    }

    private function product(): Product
    {
        $category = Category::firstOrCreate(['name' => 'Food'], ['slug' => 'food', 'is_active' => true]);
        $unit = Unit::query()->first()
            ?? Unit::forceCreate(['name' => 'Piece', 'short_name' => 'pc', 'is_active' => true]);

        return Product::create([
            'name' => 'Biscuit', 'barcode' => '123456', 'category_id' => $category->id,
            'unit_id' => $unit->id, 'purchase_price' => 60, 'selling_price' => 100,
            'quantity' => 100, 'alert_quantity' => 2, 'is_active' => true,
        ]);
    }

    private function sell(Product $p, string $method = 'cash', int $qty = 1, ?int $userId = null)
    {
        return app(SaleService::class)->create([
            'items' => [['product_id' => $p->id, 'quantity' => $qty]],
            'paid' => 100 * $qty,
            'payment_method' => $method,
        ], $userId);
    }

    private function assertNeedsOpenDay(callable $action): void
    {
        try {
            $action();
            $this->fail('Expected the action to be refused because no day is open.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('cash_session', $e->errors());
        }
    }

    // ------------------------------------------------------------------ #1 open day required

    public function test_a_sale_is_refused_when_no_day_is_open(): void
    {
        $p = $this->product();

        $this->assertNeedsOpenDay(fn () => $this->sell($p));
        $this->assertSame(0, Sale::count());
    }

    public function test_a_sale_works_once_the_day_is_open(): void
    {
        $p = $this->product();
        app(CashSessionService::class)->open(0, null);

        $this->assertSame('cash', $this->sell($p)->payment_method);
    }

    public function test_the_rule_can_be_switched_off(): void
    {
        config(['pos.require_open_day' => false]);

        $this->assertSame('cash', $this->sell($this->product())->payment_method);
    }

    public function test_a_cash_refund_is_refused_after_the_day_was_closed(): void
    {
        $p = $this->product();
        $service = app(CashSessionService::class);
        $session = $service->open(0, null);
        $sale = $this->sell($p);

        $service->close($session, 100, null, null);   // 0 opening + 100 cash sale = 100, no difference

        $item = SaleItem::query()->where('sale_id', $sale->id)->firstOrFail();

        $this->assertNeedsOpenDay(fn () => app(ReturnService::class)->create($sale, [
            'items' => [['sale_item_id' => $item->id, 'quantity' => 1, 'restock' => true]],
            'refund_method' => 'cash',
        ], null));
    }

    public function test_a_cash_customer_payment_needs_an_open_day_but_a_bank_payment_does_not(): void
    {
        $customer = Customer::create(['name' => 'Ali', 'phone' => '03001234567', 'is_active' => true]);
        $ledger = app(LedgerService::class);

        $this->assertNeedsOpenDay(fn () => $ledger->receivePayment($customer, 100, null, null, null, 'cash'));

        $entry = $ledger->receivePayment($customer, 100, null, null, null, 'bank');
        $this->assertSame('bank', $entry->payment_method);
    }

    // ------------------------------------------------------------------ #5 corrections after close

    private function shortDay(): CashSession
    {
        $service = app(CashSessionService::class);
        $session = $service->open(1000, null);

        return $service->close($session, 900, 'Counted twice, 100 short', null);   // difference -100
    }

    public function test_a_closed_day_can_be_corrected_without_editing_it(): void
    {
        $session = $this->shortDay();

        app(CashSessionService::class)->adjustClosed($session, 40, 'Found in the safe', null);

        $fresh = CashSession::findOrFail($session->id);
        $this->assertSame('-100.00', (string) $fresh->difference);   // the closed figures never change
        $this->assertSame(40.0, $fresh->adjustmentsTotal());
        $this->assertSame(-60.0, $fresh->adjustedDifference());
    }

    public function test_the_history_day_view_and_bell_show_the_difference_after_corrections(): void
    {
        $manager = User::factory()->create();
        $manager->forceFill(['role' => 'admin'])->save();
        $session = $this->shortDay();
        $this->actingAs($manager);

        $this->get(route('cash-history'))->assertOk()->assertSee('>Short</span>', false)->assertDontSee('At closing:');

        $this->post(route('cash-sessions.adjust', $session), ['amount' => 40, 'reason' => 'Found in the safe'])->assertSessionHasNoErrors();
        $this->assertSame('Short', $session->fresh()->differenceLabel());

        $this->post(route('cash-sessions.adjust', $session), ['amount' => 60, 'reason' => 'Found the rest'])->assertSessionHasNoErrors();

        $this->get(route('cash-history'))->assertOk()
            ->assertSee('>Balanced</span>', false)->assertDontSee('>Short</span>', false)
            ->assertSee('At closing:')->assertSee('>Corrected</span>', false);
        $this->get(route('cash-sessions.show', $session))->assertOk()
            ->assertSee('Difference at closing (Short)')->assertSee('Difference now (Balanced)');

        $bell = collect(app(NotificationService::class)->for($manager, fresh: true))->firstWhere('key', "day-closed:{$session->uuid}");
        $this->assertSame('The cash difference was corrected', $bell['text']);
    }

    public function test_corrections_need_a_closed_day_a_non_zero_amount_and_a_reason(): void
    {
        $service = app(CashSessionService::class);

        $open = $service->open(0, null);
        try {
            $service->adjustClosed($open, 10, 'x', null);
            $this->fail('An open day cannot be corrected.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('amount', $e->errors());
        }

        $service->close($open, 0, null, null);

        try {
            $service->adjustClosed($open, 0, 'x', null);
            $this->fail('A zero correction must be rejected.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('amount', $e->errors());
        }

        try {
            $service->adjustClosed($open, 5, '   ', null);
            $this->fail('A correction without a reason must be rejected.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('reason', $e->errors());
        }
    }

    public function test_a_correction_can_never_be_edited_or_deleted(): void
    {
        $adj = app(CashSessionService::class)->adjustClosed($this->shortDay(), 40, 'Found', null);

        $this->assertInstanceOf(CashAdjustment::class, $adj);

        try {
            $adj->update(['reason' => 'changed']);
            $this->fail('Edit must be blocked.');
        } catch (LogicException) {
            $this->addToAssertionCount(1);
        }

        try {
            $adj->delete();
            $this->fail('Delete must be blocked.');
        } catch (LogicException) {
            $this->addToAssertionCount(1);
        }
    }

    // ------------------------------------------------------------------ #3 per cashier / #2 non-cash

    public function test_cash_is_split_by_cashier_and_adds_up_to_the_expected_cash(): void
    {
        $aisha = User::factory()->create(['name' => 'Aisha']);
        $bilal = User::factory()->create(['name' => 'Bilal']);
        $p = $this->product();

        $service = app(CashSessionService::class);
        $session = $service->open(500, $aisha->id);

        $this->sell($p, 'cash', 1, $aisha->id);                       // +100
        $this->sell($p, 'cash', 2, $bilal->id);                       // +200
        $service->addMovement($session, 'out', 50, 'Tea', $bilal->id); // -50

        $summaries = app(CashSummaryService::class);
        $rows = $summaries->byUser($session);

        $this->assertSame(['Aisha', 'Bilal'], array_column($rows, 'name'));
        $this->assertSame([100.0, 150.0], array_column($rows, 'net'));

        // opening + every cashier's net = expected cash of the drawer
        $this->assertSame(
            $summaries->forSession($session)['expected'],
            500.0 + array_sum(array_column($rows, 'net')),
        );
    }

    public function test_non_cash_sales_are_listed_separately_and_do_not_change_expected_cash(): void
    {
        $p = $this->product();
        $session = app(CashSessionService::class)->open(500, null);

        $this->sell($p, 'card', 1);

        $summaries = app(CashSummaryService::class);
        $breakdown = $summaries->paymentBreakdown($session);

        $this->assertSame(1, $breakdown['sales']['card']['bills']);
        $this->assertSame(100.0, $breakdown['sales']['card']['received']);
        $this->assertSame(500.0, $summaries->forSession($session)['expected']);
    }
}
