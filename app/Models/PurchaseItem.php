<?php

namespace App\Models;

use App\Models\Concerns\Syncable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'purchase_id', 'product_id', 'product_name', 'quantity', 'unit_cost', 'line_total', 'previous_cost', 'selling_price', 'expiry_date',
])]
class PurchaseItem extends Model
{
    use Syncable;

    public const SYNC_COLUMNS = ['product_name', 'quantity', 'unit_cost', 'line_total', 'previous_cost', 'selling_price', 'expiry_date'];

    public function syncRelations(): array
    {
        return [
            'purchase_id' => [Purchase::class, 'purchase_uuid'],
            'product_id'  => [Product::class, 'product_uuid'],
        ];
    }

    /** A line is never stored without its purchase. The product may be gone for good: the name is kept. */
    protected function requiredSyncParents(): array
    {
        return ['purchase_id', 'product_id'];
    }

    protected function optionalSyncParents(): array
    {
        return ['product_id'];
    }

    protected function casts(): array
    {
        return [
            'quantity' => 'decimal:3', 'unit_cost' => 'decimal:2', 'line_total' => 'decimal:2',
            'previous_cost' => 'decimal:2', 'selling_price' => 'decimal:2', 'expiry_date' => 'date:Y-m-d',
        ];
    }

    public function purchase(): BelongsTo { return $this->belongsTo(Purchase::class); }
    public function product(): BelongsTo { return $this->belongsTo(Product::class); }
    public function returnItems(): HasMany { return $this->hasMany(PurchaseReturnItem::class); }

    public function returnedQuantity(): float
    {
        return round((float) $this->returnItems()->sum('quantity'), 3) + 0.0;
    }
}
