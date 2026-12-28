<?php

namespace App\Models;

use App\Models\Concerns\Syncable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Http\Request;

/** The second level under a category: Food / Rice. The same name may exist under another category. */
#[Fillable(['category_id', 'name', 'is_active'])]
class Subcategory extends Model
{
    use Syncable;

    public const SYNC_COLUMNS = ['name', 'is_active'];

    /** In a filter or an offer one list holds both levels: "5" is category 5, "s7" is sub category 7. */
    public const CHOICE_RULE = 'regex:/^s?\d{1,18}$/';

    public function syncRelations(): array
    {
        return ['category_id' => [Category::class, 'category_uuid']];
    }

    protected function requiredSyncParents(): array
    {
        return ['category_id'];
    }

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    /** An offer whose sub category is gone for good keeps an id that matches nothing, never the whole category. */
    public static function syncFallbackId(): int
    {
        return 0;
    }

    /** Splits a chosen "s7" into category_id and subcategory_id, so the form can be validated as usual. */
    public static function splitChoice(Request $request): void
    {
        $choice = is_scalar($request->input('category_id')) ? (string) $request->input('category_id') : '';
        $sub    = preg_match('/^s(\d{1,18})$/', $choice, $m) ? static::find((int) $m[1]) : null;

        $request->merge([
            'category_id'    => $sub?->category_id ?? (str_starts_with($choice, 's') ? null : $request->input('category_id')),
            'subcategory_id' => $sub?->id,
        ]);
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    public function products(): HasMany
    {
        return $this->hasMany(Product::class);
    }

    /** Offers, timed prices and company schemes made for exactly this sub category. */
    public function ruleCount(): int
    {
        return array_sum(array_map(fn (string $m) => $m::query()->where('subcategory_id', $this->id)->count(), self::RULE_MODELS));
    }

    public const RULE_MODELS = [DiscountRule::class, TimedPrice::class, CompanyScheme::class];
}
