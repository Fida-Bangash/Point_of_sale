<?php

namespace App\Models;

use App\Models\Concerns\Syncable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'purchase_return_id', 'purchase_item_id', 'product_id', 'product_name', 'quantity', 'unit_cost', 'line_total',
])]
class PurchaseReturnItem extends Model
{
    use Syncable;

    public const SYNC_COLUMNS = ['product_name', 'quantity', 'unit_cost', 'line_total'];

    public function syncRelations(): array
    {
        return [
            'purchase_return_id' => [PurchaseReturn::class, 'purchase_return_uuid'],
            'purchase_item_id'   => [PurchaseItem::class, 'purchase_item_uuid'],
            'product_id'         => [Product::class, 'product_uuid'],
        ];
    }

    protected function requiredSyncParents(): array
    {
        return ['purchase_return_id', 'purchase_item_id', 'product_id'];
    }

    protected function optionalSyncParents(): array
    {
        return ['product_id'];
    }

    protected function casts(): array
    {
        return ['quantity' => 'decimal:3', 'unit_cost' => 'decimal:2', 'line_total' => 'decimal:2'];
    }

    public function purchaseReturn(): BelongsTo { return $this->belongsTo(PurchaseReturn::class); }
    public function purchaseItem(): BelongsTo { return $this->belongsTo(PurchaseItem::class); }
    public function product(): BelongsTo { return $this->belongsTo(Product::class); }
}
