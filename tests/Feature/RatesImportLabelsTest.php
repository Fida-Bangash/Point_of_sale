<?php

namespace Tests\Feature;

use App\Models\Brand;
use App\Models\Category;
use App\Models\PriceChange;
use App\Models\Product;
use App\Models\Supplier;
use App\Models\Unit;
use App\Models\User;
use App\Services\SyncService;
use App\Support\Barcode;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use Tests\TestCase;
use ZipArchive;

/** Today's rates, product import from Excel / CSV, and barcode / QR labels. */
class RatesImportLabelsTest extends TestCase
{
    use RefreshDatabase;

    private Category $food;
    private Unit $unit;
    private Product $atta;
    private Product $cheeni;

    protected function setUp(): void
    {
        parent::setUp();

        $this->food = Category::firstOrCreate(['name' => 'Food'], ['slug' => 'food', 'is_active' => true]);
        $this->unit = Unit::query()->first() ?? Unit::forceCreate(['name' => 'Piece', 'short_name' => 'pc', 'is_active' => true]);

        $this->atta = Product::create([
            'name' => 'Atta 10kg', 'sku' => 'ATTA10', 'barcode' => '8964000000011', 'category_id' => $this->food->id, 'unit_id' => $this->unit->id,
            'purchase_price' => 1150, 'selling_price' => 1250, 'quantity' => 20, 'alert_quantity' => 5, 'is_active' => true,
        ]);
        $this->cheeni = Product::create([
            'name' => 'Cheeni 1kg', 'category_id' => $this->food->id, 'unit_id' => $this->unit->id,
            'purchase_price' => 140, 'selling_price' => 155, 'quantity' => 50, 'alert_quantity' => 10, 'is_active' => true,
        ]);
    }

    private function user(string $role): User
    {
        $user = User::factory()->create();
        $user->forceFill(['role' => $role])->save();

        return $user;
    }

    // ------------------------------------------------------------------ today's rates

    public function test_changing_todays_rates_updates_products_and_keeps_history(): void
    {
        $admin = $this->user('admin');

        $this->actingAs($admin)->get(route('rates'))->assertOk()->assertSee("Today's Rates", false)->assertSee('Atta 10kg')->assertSee('Save rates');

        $this->actingAs($admin)->post(route('rates.update'), ['rates' => [
            $this->atta->id   => ['purchase_price' => '1200', 'selling_price' => '1300'],
            $this->cheeni->id => ['purchase_price' => '140.00', 'selling_price' => '155.00'],   // unchanged
        ]])->assertSessionHasNoErrors()->assertSessionHas('status', '1 rate updated.');

        $this->assertSame(1300.0, (float) $this->atta->refresh()->selling_price);
        $this->assertSame(1200.0, (float) $this->atta->purchase_price);

        $h = PriceChange::sole();
        $this->assertSame('rates', $h->source);
        $this->assertSame(1250.0, (float) $h->old_selling_price);
        $this->assertSame(1300.0, (float) $h->new_selling_price);
        $this->assertSame(1150.0, (float) $h->old_purchase_price);
        $this->assertSame($admin->id, $h->user_id);
        $this->assertDatabaseHas('sync_queue', ['table_name' => 'price_changes', 'uuid' => $h->uuid]);

        $this->actingAs($admin)->get(route('rates'))->assertOk()->assertSee('changed today');
        $this->actingAs($admin)->get(route('rates.history'))->assertOk()->assertSee('Atta 10kg')->assertSee("Today's rates")->assertSee('1,300.00');
        $this->actingAs($admin)->get(route('rates.print'))->assertOk()->assertSee('Rate list')->assertSee('1,300.00')->assertSee('Cheeni 1kg');

        // a selling rate of 0 is refused
        $this->actingAs($admin)->post(route('rates.update'), ['rates' => [$this->cheeni->id => ['selling_price' => '0']]])
            ->assertSessionHasErrors('rates');
        $this->assertSame(155.0, (float) $this->cheeni->refresh()->selling_price);
    }

    public function test_other_rate_changes_are_written_down_too(): void
    {
        $admin = $this->user('admin');

        // a product edit
        $this->atta->update(['selling_price' => 1270]);
        $this->assertSame('edit', PriceChange::latest('id')->first()->source);

        // a purchase updates the purchase rate
        $supplier = Supplier::create(['name' => 'Ali Traders', 'is_active' => true]);
        $this->actingAs($admin)->post(route('purchases.store'), [
            'supplier_id' => $supplier->id, 'discount' => '0', 'paid' => '0',
            'items' => [['product_id' => $this->cheeni->id, 'quantity' => '10', 'unit_cost' => '145', 'selling_price' => '']],
        ])->assertSessionHasNoErrors();
        $last = PriceChange::latest('id')->first();
        $this->assertSame('purchase', $last->source);
        $this->assertSame(145.0, (float) $last->new_purchase_price);

        // a change of stock alone is not a rate change
        $before = PriceChange::count();
        $this->atta->refresh()->update(['quantity' => 30]);
        $this->assertSame($before, PriceChange::count());
    }

    public function test_who_may_change_rates(): void
    {
        $form = ['rates' => [$this->atta->id => ['selling_price' => '1300']]];

        $this->actingAs($this->user('cashier'))->get(route('rates'))->assertForbidden();
        $this->actingAs($this->user('cashier'))->post(route('rates.update'), $form)->assertForbidden();

        $this->actingAs($this->user('stock'))->post(route('rates.update'), $form)->assertSessionHasNoErrors();
        $this->assertSame(1300.0, (float) $this->atta->refresh()->selling_price);

        SyncService::put('device_role', 'counter');
        $admin = $this->user('admin');
        $this->actingAs($admin)->get(route('rates'))->assertOk()->assertSee('changed on the office PC')->assertDontSee('Save rates');
        $this->actingAs($admin)->post(route('rates.update'), $form)->assertForbidden();
    }

    // ------------------------------------------------------------------ import

    private function csv(string $content): UploadedFile
    {
        return UploadedFile::fake()->createWithContent('products.csv', $content);
    }

    public function test_importing_a_csv_adds_new_products_and_updates_existing_ones(): void
    {
        $admin = $this->user('admin');

        $this->actingAs($admin)->get(route('products.import'))->assertOk()->assertSee('Download template');
        $this->assertStringContainsString('Selling Price', $this->actingAs($admin)->get(route('products.import.template'))->streamedContent());

        $file = $this->csv(
            "Name,SKU,Barcode,Category,Brand,Unit,Purchase Price,Selling Price,Quantity,Alert Quantity,Active\n"
            . "Ghee 1kg,,8964000000099,Oil & Ghee,Dalda,Packet,520,560,12,3,yes\n"   // new, with a new category, brand and unit
            . "Atta 10kg,ATTA10,,,,,1180,1290,99,,\n"                                // existing: rates change, stock must not
            . "Cheeni 1kg,,,,,,140,155,,,\n"                                         // existing, nothing changes
            . ",,,,,,,10,,,\n"                                                       // no name
            . "Daal Chana,,,,,,200,,5,,\n"                                           // new without a selling price
            . "Ghee 1kg,,,,,,,600,,,\n"                                              // the same name twice
        );

        $this->actingAs($admin)->post(route('products.import.upload'), ['file' => $file])
            ->assertSessionHasNoErrors()->assertRedirect(route('products.import'));

        // the check: nothing is saved yet
        $this->assertSame(2, Product::count());
        $this->actingAs($admin)->get(route('products.import'))->assertOk()
            ->assertSee('Import 2 products')->assertSee('Name is empty.')->assertSee('A new product needs a selling price above 0.')
            ->assertSee('Same name as line 2.')->assertSee('selling price: 1250.00 → 1290')->assertSee('Stock not changed');

        $this->actingAs($admin)->post(route('products.import.apply'))->assertRedirect(route('product-list'))
            ->assertSessionHas('status', 'Import done: 1 new product, 1 updated.');

        $ghee = Product::where('name', 'Ghee 1kg')->sole();
        $this->assertSame(560.0, (float) $ghee->selling_price);
        $this->assertSame(12.0, (float) $ghee->quantity);
        $this->assertSame('Oil & Ghee', $ghee->category->name);
        $this->assertSame('Dalda', $ghee->brand->name);
        $this->assertSame('Packet', $ghee->unit->name);
        $this->assertStringStartsWith('SKU-', $ghee->sku);
        $this->assertDatabaseHas('stock_movements', ['product_id' => $ghee->id, 'type' => 'opening', 'quantity' => 12]);

        $this->atta->refresh();
        $this->assertSame(1290.0, (float) $this->atta->selling_price);
        $this->assertSame(1180.0, (float) $this->atta->purchase_price);
        $this->assertSame(20.0, (float) $this->atta->quantity);   // stock untouched
        $this->assertSame('import', PriceChange::where('product_id', $this->atta->id)->sole()->source);

        // the uploaded sheet is forgotten after the import
        $this->actingAs($admin)->get(route('products.import'))->assertOk()->assertSee('Check the file');
    }

    public function test_importing_an_excel_file(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'xlsx');
        $zip  = new ZipArchive();
        $zip->open($path, ZipArchive::OVERWRITE);
        $zip->addFromString('xl/workbook.xml', '<?xml version="1.0"?><workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets><sheet name="Products" sheetId="1" r:id="rId1"/></sheets></workbook>');
        $zip->addFromString('xl/_rels/workbook.xml.rels', '<?xml version="1.0"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/></Relationships>');
        $zip->addFromString('xl/sharedStrings.xml', '<?xml version="1.0"?><sst xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><si><t>Product Name</t></si><si><t>Sale Price</t></si><si><t>Qty</t></si><si><t>Chawal 5kg</t></si><si><r><t>Basmati</t></r><r><t> Sela</t></r></si><si><t>Category</t></si></sst>');
        // B is left empty on line 3 on purpose; the price on line 2 is a float as Excel stores it
        $zip->addFromString('xl/worksheets/sheet1.xml', '<?xml version="1.0"?><worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetData>'
            . '<row r="1"><c r="A1" t="s"><v>0</v></c><c r="B1" t="s"><v>1</v></c><c r="C1" t="s"><v>2</v></c><c r="D1" t="s"><v>5</v></c></row>'
            . '<row r="2"><c r="A2" t="s"><v>3</v></c><c r="B2"><v>1499.9999999999998</v></c><c r="C2"><v>8</v></c><c r="D2" t="inlineStr"><is><t>Rice</t></is></c></row>'
            . '<row r="3"><c r="A3" t="s"><v>4</v></c><c r="C3"><v>2</v></c></row>'
            . '</sheetData></worksheet>');
        $zip->close();

        $admin = $this->user('admin');
        $file  = new UploadedFile($path, 'products.xlsx', null, null, true);

        $this->actingAs($admin)->post(route('products.import.upload'), ['file' => $file])->assertSessionHasNoErrors();
        $this->actingAs($admin)->get(route('products.import'))->assertOk()
            ->assertSee('Chawal 5kg')->assertSee('Basmati Sela')->assertSee('Import 1 product');
        $this->actingAs($admin)->post(route('products.import.apply'))->assertSessionHas('status', 'Import done: 1 new product, 0 updated.');

        $chawal = Product::where('name', 'Chawal 5kg')->sole();
        $this->assertSame(1500.0, (float) $chawal->selling_price);
        $this->assertSame(8.0, (float) $chawal->quantity);
        $this->assertSame('Rice', $chawal->category->name);
        $this->assertSame(0, Product::where('name', 'Basmati Sela')->count());
    }

    public function test_a_bad_file_is_refused(): void
    {
        $admin = $this->user('admin');

        $this->actingAs($admin)->post(route('products.import.upload'), ['file' => UploadedFile::fake()->createWithContent('p.pdf', 'x')])
            ->assertSessionHasErrors('file');
        $this->actingAs($admin)->post(route('products.import.upload'), ['file' => $this->csv("Price,Qty\n10,2\n")])
            ->assertSessionHasErrors('file');
        $this->actingAs($admin)->post(route('products.import.upload'), ['file' => UploadedFile::fake()->createWithContent('p.xlsx', 'not a zip')])
            ->assertSessionHasErrors('file');

        $this->actingAs($this->user('cashier'))->get(route('products.import'))->assertForbidden();
        $this->assertSame(2, Product::count());
    }

    // ------------------------------------------------------------------ labels

    public function test_code_128_and_ean_numbers(): void
    {
        foreach (Barcode::PATTERNS as $p) {
            $this->assertSame(11, array_sum(str_split($p)));
        }
        $this->assertCount(106, array_unique(Barcode::PATTERNS));

        // the well-known example: "PJJ123C" has check value 55 ("W")
        $this->assertSame([104, 48, 42, 42, 17, 18, 19, 35, 55], Barcode::code128Values('PJJ123C'));
        // digits are packed in pairs
        $this->assertSame([105, 12, 34, 56, 44], Barcode::code128Values('123456'));

        $this->assertSame('2000000000015', Barcode::internalEan13(1));
        $this->assertStringContainsString('<svg', Barcode::qrSvg('2000000000015'));
    }

    public function test_printing_labels(): void
    {
        $user = $this->user('stock');

        $this->actingAs($user)->get(route('labels'))->assertOk()->assertSee('Print Labels')->assertSee('Atta 10kg')
            ->assertSeeText('1 product has no barcode');

        $this->actingAs($user)->get(route('labels.print', [
            'items' => [$this->atta->id => 3, $this->cheeni->id => 2], 'type' => 'both', 'size' => '38x25', 'name' => 1, 'price' => 1,
        ]))->assertOk()->assertSee('3 labels')->assertSee('class="bc-svg"', false)->assertSee('qr-svg', false)
            ->assertSee('1,250.00')->assertSee('No barcode, so skipped: Cheeni 1kg');

        $this->actingAs($user)->get(route('labels.print', ['items' => [$this->atta->id => 1], 'type' => 'barcode', 'size' => 'a4']))
            ->assertOk()->assertSee('1 label')->assertDontSee('qr-svg', false);

        // the old theme pages lead here
        $this->actingAs($user)->get('/barcode')->assertRedirect('/labels?type=barcode');
    }

    public function test_products_without_a_barcode_can_get_one(): void
    {
        $admin = $this->user('admin');

        $this->actingAs($admin)->post(route('labels.assign'), ['ids' => [$this->cheeni->id, $this->atta->id]])
            ->assertSessionHas('status', '1 product got a barcode.');

        $this->assertSame(Barcode::internalEan13($this->cheeni->id), $this->cheeni->refresh()->barcode);
        $this->assertSame('8964000000011', $this->atta->refresh()->barcode);   // an existing barcode is kept

        $this->actingAs($this->user('cashier'))->post(route('labels.assign'), ['ids' => [$this->cheeni->id]])->assertForbidden();
    }

    public function test_a_rate_change_arrives_from_the_office_pc(): void
    {
        $stamp = '2026-12-18 09:00:00';
        $uuid  = (string) Str::uuid();

        PriceChange::applyFromServer([
            'uuid' => $uuid, 'product_uuid' => $this->atta->uuid, 'user_uuid' => null, 'product_name' => 'Atta 10kg',
            'old_purchase_price' => '1150.00', 'new_purchase_price' => '1150.00', 'old_selling_price' => '1250.00',
            'new_selling_price' => '1300.00', 'source' => 'rates', 'changed_at' => $stamp, 'created_at' => $stamp, 'updated_at' => $stamp,
        ], true);

        $this->assertSame('rates', PriceChange::where('uuid', $uuid)->value('source'));
        $this->assertDatabaseMissing('sync_queue', ['table_name' => 'price_changes']);

        // a product arriving with a new rate does not write a second history line on this PC
        $before = PriceChange::count();
        $row = $this->atta->toArray();
        Product::applyFromServer(array_merge($row, [
            'selling_price' => '1300.00', 'category_uuid' => $this->food->uuid, 'unit_uuid' => $this->unit->uuid, 'brand_uuid' => null,
        ]), true);
        $this->assertSame(1300.0, (float) $this->atta->refresh()->selling_price);
        $this->assertSame($before, PriceChange::count());
    }
}
