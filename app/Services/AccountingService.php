<?php

namespace App\Services;

use App\Models\JournalEntry;
use App\Models\LedgerHead;
use App\Models\MoneyAccount;
use App\Models\Product;
use App\Support\DeviceIdentity;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Basic accounting on top of what the POS already knows.
 *
 * Cash and bank are the money accounts; customers' and suppliers' khata, stock and sales come from
 * the shop's own records. Heads (capital, loans, furniture, other income / expense) and entries
 * (vouchers) cover everything else, and the balance sheet puts it all on one page.
 */
class AccountingService
{
    public function __construct(private readonly AccountService $accounts)
    {
    }

    // ------------------------------------------------------------------ entries

    /**
     * @param array{kind:string, amount:mixed, debit_head_id?:?int, credit_head_id?:?int, money_account_id?:?int, description?:?string, entry_date?:?string} $data
     */
    public function record(array $data, ?int $userId, ?string $reversesUuid = null): JournalEntry
    {
        $this->assertOffice();

        $kind   = $data['kind'];
        $amount = round((float) ($data['amount'] ?? 0), 2);
        if ($amount <= 0) {
            throw ValidationException::withMessages(['amount' => 'Enter an amount greater than zero.']);
        }

        $debit   = ! empty($data['debit_head_id']) ? LedgerHead::query()->find((int) $data['debit_head_id']) : null;
        $credit  = ! empty($data['credit_head_id']) ? LedgerHead::query()->find((int) $data['credit_head_id']) : null;
        $account = ! empty($data['money_account_id']) ? MoneyAccount::query()->find((int) $data['money_account_id']) : null;

        match ($kind) {
            'receive' => $credit && $account ?: throw ValidationException::withMessages(['credit_head_id' => 'Choose where the money came from and the account it went into.']),
            'pay'     => $debit && $account ?: throw ValidationException::withMessages(['debit_head_id' => 'Choose what the money was paid for and the account it came out of.']),
            'journal' => $debit && $credit && $debit->id !== $credit->id ?: throw ValidationException::withMessages(['debit_head_id' => 'Choose two different heads: one debited, one credited.']),
            default   => throw ValidationException::withMessages(['kind' => 'Choose the kind of entry.']),
        };

        $date = ! empty($data['entry_date']) ? Carbon::parse($data['entry_date'])->setTimeFrom(now()) : now();
        $text = trim((string) ($data['description'] ?? '')) ?: null;

        return DB::transaction(function () use ($kind, $amount, $debit, $credit, $account, $date, $text, $userId, $reversesUuid) {
            $entry = JournalEntry::create([
                'entry_no'         => $this->nextNumber(),
                'kind'             => $kind,
                'debit_head_id'    => $kind === 'receive' ? null : $debit?->id,
                'credit_head_id'   => $kind === 'pay' ? null : $credit?->id,
                'money_account_id' => $kind === 'journal' ? null : $account?->id,
                'amount'           => $amount,
                'description'      => $text !== null ? mb_substr($text, 0, 500) : null,
                'reverses_uuid'    => $reversesUuid,
                'user_id'          => $userId,
                'entry_date'       => $date,
            ]);

            if ($kind !== 'journal') {
                $head = $kind === 'receive' ? $credit : $debit;
                $this->accounts->journalEntry(
                    $account,
                    $kind === 'receive' ? $amount : -$amount,
                    'Accounting',
                    $entry->entry_no . ' ' . $head->name . ($text ? ': ' . $text : ''),
                    $entry->uuid,
                    $userId,
                    $date,
                );
            }

            return $entry;
        });
    }

    /** Undo an entry with its exact opposite (the original stays, both are shown). */
    public function reverse(JournalEntry $entry, ?int $userId): JournalEntry
    {
        if ($entry->reverses_uuid !== null) {
            throw ValidationException::withMessages(['entry' => 'This entry is itself a reversal.']);
        }
        if (JournalEntry::query()->where('reverses_uuid', $entry->uuid)->exists()) {
            throw ValidationException::withMessages(['entry' => 'This entry has already been reversed.']);
        }

        return $this->record(match ($entry->kind) {
            'receive' => ['kind' => 'pay', 'debit_head_id' => $entry->credit_head_id, 'money_account_id' => $entry->money_account_id],
            'pay'     => ['kind' => 'receive', 'credit_head_id' => $entry->debit_head_id, 'money_account_id' => $entry->money_account_id],
            default   => ['kind' => 'journal', 'debit_head_id' => $entry->credit_head_id, 'credit_head_id' => $entry->debit_head_id],
        } + [
            'amount' => $entry->amount, 'description' => 'Reversal of ' . $entry->entry_no,
        ], $userId, $entry->uuid);
    }

    // ------------------------------------------------------------------ balances

    /**
     * Each head with its balance on its own side (an asset's debit balance, a loan's credit balance),
     * as of $to; with $from, also the movement inside the period.
     *
     * @return Collection<int, object{head: LedgerHead, debits: float, credits: float, balance: float, period: float}>
     */
    public function heads(?string $from = null, ?string $to = null): Collection
    {
        $end   = $to ? Carbon::parse($to)->endOfDay() : now();
        $start = $from ? Carbon::parse($from)->startOfDay() : null;

        $sum = fn (string $col, ?Carbon $since) => JournalEntry::query()->whereNotNull($col)->where('entry_date', '<=', $end)
            ->when($since, fn ($q) => $q->where('entry_date', '>=', $since))
            ->selectRaw("{$col} AS head, SUM(amount) AS total")->groupBy($col)->pluck('total', 'head');

        $debits  = $sum('debit_head_id', null);
        $credits = $sum('credit_head_id', null);
        $pDebits  = $start ? $sum('debit_head_id', $start) : collect();
        $pCredits = $start ? $sum('credit_head_id', $start) : collect();

        return LedgerHead::query()->orderBy('type')->orderBy('name')->get()->map(function (LedgerHead $h) use ($debits, $credits, $pDebits, $pCredits) {
            $d = (float) ($debits[$h->id] ?? 0);
            $c = (float) ($credits[$h->id] ?? 0);
            $move = $h->isDebitSide() ? $d - $c : $c - $d;
            $pMove = $h->isDebitSide()
                ? (float) ($pDebits[$h->id] ?? 0) - (float) ($pCredits[$h->id] ?? 0)
                : (float) ($pCredits[$h->id] ?? 0) - (float) ($pDebits[$h->id] ?? 0);

            return (object) [
                'head'    => $h,
                'debits'  => round($d, 2),
                'credits' => round($c, 2),
                'balance' => round((float) $h->opening_balance + $move, 2),
                'period'  => round($pMove, 2),
            ];
        });
    }

    /**
     * The business on one page: what it owns, what it owes, and the owner's share.
     *
     * @return array<string, mixed>
     */
    public function balanceSheet(CustomerReportService $customers, ProfitLossService $profitLoss, string $from, string $to): array
    {
        $heads = $this->heads($from, $to);
        $byType = fn (string $t) => $heads->filter(fn ($r) => $r->head->type === $t)->values();

        $money  = collect($this->accounts->balances())->map(fn ($s) => ['name' => $s['account']->name, 'amount' => (float) $s['balance']]);
        $credit = $customers->marketCredit();   // paisa
        $stock  = (float) Product::query()->where('is_active', true)->where('quantity', '>', 0)->sum(DB::raw('quantity * purchase_price'));

        $suppliers = DB::table('supplier_ledger')->selectRaw('supplier_id, SUM(amount) AS bal')->groupBy('supplier_id')->get();
        $payable   = (float) $suppliers->where('bal', '>', 0)->sum('bal');
        $advances  = (float) -$suppliers->where('bal', '<', 0)->sum('bal');   // paid suppliers in advance

        $assets = collect([
            ...$money->map(fn ($m) => ['name' => $m['name'] . ' (money account)', 'amount' => $m['amount']]),
            ['name' => 'Customers owe (udhaar)', 'amount' => round($credit['receivable'] / 100, 2)],
            ['name' => 'Paid to suppliers in advance', 'amount' => round($advances, 2)],
            ['name' => 'Stock at cost', 'amount' => round($stock, 2)],
            ...$byType('asset')->map(fn ($r) => ['name' => $r->head->name, 'amount' => $r->balance]),
        ])->filter(fn ($r) => $r['amount'] != 0)->values();

        $liabilities = collect([
            ['name' => 'Owed to suppliers', 'amount' => round($payable, 2)],
            ['name' => 'Customer advances', 'amount' => round($credit['advances'] / 100, 2)],
            ...$byType('liability')->map(fn ($r) => ['name' => $r->head->name, 'amount' => $r->balance]),
        ])->filter(fn ($r) => $r['amount'] != 0)->values();

        $capital = $byType('equity')->map(fn ($r) => ['name' => $r->head->name, 'amount' => $r->balance])->values();

        $totalAssets      = round($assets->sum('amount'), 2);
        $totalLiabilities = round($liabilities->sum('amount'), 2);
        $totalCapital     = round($capital->sum('amount'), 2);

        // Income statement for the period: shop profit + other income - other expenses
        $pl          = $profitLoss->forPeriod($from, $to);
        $otherIncome = $byType('income')->map(fn ($r) => ['name' => $r->head->name, 'amount' => $r->period])->filter(fn ($r) => $r['amount'] != 0)->values();
        $otherCosts  = $byType('expense')->map(fn ($r) => ['name' => $r->head->name, 'amount' => $r->period])->filter(fn ($r) => $r['amount'] != 0)->values();

        return [
            'assets'           => $assets,
            'liabilities'      => $liabilities,
            'capital'          => $capital,
            'total_assets'     => $totalAssets,
            'total_liabilities'=> $totalLiabilities,
            'total_capital'    => $totalCapital,
            // What is left for the owner beyond the capital put in: profits kept in the business
            'retained'         => round($totalAssets - $totalLiabilities - $totalCapital, 2),
            'net_worth'        => round($totalAssets - $totalLiabilities, 2),
            'pl'               => $pl,
            'other_income'     => $otherIncome,
            'other_costs'      => $otherCosts,
            'result'           => round($pl['net_profit'] + $otherIncome->sum('amount') - $otherCosts->sum('amount'), 2),
        ];
    }

    // ------------------------------------------------------------------ helpers

    public function assertOffice(): void
    {
        if (DeviceIdentity::isCounter()) {
            throw ValidationException::withMessages(['kind' => 'Accounting entries are made on the office PC.']);
        }
    }

    private function nextNumber(): string
    {
        $base = 'JV-' . DeviceIdentity::tag() . now()->format('Ymd') . '-';
        $last = JournalEntry::query()->where('entry_no', 'like', $base . '%')->orderByDesc('entry_no')->value('entry_no');

        return $base . str_pad((string) ($last ? ((int) substr($last, strlen($base))) + 1 : 1), 4, '0', STR_PAD_LEFT);
    }
}
