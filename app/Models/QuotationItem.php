<?php

namespace App\Models;

use App\Models\Concerns\Syncable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'quotation_id', 'product_id', 'product_name', 'barcode',
    'quantity', 'unit_price', 'line_total',
])]
class QuotationItem extends Model
{
    use Syncable;

    public const SYNC_COLUMNS = [
        'product_name', 'barcode', 'quantity', 'unit_price', 'line_total',
    ];

    public function syncRelations(): array
    {
        return [
            'quotation_id' => [Quotation::class, 'quotation_uuid'],
            'product_id'   => [Product::class, 'product_uuid'],
        ];
    }

    protected function casts(): array
    {
        return [
            'quantity'   => 'decimal:3',
            'unit_price' => 'decimal:2',
            'line_total' => 'decimal:2',
        ];
    }

    public function quotation(): BelongsTo
    {
        return $this->belongsTo(Quotation::class);
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }
}