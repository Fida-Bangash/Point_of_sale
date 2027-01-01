<?php

namespace App\Models;

use App\Models\Concerns\Syncable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One change of a product's purchase and/or selling rate. Written by Product itself; append-only. */
#[Fillable([
    'product_id', 'user_id', 'product_name', 'old_purchase_price', 'new_purchase_price',
    'old_selling_price', 'new_selling_price', 'source', 'changed_at',
])]
class PriceChange extends Model
{
    use Syncable;

    public const SYNC_COLUMNS = ['product_name', 'old_purchase_price', 'new_purchase_price',
        'old_selling_price', 'new_selling_price', 'source', 'changed_at'];

    /** Matches 'price_changes' in the server's sync.append_only. */
    public const APPEND_ONLY = true;

    public const SOURCES = [
        'rates' => "Today's rates",
        'purchase' => 'Purchase',
        'edit' => 'Product edit',
        'import' => 'Import',
    ];

    public function sourceLabel(): string
    {
        return __(self::SOURCES[$this->source] ?? ucfirst((string) $this->source));
    }

    public function syncRelations(): array
    {
        return [
            'product_id' => [Product::class, 'product_uuid'],
            'user_id' => [User::class, 'user_uuid'],
        ];
    }

    protected function requiredSyncParents(): array
    {
        return ['product_id'];
    }

    protected function optionalSyncParents(): array
    {
        return ['product_id'];
    }

    protected function casts(): array
    {
        return [
            'old_purchase_price' => 'decimal:2', 'new_purchase_price' => 'decimal:2',
            'old_selling_price' => 'decimal:2', 'new_selling_price' => 'decimal:2',
            'changed_at' => 'datetime',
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
