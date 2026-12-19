<?php

namespace App\Services;

use App\Support\DeviceIdentity;
use App\Models\Customer;
use App\Models\DiscountRule;
use App\Models\Product;
use App\Models\CashSession;
use App\Models\StockMovement;
use App\Models\Sale;
use App\Models\ShopSetting;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class SaleService
{
    public function __construct(private readonly LedgerService $ledger)
    {
    }

    /**
     * Create a sale, its items, and reduce stock, all in one transaction.
     * Prices always come from the database, never from the browser.
     *
     * `exchange_credit` (optional) is set only by ExchangeService: it is the value of goods the
     * customer handed back, which pays for part of this sale. The customer then only has to
     * pay `total - exchange_credit` in real money.
     *
     * Credit sales (udhaar): when `paid` is less than what is due, the shortfall is put on the
     * customer's account. That needs a registered customer (`customer_id`). The shortfall is written
     * to the ledger as a `sale_credit` entry in the same transaction as the sale itself.
     * If the new balance would pass the customer's credit limit the sale is refused, unless the
     * caller sets `allow_over_limit` (the controller only does that for admin/manager).
     *
     * @param  array{items: array<int, array{product_id:int, quantity:float|int|string}>, discount?:mixed, paid:mixed, payment_method:string, customer_id?:?int, customer_name?:?string, note?:?string, exchange_credit?:mixed, allow_over_limit?:bool, auto_discounts?:bool, paid_exact?:bool}  $data
     */
    public function create(array $data, ?int $userId): Sale
    {
        // No sale outside an open day: its cash would be missing from every day report.
        CashSession::assertDayOpen();

        return DB::transaction(function () use ($data, $userId) {
            // Lock the customer first, so the balance we read cannot change before we write the entry
            $customer = $this->lockCustomer($data['customer_id'] ?? null);

            $priced = $this->price($data['items'], $data['discount'] ?? 0, $customer, (bool) ($data['auto_discounts'] ?? true));

            $rows     = $priced['rows'];
            $subtotal = $priced['subtotal'];
            $discount = $priced['discount'];
            $total    = $priced['total'];

            $credit   = round(min(max((float) ($data['exchange_credit'] ?? 0), 0.0), $total), 2);
            $due      = round($total - $credit, 2);
            // `paid_exact`: the POS sends this when nobody typed an amount, so "exact" always means the real total
            $paid     = ($data['paid_exact'] ?? false) ? $due : round((float) $data['paid'], 2);
            $onCredit = round(max($due - $paid, 0.0), 2);   // the part that goes on the customer's account
            $method   = $data['payment_method'];

            $this->assertCreditAllowed($method, $onCredit, $customer);

            $previousBalance = $customer ? $this->ledger->currentBalance($customer) : 0.0;
            $overLimit       = $onCredit > 0 && $this->exceedsCreditLimit($customer, $previousBalance, $onCredit);

            if ($overLimit && ! ($data['allow_over_limit'] ?? false)) {
                throw $this->creditLimitException($customer, $previousBalance, $onCredit);
            }

            $sale = Sale::create([
                'invoice_no'       => $this->nextInvoiceNo(),
                'user_id'          => $userId,
                'customer_id'      => $customer?->id,
                // A registered customer's name is copied onto the sale, so old receipts never change
                'customer_name'    => $customer?->name ?? ($data['customer_name'] ?? null),
                'subtotal'         => $subtotal,
                'discount'         => $discount,
                'discount_note'    => $priced['discount_note'],
                'tax_name'         => $priced['tax_name'],
                'tax_rate'         => $priced['tax_rate'],
                'tax_mode'         => $priced['tax_mode'],
                'tax_amount'       => $priced['tax_amount'],
                'total'            => $total,
                'paid'             => $paid,
                'change_amount'    => round(max($paid - $due, 0.0), 2),
                'credit_amount'    => $onCredit,
                'previous_balance' => $previousBalance,
                'exchange_credit'  => $credit,
                'payment_method'   => $method,
                'status'           => 'completed',
                'note'             => $data['note'] ?? null,
                'sold_at'          => now(),
            ]);

            foreach ($rows as $row) {
                /** @var Product $product */
                $product = $row['product'];

                $sale->items()->create([
                    'product_id'     => $product->id,
                    'product_name'   => $product->name,
                    'barcode'        => $product->barcode,
                    'quantity'       => $row['qty'],
                    'unit_price'     => $row['unit_price'],
                    'purchase_price' => $row['purchase_price'],
                    'line_total'     => $row['line_total'],
                    'discount'       => $row['discount'],
                ]);

                // save() (not decrement) so the product is queued for cloud sync
                $product->quantity = round((float) $product->quantity - $row['qty'], 3);
                $product->stockContext = [StockMovement::SALE, $sale->uuid];
                $product->save();
            }

            if ($onCredit > 0) {
                $this->ledger->charge(
                    $customer,
                    $onCredit,
                    'sale',
                    $sale->uuid,
                    "Invoice {$sale->invoice_no}" . ($overLimit ? ' (credit limit overridden)' : ''),
                    $userId,
                );
            }

            return $sale;
        });
    }

    private function lockCustomer(mixed $customerId): ?Customer
    {
        if (blank($customerId)) {
            return null;
        }

        return Customer::query()->lockForUpdate()->findOrFail($customerId);
    }

    /** A sale may only leave money unpaid when a registered, active customer will owe it. */
    private function assertCreditAllowed(string $method, float $onCredit, ?Customer $customer): void
    {
        if ($method === Sale::CREDIT_METHOD && $onCredit <= 0) {
            throw ValidationException::withMessages([
                'paid' => 'Nothing is left on credit. Choose a normal payment method instead.',
            ]);
        }

        if ($onCredit <= 0) {
            return;
        }

        if ($customer === null) {
            // Keep the old `paid` error key for a plain short payment, so existing clients behave the same
            $key = $method === Sale::CREDIT_METHOD ? 'customer_id' : 'paid';

            throw ValidationException::withMessages([
                $key => $method === Sale::CREDIT_METHOD
                    ? 'Select a customer to sell on credit.'
                    : 'Paid amount is less than the total. Select a customer to put the balance on credit.',
            ]);
        }

        if (! $customer->is_active) {
            throw ValidationException::withMessages([
                'customer_id' => 'This customer is inactive and cannot take goods on credit.',
            ]);
        }
    }

    /** A NULL limit means "no limit"; a limit of 0 means "no credit at all". */
    private function exceedsCreditLimit(?Customer $customer, float $balance, float $onCredit): bool
    {
        if ($customer === null || $customer->credit_limit === null) {
            return false;
        }

        return round($balance + $onCredit, 2) > (float) $customer->credit_limit;
    }

    private function creditLimitException(Customer $customer, float $balance, float $onCredit): ValidationException
    {
        $shop = ShopSetting::current();

        return ValidationException::withMessages([
            'credit_limit' => sprintf(
                'Credit limit exceeded: %s may owe at most %s, but the balance after this sale would be %s.',
                $customer->name,
                $shop->money($customer->credit_limit),
                $shop->money($balance + $onCredit),
            ),
        ]);
    }

    /**
     * Work out the lines and totals of a basket from database prices and check stock.
     * Writes nothing. Used by create() and by ExchangeService (to know the total up front).
     *
     * The order is always the same, here and on the POS screen:
     *  1. every line: quantity x price;
     *  2. every line: the best running offer (DiscountRule) for it, if `$autoDiscounts`;
     *  3. the registered customer's own discount %, on what is left, if `$autoDiscounts`;
     *  4. the extra discount the cashier typed, on what is left;
     *  5. the shop's tax: added on top (exclusive) or only shown, being inside the prices (inclusive).
     *
     * @param  array<int, array{product_id:int, quantity:float|int|string}>  $items
     * @return array{rows: array<int, array<string, mixed>>, subtotal: float, rule_discount: float, customer_discount: float,
     *               manual_discount: float, discount: float, discount_note: ?string, tax_name: ?string, tax_rate: float,
     *               tax_mode: string, tax_amount: float, total: float}
     */
    public function price(array $items, mixed $discount = 0, ?Customer $customer = null, bool $autoDiscounts = true): array
    {
        $rates = collect($items)
            ->filter(fn ($item) => isset($item['unit_price']))
            ->mapWithKeys(fn ($item) => [$item['product_id'] => round((float) $item['unit_price'], 2)]);

        // Merge duplicate lines of the same product
        $lines = collect($items)
            ->groupBy('product_id')
            ->map(fn ($group) => round((float) $group->sum('quantity'), 3));

        $products = Product::whereIn('id', $lines->keys())->get()->keyBy('id');
        $rules    = $autoDiscounts ? DiscountRule::query()->running()->get() : collect();
        $timed    = app(TimedPriceService::class);
        $timed->forget();   // always the rules as they are now

        $subtotal = 0.0;
        $ruleOff  = 0.0;
        $offers   = [];
        $rows     = [];

        foreach ($lines as $productId => $qty) {
            $product = $products->get($productId);

            if (! $product || ! $product->is_active) {
                throw ValidationException::withMessages([
                    'items' => 'A product in the cart is no longer available.',
                ]);
            }

            if (round((float) $product->quantity, 3) < $qty) {
                throw ValidationException::withMessages([
                    'items' => "Not enough stock for \"{$product->name}\" (available: {$product->qty()}).",
                ]);
            }

            // A rate typed for the line (quotation, exchange) wins; else a running timed price; else the selling price
            [$timedPrice, $timedRule] = $rates->has($productId) ? [null, null] : $timed->priceFor($product);
            $unitPrice = $rates->get($productId, $timedPrice ?? (float) $product->selling_price);
            $lineTotal = round($qty * $unitPrice, 2);
            $subtotal += $lineTotal;

            [$lineOff, $rule] = $this->bestOffer($rules, $product, $qty, $lineTotal);
            $ruleOff += $lineOff;

            if ($rule) {
                $offers[$rule->id] = $rule->name;
            }

            $rows[] = [
                'product'        => $product,
                'qty'            => $qty,
                'unit_price'     => $unitPrice,
                'purchase_price' => (float) $product->purchase_price,
                'line_total'     => $lineTotal,
                'discount'       => $lineOff,
                'offer'          => $rule?->name,
                'timed'          => $timedRule?->name,
            ];
        }

        $subtotal = round($subtotal, 2);
        $ruleOff  = round($ruleOff, 2);
        $left     = round($subtotal - $ruleOff, 2);

        $percent     = $autoDiscounts && $customer ? round((float) $customer->discount_percent, 2) : 0.0;
        $customerOff = $percent > 0 ? min(round($left * $percent / 100, 2), $left) : 0.0;
        $left        = round($left - $customerOff, 2);

        $manualOff = min(max(round((float) $discount, 2), 0.0), $left);
        $net       = round($left - $manualOff, 2);

        [$taxName, $taxRate, $taxMode] = ShopSetting::current()->tax();
        $tax = match ($taxMode) {
            ShopSetting::TAX_EXCLUSIVE => round($net * $taxRate / 100, 2),
            ShopSetting::TAX_INCLUSIVE => round($net - $net / (1 + $taxRate / 100), 2),
            default                    => 0.0,
        };

        $notes = array_values($offers);
        if ($customerOff > 0) {
            $notes[] = 'Customer ' . $this->percentText($percent) . '%';
        }
        if ($manualOff > 0) {
            $notes[] = 'Extra discount';
        }

        return [
            'rows'              => $rows,
            'subtotal'          => $subtotal,
            'rule_discount'     => $ruleOff,
            'customer_discount' => $customerOff,
            'manual_discount'   => $manualOff,
            'discount'          => round($ruleOff + $customerOff + $manualOff, 2),
            'discount_note'     => $notes ? mb_substr(implode(' · ', $notes), 0, 255) : null,
            'tax_name'          => $taxMode === ShopSetting::TAX_OFF ? null : $taxName,
            'tax_rate'          => $taxRate,
            'tax_mode'          => $taxMode,
            'tax_amount'        => $tax,
            'total'             => $taxMode === ShopSetting::TAX_EXCLUSIVE ? round($net + $tax, 2) : $net,
        ];
    }

    /**
     * The biggest running offer for one line (offers never add up on the same line).
     *
     * @return array{0: float, 1: ?DiscountRule}
     */
    private function bestOffer($rules, Product $product, float $qty, float $lineTotal): array
    {
        $best = [0.0, null];

        foreach ($rules as $rule) {
            if (! $rule->appliesTo($product, $qty)) {
                continue;
            }

            $off = $rule->discountFor($lineTotal, $qty);

            if ($off > $best[0]) {
                $best = [$off, $rule];
            }
        }

        return $best;
    }

    private function percentText(float $percent): string
    {
        return rtrim(rtrim(number_format($percent, 2, '.', ''), '0'), '.');
    }

    /** INV-20261116-0001 (the counter restarts every day) */
    private function nextInvoiceNo(): string
    {
        $prefix = 'INV-' . DeviceIdentity::tag() . now()->format('Ymd') . '-';

        $last = Sale::where('invoice_no', 'like', $prefix . '%')
            ->orderByDesc('invoice_no')
            ->value('invoice_no');

        $next = $last ? ((int) substr($last, strlen($prefix))) + 1 : 1;

        return $prefix . str_pad((string) $next, 4, '0', STR_PAD_LEFT);
    }
}