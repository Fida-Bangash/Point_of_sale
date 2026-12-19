<?php

namespace App\Services;

use App\Models\Purchase;
use App\Models\PurchaseOrder;
use App\Models\PurchaseReturn;
use App\Models\Sale;
use App\Models\SaleReturn;
use App\Models\StockMovement;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Four everyday books of the shop:
 *  - invoices:        every bill with what was paid, what went on khata and what came back
 *  - tax:             the tax charged on the bills, less the tax given back on returns
 *  - purchase orders: what was ordered from suppliers, what has arrived and what is still due
 *  - stock movements: every + / - of a product's stock with the reason and the balance after it
 */
class OperationsReportService
{
    private function m(mixed $v): float
    {
        return round((float) $v, 2) + 0.0;   // "+ 0.0": never -0.00
    }

    /** @return array{0: Carbon, 1: Carbon} */
    private function range(string $from, string $to): array
    {
        return [Carbon::parse($from)->startOfDay(), Carbon::parse($to)->endOfDay()];
    }

    // ================================================================== invoices

    public const INVOICE_STATUSES = [
        'paid'     => 'Paid in full',
        'credit'   => 'On khata (udhaar)',
        'returned' => 'Returned / partly returned',
    ];

    /** @param array{from:string, to:string, q:string, status:?string, payment_method:?string} $f */
    private function invoiceQuery(array $f): Builder
    {
        [$start, $end] = $this->range($f['from'], $f['to']);

        return Sale::query()
            ->whereBetween('sold_at', [$start, $end])
            ->when($f['q'] !== '', function (Builder $q) use ($f) {
                $like = '%' . $f['q'] . '%';
                $q->where(fn (Builder $w) => $w->where('invoice_no', 'like', $like)->orWhere('customer_name', 'like', $like));
            })
            ->when($f['payment_method'], fn (Builder $q, $m) => $q->where('payment_method', $m))
            ->when($f['status'] === 'paid', fn (Builder $q) => $q->where('credit_amount', '<=', 0)->where('status', Sale::STATUS_COMPLETED))
            ->when($f['status'] === 'credit', fn (Builder $q) => $q->where('credit_amount', '>', 0))
            ->when($f['status'] === 'returned', fn (Builder $q) => $q->whereIn('status', [Sale::STATUS_RETURNED, Sale::STATUS_PARTIALLY_RETURNED]));
    }

    public function invoices(array $f, int $perPage = 25): LengthAwarePaginator
    {
        return $this->invoiceQuery($f)
            ->with(['user:id,name', 'customer:id,name'])
            ->withSum('returns as returned_total', 'refund_total')
            ->orderByDesc('sold_at')->orderByDesc('id')
            ->paginate($perPage)->withQueryString();
    }

    /** Every invoice of the filter, oldest first (for the CSV file). */
    public function invoicesForExport(array $f): \Illuminate\Support\LazyCollection
    {
        return $this->invoiceQuery($f)
            ->with(['user:id,name'])
            ->withSum('returns as returned_total', 'refund_total')
            ->orderBy('sold_at')->orderBy('id')
            ->lazy();
    }

    public function invoiceTotals(array $f): array
    {
        $ids = $this->invoiceQuery($f)->select('id');

        $row = Sale::query()->whereIn('id', $ids)->selectRaw(
            'COUNT(*) AS bills, COALESCE(SUM(total), 0) AS total, COALESCE(SUM(paid - change_amount), 0) AS received,'
            . ' COALESCE(SUM(credit_amount), 0) AS credit, SUM(CASE WHEN credit_amount > 0 THEN 1 ELSE 0 END) AS credit_bills'
        )->first();

        $returned = (float) SaleReturn::query()->whereIn('sale_id', $ids)->sum('refund_total');

        return [
            'bills'        => (int) $row->bills,
            'total'        => $this->m($row->total),
            'received'     => $this->m($row->received),
            'credit'       => $this->m($row->credit),
            'credit_bills' => (int) $row->credit_bills,
            'returned'     => $this->m($returned),
            'net'          => $this->m((float) $row->total - $returned),
        ];
    }

    /** "Paid", "On khata", "Returned" ... for one invoice row. @return array{0:string, 1:string} label, badge class */
    public function invoiceState(Sale $sale): array
    {
        return match (true) {
            $sale->status === Sale::STATUS_RETURNED           => ['Returned', 'bg-danger'],
            $sale->status === Sale::STATUS_PARTIALLY_RETURNED => ['Partly returned', 'bg-warning'],
            (float) $sale->credit_amount > 0 && round((float) $sale->paid - (float) $sale->change_amount, 2) > 0
                                                              => ['Part on khata', 'bg-info'],
            (float) $sale->credit_amount > 0                  => ['On khata', 'bg-info'],
            default                                           => ['Paid', 'bg-success'],
        };
    }

    // ================================================================== tax

    /**
     * Tax by day (or by month): what the bills charged, the share given back on returns, and the net.
     * A return gives back tax in proportion: refund × (bill tax ÷ bill total).
     *
     * @param array{from:string, to:string, group:string} $f
     */
    public function taxByPeriod(array $f): Collection
    {
        [$start, $end] = $this->range($f['from'], $f['to']);

        $sales = Sale::query()
            ->whereBetween('sold_at', [$start, $end])
            ->where('tax_amount', '>', 0)
            ->selectRaw('DATE(sold_at) AS d, COUNT(*) AS bills, SUM(total) AS total, SUM(tax_amount) AS tax')
            ->groupByRaw('DATE(sold_at)')
            ->get()->keyBy('d');

        $returns = DB::table('sale_returns')
            ->join('sales', 'sales.id', '=', 'sale_returns.sale_id')
            ->whereBetween('sale_returns.returned_at', [$start, $end])
            ->where('sales.tax_amount', '>', 0)
            ->where('sales.total', '>', 0)
            ->selectRaw('DATE(sale_returns.returned_at) AS d, COUNT(*) AS returns,'
                . ' SUM(sale_returns.refund_total * sales.tax_amount / sales.total) AS tax')
            ->groupByRaw('DATE(sale_returns.returned_at)')
            ->get()->keyBy('d');

        $monthly = $f['group'] === 'month';
        $rows    = [];

        foreach ($sales->keys()->merge($returns->keys())->unique() as $day) {
            $key = $monthly ? substr((string) $day, 0, 7) : (string) $day;
            $r   = $rows[$key] ?? ['period' => $key, 'bills' => 0, 'total' => 0.0, 'tax' => 0.0, 'returns' => 0, 'tax_back' => 0.0];

            if ($s = $sales->get($day)) {
                $r['bills'] += (int) $s->bills;
                $r['total'] += (float) $s->total;
                $r['tax']   += (float) $s->tax;
            }
            if ($b = $returns->get($day)) {
                $r['returns']  += (int) $b->returns;
                $r['tax_back'] += (float) $b->tax;
            }

            $rows[$key] = $r;
        }

        ksort($rows);

        return collect(array_values($rows))->map(fn (array $r) => (object) [
            'period'   => $r['period'],
            'label'    => $monthly ? Carbon::parse($r['period'] . '-01')->format('M Y') : Carbon::parse($r['period'])->format('d M Y, D'),
            'bills'    => $r['bills'],
            'taxable'  => $this->m($r['total'] - $r['tax']),
            'total'    => $this->m($r['total']),
            'tax'      => $this->m($r['tax']),
            'returns'  => $r['returns'],
            'tax_back' => $this->m($r['tax_back']),
            'net'      => $this->m($r['tax'] - $r['tax_back']),
        ]);
    }

    /** Tax split by the rate the bills used ("GST 18% · added on top"). */
    public function taxByRate(array $f): Collection
    {
        [$start, $end] = $this->range($f['from'], $f['to']);

        return Sale::query()
            ->whereBetween('sold_at', [$start, $end])
            ->where('tax_amount', '>', 0)
            ->selectRaw('tax_name, tax_rate, tax_mode, COUNT(*) AS bills, SUM(total) AS total, SUM(tax_amount) AS tax')
            ->groupBy('tax_name', 'tax_rate', 'tax_mode')
            ->orderByDesc('tax')
            ->get()
            ->map(fn ($r) => (object) [
                'label'   => trim(($r->tax_name ?: 'Tax') . ' ' . \App\Models\Product::trimNumber($r->tax_rate) . '%'),
                'mode'    => $r->tax_mode === 'inclusive' ? 'Included in the price' : 'Added on top',
                'bills'   => (int) $r->bills,
                'taxable' => $this->m((float) $r->total - (float) $r->tax),
                'tax'     => $this->m($r->tax),
            ]);
    }

    public function taxTotals(Collection $periods, array $f): array
    {
        [$start, $end] = $this->range($f['from'], $f['to']);

        return [
            'bills'      => (int) $periods->sum('bills'),
            'all_bills'  => Sale::query()->whereBetween('sold_at', [$start, $end])->count(),
            'taxable'    => $this->m($periods->sum('taxable')),
            'tax'        => $this->m($periods->sum('tax')),
            'tax_back'   => $this->m($periods->sum('tax_back')),
            'net'        => $this->m($periods->sum('net')),
        ];
    }

    /** Taxed bills of the period, for the CSV file. */
    public function taxedSales(array $f): \Illuminate\Support\LazyCollection
    {
        [$start, $end] = $this->range($f['from'], $f['to']);

        return Sale::query()
            ->whereBetween('sold_at', [$start, $end])
            ->where('tax_amount', '>', 0)
            ->withSum('returns as returned_total', 'refund_total')
            ->orderBy('sold_at')->orderBy('id')
            ->lazy();
    }

    // ================================================================== purchase orders

    /** @param array{from:string, to:string, supplier_id:?int, status:?string} $f */
    private function orderQuery(array $f): Builder
    {
        [$start, $end] = $this->range($f['from'], $f['to']);

        return PurchaseOrder::query()
            ->whereBetween('ordered_at', [$start, $end])
            ->when($f['supplier_id'], fn (Builder $q, $id) => $q->where('supplier_id', $id))
            ->when($f['status'] === 'late', fn (Builder $q) => $q->whereIn('status', [PurchaseOrder::OPEN, PurchaseOrder::PARTIAL])
                ->whereNotNull('expected_on')->whereDate('expected_on', '<', now()->toDateString()))
            ->when($f['status'] && $f['status'] !== 'late', fn (Builder $q) => $q->where('status', $f['status']));
    }

    /** Each order with how much of it has arrived. */
    public function orders(array $f): Collection
    {
        $today = now()->startOfDay();

        return $this->orderQuery($f)
            ->with(['supplier:id,name', 'items:id,purchase_order_id,quantity,received_quantity,unit_cost'])
            ->orderByDesc('ordered_at')->orderByDesc('id')
            ->get()
            ->map(function (PurchaseOrder $o) use ($today) {
                $ordered  = (float) $o->items->sum(fn ($i) => (float) $i->quantity);
                $received = (float) $o->items->sum(fn ($i) => min((float) $i->received_quantity, (float) $i->quantity));
                $value    = (float) $o->items->sum(fn ($i) => (float) $i->quantity * (float) $i->unit_cost);
                $got      = (float) $o->items->sum(fn ($i) => min((float) $i->received_quantity, (float) $i->quantity) * (float) $i->unit_cost);
                $open     = in_array($o->status, [PurchaseOrder::OPEN, PurchaseOrder::PARTIAL], true);

                return (object) [
                    'order'    => $o,
                    'lines'    => $o->items->count(),
                    'ordered'  => round($ordered, 3),
                    'received' => round($received, 3),
                    'percent'  => $ordered > 0 ? (int) floor($received / $ordered * 100) : 0,
                    'value'    => $this->m($value),
                    'got'      => $this->m($got),
                    'pending'  => $open ? $this->m($value - $got) : 0.0,
                    'late'     => $open && $o->expected_on && $o->expected_on->lt($today),
                    'days_late'=> $open && $o->expected_on && $o->expected_on->lt($today) ? (int) $o->expected_on->diffInDays($today) : 0,
                ];
            });
    }

    public function orderTotals(Collection $orders): array
    {
        $open = $orders->filter(fn ($r) => in_array($r->order->status, [PurchaseOrder::OPEN, PurchaseOrder::PARTIAL], true));

        return [
            'orders'    => $orders->count(),
            'open'      => $open->count(),
            'late'      => $orders->where('late', true)->count(),
            'received'  => $orders->filter(fn ($r) => $r->order->status === PurchaseOrder::RECEIVED)->count(),
            'cancelled' => $orders->filter(fn ($r) => $r->order->status === PurchaseOrder::CANCELLED)->count(),
            'value'     => $this->m($orders->reject(fn ($r) => $r->order->status === PurchaseOrder::CANCELLED)->sum('value')),
            'got'       => $this->m($orders->sum('got')),
            'pending'   => $this->m($orders->sum('pending')),
            'fill_rate' => ($q = $orders->reject(fn ($r) => $r->order->status === PurchaseOrder::CANCELLED)->sum('ordered')) > 0
                ? (int) floor($orders->reject(fn ($r) => $r->order->status === PurchaseOrder::CANCELLED)->sum('received') / $q * 100) : null,
        ];
    }

    /** Goods still to come, product by product, over the open orders of the filter. */
    public function pendingItems(array $f): Collection
    {
        $ids = $this->orderQuery($f)->whereIn('status', [PurchaseOrder::OPEN, PurchaseOrder::PARTIAL])->select('id');

        return DB::table('purchase_order_items')
            ->whereIn('purchase_order_id', $ids)
            ->whereColumn('received_quantity', '<', 'quantity')
            ->selectRaw('product_id, product_name, SUM(quantity - received_quantity) AS qty,'
                . ' SUM((quantity - received_quantity) * unit_cost) AS value, COUNT(DISTINCT purchase_order_id) AS orders')
            ->groupBy('product_id', 'product_name')
            ->orderByDesc('value')
            ->limit(50)
            ->get()
            ->map(fn ($r) => (object) [
                'product_id' => $r->product_id,
                'name'       => $r->product_name,
                'qty'        => round((float) $r->qty, 3),
                'value'      => $this->m($r->value),
                'orders'     => (int) $r->orders,
            ]);
    }

    /** Ordered value per supplier and how much of it arrived. */
    public function ordersBySupplier(Collection $orders): Collection
    {
        return $orders->reject(fn ($r) => $r->order->status === PurchaseOrder::CANCELLED)
            ->groupBy(fn ($r) => $r->order->supplier_id)
            ->map(fn (Collection $g) => (object) [
                'name'    => $g->first()->order->supplier?->name ?? '—',
                'orders'  => $g->count(),
                'value'   => $this->m($g->sum('value')),
                'got'     => $this->m($g->sum('got')),
                'percent' => ($q = $g->sum('ordered')) > 0 ? (int) floor($g->sum('received') / $q * 100) : 0,
            ])
            ->sortByDesc('value')->values();
    }

    // ================================================================== stock movements

    /** @param array{from:string, to:string, product_id:?int, type:?string, direction:?string} $f */
    private function movementQuery(array $f): Builder
    {
        [$start, $end] = $this->range($f['from'], $f['to']);

        return StockMovement::query()
            ->whereBetween('moved_at', [$start, $end])
            ->when($f['product_id'], fn (Builder $q, $id) => $q->where('product_id', $id))
            ->when($f['type'], fn (Builder $q, $t) => $q->where('type', $t))
            ->when($f['direction'] === 'in', fn (Builder $q) => $q->where('quantity', '>', 0))
            ->when($f['direction'] === 'out', fn (Builder $q) => $q->where('quantity', '<', 0));
    }

    /**
     * Movements, newest first. With one product chosen, each row also carries the stock left
     * right after it (worked back from today's stock, so remote movements count too).
     */
    public function movements(array $f, int $perPage = 30): LengthAwarePaginator
    {
        $page = $this->movementQuery($f)
            ->with(['product:id,name,sku,quantity,unit_id', 'product.unit:id,short_name', 'user:id,name'])
            ->orderByDesc('moved_at')->orderByDesc('id')
            ->paginate($perPage)->withQueryString();

        $this->attachReferences($page->getCollection());

        if ($f['product_id'] && $page->count() > 0 && ! $f['type'] && ! $f['direction']) {
            $first = $page->getCollection()->first();
            $after = (float) StockMovement::query()
                ->where('product_id', $f['product_id'])
                ->where(fn (Builder $q) => $q->where('moved_at', '>', $first->moved_at)
                    ->orWhere(fn (Builder $w) => $w->where('moved_at', $first->moved_at)->where('id', '>', $first->id)))
                ->sum('quantity');

            $balance = round((float) $first->product->quantity - $after, 3);

            foreach ($page->getCollection() as $m) {
                $m->balance_after = $balance;
                $balance = round($balance - (float) $m->quantity, 3);
            }
        }

        return $page;
    }

    /** In / out of the filter, split by type. */
    public function movementTotals(array $f): array
    {
        $rows = $this->movementQuery($f)
            ->selectRaw('type, COUNT(*) AS n, SUM(CASE WHEN quantity > 0 THEN quantity ELSE 0 END) AS qty_in,'
                . ' SUM(CASE WHEN quantity < 0 THEN -quantity ELSE 0 END) AS qty_out')
            ->groupBy('type')->get();

        return [
            'count'   => (int) $rows->sum('n'),
            'in'      => round((float) $rows->sum('qty_in'), 3),
            'out'     => round((float) $rows->sum('qty_out'), 3),
            'by_type' => $rows->map(fn ($r) => (object) [
                'type'  => $r->type,
                'label' => StockMovement::TYPE_LABELS[$r->type] ?? ucfirst(str_replace('_', ' ', (string) $r->type)),
                'n'     => (int) $r->n,
                'in'    => round((float) $r->qty_in, 3),
                'out'   => round((float) $r->qty_out, 3),
            ])->sortByDesc('n')->values(),
        ];
    }

    /** For one product: its stock when the period started and when it ended. */
    public function productBalances(int $productId, array $f, float $current): array
    {
        [$start, $end] = $this->range($f['from'], $f['to']);

        $sinceStart = (float) StockMovement::query()->where('product_id', $productId)->where('moved_at', '>=', $start)->sum('quantity');
        $afterEnd   = (float) StockMovement::query()->where('product_id', $productId)->where('moved_at', '>', $end)->sum('quantity');

        return [
            'opening' => round($current - $sinceStart, 3),
            'closing' => round($current - $afterEnd, 3),
        ];
    }

    /** Every movement of the filter, oldest first (for the CSV file). */
    public function movementsForExport(array $f): \Illuminate\Support\LazyCollection
    {
        return $this->movementQuery($f)
            ->with(['product:id,name,sku', 'user:id,name'])
            ->orderBy('moved_at')->orderBy('id')
            ->lazy();
    }

    /** What each movement came from: the bill, purchase or return it belongs to (number + link). */
    private function attachReferences(Collection $rows): void
    {
        $uuids = fn (string $type) => $rows->where('ref_type', $type)->pluck('ref_uuid')->filter()->unique()->values();

        $sales     = Sale::query()->whereIn('uuid', $uuids(StockMovement::SALE))->get(['id', 'uuid', 'invoice_no'])->keyBy('uuid');
        $returns   = SaleReturn::query()->whereIn('uuid', $uuids(StockMovement::RETURN))->get(['id', 'uuid', 'return_no'])->keyBy('uuid');
        $purchases = Purchase::query()->whereIn('uuid', $uuids(StockMovement::PURCHASE))->get(['id', 'uuid', 'purchase_no'])->keyBy('uuid');
        $pReturns  = PurchaseReturn::query()->whereIn('uuid', $uuids(StockMovement::PURCHASE_RETURN))->get(['id', 'uuid', 'return_no', 'purchase_id'])->keyBy('uuid');

        foreach ($rows as $m) {
            [$m->ref_label, $m->ref_url] = match ($m->ref_type) {
                StockMovement::SALE => ($s = $sales->get($m->ref_uuid))
                    ? [$s->invoice_no, route('sales.receipt', $s->id)] : [null, null],
                StockMovement::RETURN => ($r = $returns->get($m->ref_uuid))
                    ? [$r->return_no, route('sales-returns.receipt', $r->id)] : [null, null],
                StockMovement::PURCHASE => ($p = $purchases->get($m->ref_uuid))
                    ? [$p->purchase_no, route('purchases.show', $p->id)] : [null, null],
                StockMovement::PURCHASE_RETURN => ($p = $pReturns->get($m->ref_uuid))
                    ? [$p->return_no, route('purchases.show', $p->purchase_id)] : [null, null],
                default => [null, null],
            };
        }
    }
}
