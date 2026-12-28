<?php

namespace App\Http\Controllers;

use App\Models\AccountNote;
use App\Models\Cheque;
use App\Models\Customer;
use App\Models\MoneyAccount;
use App\Models\ShopSetting;
use App\Models\Supplier;
use App\Services\NoteChequeService;
use App\Support\DeviceIdentity;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Credit / debit notes and the cheque register. */
class NoteChequeController extends Controller
{
    public function __construct(private readonly NoteChequeService $service)
    {
    }

    // ------------------------------------------------------------------ notes

    public function notes(Request $request)
    {
        $f = $request->validate(['party' => ['nullable', Rule::in(['customer', 'supplier'])], 'kind' => ['nullable', Rule::in(['credit', 'debit'])]]);

        return view('pages.account-notes', [
            'notes'     => AccountNote::query()->with(['customer:id,name', 'supplier:id,name', 'user:id,name'])
                ->when($f['party'] ?? null, fn ($q, $p) => $q->where('party', $p))
                ->when($f['kind'] ?? null, fn ($q, $k) => $q->where('kind', $k))
                ->orderByDesc('note_date')->orderByDesc('id')->paginate(30)->withQueryString(),
            'filters'   => $f,
            'customers' => Customer::query()->orderBy('name')->get(['id', 'name', 'phone']),
            'suppliers' => Supplier::query()->orderBy('name')->get(['id', 'name']),
            'shop'      => ShopSetting::current(),
            'counterPc' => DeviceIdentity::isCounter(),
            'prefill'   => $request->only(['party', 'kind', 'customer_id', 'supplier_id']),
        ]);
    }

    public function storeNote(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'kind'        => ['required', Rule::in(['credit', 'debit'])],
            'party'       => ['required', Rule::in(['customer', 'supplier'])],
            'customer_id' => ['nullable', 'integer'],
            'supplier_id' => ['nullable', 'integer'],
            'amount'      => ['required', 'numeric', 'gt:0', 'max:9999999999.99'],
            'reason'      => ['required', 'string', 'max:500'],
            'reference'   => ['nullable', 'string', 'max:60'],
            'note_date'   => ['nullable', 'date_format:Y-m-d', 'before_or_equal:today'],
        ], ['reason.required' => 'Write why the note is issued.']);

        $note = $this->service->issueNote($data, $request->user()->id);

        return redirect()->route('account-notes.show', $note)->with('status', $note->title() . ' ' . $note->note_no . ' issued. ' . $note->effectText() . '.');
    }

    public function showNote(AccountNote $note)
    {
        return view('pages.account-note-show', ['note' => $note->load(['customer', 'supplier', 'user:id,name']), 'shop' => ShopSetting::current()]);
    }

    // ------------------------------------------------------------------ cheques

    public function cheques(Request $request)
    {
        $f = $request->validate([
            'status'    => ['nullable', Rule::in([...array_keys(Cheque::STATUSES), 'open', 'all'])],
            'direction' => ['nullable', Rule::in(['in', 'out'])],
        ]);
        $status = $f['status'] ?? 'open';

        $base = Cheque::query()->when($f['direction'] ?? null, fn ($q, $d) => $q->where('direction', $d));

        return view('pages.cheques', [
            'cheques'   => (clone $base)->with(['customer:id,name', 'supplier:id,name', 'account:id,name'])
                ->when($status === 'open', fn ($q) => $q->whereIn('status', [Cheque::PENDING, Cheque::DEPOSITED]))
                ->when(isset(Cheque::STATUSES[$status]), fn ($q) => $q->where('status', $status))
                ->orderBy($status === 'open' ? 'cheque_date' : 'status_at', $status === 'open' ? 'asc' : 'desc')->orderBy('id')
                ->paginate(50)->withQueryString(),
            'totals'    => [
                'in'      => (float) Cheque::query()->where('direction', 'in')->whereIn('status', [Cheque::PENDING, Cheque::DEPOSITED])->sum('amount'),
                'out'     => (float) Cheque::query()->where('direction', 'out')->where('status', Cheque::PENDING)->sum('amount'),
                'due'     => Cheque::query()->whereIn('status', [Cheque::PENDING, Cheque::DEPOSITED])->whereDate('cheque_date', '<=', today())->count(),
                'bounced' => Cheque::query()->where('status', Cheque::BOUNCED)->count(),
            ],
            'status'    => $status,
            'filters'   => $f,
            'customers' => Customer::query()->where('is_active', true)->orderBy('name')->get(['id', 'name', 'phone']),
            'suppliers' => Supplier::query()->orderBy('name')->get(['id', 'name']),
            'accounts'  => MoneyAccount::query()->where('is_active', true)->orderBy('id')->get(['id', 'name', 'type']),
            'shop'      => ShopSetting::current(),
            'counterPc' => DeviceIdentity::isCounter(),
        ]);
    }

    public function storeCheque(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'direction'        => ['required', Rule::in(['in', 'out'])],
            'party'            => ['required', Rule::in(['customer', 'supplier', 'other'])],
            'customer_id'      => ['nullable', 'integer'],
            'supplier_id'      => ['nullable', 'integer'],
            'party_name'       => ['nullable', 'string', 'max:255'],
            'cheque_no'        => ['required', 'string', 'max:40'],
            'bank_name'        => ['nullable', 'string', 'max:100'],
            'amount'           => ['required', 'numeric', 'gt:0', 'max:9999999999.99'],
            'cheque_date'      => ['required', 'date_format:Y-m-d'],
            'money_account_id' => ['nullable', 'integer'],
            'note'             => ['nullable', 'string', 'max:500'],
        ], ['cheque_no.required' => 'Write the cheque number.']);

        $cheque = $this->service->addCheque($data, $request->user()->id);

        return back()->with('status', 'Cheque #' . $cheque->cheque_no . ' added to the register. Nothing is counted until it clears.');
    }

    public function chequeStatus(Request $request, Cheque $cheque): RedirectResponse
    {
        $data = $request->validate([
            'status'           => ['required', Rule::in([Cheque::DEPOSITED, Cheque::CLEARED, Cheque::BOUNCED, Cheque::CANCELLED])],
            'money_account_id' => ['nullable', 'integer'],
        ]);

        $cheque = $this->service->setStatus($cheque, $data['status'], isset($data['money_account_id']) ? (int) $data['money_account_id'] : null, $request->user()->id);

        $msg = match ($cheque->status) {
            Cheque::CLEARED => 'Cheque #' . $cheque->cheque_no . ' cleared and counted' . ($cheque->party === 'customer' ? ' as the customer\'s payment.' : ($cheque->party === 'supplier' ? ' as a payment to the supplier.' : ' on the bank account.')),
            Cheque::BOUNCED => 'Cheque #' . $cheque->cheque_no . ' bounced. Nothing was counted; the balance is as it was.',
            default         => 'Cheque #' . $cheque->cheque_no . ' is now ' . strtolower($cheque->statusLabel()) . '.',
        };

        return back()->with('status', $msg);
    }
}
