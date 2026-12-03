<?php

namespace App\Http\Controllers;

use App\Models\CashMovement;
use App\Models\CashSession;
use App\Models\ShopSetting;
use App\Services\CashSessionService;
use App\Services\CashSummaryService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Daily cash: open the drawer, record cash in / out, close the day and compare the counted cash
 * with what the system expects. Permissions are enforced in routes/web.php.
 */
class CashDrawerController extends Controller
{
    private const MONEY = ['required', 'numeric', 'min:0', 'max:9999999999.99'];

    public function index(CashSummaryService $summaries)
    {
        $session = CashSession::current();

        return view('pages.cash-drawer', [
            'shop'       => ShopSetting::current(),
            'session'    => $session,
            'summary'    => $session ? $summaries->forSession($session) : null,
            'movements'  => $session ? $session->movements()->with('user')->latest('moved_at')->get() : collect(),
            'lastClosed' => CashSession::query()->where('status', CashSession::STATUS_CLOSED)->latest('closed_at')->first(),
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

    public function close(Request $request, CashSessionService $service)
    {
        $data = $request->validate([
            'counted_cash' => self::MONEY,
            'closing_note' => ['nullable', 'string', 'max:500'],
        ]);

        $session = CashSession::current();
        abort_if($session === null, 422, 'There is no open day.');

        $closed = $service->close($session, $data['counted_cash'], $data['closing_note'] ?? null, $request->user()?->id);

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
            'totals'   => [
                'short' => (float) CashSession::query()->where('difference', '<', 0)->sum('difference'),
                'over'  => (float) CashSession::query()->where('difference', '>', 0)->sum('difference'),
            ],
        ]);
    }

    public function show(CashSession $cashSession, CashSummaryService $summaries)
    {
        $cashSession->load(['opener', 'closer', 'movements.user']);

        return view('pages.cash-session', [
            'shop'    => ShopSetting::current(),
            'session' => $cashSession,
            // An open day is calculated live; a closed day shows its frozen snapshot.
            'summary' => $cashSession->isOpen() ? $summaries->forSession($cashSession) : $cashSession->summary(),
        ]);
    }
}