<?php

namespace App\Http\Controllers;

use App\Models\Sale;
use App\Models\ShopSetting;
use App\Models\User;
use App\Services\AccountService;
use App\Services\CustomerReportService;
use App\Services\PurchaseReportService;
use App\Services\ReportService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Sales report, company report and the weekly / monthly ledger. */
class ReportController extends Controller
{
    public function __construct(private readonly ReportService $reports)
    {
    }

    public function sales(Request $request)
    {
        $f = $this->filters($request, true);

        return view('pages.sales-report', [
            'filters'    => $f,
            'shop'       => ShopSetting::current(),
            'users'      => User::query()->orderBy('name')->get(['id', 'name']),
            'methods'    => Sale::checkoutMethods(),
            'totals'     => $this->reports->salesTotals($f),
            'byDay'      => $this->reports->salesByDay($f),
            'byProduct'  => $this->reports->salesByProduct($f),
            'byCategory' => $this->reports->salesByCategory($f),
            'byCashier'  => $this->reports->salesByCashier($f),
            'byMethod'   => $this->reports->salesByMethod($f),
        ]);
    }

    /** Every bill of the period as a CSV file for Excel. */
    public function salesCsv(Request $request): StreamedResponse
    {
        $f = $this->filters($request, true);

        $sales = Sale::query()->with('user:id,name')
            ->whereBetween('sold_at', [$f['from'] . ' 00:00:00', $f['to'] . ' 23:59:59'])
            ->when($f['user_id'], fn ($q, $id) => $q->where('user_id', $id))
            ->when($f['payment_method'], fn ($q, $m) => $q->where('payment_method', $m))
            ->orderBy('sold_at');

        return response()->streamDownload(function () use ($sales) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, ['Invoice', 'Date', 'Cashier', 'Customer', 'Subtotal', 'Discount', 'Tax', 'Total', 'Paid', 'On credit', 'Payment', 'Status']);

            foreach ($sales->lazy() as $s) {
                fputcsv($out, [
                    $s->invoice_no, $s->sold_at?->format('Y-m-d H:i'), $s->user?->name, $s->customer_name,
                    $s->subtotal, $s->discount, $s->tax_amount, $s->total, round((float) $s->paid - (float) $s->change_amount, 2),
                    $s->credit_amount, $s->methodLabel(), $s->status,
                ]);
            }

            fclose($out);
        }, 'sales-' . $f['from'] . '-to-' . $f['to'] . '.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function ledger(Request $request)
    {
        $f      = $this->filters($request);
        $period = $request->validate(['period' => ['nullable', Rule::in(array_keys(ReportService::PERIODS))]])['period'] ?? 'week';

        // A weekly or monthly ledger starts at the beginning of its first week / month
        if (! $request->filled('from')) {
            $f['from'] = match ($period) {
                'month' => now()->startOfYear()->toDateString(),
                'week'  => now()->subWeeks(7)->startOfWeek()->toDateString(),
                default => now()->startOfMonth()->toDateString(),
            };
        }

        return view('pages.ledger', [
            'filters' => $f,
            'period'  => $period,
            'shop'    => ShopSetting::current(),
            'ledger'  => $this->reports->ledger($f['from'], $f['to'], $period),
        ]);
    }

    public function company(Request $request, AccountService $accounts, CustomerReportService $customers, PurchaseReportService $purchases)
    {
        $f = $this->filters($request);

        return view('pages.company-report', [
            'filters' => $f,
            'shop'    => ShopSetting::current(),
            'r'       => $this->reports->company($f['from'], $f['to'], $accounts, $customers, $purchases),
        ]);
    }

    private function filters(Request $request, bool $sales = false): array
    {
        $data = $request->validate([
            'from'           => ['nullable', 'date_format:Y-m-d'],
            'to'             => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
            'user_id'        => ['nullable', 'integer'],
            'payment_method' => ['nullable', 'string', 'max:30'],
        ]);

        return [
            'from'           => $data['from'] ?? now()->startOfMonth()->toDateString(),
            'to'             => $data['to'] ?? now()->toDateString(),
            'user_id'        => $sales && ! empty($data['user_id']) ? (int) $data['user_id'] : null,
            'payment_method' => $sales && ! empty($data['payment_method']) ? $data['payment_method'] : null,
        ];
    }
}
