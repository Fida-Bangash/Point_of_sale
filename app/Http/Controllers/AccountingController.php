<?php

namespace App\Http\Controllers;

use App\Models\JournalEntry;
use App\Models\LedgerHead;
use App\Models\MoneyAccount;
use App\Models\ShopSetting;
use App\Services\AccountingService;
use App\Services\CustomerReportService;
use App\Services\ProfitLossService;
use App\Support\DeviceIdentity;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Accounting heads, entries (vouchers) and the balance sheet. */
class AccountingController extends Controller
{
    public function __construct(private readonly AccountingService $accounting)
    {
    }

    public function index(Request $request)
    {
        $f = $request->validate(['head' => ['nullable', 'integer']]);

        $entries = JournalEntry::query()->with(['debitHead:id,name', 'creditHead:id,name', 'account:id,name', 'user:id,name'])
            ->when($f['head'] ?? null, fn ($q, $id) => $q->where(fn ($w) => $w->where('debit_head_id', $id)->orWhere('credit_head_id', $id)))
            ->orderByDesc('entry_date')->orderByDesc('id')->paginate(30)->withQueryString();

        return view('pages.accounting', [
            'heads'     => $this->accounting->heads(),
            'entries'   => $entries,
            'reversed'  => JournalEntry::query()->whereNotNull('reverses_uuid')->pluck('reverses_uuid')->all(),
            'accounts'  => MoneyAccount::query()->where('is_active', true)->orderBy('id')->get(['id', 'name']),
            'editHead'  => $request->integer('edit_head') ? LedgerHead::find($request->integer('edit_head')) : null,
            'filterHead'=> $f['head'] ?? null,
            'shop'      => ShopSetting::current(),
            'counterPc' => DeviceIdentity::isCounter(),
        ]);
    }

    public function storeHead(Request $request): RedirectResponse
    {
        $this->accounting->assertOffice();
        LedgerHead::create($this->headData($request));

        return back()->with('status', 'Head added.');
    }

    public function updateHead(Request $request, LedgerHead $head): RedirectResponse
    {
        $this->accounting->assertOffice();
        $head->update($this->headData($request));

        return redirect()->route('accounting')->with('status', 'Head updated.');
    }

    public function storeEntry(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'kind'             => ['required', Rule::in(array_keys(JournalEntry::KINDS))],
            'amount'           => ['required', 'numeric', 'gt:0', 'max:99999999999.99'],
            'debit_head_id'    => ['nullable', 'integer'],
            'credit_head_id'   => ['nullable', 'integer'],
            'money_account_id' => ['nullable', 'integer'],
            'description'      => ['nullable', 'string', 'max:500'],
            'entry_date'       => ['nullable', 'date_format:Y-m-d', 'before_or_equal:today'],
        ]);

        $entry = $this->accounting->record($data, $request->user()->id);

        return back()->with('status', 'Entry ' . $entry->entry_no . ' saved.');
    }

    public function reverse(Request $request, JournalEntry $entry): RedirectResponse
    {
        $new = $this->accounting->reverse($entry, $request->user()->id);

        return back()->with('status', $entry->entry_no . ' reversed by ' . $new->entry_no . '.');
    }

    public function balanceSheet(Request $request, CustomerReportService $customers, ProfitLossService $profitLoss)
    {
        $f = $request->validate([
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to'   => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
        ]);
        $from = $f['from'] ?? now()->startOfYear()->toDateString();
        $to   = $f['to'] ?? now()->toDateString();

        return view('pages.balance-sheet', [
            'b'       => $this->accounting->balanceSheet($customers, $profitLoss, $from, $to),
            'filters' => ['from' => $from, 'to' => $to],
            'shop'    => ShopSetting::current(),
        ]);
    }

    private function headData(Request $request): array
    {
        $data = $request->validate([
            'name'            => ['required', 'string', 'max:100'],
            'type'            => ['required', Rule::in(array_keys(LedgerHead::TYPES))],
            'opening_balance' => ['nullable', 'numeric', 'min:-99999999999', 'max:99999999999'],
            'note'            => ['nullable', 'string', 'max:255'],
        ]);
        $data['opening_balance'] = round((float) ($data['opening_balance'] ?? 0), 2);
        $data['is_active']       = $request->has('is_active') ? $request->boolean('is_active') : true;

        return $data;
    }
}
