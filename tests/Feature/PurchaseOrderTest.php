<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use App\Models\PurchaseOrder;
use App\Models\PurchaseRequest;
use App\Models\Supplier;
use App\Models\Unit;
use App\Models\User;
use App\Services\PurchaseOrderService;
use App\Services\SaleService;
use App\Services\SyncService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Purchase orders, staff purchase requests and the "what to order" list. */
class PurchaseOrderTest extends TestCase
{
    use RefreshDatabase;

    private Product $rice;    // 3 in stock, alert 5  -> low
    private Product $oil;     // 0 in stock           -> out
    private Product $sugar;   // 100 in stock         -> fine
    private Supplier $van;
    private Supplier $other;

    protected function setUp(): void
    {
        parent::setUp();

        $cat  = Category::create(['name' => 'Grocery', 'slug' => 'grocery', 'is_active' => true]);
        $unit = Unit::query()->first() ?? Unit::forceCreate(['name' => 'Piece', 'short_name' => 'pc', 'is_active' => true]);

        $make = fn (string $name, float $qty, float $alert) => Product::create([
            'name' => $name, 'barcode' => strtoupper($name), 'category_id' => $cat->id, 'unit_id' => $unit->id,
            'purchase_price' => 100, 'selling_price' => 150, 'quantity' => $qty, 'alert_quantity' => $alert, 'is_active' => true,
        ]);

        $this->rice  = $make('Rice', 3, 5);
        $this->oil   = $make('Oil', 0, 2);
        $this->sugar = $make('Sugar', 100, 5);

        $this->van   = Supplier::create(['name' => 'Ali Van', 'phone' => '03001111111', 'is_active' => true]);
        $this->other = Supplier::create(['name' => 'Bilal Traders', 'phone' => '03002222222', 'is_active' => true]);
    }

    private function user(string $role): User
    {
        $user = User::factory()->create();
        $user->forceFill(['role' => $role])->save();

        return $user;
    }

    private function order(array $items, ?Supplier $supplier = null, array $requestIds = []): PurchaseOrder
    {
        return app(PurchaseOrderService::class)->create([
            'supplier_id' => ($supplier ?? $this->van)->id, 'items' => $items, 'request_ids' => $requestIds,
        ], null);
    }

    private function receive(User $user, PurchaseOrder $order, array $items, ?Supplier $supplier = null)
    {
        return $this->actingAs($user)->post('/purchases', [
            'supplier_id' => ($supplier ?? $this->van)->id, 'purchase_order_id' => $order->id, 'paid' => 0, 'items' => $items,
        ]);
    }

    // ------------------------------------------------------------------ what to order

    public function test_reorder_lists_out_low_soon_and_asked_for_with_a_suggested_quantity(): void
    {
        // Sugar sells 5 a day: 100 in stock is ~20 days, not "soon" with a 14 day cover; with 60 days it is
        $this->sugar->update(['quantity' => 200]);
        app(SaleService::class)->create(['items' => [['product_id' => $this->sugar->id, 'quantity' => 150]], 'paid' => 22500, 'payment_method' => 'cash'], null);
        $this->sugar->update(['quantity' => 100]);

        $rows = app(PurchaseOrderService::class)->reorder(30, 14);
        $byName = $rows->keyBy(fn ($r) => $r->product->name);

        $this->assertSame('out', $byName['Oil']->reason);
        $this->assertSame('low', $byName['Rice']->reason);
        $this->assertArrayNotHasKey('Sugar', $byName->all());
        $this->assertEquals(7, $byName['Rice']->suggest);       // up to alert x 2 = 10, has 3
        $this->assertSame('Oil', $rows->first()->product->name); // out of stock first

        $this->assertSame('soon', app(PurchaseOrderService::class)->reorder(30, 60)->keyBy(fn ($r) => $r->product->name)['Sugar']->reason);

        // What is already on order is taken off the suggestion
        $this->order([['product_id' => $this->rice->id, 'quantity' => 4]]);
        $rice = app(PurchaseOrderService::class)->reorder(30, 14)->first(fn ($r) => $r->product->is($this->rice));
        $this->assertEquals(4, $rice->on_order);
        $this->assertEquals(3, $rice->suggest);

        // A staff request puts a healthy product on the list
        app(PurchaseOrderService::class)->request(['product_id' => $this->sugar->id, 'quantity' => 200], null);
        $this->assertSame('asked', app(PurchaseOrderService::class)->reorder(30, 14)->keyBy(fn ($r) => $r->product->name)['Sugar']->reason);

        $this->actingAs($this->user('manager'))->get('/reorder')->assertOk()
            ->assertSeeText('What to Order')->assertSeeText('Out of stock')->assertSeeText('Rice')->assertSeeText('Make purchase order(s)');
    }

    public function test_ticked_reorder_rows_become_one_order_per_supplier(): void
    {
        $asked = app(PurchaseOrderService::class)->request(['product_id' => $this->oil->id, 'quantity' => 6], $this->user('cashier')->id);

        $this->actingAs($this->user('manager'))->post('/purchase-orders/from-reorder', ['rows' => [
            $this->rice->id => ['pick' => 1, 'quantity' => 10, 'supplier_id' => $this->van->id, 'unit_cost' => 95],
            $this->oil->id  => ['pick' => 1, 'quantity' => 6, 'supplier_id' => $this->other->id, 'unit_cost' => 300],
            $this->sugar->id => ['quantity' => 5, 'supplier_id' => $this->van->id],   // not ticked
        ]])->assertRedirect(route('purchase-orders'));

        $this->assertSame(2, PurchaseOrder::count());
        $van = PurchaseOrder::where('supplier_id', $this->van->id)->firstOrFail();
        $this->assertSame(['Rice'], $van->items->pluck('product_name')->all());
        $this->assertSame('950.00', $van->total);

        $this->assertSame(PurchaseRequest::ORDERED, $asked->fresh()->status);
        $this->assertSame($this->other->id, $asked->fresh()->order->supplier_id);

        // No stock moved yet
        $this->assertSame('3.000', $this->rice->fresh()->quantity);

        // A ticked row needs a supplier
        $this->actingAs($this->user('manager'))->from('/reorder')->post('/purchase-orders/from-reorder', ['rows' => [
            $this->rice->id => ['pick' => 1, 'quantity' => 10, 'supplier_id' => ''],
        ]])->assertRedirect('/reorder')->assertSessionHasErrors('rows');
    }

    // ------------------------------------------------------------------ orders

    public function test_an_order_is_made_printed_and_changed_while_nothing_has_arrived(): void
    {
        $manager = $this->user('manager');

        $this->actingAs($manager)->post('/purchase-orders', [
            'supplier_id' => $this->van->id, 'expected_on' => now()->addDays(2)->toDateString(), 'note' => 'Morning please',
            'items' => [['product_id' => $this->rice->id, 'quantity' => 10, 'unit_cost' => 90], ['product_id' => $this->rice->id, 'quantity' => 2]],
        ])->assertRedirect();

        $order = PurchaseOrder::firstOrFail();
        $this->assertSame('open', $order->status);
        $this->assertCount(1, $order->items);                // the same product twice is one line
        $this->assertSame('12.000', $order->items[0]->quantity);
        $this->assertSame('1080.00', $order->total);
        $this->assertSame('3.000', $this->rice->fresh()->quantity);

        $this->actingAs($manager)->get(route('purchase-orders.show', $order))->assertOk()
            ->assertSeeText('PURCHASE ORDER')->assertSeeText('Ali Van')->assertSeeText('Receive goods')->assertSeeText('Copy as message');
        $this->actingAs($manager)->get('/purchase-orders')->assertOk()->assertSeeText($order->order_no);

        $this->actingAs($manager)->put(route('purchase-orders.update', $order), [
            'supplier_id' => $this->other->id, 'items' => [['product_id' => $this->oil->id, 'quantity' => 4, 'unit_cost' => 250]],
        ])->assertRedirect();
        $order->refresh();
        $this->assertSame($this->other->id, $order->supplier_id);
        $this->assertSame(['Oil'], $order->items->pluck('product_name')->all());
        $this->assertSame('1000.00', $order->total);
    }

    public function test_receiving_goods_makes_a_purchase_and_fills_the_order_in_parts(): void
    {
        $manager = $this->user('manager');
        $req     = app(PurchaseOrderService::class)->request(['product_id' => $this->rice->id, 'quantity' => 10], $this->user('cashier')->id);
        $order   = $this->order([['product_id' => $this->rice->id, 'quantity' => 10, 'unit_cost' => 90], ['product_id' => $this->oil->id, 'quantity' => 5]], null, [$req->id]);

        // The receive form starts with what is still to come
        $this->actingAs($manager)->get(route('purchases.create', ['order' => $order->id]))->assertOk()
            ->assertSee($order->order_no)->assertSee('name="purchase_order_id"', false);

        // From the wrong supplier: refused, nothing saved
        $this->receive($manager, $order, [['product_id' => $this->rice->id, 'quantity' => 6, 'unit_cost' => 90]], $this->other)
            ->assertSessionHasErrors('supplier_id');
        $this->assertSame('3.000', $this->rice->fresh()->quantity);

        // First delivery: 6 rice
        $this->receive($manager, $order, [['product_id' => $this->rice->id, 'quantity' => 6, 'unit_cost' => 90]])->assertRedirect();
        $order->refresh();
        $this->assertSame('partial', $order->status);
        $this->assertSame('9.000', $this->rice->fresh()->quantity);
        $this->assertEquals(4, $order->items->firstWhere('product_id', $this->rice->id)->remaining());
        $this->assertSame(PurchaseRequest::RECEIVED, $req->fresh()->status);

        // Second delivery: the rest (more than ordered is fine, it only fills the order)
        $this->receive($manager, $order, [['product_id' => $this->rice->id, 'quantity' => 5, 'unit_cost' => 90], ['product_id' => $this->oil->id, 'quantity' => 5, 'unit_cost' => 100]])
            ->assertRedirect();
        $order->refresh();
        $this->assertSame('received', $order->status);
        $this->assertNotNull($order->closed_at);
        $this->assertSame('14.000', $this->rice->fresh()->quantity);

        // A closed order takes no more goods
        $this->receive($manager, $order, [['product_id' => $this->rice->id, 'quantity' => 1, 'unit_cost' => 90]])->assertSessionHasErrors('purchase_order_id');
        $this->actingAs($manager)->put(route('purchase-orders.update', $order), ['supplier_id' => $this->van->id, 'items' => [['product_id' => $this->rice->id, 'quantity' => 1]]])
            ->assertSessionHasErrors('order');
    }

    public function test_cancelling_an_order_puts_its_requests_back_on_the_list(): void
    {
        $req   = app(PurchaseOrderService::class)->request(['product_id' => $this->oil->id], $this->user('cashier')->id);
        $order = $this->order([['product_id' => $this->oil->id, 'quantity' => 5]], null, [$req->id]);
        $this->assertSame(PurchaseRequest::ORDERED, $req->fresh()->status);

        $this->actingAs($this->user('manager'))->post(route('purchase-orders.cancel', $order))->assertRedirect();

        $this->assertSame('cancelled', $order->fresh()->status);
        $this->assertSame(PurchaseRequest::PENDING, $req->fresh()->status);
        $this->assertNull($req->fresh()->purchase_order_id);
        $this->assertStringContainsString('cancelled', $req->fresh()->reply);
    }

    // ------------------------------------------------------------------ requests

    public function test_staff_ask_for_goods_and_the_office_answers(): void
    {
        $cashier = $this->user('cashier');
        $manager = $this->user('manager');

        $this->actingAs($cashier)->post('/purchase-requests', ['product_id' => $this->rice->id, 'quantity' => 10, 'note' => 'Finishing'])->assertRedirect();
        $this->actingAs($cashier)->post('/purchase-requests', ['product_id' => $this->rice->id, 'quantity' => 12])->assertRedirect();   // updates, no duplicate
        $this->actingAs($cashier)->post('/purchase-requests', ['product_name' => 'Brown bread', 'quantity' => 5])->assertRedirect();
        $this->actingAs($cashier)->post('/purchase-requests', ['quantity' => 5])->assertSessionHasErrors('product_name');

        $this->assertSame(2, PurchaseRequest::count());
        $rice = PurchaseRequest::where('product_id', $this->rice->id)->firstOrFail();
        $this->assertSame('12.000', $rice->quantity);
        $this->assertSame($cashier->id, $rice->user_id);

        // A cashier sees only their own requests and cannot order or turn down
        $other = PurchaseRequest::create(['request_no' => 'REQ-X', 'user_id' => $manager->id, 'product_name' => 'Salt', 'status' => 'pending', 'requested_at' => now()]);
        $this->actingAs($cashier)->get('/purchase-requests')->assertOk()->assertSeeText('Brown bread')->assertDontSeeText('Salt');
        $this->actingAs($cashier)->post(route('purchase-requests.reject', $rice))->assertForbidden();
        $this->actingAs($cashier)->get('/purchase-orders/create')->assertForbidden();
        $this->actingAs($cashier)->delete(route('purchase-requests.withdraw', $other))->assertForbidden();

        // The office sees all and turns one down with a reason
        $this->actingAs($manager)->get('/purchase-requests')->assertOk()->assertSeeText('Salt')->assertSeeText('Make a purchase order from the ticked ones');
        $bread = PurchaseRequest::where('product_name', 'Brown bread')->firstOrFail();
        $this->actingAs($manager)->post(route('purchase-requests.reject', $bread), ['reply' => 'Not selling'])->assertRedirect();
        $this->assertSame('rejected', $bread->fresh()->status);
        $this->assertSame($manager->id, $bread->fresh()->handled_by);

        // Ticked requests open the order form with their products
        $this->actingAs($manager)->get(route('purchase-orders.create', ['requests' => [$rice->id]]))->assertOk()
            ->assertSee('"product_id":' . $this->rice->id, false);

        // The asker may take back a waiting request
        $this->actingAs($cashier)->delete(route('purchase-requests.withdraw', $rice))->assertRedirect();
        $this->assertModelMissing($rice);
    }

    public function test_a_counter_pc_can_ask_for_goods_but_not_order_them(): void
    {
        SyncService::put('device_role', 'counter');
        $manager = $this->user('manager');

        $this->actingAs($manager)->post('/purchase-requests', ['product_id' => $this->oil->id])->assertRedirect();
        $this->assertSame(1, PurchaseRequest::count());

        $this->actingAs($manager)->get('/purchase-orders/create')->assertForbidden();
        $this->actingAs($manager)->post('/purchase-orders', ['supplier_id' => $this->van->id, 'items' => [['product_id' => $this->oil->id, 'quantity' => 1]]])
            ->assertSessionHasErrors('order');
        $this->assertSame(0, PurchaseOrder::count());
    }

    public function test_orders_and_requests_travel_with_sync(): void
    {
        foreach (['purchase_orders', 'purchase_order_items', 'purchase_requests'] as $table) {
            $this->assertArrayHasKey($table, SyncService::MODELS);
        }
        $this->assertContains('purchase_orders', config('sync.office_only'));
        $this->assertNotContains('purchase_requests', config('sync.office_only'));

        $order = $this->order([['product_id' => $this->rice->id, 'quantity' => 2]]);
        $this->assertDatabaseHas('sync_queue', ['table_name' => 'purchase_orders', 'uuid' => $order->uuid]);
        $this->assertDatabaseHas('sync_queue', ['table_name' => 'purchase_order_items', 'uuid' => $order->items[0]->uuid]);
    }
}
