<?php

namespace App\Models;

use App\Models\Concerns\Syncable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['name', 'slug', 'is_active'])]
class Category extends Model
{
    use Syncable;

    public const SYNC_COLUMNS = ['name', 'slug', 'is_active'];

    /** Same name or slug on another PC = the same record (both are UNIQUE here), so the PCs merge them. */
    public const NATURAL_KEY = ['name', 'slug'];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
        ];
    }

    public function subcategories(): HasMany
    {
        return $this->hasMany(Subcategory::class)->orderBy('name');
    }

    /** Every category with its sub categories, for the lists that offer both levels (partials/category-options). */
    public static function choices(): \Illuminate\Database\Eloquent\Collection
    {
        return static::query()->with('subcategories:id,category_id,name')->orderBy('name')->get(['id', 'name']);
    }

    /** The name of a chosen "5" or "s7", or null. */
    public static function choiceLabel(int|string|null $choice): ?string
    {
        if (str_starts_with((string) $choice, 's')) {
            $sub = Subcategory::query()->with('category:id,name')->find((int) substr((string) $choice, 1));

            return $sub ? $sub->category->name . ' / ' . $sub->name : null;
        }

        return $choice ? static::query()->whereKey($choice)->value('name') : null;
    }

    public function products(): HasMany
    {
        return $this->hasMany(Product::class);
    }
}