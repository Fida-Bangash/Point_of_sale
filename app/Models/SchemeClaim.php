<?php

namespace App\Models;

use App\Models\Concerns\Syncable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/** Money (or account credit) received from a company for a scheme. Written once. */
#[Fillable(['company_scheme_id', 'amount', 'method', 'money_account_id', 'user_id', 'note', 'received_at'])]
class SchemeClaim extends Model
{
    use Syncable;

    public const METHODS = ['account' => 'Money received', 'supplier' => 'Less to pay on the account'];

    public const APPEND_ONLY = true;

    public const SYNC_COLUMNS = ['amount', 'method', 'note', 'received_at'];

    public function syncRelations(): array
    {
        return [
            'company_scheme_id' => [CompanyScheme::class, 'company_scheme_uuid'],
            'money_account_id'  => [MoneyAccount::class, 'money_account_uuid'],
            'user_id'           => [User::class, 'user_uuid'],
        ];
    }

    protected function requiredSyncParents(): array
    {
        return ['company_scheme_id'];
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('A scheme claim cannot be changed.'));
        static::deleting(fn () => throw new LogicException('A scheme claim cannot be deleted.'));
    }

    protected function casts(): array
    {
        return ['amount' => 'decimal:2', 'received_at' => 'datetime'];
    }

    public function scheme(): BelongsTo { return $this->belongsTo(CompanyScheme::class, 'company_scheme_id'); }
    public function account(): BelongsTo { return $this->belongsTo(MoneyAccount::class, 'money_account_id'); }
    public function user(): BelongsTo { return $this->belongsTo(User::class); }
}
