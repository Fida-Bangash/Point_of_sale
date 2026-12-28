<?php

namespace App\Models;

use App\Models\Concerns\Syncable;
use App\Support\DeviceIdentity;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * The story of one held bill: who held it, what was in it and how it ended. Copied to the shop's other PCs so
 * the admin can see it. It is for looking only: the cart itself (HeldBill) never leaves the PC that holds it,
 * so a bill cannot be sold twice.
 */
#[Fillable([
    'uuid', 'user_id', 'user_name', 'device', 'customer_name', 'discount', 'total', 'items', 'first_held_at', 'held_at',
    'times_held', 'status', 'closed_at', 'closed_by', 'closed_by_name', 'invoice_no',
])]
class HeldBillRecord extends Model
{
    use Syncable;

    public const HELD      = 'held';
    public const COMPLETED = 'completed';
    public const DELETED   = 'deleted';
    public const EXPIRED   = 'expired';

    public const STATUSES = [
        self::HELD      => 'On hold',
        self::COMPLETED => 'Sold',
        self::DELETED   => 'Deleted',
        self::EXPIRED   => 'Expired',
    ];

    public const SYNC_COLUMNS = [
        'user_name', 'device', 'customer_name', 'discount', 'total', 'items', 'first_held_at', 'held_at', 'times_held',
        'status', 'closed_at', 'closed_by_name', 'invoice_no',
    ];

    public function syncRelations(): array
    {
        return [
            'user_id'   => [User::class, 'user_uuid'],
            'closed_by' => [User::class, 'closed_by_uuid'],
        ];
    }

    protected function casts(): array
    {
        // "items" is not cast: sync copies it as the JSON text it is
        return [
            'discount' => 'decimal:2', 'total' => 'decimal:2', 'times_held' => 'integer',
            'first_held_at' => 'datetime', 'held_at' => 'datetime', 'closed_at' => 'datetime',
        ];
    }

    /** A bill was put on hold (again, when it had been opened and paused once more). */
    public static function held(HeldBill $bill): void
    {
        $record = static::firstOrNew(['uuid' => $bill->uuid]);

        $record->fill([
            'user_id'        => $bill->user_id,
            'user_name'      => $bill->user?->name,
            'device'         => DeviceIdentity::code(),
            'customer_name'  => $bill->customer_name,
            'discount'       => $bill->discount,
            'total'          => $bill->total,
            'items'          => json_encode(array_map(fn (array $i) => [
                'name'     => mb_substr((string) ($i['name'] ?? ''), 0, 100),
                'quantity' => $i['quantity'] ?? 0,
                'price'    => $i['price'] ?? 0,
            ], $bill->items), JSON_UNESCAPED_UNICODE),
            'first_held_at'  => $record->first_held_at ?? $bill->held_at,
            'held_at'        => $bill->held_at,
            'times_held'     => $record->exists ? $record->times_held + 1 : 1,
            'status'         => self::HELD,
            'closed_at'      => null,
            'closed_by'      => null,
            'closed_by_name' => null,
            'invoice_no'     => null,
        ])->save();
    }

    /** The bill left the hold list: sold, deleted or expired. */
    public static function close(string $uuid, string $status, ?User $by = null, ?string $invoiceNo = null): void
    {
        static::where('uuid', $uuid)->where('status', self::HELD)->first()?->update([
            'status'         => $status,
            'closed_at'      => now(),
            'closed_by'      => $by?->id,
            'closed_by_name' => $by?->name,
            'invoice_no'     => $invoiceNo,
        ]);
    }

    /**
     * Filter by what the bill is now. A bill past its time counts as expired even before its own PC reports
     * it (that PC may be switched off).
     */
    public function scopeInState(Builder $q, string $status): Builder
    {
        $limit = self::expiryLimit();

        return match ($status) {
            self::HELD    => $q->where('status', self::HELD)->where('held_at', '>=', $limit),
            self::EXPIRED => $q->where(fn ($w) => $w->where('status', self::EXPIRED)
                ->orWhere(fn ($h) => $h->where('status', self::HELD)->where('held_at', '<', $limit))),
            default       => $q->where('status', $status),
        };
    }

    public function state(): string
    {
        return $this->status === self::HELD && $this->held_at < self::expiryLimit() ? self::EXPIRED : $this->status;
    }

    public function stateLabel(): string
    {
        return self::STATUSES[$this->state()] ?? ucfirst($this->state());
    }

    /** @return list<array{name: string, quantity: float|int, price: float|int}> */
    public function lines(): array
    {
        $list = json_decode((string) $this->getAttribute('items'), true);

        return is_array($list) ? $list : [];
    }

    private static function expiryLimit(): \Illuminate\Support\Carbon
    {
        return now()->subDays((int) config('pos.held_bills.ttl_days'));
    }
}
