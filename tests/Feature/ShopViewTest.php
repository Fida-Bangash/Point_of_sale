<?php

namespace Tests\Feature;

use App\Models\ActivityLog;
use App\Models\User;
use App\Services\SyncService;
use App\Support\Language;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** The Super Admin opens a client's shop: view only, straight from the server. */
class ShopViewTest extends TestCase
{
    use RefreshDatabase;

    private const SHOP = ['id' => 7, 'code' => 'ALI1', 'name' => 'Ali Store', 'is_active' => true, 'currency_symbol' => '€', 'last_sync_at' => '2027-01-01T10:00:00+00:00'];

    private const UUID = '11111111-1111-4111-8111-111111111111';

    protected function setUp(): void
    {
        parent::setUp();

        SyncService::put('sync_token', Crypt::encryptString('test-token'));
        Http::preventStrayRequests();
    }

    private function user(string $role): User
    {
        return User::factory()->create(['role' => $role]);
    }

    private function open(array $answer, string $path = ''): TestResponse
    {
        Http::fake(['*' => Http::response(['shop' => self::SHOP] + $answer)]);

        return $this->actingAs($this->user('super_admin'))->get('/shops/7/open'.$path);
    }

    private static function list(array $row, array $more = []): array
    {
        return $more + ['rows' => [$row], 'total' => 60, 'page' => 1, 'per' => 25];
    }

    private static function totals(): array
    {
        return ['count' => 3, 'total' => 900, 'returns' => 100, 'net' => 800, 'received' => 700, 'credit' => 200, 'profit' => 150];
    }

    public function test_only_the_super_admin_can_open_a_shop(): void
    {
        foreach (['admin', 'manager', 'cashier', 'stock'] as $role) {
            $this->actingAs($this->user($role))->get('/shops/7/open')->assertForbidden();
            $this->actingAs($this->user($role))->get('/shops/7/open/sale/'.self::UUID)->assertForbidden();
        }

        Http::assertNothingSent();
    }

    public function test_the_overview_shows_the_profile_and_the_figures_in_the_currency_of_the_shop(): void
    {
        $this->open([
            'profile' => ['shop_name' => 'Ali General Store', 'phone' => '0300-1', 'email' => null, 'address' => 'Lahore', 'created_at' => '2026-12-01T00:00:00+00:00'],
            'staff' => [['name' => 'Bilal', 'email' => 'b@example.com', 'role' => 'cashier', 'is_active' => false]],
            'pcs' => [['name' => 'KK-PC', 'code' => 'A', 'role' => 'office', 'is_active' => true, 'last_sync_at' => null]],
            'today' => self::totals(), 'month' => self::totals(),
            'days' => [['day' => '2027-01-01', 'total' => 0], ['day' => '2027-01-02', 'total' => 50]],
            'top' => [['name' => 'Tea', 'qty' => 4.5, 'amount' => 90]],
            'stock' => ['products' => 9, 'low' => 2, 'out' => 1], 'customers_owe' => 300, 'suppliers_owed' => 0,
            'open_days' => [['opened_at' => '2027-01-02 09:00:00', 'opening_cash' => 10, 'user' => 'Bilal']],
        ])->assertOk()->assertSee('You are looking at Ali Store')->assertSee('Ali General Store')->assertSee('€ 800.00')
            ->assertSee('Bilal')->assertSee('KK-PC')->assertSee('Tea')->assertSee('4.5')->assertSee('Leave this shop');

        Http::assertSent(fn ($r) => $r->method() === 'GET' && str_contains($r->url(), '/api/super/shops/7/view/overview') && $r->hasHeader('Authorization', 'Bearer test-token'));
    }

    /** @return array<string, array{string, array, list<string>}> */
    public static function lists(): array
    {
        return [
            'sales' => ['sales', self::list(['uuid' => self::UUID, 'invoice_no' => 'INV-A-1', 'customer_name' => null, 'total' => 120, 'paid' => 100, 'change_amount' => 0, 'credit_amount' => 20,
                'payment_method' => 'acc-1', 'payment_name' => 'Meezan', 'status' => 'completed', 'sold_at' => '2027-01-02 12:00:00', 'user' => 'Bilal'], ['totals' => self::totals()]), ['INV-A-1', 'Meezan', '€ 120.00', '€ 20.00', '/shops/7/open/sale/'.self::UUID]],
            'stock' => ['stock', self::list(['uuid' => self::UUID, 'name' => 'Sugar', 'sku' => null, 'barcode' => null, 'purchase_price' => 1, 'selling_price' => 2, 'alert_quantity' => 5, 'is_active' => true, 'quantity' => 2.5]), ['Sugar', '2.5', 'Low stock']],
            'customers' => ['customers', self::list(['uuid' => self::UUID, 'name' => 'Sana', 'phone' => null, 'city' => null, 'is_active' => true, 'balance' => -40], ['owed' => 0]), ['Sana', '€ 40.00', 'Paid in advance']],
            'suppliers' => ['suppliers', self::list(['uuid' => self::UUID, 'name' => 'Tapal', 'phone' => null, 'city' => null, 'is_active' => false, 'balance' => 40], ['owed' => 40]), ['Tapal', 'The shop owes suppliers']],
            'purchases' => ['purchases', self::list(['uuid' => self::UUID, 'purchase_no' => 'PUR-1', 'bill_no' => null, 'total' => 80, 'paid' => 80, 'purchased_at' => '2027-01-02 12:00:00', 'supplier' => null, 'is_void' => true, 'user' => null], ['totals' => ['count' => 0, 'total' => 0, 'paid' => 0]]), ['PUR-1', 'Cancelled or corrected']],
            'expenses' => ['expenses', self::list(['uuid' => self::UUID, 'category' => 'Rent', 'note' => null, 'amount' => 70, 'entry_date' => '2027-01-02 12:00:00', 'is_void' => false, 'user' => 'Bilal'], ['spent' => 70]), ['Rent', '€ 70.00']],
            'days' => ['days', self::list(['uuid' => self::UUID, 'opened_at' => '2027-01-02 09:00:00', 'closed_at' => '2027-01-02 21:00:00', 'status' => 'closed', 'opening_cash' => 10, 'cash_sales' => 0, 'expected_cash' => 100, 'counted_cash' => 90, 'difference' => -10, 'user' => 'Bilal']), ['€ 90.00', '€ -10.00', 'Short']],
            'activity' => ['activity', self::list(['uuid' => self::UUID, 'user_name' => 'Bilal', 'action' => 'updated', 'subject_type' => 'product', 'subject_label' => 'Tea', 'details' => '{"selling_price":["5","6"]}', 'device' => 'A', 'logged_at' => '2027-01-02 12:00:00']), ['Tea', 'Selling price', 'PC A']],
        ];
    }

    #[DataProvider('lists')]
    public function test_every_list_shows_its_rows_and_keeps_the_filters_on_the_next_page(string $section, array $answer, array $texts): void
    {
        $page = $this->open($answer, "/{$section}?q=te")->assertOk()->assertSee("/shops/7/open/{$section}?q=te&amp;", false)->assertSee('page=2');

        foreach ($texts as $text) {
            $page->assertSee($text);
        }

        Http::assertSent(fn ($r) => $r['q'] === 'te');
    }

    public function test_a_bill_opens_with_its_goods(): void
    {
        $this->open([
            'sale' => ['uuid' => self::UUID, 'invoice_no' => 'INV-A-1', 'customer_name' => 'Ali', 'subtotal' => 100, 'discount' => 0, 'tax_name' => null, 'tax_amount' => 0, 'total' => 100, 'paid' => 150,
                'change_amount' => 50, 'credit_amount' => 0, 'exchange_credit' => 0, 'payment_method' => 'cash', 'payment_name' => null, 'status' => 'completed', 'note' => null, 'sold_at' => '2027-01-02 12:00:00', 'user' => null],
            'items' => [['product_name' => 'Tea', 'barcode' => null, 'quantity' => 2, 'unit_price' => 50, 'discount' => 0, 'line_total' => 100]],
            'returns' => [['return_no' => 'RET-1', 'refund_total' => 50, 'reason' => 'Broken', 'returned_at' => '2027-01-02 13:00:00', 'user' => null]],
        ], '/sale/'.self::UUID)->assertOk()->assertSee('INV-A-1')->assertSee('Tea')->assertSee('€ 100.00')->assertSee('RET-1')->assertSee('Cash');
    }

    public function test_a_server_that_is_too_old_or_away_is_explained_on_the_shops_page(): void
    {
        $super = $this->user('super_admin');

        $answers = [
            'The server is not updated yet' => fn () => Http::response(['message' => 'The route api/super/shops/7/view/overview could not be found.'], 404),
            'No query results' => fn () => Http::response(['message' => 'No query results for model [App\\Models\\Shop] 7'], 404),
            'could not be read' => fn () => Http::response('<html>'),
            'An internet connection is required' => fn () => throw new ConnectionException,
        ];
        $answer = null;
        Http::fake(function () use (&$answer) {
            return $answer();
        });

        foreach ($answers as $text => $answer) {
            $this->actingAs($super)->get('/shops/7/open')->assertRedirect('/shops');
            $this->assertStringContainsString($text, json_encode(session('errors')));
        }
    }

    public function test_the_shops_page_has_the_button_and_the_owner_sees_the_visit_in_the_activity_log(): void
    {
        Http::fake(['*/api/super/shops' => Http::response(['shops' => [['id' => 7, 'code' => 'ALI1', 'name' => 'Ali Store', 'is_active' => true, 'accounts_count' => 2, 'admin' => null, 'last_sync_at' => now()->subHours(3)->toIso8601String()]]])]);
        $this->actingAs($this->user('super_admin'))->get('/shops')->assertOk()->assertSee(route('shops.view', 7))->assertSee('3 hours ago');

        ActivityLog::query()->forceCreate(['user_name' => 'Support (Super Admin)', 'action' => 'support_view', 'subject_type' => 'support access', 'subject_label' => 'Support looked at this shop (view only)', 'logged_at' => now()]);

        $admin = $this->user('admin');
        $this->actingAs($admin)->withCookie(Language::cookieOf($admin), 'de')->get('/activity-log?section=staff')->assertOk()->assertSee('Der Support hat dieses Geschäft angesehen');
    }
}
