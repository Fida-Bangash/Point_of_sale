<?php

namespace App\Http\Controllers;

use App\Models\AccountEntry;
use App\Models\ExpenseCategory;
use App\Models\MoneyAccount;
use App\Models\ShopSetting;
use App\Services\AccountService;
use App\Services\ExpenseService;
use App\Support\DeviceIdentity;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ExpenseController extends Controller
{
    public function __construct(
        private readonly ExpenseService $expenses,
        private readonly AccountService $accounts,
    ) {
    }

    public function index(Request $request)
    {
        $this->accounts->ensureDefaults();

        $filters = $this->filters($request);
        $entries = $this->expenses->query($filters)->with(['account', 'user'])
            ->latest('entry_date')->latest('id')->paginate(25)->withQueryString();

        return view('pages.expense-list', $this->shared($filters) + [
            'entries'   => $entries,
            'total'     => $this->expenses->total($filters),
            'voided'    => $this->expenses->voidedAmong($entries->pluck('uuid')),
            'counterPc' => DeviceIdentity::isCounter(),
        ]);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'account_id' => ['required', 'integer', 'exists:money_accounts,id'],
            'category'   => ['required', 'string', 'max:100'],
            'amount'     => ['required', 'numeric', 'gt:0', 'max:9999999999.99'],
            'note'       => ['nullable', 'string', 'max:255'],
        ]);

        $this->accounts->expense(
            MoneyAccount::findOrFail($data['account_id']),
            $data['amount'],
            $data['category'],
            $data['note'] ?? null,
            $request->user()->id,
        );

        return back()->with('success', 'Expense saved.');
    }

    public function void(Request $request, AccountEntry $entry)
    {
        $this->expenses->void($entry, $request->user()->id);

        return back()->with('success', 'Expense voided.');
    }

    public function report(Request $request)
    {
        $filters = $this->filters($request);

        return view('pages.expense-report', $this->shared($filters) + [
            'rows'  => $this->expenses->byCategory($filters),
            'total' => $this->expenses->total($filters),
        ]);
    }

    /** The expenses that count (voided ones left out), as a CSV file for Excel. */
    public function export(Request $request): StreamedResponse
    {
        $filters = $this->filters($request);
        $query = $this->expenses->counted($filters)->with(['account', 'user'])->orderBy('entry_date')->orderBy('id');

        return response()->streamDownload(function () use ($query) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF"); // so Excel reads names in Urdu correctly
            fputcsv($out, ['Date', 'Category', 'Account', 'Note', 'By', 'Amount']);

            foreach ($query->lazyById(500, 'account_entries.id', 'id') as $e) {
                fputcsv($out, [
                    $e->entry_date?->format('Y-m-d H:i'),
                    $e->category,
                    $e->account?->name,
                    $e->note,
                    $e->user?->name,
                    number_format(-1 * (float) $e->amount, 2, '.', ''),
                ]);
            }

            fclose($out);
        }, 'expenses-' . $filters['from'] . '-to-' . $filters['to'] . '.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    private function filters(Request $request): array
    {
        $data = $request->validate([
            'from'       => ['nullable', 'date_format:Y-m-d'],
            'to'         => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
            'category'   => ['nullable', 'string', 'max:100'],
            'account_id' => ['nullable', 'integer'],
        ]);

        return [
            'from'       => $data['from'] ?? now()->startOfMonth()->toDateString(),
            'to'         => $data['to'] ?? now()->toDateString(),
            'category'   => $data['category'] ?? null,
            'account_id' => isset($data['account_id']) ? (int) $data['account_id'] : null,
        ];
    }

    private function shared(array $filters): array
    {
        return [
            'filters'    => $filters,
            'shop'       => ShopSetting::current(),
            'accounts'   => MoneyAccount::query()->orderBy('id')->get(),
            'categories' => ExpenseCategory::query()->orderBy('name')->get(),
        ];
    }
}
