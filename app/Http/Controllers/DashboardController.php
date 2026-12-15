<?php

namespace App\Http\Controllers;

use App\Models\Customer;
use App\Models\ShopSetting;
use App\Services\ProfitLossService;

class DashboardController extends Controller
{
    /** The figures at the top of the dashboard, for the current month. */
    public function __invoke(ProfitLossService $profitLoss)
    {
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
            ],
        ]);
    }
}
