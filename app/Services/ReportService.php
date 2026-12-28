<?php

namespace App\Services;

use App\Http\Controllers\StockController;
use App\Models\Product;
use App\Models\Sale;
use App\Models\SupplierLedger;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Sales report, the weekly / monthly ledger and the company report.
 *
 * Money rules used everywhere here (the same as Profit & Loss):
 *  - a sale counts on the day it was sold, a return on the day it came back;
 *  - "sales" are bill totals after discount; tax collected is shown apart because it is not the shop's income;
 *  - "money in" is money really received (cash, card, wallet, bank) and "money out" is money really paid.
 */
class ReportService
{
    public function __construct(
        private readonly ProfitLossService $profitLoss,
        private readonly ExpenseService $expenses,
    ) {
    }

    /** @return array{0: Carbon, 1: Carbon} */
    private function range(string $from, string $to): array
    {
        return [Carbon::parse($from)->startOfDay(), Carbon::parse($to)->endOfDay()];
    }

    private function m(mixed $v): float
    {
        return round((float) $v, 2) + 0.0;   // "+ 0.0": never -0.00
    }

    // ------------------------------------------------------------------ sales report

    /** @param array{from:string, to:string, user_id:?int, payment_method:?string} $f */
    private function sales(array $f): Builder
    {
        [$start, $end] = $this->range($f['from'], $f['to']);

        return Sale::query()->whereBetween('sold_at', [$start, $end])
            ->when($f['user_id'] ?? null, fn ($q, $id) => $q->where('user_id', $id))
            ->when($f['payment_method'] ?? null, fn ($q, $m) => $q->where('payment_method', $m));
    }

    /** Sale items of the filtered sales, joined to their sale. */
    private function items(array $f): \Illuminate\Database\Query\Builder
    {
        $ids = $this->sales($f)->select('id');

        return DB::table('sale_items')->whereIn('sale_items.sale_id', $ids);
    }

    public function salesTotals(array $f): array
    {
        $s = $this->sales($f)->toBase()->selectRaw('COUNT(*) AS n, COALESCE(SUM(subtotal),0) AS subtotal, COALESCE(SUM(discount),0) AS discount,
                COALESCE(SUM(tax_amount),0) AS tax, COALESCE(SUM(total),0) AS total, COALESCE(SUM(paid - change_amount),0) AS received,
                COALESCE(SUM(credit_amount),0) AS credit, COALESCE(SUM(exchange_credit),0) AS exchange')->first();

        [$start, $end] = $this->range($f['from'], $f['to']);
        $returns = DB::table('sale_returns')->whereBetween('returned_at', [$start, $end])
            ->when($f['user_id'] ?? null, fn ($q, $id) => $q->where('user_id', $id))
            ->selectRaw('COUNT(*) AS n, COALESCE(SUM(refund_total),0) AS total')->first();

        $cost = (float) $this->items($f)->sum(DB::raw('quantity * purchase_price'));
        $qty  = (float) $this->items($f)->sum('quantity');

        // Profit on these bills: what the goods were sold for (without tax) minus what they cost
        $profit = (float) $s->total - (float) $s->tax - $cost;

        return [
            'count'    => (int) $s->n,
            'subtotal' => $this->m($s->subtotal),
            'discount' => $this->m($s->discount),
            'tax'      => $this->m($s->tax),
            'total'    => $this->m($s->total),
            'received' => $this->m($s->received),
            'credit'   => $this->m($s->credit),
            'exchange' => $this->m($s->exchange),
            'returns'  => $this->m($returns->total),
            'returns_count' => (int) $returns->n,
            'net'      => $this->m((float) $s->total - (float) $returns->total),
            'qty'      => round($qty, 3),
            'cost'     => $this->m($cost),
            'profit'   => $this->m($profit),
            'margin'   => (float) $s->total - (float) $s->tax > 0 ? round($profit / ((float) $s->total - (float) $s->tax) * 100, 1) : null,
            'average'  => (int) $s->n > 0 ? $this->m((float) $s->total / (int) $s->n) : 0.0,
        ];
    }

    /** @return Collection<int, object{day:string, count:int, total:float, profit:float}> */
    public function salesByDay(array $f): Collection
    {
        $sales = $this->sales($f)->toBase()
            ->selectRaw('substr(sold_at, 1, 10) AS day, COUNT(*) AS n, SUM(total) AS total, SUM(tax_amount) AS tax')
            ->groupBy('day')->orderBy('day')->get()->keyBy('day');

        $cost = $this->items($f)->join('sales', 'sales.id', '=', 'sale_items.sale_id')
            ->selectRaw('substr(sales.sold_at, 1, 10) AS day, SUM(sale_items.quantity * sale_items.purchase_price) AS cost')
            ->groupBy('day')->pluck('cost', 'day');

        return $sales->map(fn ($r) => (object) [
            'day'    => $r->day,
            'count'  => (int) $r->n,
            'total'  => $this->m($r->total),
            'profit' => $this->m((float) $r->total - (float) $r->tax - (float) ($cost[$r->day] ?? 0)),
        ])->values();
    }

    /** Best sellers. @return Collection<int, object> */
    public function salesByProduct(array $f, int $limit = 50): Collection
    {
        return $this->items($f)
            ->selectRaw('product_id, MAX(product_name) AS name, SUM(quantity) AS qty, SUM(line_total - discount) AS amount,
                SUM(line_total - discount - quantity * purchase_price) AS profit')
            ->groupBy('product_id')->orderByDesc('amount')->limit($limit)->get()
            ->map(fn ($r) => (object) [
                'product_id' => $r->product_id, 'name' => $r->name, 'qty' => round((float) $r->qty, 3),
                'amount' => $this->m($r->amount), 'profit' => $this->m($r->profit),
            ]);
    }

    /** Sales of each category, with its sub categories. @return Collection<int, object> */
    public function salesByCategory(array $f): Collection
    {
        return $this->items($f)
            ->leftJoin('products', 'products.id', '=', 'sale_items.product_id')
            ->leftJoin('categories', 'categories.id', '=', 'products.category_id')
            ->leftJoin('subcategories', 'subcategories.id', '=', 'products.subcategory_id')
            ->selectRaw("COALESCE(categories.name, 'No category') AS cat_name, subcategories.name AS sub_name, SUM(sale_items.quantity) AS qty,
                SUM(sale_items.line_total - sale_items.discount) AS amount")
            ->groupBy('cat_name', 'sub_name')->orderByDesc('amount')->get()
            ->groupBy('cat_name')
            ->map(fn (Collection $g, $name) => (object) [
                'name' => (string) $name, 'qty' => round((float) $g->sum('qty'), 3), 'amount' => $this->m($g->sum('amount')),
                // Only when the category sold something from a sub category; the rest is "Other"
                'subs' => $g->whereNotNull('sub_name')->isEmpty() ? collect() : $g->map(fn ($r) => (object) [
                    'name' => $r->sub_name ?? 'Other', 'qty' => round((float) $r->qty, 3), 'amount' => $this->m($r->amount),
                ])->values(),
            ])
            ->sortByDesc('amount')->values();
    }

    public function salesByCashier(array $f): Collection
    {
        return $this->sales($f)->toBase()
            ->leftJoin('users', 'users.id', '=', 'sales.user_id')
            ->selectRaw("COALESCE(users.name, 'Unknown') AS cashier, COUNT(*) AS n, SUM(sales.total) AS total")
            ->groupBy('cashier')->orderByDesc('total')->get()
            ->map(fn ($r) => (object) ['name' => $r->cashier, 'count' => (int) $r->n, 'total' => $this->m($r->total)]);
    }

    public function salesByMethod(array $f): Collection
    {
        $labels = Sale::checkoutMethods();

        return $this->sales($f)->toBase()
            ->selectRaw('payment_method, COUNT(*) AS n, SUM(total) AS total')
            ->groupBy('payment_method')->orderByDesc('total')->get()
            ->map(fn ($r) => (object) [
                'method' => $r->payment_method, 'label' => $labels[$r->payment_method] ?? ucfirst((string) $r->payment_method),
                'count' => (int) $r->n, 'total' => $this->m($r->total),
            ]);
    }

    // ------------------------------------------------------------------ ledger

    public const PERIODS = ['day' => 'Daily', 'week' => 'Weekly', 'month' => 'Monthly'];

    /**
     * The ledger of the whole business, one row per day, week or month.
     *
     * Money in  = money received for sales + customer payments + supplier refunds
     * Money out = cash refunds to customers + supplier payments + expenses
     *
     * @return array{rows: Collection<int, array<string, mixed>>, totals: array<string, float>}
     */
    public function ledger(string $from, string $to, string $period): array
    {
        [$start, $end] = $this->range($from, $to);
        $day = fn (string $col) => "substr({$col}, 1, 10)";

        $daily = [];
        $add = function (iterable $rows, string $key) use (&$daily) {
            foreach ($rows as $d => $v) {
                $daily[$d][$key] = ($daily[$d][$key] ?? 0) + (float) $v;
            }
        };

        $sales = DB::table('sales')->whereBetween('sold_at', [$start, $end])
            ->selectRaw($day('sold_at') . ' AS d, SUM(total) AS total, SUM(paid - change_amount) AS received, SUM(credit_amount) AS credit, SUM(tax_amount) AS tax')
            ->groupBy('d')->get()->keyBy('d');
        $add($sales->map->total, 'sales');
        $add($sales->map->received, 'sales_received');
        $add($sales->map->credit, 'credit_given');

        // Returns: the whole value, and the part really handed back as money
        $returns = DB::table('sale_returns')->whereBetween('returned_at', [$start, $end])
            ->selectRaw($day('returned_at') . ' AS d, SUM(refund_total) AS total,
                SUM(refund_total - ledger_amount - exchange_amount) AS cash')
            ->groupBy('d')->get()->keyBy('d');
        $add($returns->map->total, 'returns');
        $add($returns->map->cash, 'refunds_paid');

        $payments = DB::table('customer_ledger')->where('type', 'payment')->whereBetween('created_at', [$start, $end])
            ->selectRaw($day('created_at') . ' AS d, SUM(ABS(amount)) AS v')->groupBy('d')->pluck('v', 'd');
        $reversed = DB::table('customer_ledger as r')->where('r.type', 'reversal')
            ->join('customer_ledger as o', 'o.id', '=', 'r.reversal_of_id')->where('o.type', 'payment')
            ->whereBetween('r.created_at', [$start, $end])
            ->selectRaw($day('r.created_at') . ' AS d, SUM(ABS(r.amount)) AS v')->groupBy('d')->pluck('v', 'd');
        $add($payments, 'collected');
        $add($reversed->map(fn ($v) => -$v), 'collected');

        $purchases = DB::table('purchases')->whereBetween('purchased_at', [$start, $end])
            ->selectRaw($day('purchased_at') . ' AS d, SUM(total) AS v')->groupBy('d')->pluck('v', 'd');
        $add($purchases, 'purchases');

        $supplier = DB::table('supplier_ledger')->whereBetween('entry_date', [$start, $end])
            ->whereIn('type', [SupplierLedger::TYPE_PAYMENT, SupplierLedger::TYPE_REFUND])
            ->selectRaw($day('entry_date') . ' AS d, type, SUM(ABS(amount)) AS v')->groupBy('d', 'type')->get();
        $add($supplier->where('type', SupplierLedger::TYPE_PAYMENT)->pluck('v', 'd'), 'supplier_paid');
        $add($supplier->where('type', SupplierLedger::TYPE_REFUND)->pluck('v', 'd'), 'supplier_refunds');

        $expenses = $this->expenses->counted(['from' => $from, 'to' => $to])->toBase()
            ->selectRaw($day('entry_date') . ' AS d, -SUM(amount) AS v')->groupBy('d')->pluck('v', 'd');
        $add($expenses, 'expenses');

        // Put each day into its week / month
        $buckets = [];
        foreach ($daily as $d => $v) {
            $date = Carbon::parse($d);
            [$key, $first, $last, $label] = match ($period) {
                'week'  => [$date->copy()->startOfWeek()->toDateString(), $date->copy()->startOfWeek(), $date->copy()->endOfWeek(),
                    $date->copy()->startOfWeek()->format('d M') . ' – ' . $date->copy()->endOfWeek()->format('d M Y')],
                'month' => [$date->format('Y-m'), $date->copy()->startOfMonth(), $date->copy()->endOfMonth(), $date->format('F Y')],
                default => [$d, $date, $date, $date->format('D d M Y')],
            };

            $buckets[$key]['label'] = $label;
            $buckets[$key]['from']  = max($first->toDateString(), $from);
            $buckets[$key]['to']    = min($last->toDateString(), $to);
            foreach ($v as $k => $amount) {
                $buckets[$key][$k] = ($buckets[$key][$k] ?? 0) + $amount;
            }
        }
        ksort($buckets);

        $keys = ['sales', 'returns', 'credit_given', 'sales_received', 'collected', 'supplier_refunds', 'refunds_paid', 'supplier_paid', 'expenses', 'purchases'];

        $rows = collect($buckets)->map(function (array $b) use ($keys) {
            foreach ($keys as $k) {
                $b[$k] = $this->m($b[$k] ?? 0);
            }
            $b['money_in']  = $this->m($b['sales_received'] + $b['collected'] + $b['supplier_refunds']);
            $b['money_out'] = $this->m($b['refunds_paid'] + $b['supplier_paid'] + $b['expenses']);
            $b['net']       = $this->m($b['money_in'] - $b['money_out']);

            return $b;
        })->values();

        $totals = [];
        foreach ([...$keys, 'money_in', 'money_out', 'net'] as $k) {
            $totals[$k] = $this->m($rows->sum($k));
        }

        return ['rows' => $rows, 'totals' => $totals];
    }

    // ------------------------------------------------------------------ company report

    /** The whole business on one page. */
    public function company(string $from, string $to, AccountService $accounts, CustomerReportService $customers, PurchaseReportService $purchases): array
    {
        $f = ['from' => $from, 'to' => $to, 'user_id' => null, 'payment_method' => null];

        $balances = collect($accounts->balances());

        $stock = Product::query()->where('is_active', true)->toBase()
            ->selectRaw('COUNT(*) AS n, COALESCE(SUM(CASE WHEN quantity > 0 THEN quantity * purchase_price ELSE 0 END),0) AS cost,
                COALESCE(SUM(CASE WHEN quantity > 0 THEN quantity * selling_price ELSE 0 END),0) AS retail,
                SUM(CASE WHEN quantity <= 0 THEN 1 ELSE 0 END) AS out_of_stock')->first();

        $supplierRows = $purchases->supplierBalances($from, $to);
        $credit       = $customers->marketCredit();   // paisa

        return [
            'sales'      => $this->salesTotals($f),
            'pl'         => $this->profitLoss->forPeriod($from, $to),
            'purchases'  => $purchases->totals($from, $to),
            'ledger'     => $this->ledger($from, $to, 'month')['totals'],
            'accounts'   => $balances,
            'cash_total' => $this->m($balances->sum('balance')),
            'receivable' => $this->m($credit['receivable'] / 100),
            'debtors'    => (int) $credit['debtors'],
            'payable'    => $this->m($supplierRows->sum(fn ($r) => max($r->balance, 0))),
            'stock'      => [
                'products' => (int) $stock->n, 'cost' => $this->m($stock->cost), 'retail' => $this->m($stock->retail),
                'out' => (int) $stock->out_of_stock, 'low' => StockController::lowStockQuery()->count(),
            ],
            'topProducts'  => $this->salesByProduct($f, 5),
            'byMethod'     => $this->salesByMethod($f),
            'byCashier'    => $this->salesByCashier($f),
            'byDay'        => $this->salesByDay($f),
            'topCustomers' => DB::table('sales')->whereBetween('sold_at', $this->range($from, $to))->whereNotNull('customer_id')
                ->selectRaw('customer_name AS name, COUNT(*) AS n, SUM(total) AS total')->groupBy('customer_id', 'customer_name')
                ->orderByDesc('total')->limit(5)->get(),
        ];
    }
}
