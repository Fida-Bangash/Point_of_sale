<?php

namespace App\Models;

use App\Models\Concerns\Syncable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/** Stock taken out or put back by hand, and why. Append-only: a mistake is fixed with another adjustment. */
#[Fillable([
    'adjustment_no', 'product_id', 'user_id', 'product_name', 'quantity', 'unit_cost', 'value', 'reason', 'note', 'adjusted_at',
])]
class StockAdjustment extends Model
{
    use Syncable;

    public const SYNC_COLUMNS = ['adjustment_no', 'product_name', 'quantity', 'unit_cost', 'value', 'reason', 'note', 'adjusted_at'];

    /** Matches 'stock_adjustments' in the server's sync.append_only. */
    public const APPEND_ONLY = true;

    public const OUT = 'out';    // the reason only takes stock out

    public const IN = 'in';     // the reason only adds stock

    public const BOTH = 'both';

    /** reason => [label, which way it may move the stock] */
    public const REASONS = [
        'damaged' => ['Damaged / broken', self::OUT],
        'expired' => ['Expired', self::OUT],
        'lost' => ['Lost / stolen', self::OUT],
        'own_use' => ['Used in the shop / own use', self::OUT],
        'count' => ['Stock count correction', self::BOTH],
        'found' => ['Found / extra stock', self::IN],
        'other' => ['Other', self::BOTH],
    ];

    public static function reasonLabels(): array
    {
        return array_map(fn ($r) => __($r[0]), self::REASONS);
    }

    public function reasonLabel(): string
    {
        return __(self::REASONS[$this->reason][0] ?? self::REASONS['other'][0]);
    }

    public function syncRelations(): array
    {
        return [
            'product_id' => [Product::class, 'product_uuid'],
            'user_id' => [User::class, 'user_uuid'],
        ];
    }

    /** Waits for its product; if the product is gone for good, the name kept on the row is enough. */
    protected function requiredSyncParents(): array
    {
        return ['product_id'];
    }

    protected function optionalSyncParents(): array
    {
        return ['product_id'];
    }

    protected static function booted(): void
    {
        static::deleting(fn () => throw new LogicException('A stock adjustment cannot be deleted.'));
    }

    protected function casts(): array
    {
        return [
            'quantity' => 'decimal:3', 'unit_cost' => 'decimal:2', 'value' => 'decimal:2', 'adjusted_at' => 'datetime',
        ];
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
