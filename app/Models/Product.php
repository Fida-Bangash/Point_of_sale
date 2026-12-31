<?php

namespace App\Models;

use App\Models\Concerns\HasSubcategory;
use App\Models\Concerns\Syncable;
use App\Support\Barcode;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'name', 'sku', 'barcode', 'category_id', 'subcategory_id', 'brand_id', 'unit_id',
    'purchase_price', 'selling_price', 'quantity', 'alert_quantity',
    'description', 'image', 'is_active',
])]
class Product extends Model
{
    use HasSubcategory, Syncable;

    /**
     * `quantity` is deliberately NOT here: stock is shared as StockMovement rows, never as a final number.
     */
    public const SYNC_COLUMNS = [
        'name', 'sku', 'barcode', 'purchase_price', 'selling_price',
        'alert_quantity', 'description', 'image', 'is_active',
    ];

    /** Why the stock is changing right now: [type, reference uuid, note?]. Set by the services before save(). */
    public ?array $stockContext = null;

    /** Where a rate change comes from (rates, purchase, edit, import). Set by the services before save(). */
    public ?string $priceSource = null;

    protected static function booted(): void
    {
        // A sub category belongs to one category: a product moved to another category leaves it
        static::saving(function (self $product) {
            if ($product->subcategory_id !== null && $product->isDirty(['category_id', 'subcategory_id'])
                && (int) Subcategory::query()->whereKey($product->subcategory_id)->value('category_id') !== (int) $product->category_id) {
                $product->subcategory_id = null;
            }
        });

        // Stock alone is not an edit of the product. With a new `updated_at` this PC's old price would look
        // newer than a price another PC has just changed, and would undo it there.
        static::updating(function (self $product) {
            $product->timestamps = array_keys($product->getDirty()) !== ['quantity'];
        });

        static::updated(function (self $product) {
            $product->timestamps = true;
        });

        // Every change of `quantity` is written down as a movement, wherever in the app it was made.
        static::created(function (self $product) {
            if ((float) $product->quantity != 0.0) {
                StockMovement::record($product, (float) $product->quantity, StockMovement::OPENING);
            }
        });

        static::updated(function (self $product) {
            // Every change of a rate is written down too (a synced copy is saved quietly, so it is not repeated).
            if ($product->wasChanged('purchase_price') || $product->wasChanged('selling_price')) {
                PriceChange::create([
                    'product_id' => $product->id,
                    'user_id' => auth()->id(),
                    'product_name' => $product->name,
                    'old_purchase_price' => $product->getOriginal('purchase_price'),
                    'new_purchase_price' => $product->purchase_price,
                    'old_selling_price' => $product->getOriginal('selling_price'),
                    'new_selling_price' => $product->selling_price,
                    'source' => $product->priceSource ?? 'edit',
                    'changed_at' => now(),
                ]);
            }

            $product->priceSource = null;

            if (! $product->wasChanged('quantity')) {
                return;
            }

            $delta = round((float) $product->quantity - (float) $product->getOriginal('quantity'), 3);

            if ($delta != 0.0) {
                [$type, $ref, $note] = array_pad($product->stockContext ?? [StockMovement::ADJUSTMENT, null], 3, null);

                StockMovement::record($product, $delta, $type, $ref, $note);
            }

            $product->stockContext = null;   // the reason belongs to this one change only
        });
    }

    /** Stock travels as StockMovement rows, so a change of `quantity` alone does not upload the product. */
    protected function savedChangeNeedsSync(): bool
    {
        return $this->wasRecentlyCreated || array_keys($this->getChanges()) !== ['quantity'];
    }

    /** These columns may be empty, so a brand or sub category that is gone for good does not block the product. */
    protected function optionalSyncParents(): array
    {
        return ['brand_id', 'subcategory_id'];
    }

    /** A product waits (and is retried) until its category, brand and unit have arrived. */
    protected function requiredSyncParents(): array
    {
        return ['category_id', 'subcategory_id', 'brand_id', 'unit_id'];
    }

    public function syncRelations(): array
    {
        return [
            'category_id' => [Category::class, 'category_uuid'],
            'subcategory_id' => [Subcategory::class, 'subcategory_uuid'],
            'brand_id' => [Brand::class, 'brand_uuid'],
            'unit_id' => [Unit::class, 'unit_uuid'],
        ];
    }

    protected function casts(): array
    {
        return [
            'purchase_price' => 'decimal:2', 'selling_price' => 'decimal:2',
            'quantity' => 'decimal:3', 'alert_quantity' => 'decimal:3',
            'is_active' => 'boolean',
        ];
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    public function brand(): BelongsTo
    {
        return $this->belongsTo(Brand::class);
    }

    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class);
    }

    /** $choice: "5" = category 5 with everything in it, "s7" = only sub category 7, empty = all products. */
    public function scopeInCategory(Builder $q, int|string|null $choice): Builder
    {
        $choice = (string) $choice;

        return match (true) {
            preg_match('/^s\d+$/', $choice) === 1 => $q->where('products.subcategory_id', (int) substr($choice, 1)),
            (int) $choice > 0 => $q->where('products.category_id', (int) $choice),
            default => $q,
        };
    }

    /** The product with this scanned code: its barcode first, then its SKU. Switched off ones are found too. */
    public static function findByCode(?string $code): ?self
    {
        $codes = Barcode::variants($code);

        if ($codes === []) {
            return null;
        }

        return static::query()->whereIn('barcode', $codes)->get()->sortBy(fn (self $p) => $p->barcode === $codes[0] ? 0 : 1)->first()
            ?? static::query()->whereIn('sku', array_unique([$codes[0], strtoupper($codes[0])]))->first();
    }

    public function isLowStock(): bool
    {
        return (float) $this->quantity <= (float) $this->alert_quantity;
    }

    public function imageUrl(): ?string
    {
        return $this->image ? route('media', ['path' => $this->image]) : null;
    }

    public static function trimNumber(float|int|string|null $v): string
    {
        return rtrim(rtrim(number_format((float) $v, 3, '.', ''), '0'), '.');
    }

    public function qty(): string
    {
        return self::trimNumber($this->quantity);
    }

    public function alertQty(): string
    {
        return self::trimNumber($this->alert_quantity);
    }
}
