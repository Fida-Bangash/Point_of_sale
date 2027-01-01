<?php

namespace App\Services;

use App\Models\Product;
use App\Models\StockAdjustment;
use App\Models\StockMovement;
use App\Support\DeviceIdentity;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Stock changed by hand: damaged, expired, lost, used in the shop, or put right after counting.
 *
 * Every adjustment writes an append-only StockAdjustment (why, and what it cost at the purchase price)
 * and a stock movement, which is what the other PCs apply to their own stock.
 */
class StockService
{
    public const MODE_OUT = 'out';     // take a quantity out

    public const MODE_IN = 'in';      // add a quantity

    public const MODE_COUNT = 'count';   // set the stock to what was counted

    public function adjust(
        int $productId,
        string $mode,
        mixed $quantity,
        string $reason,
        ?string $note,
        ?int $userId,
    ): StockAdjustment {
        if (DeviceIdentity::isCounter()) {
            throw ValidationException::withMessages(['product_id' => __('Stock is adjusted on the office PC. This counter PC can only sell.')]);
        }

        if (! array_key_exists($reason, StockAdjustment::REASONS)) {
            throw ValidationException::withMessages(['reason' => __('Choose why the stock is changing.')]);
        }

        if (! in_array($mode, [self::MODE_OUT, self::MODE_IN, self::MODE_COUNT], true)) {
            throw ValidationException::withMessages(['mode' => __('Choose whether stock goes out, comes in or is set to a count.')]);
        }

        $quantity = round((float) $quantity, 3);

        if ($quantity < 0 || ($mode !== self::MODE_COUNT && $quantity == 0.0)) {
            throw ValidationException::withMessages(['quantity' => $mode === self::MODE_COUNT
                ? __('The counted quantity cannot be negative.')
                : __('Enter a quantity above 0.')]);
        }

        return DB::transaction(function () use ($productId, $mode, $quantity, $reason, $note, $userId) {
            $product = Product::query()->lockForUpdate()->find($productId);

            if (! $product) {
                throw ValidationException::withMessages(['product_id' => __('Choose the product.')]);
            }

            $current = round((float) $product->quantity, 3);
            $delta = match ($mode) {
                self::MODE_OUT => -$quantity,
                self::MODE_IN => $quantity,
                self::MODE_COUNT => round($quantity - $current, 3),
            };

            if ($delta == 0.0) {
                throw ValidationException::withMessages(['quantity' => __('The stock is already :current. Nothing to change.', ['current' => Product::trimNumber($current)])]);
            }

            if ($delta < 0 && -$delta > max($current, 0) + 0.0005) {
                throw ValidationException::withMessages([
                    'quantity' => __('Only :current of :product is in stock, so :delta cannot be taken out.', ['current' => Product::trimNumber($current), 'product' => $product->name, 'delta' => Product::trimNumber(-$delta)]),
                ]);
            }

            $way = StockAdjustment::REASONS[$reason][1];

            if ($way === StockAdjustment::OUT && $delta > 0) {
                throw ValidationException::withMessages(['reason' => __('":reason" can only take stock out.', ['reason' => __(StockAdjustment::REASONS[$reason][0])])]);
            }

            if ($way === StockAdjustment::IN && $delta < 0) {
                throw ValidationException::withMessages(['reason' => __('":reason" can only add stock.', ['reason' => __(StockAdjustment::REASONS[$reason][0])])]);
            }

            $unitCost = round((float) $product->purchase_price, 2);

            $adjustment = StockAdjustment::create([
                'adjustment_no' => $this->nextNumber(),
                'product_id' => $product->id,
                'user_id' => $userId,
                'product_name' => $product->name,
                'quantity' => $delta,
                'unit_cost' => $unitCost,
                'value' => round($delta * $unitCost, 2),
                'reason' => $reason,
                'note' => $this->clean($note),
                'adjusted_at' => now(),
            ]);

            $product->stockContext = [StockMovement::ADJUSTMENT, $adjustment->uuid, StockAdjustment::REASONS[$reason][0]];
            $product->quantity = round($current + $delta, 3);
            $product->save();

            return $adjustment;
        });
    }

    private function nextNumber(): string
    {
        $base = 'ADJ-'.DeviceIdentity::tag().now()->format('Ymd').'-';
        $last = StockAdjustment::query()->where('adjustment_no', 'like', $base.'%')->orderByDesc('adjustment_no')->value('adjustment_no');

        return $base.str_pad((string) ($last ? ((int) substr($last, strlen($base))) + 1 : 1), 4, '0', STR_PAD_LEFT);
    }

    private function clean(?string $text): ?string
    {
        $text = trim((string) $text);

        return $text === '' ? null : mb_substr($text, 0, 500);
    }
}
