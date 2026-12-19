<?php

namespace App\Models;

use App\Models\Concerns\Syncable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\DB;
use LogicException;
use RuntimeException;

/**
 * One change of a product's stock: + stock in, - stock out. Append-only.
 *
 * The shop's PCs never share a final stock number (two PCs would overwrite each other). They share these
 * movements instead, and every PC applies each movement to its own copy exactly once. Restocking at the
 * office and selling at the counter at the same moment therefore always add up correctly.
 */
#[Fillable(['product_id', 'user_id', 'type', 'quantity', 'ref_type', 'ref_uuid', 'note', 'moved_at'])]
class StockMovement extends Model
{
    use Syncable {
        applyFromServer as protected applyRow;
    }

    public const OPENING    = 'opening';      // stock that existed when the product was added
    public const SALE       = 'sale';
    public const RETURN     = 'return';
    public const ADJUSTMENT = 'adjustment';   // restock or a manual correction
    public const PURCHASE   = 'purchase';     // + bought from a supplier
    public const PURCHASE_RETURN = 'purchase_return';   // - sent back to the supplier

    public const TYPE_LABELS = [
        self::OPENING    => 'Opening stock',
        self::SALE       => 'Sale',
        self::RETURN     => 'Return',
        self::ADJUSTMENT => 'Stock change',
        self::PURCHASE   => 'Purchase',
        self::PURCHASE_RETURN => 'Returned to supplier',
    ];

    /** Matches 'stock_movements' in the server's sync.append_only. */
    public const APPEND_ONLY = true;

    public const SYNC_COLUMNS = ['type', 'quantity', 'ref_type', 'ref_uuid', 'note', 'moved_at'];

    public function syncRelations(): array
    {
        return [
            'product_id' => [Product::class, 'product_uuid'],
            'user_id'    => [User::class, 'user_uuid'],
        ];
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('A stock movement cannot be edited.'));
        static::deleting(fn () => throw new LogicException('A stock movement cannot be deleted.'));
    }

    protected function casts(): array
    {
        return [
            'quantity' => 'decimal:3',
            'moved_at' => 'datetime',
        ];
    }

    /** Write one movement for a stock change that has just been made on this PC. */
    public static function record(
        Product $product,
        float $quantity,
        string $type,
        ?string $refUuid = null,
        ?string $note = null,
    ): self {
        return static::create([
            'product_id' => $product->id,
            'user_id'    => auth()->id(),
            'type'       => $type,
            'quantity'   => round($quantity, 3),
            'ref_type'   => match (true) {
                in_array($type, [self::SALE, self::RETURN, self::PURCHASE, self::PURCHASE_RETURN], true) => $type,
                $type === self::ADJUSTMENT && $refUuid !== null                                     => 'stock_adjustment',
                default                                                                               => null,
            },
            'ref_uuid'   => $refUuid,
            'note'       => $note,
            'moved_at'   => now(),
        ]);
    }

    /**
     * A movement made on another PC (or restored from the server): store it and apply it to the stock
     * of this PC, once. A movement whose product has not arrived yet throws, and is retried later.
     */
    public static function applyFromServer(array $row, bool $remote = false): void
    {
        if (static::query()->where('uuid', $row['uuid'])->exists()) {
            return;
        }

        $product = Product::query()->where('uuid', $row['product_uuid'] ?? null)->first();

        if (! $product) {
            throw new RuntimeException('The product of this stock movement has not arrived yet.');
        }

        DB::transaction(function () use ($row, $remote, $product) {
            static::applyRow($row, $remote);

            // A plain query on purpose: no model events, so this does not create a second movement.
            DB::table('products')->where('id', $product->id)->update([
                'quantity' => DB::raw('ROUND(quantity + ' . number_format((float) $row['quantity'], 3, '.', '') . ', 3)'),
            ]);
        });
    }

    public function typeLabel(): string
    {
        return self::TYPE_LABELS[$this->type] ?? ucfirst((string) $this->type);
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
