<?php

namespace App\Models;

use App\Models\Concerns\Syncable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['purchase_order_id', 'product_id', 'product_name', 'quantity', 'unit_cost', 'line_total', 'received_quantity'])]
class PurchaseOrderItem extends Model
{
    use Syncable;

    public const SYNC_COLUMNS = ['product_name', 'quantity', 'unit_cost', 'line_total', 'received_quantity'];

    public function syncRelations(): array
    {
        return [
            'purchase_order_id' => [PurchaseOrder::class, 'purchase_order_uuid'],
            'product_id'        => [Product::class, 'product_uuid'],
        ];
    }

    protected function requiredSyncParents(): array
    {
        return ['purchase_order_id', 'product_id'];
    }

    protected function optionalSyncParents(): array
    {
        return ['product_id'];
    }

    protected function casts(): array
    {
        return ['quantity' => 'decimal:3', 'unit_cost' => 'decimal:2', 'line_total' => 'decimal:2', 'received_quantity' => 'decimal:3'];
    }

    public function order(): BelongsTo { return $this->belongsTo(PurchaseOrder::class, 'purchase_order_id'); }
    public function product(): BelongsTo { return $this->belongsTo(Product::class); }

    /** Still to come. */
    public function remaining(): float
    {
        return max(round((float) $this->quantity - (float) $this->received_quantity, 3), 0) + 0.0;
    }
}
