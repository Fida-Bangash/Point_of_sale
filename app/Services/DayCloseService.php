<?php

namespace App\Services;

use App\Http\Controllers\StockController;
use App\Models\Cheque;
use App\Models\HeldBill;
use App\Models\PurchaseRequest;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * The list to go through before the day is closed. Nothing here stops the close: it shows what
 * is still open, and the person closing ticks that they have looked at it.
 */
class DayCloseService
{
    public function __construct(private readonly StockAgeService $stock) {}

    /**
     * @return list<array{key: string, label: string, detail: string, ok: bool, url: ?string, link: ?string}>
     *                                                                                                        ok = nothing to look at; a warning otherwise
     */
    public function checklist(?User $user = null): array
    {
        $can = fn (string $ability) => $user === null || $user->can($ability);
        $items = [];

        $held = HeldBill::query()->where(fn ($q) => $q->whereNull('expires_at')->orWhere('expires_at', '>=', now()))->count();
        $items[] = $this->item('held', __('Held bills'), $held === 0,
            $held === 0 ? __('No bills on hold.') : __(':held bill(s) still on hold. Finish or remove them, or they carry into tomorrow.', ['held' => $held]),
            '/pos', __('Open POS'));

        if ($can('cheques.manage')) {
            $due = Cheque::query()->whereIn('status', [Cheque::PENDING, Cheque::DEPOSITED])->whereDate('cheque_date', '<=', today())->count();
            $items[] = $this->item('cheques', __('Cheques due'), $due === 0,
                $due === 0 ? __('No cheque is due today.') : __(':due cheque(s) due today or overdue. Deposit them or mark what happened.', ['due' => $due]),
                '/cheques', __('Cheque register'));
        }

        if ($can('purchases.manage')) {
            $asked = PurchaseRequest::query()->where('status', 'pending')->count();
            $items[] = $this->item('requests', __('Purchase requests'), $asked === 0,
                $asked === 0 ? __('No staff request is waiting.') : __(':asked request(s) for goods are waiting for an answer.', ['asked' => $asked]),
                '/purchase-requests', __('Requests'));
        }

        if ($can('inventory.view')) {
            $low = StockController::lowStockQuery()->count();
            $items[] = $this->item('low', __('Low stock'), $low === 0,
                $low === 0 ? __('Nothing is running low.') : __(':low product(s) are low or out. Order before tomorrow.', ['low' => $low]),
                '/low-stocks', __('Low stock'));

            $expiring = $this->stock->expiryCount(7);
            $items[] = $this->item('expiry', __('Expiry'), $expiring === 0,
                $expiring === 0 ? __('Nothing expired or expiring in 7 days.') : __(':expiring lot(s) expired or expiring within 7 days. Take them off the shelf.', ['expiring' => $expiring]),
                '/expiry', __('Expiry list'));
        }

        // Sync: only when this PC is set up to sync
        if (SyncService::get('sync_url')) {
            $pending = DB::table('sync_queue')->count();
            $last = SyncService::get('last_sync_at');
            $stale = ! $last || Carbon::parse($last)->lt(now()->subHour());
            $items[] = $this->item('sync', __('Sync'), $pending === 0 && ! $stale,
                ($pending === 0 ? __('Everything is sent.') : __(':pending change(s) not sent to the server yet.', ['pending' => $pending]))
                .' '.__('Last sync: :time.', ['time' => $last ? Carbon::parse($last)->diffForHumans() : __('never')]),
                '/sync', __('Sync now'));
        }

        // Backup: only the local SQLite database can be backed up from here
        if (DB::connection()->getDriverName() === 'sqlite' && $can('backup.manage')) {
            $last = SyncService::get('last_backup_at');
            $ok = $last && Carbon::parse($last)->gte(now()->subDay());
            $items[] = $this->item('backup', __('Backup'), (bool) $ok,
                $last ? ($ok ? __('Last backup :last.', ['last' => Carbon::parse($last)->diffForHumans()]) : __('Last backup :last. Take one today.', ['last' => Carbon::parse($last)->diffForHumans()])) : __('No backup taken on this PC yet. Take one today.'),
                '/backup', __('Backup'));
        }

        return $items;
    }

    /** @param list<array{ok: bool}> $items */
    public static function warnings(array $items): int
    {
        return count(array_filter($items, fn ($i) => ! $i['ok']));
    }

    private function item(string $key, string $label, bool $ok, string $detail, ?string $url, ?string $link): array
    {
        return compact('key', 'label', 'detail', 'ok', 'url', 'link');
    }
}
