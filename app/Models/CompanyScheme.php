<?php

namespace App\Models;

use App\Models\Concerns\HasSubcategory;
use App\Models\Concerns\Syncable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A company's offer to the shop ("Rs 5 back on every pack sold in December", "2% on purchases this
 * quarter"). The shop sells / buys as usual; this works out what the company owes, and the claims
 * received against it.
 */
#[Fillable([
    'name', 'company', 'supplier_id', 'scope', 'product_id', 'category_id', 'subcategory_id', 'brand_id', 'basis', 'claim_type',
    'claim_value', 'starts_on', 'ends_on', 'note', 'is_active',
])]
class CompanyScheme extends Model
{
    use HasSubcategory, Syncable;

    public const SCOPES = ['product' => 'One product', 'category' => 'A category', 'brand' => 'A brand'];

    public const BASES = ['sale' => 'On what is sold', 'purchase' => 'On what is bought'];

    public const CLAIMS = ['per_unit' => 'Amount per unit', 'percent' => '% of the value'];

    public const SYNC_COLUMNS = ['name', 'company', 'scope', 'basis', 'claim_type', 'claim_value', 'starts_on', 'ends_on', 'note', 'is_active'];

    public function syncRelations(): array
    {
        return [
            'supplier_id' => [Supplier::class, 'supplier_uuid'],
            'product_id' => [Product::class, 'product_uuid'],
            'category_id' => [Category::class, 'category_uuid'],
            'subcategory_id' => [Subcategory::class, 'subcategory_uuid'],
            'brand_id' => [Brand::class, 'brand_uuid'],
        ];
    }

    /** Without its sub category the scheme would count the whole category, so it waits for it. */
    protected function requiredSyncParents(): array
    {
        return ['subcategory_id'];
    }

    protected function optionalSyncParents(): array
    {
        return ['supplier_id', 'product_id', 'category_id', 'brand_id'];
    }

    protected function casts(): array
    {
        return ['claim_value' => 'decimal:2', 'starts_on' => 'date', 'ends_on' => 'date', 'is_active' => 'boolean'];
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    public function brand(): BelongsTo
    {
        return $this->belongsTo(Brand::class);
    }

    public function claims(): HasMany
    {
        return $this->hasMany(SchemeClaim::class);
    }

    public function scopeText(): string
    {
        return match ($this->scope) {
            'product' => $this->product?->name ?? __('a product'),
            'category' => __('Category').': '.$this->categoryLabel(),
            default => __('Brand').': '.($this->brand?->name ?? '-'),
        };
    }

    public function claimText(string $symbol = 'Rs'): string
    {
        return $this->claim_type === 'percent'
            ? ($this->basis === 'sale' ? __(':claim_value% of the sale value', ['claim_value' => rtrim(rtrim(number_format((float) $this->claim_value, 2), '0'), '.')]) : __(':claim_value% of the purchase value', ['claim_value' => rtrim(rtrim(number_format((float) $this->claim_value, 2), '0'), '.')]))
            : ($this->basis === 'sale' ? __(':value :claim_value per unit sold', ['value' => $symbol, 'claim_value' => number_format((float) $this->claim_value, 2)]) : __(':value :claim_value per unit bought', ['value' => $symbol, 'claim_value' => number_format((float) $this->claim_value, 2)]));
    }

    public function isRunning(): bool
    {
        return $this->is_active && today()->betweenIncluded($this->starts_on, $this->ends_on);
    }
}
