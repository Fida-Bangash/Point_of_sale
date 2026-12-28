<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use App\Models\Subcategory;
use App\Models\Unit;
use App\Models\User;
use App\Services\SaleService;
use App\Services\SyncService;
use App\Support\Barcode;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Scanning a barcode: into the bill, into the other forms, and what happens with an unknown one. */
class BarcodeScanTest extends TestCase
{
    use RefreshDatabase;

    private Product $cola;
    private User $admin;
    private User $cashier;

    protected function setUp(): void
    {
        parent::setUp();

        $this->cola    = $this->product('Cola', '012345678905');
        $this->admin   = $this->user('admin');
        $this->cashier = $this->user('cashier');
    }

    private function user(string $role): User
    {
        return tap(User::factory()->create(), fn (User $u) => $u->forceFill(['role' => $role])->save());
    }

    private function product(string $name, ?string $barcode, array $more = []): Product
    {
        return Product::create($more + [
            'name' => $name, 'sku' => strtoupper($name), 'barcode' => $barcode,
            'category_id' => Category::firstOrCreate(['slug' => 'drinks'], ['name' => 'Drinks', 'is_active' => true])->id,
            'unit_id' => (Unit::query()->first() ?? Unit::forceCreate(['name' => 'Piece', 'short_name' => 'pc', 'is_active' => true]))->id,
            'purchase_price' => 50, 'selling_price' => 100, 'quantity' => 10, 'alert_quantity' => 1, 'is_active' => true,
        ]);
    }

    private function scan(string $code, ?User $as = null)
    {
        return $this->actingAs($as ?? $this->cashier)->getJson(route('pos.scan', ['code' => $code]))->assertOk();
    }

    public function test_a_scan_finds_the_product_by_barcode_upc_form_or_sku(): void
    {
        foreach (['012345678905', '0012345678905', ' 012345678905 ', 'cola'] as $code) {
            $this->scan($code)->assertJson(['status' => 'found', 'product' => ['id' => $this->cola->id, 'price' => 100, 'stock' => 10]]);
        }
        $this->assertArrayNotHasKey('profit', $this->scan('COLA')->json('product'));   // a cashier never gets the margin

        // The barcode goes before another product's SKU
        $pepsi = $this->product('Pepsi', 'COLA');
        $this->scan('COLA')->assertJsonPath('product.id', $pepsi->id);
    }

    public function test_it_says_why_something_cannot_be_added(): void
    {
        $this->product('Old', '111122223333', ['is_active' => false]);
        $this->product('Gone', '222233334444', ['quantity' => 0]);
        $sale = app(SaleService::class)->create(['items' => [['product_id' => $this->cola->id, 'quantity' => 1]], 'paid' => 100, 'payment_method' => 'cash'], null);

        $this->scan('111122223333')->assertJson(['status' => 'inactive']);
        $this->scan('222233334444')->assertJson(['status' => 'sold_out', 'message' => '"Gone" is sold out.']);
        $this->scan('999')->assertJson(['status' => 'unknown', 'message' => 'No product has the barcode 999.']);
        $this->scan('')->assertJson(['status' => 'unknown']);
        $this->scan($sale->invoice_no)->assertJson(['status' => 'receipt']);
        $this->getJson('/pos/scan?code[]=1')->assertOk()->assertJson(['status' => 'unknown']);
    }

    public function test_an_unknown_barcode_is_given_to_a_product_without_one(): void
    {
        $tea = $this->product('Tea', null);
        $this->actingAs($this->admin);

        $this->postJson(route('pos.scan.attach'), ['code' => '555566667777', 'product_id' => $tea->id])->assertOk()
            ->assertJson(['status' => 'found', 'product' => ['id' => $tea->id]]);
        $this->assertSame('555566667777', $tea->refresh()->barcode);

        $this->postJson(route('pos.scan.attach'), ['code' => '888', 'product_id' => $tea->id])->assertJsonValidationErrors('product_id');
        $this->postJson(route('pos.scan.attach'), ['code' => '0555566667777', 'product_id' => $this->product('Milk', null)->id])->assertJsonValidationErrors('code');
    }

    public function test_an_unknown_barcode_becomes_a_new_product(): void
    {
        $sub  = Subcategory::create(['category_id' => $this->cola->category_id, 'name' => 'Juice', 'is_active' => true]);
        $form = ['code' => '777788889999', 'name' => ' Mango ', 'category_id' => 's' . $sub->id, 'unit_id' => $this->cola->unit_id,
            'selling_price' => 60, 'purchase_price' => null, 'quantity' => 12];
        $this->actingAs($this->admin);

        $this->postJson(route('pos.scan.product'), $form)->assertOk()->assertJson(['status' => 'found', 'product' => ['name' => 'Mango', 'stock' => 12]]);
        $mango = Product::where('barcode', '777788889999')->sole();
        $this->assertSame([$sub->id, $sub->category_id], [$mango->subcategory_id, $mango->category_id]);
        $this->assertStringStartsWith('SKU-', $mango->sku);

        $this->postJson(route('pos.scan.product'), $form)->assertJsonValidationErrors('code');
        $this->postJson(route('pos.scan.product'), ['code' => '1234', 'selling_price' => 0] + $form)->assertJsonValidationErrors('selling_price');
    }

    public function test_only_people_who_may_add_products_get_that_window(): void
    {
        $this->actingAs($this->cashier)->get('/pos')->assertOk()->assertDontSee('id="pos-nb-mask"', false);
        $this->postJson(route('pos.scan.product'), [])->assertForbidden();
        $this->postJson(route('pos.scan.attach'), [])->assertForbidden();
        $this->actingAs($this->admin)->get('/pos')->assertOk()->assertSee('id="pos-nb-mask"', false);

        SyncService::put('device_role', 'counter');
        $this->get('/pos')->assertOk()->assertDontSee('id="pos-nb-mask"', false);
        $this->postJson(route('pos.scan.product'), [])->assertForbidden();
    }

    public function test_the_other_pages_take_scans(): void
    {
        $this->actingAs($this->admin);

        $this->getJson(route('products.by-code', ['code' => '0012345678905']))->assertOk()->assertJson(['id' => $this->cola->id, 'name' => 'Cola']);
        $this->getJson(route('products.by-code', ['code' => 'nothing']))->assertOk()->assertJsonMissing(['name' => 'Cola']);
        $this->getJson(route('quotations.products', ['barcode' => '012345678905']))->assertJsonCount(1);
        $this->getJson(route('quotations.products', ['barcode' => '1']))->assertJsonCount(0);
        $this->getJson(route('pos.products', ['barcode' => '0012345678905']))->assertJsonCount(1);

        $this->get('/add-product?barcode=4444')->assertOk()->assertSee('value="4444"', false);
        foreach (['/product-list', '/purchases/create', '/stock-adjustment', '/quotations/create'] as $page) {
            $this->get($page)->assertOk()->assertSee('barcode-scan.js', false)->assertSee('BarcodeScan.', false);
        }
        foreach (['/rates', '/labels', '/inventory-report', '/sales-list'] as $page) {
            $this->get($page)->assertOk()->assertSee('data-scan-search', false);
        }
        $this->get('/inventory-report?q=0012345678905')->assertOk()->assertSee('Cola');
    }

    public function test_the_two_forms_of_one_code(): void
    {
        $this->assertSame(['012345678905', '0012345678905'], Barcode::variants('012345678905'));
        $this->assertSame(['0012345678905', '012345678905'], Barcode::variants("0012345678905\r\n"));
        $this->assertSame(['8964000000011'], Barcode::variants('8964000000011'));
        $this->assertSame([], Barcode::variants(str_repeat('1', 101)));
    }
}
