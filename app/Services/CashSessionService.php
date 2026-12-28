<?php

namespace App\Services;

use App\Models\CashAdjustment;
use App\Models\CashMovement;
use App\Models\CashSession;
use App\Support\Cents;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Opening, closing and adjusting the cash drawer. Every rule lives here, so the controller stays thin
 * and the same rules apply to any future caller (API, tests, sync).
 */
class CashSessionService
{
    public function __construct(private readonly CashSummaryService $summaries)
    {
    }

    /** Start a day. Only one drawer can be open at a time. */
    public function open(float|int|string $openingCash, ?int $userId, ?string $note = null): CashSession
    {
        try {
            return DB::transaction(function () use ($openingCash, $userId, $note) {
                if (CashSession::query()->where('is_remote', false)->where('status', CashSession::STATUS_OPEN)->lockForUpdate()->exists()) {
                    throw ValidationException::withMessages([
                        'opening_cash' => 'A day is already open. Close it before starting a new one.',
                    ]);
                }

                return CashSession::create([
                    'opened_by'    => $userId,
                    'opened_at'    => now(),
                    'status'       => CashSession::STATUS_OPEN,
                    'open_marker'  => 1,
                    'opening_cash' => round((float) $openingCash, 2),
                    'opening_note' => $note,
                ]);
            });
        } catch (UniqueConstraintViolationException) {
            // Two cashiers pressed "Open" at the same instant; the unique open_marker stopped the second.
            throw ValidationException::withMessages([
                'opening_cash' => 'A day is already open. Close it before starting a new one.',
            ]);
        }
    }

    /** The shop's day was opened on another PC: start this PC's own drawer with it, holding no cash yet. */
    public function joinShopDay(?int $userId): CashSession
    {
        $opener = CashSession::openElsewhere()->first()?->opener?->name;

        try {
            return $this->open(0, $userId, 'Started by itself with the shop\'s day' . ($opener ? ' (opened by ' . $opener . ')' : '') . '.');
        } catch (ValidationException $e) {
            // Another request on this PC opened the drawer at the same moment: use that one.
            return CashSession::current() ?? throw $e;
        }
    }

    /** Money put into or taken out of the drawer by hand (owner drawing, petty expense, bank deposit...). */
    public function addMovement(
        CashSession $session,
        string $type,
        float|int|string $amount,
        string $reason,
        ?int $userId,
    ): CashMovement {
        return DB::transaction(function () use ($session, $type, $amount, $reason, $userId) {
            $locked = CashSession::query()->lockForUpdate()->findOrFail($session->id);

            if (! $locked->isOpen()) {
                throw ValidationException::withMessages(['amount' => 'This day is already closed.']);
            }

            $amount = round((float) $amount, 2);

            if ($type === CashMovement::OUT) {
                $expected = Cents::from($this->summaries->forSession($locked)['expected']);

                if (Cents::from($amount) > $expected) {
                    throw ValidationException::withMessages([
                        'amount' => 'The drawer should only hold ' . number_format($expected / 100, 2)
                            . ', so that much cannot be taken out.',
                    ]);
                }
            }

            return CashMovement::create([
                'cash_session_id' => $locked->id,
                'user_id'         => $userId,
                'type'            => $type,
                'amount'          => $amount,
                'reason'          => $reason,
                'moved_at'        => now(),
            ]);
        });
    }

    /**
     * Close the day: freeze the figures, compare them with the cash that was counted, and store the
     * difference. A note is mandatory when the drawer is short or over.
     */
    public function close(CashSession $session, float|int|string $counted, ?string $note, ?int $userId): CashSession
    {
        return DB::transaction(function () use ($session, $counted, $note, $userId) {
            $locked = CashSession::query()->lockForUpdate()->findOrFail($session->id);

            if (! $locked->isOpen()) {
                throw ValidationException::withMessages(['counted_cash' => 'This day is already closed.']);
            }

            $closedAt = now();
            $summary  = $this->summaries->forSession($locked, $closedAt);

            $countedCents  = Cents::from($counted);
            $expectedCents = Cents::from($summary['expected']);
            $diffCents     = $countedCents - $expectedCents;

            if ($diffCents !== 0 && blank($note)) {
                throw ValidationException::withMessages([
                    'closing_note' => 'The drawer is ' . ($diffCents < 0 ? 'short' : 'over') . ' by '
                        . number_format(abs($diffCents) / 100, 2) . '. Please write a note explaining it.',
                ]);
            }

            $locked->update([
                'status'            => CashSession::STATUS_CLOSED,
                'open_marker'       => null,
                'closed_by'         => $userId,
                'closed_at'         => $closedAt,
                'cash_sales'        => $summary['cash_sales'],
                'customer_payments' => $summary['customer_payments'],
                'payments_reversed' => $summary['payments_reversed'],
                'cash_refunds'      => $summary['cash_refunds'],
                'cash_in'           => $summary['cash_in'],
                'cash_out'          => $summary['cash_out'],
                'expected_cash'     => $summary['expected'],
                'counted_cash'      => round($countedCents / 100, 2),
                'difference'        => round($diffCents / 100, 2),
                'closing_note'      => $note,
            ]);

            return $locked->refresh();
        });
    }

    /**
     * Correct a CLOSED day without touching it. The closing figures stay frozen; the correction is its
     * own append-only record with a mandatory reason. Positive = cash that turned up (the shortage
     * shrinks); negative = more cash found missing.
     */
    public function adjustClosed(
        CashSession $session,
        float|int|string $amount,
        string $reason,
        ?int $userId,
    ): CashAdjustment {
        return DB::transaction(function () use ($session, $amount, $reason, $userId) {
            $locked = CashSession::query()->lockForUpdate()->findOrFail($session->id);

            if ($locked->isOpen()) {
                throw ValidationException::withMessages([
                    'amount' => 'This day is still open. Close it first, or record a cash in / out entry.',
                ]);
            }

            $cents = Cents::from($amount);

            if ($cents === 0) {
                throw ValidationException::withMessages(['amount' => 'A correction cannot be zero.']);
            }

            $reason = trim($reason);

            if ($reason === '') {
                throw ValidationException::withMessages(['reason' => 'Please explain the correction.']);
            }

            return CashAdjustment::create([
                'cash_session_id' => $locked->id,
                'user_id'         => $userId,
                'amount'          => round($cents / 100, 2),
                'reason'          => $reason,
                'adjusted_at'     => now(),
            ]);
        });
    }
}
