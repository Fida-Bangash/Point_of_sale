<?php

namespace App\Services;

use App\Models\AccountNote;
use App\Models\Cheque;
use App\Models\Customer;
use App\Models\CustomerLedger;
use App\Models\MoneyAccount;
use App\Models\Supplier;
use App\Models\SupplierLedger;
use App\Support\DeviceIdentity;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Credit / debit notes (account changes without goods or money) and the cheque register. */
class NoteChequeService
{
    public function __construct(
        private readonly LedgerService $ledger,
        private readonly PurchaseService $purchases,
        private readonly AccountService $accounts,
    ) {}

    // ------------------------------------------------------------------ credit / debit notes

    /** @param array{kind:string, party:string, customer_id?:?int, supplier_id?:?int, amount:mixed, reason:string, reference?:?string, note_date?:?string} $data */
    public function issueNote(array $data, ?int $userId): AccountNote
    {
        $this->assertOffice();

        $amount = round((float) ($data['amount'] ?? 0), 2);
        $reason = trim((string) ($data['reason'] ?? ''));
        if ($amount <= 0) {
            throw ValidationException::withMessages(['amount' => __('Enter an amount greater than zero.')]);
        }
        if ($reason === '') {
            throw ValidationException::withMessages(['reason' => __('Write why the note is issued.')]);
        }

        $date = ! empty($data['note_date']) ? Carbon::parse($data['note_date'])->setTimeFrom(now()) : now();

        return DB::transaction(function () use ($data, $amount, $reason, $date, $userId) {
            $customer = $data['party'] === 'customer' ? Customer::query()->find((int) ($data['customer_id'] ?? 0)) : null;
            $supplier = $data['party'] === 'supplier' ? Supplier::query()->find((int) ($data['supplier_id'] ?? 0)) : null;

            if ($data['party'] === 'customer' && ! $customer) {
                throw ValidationException::withMessages(['customer_id' => __('Choose the customer.')]);
            }
            if ($data['party'] === 'supplier' && ! $supplier) {
                throw ValidationException::withMessages(['supplier_id' => __('Choose the supplier.')]);
            }

            $note = AccountNote::create([
                'note_no' => $this->nextNumber($data['kind'] === 'credit' ? 'CN' : 'DN', AccountNote::class, 'note_no'),
                'kind' => $data['kind'],
                'party' => $data['party'],
                'customer_id' => $customer?->id,
                'supplier_id' => $supplier?->id,
                'amount' => $amount,
                'reason' => mb_substr($reason, 0, 500),
                'reference' => ! empty($data['reference']) ? mb_substr(trim($data['reference']), 0, 60) : null,
                'user_id' => $userId,
                'note_date' => $date,
            ]);

            $text = ($data['kind'] === 'credit' ? 'Credit note ' : 'Debit note ').$note->note_no.': '.$reason;

            if ($customer) {
                // Credit note: the customer owes less. Debit note: owes more.
                CustomerLedger::create([
                    'customer_id' => $customer->id, 'type' => CustomerLedger::TYPE_ADJUSTMENT,
                    'amount' => $data['kind'] === 'credit' ? -$amount : $amount,
                    'ref_type' => 'account_note', 'ref_uuid' => $note->uuid, 'note' => mb_substr($text, 0, 500),
                    'user_id' => $userId, 'entry_date' => $date,
                ]);
            } else {
                // Debit note to a supplier: the shop owes less. Credit note from a supplier: owes more.
                SupplierLedger::create([
                    'supplier_id' => $supplier->id, 'user_id' => $userId, 'type' => SupplierLedger::TYPE_NOTE,
                    'amount' => $data['kind'] === 'debit' ? -$amount : $amount,
                    'ref_type' => 'account_note', 'ref_uuid' => $note->uuid, 'note' => mb_substr($text, 0, 500), 'entry_date' => $date,
                ]);
            }

            return $note;
        });
    }

    // ------------------------------------------------------------------ cheques

    /** @param array<string, mixed> $data */
    public function addCheque(array $data, ?int $userId): Cheque
    {
        $this->assertOffice();

        $party = $data['party'];
        $customer = $party === 'customer' ? Customer::query()->find((int) ($data['customer_id'] ?? 0)) : null;
        $supplier = $party === 'supplier' ? Supplier::query()->find((int) ($data['supplier_id'] ?? 0)) : null;

        if ($party === 'customer' && ! $customer) {
            throw ValidationException::withMessages(['customer_id' => __('Choose the customer who gave the cheque.')]);
        }
        if ($party === 'supplier' && ! $supplier) {
            throw ValidationException::withMessages(['supplier_id' => __('Choose the supplier the cheque is for.')]);
        }
        if ($party === 'other' && trim((string) ($data['party_name'] ?? '')) === '') {
            throw ValidationException::withMessages(['party_name' => __('Write who the cheque is from / to.')]);
        }
        if ($party === 'customer' && $data['direction'] !== 'in') {
            throw ValidationException::withMessages(['direction' => __('A customer cheque is one you receive.')]);
        }
        if ($party === 'supplier' && $data['direction'] !== 'out') {
            throw ValidationException::withMessages(['direction' => __('A supplier cheque is one you issue.')]);
        }

        return Cheque::create([
            'direction' => $data['direction'],
            'cheque_no' => mb_substr(trim((string) $data['cheque_no']), 0, 40),
            'bank_name' => ! empty($data['bank_name']) ? mb_substr(trim($data['bank_name']), 0, 100) : null,
            'amount' => round((float) $data['amount'], 2),
            'cheque_date' => $data['cheque_date'],
            'party' => $party,
            'customer_id' => $customer?->id,
            'supplier_id' => $supplier?->id,
            'party_name' => $customer?->name ?? $supplier?->name ?? mb_substr(trim((string) ($data['party_name'] ?? '')), 0, 255),
            'money_account_id' => ! empty($data['money_account_id']) ? (int) $data['money_account_id'] : null,
            'status' => Cheque::PENDING,
            'status_at' => now(),
            'note' => ! empty($data['note']) ? mb_substr(trim($data['note']), 0, 500) : null,
            'user_id' => $userId,
        ]);
    }

    /**
     * Move a cheque on. Only "cleared" counts money: the customer's payment, the supplier's payment,
     * or (anyone else) an entry on the bank account.
     */
    public function setStatus(Cheque $cheque, string $status, ?int $accountId, ?int $userId): Cheque
    {
        $this->assertOffice();

        return DB::transaction(function () use ($cheque, $status, $accountId, $userId) {
            $cheque = Cheque::query()->lockForUpdate()->findOrFail($cheque->id);

            if (! $cheque->isOpen()) {
                throw ValidationException::withMessages(['status' => __('This cheque is already :status_label.', ['status_label' => strtolower($cheque->statusLabel())])]);
            }
            if (! in_array($status, [Cheque::DEPOSITED, Cheque::CLEARED, Cheque::BOUNCED, Cheque::CANCELLED], true)) {
                throw ValidationException::withMessages(['status' => __('Choose what happened to the cheque.')]);
            }
            if ($status === Cheque::DEPOSITED && $cheque->direction !== 'in') {
                throw ValidationException::withMessages(['status' => __('Only a cheque you received is deposited.')]);
            }

            $accountId ??= $cheque->money_account_id;
            $posted = null;

            if ($status === Cheque::CLEARED) {
                $text = 'Cheque #'.$cheque->cheque_no.($cheque->bank_name ? ' ('.$cheque->bank_name.')' : '');

                if ($cheque->party === 'customer') {
                    // A customer payment by bank: into the cheque's own bank, or else the account that takes bank transfers
                    $own = MoneyAccount::query()->find((int) $accountId)?->ownMethod();
                    $method = $own !== null && array_key_exists($own, MoneyAccount::payable()) ? $own : 'bank';
                    $posted = $this->ledger->receivePayment($cheque->customer, $cheque->amount, $text, $userId, now(), $method)->uuid;
                } else {
                    $account = MoneyAccount::query()->find((int) $accountId);
                    if (! $account) {
                        throw ValidationException::withMessages(['money_account_id' => __('Choose the bank account of the cheque.')]);
                    }

                    $posted = $cheque->party === 'supplier'
                        ? $this->purchases->pay($cheque->supplier, $cheque->amount, $account->id, $text, $userId)->uuid
                        : $this->accounts->journalEntry(
                            $account, $cheque->direction === 'in' ? (float) $cheque->amount : -(float) $cheque->amount,
                            'Cheque', $text.' '.($cheque->direction === 'in' ? 'from ' : 'to ').$cheque->party_name, $cheque->uuid, $userId,
                        )->uuid;
                }
            }

            $cheque->update([
                'status' => $status,
                'status_at' => now(),
                'money_account_id' => $accountId,
                'posted_uuid' => $posted,
            ]);

            return $cheque;
        });
    }

    // ------------------------------------------------------------------ helpers

    public function assertOffice(): void
    {
        if (DeviceIdentity::isCounter()) {
            throw ValidationException::withMessages(['amount' => __('This is done on the office PC.')]);
        }
    }

    private function nextNumber(string $prefix, string $model, string $column): string
    {
        $base = $prefix.'-'.DeviceIdentity::tag().now()->format('Ymd').'-';
        $last = $model::query()->where($column, 'like', $base.'%')->orderByDesc($column)->value($column);

        return $base.str_pad((string) ($last ? ((int) substr($last, strlen($base))) + 1 : 1), 4, '0', STR_PAD_LEFT);
    }
}
