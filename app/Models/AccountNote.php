<?php

namespace App\Models;

use App\Models\Concerns\Syncable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/**
 * A credit or debit note. It changes an account without goods or money moving:
 *  customer credit note: the customer owes less (price difference, damaged item kept, goodwill)
 *  customer debit note:  the customer owes more (a charge missed on a bill)
 *  supplier debit note:  the shop owes the supplier less (short supply, rate difference)
 *  supplier credit note: the shop owes the supplier more
 * Written once; a mistake is undone by the opposite note.
 */
#[Fillable(['note_no', 'kind', 'party', 'customer_id', 'supplier_id', 'amount', 'reason', 'reference', 'user_id', 'note_date'])]
class AccountNote extends Model
{
    use Syncable;

    public const APPEND_ONLY = true;

    public const SYNC_COLUMNS = ['note_no', 'kind', 'party', 'amount', 'reason', 'reference', 'note_date'];

    public function syncRelations(): array
    {
        return [
            'customer_id' => [Customer::class, 'customer_uuid'],
            'supplier_id' => [Supplier::class, 'supplier_uuid'],
            'user_id' => [User::class, 'user_uuid'],
        ];
    }

    protected function optionalSyncParents(): array
    {
        return ['customer_id', 'supplier_id'];
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('A credit / debit note cannot be changed. Issue the opposite note instead.'));
        static::deleting(fn () => throw new LogicException('A credit / debit note cannot be deleted. Issue the opposite note instead.'));
    }

    protected function casts(): array
    {
        return ['amount' => 'decimal:2', 'note_date' => 'datetime'];
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function partyName(): string
    {
        return $this->party === 'customer' ? ($this->customer?->name ?? '-') : ($this->supplier?->name ?? '-');
    }

    public function title(): string
    {
        return $this->kind === 'credit' ? __('CREDIT NOTE') : __('DEBIT NOTE');
    }

    /** What it does to the account, in plain words. */
    public function effectText(): string
    {
        return match ($this->party.'.'.$this->kind) {
            'customer.credit' => __('The customer owes less'),
            'customer.debit' => __('The customer owes more'),
            'supplier.debit' => __('You owe the supplier less'),
            default => __('You owe the supplier more'),
        };
    }
}
