<?php

namespace App\Services;

use App\Models\MoneyAccount;
use App\Models\PriceChange;
use App\Models\Product;
use App\Models\Purchase;
use App\Models\PurchaseItem;
use App\Models\PurchaseReturn;
use App\Models\PurchaseVoid;
use App\Models\StockMovement;
use App\Models\Supplier;
use App\Models\SupplierLedger;
use App\Support\DeviceIdentity;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Buying stock (step 2) and settling with suppliers (step 3).
 *
 *  purchase  -> stock +qty, product purchase price = the new rate (last rate), supplier balance + total,
 *               and the part paid at once: supplier balance - paid, money account - paid
 *  payment   -> supplier balance - amount, money account - amount
 *  edit      -> a corrected purchase takes the place of the wrong one: only the difference moves in stock and money
 *  cancel    -> everything the purchase did is taken back
 *  return    -> stock -qty, supplier balance - value; money handed back: supplier balance + refund, money account + refund
 *
 * Everything happens on the office PC: purchases, supplier ledgers and account entries are office-only in sync.
 */
class PurchaseService
{
    public function __construct(private readonly AccountService $accounts) {}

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
            $purchase = $this->record($data, $userId);

            if ((float) $purchase->paid > 0) {
                $this->payFor($purchase, (float) $purchase->paid, $userId);
            }

            return $purchase;
        });
    }

    /**
     * Write the purchase, its stock and rates, and what it adds to the supplier's account. Not the money paid.
     *
     * @param  array{purchase: Purchase, items: Collection<int, PurchaseItem>, products: array<int, Product>, stock: array<int, float>, rate: array<int, bool>}|null  $undone
     *                                                                                                                                                                         the purchase this one replaces, already taken out of these (unsaved) products
     */
    private function record(array $data, ?int $userId, ?array $undone = null): Purchase
    {
        $old = $undone['purchase'] ?? null;
        $supplier = $old && (int) $old->supplier_id === (int) $data['supplier_id'] ? $old->supplier : $this->activeSupplier((int) $data['supplier_id']);
        $rows = $this->rows($data['items'] ?? [], $undone);

        $subtotal = round(array_sum(array_column($rows, 'line_total')), 2);
        $discount = round((float) ($data['discount'] ?? 0), 2);

        if ($discount < 0 || $discount > $subtotal) {
            throw ValidationException::withMessages(['discount' => __('The discount must be between 0 and the bill amount.')]);
        }

        $total = round($subtotal - $discount, 2);
        $paid = round((float) ($data['paid'] ?? 0), 2);

        if ($paid < 0 || $paid > $total) {
            throw ValidationException::withMessages(['paid' => __('The amount paid now must be between 0 and the bill total.')]);
        }

        $account = $paid > 0 ? $this->account($data['money_account_id'] ?? null) : null;
        $date = $old && ($data['purchased_at'] ?? null) === $old->purchased_at->toDateString()
            ? $old->purchased_at : $this->purchaseDate($data['purchased_at'] ?? null);

        $purchase = Purchase::create([
            'purchase_no' => $old ? $this->revisionNumber($old) : $this->nextNumber('PUR', Purchase::class, 'purchase_no'),
            'supplier_id' => $supplier->id,
            'user_id' => $userId,
            'bill_no' => $this->clean($data['bill_no'] ?? null, 60),
            'subtotal' => $subtotal,
            'discount' => $discount,
            'total' => $total,
            'paid' => $paid,
            'money_account_id' => $account?->id,
            'note' => $this->clean($data['note'] ?? null, 500),
            'purchased_at' => $date,
        ]);

        foreach ($rows as $row) {
            /** @var Product $product */
            $product = $row['product'];
            $before = $undone['items'][$product->id] ?? null;   // its line on the replaced purchase

            $purchase->items()->create([
                'product_id' => $product->id,
                'product_name' => $product->name,
                'quantity' => $row['quantity'],
                'unit_cost' => $row['unit_cost'],
                'line_total' => $row['line_total'],
                'previous_cost' => $before ? $before->previous_cost : $product->purchase_price,
                'selling_price' => $row['selling_price'] ?? ($before && (float) $before->selling_price === (float) $product->selling_price ? $before->selling_price : null),
                'expiry_date' => $row['expiry_date'],
            ]);

            // save() (not increment): the stock movement is written and the new rates are synced.
            $product->quantity = round((float) $product->quantity + $row['quantity'], 3);

            // Rate update: the last purchase rate. A corrected old bill never replaces a newer rate.
            if ($old === null || ($undone['rate'][$product->id] ?? ! $this->boughtAfter($old, $product->id))) {
                $product->purchase_price = $row['unit_cost'];
            }

            if ($row['selling_price'] !== null) {
                $product->selling_price = $row['selling_price'];
            }

            $product->stockContext = $before
                ? [StockMovement::ADJUSTMENT, null, 'Purchase '.$old->purchase_no.' corrected: '.$purchase->purchase_no]
                : [StockMovement::PURCHASE, $purchase->uuid];
            $product->priceSource = 'purchase';

            if ($before) {
                $this->assertStockLeft($product, $undone['stock'][$product->id], $before);
            }

            $product->save();
        }

        if ($total > 0) {
            $this->ledgerLine($supplier, SupplierLedger::TYPE_PURCHASE, $total, 'Purchase '.$this->label($purchase), 'purchase', $purchase->uuid, $userId, $date);
        }

        return $purchase;
    }

    private function payFor(Purchase $purchase, float $amount, ?int $userId): void
    {
        $supplier = $purchase->supplier;
        $line = $this->ledgerLine($supplier, SupplierLedger::TYPE_PAYMENT, -$amount, 'Paid with '.$purchase->purchase_no, 'purchase', $purchase->uuid, $userId);
        $this->accounts->supplierEntry($this->account($purchase->money_account_id), -$amount, $supplier->name.': paid with '.$this->label($purchase), $line->uuid, $userId);
    }

    private function label(Purchase $purchase): string
    {
        return $purchase->purchase_no.($purchase->bill_no ? ', bill '.$purchase->bill_no : '');
    }

    // ------------------------------------------------------------------ correction

    /**
     * Correct a purchase that was entered wrongly. A new purchase with the right figures takes its place; the
     * wrong one stays readable. $data is the same as for create().
     */
    public function amend(Purchase $purchase, array $data, string $reason, ?int $userId): Purchase
    {
        $this->assertOfficePc();

        return DB::transaction(function () use ($purchase, $data, $reason, $userId) {
            $old = $this->correctable($purchase);
            $undone = $this->undo($old);

            if (count($undone['products']) < $old->items()->count()) {
                throw ValidationException::withMessages(['items' => __('A product of this purchase was deleted, so it cannot be edited. Cancel it and enter it again.')]);
            }

            $new = $this->record($data, $userId, $undone);

            // Products that are no longer on the bill
            foreach ($undone['products'] as $id => $product) {
                if (! $new->items()->where('product_id', $id)->exists()) {
                    $this->takeOut($product, $undone, 'Purchase '.$old->purchase_no.' corrected: '.$new->purchase_no);
                }
            }

            $this->void($old, $new, $reason, $userId);

            // Only the difference in money moves, unless the supplier or the account was the mistake.
            $kept = (int) $old->supplier_id === (int) $new->supplier_id && (int) $old->money_account_id === (int) $new->money_account_id
                ? min((float) $old->paid, (float) $new->paid) : 0.0;

            $this->takeMoneyBack($old, round((float) $old->paid - $kept, 2), $userId);

            if (round((float) $new->paid - $kept, 2) > 0) {
                $this->payFor($new, round((float) $new->paid - $kept, 2), $userId);
            }

            return $new;
        });
    }

    /** Take back everything a purchase did, for one that should never have been entered. */
    public function cancel(Purchase $purchase, string $reason, ?int $userId): Purchase
    {
        $this->assertOfficePc();

        return DB::transaction(function () use ($purchase, $reason, $userId) {
            $purchase = $this->correctable($purchase);
            $undone = $this->undo($purchase);

            foreach ($undone['products'] as $product) {
                $this->takeOut($product, $undone, 'Purchase '.$purchase->purchase_no.' cancelled');
            }

            $this->void($purchase, null, $reason, $userId);
            $this->takeMoneyBack($purchase, (float) $purchase->paid, $userId);

            return $purchase->refresh();
        });
    }

    /**
     * What a correction changed, in words.
     *
     * @return list<string>
     */
    public function differences(Purchase $old, Purchase $new): array
    {
        $money = fn ($v) => number_format((float) $v, 2);
        $out = [];
        $compare = function (string $label, ?string $a, ?string $b) use (&$out) {
            if ($a !== $b) {
                $out[] = $label.': '.($a ?? '-').' → '.($b ?? '-');
            }
        };

        $compare(__('Supplier'), $old->supplier?->name, $new->supplier?->name);
        $compare(__('Bill no'), $old->bill_no, $new->bill_no);
        $compare(__('Bill date'), $old->purchased_at->translatedFormat('d M Y'), $new->purchased_at->translatedFormat('d M Y'));

        $was = $old->items->keyBy('product_id');
        $is = $new->items->keyBy('product_id');

        foreach ($is as $id => $item) {
            if (! $before = $was->get($id)) {
                $out[] = __(':product_name added: :quantity × :unit_cost', ['product_name' => $item->product_name, 'quantity' => Product::trimNumber($item->quantity), 'unit_cost' => $money($item->unit_cost)]);

                continue;
            }

            $compare(__(':product quantity', ['product' => $item->product_name]), Product::trimNumber($before->quantity), Product::trimNumber($item->quantity));
            $compare(__(':product rate', ['product' => $item->product_name]), $money($before->unit_cost), $money($item->unit_cost));
            $compare(__(':product expiry', ['product' => $item->product_name]), $before->expiry_date?->translatedFormat('d M Y'), $item->expiry_date?->translatedFormat('d M Y'));
        }

        foreach ($was->diffKeys($is) as $item) {
            $out[] = __(':product_name removed (:quantity)', ['product_name' => $item->product_name, 'quantity' => Product::trimNumber($item->quantity)]);
        }

        $compare(__('Discount'), $money($old->discount), $money($new->discount));
        $compare(__('Paid'), $money($old->paid), $money($new->paid));
        $compare(__('Paid from'), $old->account?->name, $new->account?->name);
        $compare(__('Note'), $old->note, $new->note);

        return $out;
    }

    /** Why this purchase cannot be edited or cancelled, or null when it can. */
    public function correctionBlock(Purchase $purchase): ?string
    {
        return match (true) {
            $purchase->voided_at !== null => __('This purchase was already corrected or cancelled.'),
            $purchase->returns()->exists() => __('Goods of this purchase were already returned, so it cannot be edited or cancelled any more. Use "Return goods" or a new purchase for the rest.'),
            default => null,
        };
    }

    private function correctable(Purchase $purchase): Purchase
    {
        $purchase = Purchase::query()->lockForUpdate()->findOrFail($purchase->id);

        if ($why = $this->correctionBlock($purchase)) {
            throw ValidationException::withMessages(['purchase' => $why]);
        }

        return $purchase;
    }

    /**
     * Take a purchase out of its products again, without saving them yet.
     *
     * @return array{purchase: Purchase, items: Collection<int, PurchaseItem>, products: array<int, Product>, stock: array<int, float>, rate: array<int, bool>}
     *                                                                                                                                                          by product id. stock: what is there now. rate: whether today's purchase rate still is the one of this purchase
     */
    private function undo(Purchase $purchase): array
    {
        $undone = ['purchase' => $purchase, 'items' => $purchase->items()->whereNotNull('product_id')->get()->keyBy('product_id'),
            'products' => [], 'stock' => [], 'rate' => []];

        foreach ($undone['items'] as $id => $item) {
            $product = Product::query()->lockForUpdate()->find($id);

            if (! $product) {
                continue;
            }

            $undone['products'][$id] = $product;
            $undone['stock'][$id] = (float) $product->quantity;
            $undone['rate'][$id] = (float) $product->purchase_price === (float) $item->unit_cost && ! $this->boughtAfter($purchase, $id);

            $product->quantity = round((float) $product->quantity - (float) $item->quantity, 3);
        }

        return $undone;
    }

    /** Save a product that the purchase no longer holds: less stock, and its rates as they were before. */
    private function takeOut(Product $product, array $undone, string $note): void
    {
        $item = $undone['items'][$product->id];
        $this->assertStockLeft($product, $undone['stock'][$product->id], $item);

        if ($undone['rate'][$product->id]) {
            $product->purchase_price = $item->previous_cost ?? $product->purchase_price;

            if ($item->selling_price !== null && (float) $item->selling_price === (float) $product->selling_price) {
                $product->selling_price = $this->sellingPriceBefore($item) ?? $product->selling_price;
            }
        }

        $product->stockContext = [StockMovement::ADJUSTMENT, null, $note];
        $product->priceSource = 'purchase';
        $product->save();
    }

    /** The selling price that this purchase line replaced, from the history of rates. */
    private function sellingPriceBefore(PurchaseItem $item): ?string
    {
        return PriceChange::query()
            ->where('product_id', $item->product_id)->where('source', 'purchase')
            ->where('new_selling_price', $item->selling_price)
            ->whereBetween('changed_at', [$item->created_at->copy()->subMinute(), $item->created_at->copy()->addMinute()])
            ->orderByDesc('id')->value('old_selling_price')
            // Carried over from the purchase that this one corrected: the price was changed back then
            ?? (($before = $item->purchase->corrects?->purchase?->items->firstWhere('product_id', $item->product_id))
                && $before->selling_price === $item->selling_price ? $this->sellingPriceBefore($before) : null);
    }

    /** Is there a newer bill with this product? By bill date: a corrected old bill is written later, but is not newer. */
    private function boughtAfter(Purchase $purchase, int $productId): bool
    {
        return PurchaseItem::query()->where('product_id', $productId)
            ->whereHas('purchase', fn ($q) => $q->valid()->whereKeyNot($purchase->id)->where('purchased_at', '>', $purchase->purchased_at))
            ->exists();
    }

    /** Goods that were already sold cannot be taken off the bill. */
    private function assertStockLeft(Product $product, float $now, PurchaseItem $item): void
    {
        $after = (float) $product->quantity;

        if ($after >= 0 || $after >= $now) {
            return;
        }

        $least = round((float) $item->quantity - max($now, 0), 3);

        throw ValidationException::withMessages(['items' => __('Only :trim_number of :product is left in stock, so at least :least must stay on this purchase (the rest is already sold or used).', ['trim_number' => Product::trimNumber(max($now, 0)), 'product' => $product->name, 'least' => Product::trimNumber($least)])]);
    }

    private function void(Purchase $old, ?Purchase $new, string $reason, ?int $userId): void
    {
        $reason = $this->clean($reason, 200);

        if ($reason === null) {
            throw ValidationException::withMessages(['reason' => __('Write what was wrong.')]);
        }

        PurchaseVoid::create([
            'purchase_id' => $old->id, 'replaced_by_id' => $new?->id, 'user_id' => $userId, 'reason' => $reason, 'voided_at' => now(),
        ]);

        // On the date of the wrong purchase, so the reports of that period come out as if it had never been there
        if ((float) $old->total > 0) {
            $this->ledgerLine($old->supplier, SupplierLedger::TYPE_CORRECTION, -(float) $old->total,
                'Purchase '.$old->purchase_no.($new ? ' corrected: '.$new->purchase_no : ' cancelled').' ('.$reason.')',
                'purchase', $old->uuid, $userId, $old->purchased_at);
        }
    }

    private function takeMoneyBack(Purchase $purchase, float $amount, ?int $userId): void
    {
        if ($amount <= 0) {
            return;
        }

        $supplier = $purchase->supplier;
        $line = $this->ledgerLine($supplier, SupplierLedger::TYPE_REFUND, $amount, 'Correction of '.$purchase->purchase_no, 'purchase', $purchase->uuid, $userId);
        $this->accounts->supplierEntry($this->account($purchase->money_account_id), $amount, $supplier->name.': correction of '.$purchase->purchase_no, $line->uuid, $userId);
    }

    /** PUR-...-0001 becomes PUR-...-0001-R1, then -R2: the shop still recognises the bill. */
    private function revisionNumber(Purchase $old): string
    {
        preg_match('/^(.*?)(?:-R(\d+))?$/', $old->purchase_no, $m);

        return $m[1].'-R'.((int) ($m[2] ?? 0) + 1);
    }

    // ------------------------------------------------------------------ payment

    public function pay(Supplier $supplier, mixed $amount, ?int $accountId, ?string $note, ?int $userId): SupplierLedger
    {
        $this->assertOfficePc();

        $amount = round((float) $amount, 2);

        if ($amount <= 0) {
            throw ValidationException::withMessages(['amount' => __('Enter an amount greater than zero.')]);
        }

        return DB::transaction(function () use ($supplier, $amount, $accountId, $note, $userId) {
            $account = $this->account($accountId);
            $note = $this->clean($note, 200);
            $text = 'Payment'.($note ? ': '.$note : '');

            $line = $this->ledgerLine($supplier, SupplierLedger::TYPE_PAYMENT, -$amount, $text, null, null, $userId);
            $this->accounts->supplierEntry($account, -$amount, $supplier->name.': '.$text, $line->uuid, $userId);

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
            throw ValidationException::withMessages(['reason' => __('Choose why the goods are going back.')]);
        }

        return DB::transaction(function () use ($purchase, $quantities, $refund, $accountId, $note, $userId, $reason) {
            $purchase = Purchase::query()->lockForUpdate()->findOrFail($purchase->id);
            $lines = [];

            if ($purchase->voided_at !== null) {
                throw ValidationException::withMessages(['quantities' => __('This purchase was corrected or cancelled, so nothing can be returned from it.')]);
            }

            foreach ($purchase->items as $item) {
                $qty = round((float) ($quantities[$item->id] ?? 0), 3);

                if ($qty == 0.0) {
                    continue;
                }

                if ($qty < 0) {
                    throw ValidationException::withMessages(['quantities' => __('A quantity to return cannot be negative.')]);
                }

                $left = round((float) $item->quantity - $item->returnedQuantity(), 3);

                if ($qty > $left) {
                    throw ValidationException::withMessages([
                        'quantities' => __('Only :left of :product_name can still be returned from this purchase.', ['left' => Product::trimNumber($left), 'product_name' => $item->product_name]),
                    ]);
                }

                $product = $item->product_id ? Product::query()->lockForUpdate()->find($item->product_id) : null;

                if ($product && $qty > (float) $product->quantity) {
                    throw ValidationException::withMessages([
                        'quantities' => __('Only :quantity of :product_name is in stock, so :trim_number cannot be sent back.', ['quantity' => Product::trimNumber($product->quantity), 'product_name' => $item->product_name, 'trim_number' => Product::trimNumber($qty)]),
                    ]);
                }

                $lines[] = [
                    'item' => $item,
                    'product' => $product,
                    'quantity' => $qty,
                    'line_total' => round($qty * (float) $this->netUnitCost($purchase, $item), 2),
                ];
            }

            if ($lines === []) {
                throw ValidationException::withMessages(['quantities' => __('Enter how many of at least one product go back.')]);
            }

            $total = round(array_sum(array_column($lines, 'line_total')), 2);
            $refund = round((float) $refund, 2);

            if ($refund < 0 || $refund > $total) {
                throw ValidationException::withMessages(['refund' => __('The money received back must be between 0 and the value of the returned goods.')]);
            }

            $account = $refund > 0 ? $this->account($accountId) : null;

            $return = PurchaseReturn::create([
                'return_no' => $this->nextNumber('PRT', PurchaseReturn::class, 'return_no'),
                'purchase_id' => $purchase->id,
                'supplier_id' => $purchase->supplier_id,
                'user_id' => $userId,
                'total' => $total,
                'refund' => $refund,
                'money_account_id' => $account?->id,
                'reason' => $reason,
                'note' => $this->clean($note, 500),
                'returned_at' => now(),
            ]);

            foreach ($lines as $line) {
                $return->items()->create([
                    'purchase_item_id' => $line['item']->id,
                    'product_id' => $line['product']?->id,
                    'product_name' => $line['item']->product_name,
                    'quantity' => $line['quantity'],
                    'unit_cost' => $this->netUnitCost($purchase, $line['item']),
                    'line_total' => $line['line_total'],
                ]);

                if ($line['product']) {
                    $line['product']->quantity = round((float) $line['product']->quantity - $line['quantity'], 3);
                    $line['product']->stockContext = [StockMovement::PURCHASE_RETURN, $return->uuid];
                    $line['product']->save();
                }
            }

            $supplier = $purchase->supplier;
            $label = $return->return_no;

            $this->ledgerLine($supplier, SupplierLedger::TYPE_RETURN, -$total, 'Returned '.$label.' ('.$purchase->purchase_no.')'.($reason !== 'other' ? ', '.strtolower(PurchaseReturn::REASONS[$reason]) : ''), 'purchase_return', $return->uuid, $userId);

            if ($refund > 0) {
                $line = $this->ledgerLine($supplier, SupplierLedger::TYPE_REFUND, $refund, 'Refund for '.$label, 'purchase_return', $return->uuid, $userId);
                $this->accounts->supplierEntry($account, $refund, $supplier->name.': refund for '.$label, $line->uuid, $userId);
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
        $factor = $subtotal > 0 ? ((float) $purchase->total / $subtotal) : 1.0;

        return round((float) $item->unit_cost * $factor, 2);
    }

    // ------------------------------------------------------------------ helpers

    public function assertOfficePc(): void
    {
        if (DeviceIdentity::isCounter()) {
            throw ValidationException::withMessages([
                'purchase' => __('Purchases and supplier payments are recorded on the office PC.'),
            ]);
        }
    }

    private function activeSupplier(int $id): Supplier
    {
        $supplier = Supplier::query()->find($id);

        if (! $supplier || ! $supplier->is_active) {
            throw ValidationException::withMessages(['supplier_id' => __('Choose an active supplier.')]);
        }

        return $supplier;
    }

    private function account(?int $id): MoneyAccount
    {
        $account = $id ? MoneyAccount::query()->find($id) : null;

        if (! $account) {
            throw ValidationException::withMessages(['money_account_id' => __('Choose the account the money comes from or goes to.')]);
        }

        return $account;
    }

    /** @return list<array{product: Product, quantity: float, unit_cost: float, line_total: float, selling_price: ?float}> */
    private function rows(array $items, ?array $undone = null): array
    {
        $rows = [];
        $seen = [];

        foreach ($items as $item) {
            if (empty($item['product_id'])) {
                continue;
            }

            $productId = (int) $item['product_id'];

            if (isset($seen[$productId])) {
                throw ValidationException::withMessages(['items' => __('Each product can be on the bill only once. Add the quantities together.')]);
            }
            $seen[$productId] = true;

            $product = $undone['products'][$productId] ?? Product::query()->lockForUpdate()->find($productId);

            if (! $product) {
                throw ValidationException::withMessages(['items' => __('One of the products no longer exists.')]);
            }

            $qty = round((float) ($item['quantity'] ?? 0), 3);
            $cost = round((float) ($item['unit_cost'] ?? -1), 2);
            $sell = isset($item['selling_price']) && $item['selling_price'] !== '' && $item['selling_price'] !== null
                ? round((float) $item['selling_price'], 2) : null;

            if ($qty <= 0) {
                throw ValidationException::withMessages(['items' => __('Enter a quantity above zero for :product.', ['product' => $product->name])]);
            }

            if ($cost < 0) {
                throw ValidationException::withMessages(['items' => __('Enter the purchase rate of :product.', ['product' => $product->name])]);
            }

            if ($sell !== null && $sell < 0) {
                throw ValidationException::withMessages(['items' => __('The selling price of :product cannot be negative.', ['product' => $product->name])]);
            }

            $expiry = ! empty($item['expiry_date']) ? Carbon::parse($item['expiry_date'])->toDateString() : null;
            $known = $expiry !== null && ($undone['items'][$productId] ?? null)?->expiry_date?->toDateString() === $expiry;   // it was on the bill already
            if ($expiry !== null && ! $known && $expiry < today()->toDateString()) {
                throw ValidationException::withMessages(['items' => __('The expiry date of :product has already passed. Do not take in expired goods.', ['product' => $product->name])]);
            }

            if ($sell !== null && round((float) $product->selling_price, 2) === $sell) {
                $sell = null;   // unchanged: nothing to record
            }

            $rows[] = [
                'product' => $product,
                'quantity' => $qty,
                'unit_cost' => $cost,
                'line_total' => round($qty * $cost, 2),
                'selling_price' => $sell,
                'expiry_date' => $expiry,
            ];
        }

        if ($rows === []) {
            throw ValidationException::withMessages(['items' => __('Add at least one product to the purchase.')]);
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
            throw ValidationException::withMessages(['purchased_at' => __('Enter a valid bill date.')]);
        }

        if ($day->isAfter(today())) {
            throw ValidationException::withMessages(['purchased_at' => __('The bill date cannot be in the future.')]);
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
            'user_id' => $userId,
            'type' => $type,
            'amount' => round($amount, 2),
            'ref_type' => $refType,
            'ref_uuid' => $refUuid,
            'note' => mb_substr($note, 0, 500),
            'entry_date' => $date ?? now(),
        ]);
    }

    /** PUR-A20261217-0001: per PC tag and day, like sale invoices. */
    private function nextNumber(string $prefix, string $model, string $column): string
    {
        $base = $prefix.'-'.DeviceIdentity::tag().now()->format('Ymd').'-';

        $last = $model::query()->where($column, 'like', $base.'%')->orderByDesc($column)->value($column);
        $next = $last ? ((int) substr($last, strlen($base))) + 1 : 1;

        return $base.str_pad((string) $next, 4, '0', STR_PAD_LEFT);
    }

    private function clean(?string $text, int $max): ?string
    {
        $text = trim((string) $text);

        return $text === '' ? null : mb_substr($text, 0, $max);
    }
}
