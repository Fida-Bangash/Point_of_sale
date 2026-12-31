<?php

namespace App\Services;

use App\Models\Product;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * How old the stock on the shelf is: which purchase lots are expired or close to expiry, and which
 * products have stopped selling.
 *
 * There are no batch tables: the stock in hand is taken to be the newest purchases (first in,
 * first out), so a product with 30 in stock is the last 30 bought. Each purchase line carries the
 * expiry date written on it.
 */
class StockAgeService
{
    /**
     * Lots still on the shelf that are expired or expire within $days.
     *
     * @return Collection<int, object> each: product, item_id, purchase_id, purchase_no, supplier, supplier_id,
     *                                 expiry (Carbon), days_left (int, negative = expired), quantity, unit_cost, value, returnable
     */
    public function expiryLots(int $days = 30, int|string|null $category = null): Collection
    {
        $limit = today()->addDays($days)->toDateString();

        // Only products that have at least one dated lot inside the window
        $productIds = DB::table('purchase_items')->whereNotNull('expiry_date')->where('expiry_date', '<=', $limit)
            ->whereNotNull('product_id')->distinct()->pluck('product_id');

        if ($productIds->isEmpty()) {
            return collect();
        }

        $products = Product::query()->with(['category:id,name', 'subcategory:id,name', 'unit:id,short_name'])
            ->whereIn('id', $productIds)->where('quantity', '>', 0)
            ->inCategory($category)
            ->get()->keyBy('id');

        if ($products->isEmpty()) {
            return collect();
        }

        $returned = DB::table('purchase_return_items')->whereNotNull('purchase_item_id')
            ->selectRaw('purchase_item_id, SUM(quantity) AS q')->groupBy('purchase_item_id')->pluck('q', 'purchase_item_id');

        $lines = DB::table('purchase_items')
            ->join('purchases', 'purchases.id', '=', 'purchase_items.purchase_id')
            ->leftJoin('suppliers', 'suppliers.id', '=', 'purchases.supplier_id')
            ->whereNull('purchases.voided_at')
            ->whereIn('purchase_items.product_id', $products->keys())
            ->orderByDesc('purchases.purchased_at')->orderByDesc('purchase_items.id')
            ->get([
                'purchase_items.id', 'purchase_items.product_id', 'purchase_items.quantity', 'purchase_items.unit_cost',
                'purchase_items.expiry_date', 'purchases.id AS purchase_id', 'purchases.purchase_no', 'purchases.supplier_id',
                'suppliers.name AS supplier',
            ])
            ->groupBy('product_id');

        $lots = collect();

        foreach ($products as $product) {
            $left = (float) $product->quantity;

            foreach ($lines[$product->id] ?? [] as $line) {
                if ($left <= 0) {
                    break;
                }

                $bought = (float) $line->quantity - (float) ($returned[$line->id] ?? 0);
                if ($bought <= 0) {
                    continue;
                }

                $inLot = min($bought, $left);
                $left = round($left - $inLot, 3);

                if ($line->expiry_date === null || $line->expiry_date > $limit) {
                    continue;
                }

                $expiry = Carbon::parse($line->expiry_date)->startOfDay();

                $lots->push((object) [
                    'product' => $product,
                    'item_id' => $line->id,
                    'purchase_id' => $line->purchase_id,
                    'purchase_no' => $line->purchase_no,
                    'supplier_id' => $line->supplier_id,
                    'supplier' => $line->supplier,
                    'expiry' => $expiry,
                    'days_left' => (int) today()->diffInDays($expiry, false),
                    'quantity' => round($inLot, 3),
                    'unit_cost' => (float) $line->unit_cost,
                    'value' => round($inLot * (float) $line->unit_cost, 2),
                    // What can still go back on that bill (never more than the lot on the shelf)
                    'returnable' => round(min($inLot, $bought), 3),
                ]);
            }
        }

        return $lots->sortBy([['days_left', 'asc'], [fn ($l) => $l->product->name, 'asc']])->values();
    }

    /** Lots expired, or expiring within $days, still on the shelf (for the day-close checklist and the menu). */
    public function expiryCount(int $days = 7): int
    {
        return $this->expiryLots($days)->count();
    }

    /**
     * Products in stock that have not sold for $days days (or never).
     * A product bought for the first time inside the window is not "stuck" yet, so it is left out.
     *
     * @return Collection<int, object> each: product, last_sold (?Carbon), days (?int), sold (qty in the window),
     *                                 last_purchase (?Carbon), last_purchase_id, value (stock at cost)
     */
    public function slowStock(int $days = 60, int|string|null $category = null): Collection
    {
        $since = today()->subDays($days);

        $lastSold = DB::table('sale_items')->join('sales', 'sales.id', '=', 'sale_items.sale_id')
            ->whereNotNull('sale_items.product_id')
            ->selectRaw('sale_items.product_id, MAX(sales.sold_at) AS last_sold')
            ->groupBy('sale_items.product_id')->pluck('last_sold', 'product_id');

        $soldInWindow = DB::table('sale_items')->join('sales', 'sales.id', '=', 'sale_items.sale_id')
            ->where('sales.sold_at', '>=', $since)->whereNotNull('sale_items.product_id')
            ->selectRaw('sale_items.product_id, SUM(sale_items.quantity) AS q')
            ->groupBy('sale_items.product_id')->pluck('q', 'product_id');

        $purchases = DB::table('purchase_items')->join('purchases', 'purchases.id', '=', 'purchase_items.purchase_id')
            ->whereNull('purchases.voided_at')
            ->whereNotNull('purchase_items.product_id')
            ->selectRaw('purchase_items.product_id, MIN(purchases.purchased_at) AS first_at, MAX(purchases.purchased_at) AS last_at, MAX(purchases.id) AS last_id')
            ->groupBy('purchase_items.product_id')->get()->keyBy('product_id');

        return Product::query()->with(['category:id,name', 'subcategory:id,name', 'unit:id,short_name'])
            ->where('is_active', true)->where('quantity', '>', 0)
            ->inCategory($category)
            ->get()
            ->map(function (Product $p) use ($lastSold, $soldInWindow, $purchases, $since) {
                $sold = isset($lastSold[$p->id]) ? Carbon::parse($lastSold[$p->id]) : null;
                $bought = $purchases[$p->id] ?? null;
                $firstSeen = $bought ? Carbon::parse($bought->first_at) : $p->created_at;

                if (($sold && $sold->gte($since)) || ($firstSeen && $firstSeen->gte($since))) {
                    return null;   // sold recently, or too new to judge
                }

                $from = $sold ?? $firstSeen;

                return (object) [
                    'product' => $p,
                    'last_sold' => $sold,
                    'days' => $from ? (int) $from->copy()->startOfDay()->diffInDays(today()) : null,
                    'sold' => (float) ($soldInWindow[$p->id] ?? 0),
                    'last_purchase' => $bought ? Carbon::parse($bought->last_at) : null,
                    'last_purchase_id' => $bought?->last_id,
                    'value' => round((float) $p->quantity * (float) $p->purchase_price, 2),
                ];
            })
            ->filter()
            ->sortByDesc('value')
            ->values();
    }
}
