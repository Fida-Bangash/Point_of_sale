<?php

namespace App\Models;

use App\Models\Concerns\Syncable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/** One change made by someone: written by App\Support\ActivityLogger, never edited or deleted. */
#[Fillable([
    'user_id', 'user_name', 'action', 'subject_type', 'subject_uuid', 'subject_label', 'details', 'device', 'logged_at',
])]
class ActivityLog extends Model
{
    use Syncable;

    public const SYNC_COLUMNS = ['user_name', 'action', 'subject_type', 'subject_uuid', 'subject_label', 'details', 'device', 'logged_at'];

    /** Matches 'activity_logs' in the server's sync.append_only. */
    public const APPEND_ONLY = true;

    public const ACTIONS = [
        'created'     => 'Added',
        'updated'     => 'Changed',
        'deleted'     => 'Deleted',
        'login'       => 'Logged in',
        'logout'      => 'Logged out',
        'permissions' => 'Changed permissions',
    ];

    public function syncRelations(): array
    {
        return ['user_id' => [User::class, 'user_uuid']];
    }

    protected function casts(): array
    {
        return ['logged_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('An activity log entry cannot be changed.'));
        static::deleting(fn () => throw new LogicException('An activity log entry cannot be deleted.'));
    }

    /** @return array<string, array{0: mixed, 1: mixed}> field => [old, new] */
    public function changeList(): array
    {
        $list = json_decode((string) $this->getAttribute('details'), true);

        return is_array($list) ? $list : [];
    }

    public function actionLabel(): string
    {
        return self::ACTIONS[$this->action] ?? ucfirst(str_replace('_', ' ', $this->action));
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
