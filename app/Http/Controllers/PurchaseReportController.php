<?php

namespace App\Http\Controllers;

use App\Models\ShopSetting;
use App\Models\Supplier;
use App\Services\PurchaseReportService;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

class PurchaseReportController extends Controller
{
    public function __construct(private readonly PurchaseReportService $reports)
    {
    }

    public function purchases(Request $request)
    {
        $f = $this->filters($request, true);

        return view('pages.purchase-report', [
            'filters'    => $f,
            'shop'       => ShopSetting::current(),
            'suppliers'  => Supplier::query()->orderBy('name')->get(['id', 'name']),
            'totals'     => $this->reports->totals($f['from'], $f['to'], $f['supplier_id']),
            'bySupplier' => $f['supplier_id'] ? collect() : $this->reports->bySupplier($f['from'], $f['to']),
            'byProduct'  => $this->reports->byProduct($f['from'], $f['to'], $f['supplier_id']),
            'byReason'   => $this->reports->byReason($f['from'], $f['to'], $f['supplier_id']),
        ]);
    }

    public function suppliers(Request $request)
    {
        $f    = $this->filters($request);
        $rows = $this->reports->supplierBalances($f['from'], $f['to']);

        return view('pages.supplier-report', [
            'filters' => $f,
            'shop'    => ShopSetting::current(),
            'rows'    => $rows,
            'owed'    => round($rows->sum(fn ($r) => max($r->balance, 0)), 2),
            'advance' => round($rows->sum(fn ($r) => max(-$r->balance, 0)), 2),
        ]);
    }

    /** Every supplier's balance as a CSV file for Excel. */
    public function suppliersCsv(Request $request): StreamedResponse
    {
        $f    = $this->filters($request);
        $rows = $this->reports->supplierBalances($f['from'], $f['to']);

        return response()->streamDownload(function () use ($rows) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, ['Supplier', 'Company', 'Phone', 'Purchases', 'Payments', 'Returns', 'Refunds', 'Balance (you owe)', 'Last purchase', 'Last payment']);

            foreach ($rows as $r) {
                fputcsv($out, [
                    $r->supplier->name, $r->supplier->company, $r->supplier->phone,
                    number_format($r->purchases, 2, '.', ''), number_format($r->payments, 2, '.', ''),
                    number_format($r->returns, 2, '.', ''), number_format($r->refunds, 2, '.', ''),
                    number_format($r->balance, 2, '.', ''),
                    $r->last_bought?->format('Y-m-d'), $r->last_paid?->format('Y-m-d'),
                ]);
            }

            fclose($out);
        }, 'suppliers-' . $f['from'] . '-to-' . $f['to'] . '.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    private function filters(Request $request, bool $withSupplier = false): array
    {
        $data = $request->validate([
            'from'        => ['nullable', 'date_format:Y-m-d'],
            'to'          => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
            'supplier_id' => ['nullable', 'integer'],
        ]);

        return [
            'from'        => $data['from'] ?? now()->startOfMonth()->toDateString(),
            'to'          => $data['to'] ?? now()->toDateString(),
            'supplier_id' => $withSupplier && isset($data['supplier_id']) ? (int) $data['supplier_id'] : null,
        ];
    }
}
