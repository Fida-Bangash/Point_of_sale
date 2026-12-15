<?php

namespace App\Services;

use App\Models\AccountEntry;
use App\Models\CashSession;
use App\Models\ExpenseCategory;
use App\Support\DeviceIdentity;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Expenses are account entries of type "expense" (negative amount). A voided expense keeps its row and gets a
 * reversing "adjustment" entry linked by transfer_uuid. Reports count an expense on the day it was spent and
 * leave voided ones out completely, whenever the void happened.
 */
class ExpenseService
{
    /** Every expense (voided ones too) that matches the filters. */
    public function query(array $filters): Builder
    {
        return AccountEntry::query()
            ->where('account_entries.type', AccountEntry::EXPENSE)
            ->when($filters['from'] ?? null, fn ($q, $v) => $q->where('entry_date', '>=', $v . ' 00:00:00'))
            ->when($filters['to'] ?? null, fn ($q, $v) => $q->where('entry_date', '<=', $v . ' 23:59:59'))
            ->when($filters['category'] ?? null, fn ($q, $v) => $q->where('category', $v))
            ->when($filters['account_id'] ?? null, fn ($q, $v) => $q->where('money_account_id', $v));
    }

    /** Expenses that still count: not voided. */
    public function counted(array $filters): Builder
    {
        return $this->query($filters)->whereNotExists(fn ($q) => $q->select(DB::raw(1))
            ->from('account_entries as voids')
            ->where('voids.type', AccountEntry::ADJUSTMENT)
            ->whereColumn('voids.transfer_uuid', 'account_entries.uuid'));
    }

    /** Total spent (a positive number). */
    public function total(array $filters): float
    {
        // "+ 0.0" turns -0.0 (all expenses voided) into 0.0, so it never shows as "-0.00".
        return round(-1 * (float) $this->counted($filters)->sum('amount'), 2) + 0.0;
    }

    public function totalBetween(string $from, string $to): float
    {
        return $this->total(['from' => $from, 'to' => $to]);
    }

    /** @return Collection<int, object{category: string, total: float, count: int}> */
    public function byCategory(array $filters): Collection
    {
        return $this->counted($filters)
            ->selectRaw('category, -SUM(amount) as total, COUNT(*) as count')
            ->groupBy('category')->orderByDesc('total')->toBase()->get()
            ->map(fn ($r) => (object) [
                'category' => (string) $r->category,
                'total'    => round((float) $r->total, 2) + 0.0,
                'count'    => (int) $r->count,
            ]);
    }

    /** Of the given expense uuids, the ones that were voided. */
    public function voidedAmong(iterable $uuids): array
    {
        $uuids = collect($uuids)->filter()->values();

        return $uuids->isEmpty() ? [] : AccountEntry::query()->where('type', AccountEntry::ADJUSTMENT)
            ->whereIn('transfer_uuid', $uuids)->pluck('transfer_uuid')->all();
    }

    /**
     * Expenses and categories are shop records that only an office PC uploads. A counter PC that recorded one
     * would keep it to itself for ever, so it is refused there.
     */
    public function assertOfficePc(): void
    {
        if (DeviceIdentity::isCounter()) {
            $this->fail('Expenses are recorded on the office PC. On this counter PC use Cash out in the cash drawer.');
        }
    }

    /** The active category with this name, or a validation error. Returns the stored spelling. */
    public function activeCategory(string $name): string
    {
        $category = ExpenseCategory::findByName($name);

        if (! $category || ! $category->is_active) {
            throw ValidationException::withMessages([
                'category' => 'Choose an active expense category (add new ones on the Expense Categories page).',
            ]);
        }

        return $category->name;
    }

    public function void(AccountEntry $entry, ?int $userId): AccountEntry
    {
        $this->assertOfficePc();

        return DB::transaction(function () use ($entry, $userId) {
            $entry = AccountEntry::query()->lockForUpdate()->findOrFail($entry->id);
            $account = $entry->account;

            if ($entry->type !== AccountEntry::EXPENSE) {
                $this->fail('Only an expense can be voided.');
            }

            if ($this->voidedAmong([$entry->uuid]) !== []) {
                $this->fail('This expense is already voided.');
            }

            if (! $account) {
                $this->fail('The account of this expense has not arrived on this PC yet.');
            }

            if (! $account->is_active) {
                $this->fail($account->name . ' is switched off.');
            }

            if ($account->holdsCash()) {
                // The money goes back into this PC's drawer, so only the PC that paid it out can take it back.
                if (! AccountEntry::query()->local()->whereKey($entry->id)->exists()) {
                    $this->fail('Void this cash expense on the PC that recorded it.');
                }

                CashSession::assertDayOpen();
            }

            return AccountEntry::create([
                'money_account_id' => $account->id,
                'user_id'          => $userId,
                'type'             => AccountEntry::ADJUSTMENT,
                'amount'           => -1 * (float) $entry->amount,
                'transfer_uuid'    => $entry->uuid,
                'category'         => $entry->category,
                'note'             => 'Voided expense',
                'entry_date'       => now(),
            ]);
        });
    }

    private function fail(string $message): never
    {
        throw ValidationException::withMessages(['expense' => $message]);
    }
}
