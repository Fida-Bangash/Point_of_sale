<?php

namespace Tests\Feature;

use App\Models\ActivityLog;
use App\Models\Category;
use App\Models\Product;
use App\Models\Sale;
use App\Models\Unit;
use App\Models\User;
use App\Services\ReportService;
use App\Services\SaleService;
use App\Services\SyncService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use LogicException;
use Tests\TestCase;

/** Sales report, company report, the khata, the activity log and the better roles / users screens. */
class ReportsActivityTest extends TestCase
{
    use RefreshDatabase;

    private Product $cola;   // 100 each, costs 60
    private Product $rice;   // 200 each, costs 120

    protected function setUp(): void
    {
        parent::setUp();

        $cat  = Category::create(['name' => 'Grocery', 'slug' => 'grocery', 'is_active' => true]);
        $unit = Unit::query()->first() ?? Unit::forceCreate(['name' => 'Piece', 'short_name' => 'pc', 'is_active' => true]);

        $make = fn (string $name, float $price) => Product::create([
            'name' => $name, 'barcode' => strtoupper($name), 'category_id' => $cat->id, 'unit_id' => $unit->id,
            'purchase_price' => $price * 0.6, 'selling_price' => $price, 'quantity' => 50, 'alert_quantity' => 2, 'is_active' => true,
        ]);

        $this->cola = $make('Cola', 100);
        $this->rice = $make('Rice', 200);
    }

    private function user(string $role): User
    {
        $user = User::factory()->create();
        $user->forceFill(['role' => $role])->save();

        return $user;
    }

    private function sell(array $items, float $paid, string $method = 'cash'): Sale
    {
        return app(SaleService::class)->create(['items' => $items, 'paid' => $paid, 'payment_method' => $method], null);
    }

    // ------------------------------------------------------------------ reports

    public function test_sales_report_adds_up_bills_profit_and_best_sellers(): void
    {
        $this->sell([['product_id' => $this->cola->id, 'quantity' => 3]], 300);                                           // 300, cost 180
        $this->sell([['product_id' => $this->rice->id, 'quantity' => 2], ['product_id' => $this->cola->id, 'quantity' => 1]], 500); // 500, cost 300

        $today = now()->toDateString();
        $t = app(ReportService::class)->salesTotals(['from' => $today, 'to' => $today, 'user_id' => null, 'payment_method' => null]);

        $this->assertSame(2, $t['count']);
        $this->assertEquals(800, $t['total']);
        $this->assertEquals(480, $t['cost']);
        $this->assertEquals(320, $t['profit']);
        $this->assertEquals(400, $t['average']);
        $this->assertEquals(6, $t['qty']);

        $this->actingAs($this->user('manager'))->get('/sales-report')->assertOk()
            ->assertSeeText('Sales Report')->assertSeeText('Rice')->assertSeeText('Grocery')->assertSeeText('Day by day');

        $csv = $this->actingAs($this->user('manager'))->get('/sales-report.csv')->assertOk()->streamedContent();
        $this->assertStringContainsString(Sale::first()->invoice_no, $csv);
    }

    public function test_a_cashier_cannot_open_the_reports(): void
    {
        $cashier = $this->user('cashier');

        foreach (['/sales-report', '/company-report', '/ledger', '/sales-report.csv'] as $url) {
            $this->actingAs($cashier)->get($url)->assertForbidden();
        }
    }

    public function test_the_khata_counts_money_in_and_out_per_week_and_month(): void
    {
        $sale = $this->sell([['product_id' => $this->cola->id, 'quantity' => 2]], 200);
        $this->sell([['product_id' => $this->rice->id, 'quantity' => 1]], 200);

        // One cola comes back: 100 handed back in cash
        $this->actingAs($this->user('manager'))->post(route('sales.return.store', $sale), [
            'items' => [['sale_item_id' => $sale->items()->first()->id, 'quantity' => 1, 'restock' => 1]],
        ])->assertRedirect();

        $today = now()->toDateString();

        foreach (['day', 'week', 'month'] as $period) {
            $k = app(ReportService::class)->ledger($today, $today, $period);
            $this->assertCount(1, $k['rows'], $period);
            $this->assertEquals(400, $k['totals']['sales']);
            $this->assertEquals(400, $k['totals']['money_in']);
            $this->assertEquals(100, $k['totals']['refunds_paid']);
            $this->assertEquals(100, $k['totals']['money_out']);
            $this->assertEquals(300, $k['totals']['net']);
        }

        $this->actingAs($this->user('manager'))->get('/ledger?period=month')->assertOk()
            ->assertSeeText('Khata (Ledger)')->assertSeeText(now()->format('F Y'));
    }

    public function test_company_report_shows_the_whole_business(): void
    {
        $this->sell([['product_id' => $this->rice->id, 'quantity' => 2]], 400);

        $this->actingAs($this->user('manager'))->get('/company-report')->assertOk()
            ->assertSeeText('Company Report')->assertSeeText('Net profit')->assertSeeText('Customers owe you')
            ->assertSeeText('Stock value')->assertSeeText('Top 5 products')->assertSeeText('Rice');
    }

    // ------------------------------------------------------------------ activity log

    public function test_a_change_is_logged_with_who_and_old_and_new_values(): void
    {
        $manager = $this->user('manager');
        $this->actingAs($manager);

        $this->cola->update(['selling_price' => 110]);

        $log = ActivityLog::where('action', 'updated')->where('subject_type', 'product')->firstOrFail();
        $this->assertSame($manager->name, $log->user_name);
        $this->assertSame('Cola', $log->subject_label);
        $this->assertSame($this->cola->uuid, $log->subject_uuid);
        $this->assertEquals(['100.00', '110.00'], array_map('strval', $log->changeList()['selling_price']));

        // Stock moving on its own (a sale) is not a "change" here: it has its own history
        $before = ActivityLog::where('subject_type', 'product')->count();
        $this->cola->update(['quantity' => 40]);
        $this->assertSame($before, ActivityLog::where('subject_type', 'product')->count());
    }

    public function test_sales_and_logins_are_logged_and_the_log_cannot_be_changed(): void
    {
        $user = $this->user('cashier');
        event(new \Illuminate\Auth\Events\Login('web', $user, false));
        $this->actingAs($user);

        $sale = $this->sell([['product_id' => $this->cola->id, 'quantity' => 1]], 100);

        $this->assertDatabaseHas('activity_logs', ['action' => 'login', 'user_id' => $user->id]);
        $this->assertDatabaseHas('activity_logs', ['action' => 'created', 'subject_type' => 'sale', 'subject_label' => $sale->invoice_no]);

        $this->expectException(LogicException::class);
        ActivityLog::first()->update(['user_name' => 'someone else']);
    }

    public function test_passwords_never_reach_the_log(): void
    {
        $this->actingAs($this->user('admin'));
        $this->cola->forceFill(['name' => 'Cola 1.5L'])->save();

        $user = $this->user('cashier');
        $user->update(['password' => bcrypt('a-new-one'), 'name' => 'New name']);

        $this->assertStringNotContainsString('password', (string) ActivityLog::query()->pluck('details')->implode(' '));
    }

    public function test_only_who_may_see_the_activity_log_can_open_it(): void
    {
        $this->actingAs($this->user('admin'));
        $this->cola->update(['selling_price' => 120]);

        $this->actingAs($this->user('admin'))->get('/activity-log')->assertOk()
            ->assertSeeText('Activity Log')->assertSeeText('Cola')->assertSeeText('Selling price');
        $this->actingAs($this->user('manager'))->get('/activity-log')->assertForbidden();
        $this->actingAs($this->user('cashier'))->get('/activity-log')->assertForbidden();
    }

    public function test_the_activity_log_travels_with_sync(): void
    {
        $this->assertContains('activity_logs', array_keys(SyncService::MODELS));
        $this->assertNotContains('activity_logs', config('sync.office_only', []));

        $this->actingAs($this->user('admin'));
        $this->cola->update(['selling_price' => 130]);

        $this->assertDatabaseHas('sync_queue', ['table_name' => 'activity_logs']);
    }

    // ------------------------------------------------------------------ staff

    public function test_permission_changes_are_logged(): void
    {
        SyncService::put('sync_url', 'https://sync.test');
        SyncService::put('sync_token', Crypt::encryptString('test-token'));
        Http::fake(['sync.test/*' => Http::response(['ok' => true])]);

        $this->actingAs($this->user('super_admin'))->put('/roles-permissions', ['perm' => ['manager' => ['reports.view' => 1]]])
            ->assertSessionHasNoErrors();

        $log = ActivityLog::where('action', 'permissions')->firstOrFail();
        $this->assertArrayHasKey('Manager: ' . app(\App\Services\PermissionService::class)->labels()['pos.use'], $log->changeList());

        $this->actingAs($this->user('super_admin'))->get('/roles-permissions')->assertOk()
            ->assertSee('rp-search')->assertSeeText('Copy ticks')->assertSeeText(config('permissions.role_help.cashier'));
    }

    public function test_users_page_shows_last_login_and_a_link_to_their_activity(): void
    {
        $admin   = $this->user('admin');
        $cashier = $this->user('cashier');
        event(new \Illuminate\Auth\Events\Login('web', $cashier, false));

        $this->actingAs($admin)->get('/users')->assertOk()
            ->assertSeeText('Last seen')->assertSeeText('See activity')->assertSeeText('Never logged in here');

        $this->assertDatabaseHas('activity_logs', ['action' => 'login', 'user_id' => $cashier->id]);
    }
}
