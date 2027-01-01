<?php

namespace App\Models;

use App\Models\Concerns\Syncable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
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
        'created' => 'Added',
        'updated' => 'Changed',
        'deleted' => 'Deleted',
        'login' => 'Logged in',
        'logout' => 'Logged out',
        'permissions' => 'Changed permissions',
        'pin_login' => 'Unlocked with PIN',
        'pin_failed' => 'Wrong PIN',
        'support_view' => 'Viewed by support',
    ];

    /**
     * The parts of the shop the log is split into: key => [name, icon, subject types].
     * A type that is in none of them is shown under "Other".
     */
    public const SECTIONS = [
        'sales' => ['Sales', 'shopping-cart', ['sale', 'sale return', 'quotation']],
        'purchases' => ['Purchases', 'shopping-bag', ['purchase', 'purchase correction', 'purchase return', 'purchase order', 'purchase request']],
        'products' => ['Products & Stock', 'box', ['product', 'category', 'sub category', 'brand', 'unit', 'stock adjustment']],
        'offers' => ['Offers & Prices', 'tag', ['discount offer', 'timed price', 'company scheme', 'scheme claim']],
        'people' => ['Customers & Suppliers', 'users', ['customer', 'customer ledger', 'supplier']],
        'cash' => ['Cash Drawer', 'inbox', ['cash drawer', 'cash in / out', 'day correction']],
        'accounts' => ['Accounts & Expenses', 'dollar-sign', ['account', 'money entry', 'expense category', 'accounting head', 'accounting entry', 'credit / debit note', 'cheque']],
        'staff' => ['Users & Logins', 'user-check', ['user', 'roles', 'support access']],
        'settings' => ['Settings', 'settings', ['shop settings']],
    ];

    public const OTHER = 'other';

    public static function sectionOf(?string $type): string
    {
        foreach (self::SECTIONS as $key => [, , $types]) {
            if (in_array($type, $types, true)) {
                return $key;
            }
        }

        return self::OTHER;
    }

    public function scopeInSection(Builder $query, string $section): void
    {
        if ($section === self::OTHER) {
            $known = array_merge(...array_column(self::SECTIONS, 2));
            $query->where(fn (Builder $q) => $q->whereNull('subject_type')->orWhereNotIn('subject_type', $known));
        } else {
            $query->whereIn('subject_type', self::SECTIONS[$section][2] ?? []);
        }
    }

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
        return __(self::ACTIONS[$this->action] ?? ucfirst(str_replace('_', ' ', $this->action)));
    }

    /** What was changed. The line about a visit of the support is written by the server, in English. */
    public function subjectText(): ?string
    {
        return $this->action === 'support_view' ? __('Support looked at this shop (view only)') : $this->subject_label;
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
