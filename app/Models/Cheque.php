<?php

namespace App\Models;

use App\Models\Concerns\Syncable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A cheque received (from a customer or anyone) or issued (to a supplier or anyone). Nothing is counted
 * until it clears: then the customer's payment, the supplier's payment or the bank entry is written.
 */
#[Fillable([
    'direction', 'cheque_no', 'bank_name', 'amount', 'cheque_date', 'party', 'customer_id', 'supplier_id', 'party_name',
    'money_account_id', 'status', 'status_at', 'posted_uuid', 'note', 'user_id',
])]
class Cheque extends Model
{
    use Syncable;

    public const PENDING = 'pending';

    public const DEPOSITED = 'deposited';

    public const CLEARED = 'cleared';

    public const BOUNCED = 'bounced';

    public const CANCELLED = 'cancelled';

    public const STATUSES = [
        self::PENDING => 'In hand',
        self::DEPOSITED => 'Deposited',
        self::CLEARED => 'Cleared',
        self::BOUNCED => 'Bounced',
        self::CANCELLED => 'Cancelled',
    ];

    public const SYNC_COLUMNS = [
        'direction', 'cheque_no', 'bank_name', 'amount', 'cheque_date', 'party', 'party_name', 'status', 'status_at', 'posted_uuid', 'note',
    ];

    public function syncRelations(): array
    {
        return [
            'customer_id' => [Customer::class, 'customer_uuid'],
            'supplier_id' => [Supplier::class, 'supplier_uuid'],
            'money_account_id' => [MoneyAccount::class, 'money_account_uuid'],
            'user_id' => [User::class, 'user_uuid'],
        ];
    }

    protected function optionalSyncParents(): array
    {
        return ['customer_id', 'supplier_id', 'money_account_id'];
    }

    protected function casts(): array
    {
        return ['amount' => 'decimal:2', 'cheque_date' => 'date', 'status_at' => 'datetime'];
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(MoneyAccount::class, 'money_account_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function isOpen(): bool
    {
        return in_array($this->status, [self::PENDING, self::DEPOSITED], true);
    }

    public function isDue(): bool
    {
        return $this->isOpen() && $this->cheque_date->lte(today());
    }

    public function partyLabel(): string
    {
        return match ($this->party) {
            'customer' => $this->customer?->name ?? $this->party_name ?? '-',
            'supplier' => $this->supplier?->name ?? $this->party_name ?? '-',
            default => $this->party_name ?? '-',
        };
    }

    public function statusLabel(): string
    {
        return __(self::STATUSES[$this->status] ?? $this->status);
    }

    public function statusClass(): string
    {
        return match ($this->status) {
            self::CLEARED => 'bg-success',
            self::BOUNCED => 'bg-danger',
            self::CANCELLED => 'bg-secondary',
            self::DEPOSITED => 'bg-info text-dark',
            default => $this->isDue() ? 'bg-warning text-dark' : 'bg-light text-dark border',
        };
    }
}
