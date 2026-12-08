<?php

namespace Tests\Feature;

use App\Models\Brand;
use App\Models\Category;
use App\Models\Product;
use App\Models\Unit;
use App\Services\SyncService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** A product that cannot be saved yet must wait, heal itself and be visible - never vanish silently. */
class SyncPullRecoveryTest extends TestCase
{
    use RefreshDatabase;

    private function now(): string
    {
        return now()->toDateTimeString();
    }

    private function categoryRow(string $uuid, string $name = 'Drinks', string $slug = 'drinks'): array
    {
        return ['uuid' => $uuid, 'name' => $name, 'slug' => $slug, 'is_active' => true,
                'created_at' => $this->now(), 'updated_at' => $this->now()];
    }

    private function productRow(string $uuid, string $categoryUuid, string $unitUuid, ?string $brandUuid = null): array
    {
        return [
            'uuid' => $uuid, 'name' => 'Cola', 'sku' => 'SKU-000002', 'barcode' => null,
            'category_uuid' => $categoryUuid, 'brand_uuid' => $brandUuid, 'unit_uuid' => $unitUuid,
            'purchase_price' => 50, 'selling_price' => 80, 'alert_quantity' => 5,
            'description' => null, 'image' => null, 'is_active' => true,
            'created_at' => $this->now(), 'updated_at' => $this->now(),
        ];
    }

    private function change(string $table, array $row, int $id): array
    {
        return ['id' => $id, 'table' => $table, 'uuid' => $row['uuid'], 'action' => 'upsert', 'row' => $row];
    }

    public function test_product_waits_for_its_category_and_is_saved_when_it_arrives(): void
    {
        $unit    = Unit::query()->first() ?? Unit::forceCreate(['name' => 'Piece', 'short_name' => 'pc', 'is_active' => true]);
        $catUuid = (string) Str::uuid();
        $prodUuid = (string) Str::uuid();
        $sync    = app(SyncService::class);

        // The product arrives first: its category is not here yet.
        $this->assertFalse($sync->applyChange($this->change('products', $this->productRow($prodUuid, $catUuid, $unit->uuid), 1)));
        $this->assertDatabaseMissing('products', ['uuid' => $prodUuid]);
        $this->assertSame(1, DB::table('sync_deferred')->count());
        $this->assertStringContainsString('Waiting for Category', (string) DB::table('sync_deferred')->value('last_error'));

        // The category arrives, then the waiting product is retried.
        $this->assertTrue($sync->applyChange($this->change('categories', $this->categoryRow($catUuid), 2)));

        $images = [];
        $method = new \ReflectionMethod($sync, 'retryDeferred');
        $method->setAccessible(true);
        $this->assertSame(1, $method->invokeArgs($sync, [&$images]));

        $this->assertDatabaseHas('products', ['uuid' => $prodUuid, 'name' => 'Cola']);
        $this->assertSame(0, DB::table('sync_deferred')->count());
    }

    public function test_product_waits_for_its_brand_instead_of_losing_it(): void
    {
        $unit     = Unit::query()->first() ?? Unit::forceCreate(['name' => 'Piece', 'short_name' => 'pc', 'is_active' => true]);
        $category = Category::forceCreate(['name' => 'Drinks', 'slug' => 'drinks', 'is_active' => true]);
        $brandUuid = (string) Str::uuid();
        $prodUuid  = (string) Str::uuid();

        $this->assertFalse(app(SyncService::class)->applyChange(
            $this->change('products', $this->productRow($prodUuid, $category->uuid, $unit->uuid, $brandUuid), 1)
        ));

        $this->assertDatabaseMissing('products', ['uuid' => $prodUuid]);
    }

    public function test_category_with_the_same_name_on_another_pc_is_merged_not_rejected(): void
    {
        $local = Category::forceCreate(['name' => 'Drinks', 'slug' => 'drinks', 'is_active' => true]);
        $serverUuid = (string) Str::uuid();

        $this->assertTrue(app(SyncService::class)->applyChange($this->change('categories', $this->categoryRow($serverUuid), 1)));

        $this->assertSame(1, Category::count());
        $this->assertSame($serverUuid, $local->fresh()->uuid);
    }

    public function test_brand_with_the_same_slug_on_another_pc_is_merged_not_rejected(): void
    {
        $local = Brand::forceCreate(['name' => 'Pepsi', 'slug' => 'pepsi', 'is_active' => true]);
        $serverUuid = (string) Str::uuid();

        $row = ['uuid' => $serverUuid, 'name' => 'Pepsi', 'slug' => 'pepsi', 'is_active' => true,
                'created_at' => $this->now(), 'updated_at' => $this->now()];

        $this->assertTrue(app(SyncService::class)->applyChange($this->change('brands', $row, 1)));
        $this->assertSame(1, Brand::count());
        $this->assertSame($serverUuid, $local->fresh()->uuid);
    }

    public function test_a_stuck_record_is_retried_again_later_instead_of_being_abandoned(): void
    {
        $sync = app(SyncService::class);
        $images = [];
        $method = new \ReflectionMethod($sync, 'retryDeferred');
        $method->setAccessible(true);

        $unit    = Unit::query()->first() ?? Unit::forceCreate(['name' => 'Piece', 'short_name' => 'pc', 'is_active' => true]);
        $catUuid = (string) Str::uuid();
        $prodUuid = (string) Str::uuid();

        $sync->applyChange($this->change('products', $this->productRow($prodUuid, $catUuid, $unit->uuid), 1));

        // Marked stuck, and recently tried: left alone for now ...
        DB::table('sync_deferred')->update(['tries' => SyncService::DEFER_LIMIT, 'updated_at' => now()]);
        $sync->applyChange($this->change('categories', $this->categoryRow($catUuid), 2));
        $this->assertSame(0, $method->invokeArgs($sync, [&$images]));
        $this->assertSame(1, SyncService::problems()['download']);

        // ... but after the retry interval it is tried again and heals.
        DB::table('sync_deferred')->update(['updated_at' => now()->subMinutes(SyncService::STUCK_RETRY_MINUTES + 1)]);
        $this->assertSame(1, $method->invokeArgs($sync, [&$images]));
        $this->assertDatabaseHas('products', ['uuid' => $prodUuid]);
    }

    public function test_reset_stuck_gives_every_waiting_record_a_fresh_start(): void
    {
        DB::table('sync_deferred')->insert([
            'table_name' => 'products', 'uuid' => (string) Str::uuid(), 'payload' => '{}', 'tries' => 40,
            'last_error' => 'x', 'created_at' => now(), 'updated_at' => now(),
        ]);

        SyncService::resetStuck();

        $this->assertSame(0, DB::table('sync_deferred')->where('tries', '>=', SyncService::DEFER_LIMIT)->count());
    }
}
