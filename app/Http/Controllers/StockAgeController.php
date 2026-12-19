<?php

namespace App\Http\Controllers;

use App\Models\Category;
use App\Models\ShopSetting;
use App\Services\StockAgeService;
use App\Support\DeviceIdentity;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Slow-moving stock (money stuck on the shelf) and the expiry list. */
class StockAgeController extends Controller
{
    public const SLOW_DAYS   = [30, 60, 90, 180, 365];
    public const EXPIRY_DAYS = [7, 15, 30, 60, 90];

    public function __construct(private readonly StockAgeService $stock)
    {
    }

    public function slow(Request $request)
    {
        $f = $this->slowFilters($request);
        $rows = $this->stock->slowStock($f['days'], $f['category']);

        return view('pages.slow-stock', [
            'rows'       => $rows,
            'filters'    => $f,
            'totalValue' => round($rows->sum('value'), 2),
            'never'      => $rows->whereNull('last_sold')->count(),
            'categories' => Category::query()->orderBy('name')->get(['id', 'name']),
            'shop'       => ShopSetting::current(),
            'showCost'   => $request->user()->can('reports.view') || $request->user()->can('purchases.view'),
        ]);
    }

    public function slowCsv(Request $request): StreamedResponse
    {
        $f = $this->slowFilters($request);
        $rows = $this->stock->slowStock($f['days'], $f['category']);
        $showCost = $request->user()->can('reports.view') || $request->user()->can('purchases.view');

        return response()->streamDownload(function () use ($rows, $showCost) {
            $out = fopen('php://output', 'w');
            fputcsv($out, array_merge(['Product', 'Category', 'In stock', 'Last sold', 'Days without a sale', 'Last bought'], $showCost ? ['Stock value at cost'] : []));
            foreach ($rows as $r) {
                fputcsv($out, array_merge([
                    $r->product->name, $r->product->category?->name, (float) $r->product->quantity,
                    $r->last_sold?->toDateString() ?? 'Never', $r->days, $r->last_purchase?->toDateString(),
                ], $showCost ? [$r->value] : []));
            }
            fclose($out);
        }, 'slow-stock-' . now()->format('Y-m-d') . '.csv', ['Content-Type' => 'text/csv']);
    }

    public function expiry(Request $request)
    {
        $f = $request->validate([
            'days'     => ['nullable', 'integer', Rule::in(self::EXPIRY_DAYS)],
            'category' => ['nullable', 'integer'],
        ]);
        $days = (int) ($f['days'] ?? 30);
        $lots = $this->stock->expiryLots($days, $f['category'] ?? null);

        $expired = $lots->filter(fn ($l) => $l->days_left < 0)->values();
        $soon    = $lots->filter(fn ($l) => $l->days_left >= 0)->values();

        $office = ! DeviceIdentity::isCounter();

        return view('pages.expiry', [
            'expired'    => $expired,
            'soon'       => $soon,
            'days'       => $days,
            'category'   => $f['category'] ?? null,
            'categories' => Category::query()->orderBy('name')->get(['id', 'name']),
            'shop'       => ShopSetting::current(),
            'canReturn'  => $office && $request->user()->can('purchases.manage'),
            'canWrite'   => $office && $request->user()->can('inventory.adjust'),
            'canDiscount'=> $request->user()->can('discounts.manage'),
        ]);
    }

    private function slowFilters(Request $request): array
    {
        $f = $request->validate([
            'days'     => ['nullable', 'integer', Rule::in(self::SLOW_DAYS)],
            'category' => ['nullable', 'integer'],
        ]);

        return ['days' => (int) ($f['days'] ?? 60), 'category' => $f['category'] ?? null];
    }
}
