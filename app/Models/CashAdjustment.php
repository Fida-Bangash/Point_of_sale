<?php

namespace App\Models;

use App\Models\Concerns\Syncable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/**
 * A correction to a closed day. Closed days are frozen, so a mistake found later is recorded here
 * instead. Rows are append-only: they can never be edited or deleted.
 */
#[Fillable(['cash_session_id', 'user_id', 'amount', 'reason', 'adjusted_at'])]
class CashAdjustment extends Model
{
    use Syncable;

    /** Matches 'cash_adjustments' in the server's sync.append_only. */
    public const APPEND_ONLY = true;

    public const SYNC_COLUMNS = ['amount', 'reason', 'adjusted_at'];

    public function syncRelations(): array
    {
        return [
            'cash_session_id' => [CashSession::class, 'cash_session_uuid'],
            'user_id'         => [User::class, 'user_uuid'],
        ];
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('A cash correction cannot be edited.'));
        static::deleting(fn () => throw new LogicException('A cash correction cannot be deleted.'));
    }

    protected function casts(): array
    {
        return [
            'amount'      => 'decimal:2',
            'adjusted_at' => 'datetime',
        ];
    }

    public function session(): BelongsTo
    {
        return $this->belongsTo(CashSession::class, 'cash_session_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
