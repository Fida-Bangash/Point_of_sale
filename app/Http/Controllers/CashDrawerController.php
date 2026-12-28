<?php

namespace App\Http\Controllers;

use App\Models\CashMovement;
use App\Models\CashSession;
use App\Models\ShopSetting;
use App\Services\CashSessionService;
use App\Services\CashSummaryService;
use App\Support\Cents;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Daily cash: open the drawer, record cash in / out, close the day and compare the counted cash
 * with what the system expects. Permissions are enforced in routes/web.php.
 */
class CashDrawerController extends Controller
{
    private const MONEY = ['required', 'numeric', 'min:0', 'max:9999999999.99'];

    public function index(CashSummaryService $summaries, \App\Services\DayCloseService $dayClose)
    {
        $session = CashSession::current();
        $checklist = $session ? $dayClose->checklist(request()->user()) : [];

        return view('pages.cash-drawer', [
            'shop'       => ShopSetting::current(),
            'session'    => $session,
            'summary'    => $session ? $summaries->forSession($session) : null,
            'movements'  => $session ? $session->movements()->with('user')->latest('moved_at')->get() : collect(),
            'lastClosed' => CashSession::query()->where('is_remote', false)->where('status', CashSession::STATUS_CLOSED)->latest('closed_at')->first(),
            'others'     => CashSession::openElsewhere(),
            'checklist'  => $checklist,
            'warnings'   => \App\Services\DayCloseService::warnings($checklist),
        ]);
    }

    public function open(Request $request, CashSessionService $service)
    {
        $data = $request->validate([
            'opening_cash' => self::MONEY,
            'opening_note' => ['nullable', 'string', 'max:500'],
        ]);

        $service->open($data['opening_cash'], $request->user()?->id, $data['opening_note'] ?? null);

        return redirect()->route('cash-drawer')->with('success', 'Day started. The drawer is open.');
    }

    public function storeMovement(Request $request, CashSessionService $service)
    {
        $data = $request->validate([
            'type'   => ['required', Rule::in([CashMovement::IN, CashMovement::OUT])],
            'amount' => ['required', 'numeric', 'gt:0', 'max:9999999999.99'],
            'reason' => ['required', 'string', 'max:255'],
        ]);

        $session = CashSession::current();
        abort_if($session === null, 422, 'There is no open day.');

        $service->addMovement($session, $data['type'], $data['amount'], $data['reason'], $request->user()?->id);

        return redirect()->route('cash-drawer')->with('success', 'Cash movement recorded.');
    }

    public function close(Request $request, CashSessionService $service, \App\Services\DayCloseService $dayClose)
    {
        $data = $request->validate([
            'counted_cash'      => self::MONEY,
            'closing_note'      => ['nullable', 'string', 'max:500'],
            'checklist_checked' => ['nullable', 'boolean'],
        ]);

        $session = CashSession::current();
        abort_if($session === null, 422, 'There is no open day.');

        // The checklist never blocks the close, but open points must be looked at first
        $open = array_values(array_filter($dayClose->checklist($request->user()), fn ($i) => ! $i['ok']));
        if ($open !== [] && $request->has('checklist_checked') && ! $request->boolean('checklist_checked')) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'checklist_checked' => 'Tick that you have gone through the day-close checklist.',
            ]);
        }

        $note = trim((string) ($data['closing_note'] ?? '')) ?: null;
        // An empty note on a short / over day must still be refused, so the checklist is added only to a real note
        // or to a day with no difference
        $even = \App\Support\Cents::from($data['counted_cash']) === \App\Support\Cents::from(app(CashSummaryService::class)->forSession($session)['expected']);
        if ($open !== [] && $request->has('checklist_checked') && ($note !== null || $even)) {
            $note = trim(($note ? $note . ' ' : '') . '[Checklist left open: ' . implode(', ', array_column($open, 'label')) . ']');
            $note = mb_substr($note, 0, 500);
        }

        $closed = $service->close($session, $data['counted_cash'], $note, $request->user()?->id);

        return redirect()->route('cash-sessions.show', $closed)->with('success', 'Day closed.');
    }

    public function history(Request $request)
    {
        $request->validate([
            'from' => ['nullable', 'date'],
            'to'   => ['nullable', 'date', 'after_or_equal:from'],
        ]);

        $sessions = CashSession::query()
            ->with(['opener', 'closer'])
            ->when($request->filled('from'), fn ($q) => $q->whereDate('opened_at', '>=', $request->input('from')))
            ->when($request->filled('to'), fn ($q) => $q->whereDate('opened_at', '<=', $request->input('to')))
            ->latest('opened_at')
            ->paginate(20)
            ->withQueryString();

        return view('pages.cash-history', [
            'shop'     => ShopSetting::current(),
            'sessions' => $sessions,
            'totals'   => $this->differenceTotals(),
        ]);
    }

    public function show(CashSession $cashSession, CashSummaryService $summaries)
    {
        $cashSession->load(['opener', 'closer', 'movements.user', 'adjustments.user']);

        return view('pages.cash-session', [
            'shop'    => ShopSetting::current(),
            'session' => $cashSession,
            // An open day is calculated live; a closed day shows its frozen snapshot.
            'summary' => $cashSession->isOpen() ? $summaries->forSession($cashSession) : $cashSession->summary(),
            // Informational splits: they never change the expected cash.
            'payments' => $summaries->paymentBreakdown($cashSession),
            'cashiers' => $summaries->byUser($cashSession),
        ]);
    }

    /** Fix a closed day by adding a correction record; the closed day itself is never edited. */
    public function adjust(Request $request, CashSession $cashSession, CashSessionService $service)
    {
        $data = $request->validate([
            'amount' => ['required', 'numeric', 'not_in:0', 'between:-9999999999.99,9999999999.99'],
            'reason' => ['required', 'string', 'max:255'],
        ]);

        $service->adjustClosed($cashSession, $data['amount'], $data['reason'], $request->user()?->id);

        return redirect()->route('cash-sessions.show', $cashSession)->with('success', 'Correction recorded.');
    }

    /** Total short / over across closed days, counting later corrections. */
    private function differenceTotals(): array
    {
        $short = 0;
        $over  = 0;

        CashSession::query()
            ->where('status', CashSession::STATUS_CLOSED)
            ->withSum('adjustments as adjusted_by', 'amount')
            ->get()
            ->each(function (CashSession $s) use (&$short, &$over) {
                $cents = Cents::from($s->difference) + Cents::from($s->adjusted_by);

                if ($cents < 0) {
                    $short += $cents;
                } elseif ($cents > 0) {
                    $over += $cents;
                }
            });

        return ['short' => round($short / 100, 2), 'over' => round($over / 100, 2)];
    }
}