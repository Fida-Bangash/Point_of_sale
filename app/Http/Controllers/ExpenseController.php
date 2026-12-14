<?php

namespace App\Http\Controllers;

use App\Models\AccountEntry;
use App\Models\ExpenseCategory;
use App\Models\MoneyAccount;
use App\Models\ShopSetting;
use App\Services\AccountService;
use App\Services\ExpenseService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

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
        $this->expenses->importCategories();

        $filters = $this->filters($request);
        $query = $this->expenses->query($filters);
        $entries = (clone $query)->with(['account', 'user'])
            ->latest('entry_date')->latest('id')->paginate(25)->withQueryString();

        return view('pages.expense-list', $this->shared($filters) + [
            'entries' => $entries,
            'total'   => -1 * (float) $query->sum('amount'),
            'voided'  => AccountEntry::query()->where('type', AccountEntry::ADJUSTMENT)
                ->whereIn('transfer_uuid', $entries->pluck('uuid'))->pluck('transfer_uuid')->all(),
        ]);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'account_id' => ['required', 'integer', 'exists:money_accounts,id'],
            'category'   => ['required', Rule::exists('expense_categories', 'name')->where('is_active', true)],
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
        $query = $this->expenses->query($filters);

        return view('pages.expense-report', $this->shared($filters) + [
            'rows'  => (clone $query)->selectRaw('category, -SUM(amount) as total')
                ->groupBy('category')->orderByDesc('total')->get(),
            'total' => -1 * (float) $query->sum('amount'),
        ]);
    }

    private function filters(Request $request): array
    {
        $data = $request->validate([
            'from'       => ['nullable', 'date_format:Y-m-d'],
            'to'         => ['nullable', 'date_format:Y-m-d'],
            'category'   => ['nullable', 'string', 'max:100'],
            'account_id' => ['nullable', 'integer'],
        ]);

        return [
            'from' => $data['from'] ?? now()->startOfMonth()->toDateString(),
            'to'   => $data['to'] ?? now()->toDateString(),
        ] + $data + ['category' => null, 'account_id' => null];
    }

    private function shared(array $filters): array
    {
        return [
            'filters'    => $filters,
            'shop'       => ShopSetting::current(),
            'accounts'   => MoneyAccount::query()->where('is_active', true)->orderBy('id')->get(),
            'categories' => ExpenseCategory::query()->orderBy('name')->get(),
        ];
    }
}