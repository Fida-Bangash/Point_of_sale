<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Customer;
use App\Models\DiscountRule;
use App\Models\Product;
use App\Models\Quotation;
use App\Models\Sale;
use App\Models\SaleReturn;
use App\Models\ShopSetting;
use App\Models\Unit;
use App\Models\User;
use App\Services\ProfitLossService;
use App\Services\SaleService;
use App\Services\SyncService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/** Discount offers, customer discounts and the shop's tax: on the POS, the bill, returns and P&L. */
class DiscountTaxTest extends TestCase
{
    use RefreshDatabase;

    private Category $drinks;
    private Product $cola;    // drinks, 100 each, 20 in stock
    private Product $rice;    // food, 200 each, 20 in stock

    protected function setUp(): void
    {
        parent::setUp();

        $this->drinks = Category::create(['name' => 'Drinks', 'slug' => 'drinks', 'is_active' => true]);
        $food         = Category::create(['name' => 'Food', 'slug' => 'food', 'is_active' => true]);
        $unit         = Unit::query()->first() ?? Unit::forceCreate(['name' => 'Piece', 'short_name' => 'pc', 'is_active' => true]);

        $make = fn (string $name, Category $cat, float $price) => Product::create([
            'name' => $name, 'barcode' => strtoupper($name), 'category_id' => $cat->id, 'unit_id' => $unit->id,
            'purchase_price' => $price * 0.6, 'selling_price' => $price, 'quantity' => 20, 'alert_quantity' => 2, 'is_active' => true,
        ]);

        $this->cola = $make('Cola', $this->drinks, 100);
        $this->rice = $make('Rice', $food, 200);
    }

    private function user(string $role): User
    {
        $user = User::factory()->create();
        $user->forceFill(['role' => $role])->save();

        return $user;
    }

    private function customer(float $percent = 0): Customer
    {
        return Customer::create(['name' => 'Aslam', 'phone' => '03001234567', 'is_active' => true, 'discount_percent' => $percent]);
    }

    private function offer(array $over = []): DiscountRule
    {
        return DiscountRule::create(array_merge([
            'name' => 'Drinks offer', 'type' => 'percent', 'value' => 10, 'scope' => 'category',
            'category_id' => $this->drinks->id, 'min_quantity' => 0, 'is_active' => true,
        ], $over));
    }

    private function tax(float $rate, string $mode): void
    {
        ShopSetting::current()->update(['tax_name' => 'GST', 'tax_rate' => $rate, 'tax_mode' => $mode]);
    }

    private function checkout(User $user, array $payload)
    {
        return $this->actingAs($user)->postJson('/pos/checkout', array_merge(['payment_method' => 'cash'], $payload));
    }

    // ------------------------------------------------------------------ offers

    public function test_a_category_offer_comes_off_only_its_lines_and_is_kept_on_the_bill(): void
    {
        $this->offer();

        // cola 3 x 100 = 300, 10% off = 30; rice 2 x 200 = 400, no offer
        $this->checkout($this->user('cashier'), [
            'items' => [['product_id' => $this->cola->id, 'quantity' => 3], ['product_id' => $this->rice->id, 'quantity' => 2]],
            'paid' => 670,
        ])->assertOk();

        $sale = Sale::firstOrFail();
        $this->assertSame('700.00', $sale->subtotal);
        $this->assertSame('30.00', $sale->discount);
        $this->assertSame('670.00', $sale->total);
        $this->assertSame('Drinks offer', $sale->discount_note);
        $this->assertSame('30.00', $sale->items->firstWhere('product_id', $this->cola->id)->discount);
        $this->assertSame('0.00', $sale->items->firstWhere('product_id', $this->rice->id)->discount);

        // The discount is on the bill once, in the totals: not under each item, not again at the bottom
        $html = $this->actingAs($this->user('cashier'))->get(route('sales.receipt', $sale))->assertOk()
            ->assertSeeText('Drinks offer')->assertDontSeeText('Offer -')->assertDontSeeText('You saved')->getContent();
        $this->assertSame(1, substr_count($html, '- 30.00'));
        $this->assertSame(1, preg_match_all('/\b30\.00\b/', strip_tags($html)));
    }

    public function test_a_customer_discount_can_be_edited_and_deleted_from_the_table(): void
    {
        $ali = \App\Models\Customer::create(['name' => 'Ali Regular', 'phone' => '03001234567', 'discount_percent' => 5, 'is_active' => false]);
        $this->actingAs($this->user('manager'));

        // Also for a customer who is switched off: the form above must know them
        $this->get(route('discounts'))->assertOk()->assertSee('class="btn btn-sm btn-light dc-customer-edit" data-id="' . $ali->id . '"', false)
            ->assertSee('<option value="' . $ali->id . '" data-pct="5"', false);

        $this->post(route('discounts.customer'), ['customer_id' => $ali->id, 'discount_percent' => 0])->assertSessionHasNoErrors();
        $this->assertSame(0.0, (float) $ali->refresh()->discount_percent);
        $this->get(route('discounts'))->assertOk()->assertDontSee('data-id="' . $ali->id . '"', false);

        \App\Services\SyncService::put('device_role', 'counter');
        $ali->update(['discount_percent' => 5]);
        $this->get(route('discounts'))->assertOk()->assertSee('Ali Regular')->assertDontSee('data-id="' . $ali->id . '"', false);
    }

    public function test_offers_respect_dates_quantity_and_switch_and_the_best_one_wins(): void
    {
        $this->offer(['name' => 'Old offer', 'value' => 50, 'ends_on' => now()->subDay()->toDateString()]);
        $this->offer(['name' => 'Later offer', 'value' => 50, 'starts_on' => now()->addDay()->toDateString()]);
        $this->offer(['name' => 'Off offer', 'value' => 50, 'is_active' => false]);
        $this->offer(['name' => 'Buy 5', 'value' => 40, 'min_quantity' => 5]);
        $this->offer(['name' => 'Small', 'value' => 5]);
        $this->offer(['name' => 'Rs 15 each', 'type' => 'amount', 'value' => 15, 'scope' => 'product', 'category_id' => null, 'product_id' => $this->cola->id]);

        $sales = app(SaleService::class);

        // 2 cola = 200: "Buy 5" does not count yet; 5% = 10 vs Rs 15 x 2 = 30 -> 30
        $p = $sales->price([['product_id' => $this->cola->id, 'quantity' => 2]]);
        $this->assertEquals(30, $p['discount']);
        $this->assertSame('Rs 15 each', $p['discount_note']);

        // 5 cola = 500: 40% = 200 wins
        $p = $sales->price([['product_id' => $this->cola->id, 'quantity' => 5]]);
        $this->assertEquals(200, $p['discount']);
        $this->assertEquals(300, $p['total']);
    }

    public function test_customer_discount_and_extra_discount_come_after_offers(): void
    {
        $this->offer();
        $customer = $this->customer(5);

        // cola 300 - 30 offer = 270; rice 400 -> 670; customer 5% = 33.50 -> 636.50; extra 6.50 -> 630
        $this->checkout($this->user('cashier'), [
            'items' => [['product_id' => $this->cola->id, 'quantity' => 3], ['product_id' => $this->rice->id, 'quantity' => 2]],
            'customer_id' => $customer->id, 'discount' => 6.5, 'paid' => 0, 'paid_exact' => true,
        ])->assertOk();

        $sale = Sale::firstOrFail();
        $this->assertSame('70.00', $sale->discount);
        $this->assertSame('630.00', $sale->total);
        $this->assertSame('630.00', $sale->paid);       // paid_exact: the real total, whatever the screen sent
        $this->assertSame('0.00', $sale->credit_amount);
        $this->assertSame('Drinks offer · Customer 5% · Extra discount', $sale->discount_note);
    }

    public function test_quotations_keep_their_agreed_price_without_offers(): void
    {
        $this->offer();
        $customer = $this->customer(10);

        $sale = app(SaleService::class)->create([
            'items' => [['product_id' => $this->cola->id, 'quantity' => 2, 'unit_price' => 90]],
            'customer_id' => $customer->id, 'discount' => 0, 'paid' => 180, 'payment_method' => 'cash',
            'auto_discounts' => false,
        ], null);

        $this->assertSame('0.00', $sale->discount);
        $this->assertSame('180.00', $sale->total);
    }

    // ------------------------------------------------------------------ tax

    public function test_tax_added_on_top_raises_the_total_and_shows_on_the_receipt(): void
    {
        $this->tax(18, 'exclusive');

        // 2 rice = 400, + 18% = 72 -> 472
        $this->checkout($this->user('cashier'), [
            'items' => [['product_id' => $this->rice->id, 'quantity' => 2]], 'paid' => 472,
        ])->assertOk();

        $sale = Sale::firstOrFail();
        $this->assertSame('472.00', $sale->total);
        $this->assertSame('72.00', $sale->tax_amount);
        $this->assertSame('GST', $sale->tax_name);
        $this->assertSame('exclusive', $sale->tax_mode);

        $this->actingAs($this->user('cashier'))->get(route('sales.receipt', $sale))->assertOk()
            ->assertSeeText('GST 18%')->assertSee('72.00')->assertSee('472.00');

        // Changing the tax later never changes an old bill
        $this->tax(5, 'exclusive');
        $this->assertSame('72.00', $sale->fresh()->tax_amount);
    }

    public function test_tax_included_in_prices_keeps_the_total_and_is_only_shown(): void
    {
        $this->tax(18, 'inclusive');

        $sale = app(SaleService::class)->create([
            'items' => [['product_id' => $this->rice->id, 'quantity' => 5]], 'paid' => 1000, 'payment_method' => 'cash',
        ], null);

        // 1000 includes 1000 - 1000/1.18 = 152.54 tax
        $this->assertSame('1000.00', $sale->total);
        $this->assertSame('152.54', $sale->tax_amount);

        $this->actingAs($this->user('cashier'))->get(route('sales.receipt', $sale))->assertOk()
            ->assertSeeText('Includes GST 18%')->assertSee('152.54');
    }

    public function test_tax_is_applied_after_discounts_and_left_out_of_net_sales(): void
    {
        $this->offer();
        $this->tax(10, 'exclusive');

        // cola 2 = 200 - 20 offer = 180, + 10% = 18 -> 198
        $sale = app(SaleService::class)->create([
            'items' => [['product_id' => $this->cola->id, 'quantity' => 2]], 'paid' => 198, 'payment_method' => 'cash',
        ], null);
        $this->assertSame('198.00', $sale->total);
        $this->assertSame('18.00', $sale->tax_amount);

        $today = now()->toDateString();
        $pl = app(ProfitLossService::class)->forPeriod($today, $today);
        $this->assertEquals(198, $pl['sales']);
        $this->assertEquals(18, $pl['tax']);
        $this->assertEquals(180, $pl['net_sales']);
    }

    public function test_a_return_refunds_what_the_line_really_cost_including_its_tax(): void
    {
        $this->offer();
        $this->tax(10, 'exclusive');

        // cola 2 x 100 = 200 - 20 offer = 180; rice 1 x 200 = 200 -> 380, + 10% = 38 -> 418
        $sale = app(SaleService::class)->create([
            'items' => [['product_id' => $this->cola->id, 'quantity' => 2], ['product_id' => $this->rice->id, 'quantity' => 1]],
            'paid' => 418, 'payment_method' => 'cash',
        ], null);
        $this->assertSame('418.00', $sale->total);

        // Returning the cola gives back 180 + its 10% tax = 198 (not an average share of the bill)
        $colaLine = $sale->items()->where('product_id', $this->cola->id)->first();
        $this->actingAs($this->user('manager'))->post(route('sales.return.store', $sale), [
            'items' => [['sale_item_id' => $colaLine->id, 'quantity' => 2, 'restock' => 1]],
        ])->assertRedirect();

        $this->assertSame('198.00', SaleReturn::firstOrFail()->refund_total);

        // P&L: 418 - 198 = 220 left, of which tax 38 - 18 = 20 -> net sales 200 (the rice)
        $today = now()->toDateString();
        $pl = app(ProfitLossService::class)->forPeriod($today, $today);
        $this->assertEquals(20, $pl['tax']);
        $this->assertEquals(200, $pl['net_sales']);
    }

    // ------------------------------------------------------------------ pages and permissions

    public function test_a_manager_creates_edits_switches_off_and_deletes_an_offer(): void
    {
        $manager = $this->user('manager');

        $this->actingAs($manager)->get(route('discounts'))->assertOk()->assertSee('Discounts')->assertSee('No offers yet.');

        $this->actingAs($manager)->post(route('discounts.store'), [
            'name' => 'Ramzan offer', 'type' => 'percent', 'value' => 5, 'scope' => 'category',
            'category_id' => $this->drinks->id, 'is_active' => 1,
        ])->assertRedirect(route('discounts'));

        $rule = DiscountRule::firstOrFail();
        $this->assertSame($this->drinks->id, $rule->category_id);
        $this->assertNull($rule->product_id);
        $this->assertDatabaseHas('sync_queue', ['table_name' => 'discount_rules', 'uuid' => $rule->uuid]);

        $this->actingAs($manager)->get(route('discounts'))->assertOk()->assertSee('Ramzan offer')->assertSee('5% off')->assertSee('Running');

        $this->actingAs($manager)->put(route('discounts.update', $rule), [
            'name' => 'Ramzan offer', 'type' => 'amount', 'value' => 20, 'scope' => 'product', 'product_id' => $this->rice->id,
            'category_id' => $this->drinks->id, 'is_active' => 1,
        ])->assertRedirect();
        $rule->refresh();
        $this->assertNull($rule->category_id);
        $this->assertSame($this->rice->id, $rule->product_id);

        $this->actingAs($manager)->post(route('discounts.toggle', $rule))->assertRedirect();
        $this->assertFalse($rule->fresh()->is_active);

        $this->actingAs($manager)->delete(route('discounts.destroy', $rule))->assertRedirect();
        $this->assertDatabaseCount('discount_rules', 0);
    }

    public function test_offer_validation(): void
    {
        $manager = $this->user('manager');

        $this->actingAs($manager)->post(route('discounts.store'), [
            'name' => 'Too much', 'type' => 'percent', 'value' => 120, 'scope' => 'all',
        ])->assertSessionHasErrors('value');
        $this->actingAs($manager)->post(route('discounts.store'), [
            'name' => 'No category', 'type' => 'percent', 'value' => 5, 'scope' => 'category',
        ])->assertSessionHasErrors('category_id');
        $this->actingAs($manager)->post(route('discounts.store'), [
            'name' => 'Backwards', 'type' => 'percent', 'value' => 5, 'scope' => 'all',
            'starts_on' => '2026-12-20', 'ends_on' => '2026-12-10',
        ])->assertSessionHasErrors('ends_on');

        $this->assertDatabaseCount('discount_rules', 0);
    }

    public function test_cashiers_cannot_manage_discounts_or_tax(): void
    {
        $cashier = $this->user('cashier');
        $customer = $this->customer();

        $this->actingAs($cashier)->get(route('discounts'))->assertForbidden();
        $this->actingAs($cashier)->get(route('tax-rates'))->assertForbidden();
        $this->actingAs($cashier)->post(route('discounts.customer'), ['customer_id' => $customer->id, 'discount_percent' => 50])->assertForbidden();

        $this->assertEquals(0, (float) $customer->fresh()->discount_percent);
    }

    public function test_a_customer_discount_is_set_from_the_discounts_page_and_sent_to_the_pos(): void
    {
        $manager  = $this->user('manager');
        $customer = $this->customer();

        $this->actingAs($manager)->post(route('discounts.customer'), ['customer_id' => $customer->id, 'discount_percent' => 7.5])
            ->assertRedirect()->assertSessionHas('status', 'Aslam now gets 7.5% off every bill.');
        $this->assertSame('7.50', $customer->fresh()->discount_percent);

        $this->actingAs($manager)->get(route('discounts'))->assertOk()->assertSee('7.5% off');
        $this->actingAs($manager)->getJson(route('pos.customers', ['q' => 'Asl']))->assertOk()
            ->assertJsonPath('0.discount_percent', 7.5);
    }

    public function test_tax_settings_are_saved_and_the_pos_gets_them(): void
    {
        $admin = $this->user('admin');

        $this->actingAs($admin)->get(route('tax-rates'))->assertOk()->assertSee('Tax')->assertSee('Added on top of the prices');

        $this->actingAs($admin)->put(route('tax-rates.update'), [
            'tax_name' => 'GST', 'tax_rate' => 17, 'tax_mode' => 'exclusive', 'tax_number' => '1234567-8',
        ])->assertRedirect();

        $shop = ShopSetting::current();
        $this->assertSame('17.00', (string) $shop->tax_rate);
        $this->assertSame('exclusive', $shop->tax_mode);
        $this->assertDatabaseHas('sync_queue', ['table_name' => 'shop_settings', 'uuid' => $shop->uuid]);

        $this->actingAs($admin)->get(route('pos'))->assertOk()
            ->assertSee('"rate":17', false)->assertSee('"mode":"exclusive"', false);

        // A rate of 0 switches the tax off
        $this->actingAs($admin)->put(route('tax-rates.update'), ['tax_name' => 'GST', 'tax_rate' => 0, 'tax_mode' => 'exclusive'])->assertRedirect();
        $this->assertSame('off', ShopSetting::current()->tax_mode);
    }

    public function test_the_pos_gets_running_offers_and_product_categories(): void
    {
        $this->offer();
        $this->offer(['name' => 'Switched off', 'is_active' => false]);
        $cashier = $this->user('cashier');

        $this->actingAs($cashier)->get(route('pos'))->assertOk()
            ->assertSee('Drinks offer')->assertDontSee('Switched off');
        $this->actingAs($cashier)->getJson(route('pos.products', ['q' => 'Cola']))->assertOk()
            ->assertJsonPath('0.category_id', $this->drinks->id);
    }

    // ------------------------------------------------------------------ sync

    public function test_discount_rules_sync_and_a_counter_pc_cannot_make_them(): void
    {
        $this->assertContains('discount_rules', config('sync.office_only'));
        $this->assertArrayHasKey('discount_rules', SyncService::MODELS);

        DiscountRule::applyFromServer([
            'uuid' => (string) Str::uuid(), 'name' => 'From office', 'type' => 'percent', 'value' => 10, 'scope' => 'category',
            'category_uuid' => $this->drinks->uuid, 'product_uuid' => null, 'min_quantity' => 0,
            'starts_on' => null, 'ends_on' => null, 'is_active' => true,
            'created_at' => now()->toDateTimeString(), 'updated_at' => now()->toDateTimeString(),
        ]);
        $this->assertSame($this->drinks->id, DiscountRule::firstOrFail()->category_id);

        SyncService::put('device_role', 'counter');
        $this->actingAs($this->user('manager'))->get(route('discounts'))->assertOk()->assertSee('Offers are made on the office PC');
        $this->actingAs($this->user('manager'))->post(route('discounts.store'), [
            'name' => 'Counter offer', 'type' => 'percent', 'value' => 5, 'scope' => 'all',
        ])->assertSessionHasErrors('name');
        $this->assertDatabaseCount('discount_rules', 1);
    }

    public function test_an_old_server_row_without_the_new_columns_keeps_their_defaults(): void
    {
        $customer = $this->customer(5);

        Customer::applyFromServer([
            'uuid' => $customer->uuid, 'name' => 'Aslam Khan', 'phone' => '03001234567', 'address' => null, 'city' => null,
            'credit_limit' => null, 'is_active' => true, 'notes' => null,
            'created_at' => now()->toDateTimeString(), 'updated_at' => now()->addMinute()->toDateTimeString(),
        ]);

        $customer->refresh();
        $this->assertSame('Aslam Khan', $customer->name);
        $this->assertSame('5.00', $customer->discount_percent);
    }
}
