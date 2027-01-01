<?php

namespace App\Models;

use App\Models\Concerns\Syncable;
use App\Services\CashSessionService;
use App\Support\Cents;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Validation\ValidationException;
use LogicException;

#[Fillable([
    'opened_by', 'closed_by', 'opened_at', 'closed_at', 'status', 'open_marker',
    'opening_cash', 'opening_note', 'cash_sales', 'customer_payments', 'payments_reversed',
    'cash_refunds', 'cash_in', 'cash_out', 'expected_cash', 'counted_cash', 'difference',
    'closing_note',
])]
class CashSession extends Model
{
    use Syncable;

    public const STATUS_OPEN = 'open';

    public const STATUS_CLOSED = 'closed';

    /** open_marker is local-only (it enforces "one open drawer"); it is derived from status, never synced. */
    public const SYNC_COLUMNS = [
        'opened_at', 'closed_at', 'status', 'opening_cash', 'opening_note', 'cash_sales',
        'customer_payments', 'payments_reversed', 'cash_refunds', 'cash_in', 'cash_out',
        'expected_cash', 'counted_cash', 'difference', 'closing_note',
    ];

    public function syncRelations(): array
    {
        return [
            'opened_by' => [User::class, 'opened_by_uuid'],
            'closed_by' => [User::class, 'closed_by_uuid'],
        ];
    }

    /** Keeps open_marker in step with status, also for rows restored from the server. */
    protected function status(): Attribute
    {
        return Attribute::make(
            set: fn ($value) => [
                'status' => $value,
                'open_marker' => $value === self::STATUS_OPEN ? 1 : null,
            ],
        );
    }

    /** A closed day is a financial record: it can never be edited or deleted. */
    protected static function booted(): void
    {
        static::updating(function (self $m) {
            if ($m->getOriginal('status') === self::STATUS_CLOSED) {
                throw new LogicException('A closed day cannot be edited.');
            }
        });

        static::deleting(function (self $m) {
            if ($m->status === self::STATUS_CLOSED) {
                throw new LogicException('A closed day cannot be deleted.');
            }
        });
    }

    protected function casts(): array
    {
        return [
            'opened_at' => 'datetime',
            'closed_at' => 'datetime',
            'opening_cash' => 'decimal:2',
            'cash_sales' => 'decimal:2',
            'customer_payments' => 'decimal:2',
            'payments_reversed' => 'decimal:2',
            'cash_refunds' => 'decimal:2',
            'cash_in' => 'decimal:2',
            'cash_out' => 'decimal:2',
            'expected_cash' => 'decimal:2',
            'counted_cash' => 'decimal:2',
            'difference' => 'decimal:2',
        ];
    }

    /** The day open at THIS PC. A day opened on another PC of the shop is never "the open day" here. */
    public static function current(): ?self
    {
        return static::query()->where('is_remote', false)->where('status', self::STATUS_OPEN)->first();
    }

    /** Days that are open right now on the shop's other PCs (as far as this PC has synced). */
    public static function openElsewhere(): Collection
    {
        return static::query()->with('opener')->where('is_remote', true)
            ->where('status', self::STATUS_OPEN)->latest('opened_at')->get();
    }

    /** The shop's day is open as soon as one PC of the shop has opened it. */
    public static function shopIsOpen(): bool
    {
        return static::query()->where('status', self::STATUS_OPEN)->exists();
    }

    /** Called when the row arrives from another PC. */
    public function markRemote(): void
    {
        $this->is_remote = true;
        $this->open_marker = null;   // the unique "one open drawer" marker belongs to this PC only
    }

    public function isOpen(): bool
    {
        return $this->status === self::STATUS_OPEN;
    }

    /**
     * Refuses money-moving actions while no day is open, so every sale lands inside a day report.
     * When the day was opened on another PC of the shop, this PC joins it: its own drawer starts at 0,
     * so the cash taken here is still counted here and never mixed with the other PC's drawer.
     * Switch off with POS_REQUIRE_OPEN_DAY=false in .env.
     */
    public static function assertDayOpen(): void
    {
        if (! config('pos.require_open_day', true) || static::current() !== null) {
            return;
        }

        if (! static::shopIsOpen()) {
            throw ValidationException::withMessages([
                'cash_session' => __('No day is open. Open the cash drawer (start the day) before selling or taking payments.'),
            ]);
        }

        app(CashSessionService::class)->joinShopDay(auth()->id());
    }

    public function adjustments(): HasMany
    {
        return $this->hasMany(CashAdjustment::class);
    }

    /** Sum of the corrections made after closing (positive = cash found, negative = more cash missing). */
    public function adjustmentsTotal(): float
    {
        $cents = $this->adjustments->sum(fn (CashAdjustment $a) => Cents::from($a->amount));

        return round($cents / 100, 2);
    }

    /** The closing difference after all later corrections. The stored `difference` itself never changes. */
    public function adjustedDifference(): float
    {
        return round((Cents::from($this->difference) + Cents::from($this->adjustmentsTotal())) / 100, 2);
    }

    public function opener(): BelongsTo
    {
        return $this->belongsTo(User::class, 'opened_by');
    }

    public function closer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'closed_by');
    }

    public function movements(): HasMany
    {
        return $this->hasMany(CashMovement::class);
    }

    public function summary(): array
    {
        return [
            'opening' => (float) $this->opening_cash,
            'cash_sales' => (float) $this->cash_sales,
            'customer_payments' => (float) $this->customer_payments,
            'payments_reversed' => (float) $this->payments_reversed,
            'cash_refunds' => (float) $this->cash_refunds,
            'cash_in' => (float) $this->cash_in,
            'cash_out' => (float) $this->cash_out,
            'expected' => (float) $this->expected_cash,
        ];
    }

    /** Balanced / Over / Short as the day stands now, after all later corrections. */
    public function differenceLabel(): string
    {
        return self::labelFor($this->adjustedDifference());
    }

    /** Balanced / Over / Short as it was when the day was closed. */
    public function closingDifferenceLabel(): string
    {
        return self::labelFor((float) $this->difference);
    }

    private static function labelFor(float $d): string
    {
        return abs($d) < 0.005 ? __('Balanced') : ($d > 0 ? __('Over') : __('Short'));
    }
}
