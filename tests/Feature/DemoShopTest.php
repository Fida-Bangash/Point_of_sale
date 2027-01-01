<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\User;
use App\Services\AccountService;
use App\Services\CashSessionService;
use App\Services\SyncService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** Demo data of the Super Admin PC goes to a shop for testing, kept apart from the shop's own records. */
class DemoShopTest extends TestCase
{
    use RefreshDatabase;

    /** @var array<string, list<array<string, mixed>>> */
    private array $sent = [];

    protected function setUp(): void
    {
        parent::setUp();

        SyncService::put('sync_url', 'https://server.test');
        SyncService::put('sync_token', Crypt::encryptString('test-token'));
        Http::preventStrayRequests();
        Http::fake([
            '*/api/super/shops' => Http::response(['shops' => [['id' => 7, 'code' => 'ALI1', 'name' => 'Ali Store']]]),
            '*/api/super/shops/7/demo' => function (Request $request) {
                if ($request->method() === 'DELETE') {
                    return Http::response(['removed' => 3, 'more' => false]);
                }

                $this->sent[$request['table']] = [...$this->sent[$request['table']] ?? [], ...$request['upserts']];

                return Http::response(['ok' => true, 'rejected' => []]);
            },
        ]);
    }

    public function test_an_unknown_shop_gets_nothing(): void
    {
        $this->artisan('demo:shop', ['code' => 'NOPE', '--yes' => true])->assertFailed();
        $this->artisan('demo:shop', ['code' => 'ALI1'])->expectsConfirmation('Send the demo data of this PC to "Ali Store" (ALI1)?', 'no')->assertFailed();

        $this->assertSame([], $this->sent);
    }

    public function test_the_records_are_marked_as_demo_and_no_day_stays_open(): void
    {
        $user = User::factory()->create(['role' => 'super_admin', 'uuid' => '11111111-1111-4111-8111-111111111111']);
        Category::create(['name' => 'Tea', 'slug' => 'tea', 'is_active' => true]);
        app(AccountService::class)->ensureDefaults();
        app(CashSessionService::class)->open(500, $user->id);

        $this->artisan('demo:shop', ['code' => 'ALI1', '--yes' => true])->assertSuccessful();

        $this->assertSame(['Tea (demo)', 'tea-demo'], [$this->sent['categories'][0]['name'], $this->sent['categories'][0]['slug']]);
        $this->assertSame(['closed', 500.0], [$this->sent['cash_sessions'][0]['status'], $this->sent['cash_sessions'][0]['counted_cash']]);
        $this->assertArrayNotHasKey('users', $this->sent);
        $this->assertArrayNotHasKey('shop_settings', $this->sent);
    }

    public function test_remove_asks_the_server_to_take_it_out(): void
    {
        $this->artisan('demo:shop', ['code' => 'ALI1', '--remove' => true, '--yes' => true])->expectsOutputToContain('Removed: 3')->assertSuccessful();

        $this->assertSame([], $this->sent);
    }
}
