<?php

namespace App\Models\Concerns;

use App\Models\Product;
use App\Models\Subcategory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** For records with category_id and an optional subcategory_id: products, offers, timed prices, schemes. */
trait HasSubcategory
{
    public function subcategory(): BelongsTo
    {
        return $this->belongsTo(Subcategory::class);
    }

    /** "Food / Rice", or "Food" without a sub category. */
    public function categoryLabel(string $none = '-'): string
    {
        $name = $this->category?->name ?? $none;

        return $this->subcategory_id === null ? $name : $name . ' / ' . ($this->subcategory?->name ?? '(deleted)');
    }

    /** What is chosen in a list that holds both levels: "5" or "s7". */
    public function categoryChoice(): ?string
    {
        return $this->subcategory_id !== null ? 's' . $this->subcategory_id : ($this->category_id !== null ? (string) $this->category_id : null);
    }

    /** For offers: is $product in the category, and in the sub category when one is named? */
    protected function coversCategoryOf(Product $product): bool
    {
        return $this->category_id !== null && (int) $this->category_id === (int) $product->category_id
            && ($this->subcategory_id === null || (int) $this->subcategory_id === (int) ($product->subcategory_id ?? -1));
    }
}
