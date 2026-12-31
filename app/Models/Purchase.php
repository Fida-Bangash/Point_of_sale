<?php

namespace App\Models;

use App\Models\Concerns\Syncable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/** Stock bought from a supplier. Written once by PurchaseService and never changed: correcting it
 * writes a new purchase and a PurchaseVoid for this one. */
#[Fillable([
    'purchase_no', 'supplier_id', 'user_id', 'bill_no', 'subtotal', 'discount', 'total', 'paid',
    'money_account_id', 'note', 'purchased_at',
])]
class Purchase extends Model
{
    use Syncable;

    public const SYNC_COLUMNS = ['purchase_no', 'bill_no', 'subtotal', 'discount', 'total', 'paid', 'note', 'purchased_at'];

    public function syncRelations(): array
    {
        return [
            'supplier_id' => [Supplier::class, 'supplier_uuid'],
            'user_id' => [User::class, 'user_uuid'],
            'money_account_id' => [MoneyAccount::class, 'money_account_uuid'],
        ];
    }

    protected function requiredSyncParents(): array
    {
        return ['supplier_id'];
    }

    protected function casts(): array
    {
        return [
            'subtotal' => 'decimal:2', 'discount' => 'decimal:2', 'total' => 'decimal:2', 'paid' => 'decimal:2',
            'purchased_at' => 'datetime', 'voided_at' => 'datetime',
        ];
    }

    public function items(): HasMany
    {
        return $this->hasMany(PurchaseItem::class);
    }

    public function returns(): HasMany
    {
        return $this->hasMany(PurchaseReturn::class);
    }

    /** Why this purchase no longer counts (cancelled or replaced), if so. */
    public function void(): HasOne
    {
        return $this->hasOne(PurchaseVoid::class);
    }

    /** The void of the wrong purchase that this one took the place of. */
    public function corrects(): HasOne
    {
        return $this->hasOne(PurchaseVoid::class, 'replaced_by_id');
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

    /** Purchases that count: not cancelled and not replaced by a corrected one. */
    public function scopeValid(Builder $query): void
    {
        $query->whereNull('purchases.voided_at');
    }

    /** What was left unpaid at the time of the purchase (it went on the supplier's account). */
    public function due(): float
    {
        return round(max((float) $this->total - (float) $this->paid, 0), 2) + 0.0;
    }

    public function returnedTotal(): float
    {
        return round((float) $this->returns()->sum('total'), 2) + 0.0;
    }
}
