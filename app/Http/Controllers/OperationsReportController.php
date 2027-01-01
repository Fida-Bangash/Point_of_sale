<?php

namespace App\Http\Controllers;

use App\Models\Product;
use App\Models\PurchaseOrder;
use App\Models\Sale;
use App\Models\ShopSetting;
use App\Models\StockMovement;
use App\Models\Supplier;
use App\Services\OperationsReportService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Invoices, tax report, purchase order report and the stock movement book (Manage Stock). */
class OperationsReportController extends Controller
{
    public function __construct(private readonly OperationsReportService $reports) {}

    /** from / to, by default this month. */
    private function dates(Request $request, ?string $defaultFrom = null): array
    {
        $d = $request->validate([
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
        ]);

        return [
            'from' => $d['from'] ?? ($defaultFrom ?? now()->startOfMonth()->toDateString()),
            'to' => $d['to'] ?? now()->toDateString(),
        ];
    }

    private function csv(string $name, array $header, iterable $rows): StreamedResponse
    {
        return response()->streamDownload(function () use ($header, $rows) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");   // Excel reads UTF-8 with this mark
            fputcsv($out, $header);
            foreach ($rows as $row) {
                fputcsv($out, $row);
            }
            fclose($out);
        }, $name, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    private function n(float|int|string|null $v): string
    {
        return number_format((float) $v, 2, '.', '');
    }

    // ------------------------------------------------------------------ invoices

    private function invoiceFilters(Request $request): array
    {
        $d = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', Rule::in(array_keys(OperationsReportService::INVOICE_STATUSES))],
            'payment_method' => ['nullable', Rule::in(array_keys(Sale::reportMethods()))],
        ]);

        return $this->dates($request) + [
            'q' => trim((string) ($d['q'] ?? '')),
            'status' => $d['status'] ?? null,
            'payment_method' => $d['payment_method'] ?? null,
        ];
    }

    public function invoices(Request $request)
    {
        $f = $this->invoiceFilters($request);

        return view('pages.invoice-report', [
            'filters' => $f,
            'invoices' => $this->reports->invoices($f),
            'totals' => $this->reports->invoiceTotals($f),
            'statuses' => array_map('__', OperationsReportService::INVOICE_STATUSES),
            'methods' => Sale::reportMethods(),
            'shop' => ShopSetting::current(),
            'service' => $this->reports,
        ]);
    }

    public function invoicesCsv(Request $request): StreamedResponse
    {
        $f = $this->invoiceFilters($request);

        $rows = $this->reports->invoicesForExport($f)->map(fn (Sale $s) => [
            $s->invoice_no, $s->sold_at?->format('Y-m-d H:i'), $s->customer_name, $s->user?->name, $s->paymentLabel(),
            $this->n($s->total), $this->n((float) $s->paid - (float) $s->change_amount), $this->n($s->credit_amount),
            $this->n($s->returned_total), $this->n((float) $s->total - (float) $s->returned_total), $this->reports->invoiceState($s)[0],
        ]);

        return $this->csv('invoices-'.$f['from'].'-to-'.$f['to'].'.csv',
            [__('Invoice'), __('Date'), __('Customer'), __('Cashier'), __('Payment'), __('Total'), __('Received'), __('On credit'), __('Returned'), __('Net'), __('Status')], $rows);
    }

    // ------------------------------------------------------------------ tax

    private function taxFilters(Request $request): array
    {
        $d = $request->validate(['group' => ['nullable', Rule::in(['day', 'month'])]]);

        return $this->dates($request) + ['group' => $d['group'] ?? 'day'];
    }

    public function tax(Request $request)
    {
        $f = $this->taxFilters($request);
        $periods = $this->reports->taxByPeriod($f);

        return view('pages.tax-reports', [
            'filters' => $f,
            'periods' => $periods,
            'byRate' => $this->reports->taxByRate($f),
            'totals' => $this->reports->taxTotals($periods, $f),
            'shop' => ShopSetting::current(),
        ]);
    }

    public function taxCsv(Request $request): StreamedResponse
    {
        $f = $this->taxFilters($request);

        $rows = $this->reports->taxedSales($f)->map(function (Sale $s) {
            $back = (float) $s->total > 0 ? (float) $s->returned_total * (float) $s->tax_amount / (float) $s->total : 0;

            return [
                $s->invoice_no, $s->sold_at?->format('Y-m-d H:i'), $s->customer_name, $s->taxLabel(),
                $s->tax_mode === 'inclusive' ? __('Included') : __('Added'), $this->n((float) $s->total - (float) $s->tax_amount),
                $this->n($s->tax_amount), $this->n($s->total), $this->n($back), $this->n((float) $s->tax_amount - $back),
            ];
        });

        return $this->csv('tax-'.$f['from'].'-to-'.$f['to'].'.csv',
            [__('Invoice'), __('Date'), __('Customer'), __('Tax'), __('Mode'), __('Taxable value'), __('Tax'), __('Bill total'), __('Tax returned'), __('Net tax')], $rows);
    }

    // ------------------------------------------------------------------ purchase orders

    private function orderFilters(Request $request): array
    {
        $d = $request->validate([
            'supplier_id' => ['nullable', 'integer'],
            'status' => ['nullable', Rule::in(array_merge(array_keys(PurchaseOrder::STATUSES), ['late']))],
        ]);

        return $this->dates($request, now()->subDays(89)->toDateString()) + [
            'supplier_id' => isset($d['supplier_id']) ? (int) $d['supplier_id'] : null,
            'status' => $d['status'] ?? null,
        ];
    }

    public function purchaseOrders(Request $request)
    {
        $f = $this->orderFilters($request);
        $orders = $this->reports->orders($f);

        return view('pages.purchase-order-report', [
            'filters' => $f,
            'orders' => $orders,
            'totals' => $this->reports->orderTotals($orders),
            'pending' => $this->reports->pendingItems($f),
            'bySupplier' => $this->reports->ordersBySupplier($orders),
            'suppliers' => Supplier::query()->orderBy('name')->get(['id', 'name']),
            'statuses' => array_map('__', PurchaseOrder::STATUSES),
            'shop' => ShopSetting::current(),
        ]);
    }

    public function purchaseOrdersCsv(Request $request): StreamedResponse
    {
        $f = $this->orderFilters($request);

        $rows = $this->reports->orders($f)->sortBy(fn ($r) => $r->order->ordered_at)->map(fn ($r) => [
            $r->order->order_no, $r->order->ordered_at?->format('Y-m-d'), $r->order->supplier?->name,
            $r->order->expected_on?->format('Y-m-d'), $r->order->statusLabel().($r->late ? ' ('.__('late').')' : ''),
            $r->lines, Product::trimNumber($r->ordered), Product::trimNumber($r->received), $r->percent.'%',
            $this->n($r->value), $this->n($r->got), $this->n($r->pending),
        ]);

        return $this->csv('purchase-orders-'.$f['from'].'-to-'.$f['to'].'.csv',
            [__('Order'), __('Date'), __('Supplier'), __('Expected'), __('Status'), __('Items'), __('Ordered qty'), __('Received qty'), __('Received %'), __('Order value'), __('Received value'), __('Still due')], $rows);
    }

    // ------------------------------------------------------------------ stock movements (Manage Stock)

    private function movementFilters(Request $request): array
    {
        $d = $request->validate([
            'product_id' => ['nullable', 'integer'],
            'type' => ['nullable', Rule::in(array_keys(StockMovement::TYPE_LABELS))],
            'direction' => ['nullable', Rule::in(['in', 'out'])],
        ]);

        return $this->dates($request, now()->subDays(29)->toDateString()) + [
            'product_id' => isset($d['product_id']) ? (int) $d['product_id'] : null,
            'type' => $d['type'] ?? null,
            'direction' => $d['direction'] ?? null,
        ];
    }

    public function stock(Request $request)
    {
        $f = $this->movementFilters($request);
        $product = $f['product_id'] ? Product::query()->with('unit:id,short_name')->find($f['product_id']) : null;

        if ($f['product_id'] && ! $product) {
            $f['product_id'] = null;
        }

        return view('pages.manage-stocks', [
            'filters' => $f,
            'product' => $product,
            'balances' => $product ? $this->reports->productBalances($product->id, $f, (float) $product->quantity) : null,
            'movements' => $this->reports->movements($f),
            'totals' => $this->reports->movementTotals($f),
            'types' => array_map('__', StockMovement::TYPE_LABELS),
            'products' => Product::query()->orderBy('name')->get(['id', 'name', 'sku']),
            'canAdjust' => $request->user()->can('inventory.adjust'),
        ]);
    }

    public function stockCsv(Request $request): StreamedResponse
    {
        $f = $this->movementFilters($request);

        $rows = $this->reports->movementsForExport($f)->map(fn (StockMovement $m) => [
            $m->moved_at?->format('Y-m-d H:i'), $m->product?->name, $m->product?->sku,
            __(StockMovement::TYPE_LABELS[$m->type] ?? $m->type),
            (float) $m->quantity > 0 ? Product::trimNumber($m->quantity) : '',
            (float) $m->quantity < 0 ? Product::trimNumber(-(float) $m->quantity) : '',
            $m->user?->name, $m->note,
        ]);

        return $this->csv('stock-movements-'.$f['from'].'-to-'.$f['to'].'.csv',
            [__('Date'), __('Product'), 'SKU', __('Type'), __('In'), __('Out'), __('By'), __('Note')], $rows);
    }
}
