<?php

namespace App\Models;

use App\Models\Concerns\Syncable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['cash_session_id', 'user_id', 'type', 'amount', 'reason', 'moved_at'])]
class CashMovement extends Model
{
    use Syncable;

    public const IN  = 'in';
    public const OUT = 'out';

    /** Matches 'cash_movements' in the server's sync.append_only. */
    public const APPEND_ONLY = true;

    public const SYNC_COLUMNS = ['type', 'amount', 'reason', 'moved_at'];

    public function syncRelations(): array
    {
        return [
            'cash_session_id' => [CashSession::class, 'cash_session_uuid'],
            'user_id'         => [User::class, 'user_uuid'],
        ];
    }

    protected function casts(): array
    {
        return [
            'amount'   => 'decimal:2',
            'moved_at' => 'datetime',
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