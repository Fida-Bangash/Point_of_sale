<?php

namespace App\Http\Controllers;

use App\Models\MoneyAccount;
use App\Models\Purchase;
use App\Models\PurchaseReturn;
use App\Models\ShopSetting;
use App\Models\Supplier;
use App\Models\SupplierLedger;
use App\Services\PurchaseService;
use App\Support\DeviceIdentity;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Suppliers and their ledger (what the shop owes them). Only the office PC adds or edits suppliers:
 * a counter PC never uploads them, so a change made there would never reach the other PCs.
 */
class SupplierController extends Controller
{
    public function index(Request $request)
    {
        $suppliers = Supplier::query()
            ->withSum('ledger as balance', 'amount')
            ->orderByDesc('is_active')
            ->orderBy('name')
            ->get();

        return view('pages.suppliers', [
            'suppliers' => $suppliers,
            'shop'      => ShopSetting::current(),
            'canManage' => $this->canManage($request),
            'counterPc' => DeviceIdentity::isCounter(),
        ]);
    }

    public function store(Request $request)
    {
        $this->assertOfficePc();
        $this->prepare($request);

        $data    = $request->validate($this->rules(), $this->messages());
        $opening = round((float) ($data['opening_balance'] ?? 0), 2);

        DB::transaction(function () use ($data, $opening, $request) {
            $supplier = Supplier::create(Arr::except($data, ['opening_balance']));

            // The opening balance is the first ledger line, so the ledger stays the only source of the balance.
            if ($opening > 0) {
                SupplierLedger::create([
                    'supplier_id' => $supplier->id,
                    'user_id'     => $request->user()->id,
                    'type'        => SupplierLedger::TYPE_OPENING,
                    'amount'      => $opening,
                    'note'        => 'Opening balance',
                    'entry_date'  => now(),
                ]);
            }
        });

        return back()->with('status', 'Supplier added.');
    }

    public function update(Request $request, Supplier $supplier)
    {
        $this->assertOfficePc();
        $this->prepare($request);

        $data = $request->validate($this->rules($supplier), $this->messages());

        // The balance is never edited here: it only changes through the ledger.
        $supplier->update($data);

        return back()->with('status', 'Supplier updated.');
    }

    /** The supplier's account: every line with the running balance, newest first. */
    public function ledger(Request $request, Supplier $supplier)
    {
        $running = 0.0;

        $rows = $supplier->ledger()
            ->with('user:id,name')
            ->orderBy('entry_date')
            ->orderBy('id')
            ->get()
            ->map(function (SupplierLedger $entry) use (&$running) {
                $running = round($running + (float) $entry->amount, 2);

                return ['entry' => $entry, 'balance' => $running];
            });

        return view('pages.supplier-ledger', [
            'supplier'  => $supplier,
            'rows'      => $rows->reverse()->values(),
            'balance'   => $running + 0.0,
            'shop'      => ShopSetting::current(),
            'canPay'    => ! DeviceIdentity::isCounter() && $request->user()->can('suppliers.pay'),
            'canBuy'    => ! DeviceIdentity::isCounter() && $request->user()->can('purchases.manage') && $supplier->is_active,
            'accounts'  => MoneyAccount::query()->where('is_active', true)->orderBy('id')->get(['id', 'name']),
            // ledger line -> the purchase it belongs to (a return line opens the purchase it came from)
            'links'     => Purchase::query()->where('supplier_id', $supplier->id)->pluck('id', 'uuid')->all()
                + PurchaseReturn::query()->where('supplier_id', $supplier->id)->pluck('purchase_id', 'uuid')->all(),
        ]);
    }

    /** Pay the supplier from the till, the bank or a wallet. */
    public function pay(Request $request, Supplier $supplier, PurchaseService $purchases)
    {
        $data = $request->validate([
            'amount'           => ['required', 'numeric', 'gt:0', 'max:9999999999.99'],
            'money_account_id' => ['required', 'integer'],
            'note'             => ['nullable', 'string', 'max:200'],
        ], [
            'amount.gt'                 => 'Enter an amount greater than zero.',
            'money_account_id.required' => 'Choose the account the money comes from.',
        ]);

        $purchases->pay($supplier, $data['amount'], (int) $data['money_account_id'], $data['note'] ?? null, $request->user()->id);

        return back()->with('status', 'Payment saved. The supplier\'s balance and the money account are updated.');
    }

    private function assertOfficePc(): void
    {
        if (DeviceIdentity::isCounter()) {
            throw ValidationException::withMessages([
                'supplier' => 'Suppliers are added and edited on the office PC.',
            ]);
        }
    }

    private function canManage(Request $request): bool
    {
        return ! DeviceIdentity::isCounter() && $request->user()->can('suppliers.manage');
    }

    private function prepare(Request $request): void
    {
        $phone = Supplier::normalizePhone($request->input('phone'));

        $request->merge([
            'name'    => trim((string) $request->input('name')),
            'company' => $this->blankToNull($request->input('company')),
            'phone'   => $phone === '' ? null : $phone,
            'email'   => $this->blankToNull($request->input('email')),
            'address' => $this->blankToNull($request->input('address')),
            'city'    => $this->blankToNull($request->input('city')),
            'notes'   => $this->blankToNull($request->input('notes')),
        ]);
    }

    private function blankToNull(mixed $value): ?string
    {
        $value = trim((string) $value);

        return $value === '' ? null : $value;
    }

    private function rules(?Supplier $supplier = null): array
    {
        $rules = [
            'name'      => ['required', 'string', 'max:255'],
            'company'   => ['nullable', 'string', 'max:255'],
            'phone'     => [
                'nullable', 'regex:/^03\d{9}$/',
                Rule::unique('suppliers', 'phone')->ignore($supplier?->id),
            ],
            'email'     => ['nullable', 'email', 'max:255'],
            'address'   => ['nullable', 'string', 'max:500'],
            'city'      => ['nullable', 'string', 'max:100'],
            'is_active' => ['required', 'boolean'],
            'notes'     => ['nullable', 'string', 'max:500'],
        ];

        if ($supplier === null) {
            $rules['opening_balance'] = ['nullable', 'numeric', 'min:0', 'max:9999999999.99'];
        }

        return $rules;
    }

    private function messages(): array
    {
        return [
            'name.required'   => 'Enter the supplier\'s name.',
            'phone.regex'     => 'Phone number must be 11 digits and start with 03 (e.g. 03001234567).',
            'phone.unique'    => 'A supplier with this phone number already exists.',
            'email.email'     => 'Enter a valid email address.',
            'opening_balance.min' => 'The opening balance cannot be negative.',
        ];
    }
}
