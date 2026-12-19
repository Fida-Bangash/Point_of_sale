<?php

namespace App\Models;

use App\Models\Concerns\Syncable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/** An accounting head: capital, a loan, furniture, rent income, ... (cash and bank are the money accounts). */
#[Fillable(['name', 'type', 'opening_balance', 'note', 'is_active'])]
class LedgerHead extends Model
{
    use Syncable;

    public const TYPES = [
        'asset'     => 'Asset (what the business owns)',
        'liability' => 'Liability (what the business owes)',
        'equity'    => "Owner's capital",
        'income'    => 'Other income',
        'expense'   => 'Other expense',
    ];

    public const SHORT = ['asset' => 'Asset', 'liability' => 'Liability', 'equity' => 'Capital', 'income' => 'Income', 'expense' => 'Expense'];

    public const SYNC_COLUMNS = ['name', 'type', 'opening_balance', 'note', 'is_active'];

    protected function casts(): array
    {
        return ['opening_balance' => 'decimal:2', 'is_active' => 'boolean'];
    }

    /** Assets and expenses grow with debits; the rest with credits. */
    public function isDebitSide(): bool
    {
        return in_array($this->type, ['asset', 'expense'], true);
    }

    public function typeLabel(): string
    {
        return self::SHORT[$this->type] ?? ucfirst((string) $this->type);
    }
}
