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

    public function products(): HasMany
    {
        return $this->hasMany(Product::class);
    }
}