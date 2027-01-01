<?php

namespace App\Models;

use App\Models\Concerns\Syncable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Goods sent back to the supplier from one purchase. */
#[Fillable([
    'return_no', 'purchase_id', 'supplier_id', 'user_id', 'total', 'refund', 'money_account_id', 'reason', 'note', 'returned_at',
])]
class PurchaseReturn extends Model
{
    use Syncable;

    public const SYNC_COLUMNS = ['return_no', 'total', 'refund', 'reason', 'note', 'returned_at'];

    /** Why the goods went back. */
    public const REASONS = [
        'damaged' => 'Damaged / broken',
        'extra' => 'Extra (more than ordered)',
        'wrong_item' => 'Wrong item',
        'expired' => 'Expired / near expiry',
        'other' => 'Other',
    ];

    public function reasonLabel(): string
    {
        return __(self::REASONS[$this->reason] ?? self::REASONS['other']);
    }

    public function syncRelations(): array
    {
        return [
            'purchase_id' => [Purchase::class, 'purchase_uuid'],
            'supplier_id' => [Supplier::class, 'supplier_uuid'],
            'user_id' => [User::class, 'user_uuid'],
            'money_account_id' => [MoneyAccount::class, 'money_account_uuid'],
        ];
    }

    protected function requiredSyncParents(): array
    {
        return ['purchase_id', 'supplier_id'];
    }

    protected function casts(): array
    {
        return ['total' => 'decimal:2', 'refund' => 'decimal:2', 'returned_at' => 'datetime'];
    }

    public function items(): HasMany
    {
        return $this->hasMany(PurchaseReturnItem::class);
    }

    public function purchase(): BelongsTo
    {
        return $this->belongsTo(Purchase::class);
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(MoneyAccount::class, 'money_account_id');
    }
}
