<?php

namespace App\Services;

use App\Models\Product;
use App\Models\Purchase;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderItem;
use App\Models\PurchaseRequest;
use App\Models\Supplier;
use App\Support\DeviceIdentity;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Purchase orders, staff purchase requests and the "what to order" list.
 *
 *   request (any PC)  ->  order to a supplier (office PC)  ->  goods arrive = a purchase (stock + account)
 */
class PurchaseOrderService
{
    // ------------------------------------------------------------------ orders

    /**
     * @param  array{supplier_id:int, expected_on?:?string, note?:?string, items:array<int, array{product_id:mixed, quantity:mixed, unit_cost?:mixed}>, request_ids?:array<int,int>}  $data
     */
    public function create(array $data, ?int $userId): PurchaseOrder
    {
        $this->assertOfficePc();

        return DB::transaction(function () use ($data, $userId) {
            $supplier = $this->activeSupplier((int) $data['supplier_id']);
            $rows = $this->rows($data['items'] ?? []);

            $order = PurchaseOrder::create([
                'order_no' => $this->nextNumber('PO', PurchaseOrder::class, 'order_no'),
                'supplier_id' => $supplier->id,
                'user_id' => $userId,
                'status' => PurchaseOrder::OPEN,
                'expected_on' => $data['expected_on'] ?? null,
                'total' => round(array_sum(array_column($rows, 'line_total')), 2),
                'note' => $this->clean($data['note'] ?? null, 500),
                'ordered_at' => now(),
            ]);

            foreach ($rows as $row) {
                $order->items()->create($row);
            }

            $this->attachRequests($order, $data['request_ids'] ?? [], $userId);

            return $order->load('items');
        });
    }

    /** Change an order nothing has arrived for yet (supplier, date, lines). */
    public function update(PurchaseOrder $order, array $data, ?int $userId): PurchaseOrder
    {
        $this->assertOfficePc();

        return DB::transaction(function () use ($order, $data, $userId) {
            $order = PurchaseOrder::query()->lockForUpdate()->findOrFail($order->id);

            if (! $order->isEditable()) {
                throw ValidationException::withMessages(['order' => __('Goods have already arrived for this order (or it is closed), so it cannot be changed.')]);
            }

            $supplier = $this->activeSupplier((int) $data['supplier_id']);
            $rows = $this->rows($data['items'] ?? []);

            $order->items()->get()->each->delete();
            foreach ($rows as $row) {
                $order->items()->create($row);
            }

            $order->update([
                'supplier_id' => $supplier->id,
                'expected_on' => $data['expected_on'] ?? null,
                'note' => $this->clean($data['note'] ?? null, 500),
                'total' => round(array_sum(array_column($rows, 'line_total')), 2),
            ]);

            $this->attachRequests($order, $data['request_ids'] ?? [], $userId);

            return $order->load('items');
        });
    }

    /** Nothing more is coming: what has not arrived is dropped, and waiting requests go back to the list. */
    public function cancel(PurchaseOrder $order, ?int $userId): void
    {
        $this->assertOfficePc();

        DB::transaction(function () use ($order, $userId) {
            $order = PurchaseOrder::query()->lockForUpdate()->findOrFail($order->id);

            if (! $order->isOpen()) {
                throw ValidationException::withMessages(['order' => __('This order is already closed.')]);
            }

            $order->update(['status' => PurchaseOrder::CANCELLED, 'closed_at' => now()]);

            // A request whose goods never came is open again
            $order->requests()->where('status', PurchaseRequest::ORDERED)->get()->each(function (PurchaseRequest $r) use ($order, $userId) {
                $arrived = $order->items()->where('product_id', $r->product_id)->where('received_quantity', '>', 0)->exists();
                $r->update($arrived
                    ? ['status' => PurchaseRequest::RECEIVED]
                    : ['status' => PurchaseRequest::PENDING, 'purchase_order_id' => null, 'handled_by' => $userId, 'handled_at' => now(),
                        'reply' => 'Order '.$order->order_no.' was cancelled.']);
            });
        });
    }

    /**
     * Goods of an order arrived and were saved as $purchase: count them against the order.
     * Call inside the same transaction as the purchase.
     */
    public function receive(PurchaseOrder $order, Purchase $purchase): PurchaseOrder
    {
        $order = PurchaseOrder::query()->lockForUpdate()->findOrFail($order->id);

        if (! $order->isOpen()) {
            throw ValidationException::withMessages(['purchase_order_id' => __('Order :order_no is already closed.', ['order_no' => $order->order_no])]);
        }
        if ((int) $order->supplier_id !== (int) $purchase->supplier_id) {
            throw ValidationException::withMessages(['supplier_id' => __('The goods of order :order_no come from :supplier. Choose that supplier.', ['order_no' => $order->order_no, 'supplier' => $order->supplier?->name])]);
        }

        $lines = $order->items()->orderBy('id')->get();

        foreach ($purchase->items as $bought) {
            $left = (float) $bought->quantity;

            foreach ($lines->where('product_id', $bought->product_id) as $line) {
                $take = min($left, $line->remaining());
                if ($take <= 0) {
                    continue;
                }
                $line->update(['received_quantity' => round((float) $line->received_quantity + $take, 3)]);
                $left -= $take;
            }
        }

        $done = $lines->every(fn (PurchaseOrderItem $l) => $l->remaining() <= 0);
        $order->update($done
            ? ['status' => PurchaseOrder::RECEIVED, 'closed_at' => now()]
            : ['status' => PurchaseOrder::PARTIAL]);

        // Requests whose goods have now arrived
        $arrived = $lines->filter(fn ($l) => (float) $l->received_quantity > 0)->pluck('product_id')->all();
        $order->requests()->where('status', PurchaseRequest::ORDERED)->whereIn('product_id', $arrived)->get()
            ->each(fn (PurchaseRequest $r) => $r->update(['status' => PurchaseRequest::RECEIVED]));

        return $order;
    }

    /** What is still to come on open orders, per product: [product_id => quantity]. */
    public function onOrder(): Collection
    {
        return PurchaseOrderItem::query()
            ->join('purchase_orders', 'purchase_orders.id', '=', 'purchase_order_items.purchase_order_id')
            ->whereIn('purchase_orders.status', [PurchaseOrder::OPEN, PurchaseOrder::PARTIAL])
            ->whereNotNull('product_id')
            ->selectRaw('product_id, SUM(CASE WHEN quantity > received_quantity THEN quantity - received_quantity ELSE 0 END) AS q')
            ->groupBy('product_id')
            ->pluck('q', 'product_id')
            ->map(fn ($q) => round((float) $q, 3));
    }

    // ------------------------------------------------------------------ requests

    /** @param array{product_id?:?int, product_name?:?string, quantity?:mixed, note?:?string} $data */
    public function request(array $data, ?int $userId): PurchaseRequest
    {
        $product = ! empty($data['product_id']) ? Product::query()->find((int) $data['product_id']) : null;
        $name = $product?->name ?? $this->clean($data['product_name'] ?? null, 255);

        if ($name === null) {
            throw ValidationException::withMessages(['product_name' => __('Choose a product or write the name of what is needed.')]);
        }

        $quantity = isset($data['quantity']) && $data['quantity'] !== '' ? round((float) $data['quantity'], 3) : null;
        if ($quantity !== null && $quantity <= 0) {
            throw ValidationException::withMessages(['quantity' => __('The quantity must be more than 0 (or leave it empty).')]);
        }

        // Asking twice for the same thing just updates the waiting request
        if ($product) {
            $open = PurchaseRequest::query()->where('product_id', $product->id)->where('status', PurchaseRequest::PENDING)
                ->where('user_id', $userId)->first();
            if ($open) {
                $open->update(['quantity' => $quantity ?? $open->quantity, 'note' => $this->clean($data['note'] ?? null, 500) ?? $open->note]);

                return $open;
            }
        }

        return PurchaseRequest::create([
            'request_no' => $this->nextNumber('REQ', PurchaseRequest::class, 'request_no'),
            'user_id' => $userId,
            'product_id' => $product?->id,
            'product_name' => $name,
            'quantity' => $quantity,
            'note' => $this->clean($data['note'] ?? null, 500),
            'status' => PurchaseRequest::PENDING,
            'requested_at' => now(),
        ]);
    }

    public function reject(PurchaseRequest $request, ?string $reply, ?int $userId): void
    {
        $this->assertOfficePc();

        if ($request->status !== PurchaseRequest::PENDING) {
            throw ValidationException::withMessages(['request' => __('Only a waiting request can be turned down.')]);
        }

        $request->update([
            'status' => PurchaseRequest::REJECTED, 'handled_by' => $userId, 'handled_at' => now(),
            'reply' => $this->clean($reply, 500),
        ]);
    }

    /** Requests picked on the order form are now on this order. */
    private function attachRequests(PurchaseOrder $order, array $ids, ?int $userId): void
    {
        $ids = array_filter(array_map('intval', $ids));
        if ($ids === []) {
            return;
        }

        PurchaseRequest::query()->whereIn('id', $ids)->where('status', PurchaseRequest::PENDING)->get()
            ->each(fn (PurchaseRequest $r) => $r->update([
                'status' => PurchaseRequest::ORDERED, 'purchase_order_id' => $order->id,
                'handled_by' => $userId, 'handled_at' => now(), 'reply' => 'Ordered on '.$order->order_no.'.',
            ]));
    }

    // ------------------------------------------------------------------ what to order

    /**
     * Products to buy: at or below their alert level, about to run out at the current pace of sales,
     * or asked for by staff. Each row carries a suggested quantity and the supplier last bought from.
     *
     * @return Collection<int, object>
     */
    public function reorder(int $soldDays = 30, int $coverDays = 14, bool $soon = true): Collection
    {
        $since = now()->subDays($soldDays)->startOfDay();

        $sold = DB::table('sale_items')->join('sales', 'sales.id', '=', 'sale_items.sale_id')
            ->where('sales.sold_at', '>=', $since)
            ->selectRaw('sale_items.product_id, SUM(sale_items.quantity) AS q')->groupBy('sale_items.product_id')
            ->pluck('q', 'product_id');

        $onOrder = $this->onOrder();
        $requested = PurchaseRequest::query()->where('status', PurchaseRequest::PENDING)->whereNotNull('product_id')
            ->selectRaw('product_id, COUNT(*) AS n, SUM(COALESCE(quantity, 0)) AS q')->groupBy('product_id')->get()->keyBy('product_id');

        // The supplier and rate of the last purchase of each product
        $last = DB::table('purchase_items')->join('purchases', 'purchases.id', '=', 'purchase_items.purchase_id')
            ->whereIn('purchase_items.id', DB::table('purchase_items')->join('purchases', 'purchases.id', '=', 'purchase_items.purchase_id')
                ->whereNull('purchases.voided_at')->selectRaw('MAX(purchase_items.id)')->groupBy('purchase_items.product_id'))
            ->get(['purchase_items.product_id', 'purchases.supplier_id', 'purchase_items.unit_cost', 'purchases.purchased_at'])
            ->keyBy('product_id');

        return Product::query()->where('is_active', true)->with('unit:id,short_name')->orderBy('name')->get()
            ->map(function (Product $p) use ($sold, $onOrder, $requested, $last, $soldDays, $coverDays) {
                $qty = (float) $p->quantity;
                $alert = (float) $p->alert_quantity;
                $perDay = (float) ($sold[$p->id] ?? 0) / max($soldDays, 1);
                $coming = (float) ($onOrder[$p->id] ?? 0);
                $asked = $requested->get($p->id);
                $daysLeft = $perDay > 0 ? floor(max($qty, 0) / $perDay) : null;

                $reason = match (true) {
                    $qty <= 0 => 'out',
                    $qty <= $alert => 'low',
                    $daysLeft !== null && $daysLeft < $coverDays / 2 => 'soon',
                    $asked !== null => 'asked',
                    default => null,
                };

                // Enough for $coverDays of sales and the alert level, less stock in hand and what is on its way
                $target = max(ceil($perDay * $coverDays) + $alert, $alert * 2, (float) ($asked->q ?? 0) + max($qty, 0));
                $suggest = max(ceil($target - max($qty, 0) - $coming), 0);
                if ($reason !== null && $suggest <= 0 && $coming <= 0) {
                    $suggest = max(1, $alert);
                }

                return (object) [
                    'product' => $p,
                    'reason' => $reason,
                    'stock' => $qty,
                    'alert' => $alert,
                    'sold' => round((float) ($sold[$p->id] ?? 0), 3),
                    'per_day' => round($perDay, 2),
                    'days_left' => $daysLeft,
                    'on_order' => $coming,
                    'requests' => (int) ($asked->n ?? 0),
                    'suggest' => $suggest,
                    'supplier_id' => $last[$p->id]->supplier_id ?? null,
                    'last_cost' => isset($last[$p->id]) ? (float) $last[$p->id]->unit_cost : (float) $p->purchase_price,
                ];
            })
            ->filter(fn ($r) => $r->reason !== null && ($r->reason !== 'soon' || $soon))
            ->sortBy(fn ($r) => [array_search($r->reason, ['out', 'low', 'soon', 'asked'], true), $r->product->name])
            ->values();
    }

    // ------------------------------------------------------------------ helpers

    public function assertOfficePc(): void
    {
        if (DeviceIdentity::isCounter()) {
            throw ValidationException::withMessages(['order' => __('Purchase orders are made on the office PC, not on a counter PC.')]);
        }
    }

    private function activeSupplier(int $id): Supplier
    {
        $supplier = Supplier::query()->find($id);

        if (! $supplier || ! $supplier->is_active) {
            throw ValidationException::withMessages(['supplier_id' => __('Choose an active supplier.')]);
        }

        return $supplier;
    }

    /** @return array<int, array<string, mixed>> one line per product */
    private function rows(array $items): array
    {
        $rows = [];

        foreach ($items as $item) {
            if (empty($item['product_id'])) {
                continue;
            }

            $product = Product::query()->find((int) $item['product_id']);
            if (! $product) {
                throw ValidationException::withMessages(['items' => __('A product on the order no longer exists.')]);
            }

            $quantity = round((float) ($item['quantity'] ?? 0), 3);
            if ($quantity <= 0) {
                throw ValidationException::withMessages(['items' => __('The quantity of :product must be more than 0.', ['product' => $product->name])]);
            }

            $cost = isset($item['unit_cost']) && $item['unit_cost'] !== '' ? round((float) $item['unit_cost'], 2) : (float) $product->purchase_price;
            if ($cost < 0) {
                throw ValidationException::withMessages(['items' => __('The rate of :product cannot be below 0.', ['product' => $product->name])]);
            }

            if (isset($rows[$product->id])) {
                $rows[$product->id]['quantity'] = round($rows[$product->id]['quantity'] + $quantity, 3);
            } else {
                $rows[$product->id] = ['product_id' => $product->id, 'product_name' => $product->name, 'quantity' => $quantity, 'unit_cost' => $cost];
            }
            $rows[$product->id]['line_total'] = round($rows[$product->id]['quantity'] * $rows[$product->id]['unit_cost'], 2);
        }

        if ($rows === []) {
            throw ValidationException::withMessages(['items' => __('Add at least one product to the order.')]);
        }

        return array_values($rows);
    }

    private function nextNumber(string $prefix, string $model, string $column): string
    {
        $base = $prefix.'-'.DeviceIdentity::tag().now()->format('Ymd').'-';

        $last = $model::query()->where($column, 'like', $base.'%')->orderByDesc($column)->value($column);
        $next = $last ? ((int) substr($last, strlen($base))) + 1 : 1;

        return $base.str_pad((string) $next, 4, '0', STR_PAD_LEFT);
    }

    private function clean(?string $text, int $max): ?string
    {
        $text = trim((string) $text);

        return $text === '' ? null : mb_substr($text, 0, $max);
    }
}
