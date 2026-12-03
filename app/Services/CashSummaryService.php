<?php

namespace App\Services;

use App\Models\CashMovement;
use App\Models\CashSession;
use App\Models\CustomerLedger;
use App\Models\Sale;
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
            Sale::query()
                ->whereBetween('sold_at', [$from, $to])
                ->whereIn('payment_method', self::CASH_SALE_METHODS)
                ->sum(DB::raw('paid - change_amount'))
        );

        // created_at (not entry_date): a payment may be back-dated, but the cash arrived now.
        $payments = Cents::from(
            CustomerLedger::query()
                ->where('type', CustomerLedger::TYPE_PAYMENT)
                ->where('payment_method', 'cash')
                ->whereBetween('created_at', [$from, $to])
                ->sum(DB::raw('ABS(amount)'))
        );

        // A cancelled cash payment means the shop gives that money back.
        $reversed = Cents::from(
            CustomerLedger::query()
                ->where('type', CustomerLedger::TYPE_REVERSAL)
                ->whereBetween('created_at', [$from, $to])
                ->whereHas('reversalOf', fn ($q) => $q
                    ->where('type', CustomerLedger::TYPE_PAYMENT)
                    ->where('payment_method', 'cash'))
                ->sum(DB::raw('ABS(amount)'))
        );

        $refunds = SaleReturn::query()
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

    private function toMoney(int $cents): float
    {
        return round($cents / 100, 2);
    }
}