<?php

namespace App\Services;

use App\Support\DeviceIdentity;
use App\Models\Customer;
use App\Models\Product;
use App\Models\Quotation;
use App\Models\QuotationItem;
use App\Models\Sale;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class QuotationService
{
    public function __construct(private readonly SaleService $sales)
    {
    }

    /**
     * Create or update a quotation together with its lines, in one transaction.
     * Rates are typed by the user (that is the point of a quote); product names and barcodes
     * are snapshots from the database. Stock is NOT checked here, only when the quote is billed.
     *
     * @param  array{items: array<int, array{product_id:int, quantity:mixed, unit_price:mixed}>, valid_until:string, discount?:mixed, customer_id?:?int, customer_name?:?string, note?:?string}  $data
     */
    public function save(array $data, ?int $userId, ?Quotation $quotation = null): Quotation
    {
        return DB::transaction(function () use ($data, $userId, $quotation) {
            if ($quotation !== null) {
                $quotation = Quotation::query()->lockForUpdate()->findOrFail($quotation->id);

                if (! $quotation->isEditable()) {
                    throw ValidationException::withMessages([
                        'quotation' => 'A converted quotation can no longer be changed.',
                    ]);
                }
            }

            $lines    = $this->buildLines($data['items']);
            $subtotal = round((float) $lines->sum('line_total'), 2);
            $discount = min(round((float) ($data['discount'] ?? 0), 2), $subtotal);
            $customer = filled($data['customer_id'] ?? null) ? Customer::findOrFail($data['customer_id']) : null;

            $attributes = [
                'customer_id'   => $customer?->id,
                // A registered customer's name is copied, so old quotations never change.
                'customer_name' => $customer?->name ?? ($data['customer_name'] ?? null),
                'subtotal'      => $subtotal,
                'discount'      => $discount,
                'total'         => round($subtotal - $discount, 2),
                'valid_until'   => $data['valid_until'],
                'note'          => $data['note'] ?? null,
            ];

            if ($quotation === null) {
                $quotation = Quotation::create($attributes + [
                    'quotation_no' => $this->nextQuotationNo(),
                    'user_id'      => $userId,
                    'status'       => Quotation::STATUS_DRAFT,
                    'quoted_at'    => now(),
                ]);
            } else {
                $quotation->update($attributes);

                // Delete one by one (not with a bulk query) so every deletion is queued for cloud sync.
                $quotation->items()->get()->each->delete();
            }

            foreach ($lines as $line) {
                $quotation->items()->create($line);
            }

            return $quotation->load('items');
        });
    }

    /**
     * Turn a quotation into a real bill.
     * The quoted rates are kept. Stock, credit limit and the customer ledger are handled
     * by SaleService exactly as for a normal checkout. Everything happens in one transaction,
     * so a failed sale leaves the quotation untouched.
     *
     * @param  array{payment_method:string, paid:mixed, allow_over_limit?:bool}  $payment
     */
    public function convert(Quotation $quotation, array $payment, ?int $userId): Sale
    {
        return DB::transaction(function () use ($quotation, $payment, $userId) {
            // Lock and reload, so two clicks (or two PCs) cannot bill the same quotation twice.
            $locked = Quotation::query()->with('items')->lockForUpdate()->findOrFail($quotation->id);

            $this->assertConvertible($locked);

            if ($locked->items->contains(fn (QuotationItem $item) => $item->product_id === null)) {
                throw ValidationException::withMessages([
                    'quotation' => 'A product on this quotation no longer exists. Edit the quotation and replace it.',
                ]);
            }

            $sale = $this->sales->create([
                'items' => $locked->items->map(fn (QuotationItem $item) => [
                    'product_id' => $item->product_id,
                    'quantity'   => (float) $item->quantity,
                    'unit_price' => (float) $item->unit_price,
                ])->all(),
                'discount'         => $locked->discount,
                // The quoted prices and discount were agreed with the customer: no automatic offers on top
                'auto_discounts'   => false,
                'paid'             => $payment['paid'],
                'payment_method'   => $payment['payment_method'],
                'customer_id'      => $locked->customer_id,
                'customer_name'    => $locked->customer_name,
                'note'             => "Converted from quotation {$locked->quotation_no}",
                'allow_over_limit' => $payment['allow_over_limit'] ?? false,
            ], $userId);

            $locked->update([
                'status'       => Quotation::STATUS_CONVERTED,
                'sale_id'      => $sale->id,
                'converted_at' => now(),
            ]);

            return $sale;
        });
    }

    private function assertConvertible(Quotation $quotation): void
    {
        $message = match (true) {
            $quotation->status === Quotation::STATUS_CONVERTED => 'This quotation has already been converted to a bill.',
            $quotation->status === Quotation::STATUS_REJECTED  => 'A rejected quotation cannot be billed. Change its status first.',
            $quotation->isExpired() => 'This quotation expired on ' . $quotation->valid_until->format('d M Y')
                . '. Edit it and extend the validity date first.',
            default => null,
        };

        if ($message !== null) {
            throw ValidationException::withMessages(['quotation' => $message]);
        }
    }

    /**
     * Merge duplicate products and snapshot name/barcode from the database.
     *
     * @param  array<int, array{product_id:int, quantity:mixed, unit_price:mixed}>  $items
     * @return Collection<int, array<string, mixed>>
     */
    private function buildLines(array $items): Collection
    {
        $merged = collect($items)->groupBy('product_id')->map(fn ($group) => [
            'quantity'   => round((float) $group->sum('quantity'), 3),
            'unit_price' => round((float) $group->first()['unit_price'], 2),
        ]);

        $products = Product::whereIn('id', $merged->keys())->get()->keyBy('id');

        return $merged->map(function (array $row, $productId) use ($products) {
            $product = $products->get($productId);

            if (! $product || ! $product->is_active) {
                throw ValidationException::withMessages([
                    'items' => 'A selected product is no longer available.',
                ]);
            }

            return [
                'product_id'   => $product->id,
                'product_name' => $product->name,
                'barcode'      => $product->barcode,
                'quantity'     => $row['quantity'],
                'unit_price'   => $row['unit_price'],
                'line_total'   => round($row['quantity'] * $row['unit_price'], 2),
            ];
        })->values();
    }

    /** QUO-20261201-0001 (the counter restarts every day) */
    private function nextQuotationNo(): string
    {
        $prefix = 'QUO-' . DeviceIdentity::tag() . now()->format('Ymd') . '-';

        $last = Quotation::where('quotation_no', 'like', $prefix . '%')
            ->orderByDesc('quotation_no')
            ->value('quotation_no');

        $next = $last ? ((int) substr($last, strlen($prefix))) + 1 : 1;

        return $prefix . str_pad((string) $next, 4, '0', STR_PAD_LEFT);
    }
}