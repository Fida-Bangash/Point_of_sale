<?php

namespace App\Models;

use App\Models\Concerns\Syncable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/**
 * One accounting voucher:
 *  receive: money comes into a money account from a head (credit the head)  — capital, loan taken, other income
 *  pay:     money goes out of a money account to a head (debit the head)     — loan repaid, furniture, drawings
 *  journal: no money moves, one head to another (debit / credit)
 * Written once; a mistake is undone by a reversing entry.
 */
#[Fillable(['entry_no', 'kind', 'debit_head_id', 'credit_head_id', 'money_account_id', 'amount', 'description', 'reverses_uuid', 'user_id', 'entry_date'])]
class JournalEntry extends Model
{
    use Syncable;

    public const KINDS = ['receive' => 'Money received', 'pay' => 'Money paid', 'journal' => 'Journal (no money)'];

    public const APPEND_ONLY = true;

    public const SYNC_COLUMNS = ['entry_no', 'kind', 'amount', 'description', 'reverses_uuid', 'entry_date'];

    public function syncRelations(): array
    {
        return [
            'debit_head_id' => [LedgerHead::class, 'debit_head_uuid'],
            'credit_head_id' => [LedgerHead::class, 'credit_head_uuid'],
            'money_account_id' => [MoneyAccount::class, 'money_account_uuid'],
            'user_id' => [User::class, 'user_uuid'],
        ];
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('An accounting entry cannot be changed. Reverse it instead.'));
        static::deleting(fn () => throw new LogicException('An accounting entry cannot be deleted. Reverse it instead.'));
    }

    protected function casts(): array
    {
        return ['amount' => 'decimal:2', 'entry_date' => 'datetime'];
    }

    public function debitHead(): BelongsTo
    {
        return $this->belongsTo(LedgerHead::class, 'debit_head_id');
    }

    public function creditHead(): BelongsTo
    {
        return $this->belongsTo(LedgerHead::class, 'credit_head_id');
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(MoneyAccount::class, 'money_account_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function kindLabel(): string
    {
        return __(self::KINDS[$this->kind] ?? $this->kind);
    }

    public function debitName(): string
    {
        return $this->debitHead?->name ?? ($this->kind === 'receive' ? ($this->account?->name ?? __('Money account')) : '-');
    }

    public function creditName(): string
    {
        return $this->creditHead?->name ?? ($this->kind === 'pay' ? ($this->account?->name ?? __('Money account')) : '-');
    }
}
