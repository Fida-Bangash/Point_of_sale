<?php

namespace App\Services;

use App\Models\AccountEntry;
use App\Models\CashSession;
use App\Models\ExpenseCategory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ExpenseService
{
    /** Expenses plus their reversals. A reversal is an adjustment linked to the original entry. */
    public function query(array $filters): Builder
    {
        return AccountEntry::query()
            ->where(fn ($q) => $q
                ->where('type', AccountEntry::EXPENSE)
                ->orWhere(fn ($r) => $r
                    ->where('type', AccountEntry::ADJUSTMENT)
                    ->whereNotNull('category')
                    ->whereNotNull('transfer_uuid')))
            ->whereBetween('entry_date', [$filters['from'].' 00:00:00', $filters['to'].' 23:59:59'])
            ->when($filters['category'] ?? null, fn ($q, $v) => $q->where('category', $v))
            ->when($filters['account_id'] ?? null, fn ($q, $v) => $q->where('money_account_id', $v));
    }

    public function void(AccountEntry $entry, ?int $userId): void
    {
        DB::transaction(function () use ($entry, $userId) {
            $entry = AccountEntry::query()->lockForUpdate()->findOrFail($entry->id);
            $account = $entry->account;

            if ($entry->type !== AccountEntry::EXPENSE) {
                $this->fail('Only an expense can be voided.');
            }

            if (AccountEntry::query()->where('type', AccountEntry::ADJUSTMENT)
                ->where('transfer_uuid', $entry->uuid)->exists()) {
                $this->fail('This expense is already voided.');
            }

            if (! $account->is_active) {
                $this->fail($account->name.' is switched off.');
            }

            if ($account->holdsCash()) {
                if (! AccountEntry::query()->local()->whereKey($entry->id)->exists()) {
                    $this->fail('Void this cash expense on the PC that recorded it.');
                }

                CashSession::assertDayOpen();
            }

            AccountEntry::create([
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

    /** Adds categories that were typed on the Accounts page. */
    public function importCategories(): void
    {
        AccountEntry::query()->where('type', AccountEntry::EXPENSE)->whereNotNull('category')
            ->distinct()->pluck('category')
            ->each(fn ($name) => ExpenseCategory::firstOrCreate(['name' => $name], ['is_active' => true]));
    }

    private function fail(string $message): never
    {
        throw ValidationException::withMessages(['expense' => $message]);
    }
}