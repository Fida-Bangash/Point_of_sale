<?php

namespace App\Services;

use App\Models\Purchase;
use App\Models\PurchaseItem;
use App\Models\PurchaseReturn;
use App\Models\PurchaseReturnItem;
use App\Models\Supplier;
use App\Models\SupplierLedger;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Step 4 of purchases: what was bought, from whom, and what is still owed.
 *
 * A purchase counts on its bill date, a return on the day the goods went back. Net purchases are
 * purchases minus returns, the same way net sales are sales minus returns.
 */
class PurchaseReportService
{
    /** @return array{0: Carbon, 1: Carbon} */
    private function range(string $from, string $to): array
    {
        return [Carbon::parse($from)->startOfDay(), Carbon::parse($to)->endOfDay()];
    }

    /**
     * Totals for a period, optionally for one supplier.
     *
     * @return array{count:int, subtotal:float, discount:float, total:float, paid:float, on_credit:float, returned:float, refunds:float, net:float}
     */
    public function totals(string $from, string $to, ?int $supplierId = null): array
    {
        [$start, $end] = $this->range($from, $to);

        $p = Purchase::query()->valid()->whereBetween('purchased_at', [$start, $end])
            ->when($supplierId, fn ($q) => $q->where('supplier_id', $supplierId))
            ->selectRaw('COUNT(*) as n, COALESCE(SUM(subtotal),0) as subtotal, COALESCE(SUM(discount),0) as discount, COALESCE(SUM(total),0) as total, COALESCE(SUM(paid),0) as paid')
            ->first();

        $r = PurchaseReturn::query()->whereBetween('returned_at', [$start, $end])
            ->when($supplierId, fn ($q) => $q->where('supplier_id', $supplierId))
            ->selectRaw('COALESCE(SUM(total),0) as total, COALESCE(SUM(refund),0) as refund')
            ->first();

        $m = fn ($v) => round((float) $v, 2) + 0.0;

        return [
            'count' => (int) $p->n,
            'subtotal' => $m($p->subtotal),
            'discount' => $m($p->discount),
            'total' => $m($p->total),
            'paid' => $m($p->paid),
            'on_credit' => $m($p->total - $p->paid),
            'returned' => $m($r->total),
            'refunds' => $m($r->refund),
            'net' => $m($p->total - $r->total),
        ];
    }

    /** Per supplier: purchases, returns and net in the period, biggest first. */
    public function bySupplier(string $from, string $to): Collection
    {
        [$start, $end] = $this->range($from, $to);

        $bought = Purchase::query()->valid()->whereBetween('purchased_at', [$start, $end])
            ->selectRaw('supplier_id, COUNT(*) as n, SUM(total) as total, SUM(paid) as paid')
            ->groupBy('supplier_id')->get()->keyBy('supplier_id');

        $returned = PurchaseReturn::query()->whereBetween('returned_at', [$start, $end])
            ->selectRaw('supplier_id, SUM(total) as total')
            ->groupBy('supplier_id')->pluck('total', 'supplier_id');

        $ids = $bought->keys()->merge($returned->keys())->unique();
        $names = Supplier::query()->whereIn('id', $ids)->pluck('name', 'id');

        return $ids->map(function ($id) use ($bought, $returned, $names) {
            $b = $bought[$id] ?? null;
            $total = round((float) ($b->total ?? 0), 2);
            $back = round((float) ($returned[$id] ?? 0), 2);

            return (object) [
                'supplier_id' => $id,
                'name' => $names[$id] ?? __('Deleted supplier'),
                'count' => (int) ($b->n ?? 0),
                'total' => $total,
                'paid' => round((float) ($b->paid ?? 0), 2),
                'returned' => $back,
                'net' => round($total - $back, 2),
            ];
        })->sortByDesc('net')->values();
    }

    /** Per product: quantity and money bought, returned, and the average rate paid, biggest first. */
    public function byProduct(string $from, string $to, ?int $supplierId = null): Collection
    {
        [$start, $end] = $this->range($from, $to);

        $bought = PurchaseItem::query()
            ->join('purchases', 'purchases.id', '=', 'purchase_items.purchase_id')
            ->whereNull('purchases.voided_at')
            ->whereBetween('purchases.purchased_at', [$start, $end])
            ->when($supplierId, fn ($q) => $q->where('purchases.supplier_id', $supplierId))
            ->selectRaw('purchase_items.product_id, MAX(purchase_items.product_name) as name, SUM(purchase_items.quantity) as qty, SUM(purchase_items.line_total) as total')
            ->groupBy('purchase_items.product_id')->get();

        $returned = PurchaseReturnItem::query()
            ->join('purchase_returns', 'purchase_returns.id', '=', 'purchase_return_items.purchase_return_id')
            ->whereBetween('purchase_returns.returned_at', [$start, $end])
            ->when($supplierId, fn ($q) => $q->where('purchase_returns.supplier_id', $supplierId))
            ->selectRaw('purchase_return_items.product_id, SUM(purchase_return_items.quantity) as qty, SUM(purchase_return_items.line_total) as total')
            ->groupBy('purchase_return_items.product_id')->get()->keyBy('product_id');

        return $bought->map(function ($row) use ($returned) {
            $back = $returned[$row->product_id] ?? null;
            $qty = round((float) $row->qty, 3);

            return (object) [
                'name' => $row->name,
                'qty' => $qty,
                'total' => round((float) $row->total, 2),
                'avg_rate' => $qty > 0 ? round((float) $row->total / $qty, 2) : 0.0,
                'returned_qty' => round((float) ($back->qty ?? 0), 3),
                'returned' => round((float) ($back->total ?? 0), 2),
            ];
        })->sortByDesc('total')->values();
    }

    /**
     * Every supplier's account in one table: the all-time balance, what moved in the period, and when
     * they were last bought from and paid. Biggest debt first.
     */
    public function supplierBalances(string $from, string $to): Collection
    {
        [$start, $end] = $this->range($from, $to);

        $balances = SupplierLedger::query()
            ->selectRaw('supplier_id, SUM(amount) as balance')->groupBy('supplier_id')->pluck('balance', 'supplier_id');

        $period = SupplierLedger::query()->whereBetween('entry_date', [$start, $end])
            ->selectRaw('supplier_id, type, SUM(amount) as total')->groupBy('supplier_id', 'type')->get()
            ->groupBy('supplier_id');

        $lastBought = Purchase::query()->valid()->selectRaw('supplier_id, MAX(purchased_at) as d')->groupBy('supplier_id')->pluck('d', 'supplier_id');
        $lastPaid = SupplierLedger::query()->where('type', SupplierLedger::TYPE_PAYMENT)
            ->selectRaw('supplier_id, MAX(entry_date) as d')->groupBy('supplier_id')->pluck('d', 'supplier_id');

        return Supplier::query()->orderBy('name')->get()->map(function (Supplier $s) use ($balances, $period, $lastBought, $lastPaid) {
            $types = collect($period[$s->id] ?? [])->pluck('total', 'type');
            $sum = fn (string $type) => round(abs((float) ($types[$type] ?? 0)), 2);

            return (object) [
                'supplier' => $s,
                // A purchase that was entered wrongly is taken off again
                'purchases' => round((float) ($types[SupplierLedger::TYPE_PURCHASE] ?? 0) + (float) ($types[SupplierLedger::TYPE_CORRECTION] ?? 0), 2) + 0.0,
                'payments' => $sum(SupplierLedger::TYPE_PAYMENT),
                'returns' => $sum(SupplierLedger::TYPE_RETURN),
                'refunds' => $sum(SupplierLedger::TYPE_REFUND),
                'balance' => round((float) ($balances[$s->id] ?? 0), 2) + 0.0,
                'last_bought' => isset($lastBought[$s->id]) ? Carbon::parse($lastBought[$s->id]) : null,
                'last_paid' => isset($lastPaid[$s->id]) ? Carbon::parse($lastPaid[$s->id]) : null,
            ];
        })->sortByDesc('balance')->values();
    }

    /**
     * Returns in a period grouped by why the goods went back, biggest value first.
     *
     * @return Collection<int, object{reason:string, label:string, count:int, total:float, refund:float}>
     */
    public function byReason(string $from, string $to, ?int $supplierId = null): Collection
    {
        [$start, $end] = $this->range($from, $to);

        return PurchaseReturn::query()->whereBetween('returned_at', [$start, $end])
            ->when($supplierId, fn ($q) => $q->where('supplier_id', $supplierId))
            ->selectRaw('reason, COUNT(*) as n, COALESCE(SUM(total),0) as total, COALESCE(SUM(refund),0) as refund')
            ->groupBy('reason')
            ->get()
            ->map(fn ($r) => (object) [
                'reason' => $r->reason,
                'label' => __(PurchaseReturn::REASONS[$r->reason] ?? PurchaseReturn::REASONS['other']),
                'count' => (int) $r->n,
                'total' => round((float) $r->total, 2),
                'refund' => round((float) $r->refund, 2),
            ])
            ->sortByDesc('total')->values();
    }

    /** Net purchases per calendar month for the last $months months (oldest first), keyed 'Y-m'. */
    public function monthly(int $months = 12): array
    {
        $out = [];
        $start = now()->startOfMonth()->subMonths($months - 1);

        for ($i = 0; $i < $months; $i++) {
            $month = $start->copy()->addMonths($i);
            $t = $this->totals($month->toDateString(), $month->copy()->endOfMonth()->toDateString());
            $out[$month->format('Y-m')] = $t['net'];
        }

        return $out;
    }

    /** What the shop owes all suppliers together (advances paid are not counted against it). */
    public function totalOwed(): float
    {
        return round((float) SupplierLedger::query()
            ->selectRaw('supplier_id, SUM(amount) as balance')->groupBy('supplier_id')->get()
            ->sum(fn ($r) => max((float) $r->balance, 0)), 2) + 0.0;
    }
}
