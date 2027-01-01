<?php

namespace App\Models;

use App\Models\Concerns\HasSubcategory;
use App\Models\Concerns\Syncable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * An automatic offer the POS applies by itself: on every product, one category or one product,
 * as a % of the line or as Rs off each unit, optionally only from a quantity and between two dates.
 */
#[Fillable([
    'name', 'type', 'value', 'scope', 'category_id', 'subcategory_id', 'product_id', 'min_quantity', 'starts_on', 'ends_on', 'is_active',
])]
class DiscountRule extends Model
{
    use HasSubcategory, Syncable;

    public const SYNC_COLUMNS = ['name', 'type', 'value', 'scope', 'min_quantity', 'starts_on', 'ends_on', 'is_active'];

    public const PERCENT = 'percent';

    public const AMOUNT = 'amount';

    public const SCOPES = ['all' => 'Every product', 'category' => 'One category', 'product' => 'One product'];

    public function syncRelations(): array
    {
        return [
            'category_id' => [Category::class, 'category_uuid'],
            'subcategory_id' => [Subcategory::class, 'subcategory_uuid'],
            'product_id' => [Product::class, 'product_uuid'],
        ];
    }

    /** Waits for its category or product; if that is gone for good, the rule simply never matches.
     *  The sub category is not optional: emptied, the offer would run on the whole category. */
    protected function requiredSyncParents(): array
    {
        return ['category_id', 'subcategory_id', 'product_id'];
    }

    protected function optionalSyncParents(): array
    {
        return ['category_id', 'product_id'];
    }

    protected function casts(): array
    {
        return [
            'value' => 'decimal:2', 'min_quantity' => 'decimal:3', 'is_active' => 'boolean',
            'starts_on' => 'date', 'ends_on' => 'date',
        ];
    }

    /** Switched on, and today is inside its dates. */
    public function scopeRunning(Builder $q): Builder
    {
        $today = now()->toDateString();

        return $q->where('is_active', true)
            ->where(fn ($w) => $w->whereNull('starts_on')->orWhere('starts_on', '<=', $today))
            ->where(fn ($w) => $w->whereNull('ends_on')->orWhere('ends_on', '>=', $today));
    }

    public function appliesTo(Product $product, float $quantity): bool
    {
        if ($quantity + 0.0005 < (float) $this->min_quantity) {
            return false;
        }

        return match ($this->scope) {
            'category' => $this->coversCategoryOf($product),
            'product' => $this->product_id !== null && $this->product_id === $product->id,
            default => true,
        };
    }

    /** The discount on one line of the bill, never more than the line itself. */
    public function discountFor(float $lineTotal, float $quantity): float
    {
        $off = $this->type === self::AMOUNT
            ? round((float) $this->value * $quantity, 2)
            : round($lineTotal * (float) $this->value / 100, 2);

        return min(max($off, 0.0), $lineTotal);
    }

    public function label(): string
    {
        return $this->type === self::AMOUNT
            ? __('Rs :value off each', ['value' => rtrim(rtrim(number_format((float) $this->value, 2, '.', ''), '0'), '.')])
            : rtrim(rtrim(number_format((float) $this->value, 2, '.', ''), '0'), '.').'% off';
    }

    public function isRunning(): bool
    {
        $today = now()->startOfDay();

        return $this->is_active
            && ($this->starts_on === null || $this->starts_on->lte($today))
            && ($this->ends_on === null || $this->ends_on->gte($today));
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }
}
