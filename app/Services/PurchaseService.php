<?php

namespace App\Services;

use App\Models\MoneyAccount;
use App\Models\Product;
use App\Models\Purchase;
use App\Models\PurchaseItem;
use App\Models\PurchaseReturn;
use App\Models\StockMovement;
use App\Models\Supplier;
use App\Models\SupplierLedger;
use App\Support\DeviceIdentity;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Buying stock (step 2) and settling with suppliers (step 3).
 *
 *  purchase  -> stock +qty, product purchase price = the new rate (last rate), supplier balance + total,
 *               and the part paid at once: supplier balance - paid, money account - paid
 *  payment   -> supplier balance - amount, money account - amount
 *  return    -> stock -qty, supplier balance - value; money handed back: supplier balance + refund, money account + refund
 *
 * Everything happens on the office PC: purchases, supplier ledgers and account entries are office-only in sync.
 */
class PurchaseService
{
    public function __construct(private readonly AccountService $accounts)
    {
    }

    // ------------------------------------------------------------------ purchase

    /**
     * @param  array{supplier_id:int, bill_no?:?string, purchased_at?:?string, discount?:mixed, paid?:mixed,
     *               money_account_id?:?int, note?:?string,
     *               items: array<int, array{product_id:int, quantity:mixed, unit_cost:mixed, selling_price?:mixed}>}  $data
     */
    public function create(array $data, ?int $userId): Purchase
    {
        $this->assertOfficePc();

        return DB::transaction(function () use ($data, $userId) {
            $supplier = $this->activeSupplier((int) $data['supplier_id']);
            $rows     = $this->rows($data['items'] ?? []);

            $subtotal = round(array_sum(array_column($rows, 'line_total')), 2);
            $discount = round((float) ($data['discount'] ?? 0), 2);

            if ($discount < 0 || $discount > $subtotal) {
                throw ValidationException::withMessages(['discount' => 'The discount must be between 0 and the bill amount.']);
            }

            $total = round($subtotal - $discount, 2);
            $paid  = round((float) ($data['paid'] ?? 0), 2);

            if ($paid < 0 || $paid > $total) {
                throw ValidationException::withMessages(['paid' => 'The amount paid now must be between 0 and the bill total.']);
            }

            $account = $paid > 0 ? $this->account($data['money_account_id'] ?? null) : null;
            $date    = $this->purchaseDate($data['purchased_at'] ?? null);

            $purchase = Purchase::create([
                'purchase_no'      => $this->nextNumber('PUR', Purchase::class, 'purchase_no'),
                'supplier_id'      => $supplier->id,
                'user_id'          => $userId,
                'bill_no'          => $this->clean($data['bill_no'] ?? null, 60),
                'subtotal'         => $subtotal,
                'discount'         => $discount,
                'total'            => $total,
                'paid'             => $paid,
                'money_account_id' => $account?->id,
                'note'             => $this->clean($data['note'] ?? null, 500),
                'purchased_at'     => $date,
            ]);

            foreach ($rows as $row) {
                /** @var Product $product */
                $product = $row['product'];

                $purchase->items()->create([
                    'product_id'    => $product->id,
                    'product_name'  => $product->name,
                    'quantity'      => $row['quantity'],
                    'unit_cost'     => $row['unit_cost'],
                    'line_total'    => $row['line_total'],
                    'previous_cost' => $product->purchase_price,
                    'selling_price' => $row['selling_price'],
                    'expiry_date'   => $row['expiry_date'],
                ]);

                // save() (not increment): the stock movement is written and the new rates are synced.
                $product->quantity       = round((float) $product->quantity + $row['quantity'], 3);
                $product->purchase_price = $row['unit_cost'];   // rate update: the last purchase rate

                if ($row['selling_price'] !== null) {
                    $product->selling_price = $row['selling_price'];
                }

                $product->stockContext = [StockMovement::PURCHASE, $purchase->uuid];
                $product->priceSource  = 'purchase';
                $product->save();
            }

            $label = $purchase->purchase_no . ($purchase->bill_no ? ', bill ' . $purchase->bill_no : '');

            if ($total > 0) {
                $this->ledgerLine($supplier, SupplierLedger::TYPE_PURCHASE, $total, 'Purchase ' . $label, 'purchase', $purchase->uuid, $userId, $date);
            }

            if ($paid > 0) {
                $line = $this->ledgerLine($supplier, SupplierLedger::TYPE_PAYMENT, -$paid, 'Paid with ' . $purchase->purchase_no, 'purchase', $purchase->uuid, $userId);
                $this->accounts->supplierEntry($account, -$paid, $supplier->name . ': paid with ' . $label, $line->uuid, $userId);
            }

            return $purchase;
        });
    }

    // ------------------------------------------------------------------ payment

    public function pay(Supplier $supplier, mixed $amount, ?int $accountId, ?string $note, ?int $userId): SupplierLedger
    {
        $this->assertOfficePc();

        $amount = round((float) $amount, 2);

        if ($amount <= 0) {
            throw ValidationException::withMessages(['amount' => 'Enter an amount greater than zero.']);
        }

        return DB::transaction(function () use ($supplier, $amount, $accountId, $note, $userId) {
            $account = $this->account($accountId);
            $note    = $this->clean($note, 200);
            $text    = 'Payment' . ($note ? ': ' . $note : '');

            $line = $this->ledgerLine($supplier, SupplierLedger::TYPE_PAYMENT, -$amount, $text, null, null, $userId);
            $this->accounts->supplierEntry($account, -$amount, $supplier->name . ': ' . $text, $line->uuid, $userId);

            return $line;
        });
    }

    // ------------------------------------------------------------------ return

    /**
     * Send goods of one purchase back. $quantities: purchase_item_id => quantity to return.
     * $refund: money the supplier hands back right now (the rest stays as less to pay on the account).
     */
    public function returnGoods(
        Purchase $purchase,
        array $quantities,
        mixed $refund,
        ?int $accountId,
        ?string $note,
        ?int $userId,
        string $reason = 'other',
    ): PurchaseReturn {
        $this->assertOfficePc();

        if (! array_key_exists($reason, PurchaseReturn::REASONS)) {
            throw ValidationException::withMessages(['reason' => 'Choose why the goods are going back.']);
        }

        return DB::transaction(function () use ($purchase, $quantities, $refund, $accountId, $note, $userId, $reason) {
            $purchase = Purchase::query()->lockForUpdate()->findOrFail($purchase->id);
            $lines    = [];

            foreach ($purchase->items as $item) {
                $qty = round((float) ($quantities[$item->id] ?? 0), 3);

                if ($qty == 0.0) {
                    continue;
                }

                if ($qty < 0) {
                    throw ValidationException::withMessages(['quantities' => 'A quantity to return cannot be negative.']);
                }

                $left = round((float) $item->quantity - $item->returnedQuantity(), 3);

                if ($qty > $left) {
                    throw ValidationException::withMessages([
                        'quantities' => 'Only ' . Product::trimNumber($left) . ' of ' . $item->product_name . ' can still be returned from this purchase.',
                    ]);
                }

                $product = $item->product_id ? Product::query()->lockForUpdate()->find($item->product_id) : null;

                if ($product && $qty > (float) $product->quantity) {
                    throw ValidationException::withMessages([
                        'quantities' => 'Only ' . Product::trimNumber($product->quantity) . ' of ' . $item->product_name . ' is in stock, so ' . Product::trimNumber($qty) . ' cannot be sent back.',
                    ]);
                }

                $lines[] = [
                    'item'       => $item,
                    'product'    => $product,
                    'quantity'   => $qty,
                    'line_total' => round($qty * (float) $this->netUnitCost($purchase, $item), 2),
                ];
            }

            if ($lines === []) {
                throw ValidationException::withMessages(['quantities' => 'Enter how many of at least one product go back.']);
            }

            $total  = round(array_sum(array_column($lines, 'line_total')), 2);
            $refund = round((float) $refund, 2);

            if ($refund < 0 || $refund > $total) {
                throw ValidationException::withMessages(['refund' => 'The money received back must be between 0 and the value of the returned goods.']);
            }

            $account = $refund > 0 ? $this->account($accountId) : null;

            $return = PurchaseReturn::create([
                'return_no'        => $this->nextNumber('PRT', PurchaseReturn::class, 'return_no'),
                'purchase_id'      => $purchase->id,
                'supplier_id'      => $purchase->supplier_id,
                'user_id'          => $userId,
                'total'            => $total,
                'refund'           => $refund,
                'money_account_id' => $account?->id,
                'reason'           => $reason,
                'note'             => $this->clean($note, 500),
                'returned_at'      => now(),
            ]);

            foreach ($lines as $line) {
                $return->items()->create([
                    'purchase_item_id' => $line['item']->id,
                    'product_id'       => $line['product']?->id,
                    'product_name'     => $line['item']->product_name,
                    'quantity'         => $line['quantity'],
                    'unit_cost'        => $this->netUnitCost($purchase, $line['item']),
                    'line_total'       => $line['line_total'],
                ]);

                if ($line['product']) {
                    $line['product']->quantity = round((float) $line['product']->quantity - $line['quantity'], 3);
                    $line['product']->stockContext = [StockMovement::PURCHASE_RETURN, $return->uuid];
                    $line['product']->save();
                }
            }

            $supplier = $purchase->supplier;
            $label    = $return->return_no;

            $this->ledgerLine($supplier, SupplierLedger::TYPE_RETURN, -$total, 'Returned ' . $label . ' (' . $purchase->purchase_no . ')' . ($reason !== 'other' ? ', ' . strtolower($return->reasonLabel()) : ''), 'purchase_return', $return->uuid, $userId);

            if ($refund > 0) {
                $line = $this->ledgerLine($supplier, SupplierLedger::TYPE_REFUND, $refund, 'Refund for ' . $label, 'purchase_return', $return->uuid, $userId);
                $this->accounts->supplierEntry($account, $refund, $supplier->name . ': refund for ' . $label, $line->uuid, $userId);
            }

            return $return;
        });
    }

    /**
     * The price actually paid per unit after the bill discount, so a return gives back exactly what was paid
     * (a 10% discount on the bill makes every unit 10% cheaper).
     */
    public function netUnitCost(Purchase $purchase, PurchaseItem $item): float
    {
        $subtotal = (float) $purchase->subtotal;
        $factor   = $subtotal > 0 ? ((float) $purchase->total / $subtotal) : 1.0;

        return round((float) $item->unit_cost * $factor, 2);
    }

    // ------------------------------------------------------------------ helpers

    public function assertOfficePc(): void
    {
        if (DeviceIdentity::isCounter()) {
            throw ValidationException::withMessages([
                'purchase' => 'Purchases and supplier payments are recorded on the office PC.',
            ]);
        }
    }

    private function activeSupplier(int $id): Supplier
    {
        $supplier = Supplier::query()->find($id);

        if (! $supplier || ! $supplier->is_active) {
            throw ValidationException::withMessages(['supplier_id' => 'Choose an active supplier.']);
        }

        return $supplier;
    }

    private function account(?int $id): MoneyAccount
    {
        $account = $id ? MoneyAccount::query()->find($id) : null;

        if (! $account) {
            throw ValidationException::withMessages(['money_account_id' => 'Choose the account the money comes from or goes to.']);
        }

        return $account;
    }

    /** @return list<array{product: Product, quantity: float, unit_cost: float, line_total: float, selling_price: ?float}> */
    private function rows(array $items): array
    {
        $rows = [];
        $seen = [];

        foreach ($items as $item) {
            if (empty($item['product_id'])) {
                continue;
            }

            $productId = (int) $item['product_id'];

            if (isset($seen[$productId])) {
                throw ValidationException::withMessages(['items' => 'Each product can be on the bill only once. Add the quantities together.']);
            }
            $seen[$productId] = true;

            $product = Product::query()->lockForUpdate()->find($productId);

            if (! $product) {
                throw ValidationException::withMessages(['items' => 'One of the products no longer exists.']);
            }

            $qty  = round((float) ($item['quantity'] ?? 0), 3);
            $cost = round((float) ($item['unit_cost'] ?? -1), 2);
            $sell = isset($item['selling_price']) && $item['selling_price'] !== '' && $item['selling_price'] !== null
                ? round((float) $item['selling_price'], 2) : null;

            if ($qty <= 0) {
                throw ValidationException::withMessages(['items' => 'Enter a quantity above zero for ' . $product->name . '.']);
            }

            if ($cost < 0) {
                throw ValidationException::withMessages(['items' => 'Enter the purchase rate of ' . $product->name . '.']);
            }

            if ($sell !== null && $sell < 0) {
                throw ValidationException::withMessages(['items' => 'The selling price of ' . $product->name . ' cannot be negative.']);
            }

            $expiry = ! empty($item['expiry_date']) ? Carbon::parse($item['expiry_date'])->toDateString() : null;
            if ($expiry !== null && $expiry < today()->toDateString()) {
                throw ValidationException::withMessages(['items' => 'The expiry date of ' . $product->name . ' has already passed. Do not take in expired goods.']);
            }

            if ($sell !== null && round((float) $product->selling_price, 2) === $sell) {
                $sell = null;   // unchanged: nothing to record
            }

            $rows[] = [
                'product'       => $product,
                'quantity'      => $qty,
                'unit_cost'     => $cost,
                'line_total'    => round($qty * $cost, 2),
                'selling_price' => $sell,
                'expiry_date'   => $expiry,
            ];
        }

        if ($rows === []) {
            throw ValidationException::withMessages(['items' => 'Add at least one product to the purchase.']);
        }

        return $rows;
    }

    /** The bill date: today by default, never in the future. A past date keeps the time of entry. */
    private function purchaseDate(?string $date): Carbon
    {
        if ($date === null || trim($date) === '') {
            return now();
        }

        try {
            $day = Carbon::createFromFormat('Y-m-d', trim($date))->startOfDay();
        } catch (\Throwable) {
            throw ValidationException::withMessages(['purchased_at' => 'Enter a valid bill date.']);
        }

        if ($day->isAfter(today())) {
            throw ValidationException::withMessages(['purchased_at' => 'The bill date cannot be in the future.']);
        }

        return $day->isToday() ? now() : $day->setTimeFrom(now());
    }

    private function ledgerLine(
        Supplier $supplier,
        string $type,
        float $amount,
        string $note,
        ?string $refType,
        ?string $refUuid,
        ?int $userId,
        ?Carbon $date = null,
    ): SupplierLedger {
        return SupplierLedger::create([
            'supplier_id' => $supplier->id,
            'user_id'     => $userId,
            'type'        => $type,
            'amount'      => round($amount, 2),
            'ref_type'    => $refType,
            'ref_uuid'    => $refUuid,
            'note'        => mb_substr($note, 0, 500),
            'entry_date'  => $date ?? now(),
        ]);
    }

    /** PUR-A20261217-0001: per PC tag and day, like sale invoices. */
    private function nextNumber(string $prefix, string $model, string $column): string
    {
        $base = $prefix . '-' . DeviceIdentity::tag() . now()->format('Ymd') . '-';

        $last = $model::query()->where($column, 'like', $base . '%')->orderByDesc($column)->value($column);
        $next = $last ? ((int) substr($last, strlen($base))) + 1 : 1;

        return $base . str_pad((string) $next, 4, '0', STR_PAD_LEFT);
    }

    private function clean(?string $text, int $max): ?string
    {
        $text = trim((string) $text);

        return $text === '' ? null : mb_substr($text, 0, $max);
    }
}
