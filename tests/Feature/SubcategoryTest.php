<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\CompanyScheme;
use App\Models\DiscountRule;
use App\Models\Product;
use App\Models\Subcategory;
use App\Models\TimedPrice;
use App\Models\Unit;
use App\Models\User;
use App\Services\ProductImportService;
use App\Services\ReportService;
use App\Services\SaleService;
use App\Services\SchemeService;
use App\Services\SyncService;
use App\Services\TimedPriceService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/** Sub categories: the second level under a category, in products, the POS, offers, reports, import and sync. */
class SubcategoryTest extends TestCase
{
    use RefreshDatabase;

    private Category $food;
    private Category $drinks;
    private Subcategory $rice;
    private Product $basmati;
    private Product $salt;
    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->food    = Category::create(['name' => 'Food', 'slug' => 'food', 'is_active' => true]);
        $this->drinks  = Category::create(['name' => 'Drinks', 'slug' => 'drinks', 'is_active' => true]);
        $this->rice    = Subcategory::create(['category_id' => $this->food->id, 'name' => 'Rice', 'is_active' => true]);
        $this->basmati = $this->product('Basmati', $this->rice->id);
        $this->salt    = $this->product('Salt');
        $this->admin   = $this->user('admin');
    }

    private function user(string $role): User
    {
        return tap(User::factory()->create(), fn (User $u) => $u->forceFill(['role' => $role])->save());
    }

    private function product(string $name, ?int $sub = null): Product
    {
        return Product::create([
            'name' => $name, 'sku' => strtoupper($name), 'category_id' => $this->food->id, 'subcategory_id' => $sub,
            'unit_id' => (Unit::query()->first() ?? Unit::forceCreate(['name' => 'Piece', 'short_name' => 'pc', 'is_active' => true]))->id,
            'purchase_price' => 50, 'selling_price' => 100, 'quantity' => 50, 'alert_quantity' => 5, 'is_active' => true,
        ]);
    }

    private function sell(Product $p, float $qty = 1)
    {
        return app(SaleService::class)->create(['items' => [['product_id' => $p->id, 'quantity' => $qty]], 'paid' => 99999, 'payment_method' => 'cash'], null);
    }

    public function test_the_page_adds_edits_and_refuses_the_same_name_in_one_category(): void
    {
        $this->actingAs($this->admin);
        $this->get('/sub-categories')->assertOk()->assertSee('Rice')->assertSee('New sub category');
        $this->get('/category-list')->assertOk()->assertSee('Sub categories');

        $this->post('/sub-categories', ['category_id' => $this->food->id, 'name' => ' rice ', 'is_active' => 1])->assertSessionHasErrors('name');
        $this->post('/sub-categories', ['name' => 'Tea', 'is_active' => 1])->assertSessionHasErrors('category_id');
        $this->post('/sub-categories', ['category_id' => $this->drinks->id, 'name' => 'Rice', 'is_active' => 1])->assertSessionHasNoErrors();
        $this->put('/sub-categories/' . $this->rice->id, ['category_id' => $this->food->id, 'name' => 'Rice & Grains'])->assertSessionHasNoErrors();

        $this->assertSame('Rice & Grains', $this->rice->refresh()->name);
        $this->assertFalse($this->rice->is_active);
        $this->assertSame(2, Subcategory::count());
    }

    public function test_only_people_who_manage_the_catalogue_open_the_page(): void
    {
        $this->actingAs($this->user('cashier'))->get('/sub-categories')->assertForbidden();
        $this->actingAs($this->user('cashier'))->post('/sub-categories', ['category_id' => $this->food->id, 'name' => 'X'])->assertForbidden();
    }

    public function test_one_in_use_cannot_be_deleted_and_its_category_neither(): void
    {
        $this->actingAs($this->admin);
        $this->delete('/sub-categories/' . $this->rice->id)->assertSessionHas('error');

        $empty = Subcategory::create(['category_id' => $this->drinks->id, 'name' => 'Juice', 'is_active' => true]);
        $this->delete('/category-list/' . $this->drinks->id)->assertSessionHas('error');
        $offer = DiscountRule::create(['name' => 'J', 'type' => 'percent', 'value' => 5, 'scope' => 'category', 'category_id' => $this->drinks->id,
            'subcategory_id' => $empty->id, 'min_quantity' => 0, 'is_active' => true]);
        $this->delete('/sub-categories/' . $empty->id)->assertSessionHas('error');
        $offer->delete();
        $this->delete('/sub-categories/' . $empty->id)->assertSessionHas('status');
        $this->delete('/category-list/' . $this->drinks->id);

        $this->assertDatabaseMissing('categories', ['id' => $this->drinks->id]);
        $this->assertSame($this->rice->id, $this->basmati->refresh()->subcategory_id);
    }

    public function test_moving_it_to_another_category_takes_its_products_and_offers_along(): void
    {
        $offer = DiscountRule::create(['name' => 'R', 'type' => 'percent', 'value' => 5, 'scope' => 'category', 'category_id' => $this->food->id,
            'subcategory_id' => $this->rice->id, 'min_quantity' => 0, 'is_active' => true]);

        $this->actingAs($this->admin)->put('/sub-categories/' . $this->rice->id, ['category_id' => $this->drinks->id, 'name' => 'Rice', 'is_active' => 1])
            ->assertSessionHasNoErrors();

        $this->basmati->refresh();
        $this->assertSame([$this->drinks->id, $this->rice->id], [$this->basmati->category_id, $this->basmati->subcategory_id]);
        $this->assertSame([$this->drinks->id, $this->rice->id], [$offer->refresh()->category_id, $offer->subcategory_id]);
        $this->assertSame($this->food->id, $this->salt->refresh()->category_id);
    }

    public function test_a_product_only_takes_a_sub_category_of_its_own_category(): void
    {
        $this->actingAs($this->admin);
        $form = ['name' => 'Sella', 'category_id' => $this->food->id, 'subcategory_id' => $this->rice->id, 'unit_id' => $this->salt->unit_id,
            'purchase_price' => 1, 'selling_price' => 2, 'quantity' => 0, 'alert_quantity' => 0, 'is_active' => 1];

        $this->get('/add-product')->assertOk()->assertSee('Sub category')->assertSee('Rice');
        $this->post(route('products.store'), $form)->assertSessionHasNoErrors();
        $this->assertSame($this->rice->id, Product::where('name', 'Sella')->sole()->subcategory_id);
        $this->post(route('products.store'), ['name' => 'Cola', 'category_id' => $this->drinks->id] + $form)->assertSessionHasErrors('subcategory_id');

        $this->get('/product-list')->assertOk()->assertSee('Rice');

        // Moved to another category by any other way, the product leaves the sub category
        $this->basmati->update(['category_id' => $this->drinks->id]);
        $this->assertNull($this->basmati->refresh()->subcategory_id);
    }

    public function test_the_pos_shows_and_filters_by_sub_category(): void
    {
        $this->actingAs($this->admin);
        $off = Subcategory::create(['category_id' => $this->food->id, 'name' => 'Hidden one', 'is_active' => false]);

        $this->get('/pos')->assertOk()->assertSee('data-id="s' . $this->rice->id . '"', false)->assertDontSee('data-id="s' . $off->id . '"', false);
        $this->getJson(route('pos.products', ['category' => 's' . $this->rice->id]))->assertOk()->assertJsonCount(1)
            ->assertJsonPath('0.name', 'Basmati')->assertJsonPath('0.category', 'Food / Rice')->assertJsonPath('0.subcategory_id', $this->rice->id);
        $this->getJson(route('pos.products', ['category' => $this->food->id]))->assertJsonCount(2);
        $this->getJson(route('pos.products'))->assertJsonCount(2);
        $this->getJson('/pos/products?category[]=1')->assertOk();
    }

    public function test_the_lists_filter_by_sub_category(): void
    {
        $this->mock(\App\Services\NotificationService::class, fn ($m) => $m->shouldReceive('for')->andReturn([]));   // the bell names low products
        $this->actingAs($this->admin);
        $s = 's' . $this->rice->id;
        Product::query()->update(['created_at' => now()->subDays(200)]);   // old enough to be slow stock

        foreach (['/rates?category_id=', '/inventory-report?category_id=', '/labels?category_id=', '/slow-stock?category='] as $url) {
            $this->get($url . $s)->assertOk()->assertSee('Food / Rice')->assertSee('Basmati')->assertDontSee('>Salt<', false);
            $this->get($url . 'x1')->assertSessionHasErrors();
        }
        $this->get('/expiry?category=' . $s)->assertOk()->assertSee('Food / Rice');
        $this->get(route('rates.print', ['category_id' => $s]))->assertOk()->assertSee('Food / Rice')->assertDontSee('Salt');
    }

    public function test_an_offer_on_a_sub_category_leaves_the_rest_of_the_category_alone(): void
    {
        $this->actingAs($this->admin)->post(route('discounts.store'), ['name' => 'Rice week', 'type' => 'percent', 'value' => 10,
            'scope' => 'category', 'category_id' => 's' . $this->rice->id, 'is_active' => 1])->assertSessionHasNoErrors();

        $rule = DiscountRule::sole();
        $this->assertSame([$this->food->id, $this->rice->id], [$rule->category_id, $rule->subcategory_id]);
        $this->assertSame(90.0, (float) $this->sell($this->basmati)->total);
        $this->assertSame(100.0, (float) $this->sell($this->salt)->total);
        $this->get(route('discounts'))->assertOk()->assertSee('Food / Rice');

        $this->post(route('discounts.store'), ['name' => 'Bad', 'type' => 'percent', 'value' => 10, 'scope' => 'category',
            'category_id' => 's999999', 'is_active' => 1])->assertSessionHasErrors('category_id');
    }

    public function test_a_timed_price_on_a_sub_category_beats_the_one_on_its_category(): void
    {
        $this->actingAs($this->admin);
        foreach (['s' . $this->rice->id => -20, (string) $this->food->id => -10] as $choice => $value) {
            $this->post(route('timed-prices.store'), ['name' => "T$value", 'scope' => 'category', 'category_id' => (string) $choice, 'mode' => 'percent', 'value' => $value])
                ->assertSessionHasNoErrors();
        }
        TimedPrice::query()->update(['is_active' => true]);
        $timed = app(TimedPriceService::class);
        $timed->forget();

        $this->assertSame([80.0, 90.0], [$timed->priceFor($this->basmati)[0], $timed->priceFor($this->salt)[0]]);
        $this->get(route('timed-prices'))->assertOk()->assertSee('Food / Rice');
    }

    public function test_a_company_scheme_can_be_for_a_sub_category(): void
    {
        $scheme = new CompanyScheme(['scope' => 'category', 'category_id' => $this->food->id, 'subcategory_id' => $this->rice->id]);
        $this->assertSame([$this->basmati->id], app(SchemeService::class)->productIds($scheme));
        $scheme->subcategory_id = null;
        $this->assertCount(2, app(SchemeService::class)->productIds($scheme));
    }

    public function test_the_sales_report_splits_a_category_into_its_sub_categories(): void
    {
        $this->sell($this->basmati, 2);
        $this->sell($this->salt);
        $day = now()->toDateString();

        $row = app(ReportService::class)->salesByCategory(['from' => $day, 'to' => $day])->sole();
        $this->assertSame(['Food', 300.0], [$row->name, $row->amount]);
        $this->assertSame(['Rice' => 200.0, 'Other' => 100.0], $row->subs->pluck('amount', 'name')->all());
    }

    public function test_the_import_reads_and_creates_sub_categories(): void
    {
        $import = app(ProductImportService::class);
        $sheet  = [['Name', 'Category', 'Sub Category', 'Selling Price'], ['Pepsi', 'Drinks', 'Cola', '90'], ['Salt', '', 'Spices', ''], ['Basmati', 'Food', 'rice', '100']];

        $checked = $import->check($sheet);
        $this->assertSame(['new', 'update', 'same'], array_column($checked['rows'], 'action'));
        $this->assertSame(['sub category: - → Spices'], $checked['rows'][1]['changes']);
        $this->assertSame(1, Subcategory::count());

        $import->apply($checked);
        $this->assertSame('Drinks / Cola', Product::where('name', 'Pepsi')->sole()->categoryLabel());
        $this->assertSame('Food / Spices', $this->salt->refresh()->categoryLabel());
        $this->assertSame(['same'], array_unique(array_column($import->check($sheet)['rows'], 'action')));
    }

    public function test_it_travels_to_the_other_pcs(): void
    {
        $order = array_keys(SyncService::MODELS);
        $this->assertGreaterThan(array_search('categories', $order), array_search('subcategories', $order));
        $this->assertLessThan(array_search('products', $order), array_search('subcategories', $order));
        $this->assertContains('subcategories', config('sync.office_only'));
        $this->assertSame($this->rice->uuid, $this->basmati->toSync()['subcategory_uuid']);

        $stamp = ['created_at' => now()->toDateTimeString(), 'updated_at' => now()->toDateTimeString()];
        $uuid  = (string) Str::uuid();
        $row   = ['subcategory_uuid' => $uuid] + $this->salt->toSync();

        try {
            Product::applyFromServer($row);
            $this->fail('The product must wait for its sub category.');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('Waiting for Subcategory ' . $uuid, $e->getMessage());
        }

        Subcategory::applyFromServer(['uuid' => $uuid, 'category_uuid' => $this->food->uuid, 'name' => 'Spices', 'is_active' => true] + $stamp);
        Product::applyFromServer($row);
        $this->assertSame('Food / Spices', $this->salt->refresh()->categoryLabel());

        // A server that does not know sub categories yet leaves the link alone
        Product::applyFromServer(array_diff_key($row, ['subcategory_uuid' => 1]));
        $this->assertSame('Food / Spices', $this->salt->refresh()->categoryLabel());
    }

    public function test_an_offer_whose_sub_category_is_gone_never_widens_to_the_category(): void
    {
        $row = ['uuid' => (string) Str::uuid(), 'name' => 'Lost', 'type' => 'percent', 'value' => 10, 'scope' => 'category', 'category_uuid' => $this->food->uuid,
            'subcategory_uuid' => (string) Str::uuid(), 'product_uuid' => null, 'min_quantity' => 0, 'is_active' => true,
            'created_at' => now()->toDateTimeString(), 'updated_at' => now()->toDateTimeString()];

        DiscountRule::applyFromServer($row, true, true);
        $this->assertFalse(DiscountRule::sole()->appliesTo($this->salt, 1));
        $this->assertFalse(DiscountRule::sole()->appliesTo($this->basmati, 1));
    }
}
