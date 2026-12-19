<?php

namespace App\Services;

use App\Models\AccountEntry;
use App\Models\CashMovement;
use App\Models\CashSession;
use App\Models\CustomerLedger;
use App\Models\MoneyAccount;
use App\Models\Sale;
use App\Models\SaleReturn;
use App\Support\Cents;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * "Where is the money?": the till, the bank and the mobile wallets.
 *
 * An account's balance is derived, never stored:
 *
 *   balance = opening balance
 *           + sales taken with the account's payment methods        (paid - change)
 *           + customer payments (wasooli) taken with those methods
 *           - cancelled customer payments
 *           - refunds paid out with those methods
 *           + cash drawer in / out                                  (the cash account only)
 *           + manual entries                                        (transfers, expenses, corrections)
 *
 * Only activity from the account's opening date onwards counts. Entries on the cash account are also
 * counted by CashSummaryService, so the till balance and the cash drawer always agree.
 */
class AccountService
{
    /** Methods whose money is physically handed over although the record carries another label. */
    private const SALE_ALIASES   = ['cash' => ['credit']];     // the "credit" checkout button: the paid part is cash
    private const REFUND_ALIASES = ['cash' => ['exchange']];   // an exchange difference is paid in cash

    public function __construct(private readonly CashSummaryService $summaries)
    {
    }

    // ------------------------------------------------------------------ setup

    /** First use: create Till, Bank, Easypaisa and JazzCash with their usual payment methods. */
    public function ensureDefaults(): void
    {
        if (MoneyAccount::query()->exists()) {
            return;
        }

        $now = now();

        foreach ([
            ['till', 'Till', 'cash', 'cash'],
            ['bank', 'Bank', 'bank', 'card,bank'],
            ['easypaisa', 'Easypaisa', 'wallet', 'easypaisa'],
            ['jazzcash', 'JazzCash', 'wallet', 'jazzcash'],
        ] as [$code, $name, $type, $methods]) {
            MoneyAccount::create([
                'code'            => $code,
                'name'            => $name,
                'type'            => $type,
                'methods'         => $methods,
                'opening_balance' => 0,
                'opening_date'    => $now,
                'is_active'       => true,
            ]);
        }
    }

    /**
     * Create or update an account. A payment method can belong to one active account only, otherwise
     * the same sale would be counted in two places.
     *
     * @param  array{name: string, type: string, methods?: array<int, string>, opening_balance: mixed, is_active?: bool}  $data
     */
    public function save(array $data, ?MoneyAccount $account = null): MoneyAccount
    {
        $methods = array_values(array_unique($data['methods'] ?? []));
        $active  = (bool) ($data['is_active'] ?? true);

        if ($active) {
            $others = MoneyAccount::query()
                ->where('is_active', true)
                ->when($account, fn ($q) => $q->where('id', '!=', $account->id))
                ->get();

            foreach ($others as $other) {
                $clash = array_values(array_intersect($methods, $other->methodList()));

                if ($clash !== []) {
                    throw ValidationException::withMessages([
                        'methods' => MoneyAccount::METHODS[$clash[0]] . ' is already used by ' . $other->name . '.',
                    ]);
                }
            }
        }

        $attributes = [
            'name'            => trim($data['name']),
            'type'            => $data['type'],
            'methods'         => $methods === [] ? null : implode(',', $methods),
            'opening_balance' => round(Cents::from($data['opening_balance']) / 100, 2),
            'is_active'       => $active,
        ];

        if ($account) {
            $account->update($attributes);

            return $account;
        }

        return MoneyAccount::create($attributes + ['opening_date' => now()]);
    }

    // ------------------------------------------------------------------ balances

    /**
     * @return list<array{account: MoneyAccount, opening: float, sales: float, customer_payments: float,
     *                    payments_reversed: float, refunds: float, drawer: float, transfers_in: float,
     *                    transfers_out: float, expenses: float, corrections: float, balance: float}>
     */
    public function balances(): array
    {
        $this->ensureDefaults();

        return MoneyAccount::query()->where('is_active', true)->orderBy('id')->get()
            ->map(fn (MoneyAccount $a) => $this->statement($a))
            ->all();
    }

    /** Every figure that makes up one account's balance, in money (not paisa). */
    public function statement(MoneyAccount $account): array
    {
        $f = $this->figures($account);

        return ['account' => $account] + array_map(fn (int $cents) => round($cents / 100, 2), $f);
    }

    public function balanceCents(MoneyAccount $account): int
    {
        return $this->figures($account)['balance'];
    }

    /** @return array<string, int> whole paisa */
    private function figures(MoneyAccount $account): array
    {
        $from    = $account->opening_date ?? $account->created_at;
        $to      = now();
        $methods = $account->methodList();

        $saleMethods   = $this->expand($methods, self::SALE_ALIASES);
        $refundMethods = $this->expand($methods, self::REFUND_ALIASES);

        $sales = $saleMethods === [] ? 0 : Cents::from(
            Sale::query()
                ->whereBetween('sold_at', [$from, $to])
                ->whereIn('payment_method', $saleMethods)
                ->sum(DB::raw('paid - change_amount'))
        );

        $payments = $methods === [] ? 0 : Cents::from(
            CustomerLedger::query()
                ->where('type', CustomerLedger::TYPE_PAYMENT)
                ->whereIn('payment_method', $methods)
                ->whereBetween('created_at', [$from, $to])
                ->sum(DB::raw('ABS(amount)'))
        );

        $reversed = $methods === [] ? 0 : Cents::from(
            CustomerLedger::query()
                ->where('type', CustomerLedger::TYPE_REVERSAL)
                ->whereBetween('created_at', [$from, $to])
                ->whereHas('reversalOf', fn ($q) => $q
                    ->where('type', CustomerLedger::TYPE_PAYMENT)
                    ->whereIn('payment_method', $methods))
                ->sum(DB::raw('ABS(amount)'))
        );

        $refunds = $refundMethods === [] ? 0 : SaleReturn::query()
            ->whereBetween('returned_at', [$from, $to])
            ->whereIn('refund_method', $refundMethods)
            ->get()
            ->sum(fn (SaleReturn $r) => Cents::from($r->cashAmount()));

        $drawer = 0;

        if ($account->holdsCash()) {
            $in = Cents::from(CashMovement::query()
                ->where('type', CashMovement::IN)->whereBetween('moved_at', [$from, $to])->sum('amount'));
            $out = Cents::from(CashMovement::query()
                ->where('type', CashMovement::OUT)->whereBetween('moved_at', [$from, $to])->sum('amount'));

            $drawer = $in - $out;
        }

        $byType = AccountEntry::query()
            ->where('money_account_id', $account->id)
            ->selectRaw('type, SUM(amount) as total')
            ->groupBy('type')
            ->pluck('total', 'type');

        $entry = fn (string $type): int => Cents::from($byType[$type] ?? 0);

        $opening = Cents::from($account->opening_balance);

        return [
            'opening'           => $opening,
            'sales'             => $sales,
            'customer_payments' => $payments,
            'payments_reversed' => $reversed,
            'refunds'           => $refunds,
            'drawer'            => $drawer,
            'transfers_in'      => $entry(AccountEntry::TRANSFER_IN),
            'transfers_out'     => $entry(AccountEntry::TRANSFER_OUT),   // negative
            'expenses'          => $entry(AccountEntry::EXPENSE),        // negative
            'corrections'       => $entry(AccountEntry::ADJUSTMENT),
            'suppliers'         => $entry(AccountEntry::SUPPLIER_PAYMENT) + $entry(AccountEntry::SUPPLIER_REFUND),
            'journal'           => $entry(AccountEntry::JOURNAL),
            'balance'           => $opening + $sales + $payments - $reversed - $refunds + $drawer + $entry(AccountEntry::JOURNAL)
                + $entry(AccountEntry::TRANSFER_IN) + $entry(AccountEntry::TRANSFER_OUT)
                + $entry(AccountEntry::EXPENSE) + $entry(AccountEntry::ADJUSTMENT)
                + $entry(AccountEntry::SUPPLIER_PAYMENT) + $entry(AccountEntry::SUPPLIER_REFUND),
        ];
    }

    /** @param list<string> $methods */
    private function expand(array $methods, array $aliases): array
    {
        $out = $methods;

        foreach ($methods as $m) {
            $out = [...$out, ...($aliases[$m] ?? [])];
        }

        return array_values(array_unique($out));
    }

    // ------------------------------------------------------------------ money movements

    /** Move money between two accounts, e.g. a bank deposit from the till. Two linked entries. */
    public function transfer(
        MoneyAccount $from,
        MoneyAccount $to,
        float|int|string $amount,
        ?string $note,
        ?int $userId,
    ): void {
        if ($from->is($to)) {
            throw ValidationException::withMessages(['to_account_id' => 'Choose two different accounts.']);
        }

        $cents = $this->positive($amount);

        DB::transaction(function () use ($from, $to, $cents, $note, $userId) {
            $this->assertUsable($from);
            $this->assertUsable($to);
            $this->assertEnough($from, $cents);

            $link = (string) Str::uuid();
            $now  = now();
            $note = trim((string) $note);

            AccountEntry::create([
                'money_account_id' => $from->id,
                'user_id'          => $userId,
                'type'             => AccountEntry::TRANSFER_OUT,
                'amount'           => -round($cents / 100, 2),
                'transfer_uuid'    => $link,
                'note'             => $this->limit('To ' . $to->name . ($note !== '' ? ': ' . $note : '')),
                'entry_date'       => $now,
            ]);

            AccountEntry::create([
                'money_account_id' => $to->id,
                'user_id'          => $userId,
                'type'             => AccountEntry::TRANSFER_IN,
                'amount'           => round($cents / 100, 2),
                'transfer_uuid'    => $link,
                'note'             => $this->limit('From ' . $from->name . ($note !== '' ? ': ' . $note : '')),
                'entry_date'       => $now,
            ]);
        });
    }

    /** A shop expense (rent, electricity, tea...) paid out of one account. */
    public function expense(
        MoneyAccount $account,
        float|int|string $amount,
        string $category,
        ?string $note,
        ?int $userId,
    ): AccountEntry {
        $expenses = app(ExpenseService::class);
        $expenses->assertOfficePc();
        $category = $expenses->activeCategory($category);
        $cents = $this->positive($amount);

        return DB::transaction(function () use ($account, $cents, $category, $note, $userId) {
            $this->assertUsable($account);
            $this->assertEnough($account, $cents);

            return AccountEntry::create([
                'money_account_id' => $account->id,
                'user_id'          => $userId,
                'type'             => AccountEntry::EXPENSE,
                'amount'           => -round($cents / 100, 2),
                'category'         => trim($category),
                'note'             => $note !== null && trim($note) !== '' ? trim($note) : null,
                'entry_date'       => now(),
            ]);
        });
    }

    /** Fix a balance after a recount or a mistake. Positive = money found, negative = money missing. */
    public function adjust(
        MoneyAccount $account,
        float|int|string $amount,
        string $reason,
        ?int $userId,
    ): AccountEntry {
        $cents = Cents::from($amount);

        if ($cents === 0) {
            throw ValidationException::withMessages(['amount' => 'A correction cannot be zero.']);
        }

        if (trim($reason) === '') {
            throw ValidationException::withMessages(['reason' => 'Please explain the correction.']);
        }

        return DB::transaction(function () use ($account, $cents, $reason, $userId) {
            $this->assertUsable($account);

            return AccountEntry::create([
                'money_account_id' => $account->id,
                'user_id'          => $userId,
                'type'             => AccountEntry::ADJUSTMENT,
                'amount'           => round($cents / 100, 2),
                'note'             => $this->limit(trim($reason)),
                'entry_date'       => now(),
            ]);
        });
    }

    /**
     * Money paid to a supplier (negative) or handed back by one (positive). Same rules as any money that
     * leaves an account: the account must be on, the till needs an open day, and the money must be there.
     */
    public function supplierEntry(
        MoneyAccount $account,
        float $amount,
        string $note,
        ?string $ledgerUuid,
        ?int $userId,
    ): AccountEntry {
        $cents = Cents::from(abs($amount));

        if ($cents <= 0) {
            throw ValidationException::withMessages(['amount' => 'Enter an amount greater than zero.']);
        }

        $this->assertUsable($account);

        if ($amount < 0) {
            $this->assertEnough($account, $cents);
        }

        return AccountEntry::create([
            'money_account_id' => $account->id,
            'user_id'          => $userId,
            'type'             => $amount < 0 ? AccountEntry::SUPPLIER_PAYMENT : AccountEntry::SUPPLIER_REFUND,
            'amount'           => $amount < 0 ? -round($cents / 100, 2) : round($cents / 100, 2),
            'transfer_uuid'    => $ledgerUuid,   // links the money to its line in the supplier's khata
            'note'             => $this->limit($note),
            'entry_date'       => now(),
        ]);
    }

    /**
     * Money in (+) or out (-) of an account for an accounting voucher, a scheme claim or a cleared cheque.
     * $category says which ("Accounting", "Scheme claim", "Cheque"); $linkUuid points at the record.
     */
    public function journalEntry(MoneyAccount $account, float $amount, string $category, string $note, ?string $linkUuid, ?int $userId, ?\Carbon\CarbonInterface $date = null): AccountEntry
    {
        $cents = Cents::from(abs($amount));

        if ($cents <= 0) {
            throw ValidationException::withMessages(['amount' => 'Enter an amount greater than zero.']);
        }

        $this->assertUsable($account);

        if ($amount < 0) {
            $this->assertEnough($account, $cents);
        }

        return AccountEntry::create([
            'money_account_id' => $account->id,
            'user_id'          => $userId,
            'type'             => AccountEntry::JOURNAL,
            'amount'           => $amount < 0 ? -round($cents / 100, 2) : round($cents / 100, 2),
            'transfer_uuid'    => $linkUuid,
            'category'         => mb_substr($category, 0, 100),
            'note'             => $this->limit($note),
            'entry_date'       => $date ?? now(),
        ]);
    }

    // ------------------------------------------------------------------ guards

    private function positive(float|int|string $amount): int
    {
        $cents = Cents::from($amount);

        if ($cents <= 0) {
            throw ValidationException::withMessages(['amount' => 'Enter an amount greater than zero.']);
        }

        return $cents;
    }

    private function assertUsable(MoneyAccount $account): void
    {
        if (! $account->is_active) {
            throw ValidationException::withMessages(['account' => $account->name . ' is switched off.']);
        }

        // Cash physically moves in or out of the drawer, so the day must be open to count it.
        if ($account->holdsCash()) {
            CashSession::assertDayOpen();
        }
    }

    /** Money cannot leave an account that does not hold it (the drawer is checked as well for the till). */
    private function assertEnough(MoneyAccount $account, int $cents): void
    {
        $balance = $this->balanceCents($account);

        if ($cents > $balance) {
            throw ValidationException::withMessages([
                'amount' => $account->name . ' only holds ' . Cents::format(max($balance, 0))
                    . '. Set its opening balance on the Accounts page if this looks wrong.',
            ]);
        }

        if ($account->holdsCash() && ($session = CashSession::current())) {
            $drawer = Cents::from($this->summaries->forSession($session)['expected']);

            if ($cents > $drawer) {
                throw ValidationException::withMessages([
                    'amount' => 'The drawer should only hold ' . Cents::format(max($drawer, 0)) . ', so that much cannot be taken out.',
                ]);
            }
        }
    }

    private function limit(string $text): string
    {
        return mb_substr($text, 0, 255);
    }
}
