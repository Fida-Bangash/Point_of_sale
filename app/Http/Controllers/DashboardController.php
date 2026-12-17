<?php

namespace App\Http\Controllers;

use App\Models\Customer;
use App\Models\ShopSetting;
use App\Models\Supplier;
use App\Models\Purchase;
use App\Services\ProfitLossService;
use App\Services\PurchaseReportService;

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
               'invoices' => \App\Models\Sale::query()->whereBetween('sold_at', [now()->startOfMonth(), now()])->count()];

        return view('pages.index', [
            'shop'  => ShopSetting::current(),
            'stats' => [
                'net_sales'    => $pl['net_sales'],
                'gross_profit' => $pl['gross_profit'],
                'expenses'     => $pl['expenses'],
                'net_profit'   => $pl['net_profit'],
                'invoices'     => $pl['invoices'],
                'customers'    => Customer::query()->count(),
                'suppliers'    => Supplier::query()->count(),
                'purchases'    => Purchase::query()->whereBetween('purchased_at', [now()->startOfMonth(), now()])->count(),
                'purchased'    => $reports ? $purchases->totals(now()->startOfMonth()->toDateString(), now()->toDateString())['net'] : 0,
                'owed'         => $reports ? $purchases->totalOwed() : 0,
            ],
            'chart' => $reports ? $this->chart($profitLoss, $purchases) : null,
        ]);
    }

    /** Net sales and net purchases for each of the last 12 months, for the "Purchase & Sales" chart. */
    private function chart(ProfitLossService $profitLoss, PurchaseReportService $purchases): array
    {
        $bought = $purchases->monthly(12);
        $out = ['labels' => [], 'sales' => [], 'purchases' => []];

        foreach ($bought as $ym => $net) {
            $month = \Illuminate\Support\Carbon::createFromFormat('Y-m-d', $ym . '-01');
            $end   = $month->isSameMonth(now()) ? now() : $month->copy()->endOfMonth();

            $out['labels'][]    = $month->format('M y');
            $out['sales'][]     = round((float) $profitLoss->forPeriod($month->toDateString(), $end->toDateString())['net_sales'], 2);
            $out['purchases'][] = $net;
        }

        return $out;
    }
}
