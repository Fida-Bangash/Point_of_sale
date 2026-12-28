<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\HeldBill;
use App\Models\HeldBillRecord;
use App\Models\Product;
use App\Models\Unit;
use App\Models\User;
use App\Services\SyncService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\TestCase;

/** The admin's Held Bills page: what was held on every PC, and how it ended. */
class HeldBillRecordTest extends TestCase
{
    use RefreshDatabase;

    private User $cashier;
    private User $admin;
    private Product $product;

    protected function setUp(): void
    {
        parent::setUp();
        config(['pos.require_open_day' => false]);

        $this->cashier = User::factory()->create(['role' => 'cashier', 'name' => 'Ali Cashier']);
        $this->admin   = User::factory()->create(['role' => 'admin']);
        $unit          = Unit::query()->first() ?? Unit::forceCreate(['name' => 'Piece', 'short_name' => 'pc', 'is_active' => true]);
        $this->product = Product::create([
            'name' => 'Sugar', 'barcode' => 'S1', 'unit_id' => $unit->id, 'purchase_price' => 60, 'selling_price' => 100,
            'category_id' => Category::create(['name' => 'Food', 'slug' => 'food', 'is_active' => true])->id,
            'quantity' => 50, 'alert_quantity' => 2, 'is_active' => true,
        ]);
    }

    private function hold(int $qty = 2, ?string $replace = null): string
    {
        return $this->actingAs($this->cashier)->postJson(route('pos.held.store'), [
            'items' => [['product_id' => $this->product->id, 'quantity' => $qty]], 'customer_name' => 'Bilal', 'replace_uuid' => $replace,
        ])->assertOk()->json('uuid');
    }

    public function test_holding_again_continues_the_same_story_and_selling_ends_it(): void
    {
        $uuid = $this->hold();
        $this->assertSame($uuid, $this->hold(3, $uuid));

        $record = HeldBillRecord::sole();
        $this->assertSame([2, 'held', '300.00'], [$record->times_held, $record->status, $record->total]);
        $this->assertSame(1, HeldBill::count());
        $this->assertDatabaseHas('sync_queue', ['table_name' => 'held_bill_records', 'uuid' => $uuid, 'action' => 'upsert']);

        $invoice = $this->postJson(route('pos.checkout'), [
            'items' => [['product_id' => $this->product->id, 'quantity' => 3]], 'paid' => 300, 'payment_method' => 'cash', 'held_uuid' => $uuid,
        ])->assertOk()->json('invoice_no');

        $record->refresh();
        $this->assertSame(['completed', $invoice, 'Ali Cashier'], [$record->status, $record->invoice_no, $record->closed_by_name]);
        $this->assertSame(0, HeldBill::count());
    }

    public function test_a_deleted_and_an_expired_bill_are_noted(): void
    {
        $deleted = $this->hold();
        $this->deleteJson(route('pos.held.destroy', $deleted))->assertOk();
        $this->assertDatabaseHas('held_bill_records', ['uuid' => $deleted, 'status' => 'deleted', 'closed_by' => $this->cashier->id]);

        $expired = $this->hold();
        $this->travel(4)->days();
        $this->actingAs($this->admin)->get(route('held-bills'))->assertOk()->assertSee('No bill is on hold right now.');
        $this->getJson(route('pos.held'))->assertOk()->assertJson([]);
        $this->assertDatabaseHas('held_bill_records', ['uuid' => $expired, 'status' => 'expired', 'closed_by' => null]);
        $this->assertDatabaseHas('held_bill_records', ['uuid' => $deleted, 'status' => 'deleted']);
    }

    public function test_the_admin_sees_a_bill_of_another_pc_but_cannot_open_it_and_a_cashier_cannot_see_the_page(): void
    {
        $uuid = (string) Str::uuid();
        $row  = [
            'uuid' => $uuid, 'user_uuid' => $this->cashier->uuid, 'user_name' => 'Ali Cashier', 'device' => 'B', 'customer_name' => 'Bilal',
            'discount' => 0, 'total' => 240, 'items' => '[{"name":"چینی Sugar","quantity":2,"price":120}]',
            'first_held_at' => now()->toDateTimeString(), 'held_at' => now()->toDateTimeString(), 'times_held' => 1, 'status' => 'held',
            'closed_at' => null, 'closed_by_uuid' => null, 'closed_by_name' => null, 'invoice_no' => null,
            'created_at' => now()->toDateTimeString(), 'updated_at' => now()->toDateTimeString(),
        ];
        $this->assertTrue(app(SyncService::class)->applyChange(['table' => 'held_bill_records', 'uuid' => $uuid, 'row' => $row]));
        $this->assertSame($row['items'], HeldBillRecord::sole()->toSync()['items']);

        $this->actingAs($this->admin)->get(route('held-bills'))->assertOk()->assertSee('Ali Cashier')->assertSee('PC B')->assertSee('چینی Sugar');
        $this->getJson(route('pos.held'))->assertOk()->assertExactJson([]);
        $this->getJson(route('pos.held.show', $uuid))->assertNotFound();
        $this->assertDatabaseMissing('sync_queue', ['table_name' => 'held_bill_records']);

        $this->actingAs($this->cashier)->get(route('held-bills'))->assertForbidden();
    }

    public function test_a_server_that_is_not_updated_yet_causes_no_sync_error(): void
    {
        SyncService::put('sync_url', 'https://shop.test');
        SyncService::put('sync_token', Crypt::encryptString('token'));
        $this->hold();

        Http::fake([
            '*/api/sync/push' => fn ($r) => $r['table'] === 'held_bill_records'
                ? Http::response(['message' => 'The selected table is invalid.', 'errors' => ['table' => ['The selected table is invalid.']]], 422)
                : Http::response(['ok' => true, 'rejected' => []]),
            '*/api/sync/changes*' => Http::response(['changes' => [], 'last_id' => 0, 'more' => false]),
            '*' => Http::response(['ok' => true]),
        ]);

        $this->assertSame('ok', app(SyncService::class)->run()['status']);
        $this->assertSame(0, (int) DB::table('sync_queue')->where('table_name', 'held_bill_records')->value('tries'));
        $this->assertSame(0, SyncService::problems()['count']);
    }
}
