<?php

namespace App\Models;

use App\Models\Concerns\Syncable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * What the shop asked a supplier to bring. It changes no stock and no account: that happens when the
 * goods arrive and are saved as a purchase ("Receive goods"), which also marks the order received.
 */
#[Fillable(['order_no', 'supplier_id', 'user_id', 'status', 'expected_on', 'total', 'note', 'ordered_at', 'closed_at'])]
class PurchaseOrder extends Model
{
    use Syncable;

    public const OPEN = 'open';

    public const PARTIAL = 'partial';

    public const RECEIVED = 'received';

    public const CANCELLED = 'cancelled';

    public const STATUSES = [
        self::OPEN => 'Waiting',
        self::PARTIAL => 'Partly received',
        self::RECEIVED => 'Received',
        self::CANCELLED => 'Cancelled',
    ];

    public const SYNC_COLUMNS = ['order_no', 'status', 'expected_on', 'total', 'note', 'ordered_at', 'closed_at'];

    public function syncRelations(): array
    {
        return [
            'supplier_id' => [Supplier::class, 'supplier_uuid'],
            'user_id' => [User::class, 'user_uuid'],
        ];
    }

    protected function requiredSyncParents(): array
    {
        return ['supplier_id'];
    }

    protected function casts(): array
    {
        return [
            'total' => 'decimal:2', 'expected_on' => 'date', 'ordered_at' => 'datetime', 'closed_at' => 'datetime',
        ];
    }

    public function items(): HasMany
    {
        return $this->hasMany(PurchaseOrderItem::class);
    }

    public function requests(): HasMany
    {
        return $this->hasMany(PurchaseRequest::class);
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function isOpen(): bool
    {
        return in_array($this->status, [self::OPEN, self::PARTIAL], true);
    }

    /** Nothing has arrived yet, so the order may still be changed. */
    public function isEditable(): bool
    {
        return $this->status === self::OPEN;
    }

    public function isLate(): bool
    {
        return $this->isOpen() && $this->expected_on !== null && $this->expected_on->lt(today());
    }

    public function statusLabel(): string
    {
        return __(self::STATUSES[$this->status] ?? ucfirst((string) $this->status));
    }

    public function statusClass(): string
    {
        return match ($this->status) {
            self::RECEIVED => 'bg-success',
            self::CANCELLED => 'bg-danger',
            self::PARTIAL => 'bg-info text-dark',
            default => $this->isLate() ? 'bg-danger' : 'bg-warning text-dark',
        };
    }
}
