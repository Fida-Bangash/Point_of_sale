<?php

namespace App\Http\Controllers;

use App\Models\Category;
use App\Models\Product;
use App\Models\PurchaseItem;
use App\Models\ShopSetting;
use App\Models\StockAdjustment;
use App\Models\Subcategory;
use App\Services\StockService;
use App\Support\Barcode;
use App\Support\DeviceIdentity;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Stock report (what is on the shelf and what it is worth), low stock alerts and stock adjustments. */
class StockController extends Controller
{
    // ------------------------------------------------------------------ stock report

    public function report(Request $request)
    {
        $f = $this->reportFilters($request);
        $rows = $this->reportRows($f);

        return view('pages.inventory-report', [
            'filters' => $f,
            'rows' => $rows,
            'totals' => $this->reportTotals($rows),
            'categories' => Category::choices(),
            'shop' => ShopSetting::current(),
            'showValue' => $request->user()->can('reports.view'),
        ]);
    }

    /** The same list as a CSV file for Excel. Money columns only for people who may see reports. */
    public function reportCsv(Request $request): StreamedResponse
    {
        $f = $this->reportFilters($request);
        $rows = $this->reportRows($f);
        $showValue = $request->user()->can('reports.view');

        return response()->streamDownload(function () use ($rows, $showValue, $f) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, array_merge(
                [__('Product'), 'SKU', __('Category'), __('Unit'), __('In stock'), __('Alert at'), __('Status')],
                $f['inactive'] ? [__('Active / Inactive')] : [],
                $showValue ? [__('Purchase rate'), __('Stock value (cost)'), __('Selling rate'), __('Value at selling price')] : [],
            ));

            foreach ($rows as $r) {
                fputcsv($out, array_merge(
                    [$r->product->name, $r->product->sku, $r->product->categoryLabel(), $r->product->unit?->short_name,
                        $r->product->qty(), $r->product->alertQty(), $r->statusLabel],
                    $f['inactive'] ? [$r->product->is_active ? __('Active') : __('Inactive')] : [],
                    $showValue ? [
                        number_format((float) $r->product->purchase_price, 2, '.', ''), number_format($r->cost, 2, '.', ''),
                        number_format((float) $r->product->selling_price, 2, '.', ''), number_format($r->retail, 2, '.', ''),
                    ] : [],
                ));
            }

            fclose($out);
        }, 'stock-report-'.now()->format('Y-m-d').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    private function reportFilters(Request $request): array
    {
        $f = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'category_id' => ['nullable', Subcategory::CHOICE_RULE],
            'status' => ['nullable', Rule::in(['all', 'in', 'low', 'out'])],
            'inactive' => ['nullable', 'boolean'],
        ]);

        return [
            'q' => trim((string) ($f['q'] ?? '')),
            'category_id' => $f['category_id'] ?? null,
            'status' => $f['status'] ?? 'all',
            'inactive' => (bool) ($f['inactive'] ?? false),
        ];
    }

    /** @return Collection<int, object{product: Product, status: string, statusLabel: string, cost: float, retail: float}> */
    private function reportRows(array $f): Collection
    {
        return Product::query()
            ->with(['category:id,name', 'subcategory:id,name', 'unit:id,short_name'])
            ->when(! $f['inactive'], fn (Builder $q) => $q->where('is_active', true))
            ->inCategory($f['category_id'] ?? null)
            ->when($f['q'] !== '', fn (Builder $q) => $q->where(fn (Builder $w) => $w
                ->where('name', 'like', '%'.$f['q'].'%')
                ->orWhere('sku', 'like', '%'.$f['q'].'%')
                ->orWhere('barcode', 'like', '%'.$f['q'].'%')
                ->orWhereIn('barcode', Barcode::variants($f['q']))))
            ->when($f['status'] === 'in', fn (Builder $q) => $q->whereColumn('quantity', '>', 'alert_quantity'))
            ->when($f['status'] === 'low', fn (Builder $q) => $q->where('quantity', '>', 0)->whereColumn('quantity', '<=', 'alert_quantity'))
            ->when($f['status'] === 'out', fn (Builder $q) => $q->where('quantity', '<=', 0))
            ->orderBy('name')
            ->get()
            ->map(function (Product $p) {
                $qty = max((float) $p->quantity, 0);   // stock below zero is not worth anything
                $status = (float) $p->quantity <= 0 ? 'out' : ($p->isLowStock() ? 'low' : 'in');

                return (object) [
                    'product' => $p,
                    'status' => $status,
                    'statusLabel' => ['in' => __('In stock'), 'low' => __('Low'), 'out' => __('Out of stock')][$status],
                    'cost' => round($qty * (float) $p->purchase_price, 2),
                    'retail' => round($qty * (float) $p->selling_price, 2),
                ];
            });
    }

    private function reportTotals(Collection $rows): array
    {
        $cost = round($rows->sum('cost'), 2);
        $retail = round($rows->sum('retail'), 2);

        return [
            'products' => $rows->count(),
            'cost' => $cost,
            'retail' => $retail,
            'profit' => round($retail - $cost, 2),
            'low' => $rows->where('status', 'low')->count(),
            'out' => $rows->where('status', 'out')->count(),
        ];
    }

    // ------------------------------------------------------------------ low stock

    public function lowStock(Request $request)
    {
        $products = self::lowStockQuery()
            ->with(['category:id,name', 'subcategory:id,name', 'unit:id,short_name'])
            ->get()
            ->sortBy(fn (Product $p) => [(float) $p->quantity > 0 ? 1 : 0, (float) $p->quantity - (float) $p->alert_quantity, $p->name])
            ->values();

        // Where each product was last bought, to know whom to order from.
        $last = PurchaseItem::query()
            ->join('purchases', 'purchases.id', '=', 'purchase_items.purchase_id')
            ->leftJoin('suppliers', 'suppliers.id', '=', 'purchases.supplier_id')
            ->whereIn('purchase_items.product_id', $products->pluck('id'))
            ->whereNull('purchases.voided_at')
            ->orderByDesc('purchases.purchased_at')->orderByDesc('purchase_items.id')
            ->get(['purchase_items.product_id', 'purchase_items.unit_cost', 'purchases.purchased_at', 'purchases.supplier_id', 'suppliers.name as supplier_name'])
            ->unique('product_id')
            ->keyBy('product_id');

        return view('pages.low-stocks', [
            'products' => $products,
            'last' => $last,
            'shop' => ShopSetting::current(),
            'canBuy' => ! DeviceIdentity::isCounter() && $request->user()->can('purchases.manage'),
            'canEdit' => $request->user()->can('products.manage'),
        ]);
    }

    /** Active products at or below their alert level (out of stock included). */
    public static function lowStockQuery(): Builder
    {
        return Product::query()->where('is_active', true)->whereColumn('quantity', '<=', 'alert_quantity');
    }

    // ------------------------------------------------------------------ adjustments

    public function adjustments(Request $request)
    {
        $f = $request->validate([
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
            'reason' => ['nullable', Rule::in(array_keys(StockAdjustment::REASONS))],
            'q' => ['nullable', 'string', 'max:100'],
        ]);

        $from = $f['from'] ?? now()->startOfMonth()->toDateString();
        $to = $f['to'] ?? now()->toDateString();
        $q = trim((string) ($f['q'] ?? ''));

        $list = StockAdjustment::query()
            ->with(['user:id,name', 'product:id,unit_id', 'product.unit:id,short_name'])
            ->whereBetween('adjusted_at', [Carbon::parse($from)->startOfDay(), Carbon::parse($to)->endOfDay()])
            ->when($f['reason'] ?? null, fn ($w, $r) => $w->where('reason', $r))
            ->when($q !== '', fn ($w) => $w->where('product_name', 'like', '%'.$q.'%'))
            ->orderByDesc('adjusted_at')->orderByDesc('id')
            ->get();

        $canAdjust = ! DeviceIdentity::isCounter() && $request->user()->can('inventory.adjust');

        return view('pages.stock-adjustment', [
            'adjustments' => $list,
            'byReason' => $list->groupBy('reason')->map(fn ($g) => ['count' => $g->count(), 'value' => round((float) $g->sum('value'), 2)]),
            'filters' => ['from' => $from, 'to' => $to, 'reason' => $f['reason'] ?? null, 'q' => $q],
            'shop' => ShopSetting::current(),
            'canAdjust' => $canAdjust,
            'counterPc' => DeviceIdentity::isCounter(),
            'showValue' => $request->user()->can('reports.view'),
            'products' => $canAdjust
                ? Product::query()->with('unit:id,short_name')->where('is_active', true)->orderBy('name')
                    ->get(['id', 'name', 'sku', 'barcode', 'quantity', 'unit_id'])
                : collect(),
            'productId' => $request->integer('product_id') ?: null,
        ]);
    }

    public function storeAdjustment(Request $request, StockService $stock)
    {
        abort_if(DeviceIdentity::isCounter(), 403);

        $data = $request->validate([
            'product_id' => ['required', 'integer'],
            'mode' => ['required', Rule::in([StockService::MODE_OUT, StockService::MODE_IN, StockService::MODE_COUNT])],
            'quantity' => ['required', 'numeric', 'min:0', 'max:9999999'],
            'reason' => ['required', Rule::in(array_keys(StockAdjustment::REASONS))],
            'note' => ['nullable', 'string', 'max:500'],
        ], [
            'product_id.required' => __('Choose the product.'),
            'reason.required' => __('Choose why the stock is changing.'),
            'reason.in' => __('Choose why the stock is changing.'),
            'quantity.required' => __('Enter the quantity.'),
        ]);

        $adj = $stock->adjust((int) $data['product_id'], $data['mode'], $data['quantity'], $data['reason'], $data['note'] ?? null, $request->user()->id);

        return redirect()->route('stock-adjustment')->with('status',
            ((float) $adj->quantity > 0 ? __(':adjustment_no saved: :product_name +:quantity. Stock is now :quantity2.', ['adjustment_no' => $adj->adjustment_no, 'product_name' => $adj->product_name, 'quantity' => Product::trimNumber($adj->quantity), 'quantity2' => Product::trimNumber($adj->product?->quantity)]) : __(':adjustment_no saved: :product_name :quantity. Stock is now :quantity2.', ['adjustment_no' => $adj->adjustment_no, 'product_name' => $adj->product_name, 'quantity' => Product::trimNumber($adj->quantity), 'quantity2' => Product::trimNumber($adj->product?->quantity)])));
    }
}
