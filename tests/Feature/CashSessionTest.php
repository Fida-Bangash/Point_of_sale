<?php

namespace Tests\Feature;

use App\Models\CashMovement;
use App\Models\CashSession;
use App\Models\Sale;
use App\Services\CashSessionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use LogicException;
use Tests\TestCase;

class CashSessionTest extends TestCase
{
    use RefreshDatabase;

    private function sale(string $method, float $total, float $paid, float $change = 0.0): Sale
    {
        static $n = 0;

        return Sale::create([
            'invoice_no'     => 'T-' . ++$n,
            'subtotal'       => $total,
            'discount'       => 0,
            'total'          => $total,
            'paid'           => $paid,
            'change_amount'  => $change,
            'credit_amount'  => 0,
            'payment_method' => $method,
            'status'         => 'completed',
            'sold_at'        => now()->addSecond(),
        ]);
    }

    public function test_only_one_day_can_be_open(): void
    {
        $service = app(CashSessionService::class);
        $service->open(1000, null);

        $this->expectException(ValidationException::class);
        $service->open(500, null);
    }

    public function test_expected_cash_counts_only_real_cash_and_detects_a_shortage(): void
    {
        $service = app(CashSessionService::class);
        $session = $service->open(1000, null);

        $this->sale('cash', 1000, 1200, 200);   // +1000 cash in the till
        $this->sale('card', 5000, 5000);        // not cash, must be ignored
        $service->addMovement($session, CashMovement::OUT, 100, 'Tea and cleaning', null);

        // expected = 1000 opening + 1000 sales - 100 out = 1900
        try {
            $service->close($session, 1850, null, null);
            $this->fail('A shortage without a note must be rejected.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('closing_note', $e->errors());
        }

        $closed = $service->close($session, 1850, 'Short by 50, checking with staff', null);

        $this->assertSame('closed', $closed->status);
        $this->assertSame('1900.00', $closed->expected_cash);
        $this->assertSame('-50.00', $closed->difference);
        $this->assertNull($closed->open_marker);
    }

    public function test_a_closed_day_is_locked(): void
    {
        $service = app(CashSessionService::class);
        $session = $service->open(0, null);
        $closed  = $service->close($session, 0, null, null);

        $this->expectException(LogicException::class);
        $closed->update(['counted_cash' => 999]);
    }

    public function test_cash_cannot_be_taken_out_beyond_expected_cash(): void
    {
        $service = app(CashSessionService::class);
        $session = $service->open(100, null);

        $this->expectException(ValidationException::class);
        $service->addMovement($session, CashMovement::OUT, 500, 'Too much', null);
    }
}