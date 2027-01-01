<?php

namespace App\Http\Controllers;

use App\Models\MoneyAccount;
use App\Models\Product;
use App\Models\Purchase;
use App\Models\PurchaseOrder;
use App\Models\PurchaseReturn;
use App\Models\ShopSetting;
use App\Models\Supplier;
use App\Services\AccountService;
use App\Services\PurchaseOrderService;
use App\Services\PurchaseService;
use App\Support\DeviceIdentity;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class PurchaseController extends Controller
{
    public function __construct(private readonly PurchaseService $purchases) {}

    public function index(Request $request)
    {
        $filters = $request->validate([
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
            'supplier_id' => ['nullable', 'integer'],
        ]);

        $from = $filters['from'] ?? now()->startOfMonth()->toDateString();
        $to = $filters['to'] ?? now()->toDateString();

        $list = Purchase::query()
            ->with(['supplier:id,name', 'user:id,name', 'corrects', 'void'])
            // A wrong purchase that was replaced is found through its correction; a cancelled one stays in the list
            ->where(fn ($q) => $q->valid()->orWhereHas('void', fn ($v) => $v->whereNull('replaced_by_id')))
            ->withCount('items')
            ->withSum('returns as returned', 'total')
            ->whereBetween('purchased_at', [Carbon::parse($from)->startOfDay(), Carbon::parse($to)->endOfDay()])
            ->when($filters['supplier_id'] ?? null, fn ($q, $id) => $q->where('supplier_id', $id))
            ->orderByDesc('purchased_at')
            ->orderByDesc('id')
            ->get();

        return view('pages.purchases', [
            'purchases' => $list,
            'suppliers' => Supplier::query()->orderBy('name')->get(['id', 'name']),
            'filters' => ['from' => $from, 'to' => $to, 'supplier_id' => $filters['supplier_id'] ?? null],
            'shop' => ShopSetting::current(),
            'canManage' => $this->canManage($request),
            'counterPc' => DeviceIdentity::isCounter(),
        ]);
    }

    public function create(Request $request, AccountService $accounts)
    {
        abort_unless($this->canManage($request), 403);

        $accounts->ensureDefaults();

        // "Receive goods" of a purchase order: its supplier and what is still to come, at the ordered rates
        $order = $request->integer('order') ? PurchaseOrder::query()->with('items')->find($request->integer('order')) : null;
        abort_if($order && ! $order->isOpen(), 404);

        return view('pages.purchase-create', [
            'order' => $order,
            'orderItems' => $order ? $order->items->filter(fn ($i) => $i->product_id && $i->remaining() > 0)->map(fn ($i) => [
                'product_id' => $i->product_id, 'quantity' => $i->remaining(), 'unit_cost' => (float) $i->unit_cost,
            ])->values()->all() : [],
            'suppliers' => Supplier::query()->active()->orderBy('name')->get(['id', 'name', 'company']),
            'products' => Product::query()->where('is_active', true)->orderBy('name')
                ->get(['id', 'name', 'sku', 'barcode', 'purchase_price', 'selling_price', 'quantity']),
            'accounts' => MoneyAccount::query()->where('is_active', true)->orderBy('id')->get(['id', 'name']),
            'canPay' => $request->user()->can('suppliers.pay'),
            'supplierId' => $order?->supplier_id ?? ($request->integer('supplier_id') ?: null),
            'shop' => ShopSetting::current(),
        ]);
    }

    public function store(Request $request)
    {
        $data = $this->validated($request);

        if ((float) ($data['paid'] ?? 0) > 0 && ! $request->user()->can('suppliers.pay')) {
            throw ValidationException::withMessages(['paid' => __('You may not pay suppliers. Save the purchase with nothing paid.')]);
        }

        $order = ! empty($data['purchase_order_id']) ? PurchaseOrder::query()->findOrFail((int) $data['purchase_order_id']) : null;

        // The purchase and the order it fills are saved together, or not at all
        $purchase = DB::transaction(function () use ($data, $request, $order) {
            $purchase = $this->purchases->create($data, $request->user()->id);
            if ($order) {
                app(PurchaseOrderService::class)->receive($order, $purchase->load('items'));
            }

            return $purchase;
        });

        $note = $order ? ' '.__('Order :order_no is :status_label.', ['order_no' => $order->order_no, 'status_label' => strtolower($order->fresh()->statusLabel())]) : '';

        return redirect()->route('purchases.show', $purchase)->with('status', __('Purchase :purchase_no saved. Stock and rates are updated.', ['purchase_no' => $purchase->purchase_no]).$note);
    }

    /** The filled-in form. Saving it writes a corrected purchase in place of this one. */
    public function edit(Request $request, Purchase $purchase, AccountService $accounts)
    {
        abort_unless($this->canManage($request), 403);

        if ($why = $this->purchases->correctionBlock($purchase)) {
            return redirect()->route('purchases.show', $purchase)->withErrors(['purchase' => $why]);
        }

        $accounts->ensureDefaults();
        $purchase->load('items');

        // What is on the bill stays selectable, even when it was switched off since
        return view('pages.purchase-create', [
            'purchase' => $purchase,
            'order' => null,
            'orderItems' => $purchase->items->map(fn ($i) => [
                'product_id' => $i->product_id, 'quantity' => (float) $i->quantity, 'unit_cost' => (float) $i->unit_cost,
                'expiry_date' => $i->expiry_date?->toDateString(),
            ])->all(),
            'suppliers' => Supplier::query()->where(fn ($q) => $q->active()->orWhere('id', $purchase->supplier_id))->orderBy('name')->get(['id', 'name', 'company']),
            'products' => Product::query()->where(fn ($q) => $q->where('is_active', true)->orWhereIn('id', $purchase->items->pluck('product_id')->filter()))->orderBy('name')
                ->get(['id', 'name', 'sku', 'barcode', 'purchase_price', 'selling_price', 'quantity']),
            'accounts' => MoneyAccount::query()->where(fn ($q) => $q->where('is_active', true)->orWhere('id', $purchase->money_account_id))->orderBy('id')->get(['id', 'name']),
            'canPay' => $request->user()->can('suppliers.pay'),
            'supplierId' => $purchase->supplier_id,
            'shop' => ShopSetting::current(),
        ]);
    }

    public function update(Request $request, Purchase $purchase)
    {
        $data = $this->validated($request);
        $reason = $request->validate(['reason' => ['required', 'string', 'max:200']], ['reason.required' => __('Write what was wrong.')])['reason'];

        // Without the right to pay suppliers the money of the purchase stays exactly as it is
        if (! $request->user()->can('suppliers.pay')) {
            if ((float) $purchase->paid > 0 && (int) $data['supplier_id'] !== (int) $purchase->supplier_id) {
                throw ValidationException::withMessages(['supplier_id' => __('Money was paid with this purchase, so you may not move it to another supplier.')]);
            }
            $data['paid'] = $purchase->paid;
            $data['money_account_id'] = $purchase->money_account_id;
        }

        $new = $this->purchases->amend($purchase, $data, $reason, $request->user()->id);

        return redirect()->route('purchases.show', $new)->with('status',
            __('Purchase corrected. It is now :purchase_no. Stock, the supplier\'s account and the money are updated.', ['purchase_no' => $new->purchase_no]));
    }

    public function cancel(Request $request, Purchase $purchase)
    {
        $reason = $request->validate(['reason' => ['required', 'string', 'max:200']], ['reason.required' => __('Write why it is cancelled.')])['reason'];

        if ((float) $purchase->paid > 0 && ! $request->user()->can('suppliers.pay')) {
            throw ValidationException::withMessages(['purchase' => __('Money was paid with this purchase, and you may not take money back from suppliers.')]);
        }

        $this->purchases->cancel($purchase, $reason, $request->user()->id);

        return redirect()->route('purchases.show', $purchase)->with('status',
            __('Purchase :purchase_no is cancelled. Its stock and money were taken back.', ['purchase_no' => $purchase->purchase_no]));
    }

    /** The wrong versions of a corrected purchase, newest first, each with what the correction changed. */
    private function history(Purchase $purchase): array
    {
        $rows = [];
        $new = $purchase;

        while ($void = $new->corrects()->with(['user:id,name', 'purchase.items', 'purchase.supplier', 'purchase.account'])->first()) {
            $new->loadMissing(['items', 'supplier', 'account']);
            $rows[] = ['void' => $void, 'old' => $void->purchase, 'changes' => $this->purchases->differences($void->purchase, $new)];
            $new = $void->purchase;
        }

        return $rows;
    }

    /** @return array<string, mixed> */
    private function validated(Request $request): array
    {
        return $request->validate([
            'supplier_id' => ['required', 'integer'],
            'bill_no' => ['nullable', 'string', 'max:60'],
            'purchased_at' => ['nullable', 'date_format:Y-m-d'],
            'discount' => ['nullable', 'numeric', 'min:0', 'max:9999999999.99'],
            'paid' => ['nullable', 'numeric', 'min:0', 'max:9999999999.99'],
            'money_account_id' => ['nullable', 'integer'],
            'note' => ['nullable', 'string', 'max:500'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.product_id' => ['nullable', 'integer'],
            'items.*.quantity' => ['nullable', 'numeric', 'max:9999999'],
            'items.*.unit_cost' => ['nullable', 'numeric', 'min:0', 'max:9999999999.99'],
            'items.*.selling_price' => ['nullable', 'numeric', 'min:0', 'max:9999999999.99'],
            'items.*.expiry_date' => ['nullable', 'date_format:Y-m-d'],
            'purchase_order_id' => ['nullable', 'integer'],
        ], [
            'supplier_id.required' => __('Choose the supplier.'),
            'items.required' => __('Add at least one product to the purchase.'),
        ]);
    }

    public function show(Request $request, Purchase $purchase)
    {
        $purchase->load(['void.user:id,name', 'void.replacement:id,purchase_no', 'supplier', 'user:id,name', 'account:id,name', 'items.returnItems', 'returns.items', 'returns.user:id,name', 'returns.account:id,name']);

        return view('pages.purchase-show', [
            'purchase' => $purchase,
            'history' => $this->history($purchase),
            'canCorrect' => $this->canManage($request) && $this->purchases->correctionBlock($purchase) === null,
            'shop' => ShopSetting::current(),
            'canManage' => $this->canManage($request),
            'canPay' => $request->user()->can('suppliers.pay'),
            'accounts' => MoneyAccount::query()->where('is_active', true)->orderBy('id')->get(['id', 'name']),
            'netCost' => fn ($item) => $this->purchases->netUnitCost($purchase, $item),
        ]);
    }

    public function storeReturn(Request $request, Purchase $purchase)
    {
        $data = $request->validate([
            'quantities' => ['required', 'array'],
            'quantities.*' => ['nullable', 'numeric', 'min:0', 'max:9999999'],
            'refund' => ['nullable', 'numeric', 'min:0', 'max:9999999999.99'],
            'money_account_id' => ['nullable', 'integer'],
            'reason' => ['required', Rule::in(array_keys(PurchaseReturn::REASONS))],
            'note' => ['nullable', 'string', 'max:500'],
        ], [
            'reason.required' => __('Choose why the goods are going back.'),
            'reason.in' => __('Choose why the goods are going back.'),
        ]);

        if ((float) ($data['refund'] ?? 0) > 0 && ! $request->user()->can('suppliers.pay')) {
            throw ValidationException::withMessages(['refund' => __('You may not take money from suppliers. Leave "money received back" empty.')]);
        }

        $return = $this->purchases->returnGoods(
            $purchase,
            $data['quantities'],
            $data['refund'] ?? 0,
            isset($data['money_account_id']) ? (int) $data['money_account_id'] : null,
            $data['note'] ?? null,
            $request->user()->id,
            $data['reason'],
        );

        return back()->with('status', __('Return :return_no saved. Stock and the supplier\'s account are updated.', ['return_no' => $return->return_no]));
    }

    private function canManage(Request $request): bool
    {
        return ! DeviceIdentity::isCounter() && $request->user()->can('purchases.manage');
    }
}
