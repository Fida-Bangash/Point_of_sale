<?php

namespace App\Models\Concerns;

use Illuminate\Database\Eloquent\Builder;

/**
 * For records that other PCs of the shop also create (sales, returns, customer payments, account entries).
 * Rows that arrive from another PC are flagged `is_remote`, so this PC's own cash drawer counts only what
 * was done at this PC, while reports and lists still show the whole shop.
 */
trait TracksOrigin
{
    public function markRemote(): void
    {
        $this->is_remote = true;
    }

    /** Only the rows created at this PC. */
    public function scopeLocal(Builder $query): Builder
    {
        return $query->where($this->getTable() . '.is_remote', false);
    }
}
