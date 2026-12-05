<?php

namespace App\Models;

use App\Models\Concerns\Syncable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A place where the shop's money sits: the till, a bank account, a mobile wallet.
 *
 * Balances are never stored. They are worked out from the opening balance, the sales / customer
 * payments / refunds taken through the methods mapped to the account, and its manual entries
 * (see AccountService), so they can never drift away from the real records.
 */
#[Fillable(['code', 'name', 'type', 'methods', 'opening_balance', 'opening_date', 'is_active'])]
class MoneyAccount extends Model
{
    use Syncable;

    public const TYPES = [
        'cash'   => 'Cash (till)',
        'bank'   => 'Bank',
        'wallet' => 'Mobile wallet',
    ];

    /** Payment methods a sale or customer payment can use. Each one lands in exactly one account. */
    public const METHODS = [
        'cash'      => 'Cash',
        'card'      => 'Card',
        'bank'      => 'Bank transfer',
        'easypaisa' => 'Easypaisa',
        'jazzcash'  => 'JazzCash',
    ];

    public const SYNC_COLUMNS = [
        'code', 'name', 'type', 'methods', 'opening_balance', 'opening_date', 'is_active',
    ];

    /** The default accounts are matched by name when they come back from the server. */
    public const NATURAL_KEY = ['name'];

    protected function casts(): array
    {
        return [
            'opening_balance' => 'decimal:2',
            'opening_date'    => 'datetime',
            'is_active'       => 'boolean',
        ];
    }

    /** @return list<string> */
    public function methodList(): array
    {
        return array_values(array_filter(array_map('trim', explode(',', (string) $this->methods))));
    }

    /** True for the account that holds physical cash: its movements are part of the cash drawer. */
    public function holdsCash(): bool
    {
        return in_array('cash', $this->methodList(), true);
    }

    public static function cashAccount(): ?self
    {
        return static::query()
            ->where('is_active', true)
            ->where('methods', 'like', '%cash%')
            ->orderBy('id')
            ->first();
    }

    public function entries(): HasMany
    {
        return $this->hasMany(AccountEntry::class);
    }
}
