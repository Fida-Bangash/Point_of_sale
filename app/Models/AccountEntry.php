<?php

namespace App\Models;

use App\Models\Concerns\Syncable;
use App\Models\Concerns\TracksOrigin;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/**
 * One manual money movement on an account. `amount` is signed: positive = money in, negative = out.
 * Rows are append-only. A mistake is fixed with a correction entry, never by editing.
 */
#[Fillable([
    'money_account_id', 'user_id', 'type', 'amount', 'transfer_uuid', 'category', 'note', 'entry_date',
])]
class AccountEntry extends Model
{
    use Syncable, TracksOrigin;

    public const TRANSFER_IN  = 'transfer_in';
    public const TRANSFER_OUT = 'transfer_out';
    public const EXPENSE      = 'expense';
    public const ADJUSTMENT   = 'adjustment';
    public const SUPPLIER_PAYMENT = 'supplier_payment';   // negative: paid to a supplier
    public const SUPPLIER_REFUND  = 'supplier_refund';    // positive: a supplier paid back for returned goods
    public const JOURNAL          = 'journal';            // accounting voucher, scheme claim or cheque (category says which)

    public const TYPE_LABELS = [
        self::TRANSFER_IN  => 'Transfer in',
        self::TRANSFER_OUT => 'Transfer out',
        self::EXPENSE      => 'Expense',
        self::ADJUSTMENT   => 'Correction',
        self::SUPPLIER_PAYMENT => 'Supplier payment',
        self::SUPPLIER_REFUND  => 'Supplier refund',
        self::JOURNAL          => 'Accounting entry',
    ];

    /** Matches 'account_entries' in the server's sync.append_only. */
    public const APPEND_ONLY = true;

    public const SYNC_COLUMNS = ['type', 'amount', 'transfer_uuid', 'category', 'note', 'entry_date'];

    public function syncRelations(): array
    {
        return [
            'money_account_id' => [MoneyAccount::class, 'money_account_uuid'],
            'user_id'          => [User::class, 'user_uuid'],
        ];
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('An account entry cannot be edited.'));
        static::deleting(fn () => throw new LogicException('An account entry cannot be deleted.'));
    }

    protected function casts(): array
    {
        return [
            'amount'     => 'decimal:2',
            'entry_date' => 'datetime',
        ];
    }

    public function typeLabel(): string
    {
        return self::TYPE_LABELS[$this->type] ?? ucfirst((string) $this->type);
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(MoneyAccount::class, 'money_account_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
