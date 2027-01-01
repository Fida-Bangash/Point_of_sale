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
        'cash' => 'Cash (till)',
        'bank' => 'Bank',
        'wallet' => 'Mobile wallet',
    ];

    /** Payment methods a sale or customer payment can use. Each one lands in exactly one account. */
    public const METHODS = [
        'cash' => 'Cash',
        'card' => 'Card',
        'bank' => 'Bank transfer',
        'easypaisa' => 'Easypaisa',
        'jazzcash' => 'JazzCash',
    ];

    /**
     * Every bank / wallet the shop adds itself is a payment method of its own: "acc-" + the start of its uuid.
     * The key is worked out, never stored, and does not change when the account is renamed.
     */
    public const OWN_METHOD = 'acc-';

    private const NAMES = 'money-accounts.method-names';

    public const SYNC_COLUMNS = [
        'code', 'name', 'type', 'methods', 'opening_balance', 'opening_date', 'is_active',
    ];

    /** The default accounts are matched by name when they come back from the server. */
    public const NATURAL_KEY = ['name'];

    protected static function booted(): void
    {
        static::saved(fn () => app()->forgetInstance(self::NAMES));
    }

    protected function casts(): array
    {
        return [
            'opening_balance' => 'decimal:2',
            'opening_date' => 'datetime',
            'is_active' => 'boolean',
        ];
    }

    /** @return list<string> the ticked methods plus the account's own one */
    public function methodList(): array
    {
        return array_values(array_filter([...array_map('trim', explode(',', (string) $this->methods)), $this->ownMethod()]));
    }

    /** The payment method of this account itself. The default accounts (Till, Bank...) use the fixed methods instead. */
    public function ownMethod(): ?string
    {
        return $this->code || ! $this->uuid ? null : self::OWN_METHOD.substr(str_replace('-', '', $this->uuid), 0, 12);
    }

    /**
     * The banks and wallets a payment can be taken into right now.
     *
     * @return array<string, string> method => account name
     */
    public static function payable(): array
    {
        return static::query()->where('is_active', true)->where('type', '!=', 'cash')->orderBy('id')->get()
            ->filter(fn (self $a) => $a->ownMethod() !== null)
            ->mapWithKeys(fn (self $a) => [$a->ownMethod() => $a->name])->all();
    }

    /**
     * Names of methods that come from an account: every added bank / wallet (also one that is switched off,
     * for old bills), and a default one that was renamed ("Bank" => "Meezan Bank").
     *
     * @return array<string, string>
     */
    public static function methodNames(): array
    {
        if (! app()->bound(self::NAMES)) {
            $names = [];

            foreach (static::query()->orderBy('id')->get() as $a) {
                if ($own = $a->ownMethod()) {
                    $names[$own] = $a->name;
                } elseif (in_array($a->code, ['bank', 'easypaisa', 'jazzcash'], true)
                    && strcasecmp($a->name, $a->code) !== 0 && in_array($a->code, $a->methodList(), true)) {
                    $names[$a->code] = $a->name;
                }
            }

            app()->instance(self::NAMES, $names);
        }

        return app(self::NAMES);
    }

    /**
     * The fixed methods under the names the shop gave them, then its own banks and wallets.
     *
     * @param  array<string, string>  $fixed
     * @return array<string, string>
     */
    public static function withAccounts(array $fixed, bool $alsoOff = false): array
    {
        $names = self::methodNames();
        $own = $alsoOff
            ? array_filter($names, fn (string $k) => str_starts_with($k, self::OWN_METHOD), ARRAY_FILTER_USE_KEY)
            : self::payable();

        return array_replace(array_map('__', $fixed), array_intersect_key($names, $fixed)) + $own;
    }

    /** @param array<string, string> $fixed */
    public static function nameOf(?string $method, array $fixed): string
    {
        return self::methodNames()[$method] ?? __($fixed[$method] ?? ucfirst((string) $method));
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
