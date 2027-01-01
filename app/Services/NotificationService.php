<?php

namespace App\Services;

use App\Http\Controllers\StockController;
use App\Models\CashSession;
use App\Models\Cheque;
use App\Models\HeldBillRecord;
use App\Models\Product;
use App\Models\PurchaseRequest;
use App\Models\ShopSetting;
use App\Models\User;
use App\Support\Language;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * The bell in the header. Nothing is stored when something happens: the list is read from the shop's own records
 * (which sync brings from the other PCs), limited to what the person's role may open. Only "read" is remembered.
 *
 * Every notification carries tokens: what it is about. "3 products are low" is unread again when a fourth
 * product runs low, but not when one of the three is sold once more.
 */
class NotificationService
{
    /** Events (a day closed, a request answered ...) stay in the list this long. */
    private const DAYS = 7;

    private const CACHE_SECONDS = 60;

    /** @return list<array{key: string, icon: string, tone: string, title: string, text: string, at: ?string, url: string, unread: bool}> */
    public function for(User $user, bool $fresh = false): array
    {
        if ($fresh) {
            Cache::forget($this->cacheKey($user));
        }

        // Reading the records on every page would slow the app down, so the list may be a minute old
        $items = Cache::remember($this->cacheKey($user), self::CACHE_SECONDS, fn () => $this->build($user));
        $read = DB::table('notification_reads')->where('user_id', $user->id)->pluck('tokens', 'key')
            ->map(fn ($json) => json_decode($json, true) ?: []);

        return array_map(function (array $n) use ($read) {
            $n['unread'] = array_diff($n['tokens'], $read[$n['key']] ?? []) !== [];

            return $n;
        }, $items);
    }

    public function markRead(User $user, ?string $key = null): void
    {
        foreach ($this->for($user) as $n) {
            if ($key === null || $n['key'] === $key) {
                DB::table('notification_reads')->upsert(
                    [['user_id' => $user->id, 'key' => $n['key'], 'tokens' => json_encode($n['tokens']), 'created_at' => now(), 'updated_at' => now()]],
                    ['user_id', 'key'], ['tokens', 'updated_at']
                );
            }
        }

        DB::table('notification_reads')->where('user_id', $user->id)->where('key', 'like', '%:%')
            ->where('updated_at', '<', now()->subDays(self::DAYS * 4))->delete();
    }

    /** A product was restocked, a request answered ... on this PC: the next page shows it at once. */
    public static function watch(): void
    {
        $changed = fn () => DB::afterCommit(fn () => Cache::forever('notifications.version', Str::random(8)));

        foreach ([Product::class, PurchaseRequest::class, CashSession::class, Cheque::class, HeldBillRecord::class] as $model) {
            $model::saved($changed);
            $model::deleted($changed);
        }
    }

    private function cacheKey(User $user): string
    {
        return "notifications.{$user->id}.{$user->role}.".app()->getLocale().'.'.Cache::get('notifications.version', 0);
    }

    private function build(User $user): array
    {
        $items = [...$this->stock($user), ...$this->cheques($user), ...$this->update($user)];
        $this->forgetSolved($user, $items);

        $events = [...$this->days($user), ...$this->requests($user), ...$this->heldBills($user)];
        usort($events, fn ($a, $b) => $b['at'] <=> $a['at']);

        return [...$items, ...array_slice($events, 0, 50)];
    }

    private function item(string $key, string $icon, string $tone, string $title, string $text, string $url, ?Carbon $at = null, array $tokens = ['1']): array
    {
        return compact('key', 'icon', 'tone', 'title', 'text', 'url', 'tokens') + ['at' => $at?->toDateTimeString()];
    }

    /** A product that was restocked is news again when it runs low the next time. */
    private function forgetSolved(User $user, array $items): void
    {
        $now = array_column($items, 'tokens', 'key');

        foreach (DB::table('notification_reads')->where('user_id', $user->id)->where('key', 'not like', '%:%')->get() as $row) {
            $old = json_decode($row->tokens, true) ?: [];
            $kept = array_values(array_intersect($old, $now[$row->key] ?? []));

            if (count($kept) !== count($old)) {
                DB::table('notification_reads')->where('id', $row->id)->update(['tokens' => json_encode($kept)]);
            }
        }
    }

    private function stock(User $user): array
    {
        if (! $user->can('inventory.view')) {
            return [];
        }

        $list = [];
        $low = StockController::lowStockQuery()->orderBy('quantity')->orderBy('name')->get(['id', 'name', 'quantity']);
        $out = $low->filter(fn ($p) => (float) $p->quantity <= 0);
        $left = $low->reject(fn ($p) => (float) $p->quantity <= 0);
        $names = fn ($c) => $c->take(3)->implode('name', ', ').($c->count() > 3 ? ' '.__('and :count more', ['count' => $c->count() - 3]) : '');

        if ($out->isNotEmpty()) {
            $list[] = $this->item('out-of-stock', 'alert-circle', 'danger', $out->count() === 1 ? __('1 product is out of stock') : __(':count products are out of stock', ['count' => $out->count()]), $names($out), route('low-stocks'),
                tokens: $out->map(fn ($p) => (string) $p->id)->values()->all());
        }
        if ($left->isNotEmpty()) {
            $list[] = $this->item('low-stock', 'package', 'warning', $left->count() === 1 ? __('1 product is low on stock') : __(':count products are low on stock', ['count' => $left->count()]), $names($left), route('low-stocks'),
                tokens: $left->map(fn ($p) => (string) $p->id)->values()->all());
        }

        $lots = app(StockAgeService::class)->expiryLots(7);
        if ($lots->isNotEmpty()) {
            $products = $lots->pluck('product')->unique('id');
            $expired = $lots->where('days_left', '<', 0)->pluck('product')->unique('id')->count();
            $list[] = $this->item('expiry', 'clock', $expired ? 'danger' : 'warning',
                $products->count() === 1 ? __('1 product expired or expiring within 7 days') : __(':count products expired or expiring within 7 days', ['count' => $products->count()]), $names($products), route('expiry'),
                tokens: $lots->map(fn ($l) => $l->item_id.($l->days_left < 0 ? 'x' : ''))->values()->all());
        }

        return $list;
    }

    private function cheques(User $user): array
    {
        if (! $user->can('cheques.manage')) {
            return [];
        }

        $due = Cheque::query()->where('status', Cheque::PENDING)->where('cheque_date', '<=', today()->addDay()->endOfDay())->get(['id', 'uuid', 'amount']);

        return $due->isEmpty() ? [] : [$this->item('cheques', 'credit-card', 'warning',
            $due->count() === 1 ? __('1 cheque due by tomorrow') : __(':count cheques due by tomorrow', ['count' => $due->count()]),
            __(':amount in total', ['amount' => ShopSetting::current()->money($due->sum('amount'))]), route('cheques'), tokens: $due->pluck('uuid')->all())];
    }

    private function update(User $user): array
    {
        if (! config('nativephp-internal.running') || ! $user->can('updates.manage') || Cache::get('update.status') !== 'downloaded') {
            return [];
        }

        $version = (string) Cache::get('update.version');

        return [$this->item('update', 'download', 'info', __('A new version is ready'), $version === '' ? __('Open Updates to install it.') : __('Version :version. Open Updates to install it.', ['version' => $version]), url('/updates'), tokens: [$version ?: 'new'])];
    }

    /** Opening and closing the day, with the cash difference. */
    private function days(User $user): array
    {
        if (! $user->can('cash.history')) {
            return [];
        }

        $since = now()->subDays(self::DAYS);
        $list = [];
        $days = CashSession::query()->with('adjustments')->where(fn ($q) => $q->where('opened_at', '>=', $since)->orWhere('closed_at', '>=', $since))
            ->latest('opened_at')->limit(50)->get();
        $names = User::query()->whereIn('id', $days->pluck('opened_by')->merge($days->pluck('closed_by'))->filter()->unique())->pluck('name', 'id');
        $money = fn ($n) => ShopSetting::current()->money($n);

        foreach ($days as $d) {
            $url = route('cash-sessions.show', $d);

            if ($d->opened_at >= $since && $d->opened_by !== $user->id) {
                $list[] = $this->item("day-opened:{$d->uuid}", 'sunrise', 'info', __(':name opened the day', ['name' => $names[$d->opened_by] ?? __('Someone')]),
                    __('Opening cash :opening_cash', ['opening_cash' => $money($d->opening_cash)]), $url, $d->opened_at);
            }
            if ($d->status === CashSession::STATUS_CLOSED && $d->closed_at >= $since && $d->closed_by !== $user->id) {
                $diff = $d->adjustedDifference();
                $list[] = $this->item("day-closed:{$d->uuid}", 'sunset', $diff < 0 ? 'danger' : ($diff > 0 ? 'warning' : 'success'),
                    __(':name closed the day', ['name' => $names[$d->closed_by] ?? __('Someone')]),
                    $diff == 0 ? ((float) $d->difference == 0 ? __('The cash was correct') : __('The cash difference was corrected')) : ($diff < 0 ? __(':amount short', ['amount' => $money(abs($diff))]) : __(':amount extra', ['amount' => $money(abs($diff))])), $url, $d->closed_at);
            }
        }

        return $list;
    }

    /** Requests for goods: waiting ones for who orders, the answer for who asked. */
    private function requests(User $user): array
    {
        $qty = fn (PurchaseRequest $r) => rtrim(rtrim((string) $r->quantity, '0'), '.');
        $list = [];

        if ($user->can('purchases.manage') && $user->can('purchases.request')) {
            foreach (PurchaseRequest::query()->with('user:id,name')->where('status', PurchaseRequest::PENDING)
                ->where(fn ($q) => $q->whereNull('user_id')->orWhere('user_id', '!=', $user->id))->latest('requested_at')->limit(20)->get() as $r) {
                $list[] = $this->item("request:{$r->uuid}", 'shopping-cart', 'warning', __(':name asked for goods', ['name' => $r->user?->name ?? __('Someone')]),
                    __(':product, quantity :quantity', ['product' => $r->product_name, 'quantity' => $qty($r)]), route('purchase-requests'), $r->requested_at);
            }
        }

        if ($user->can('purchases.request')) {
            foreach (PurchaseRequest::query()->where('user_id', $user->id)->where('status', '!=', PurchaseRequest::PENDING)
                ->where('handled_at', '>=', now()->subDays(self::DAYS))->latest('handled_at')->limit(20)->get() as $r) {
                if ($r->handled_by === $user->id) {
                    continue;
                }
                $list[] = $this->item("answer:{$r->uuid}", 'check-square', $r->status === PurchaseRequest::REJECTED ? 'danger' : 'success',
                    __('Your request').': '.$r->statusLabel(), $r->product_name.($r->reply ? '. '.Language::note($r->reply) : ''),
                    route('purchase-requests', ['status' => $r->status]), $r->handled_at, [$r->status]);
            }
        }

        return $list;
    }

    private function heldBills(User $user): array
    {
        if (! $user->can('held.view_all')) {
            return [];
        }

        return HeldBillRecord::query()->where('status', HeldBillRecord::DELETED)->where('closed_at', '>=', now()->subDays(self::DAYS))
            ->where(fn ($q) => $q->whereNull('closed_by')->orWhere('closed_by', '!=', $user->id))->latest('closed_at')->limit(20)->get()
            ->map(fn (HeldBillRecord $b) => $this->item("held-deleted:{$b->uuid}", 'trash-2', 'danger', __(':name deleted a held bill', ['name' => $b->closed_by_name ?? __('Someone')]),
                ($b->customer_name ?: __('Walk-in customer')).', '.ShopSetting::current()->money($b->total), route('held-bills', ['status' => 'deleted']), $b->closed_at))
            ->all();
    }
}
