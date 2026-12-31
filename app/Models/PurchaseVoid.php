<?php

namespace App\Models;

use App\Models\Concerns\Syncable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\DB;

/** Says that a purchase no longer counts: cancelled, or replaced by a corrected one. Written by PurchaseService. */
#[Fillable(['purchase_id', 'replaced_by_id', 'user_id', 'reason', 'voided_at'])]
class PurchaseVoid extends Model
{
    use Syncable { applyFromServer as private applyRow; }

    /** Matches 'purchase_voids' in the server's sync.append_only. */
    public const APPEND_ONLY = true;

    public const SYNC_COLUMNS = ['reason', 'voided_at'];

    protected static function booted(): void
    {
        static::created(fn (self $void) => self::mark((int) $void->purchase_id, $void->getRawOriginal('voided_at') ?? $void->voided_at));
    }

    public static function applyFromServer(array $row, bool $remote = false, bool $fallbackParents = false): void
    {
        static::applyRow($row, $remote, $fallbackParents);

        // Rows from the server are saved quietly, so `created` did not run
        if ($void = static::query()->where('uuid', $row['uuid'])->first()) {
            self::mark((int) $void->purchase_id, $void->voided_at);
        }
    }

    private static function mark(int $purchaseId, mixed $time): void
    {
        DB::table('purchases')->where('id', $purchaseId)->update(['voided_at' => $time]);
    }

    public function syncRelations(): array
    {
        return [
            'purchase_id' => [Purchase::class, 'purchase_uuid'],
            'replaced_by_id' => [Purchase::class, 'replaced_by_uuid'],
            'user_id' => [User::class, 'user_uuid'],
        ];
    }

    protected function requiredSyncParents(): array
    {
        return ['purchase_id', 'replaced_by_id'];
    }

    protected function casts(): array
    {
        return ['voided_at' => 'datetime'];
    }

    public function purchase(): BelongsTo
    {
        return $this->belongsTo(Purchase::class);
    }

    public function replacement(): BelongsTo
    {
        return $this->belongsTo(Purchase::class, 'replaced_by_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
