<?php

namespace App\Models;

use App\Models\Concerns\Syncable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Stock bought from a supplier. Written once by PurchaseService; a mistake is corrected with a return. */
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
            'supplier_id'      => [Supplier::class, 'supplier_uuid'],
            'user_id'          => [User::class, 'user_uuid'],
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
            'purchased_at' => 'datetime',
        ];
    }

    public function items(): HasMany { return $this->hasMany(PurchaseItem::class); }
    public function returns(): HasMany { return $this->hasMany(PurchaseReturn::class); }
    public function supplier(): BelongsTo { return $this->belongsTo(Supplier::class); }
    public function user(): BelongsTo { return $this->belongsTo(User::class); }
    public function account(): BelongsTo { return $this->belongsTo(MoneyAccount::class, 'money_account_id'); }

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
