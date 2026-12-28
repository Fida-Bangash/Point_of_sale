<?php

namespace App\Services;

use App\Models\Product;
use App\Models\TimedPrice;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

/**
 * The price of a product right now: its selling price, or the rate of a running timed price.
 * When several run at once, the most exact one wins (product, then sub category, category, all products),
 * and among equals the newest.
 */
class TimedPriceService
{
    /** @var Collection<int, TimedPrice>|null */
    private ?Collection $rules = null;

    private ?string $loadedFor = null;

    /** @return Collection<int, TimedPrice> rules switched on and inside their dates today */
    private function rules(CarbonInterface $at): Collection
    {
        $key = $at->toDateString();

        if ($this->rules === null || $this->loadedFor !== $key) {
            $this->rules     = TimedPrice::query()->current($at)->orderByDesc('id')->get();
            $this->loadedFor = $key;
        }

        return $this->rules;
    }

    public function forget(): void
    {
        $this->rules = null;
    }

    /** The running rule for $product at $at, or null. */
    public function ruleFor(Product $product, ?CarbonInterface $at = null): ?TimedPrice
    {
        $at ??= now();

        return $this->rules($at)
            ->filter(fn (TimedPrice $r) => $r->appliesTo($product) && $r->runsAt($at))
            ->sortByDesc(fn (TimedPrice $r) => [$r->rank(), $r->id])
            ->first();
    }

    /** @return array{0: float, 1: ?TimedPrice} the price and the rule it came from */
    public function priceFor(Product $product, ?CarbonInterface $at = null): array
    {
        $rule = $this->ruleFor($product, $at);

        return [$rule ? $rule->priceFor($product) : (float) $product->selling_price, $rule];
    }
}
