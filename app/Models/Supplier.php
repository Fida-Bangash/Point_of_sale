<?php

namespace App\Models;

use App\Models\Concerns\Syncable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A company or person the shop buys stock from. Added and edited on the office PC only; every PC of the
 * shop receives it through sync. What the shop owes lives in supplier_ledger, never in this table.
 */
#[Fillable(['name', 'company', 'phone', 'email', 'address', 'city', 'is_active', 'notes'])]
class Supplier extends Model
{
    use Syncable;

    public const SYNC_COLUMNS = ['name', 'company', 'phone', 'email', 'address', 'city', 'is_active', 'notes'];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
        ];
    }

    public function ledger(): HasMany
    {
        return $this->hasMany(SupplierLedger::class);
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    /** Positive = the shop owes the supplier. Always computed from the ledger. */
    public function currentBalance(): float
    {
        return round((float) $this->ledger()->sum('amount'), 2) + 0.0;
    }

    /** Same phone rules as customers: "0300-123 4567" becomes "03001234567". */
    public static function normalizePhone(?string $phone): string
    {
        return Customer::normalizePhone((string) $phone);
    }
}
