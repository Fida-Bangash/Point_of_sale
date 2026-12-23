<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;

/**
 * Profit and loss for a period, from the shop's own records (all PCs that have synced):
 *
 *   Net sales     = invoice totals (after discount) - value of goods returned - tax collected
 *   Tax collected = tax on the bills - the tax share of what was refunded (it belongs to the government, not the shop)
 *   Cost of goods = purchase price of what was sold - purchase price of what came back onto the shelf
 *   Gross profit  = net sales - cost of goods
 *   Net profit    = gross profit - expenses (voided expenses left out, each counted on the day it was paid)
 *
 * An exchange is a return plus a new sale, so it is counted through those two.
 */
class ProfitLossService
{
    public function __construct(private readonly ExpenseService $expenses)
    {
    }

    /**
     * Only the sales side of a period, without the cost of goods and the expenses (the dashboard chart needs no more).
     *
     * @param string $from Y-m-d  @param string $to Y-m-d
     * @return array{sales: float, invoices: int, returns: float, tax: float, net_sales: float}
     */
    public function salesFigures(string $from, string $to): array
    {
        $start = $from . ' 00:00:00';
        $end   = $to . ' 23:59:59';

        $sold = DB::table('sales')->whereBetween('sold_at', [$start, $end])
            ->selectRaw('SUM(total) AS total, COUNT(*) AS invoices, SUM(tax_amount) AS tax')->first();

        $sales   = (float) $sold->total;
        $returns = (float) DB::table('sale_returns')->whereBetween('returned_at', [$start, $end])->sum('refund_total');

        // A refund gives back its share of the bill's tax: refund x (tax of that bill / total of that bill)
        $returnedTax = (float) DB::table('sale_returns')
            ->join('sales', 'sales.id', '=', 'sale_returns.sale_id')
            ->whereBetween('sale_returns.returned_at', [$start, $end])
            ->where('sales.total', '>', 0)
            ->sum(DB::raw('sale_returns.refund_total * sales.tax_amount / sales.total'));
        $tax = round((float) $sold->tax - $returnedTax, 2) + 0.0;

        return [
            'sales'     => $sales,
            'invoices'  => (int) $sold->invoices,
            'returns'   => $returns,
            'tax'       => $tax,
            'net_sales' => round($sales - $returns - $tax, 2) + 0.0,   // "+ 0.0": never show -0.00
        ];
    }

    /** @param string $from Y-m-d  @param string $to Y-m-d */
    public function forPeriod(string $from, string $to): array
    {
        $start = $from . ' 00:00:00';
        $end   = $to . ' 23:59:59';

        ['sales' => $sales, 'invoices' => $invoices, 'returns' => $returns, 'tax' => $tax, 'net_sales' => $netSales] = $this->salesFigures($from, $to);

        $soldCost = (float) DB::table('sale_items')
            ->join('sales', 'sales.id', '=', 'sale_items.sale_id')
            ->whereBetween('sales.sold_at', [$start, $end])
            ->sum(DB::raw('sale_items.quantity * sale_items.purchase_price'));

        $returnedCost = (float) DB::table('sale_return_items')
            ->join('sale_returns', 'sale_returns.id', '=', 'sale_return_items.sale_return_id')
            ->whereBetween('sale_returns.returned_at', [$start, $end])
            ->where('sale_return_items.restocked', true)
            ->sum(DB::raw('sale_return_items.quantity * sale_return_items.purchase_price'));

        $filters  = ['from' => $from, 'to' => $to];
        $cost     = round($soldCost - $returnedCost, 2) + 0.0;
        $gross    = round($netSales - $cost, 2) + 0.0;
        $expenses = $this->expenses->total($filters);

        return [
            'from'          => $from,
            'to'            => $to,
            'invoices'      => $invoices,
            'sales'         => round($sales, 2),
            'returns'       => round($returns, 2),
            'tax'           => $tax,
            'net_sales'     => $netSales,
            'cost_of_goods' => $cost,
            'gross_profit'  => $gross,
            'expenses'      => $expenses,
            'by_category'   => $this->expenses->byCategory($filters),
            'net_profit'    => round($gross - $expenses, 2) + 0.0,
            'margin'        => $netSales != 0.0 ? round(($gross - $expenses) / $netSales * 100, 1) : null,
        ];
    }
}
