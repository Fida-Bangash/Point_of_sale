<?php

namespace App\Models;

use App\Models\Concerns\Syncable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['name', 'short_name', 'is_active'])]
class Unit extends Model
{
    use Syncable;

    public const SYNC_COLUMNS = ['name', 'short_name', 'is_active'];
    public const NATURAL_KEY = ['name', 'short_name'];

    /** The unit a product gets when its own unit is gone for good: "Piece", else the first one. */
    public static function syncFallbackId(): ?int
    {
        return static::where('short_name', 'pcs')->value('id') ?? static::orderBy('id')->value('id');
    }

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    public function products(): HasMany
    {
        return $this->hasMany(Product::class);
    }
}