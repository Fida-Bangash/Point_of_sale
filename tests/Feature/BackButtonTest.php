<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Customer;
use App\Models\Product;
use App\Models\Unit;
use App\Models\User;
use App\Services\SaleService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** The desktop app has no browser buttons: every page, also a print page without the header, carries Back. */
class BackButtonTest extends TestCase
{
    use RefreshDatabase;

    public function test_pages_and_print_pages_have_a_back_button(): void
    {
        $admin = User::factory()->create();
        $admin->forceFill(['role' => 'admin'])->save();
        $this->actingAs($admin);

        $category = Category::create(['name' => 'Food', 'slug' => 'food', 'is_active' => true]);
        $unit = Unit::query()->first() ?? Unit::forceCreate(['name' => 'Piece', 'short_name' => 'pc', 'is_active' => true]);
        $product = Product::create([
            'name' => 'Tea', 'barcode' => '123456', 'category_id' => $category->id, 'unit_id' => $unit->id,
            'purchase_price' => 60, 'selling_price' => 100, 'quantity' => 100, 'alert_quantity' => 2, 'is_active' => true,
        ]);
        $sale = app(SaleService::class)->create([
            'items' => [['product_id' => $product->id, 'quantity' => 1]], 'paid' => 100, 'payment_method' => 'cash',
        ], $admin->id);
        $customer = Customer::create(['name' => 'Ali', 'phone' => '03001234567', 'is_active' => true]);

        $pages = [
            route('purchases'), route('accounts'), route('activity-log'), route('pos'),
            route('sales.receipt', $sale), route('rates.print'), route('customers.statement.print', $customer),
        ];

        foreach ($pages as $url) {
            $html = $this->get($url)->assertOk()->getContent();
            $this->assertMatchesRegularExpression('/<button[^>]*\sdata-back[\s>]/', $html, $url);
            $this->assertSame(1, substr_count($html, 'assets/js/back.js'), $url);
        }
    }
}
