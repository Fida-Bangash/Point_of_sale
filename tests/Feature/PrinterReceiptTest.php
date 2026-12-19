<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use App\Models\Sale;
use App\Models\ShopSetting;
use App\Models\Unit;
use App\Models\User;
use App\Services\SaleService;
use App\Services\SyncService;
use App\Support\PrinterSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Printer setup (per PC) and the receipt design (whole shop). */
class PrinterReceiptTest extends TestCase
{
    use RefreshDatabase;

    private function user(string $role): User
    {
        $user = User::factory()->create();
        $user->forceFill(['role' => $role])->save();

        return $user;
    }

    private function sale(): Sale
    {
        $category = Category::create(['name' => 'Food', 'slug' => 'food', 'is_active' => true]);
        $unit     = Unit::query()->first() ?? Unit::forceCreate(['name' => 'Piece', 'short_name' => 'pc', 'is_active' => true]);
        $product  = Product::create([
            'name' => 'Rice', 'barcode' => 'R1', 'category_id' => $category->id, 'unit_id' => $unit->id,
            'purchase_price' => 100, 'selling_price' => 150, 'quantity' => 10, 'alert_quantity' => 1, 'is_active' => true,
        ]);

        return app(SaleService::class)->create([
            'items' => [['product_id' => $product->id, 'quantity' => 2]], 'discount' => 20, 'paid' => 280,
            'payment_method' => 'cash', 'customer_name' => 'Bilal',
        ], null);
    }

    public function test_printer_settings_are_saved_for_this_pc_only(): void
    {
        $admin = $this->user('admin');

        $this->actingAs($admin)->get(route('printer-settings'))->assertOk()
            ->assertSee('The receipt printer of THIS PC')->assertSee('80 mm thermal')->assertSee('Print a test page');

        $this->actingAs($admin)->put(route('printer-settings.update'), [
            'printer' => 'BlackCopper 80', 'paper' => '58mm', 'auto_print' => 'silent', 'copies' => 2, 'feed' => 5,
        ])->assertRedirect()->assertSessionHas('status');

        $this->assertSame(
            ['printer' => 'BlackCopper 80', 'paper' => '58mm', 'auto_print' => 'silent', 'copies' => 2, 'feed' => 5],
            PrinterSettings::all(),
        );

        // Local only: nothing is queued for sync
        $this->assertDatabaseMissing('sync_queue', ['table_name' => 'settings']);

        $this->actingAs($admin)->put(route('printer-settings.update'), [
            'paper' => '100mm', 'auto_print' => 'always', 'copies' => 9, 'feed' => 1,
        ])->assertSessionHasErrors(['paper', 'auto_print', 'copies']);
    }

    public function test_the_receipt_uses_the_paper_of_this_pc(): void
    {
        $sale  = $this->sale();
        $admin = $this->user('admin');

        $this->actingAs($admin)->get(route('sales.receipt', $sale))->assertOk()->assertSee('size: 80mm auto', false);

        PrinterSettings::save(['paper' => '58mm', 'feed' => 4]);
        $this->actingAs($admin)->get(route('sales.receipt', $sale))->assertOk()
            ->assertSee('size: 58mm auto', false)->assertSee('width: 54mm', false)->assertSee('height: 5.6em', false);

        $this->actingAs($admin)->get(route('sales.receipt', [$sale, 'size' => 'a4']))->assertOk()->assertSee('size: A4', false);
    }

    public function test_the_receipt_design_is_saved_synced_and_printed(): void
    {
        $sale  = $this->sale();
        $admin = $this->user('admin');

        $this->actingAs($admin)->get(route('receipt-design'))->assertOk()->assertSee('Receipt Design')->assertSee('Invoice barcode');

        // Default design: everything shown, incl. the invoice barcode and "You saved"
        $this->actingAs($admin)->get(route('sales.receipt', $sale))->assertOk()
            ->assertSeeText('Cashier')->assertSeeText('Bilal')->assertSee('<svg', false)->assertSeeText('You saved');

        $this->actingAs($admin)->put(route('receipt-design.update'), [
            'title' => 'Cash Memo', 'header_text' => 'Wholesale & Retail', 'font_size' => 'large', 'font' => 'sans',
            'show_logo' => 1, 'show_address' => 1, 'show_phone' => 1, 'show_tax_number' => 1,
            'show_cashier' => 0, 'show_customer' => 0, 'show_barcode' => 0, 'show_item_count' => 1, 'show_savings' => 0,
            'receipt_footer' => "Thank you!\nNo return without this bill.",
        ])->assertRedirect()->assertSessionHas('status');

        $shop   = ShopSetting::current();
        $design = $shop->receiptDesign();
        $this->assertSame('Cash Memo', $design['title']);
        $this->assertFalse($design['show_barcode']);
        $this->assertTrue($design['show_item_count']);
        $this->assertDatabaseHas('sync_queue', ['table_name' => 'shop_settings', 'uuid' => $shop->uuid]);
        $this->assertContains('receipt_design', ShopSetting::SYNC_COLUMNS);

        $this->actingAs($admin)->get(route('sales.receipt', $sale))->assertOk()
            ->assertSeeText('Cash Memo')->assertSeeText('Wholesale & Retail')->assertSee('Arial', false)
            ->assertDontSeeText('Cashier')->assertDontSeeText('Bilal')->assertDontSee('<svg', false)
            ->assertDontSeeText('You saved')->assertSeeText('Items')
            ->assertSee('No return without this bill.');
    }

    public function test_the_design_preview_shows_unsaved_changes_and_works_without_sales(): void
    {
        $admin = $this->user('admin');

        // No sale yet: a made-up one is shown
        $this->actingAs($admin)->get(route('receipt-design.preview', [
            'font' => 'mono', 'font_size' => 'small', 'title' => 'Preview Memo', 'show_barcode' => 1,
        ]))->assertOk()->assertSeeText('Preview Memo')->assertSeeText('Tea pack')->assertDontSee('class="toolbar"', false);

        $this->assertNull(json_decode((string) ShopSetting::current()->receipt_design, true));
    }

    public function test_other_receipts_use_the_shared_design_and_print_script(): void
    {
        ShopSetting::current()->update(['receipt_design' => json_encode(['header_text' => 'Since 1990'])]);
        $admin = $this->user('admin');
        $sale  = $this->sale();

        $this->actingAs($admin)->post(route('sales.return.store', $sale), [
            'items' => [['sale_item_id' => $sale->items()->first()->id, 'quantity' => 1, 'restock' => 1]],
        ])->assertRedirect();
        $return = \App\Models\SaleReturn::firstOrFail();

        $this->actingAs($admin)->get(route('sales-returns.receipt', [$return, 'print' => 1]))->assertOk()
            ->assertSeeText('Since 1990')->assertSeeText('RETURN / REFUND')->assertSee('posPrint', false)
            ->assertSee("window.addEventListener('load'", false);
    }

    public function test_silent_printing_needs_the_desktop_app_and_cashiers_cannot_change_printers(): void
    {
        $cashier = $this->user('cashier');

        // In a browser the receipt asks the browser to print instead
        $this->actingAs($cashier)->postJson(route('printer.print-html'), ['html' => '<p>x</p>'])->assertStatus(422);

        $this->actingAs($cashier)->get(route('printer-settings'))->assertForbidden();
        $this->actingAs($cashier)->get(route('receipt-design'))->assertForbidden();
        $this->actingAs($this->user('admin'))->get('/invoice-settings')->assertRedirect('/receipt-design');

        // The test button in a browser opens the printable test page
        $this->actingAs($this->user('admin'))->post(route('printer.test'))->assertRedirect(route('printer.test-page', ['print' => 1]));
        $this->actingAs($this->user('admin'))->get(route('printer.test-page'))->assertOk()->assertSeeText('PRINTER TEST');
    }

    public function test_the_pos_prints_by_itself_only_when_this_pc_is_set_to(): void
    {
        $cashier = $this->user('cashier');

        $this->actingAs($cashier)->get(route('pos'))->assertOk()->assertSee('const AUTO_PRINT = false', false);

        PrinterSettings::save(['auto_print' => 'dialog']);
        $this->actingAs($cashier)->get(route('pos'))->assertOk()->assertSee('const AUTO_PRINT = true', false);
    }
}
