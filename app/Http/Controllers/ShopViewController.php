<?php

namespace App\Http\Controllers;

use App\Models\ShopSetting;
use App\Services\ServerAccounts;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Validation\Rule;
use RuntimeException;

/**
 * Super Admin only (route middleware can:shops.manage): opens a client's shop without its password, to look and not
 * to change anything. The server sends what the shop's PCs uploaded and writes the visit into the shop's activity log.
 */
class ShopViewController extends Controller
{
    /** key => [name, icon] */
    public const SECTIONS = [
        'overview' => ['Overview', 'grid'],
        'sales' => ['Sales', 'shopping-cart'],
        'stock' => ['Stock', 'box'],
        'customers' => ['Customers', 'users'],
        'suppliers' => ['Suppliers', 'truck'],
        'purchases' => ['Purchases', 'shopping-bag'],
        'expenses' => ['Expenses', 'file-text'],
        'days' => ['Cash days', 'inbox'],
        'activity' => ['Activity Log', 'activity'],
    ];

    /** Sections with a from and a to date. */
    private const DATED = ['sales', 'purchases', 'expenses', 'days', 'activity'];

    public function __construct(private readonly ServerAccounts $server) {}

    public function show(Request $request, int $shop, string $section = 'overview')
    {
        $filters = $request->validate([
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
            'q' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', Rule::in(['low', 'out'])],
            'page' => ['nullable', 'integer', 'min:1', 'max:100000'],
        ]);

        if (in_array($section, self::DATED, true)) {
            $filters['from'] ??= ($section === 'activity' ? now()->subDays(6) : now()->startOfMonth())->toDateString();
            $filters['to'] ??= max(now()->toDateString(), $filters['from']);
        }

        return $this->page($section, $shop, $filters, fn () => $this->server->shopView($shop, $section, $filters));
    }

    public function sale(int $shop, string $uuid)
    {
        return $this->page('sale', $shop, [], fn () => $this->server->shopSale($shop, $uuid));
    }

    private function page(string $section, int $shopId, array $filters, callable $load)
    {
        try {
            $data = $load();
        } catch (RuntimeException $e) {
            return redirect()->route('shops')->withErrors(['shop' => $e->getMessage()]);
        }

        $rows = null;

        if (isset($data['per'])) {
            $rows = (new LengthAwarePaginator($data['rows'], $data['total'], $data['per'], $data['page'], ['path' => url()->current()]))
                ->withQueryString();
        }

        return view('pages.shop-view', [
            'section' => $section,
            'client' => $data['shop'],
            'data' => $data,
            'rows' => $rows,
            'filters' => $filters,
            'dated' => in_array($section, self::DATED, true),
            // Only for money(): amounts are in the currency of that shop
            'currency' => new ShopSetting(['currency_symbol' => $data['shop']['currency_symbol']]),
        ]);
    }
}
