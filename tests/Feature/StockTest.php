<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use App\Models\Purchase;
use App\Models\StockAdjustment;
use App\Models\StockMovement;
use App\Models\Supplier;
use App\Models\Unit;
use App\Models\User;
use App\Services\NotificationService;
use App\Services\SyncService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use LogicException;
use Tests\TestCase;

/** Stock report, low stock alert and stock adjustments. */
class StockTest extends TestCase
{
    use RefreshDatabase;

    private Product $tea;     // 10 in stock, alert at 2, bought at 100, sold at 150

    private Product $sugar;   // out of stock

    private Product $rice;    // 3 in stock, alert at 5: low

    protected function setUp(): void
    {
        parent::setUp();

        $category = Category::firstOrCreate(['name' => 'Food'], ['slug' => 'food', 'is_active' => true]);
        $unit = Unit::query()->first() ?? Unit::forceCreate(['name' => 'Piece', 'short_name' => 'pc', 'is_active' => true]);

        $make = fn (string $name, float $qty, float $alert, float $cost, float $price) => Product::create([
            'name' => $name, 'barcode' => strtoupper(substr($name, 0, 2)).'1', 'category_id' => $category->id, 'unit_id' => $unit->id,
            'purchase_price' => $cost, 'selling_price' => $price, 'quantity' => $qty, 'alert_quantity' => $alert, 'is_active' => true,
        ]);

        $this->tea = $make('Tea', 10, 2, 100, 150);
        $this->sugar = $make('Sugar', 0, 2, 50, 70);
        $this->rice = $make('Rice', 3, 5, 200, 260);
    }

    private function user(string $role): User
    {
        $user = User::factory()->create();
        $user->forceFill(['role' => $role])->save();

        return $user;
    }

    // ------------------------------------------------------------------ stock report

    public function test_the_stock_report_shows_quantity_and_value(): void
    {
        // The bell in the header names low products too; here only the report's own rows count
        $this->mock(NotificationService::class)->shouldReceive('for')->andReturn([]);
        $admin = $this->user('admin');

        // value at cost: tea 10 x 100 + rice 3 x 200 = 1600; at selling price 10 x 150 + 3 x 260 = 2280
        $this->actingAs($admin)->get(route('inventory-report'))->assertOk()
            ->assertSee('Stock Report')->assertSee('Tea')->assertSee('Sugar')->assertSee('Rice')
            ->assertSee('1,600.00')->assertSee('2,280.00')->assertSee('680.00')
            ->assertSee('Out of stock');

        $this->actingAs($admin)->get(route('inventory-report', ['status' => 'low']))->assertOk()
            ->assertSee('Rice')->assertDontSee('Sugar')->assertDontSee('>Tea<', false);
        $this->actingAs($admin)->get(route('inventory-report', ['status' => 'out']))->assertOk()
            ->assertSee('Sugar')->assertDontSee('Rice');
        $this->actingAs($admin)->get(route('inventory-report', ['q' => 'ric']))->assertOk()
            ->assertSee('Rice')->assertDontSee('Sugar');

        $csv = $this->actingAs($admin)->get(route('inventory-report.csv'))->assertOk()->streamedContent();
        $this->assertStringContainsString('Stock value (cost)', $csv);
        $this->assertStringContainsString('Tea', $csv);
        $this->assertStringContainsString('1000.00', $csv);
    }

    public function test_inactive_products_are_marked_when_they_are_included(): void
    {
        $admin = $this->user('admin');
        $this->tea->update(['is_active' => false]);

        $this->actingAs($admin)->get(route('inventory-report'))->assertOk()
            ->assertDontSee('>Tea<', false)->assertDontSee('Active / Inactive');

        $this->actingAs($admin)->get(route('inventory-report', ['inactive' => 1]))->assertOk()
            ->assertSeeInOrder(['Rice', '>Active</span>', 'Sugar', '>Active</span>', 'Tea', '>Inactive</span>'], false);

        $csv = $this->actingAs($admin)->get(route('inventory-report.csv', ['inactive' => 1]))->assertOk()->streamedContent();
        $this->assertMatchesRegularExpression('/^Tea,.*,Inactive,/m', $csv);
        $this->assertMatchesRegularExpression('/^Rice,.*,Active,/m', $csv);
    }

    public function test_the_stock_keeper_sees_stock_but_not_money(): void
    {
        $stock = $this->user('stock');

        $this->actingAs($stock)->get(route('inventory-report'))->assertOk()->assertSee('Rice')->assertDontSee('1,600.00');
        $csv = $this->actingAs($stock)->get(route('inventory-report.csv'))->assertOk()->streamedContent();
        $this->assertStringNotContainsString('Stock value', $csv);

        $this->actingAs($this->user('cashier'))->get(route('inventory-report'))->assertForbidden();
    }

    // ------------------------------------------------------------------ low stock

    public function test_low_stock_lists_products_at_or_under_their_alert_level(): void
    {
        $admin = $this->user('admin');
        $supplier = Supplier::create(['name' => 'Ali Traders', 'is_active' => true]);

        // Rice was last bought from Ali Traders at 190
        $this->actingAs($admin)->post(route('purchases.store'), [
            'supplier_id' => $supplier->id, 'discount' => '0', 'paid' => '0',
            'items' => [['product_id' => $this->rice->id, 'quantity' => '1', 'unit_cost' => '190', 'selling_price' => '']],
        ])->assertSessionHasNoErrors();
        $this->assertSame(1, Purchase::count());

        $this->actingAs($admin)->get(route('low-stocks'))->assertOk()
            ->assertSee('Sugar')->assertSee('Rice')->assertDontSee('>Tea<', false)
            ->assertSee('Ali Traders')->assertSee('190.00')->assertSee('Never bought')
            ->assertSeeText('2 products are low on stock, 1 of them out of stock.')->assertDontSee('@if', false);

        // the dashboard warns, and the sidebar shows the count
        $this->actingAs($admin)->get(route('index'))->assertOk()
            ->assertSeeText('2 products are low on stock, 1 out of stock.')->assertDontSee('@if', false)->assertSee(route('low-stocks'));

        // once restocked above the alert level, the product leaves the list
        $this->rice->refresh()->update(['quantity' => 50]);
        $this->actingAs($admin)->get(route('low-stocks'))->assertOk()->assertDontSee('Rice');

        // an inactive product is not an alert
        $this->sugar->update(['is_active' => false]);
        $this->actingAs($admin)->get(route('low-stocks'))->assertOk()->assertSee('All products are above their alert quantity');
    }

    // ------------------------------------------------------------------ adjustments

    public function test_taking_out_damaged_stock(): void
    {
        $admin = $this->user('admin');

        $this->actingAs($admin)->post(route('stock-adjustment.store'), [
            'product_id' => $this->tea->id, 'mode' => 'out', 'quantity' => '3', 'reason' => 'damaged', 'note' => 'wet boxes',
        ])->assertSessionHasNoErrors()->assertRedirect(route('stock-adjustment'));

        $this->assertSame(7.0, (float) $this->tea->refresh()->quantity);

        $adj = StockAdjustment::firstOrFail();
        $this->assertSame(-3.0, (float) $adj->quantity);
        $this->assertSame(-300.0, (float) $adj->value);   // 3 x the purchase rate 100
        $this->assertSame('damaged', $adj->reason);
        $this->assertStringStartsWith('ADJ-', $adj->adjustment_no);

        $this->assertDatabaseHas('stock_movements', [
            'product_id' => $this->tea->id, 'type' => StockMovement::ADJUSTMENT, 'quantity' => -3,
            'ref_type' => 'stock_adjustment', 'ref_uuid' => $adj->uuid, 'note' => 'Damaged / broken',
        ]);

        $this->actingAs($admin)->get(route('stock-adjustment'))->assertOk()
            ->assertSee($adj->adjustment_no)->assertSee('Damaged / broken')->assertSee('wet boxes')->assertSee('300.00');

        // an adjustment is a record: it cannot be deleted
        $this->expectException(LogicException::class);
        $adj->delete();
    }

    public function test_adding_stock_and_setting_it_to_a_count(): void
    {
        $admin = $this->user('admin');

        $this->actingAs($admin)->post(route('stock-adjustment.store'), [
            'product_id' => $this->sugar->id, 'mode' => 'in', 'quantity' => '4', 'reason' => 'found',
        ])->assertSessionHasNoErrors();
        $this->assertSame(4.0, (float) $this->sugar->refresh()->quantity);

        // counted 8 tea on the shelf, the PC says 10: take 2 out
        $this->actingAs($admin)->post(route('stock-adjustment.store'), [
            'product_id' => $this->tea->id, 'mode' => 'count', 'quantity' => '8', 'reason' => 'count',
        ])->assertSessionHasNoErrors();
        $this->assertSame(8.0, (float) $this->tea->refresh()->quantity);
        $this->assertSame(-2.0, (float) StockAdjustment::where('product_id', $this->tea->id)->value('quantity'));

        // counting the same number again changes nothing
        $this->actingAs($admin)->post(route('stock-adjustment.store'), [
            'product_id' => $this->tea->id, 'mode' => 'count', 'quantity' => '8', 'reason' => 'count',
        ])->assertSessionHasErrors('quantity');

        // a count may also add: counted 5 rice, the PC says 3
        $this->actingAs($admin)->post(route('stock-adjustment.store'), [
            'product_id' => $this->rice->id, 'mode' => 'count', 'quantity' => '5', 'reason' => 'count',
        ])->assertSessionHasNoErrors();
        $this->assertSame(5.0, (float) $this->rice->refresh()->quantity);

        $this->assertSame(3, StockAdjustment::count());
    }

    public function test_wrong_adjustments_are_refused(): void
    {
        $admin = $this->user('admin');
        $post = fn (array $data) => $this->actingAs($admin)->post(route('stock-adjustment.store'), $data + [
            'product_id' => $this->tea->id, 'mode' => 'out', 'quantity' => '1', 'reason' => 'damaged',
        ]);

        $post(['quantity' => '11'])->assertSessionHasErrors('quantity');            // only 10 in stock
        $post(['quantity' => '0'])->assertSessionHasErrors('quantity');
        $post(['reason' => ''])->assertSessionHasErrors('reason');
        $post(['reason' => 'gift'])->assertSessionHasErrors('reason');
        $post(['mode' => 'in', 'reason' => 'damaged'])->assertSessionHasErrors('reason');   // damaged only goes out
        $post(['mode' => 'out', 'reason' => 'found'])->assertSessionHasErrors('reason');    // found only comes in
        $post(['product_id' => '9999'])->assertSessionHasErrors('product_id');

        $this->assertSame(0, StockAdjustment::count());
        $this->assertSame(10.0, (float) $this->tea->refresh()->quantity);
    }

    public function test_who_may_adjust_stock(): void
    {
        $form = ['product_id' => $this->tea->id, 'mode' => 'out', 'quantity' => '1', 'reason' => 'lost'];

        $this->actingAs($this->user('cashier'))->post(route('stock-adjustment.store'), $form)->assertForbidden();
        $this->actingAs($this->user('cashier'))->get(route('stock-adjustment'))->assertForbidden();

        $stock = $this->user('stock');
        $this->actingAs($stock)->get(route('stock-adjustment'))->assertOk()->assertSee('New adjustment');
        $this->actingAs($stock)->post(route('stock-adjustment.store'), $form)->assertSessionHasNoErrors();

        // a counter PC only views
        SyncService::put('device_role', 'counter');
        $admin = $this->user('admin');
        $this->actingAs($admin)->get(route('stock-adjustment'))->assertOk()
            ->assertSee('adjusted on the office PC')->assertDontSee('New adjustment');
        $this->actingAs($admin)->post(route('stock-adjustment.store'), $form)->assertForbidden();

        $this->assertSame(1, StockAdjustment::count());
    }

    public function test_an_adjustment_arrives_from_the_office_pc(): void
    {
        $stamp = '2026-12-18 10:00:00';
        $uuid = (string) Str::uuid();

        StockAdjustment::applyFromServer([
            'uuid' => $uuid, 'adjustment_no' => 'ADJ-A20261218-0001', 'product_uuid' => $this->tea->uuid, 'user_uuid' => null,
            'product_name' => 'Tea', 'quantity' => '-2.000', 'unit_cost' => '100.00', 'value' => '-200.00',
            'reason' => 'expired', 'note' => null, 'adjusted_at' => $stamp, 'created_at' => $stamp, 'updated_at' => $stamp,
        ], true);

        $this->assertSame('expired', StockAdjustment::where('uuid', $uuid)->value('reason'));
        // the stock itself comes only through the stock movement, so it is never taken out twice
        $this->assertSame(10.0, (float) $this->tea->refresh()->quantity);
        $this->assertDatabaseMissing('sync_queue', ['table_name' => 'stock_adjustments']);
    }
}
