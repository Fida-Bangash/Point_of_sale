<?php

namespace App\Http\Controllers;

use App\Models\AccountEntry;
use App\Models\ExpenseCategory;
use App\Models\MoneyAccount;
use App\Models\ShopSetting;
use App\Services\AccountService;
use App\Support\Cents;
use App\Support\DeviceIdentity;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** "Where is the money?": account balances, transfers, expenses and corrections. */
class AccountController extends Controller
{
    private const AMOUNT_LIMIT = 9999999999.99;

    public function __construct(private readonly AccountService $accounts) {}

    public function index()
    {
        $balances = $this->accounts->balances();

        return view('pages.accounts', [
            'shop' => ShopSetting::current(),
            'balances' => $balances,
            'total' => round(collect($balances)->sum(fn (array $b) => Cents::from($b['balance'])) / 100, 2),
            'allAccounts' => MoneyAccount::query()->orderBy('id')->get(),
            'recent' => AccountEntry::query()->with(['account', 'user'])
                ->latest('entry_date')->latest('id')->limit(15)->get(),
            'categories' => ExpenseCategory::query()->active()->orderBy('name')->pluck('name'),
            'counterPc' => DeviceIdentity::isCounter(),
            'types' => array_map('__', MoneyAccount::TYPES),
            'methods' => array_map('__', MoneyAccount::METHODS),
        ]);
    }

    public function show(Request $request, MoneyAccount $moneyAccount)
    {
        $request->validate([
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date'],
        ]);

        $entries = $moneyAccount->entries()->with('user')
            ->when($request->filled('from'), fn ($q) => $q->where('entry_date', '>=', $request->date('from')->startOfDay()))
            ->when($request->filled('to'), fn ($q) => $q->where('entry_date', '<=', $request->date('to')->endOfDay()))
            ->latest('entry_date')->latest('id')
            ->paginate(25)->withQueryString();

        return view('pages.account-show', [
            'shop' => ShopSetting::current(),
            'account' => $moneyAccount,
            'statement' => $this->accounts->statement($moneyAccount),
            'entries' => $entries,
        ]);
    }

    public function store(Request $request)
    {
        // Sales use the account as their payment method, so every PC must know it: a counter PC does not upload accounts
        abort_if(DeviceIdentity::isCounter(), 403, __('Accounts are added on the office PC.'));

        $data = $request->validate($this->accountRules());

        $this->accounts->save($this->accountData($request, $data));

        return redirect()->route('accounts')->with('success', __('Account added.'));
    }

    public function update(Request $request, MoneyAccount $moneyAccount)
    {
        $data = $request->validate($this->accountRules($moneyAccount));

        $this->accounts->save($this->accountData($request, $data), $moneyAccount);

        return redirect()->route('accounts')->with('success', __('Account updated.'));
    }

    public function transfer(Request $request)
    {
        $data = $request->validate([
            'from_account_id' => ['required', 'integer', 'exists:money_accounts,id'],
            'to_account_id' => ['required', 'integer', 'different:from_account_id', 'exists:money_accounts,id'],
            'amount' => ['required', 'numeric', 'gt:0', 'max:'.self::AMOUNT_LIMIT],
            'note' => ['nullable', 'string', 'max:200'],
        ]);

        $this->accounts->transfer(
            MoneyAccount::findOrFail($data['from_account_id']),
            MoneyAccount::findOrFail($data['to_account_id']),
            $data['amount'],
            $data['note'] ?? null,
            $request->user()?->id,
        );

        return redirect()->route('accounts')->with('success', __('Transfer recorded.'));
    }

    public function expense(Request $request)
    {
        $data = $request->validate([
            'account_id' => ['required', 'integer', 'exists:money_accounts,id'],
            'amount' => ['required', 'numeric', 'gt:0', 'max:'.self::AMOUNT_LIMIT],
            'category' => ['required', 'string', 'max:100'],
            'note' => ['nullable', 'string', 'max:255'],
        ]);

        $this->accounts->expense(
            MoneyAccount::findOrFail($data['account_id']),
            $data['amount'],
            $data['category'],
            $data['note'] ?? null,
            $request->user()?->id,
        );

        return redirect()->route('accounts')->with('success', __('Expense recorded.'));
    }

    public function adjust(Request $request, MoneyAccount $moneyAccount)
    {
        $data = $request->validate([
            'amount' => ['required', 'numeric', 'not_in:0', 'between:-'.self::AMOUNT_LIMIT.','.self::AMOUNT_LIMIT],
            'reason' => ['required', 'string', 'max:200'],
        ]);

        $this->accounts->adjust($moneyAccount, $data['amount'], $data['reason'], $request->user()?->id);

        return redirect()->route('accounts.show', $moneyAccount)->with('success', __('Correction recorded.'));
    }

    private function accountRules(?MoneyAccount $account = null): array
    {
        return [
            'name' => ['required', 'string', 'max:100', Rule::unique('money_accounts', 'name')->ignore($account?->id)],
            'type' => ['required', Rule::in(array_keys(MoneyAccount::TYPES))],
            'opening_balance' => ['required', 'numeric', 'between:-'.self::AMOUNT_LIMIT.','.self::AMOUNT_LIMIT],
            'methods' => ['nullable', 'array'],
            'methods.*' => ['string', Rule::in(array_keys(MoneyAccount::METHODS))],
        ];
    }

    private function accountData(Request $request, array $validated): array
    {
        return $validated + ['is_active' => $request->boolean('is_active')];
    }
}
