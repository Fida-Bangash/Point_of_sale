<?php

namespace App\Models;

use App\Models\Concerns\Syncable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'quotation_no', 'user_id', 'customer_id', 'sale_id', 'customer_name',
    'subtotal', 'discount', 'total', 'status', 'valid_until', 'note',
    'quoted_at', 'converted_at',
])]
class Quotation extends Model
{
    use Syncable;

    public const STATUS_DRAFT     = 'draft';
    public const STATUS_SENT      = 'sent';
    public const STATUS_ACCEPTED  = 'accepted';
    public const STATUS_REJECTED  = 'rejected';
    public const STATUS_CONVERTED = 'converted';

    public const STATUSES = [
        self::STATUS_DRAFT     => 'Draft',
        self::STATUS_SENT      => 'Sent',
        self::STATUS_ACCEPTED  => 'Accepted',
        self::STATUS_REJECTED  => 'Rejected',
        self::STATUS_CONVERTED => 'Converted',
    ];

    /** Statuses a user may set by hand. "Converted" is only set by the conversion itself. */
    public const MANUAL_STATUSES = [
        self::STATUS_DRAFT, self::STATUS_SENT, self::STATUS_ACCEPTED, self::STATUS_REJECTED,
    ];

    /** Statuses in which a quotation is still "alive" (it can expire or be converted). */
    public const OPEN_STATUSES = [
        self::STATUS_DRAFT, self::STATUS_SENT, self::STATUS_ACCEPTED,
    ];

    public const SYNC_COLUMNS = [
        'quotation_no', 'customer_name', 'subtotal', 'discount', 'total',
        'status', 'valid_until', 'note', 'quoted_at', 'converted_at',
    ];

    public function syncRelations(): array
    {
        return [
            'user_id'     => [User::class, 'user_uuid'],
            'customer_id' => [Customer::class, 'customer_uuid'],
            'sale_id'     => [Sale::class, 'sale_uuid'],
        ];
    }

    protected function casts(): array
    {
        return [
            'subtotal'     => 'decimal:2',
            'discount'     => 'decimal:2',
            'total'        => 'decimal:2',
            'valid_until'  => 'date',
            'quoted_at'    => 'datetime',
            'converted_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function sale(): BelongsTo
    {
        return $this->belongsTo(Sale::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(QuotationItem::class);
    }

    /** An open quotation whose validity date has passed. Expiry is computed, never stored. */
    public function isExpired(): bool
    {
        return in_array($this->status, self::OPEN_STATUSES, true)
            && $this->valid_until !== null
            && $this->valid_until->lt(today());
    }

    public function isEditable(): bool
    {
        return $this->status !== self::STATUS_CONVERTED;
    }

    public function isConvertible(): bool
    {
        return in_array($this->status, self::OPEN_STATUSES, true) && ! $this->isExpired();
    }

    /** The status as shown to the user ("expired" overrides an open status). */
    public function displayStatus(): string
    {
        return $this->isExpired() ? 'expired' : $this->status;
    }

    public function statusLabel(): string
    {
        return $this->displayStatus() === 'expired'
            ? 'Expired'
            : (self::STATUSES[$this->status] ?? ucfirst($this->status));
    }

    /** Bootstrap badge colour for the status */
    public function statusBadgeClass(): string
    {
        return match ($this->displayStatus()) {
            self::STATUS_SENT      => 'bg-info',
            self::STATUS_ACCEPTED  => 'bg-primary',
            self::STATUS_CONVERTED => 'bg-success',
            self::STATUS_REJECTED  => 'bg-danger',
            'expired'              => 'bg-warning',
            default                => 'bg-secondary',
        };
    }
}