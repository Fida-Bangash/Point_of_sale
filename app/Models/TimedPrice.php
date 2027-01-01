<?php

namespace App\Models;

use App\Models\Concerns\HasSubcategory;
use App\Models\Concerns\Syncable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A different rate at certain hours or days: "Tea 80 from 4 to 6 pm", "+10% after 11 pm", "Friday rate".
 * The POS and SaleService use it in place of the product's selling price while it runs.
 */
#[Fillable(['name', 'scope', 'category_id', 'subcategory_id', 'product_id', 'mode', 'value', 'days', 'start_time', 'end_time', 'starts_on', 'ends_on', 'is_active'])]
class TimedPrice extends Model
{
    use HasSubcategory, Syncable;

    public const SCOPES = ['product' => 'One product', 'category' => 'A category', 'all' => 'All products'];

    public const MODES = ['fixed' => 'Fixed price', 'percent' => '% up or down'];

    public const DAYS = [1 => 'Mon', 2 => 'Tue', 3 => 'Wed', 4 => 'Thu', 5 => 'Fri', 6 => 'Sat', 7 => 'Sun'];

    public const SYNC_COLUMNS = ['name', 'scope', 'mode', 'value', 'days', 'start_time', 'end_time', 'starts_on', 'ends_on', 'is_active'];

    public function syncRelations(): array
    {
        return [
            'category_id' => [Category::class, 'category_uuid'],
            'subcategory_id' => [Subcategory::class, 'subcategory_uuid'],
            'product_id' => [Product::class, 'product_uuid'],
        ];
    }

    /** Without its sub category the price would run on the whole category, so it waits for it. */
    protected function requiredSyncParents(): array
    {
        return ['subcategory_id'];
    }

    protected function optionalSyncParents(): array
    {
        return ['category_id', 'product_id'];
    }

    protected function casts(): array
    {
        return ['value' => 'decimal:2', 'starts_on' => 'date', 'ends_on' => 'date', 'is_active' => 'boolean'];
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    /** On, and inside its dates (the hour and day are checked by runsAt). */
    public function scopeCurrent(Builder $q, ?CarbonInterface $at = null): Builder
    {
        $day = ($at ?? now())->toDateString();

        return $q->where('is_active', true)
            ->where(fn ($w) => $w->whereNull('starts_on')->orWhere('starts_on', '<=', $day))
            ->where(fn ($w) => $w->whereNull('ends_on')->orWhere('ends_on', '>=', $day));
    }

    /** @return list<int> */
    public function dayList(): array
    {
        return array_values(array_filter(array_map('intval', explode(',', (string) $this->days))));
    }

    public function runsAt(CarbonInterface $at): bool
    {
        if (! $this->is_active) {
            return false;
        }
        if ($this->starts_on && $at->lt($this->starts_on->copy()->startOfDay())) {
            return false;
        }
        if ($this->ends_on && $at->gt($this->ends_on->copy()->endOfDay())) {
            return false;
        }

        $days = $this->dayList();
        $time = $at->format('H:i');
        $start = $this->start_time ?: '00:00';
        $end = $this->end_time ?: '24:00';

        if ($start <= $end) {
            $inTime = $time >= $start && $time < $end;
            $day = (int) $at->isoWeekday();
        } else {
            // Crosses midnight (22:00 - 02:00): the early hours belong to the day it started
            $inTime = $time >= $start || $time < $end;
            $day = (int) ($time < $end ? $at->copy()->subDay()->isoWeekday() : $at->isoWeekday());
        }

        return $inTime && ($days === [] || in_array($day, $days, true));
    }

    public function appliesTo(Product $product): bool
    {
        return match ($this->scope) {
            'product' => (int) $this->product_id === (int) $product->id,
            'category' => $this->coversCategoryOf($product),
            default => true,
        };
    }

    /** The price of $product under this rule. */
    public function priceFor(Product $product): float
    {
        $base = (float) $product->selling_price;

        $price = $this->mode === 'fixed'
            ? (float) $this->value
            : $base * (1 + (float) $this->value / 100);

        return max(round($price, 2), 0.0);
    }

    /** product (most exact) beats sub category beats category beats all. */
    public function rank(): int
    {
        return match ($this->scope) {
            'product' => 4,
            'category' => $this->subcategory_id === null ? 2 : 3,
            default => 1,
        };
    }

    public function whenText(): string
    {
        $days = $this->dayList();
        $dayText = $days === [] ? __('Every day') : implode(', ', array_map(fn ($d) => __(self::DAYS[$d] ?? $d), $days));
        $timeText = $this->start_time || $this->end_time
            ? ' · '.($this->start_time ?: '00:00').' – '.($this->end_time ?: '24:00')
            : ' · '.__('all day');

        return $dayText.$timeText;
    }

    public function valueText(string $symbol = 'Rs'): string
    {
        if ($this->mode === 'fixed') {
            return $symbol.' '.number_format((float) $this->value, 2);
        }

        $v = (float) $this->value;

        return ($v > 0 ? '+' : '').rtrim(rtrim(number_format($v, 2), '0'), '.').'%';
    }
}
