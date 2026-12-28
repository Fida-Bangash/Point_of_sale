<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A paused cart. It lives only in this PC's local database and is
 * deliberately NOT cloud-synced: two PCs could otherwise sell the same bill.
 * What the admin sees on other PCs is its HeldBillRecord.
 *
 * `items` is a snapshot, so a bill can still be matched to products by
 * uuid / barcode / sku if the catalog ever moves to a shared server.
 */
class HeldBill extends Model
{
    protected $fillable = [
        'uuid', 'user_id', 'customer_id', 'customer_name', 'discount', 'total', 'items', 'held_at', 'expires_at',
    ];

    protected function casts(): array
    {
        return [
            'items'      => 'array',
            'discount'   => 'decimal:2',
            'total'      => 'decimal:2',
            'held_at'    => 'datetime',
            'expires_at' => 'datetime',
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

    /** Users with the "see other users' held bills" permission see all of them; everyone else only their own. */
    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        return $user->can('held.view_all') ? $query : $query->where('user_id', $user->id);
    }

    public static function purgeExpired(): void
    {
        static::where('expires_at', '<', now())->get()->each(fn (self $bill) => $bill->finish(HeldBillRecord::EXPIRED));
    }

    /** Take the bill off the hold list and note how it ended, for the admin's Held Bills page. */
    public function finish(string $status, ?User $by = null, ?string $invoiceNo = null): void
    {
        $this->delete();
        HeldBillRecord::close($this->uuid, $status, $by, $invoiceNo);
    }
}