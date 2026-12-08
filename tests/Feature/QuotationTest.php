<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use App\Models\Quotation;
use App\Models\Sale;
use App\Models\Unit;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class QuotationTest extends TestCase
{
    use RefreshDatabase;

    private function makeProduct(array $over = []): Product
    {
        $category = Category::firstOrCreate(['name' => 'Food'], ['slug' => 'food', 'is_active' => true]);
        $unit = Unit::query()->first()
            ?? Unit::forceCreate(['name' => 'Piece', 'short_name' => 'pc', 'is_active' => true]);

        return Product::create(array_merge([
            'name'           => 'Biscuit',
            'barcode'        => '123456',
            'category_id'    => $category->id,
            'unit_id'        => $unit->id,
            'purchase_price' => 60,
            'selling_price'  => 100,
            'quantity'       => 10,
            'alert_quantity' => 2,
            'is_active'      => true,
        ], $over));
    }

    private function createQuotation(User $user, Product $product, array $over = []): Quotation
    {
        $this->actingAs($user)->post('/quotations', array_merge([
            'customer_name' => 'Walk-in Buyer',
            'valid_until'   => now()->addDays(7)->toDateString(),
            'discount'      => 0,
            'items'         => [['product_id' => $product->id, 'quantity' => 4, 'unit_price' => 90]],
        ], $over))->assertRedirect(route('quotation-list'));

        return Quotation::query()->latest('id')->firstOrFail();
    }

    public function test_quotation_keeps_its_quoted_rate_and_becomes_a_bill(): void
    {
        $cashier = User::factory()->create(['role' => 'manager']);
        $product = $this->makeProduct(['selling_price' => 100, 'quantity' => 10]);

        $quotation = $this->createQuotation($cashier, $product);

        $this->assertSame('360.00', $quotation->total);       // 4 x 90, not 4 x 100
        $this->assertSame(Quotation::STATUS_DRAFT, $quotation->status);
        $this->assertEquals(10, $product->fresh()->quantity);  // a quote never touches stock

        $this->actingAs($cashier)
            ->post("/quotations/{$quotation->id}/convert", ['payment_method' => 'cash', 'paid' => 360])
            ->assertRedirect();

        $sale = Sale::firstOrFail();
        $this->assertSame('360.00', $sale->total);
        $this->assertSame('90.00', $sale->items()->first()->unit_price); 
        $this->assertEquals(6, $product->fresh()->quantity);

        $quotation->refresh();
        $this->assertSame(Quotation::STATUS_CONVERTED, $quotation->status);
        $this->assertSame($sale->id, $quotation->sale_id);

        // A quotation can only be billed once
        $this->actingAs($cashier)
            ->post("/quotations/{$quotation->id}/convert", ['payment_method' => 'cash', 'paid' => 360])
            ->assertSessionHasErrors('quotation');
        $this->assertSame(1, Sale::count());
    }

    public function test_expired_quotation_cannot_be_billed(): void
    {
        $cashier   = User::factory()->create(['role' => 'manager']);
        $product   = $this->makeProduct();
        $quotation = $this->createQuotation($cashier, $product);

        $quotation->update(['valid_until' => now()->subDay()->toDateString()]);

        $this->actingAs($cashier)
            ->post("/quotations/{$quotation->id}/convert", ['payment_method' => 'cash', 'paid' => 360])
            ->assertSessionHasErrors('quotation');

        $this->assertSame(0, Sale::count());
    }

    public function test_stock_role_cannot_open_quotations(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'stock']))
            ->get('/quotation-list')
            ->assertForbidden();
    }
}