<?php

namespace Tests\Feature;

use App\Jobs\RunSync;
use App\Models\Category;
use App\Models\Product;
use App\Models\User;
use App\Services\BackgroundSync;
use App\Services\SyncService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** In the desktop app a sync must never hold up the pages. */
class BackgroundSyncTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        app(SyncService::class)->saveSettings('http://sync.test', 'token');
        Http::fake([
            '*/api/sync/push'     => Http::response(['ok' => true, 'rejected' => []]),
            '*/api/sync/changes*' => Http::response(['changes' => [], 'last_id' => 0, 'more' => false]),
            '*'                   => Http::response(['ok' => true]),
        ]);
        $this->actingAs(tap(User::factory()->create(), fn (User $u) => $u->forceFill(['role' => 'admin'])->save()));
    }

    public function test_the_desktop_app_answers_at_once_and_syncs_in_the_worker(): void
    {
        config(['sync.background' => true]);
        Queue::fake();

        $run = $this->postJson(route('sync.run'))->assertOk()->assertJson(['status' => 'started'])->json('run');
        Http::assertNothingSent();
        Queue::assertPushed(RunSync::class, 1);
        $this->getJson(route('sync.status', ['run' => $run]))->assertOk()->assertExactJson(['result' => null]);

        // Asked again while it waits in line: the same run
        $this->postJson(route('sync.run'))->assertJson(['run' => $run]);
        Queue::assertPushed(RunSync::class, 1);

        // The run has begun: a newer change needs a new one
        BackgroundSync::started($run);
        $next = $this->postJson(route('sync.run'))->json('run');
        $this->assertNotSame($run, $next);
        Queue::assertPushed(RunSync::class, 2);

        (new RunSync($run))->handle(app(SyncService::class));
        $this->getJson(route('sync.status', ['run' => $run]))->assertJsonPath('result.status', 'ok');
        Http::assertSent(fn ($r) => str_ends_with($r->url(), '/api/sync/ping'));
        $this->postJson(route('sync.run'))->assertJson(['run' => $next]);   // the older run did not clear the newer one
    }

    public function test_without_a_worker_the_request_does_it(): void
    {
        $this->postJson(route('sync.run'))->assertOk()->assertJson(['status' => 'ok']);   // the website

        config(['sync.background' => true]);
        Queue::fake();
        $this->postJson(route('sync.run'))->assertJson(['status' => 'started']);
        $this->travel(2)->minutes();
        $this->postJson(route('sync.run'))->assertJson(['status' => 'ok']);
    }

    public function test_a_failing_sync_is_reported_and_frees_the_line(): void
    {
        config(['sync.background' => true]);
        Queue::fake();
        $run = $this->postJson(route('sync.run'))->json('run');

        $this->mock(SyncService::class)->shouldReceive('run')->andThrow(new \RuntimeException('Broken'));
        app()->call([new RunSync($run), 'handle']);

        $this->assertSame('error', BackgroundSync::result($run)['status']);
        $this->assertNull(Cache::get('sync-background'));
    }

    public function test_a_picture_goes_up_once_not_with_every_sale(): void
    {
        Storage::fake('public');
        Storage::disk('public')->put('products/a.jpg', 'A');
        Storage::disk('public')->put('products/b.jpg', 'B');
        $cola = Product::create([
            'name' => 'Cola', 'sku' => 'COLA', 'image' => 'products/a.jpg', 'purchase_price' => 1, 'selling_price' => 2, 'quantity' => 5,
            'category_id' => Category::create(['name' => 'Drinks', 'slug' => 'drinks', 'is_active' => true])->id,
            'unit_id' => (\App\Models\Unit::query()->first() ?? \App\Models\Unit::forceCreate(['name' => 'Piece', 'short_name' => 'pc', 'is_active' => true]))->id,
            'alert_quantity' => 1, 'is_active' => true,
        ]);
        $sync     = app(SyncService::class);
        $pictures = fn () => Http::recorded(fn ($r) => $r->method() === 'POST' && str_ends_with($r->url(), '/api/sync/image'))->count();

        $sync->run();
        $this->assertSame(1, $pictures());

        $cola->update(['quantity' => 4]);
        $this->assertSame('ok', $sync->run()['status']);
        $this->assertSame(1, $pictures());

        $cola->update(['image' => 'products/b.jpg']);
        $sync->run();
        $this->assertSame(2, $pictures());

        // "Upload the catalogue again" and a new link to the server start afresh
        SyncService::requeueCatalogue();
        $sync->run();
        $this->assertSame(3, $pictures());

        $sync->saveSettings('http://sync.test', 'another');
        $cola->update(['quantity' => 3]);
        $sync->run();
        $this->assertSame(4, $pictures());
    }

    public function test_a_picture_that_cannot_go_up_never_holds_back_the_data(): void
    {
        Storage::fake('public');
        Storage::disk('public')->put('products/a.jpg', 'A');
        $cola = Product::create([
            'name' => 'Cola', 'sku' => 'COLA', 'image' => 'products/a.jpg', 'purchase_price' => 1, 'selling_price' => 2, 'quantity' => 5,
            'category_id' => Category::create(['name' => 'Drinks', 'slug' => 'drinks', 'is_active' => true])->id,
            'unit_id' => (\App\Models\Unit::query()->first() ?? \App\Models\Unit::forceCreate(['name' => 'Piece', 'short_name' => 'pc', 'is_active' => true]))->id,
            'alert_quantity' => 1, 'is_active' => true,
        ]);
        $line = 'down';
        Http::swap(new \Illuminate\Http\Client\Factory());
        Http::fake(function ($r) use (&$line) {
            if (str_ends_with($r->url(), '/image')) {
                return match ($line) {
                    'down'    => Http::failedConnection(),
                    'refused' => Http::response(['message' => 'Too big'], 422),
                    default   => Http::response(['ok' => true]),
                };
            }

            return Http::response(str_contains($r->url(), '/changes') ? ['changes' => [], 'last_id' => 0, 'more' => false] : ['ok' => true, 'rejected' => []]);
        });
        $sync = app(SyncService::class);

        $result = $sync->run();
        $this->assertSame(['ok', 1], [$result['status'], $result['pictures']]);
        $this->assertDatabaseCount('sync_queue', 0);   // the product, and everything else, is on the server

        // The line is back: the picture goes, and its product is announced again for the other PCs
        $line = 'up';
        $this->assertSame(0, $sync->run()['pictures']);
        $this->assertDatabaseHas('sync_queue', ['uuid' => $cola->uuid]);
        $sync->run();
        $this->assertDatabaseCount('sync_queue', 0);

        // A picture the server refuses is not tried for ever
        $line = 'refused';
        Storage::disk('public')->put('products/b.jpg', 'B');
        $cola->update(['image' => 'products/b.jpg']);
        $this->assertSame(0, $sync->run()['pictures']);
    }

    public function test_a_broken_server_is_not_called_no_internet(): void
    {
        foreach ([[500, 'error'], [401, 'not_approved']] as [$code, $status]) {
            Http::swap(new \Illuminate\Http\Client\Factory());
            Http::fake(['*' => Http::response(['message' => 'x'], $code)]);
            $this->assertSame($status, app(SyncService::class)->run()['status']);
        }

        Http::swap(new \Illuminate\Http\Client\Factory());
        Http::fake(['*' => Http::failedConnection()]);
        $this->assertSame('offline', app(SyncService::class)->run()['status']);
    }
}
