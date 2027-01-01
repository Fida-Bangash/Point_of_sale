<?php

namespace App\Services;

use App\Models\CompanyScheme;
use App\Models\MoneyAccount;
use App\Models\Product;
use App\Models\SchemeClaim;
use App\Models\Supplier;
use App\Models\SupplierLedger;
use App\Support\DeviceIdentity;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Company schemes: what each company owes the shop for what was sold / bought in the scheme's dates,
 * less what has already been received (claims).
 */
class SchemeService
{
    public function __construct(private readonly AccountService $accounts) {}

    /** @return list<int> the products the scheme is about */
    public function productIds(CompanyScheme $scheme): array
    {
        return match ($scheme->scope) {
            'product' => array_filter([(int) $scheme->product_id]),
            'category' => Product::query()->inCategory($scheme->categoryChoice() ?? 's0')->pluck('id')->all(),
            default => Product::query()->where('brand_id', $scheme->brand_id)->pluck('id')->all(),
        };
    }

    /**
     * @return array{quantity: float, value: float, earned: float, claimed: float, due: float}
     *                                                                                         quantity / value: sold (or bought) in the dates, less what came back
     */
    public function figures(CompanyScheme $scheme): array
    {
        $ids = $this->productIds($scheme);
        $from = $scheme->starts_on->copy()->startOfDay();
        $to = $scheme->ends_on->copy()->endOfDay();
        $qty = 0.0;
        $value = 0.0;

        if ($ids !== []) {
            if ($scheme->basis === 'sale') {
                $sold = DB::table('sale_items')->join('sales', 'sales.id', '=', 'sale_items.sale_id')
                    ->whereBetween('sales.sold_at', [$from, $to])->whereIn('sale_items.product_id', $ids)
                    ->selectRaw('COALESCE(SUM(sale_items.quantity),0) AS q, COALESCE(SUM(sale_items.line_total - sale_items.discount),0) AS v')->first();
                $back = DB::table('sale_return_items')->join('sale_returns', 'sale_returns.id', '=', 'sale_return_items.sale_return_id')
                    ->whereBetween('sale_returns.returned_at', [$from, $to])->whereIn('sale_return_items.product_id', $ids)
                    ->selectRaw('COALESCE(SUM(sale_return_items.quantity),0) AS q, COALESCE(SUM(sale_return_items.refund_amount),0) AS v')->first();
            } else {
                $sold = DB::table('purchase_items')->join('purchases', 'purchases.id', '=', 'purchase_items.purchase_id')
                    ->whereNull('purchases.voided_at')
                    ->whereBetween('purchases.purchased_at', [$from, $to])->whereIn('purchase_items.product_id', $ids)
                    ->when($scheme->supplier_id, fn ($q, $id) => $q->where('purchases.supplier_id', $id))
                    ->selectRaw('COALESCE(SUM(purchase_items.quantity),0) AS q, COALESCE(SUM(purchase_items.line_total),0) AS v')->first();
                $back = DB::table('purchase_return_items')->join('purchase_returns', 'purchase_returns.id', '=', 'purchase_return_items.purchase_return_id')
                    ->whereBetween('purchase_returns.returned_at', [$from, $to])->whereIn('purchase_return_items.product_id', $ids)
                    ->when($scheme->supplier_id, fn ($q, $id) => $q->where('purchase_returns.supplier_id', $id))
                    ->selectRaw('COALESCE(SUM(purchase_return_items.quantity),0) AS q, COALESCE(SUM(purchase_return_items.line_total),0) AS v')->first();
            }

            $qty = max((float) $sold->q - (float) $back->q, 0);
            $value = max((float) $sold->v - (float) $back->v, 0);
        }

        $earned = $scheme->claim_type === 'percent'
            ? round($value * (float) $scheme->claim_value / 100, 2)
            : round($qty * (float) $scheme->claim_value, 2);
        $claimed = round((float) $scheme->claims()->sum('amount'), 2);

        return [
            'quantity' => round($qty, 3),
            'value' => round($value, 2),
            'earned' => $earned,
            'claimed' => $claimed,
            'due' => round($earned - $claimed, 2),
        ];
    }

    /**
     * The company paid (into an account) or took it off what the shop owes it (supplier account).
     *
     * @param  array{amount:mixed, method:string, money_account_id?:?int, note?:?string, received_on?:?string}  $data
     */
    public function receive(CompanyScheme $scheme, array $data, ?int $userId): SchemeClaim
    {
        $this->assertOffice();

        $amount = round((float) ($data['amount'] ?? 0), 2);
        if ($amount <= 0) {
            throw ValidationException::withMessages(['amount' => __('Enter the amount received.')]);
        }

        $date = ! empty($data['received_on']) ? Carbon::parse($data['received_on'])->setTimeFrom(now()) : now();
        $note = trim((string) ($data['note'] ?? '')) ?: null;
        $text = 'Scheme claim: '.$scheme->name.($note ? ' ('.$note.')' : '');

        return DB::transaction(function () use ($scheme, $data, $amount, $date, $note, $text, $userId) {
            if ($data['method'] === 'supplier') {
                $supplier = $scheme->supplier_id ? Supplier::query()->find($scheme->supplier_id) : null;
                if (! $supplier) {
                    throw ValidationException::withMessages(['method' => __('This scheme has no supplier, so it cannot be taken off an account. Choose "Money received".')]);
                }

                $claim = SchemeClaim::create([
                    'company_scheme_id' => $scheme->id, 'amount' => $amount, 'method' => 'supplier',
                    'user_id' => $userId, 'note' => $note, 'received_at' => $date,
                ]);

                SupplierLedger::create([
                    'supplier_id' => $supplier->id, 'user_id' => $userId, 'type' => SupplierLedger::TYPE_SCHEME,
                    'amount' => -$amount, 'ref_type' => 'scheme_claim', 'ref_uuid' => $claim->uuid,
                    'note' => mb_substr($text, 0, 500), 'entry_date' => $date,
                ]);

                return $claim;
            }

            $account = MoneyAccount::query()->find((int) ($data['money_account_id'] ?? 0));
            if (! $account) {
                throw ValidationException::withMessages(['money_account_id' => __('Choose the account the money went into.')]);
            }

            $claim = SchemeClaim::create([
                'company_scheme_id' => $scheme->id, 'amount' => $amount, 'method' => 'account', 'money_account_id' => $account->id,
                'user_id' => $userId, 'note' => $note, 'received_at' => $date,
            ]);
            $this->accounts->journalEntry($account, $amount, 'Scheme claim', $text, $claim->uuid, $userId, $date);

            return $claim;
        });
    }

    public function assertOffice(): void
    {
        if (DeviceIdentity::isCounter()) {
            throw ValidationException::withMessages(['name' => __('Company schemes are kept on the office PC.')]);
        }
    }
}
