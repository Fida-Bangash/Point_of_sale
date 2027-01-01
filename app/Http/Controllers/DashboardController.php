<?php

namespace App\Http\Controllers;

use App\Models\Customer;
use App\Models\Purchase;
use App\Models\Sale;
use App\Models\ShopSetting;
use App\Models\Supplier;
use App\Services\ProfitLossService;
use App\Services\PurchaseReportService;
use App\Services\StockAgeService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class DashboardController extends Controller
{
    /** The figures at the top of the dashboard, for the current month. */
    public function __invoke(ProfitLossService $profitLoss, PurchaseReportService $purchases)
    {
        $reports = (bool) request()->user()?->can('reports.view');

        // Money figures are for people who may see reports; everyone else gets zeros (the widgets are hidden).
        $pl = request()->user()?->can('reports.view')
            ? $profitLoss->forPeriod(now()->startOfMonth()->toDateString(), now()->toDateString())
            : ['net_sales' => 0, 'gross_profit' => 0, 'expenses' => 0, 'net_profit' => 0,
                'invoices' => Sale::query()->whereBetween('sold_at', [now()->startOfMonth(), now()])->count()];

        return view('pages.index', [
            'shop' => ShopSetting::current(),
            'stats' => [
                'net_sales' => $pl['net_sales'],
                'gross_profit' => $pl['gross_profit'],
                'expenses' => $pl['expenses'],
                'net_profit' => $pl['net_profit'],
                'invoices' => $pl['invoices'],
                'customers' => Customer::query()->count(),
                'suppliers' => Supplier::query()->count(),
                'purchases' => Purchase::query()->valid()->whereBetween('purchased_at', [now()->startOfMonth(), now()])->count(),
                'purchased' => $reports ? $purchases->totals(now()->startOfMonth()->toDateString(), now()->toDateString())['net'] : 0,
                'owed' => $reports ? $purchases->totalOwed() : 0,
            ],
            'chart' => $reports ? $this->chart($profitLoss, $purchases) : null,
            'showMoney' => $reports,
            'topProducts' => DB::table('sale_items')->join('sales', 'sales.id', '=', 'sale_items.sale_id')
                ->whereBetween('sales.sold_at', [now()->startOfMonth(), now()])
                ->selectRaw('sale_items.product_name AS name, SUM(sale_items.quantity) AS qty, SUM(sale_items.line_total - sale_items.discount) AS value')
                ->groupBy('sale_items.product_name')->orderByDesc('qty')->limit(6)->get(),
            'expiryLots' => request()->user()?->can('inventory.view')
                ? app(StockAgeService::class)->expiryLots(30)->take(6)
                : null,
            'lowStock' => request()->user()?->can('inventory.view')
                ? StockController::lowStockQuery()->selectRaw('COUNT(*) as n, SUM(CASE WHEN quantity <= 0 THEN 1 ELSE 0 END) as out_of_stock')->first()
                : null,
        ]);
    }

    /** Net sales and net purchases for each of the last 12 months, for the "Purchase & Sales" chart. */
    private function chart(ProfitLossService $profitLoss, PurchaseReportService $purchases): array
    {
        $bought = $purchases->monthly(12);
        $out = ['labels' => [], 'sales' => [], 'purchases' => []];

        foreach ($bought as $ym => $net) {
            $month = Carbon::createFromFormat('Y-m-d', $ym.'-01');
            $end = $month->isSameMonth(now()) ? now() : $month->copy()->endOfMonth();

            $out['labels'][] = $month->translatedFormat('M y');
            $out['sales'][] = round((float) $profitLoss->salesFigures($month->toDateString(), $end->toDateString())['net_sales'], 2);
            $out['purchases'][] = $net;
        }

        return $out;
    }
}
