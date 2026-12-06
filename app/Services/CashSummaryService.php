<?php

namespace App\Services;

use App\Models\AccountEntry;
use App\Models\CashMovement;
use App\Models\CashSession;
use App\Models\CustomerLedger;
use App\Models\MoneyAccount;
use App\Models\Sale;
use App\Models\User;
use App\Models\SaleReturn;
use App\Support\Cents;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

/**
 * Works out how much cash SHOULD be in the drawer for a session.
 *
 *   expected = opening
 *            + cash taken for sales            (paid - change, cash sales only)
 *            + customer payments in cash       (wasooli)
 *            + manual cash in
 *            - cash refunds and exchange payouts
 *            - cancelled cash customer payments
 *            - manual cash out
 *
 * Exchanges are NOT added separately: the new goods of an exchange are a normal Sale (its cash is
 * counted with the sales) and the money handed back is a SaleReturn (counted with the refunds).
 * Using Exchange.cash_in / cash_out as well would count the same money twice.
 *
 * All additions are done in whole paisa (ints) through Cents, never with floats.
 */
class CashSummaryService
{
    /**
     * Sale methods whose "paid" amount is physical cash. "credit" is the checkout button for a
     * sale left on the customer's account; any amount typed there is handed over at the counter.
     */
    private const CASH_SALE_METHODS = ['cash', Sale::CREDIT_METHOD];

    /** Refund methods that pay money out of the drawer. An exchange pays any difference in cash. */
    private const CASH_REFUND_METHODS = ['cash', 'exchange'];

    /**
     * @return array{opening: float, cash_sales: float, customer_payments: float, payments_reversed: float,
     *               cash_refunds: float, cash_in: float, cash_out: float, expected: float}
     */
    public function forSession(CashSession $session, ?CarbonInterface $until = null): array
    {
        $from = $session->opened_at;
        $to   = $until ?? $session->closed_at ?? now();

        $opening = Cents::from($session->opening_cash);

        $cashSales = Cents::from(
            Sale::query()->local()
                ->whereBetween('sold_at', [$from, $to])
                ->whereIn('payment_method', self::CASH_SALE_METHODS)
                ->sum(DB::raw('paid - change_amount'))
        );

        // created_at (not entry_date): a payment may be back-dated, but the cash arrived now.
        $payments = Cents::from(
            CustomerLedger::query()->local()
                ->where('type', CustomerLedger::TYPE_PAYMENT)
                ->where('payment_method', 'cash')
                ->whereBetween('created_at', [$from, $to])
                ->sum(DB::raw('ABS(amount)'))
        );

        // A cancelled cash payment means the shop gives that money back.
        $reversed = Cents::from(
            CustomerLedger::query()->local()
                ->where('type', CustomerLedger::TYPE_REVERSAL)
                ->whereBetween('created_at', [$from, $to])
                ->whereHas('reversalOf', fn ($q) => $q
                    ->where('type', CustomerLedger::TYPE_PAYMENT)
                    ->where('payment_method', 'cash'))
                ->sum(DB::raw('ABS(amount)'))
        );

        $refunds = SaleReturn::query()->local()
            ->whereBetween('returned_at', [$from, $to])
            ->whereIn('refund_method', self::CASH_REFUND_METHODS)
            ->get()
            ->sum(fn (SaleReturn $r) => Cents::from($r->cashAmount()));

        $in = Cents::from(
            CashMovement::query()
                ->where('cash_session_id', $session->id)
                ->where('type', CashMovement::IN)
                ->sum('amount')
        );

        $out = Cents::from(
            CashMovement::query()
                ->where('cash_session_id', $session->id)
                ->where('type', CashMovement::OUT)
                ->sum('amount')
        );

        // Transfers, expenses and corrections made on the cash account (Accounts page) move real cash too.
        [$accountIn, $accountOut] = $this->cashAccountEntries($from, $to);
        $in  += $accountIn;
        $out += $accountOut;

        $expected = $opening + $cashSales + $payments + $in - $refunds - $reversed - $out;

        return [
            'opening'           => $this->toMoney($opening),
            'cash_sales'        => $this->toMoney($cashSales),
            'customer_payments' => $this->toMoney($payments),
            'payments_reversed' => $this->toMoney($reversed),
            'cash_refunds'      => $this->toMoney($refunds),
            'cash_in'           => $this->toMoney($in),
            'cash_out'          => $this->toMoney($out),
            'expected'          => $this->toMoney($expected),
        ];
    }

    /**
     * Everything that is NOT physical cash during the session: card, Easypaisa, JazzCash and bank
     * sales, non-cash customer payments, and the udhaar given. Informational only: it never changes
     * the expected cash.
     *
     * @return array{
     *   sales: array<string, array{label: string, bills: int, received: float}>,
     *   customer_payments: array<string, array{label: string, received: float}>,
     *   credit_given: float
     * }
     */
    public function paymentBreakdown(CashSession $session, ?CarbonInterface $until = null): array
    {
        $from = $session->opened_at;
        $to   = $until ?? $session->closed_at ?? now();

        $sales      = [];
        $creditCents = 0;

        $rows = Sale::query()->local()
            ->whereBetween('sold_at', [$from, $to])
            ->selectRaw('payment_method, COUNT(*) as bills, SUM(paid - change_amount) as received, SUM(credit_amount) as credit')
            ->groupBy('payment_method')
            ->get();

        foreach ($rows as $row) {
            $creditCents += Cents::from($row->credit);

            if (in_array($row->payment_method, self::CASH_SALE_METHODS, true)) {
                continue; // cash and credit-button sales are part of the cash figures
            }

            $sales[$row->payment_method] = [
                'label'    => Sale::PAYMENT_METHODS[$row->payment_method] ?? ucfirst((string) $row->payment_method),
                'bills'    => (int) $row->bills,
                'received' => $this->toMoney(Cents::from($row->received)),
            ];
        }

        $payments = [];

        $paymentRows = CustomerLedger::query()->local()
            ->where('type', CustomerLedger::TYPE_PAYMENT)
            ->where(fn ($q) => $q->where('payment_method', '!=', 'cash')->orWhereNull('payment_method'))
            ->whereBetween('created_at', [$from, $to])
            ->selectRaw('payment_method, SUM(ABS(amount)) as received')
            ->groupBy('payment_method')
            ->get();

        foreach ($paymentRows as $row) {
            $key = $row->payment_method ?? 'other';

            $payments[$key] = [
                'label'    => CustomerLedger::PAYMENT_METHODS[$key] ?? 'Other',
                'received' => $this->toMoney(Cents::from($row->received)),
            ];
        }

        return [
            'sales'             => $sales,
            'customer_payments' => $payments,
            'credit_given'      => $this->toMoney($creditCents),
        ];
    }

    /**
     * The same cash figures as forSession(), split by the user who did each transaction.
     * Opening cash + the `net` of every row = the expected cash of the whole drawer.
     *
     * @return list<array{user_id: int, name: string, cash_sales: float, customer_payments: float,
     *                    cash_in: float, cash_refunds: float, payments_reversed: float,
     *                    cash_out: float, net: float}>
     */
    public function byUser(CashSession $session, ?CarbonInterface $until = null): array
    {
        $from = $session->opened_at;
        $to   = $until ?? $session->closed_at ?? now();

        /** @var array<int, array<string, int>> $rows userId (0 = unknown) => cents per bucket */
        $rows = [];

        $add = function (?int $userId, string $bucket, int $cents) use (&$rows): void {
            $userId ??= 0;
            $rows[$userId] ??= [
                'cash_sales' => 0, 'customer_payments' => 0, 'cash_in' => 0,
                'cash_refunds' => 0, 'payments_reversed' => 0, 'cash_out' => 0,
            ];
            $rows[$userId][$bucket] += $cents;
        };

        Sale::query()->local()
            ->whereBetween('sold_at', [$from, $to])
            ->whereIn('payment_method', self::CASH_SALE_METHODS)
            ->selectRaw('user_id, SUM(paid - change_amount) as total')
            ->groupBy('user_id')
            ->get()
            ->each(fn ($r) => $add($r->user_id, 'cash_sales', Cents::from($r->total)));

        CustomerLedger::query()->local()
            ->where('type', CustomerLedger::TYPE_PAYMENT)
            ->where('payment_method', 'cash')
            ->whereBetween('created_at', [$from, $to])
            ->selectRaw('user_id, SUM(ABS(amount)) as total')
            ->groupBy('user_id')
            ->get()
            ->each(fn ($r) => $add($r->user_id, 'customer_payments', Cents::from($r->total)));

        CustomerLedger::query()->local()
            ->where('type', CustomerLedger::TYPE_REVERSAL)
            ->whereBetween('created_at', [$from, $to])
            ->whereHas('reversalOf', fn ($q) => $q
                ->where('type', CustomerLedger::TYPE_PAYMENT)
                ->where('payment_method', 'cash'))
            ->selectRaw('user_id, SUM(ABS(amount)) as total')
            ->groupBy('user_id')
            ->get()
            ->each(fn ($r) => $add($r->user_id, 'payments_reversed', Cents::from($r->total)));

        SaleReturn::query()->local()
            ->whereBetween('returned_at', [$from, $to])
            ->whereIn('refund_method', self::CASH_REFUND_METHODS)
            ->get()
            ->each(fn (SaleReturn $r) => $add($r->user_id, 'cash_refunds', Cents::from($r->cashAmount())));

        CashMovement::query()
            ->where('cash_session_id', $session->id)
            ->selectRaw('user_id, type, SUM(amount) as total')
            ->groupBy('user_id', 'type')
            ->get()
            ->each(fn ($r) => $add(
                $r->user_id,
                $r->type === CashMovement::IN ? 'cash_in' : 'cash_out',
                Cents::from($r->total),
            ));

        if ($cash = MoneyAccount::cashAccount()) {
            AccountEntry::query()->local()
                ->where('money_account_id', $cash->id)
                ->whereBetween('entry_date', [$from, $to])
                ->selectRaw('user_id, SUM(CASE WHEN amount > 0 THEN amount ELSE 0 END) as money_in, SUM(CASE WHEN amount < 0 THEN -amount ELSE 0 END) as money_out')
                ->groupBy('user_id')
                ->get()
                ->each(function ($r) use ($add) {
                    $add($r->user_id, 'cash_in', Cents::from($r->money_in));
                    $add($r->user_id, 'cash_out', Cents::from($r->money_out));
                });
        }

        $names = User::query()->whereIn('id', array_filter(array_keys($rows)))->pluck('name', 'id');

        $out = [];
        foreach ($rows as $userId => $b) {
            $net = $b['cash_sales'] + $b['customer_payments'] + $b['cash_in']
                 - $b['cash_refunds'] - $b['payments_reversed'] - $b['cash_out'];

            $out[] = [
                'user_id'           => $userId,
                'name'              => $userId === 0 ? 'Unknown' : ($names[$userId] ?? 'Deleted user'),
                'cash_sales'        => $this->toMoney($b['cash_sales']),
                'customer_payments' => $this->toMoney($b['customer_payments']),
                'cash_in'           => $this->toMoney($b['cash_in']),
                'cash_refunds'      => $this->toMoney($b['cash_refunds']),
                'payments_reversed' => $this->toMoney($b['payments_reversed']),
                'cash_out'          => $this->toMoney($b['cash_out']),
                'net'               => $this->toMoney($net),
            ];
        }

        usort($out, fn ($a, $b) => strcmp($a['name'], $b['name']));

        return $out;
    }

    /**
     * Money moved in / out of the cash account by manual account entries while the day was open.
     *
     * @return array{0: int, 1: int} whole paisa: [in, out]
     */
    private function cashAccountEntries(CarbonInterface $from, CarbonInterface $to): array
    {
        $cash = MoneyAccount::cashAccount();

        if (! $cash) {
            return [0, 0];
        }

        $base = AccountEntry::query()->local()
            ->where('money_account_id', $cash->id)
            ->whereBetween('entry_date', [$from, $to]);

        return [
            abs(Cents::from((clone $base)->where('amount', '>', 0)->sum('amount'))),
            abs(Cents::from((clone $base)->where('amount', '<', 0)->sum('amount'))),
        ];
    }

    private function toMoney(int $cents): float
    {
        return round($cents / 100, 2);
    }
}