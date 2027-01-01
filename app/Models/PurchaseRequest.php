<?php

namespace App\Models;

use App\Models\Concerns\Syncable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A staff member asking for goods ("Rice is running out, please order 10 bags"). Any PC may write one. */
#[Fillable([
    'request_no', 'user_id', 'product_id', 'product_name', 'quantity', 'note', 'status', 'purchase_order_id',
    'handled_by', 'handled_at', 'reply', 'requested_at',
])]
class PurchaseRequest extends Model
{
    use Syncable;

    public const PENDING = 'pending';

    public const ORDERED = 'ordered';

    public const RECEIVED = 'received';

    public const REJECTED = 'rejected';

    public const STATUSES = [
        self::PENDING => 'Waiting',
        self::ORDERED => 'Ordered',
        self::RECEIVED => 'Arrived',
        self::REJECTED => 'Not ordered',
    ];

    public const SYNC_COLUMNS = ['request_no', 'product_name', 'quantity', 'note', 'status', 'handled_at', 'reply', 'requested_at'];

    public function syncRelations(): array
    {
        return [
            'user_id' => [User::class, 'user_uuid'],
            'product_id' => [Product::class, 'product_uuid'],
            'purchase_order_id' => [PurchaseOrder::class, 'purchase_order_uuid'],
            'handled_by' => [User::class, 'handled_by_uuid'],
        ];
    }

    protected function casts(): array
    {
        return ['quantity' => 'decimal:3', 'handled_at' => 'datetime', 'requested_at' => 'datetime'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(PurchaseOrder::class, 'purchase_order_id');
    }

    public function handler(): BelongsTo
    {
        return $this->belongsTo(User::class, 'handled_by');
    }

    public function statusLabel(): string
    {
        return __(self::STATUSES[$this->status] ?? ucfirst((string) $this->status));
    }

    public function statusClass(): string
    {
        return match ($this->status) {
            self::RECEIVED => 'bg-success',
            self::ORDERED => 'bg-info text-dark',
            self::REJECTED => 'bg-danger',
            default => 'bg-warning text-dark',
        };
    }
}
