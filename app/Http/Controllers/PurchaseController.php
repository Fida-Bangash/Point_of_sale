<?php

namespace App\Http\Controllers;

use App\Models\MoneyAccount;
use App\Models\Product;
use App\Models\Purchase;
use App\Models\PurchaseReturn;
use App\Models\ShopSetting;
use App\Models\Supplier;
use App\Services\AccountService;
use App\Services\PurchaseService;
use App\Support\DeviceIdentity;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class PurchaseController extends Controller
{
    public function __construct(private readonly PurchaseService $purchases)
    {
    }

    public function index(Request $request)
    {
        $filters = $request->validate([
            'from'        => ['nullable', 'date_format:Y-m-d'],
            'to'          => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
            'supplier_id' => ['nullable', 'integer'],
        ]);

        $from = $filters['from'] ?? now()->startOfMonth()->toDateString();
        $to   = $filters['to'] ?? now()->toDateString();

        $list = Purchase::query()
            ->with(['supplier:id,name', 'user:id,name'])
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
            'filters'   => ['from' => $from, 'to' => $to, 'supplier_id' => $filters['supplier_id'] ?? null],
            'shop'      => ShopSetting::current(),
            'canManage' => $this->canManage($request),
            'counterPc' => DeviceIdentity::isCounter(),
        ]);
    }

    public function create(Request $request, AccountService $accounts)
    {
        abort_unless($this->canManage($request), 403);

        $accounts->ensureDefaults();

        // "Receive goods" of a purchase order: its supplier and what is still to come, at the ordered rates
        $order = $request->integer('order') ? \App\Models\PurchaseOrder::query()->with('items')->find($request->integer('order')) : null;
        abort_if($order && ! $order->isOpen(), 404);

        return view('pages.purchase-create', [
            'order'     => $order,
            'orderItems'=> $order ? $order->items->filter(fn ($i) => $i->product_id && $i->remaining() > 0)->map(fn ($i) => [
                'product_id' => $i->product_id, 'quantity' => $i->remaining(), 'unit_cost' => (float) $i->unit_cost,
            ])->values()->all() : [],
            'suppliers' => Supplier::query()->active()->orderBy('name')->get(['id', 'name', 'company']),
            'products'  => Product::query()->where('is_active', true)->orderBy('name')
                ->get(['id', 'name', 'sku', 'barcode', 'purchase_price', 'selling_price', 'quantity']),
            'accounts'  => MoneyAccount::query()->where('is_active', true)->orderBy('id')->get(['id', 'name']),
            'canPay'    => $request->user()->can('suppliers.pay'),
            'supplierId'=> $order?->supplier_id ?? ($request->integer('supplier_id') ?: null),
            'shop'      => ShopSetting::current(),
        ]);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'supplier_id'           => ['required', 'integer'],
            'bill_no'               => ['nullable', 'string', 'max:60'],
            'purchased_at'          => ['nullable', 'date_format:Y-m-d'],
            'discount'              => ['nullable', 'numeric', 'min:0', 'max:9999999999.99'],
            'paid'                  => ['nullable', 'numeric', 'min:0', 'max:9999999999.99'],
            'money_account_id'      => ['nullable', 'integer'],
            'note'                  => ['nullable', 'string', 'max:500'],
            'items'                 => ['required', 'array', 'min:1'],
            'items.*.product_id'    => ['nullable', 'integer'],
            'items.*.quantity'      => ['nullable', 'numeric', 'max:9999999'],
            'items.*.unit_cost'     => ['nullable', 'numeric', 'min:0', 'max:9999999999.99'],
            'items.*.selling_price' => ['nullable', 'numeric', 'min:0', 'max:9999999999.99'],
            'items.*.expiry_date'   => ['nullable', 'date_format:Y-m-d'],
            'purchase_order_id'     => ['nullable', 'integer'],
        ], [
            'supplier_id.required' => 'Choose the supplier.',
            'items.required'       => 'Add at least one product to the purchase.',
        ]);

        if ((float) ($data['paid'] ?? 0) > 0 && ! $request->user()->can('suppliers.pay')) {
            throw ValidationException::withMessages(['paid' => 'You may not pay suppliers. Save the purchase with nothing paid.']);
        }

        $order = ! empty($data['purchase_order_id']) ? \App\Models\PurchaseOrder::query()->findOrFail((int) $data['purchase_order_id']) : null;

        // The purchase and the order it fills are saved together, or not at all
        $purchase = \Illuminate\Support\Facades\DB::transaction(function () use ($data, $request, $order) {
            $purchase = $this->purchases->create($data, $request->user()->id);
            if ($order) {
                app(\App\Services\PurchaseOrderService::class)->receive($order, $purchase->load('items'));
            }

            return $purchase;
        });

        $note = $order ? ' Order ' . $order->order_no . ' is ' . strtolower($order->fresh()->statusLabel()) . '.' : '';

        return redirect()->route('purchases.show', $purchase)->with('status', 'Purchase ' . $purchase->purchase_no . ' saved. Stock and rates are updated.' . $note);
    }

    public function show(Request $request, Purchase $purchase)
    {
        $purchase->load(['supplier', 'user:id,name', 'account:id,name', 'items.returnItems', 'returns.items', 'returns.user:id,name', 'returns.account:id,name']);

        return view('pages.purchase-show', [
            'purchase'  => $purchase,
            'shop'      => ShopSetting::current(),
            'canManage' => $this->canManage($request),
            'canPay'    => $request->user()->can('suppliers.pay'),
            'accounts'  => MoneyAccount::query()->where('is_active', true)->orderBy('id')->get(['id', 'name']),
            'netCost'   => fn ($item) => $this->purchases->netUnitCost($purchase, $item),
        ]);
    }

    public function storeReturn(Request $request, Purchase $purchase)
    {
        $data = $request->validate([
            'quantities'       => ['required', 'array'],
            'quantities.*'     => ['nullable', 'numeric', 'min:0', 'max:9999999'],
            'refund'           => ['nullable', 'numeric', 'min:0', 'max:9999999999.99'],
            'money_account_id' => ['nullable', 'integer'],
            'reason'           => ['required', Rule::in(array_keys(PurchaseReturn::REASONS))],
            'note'             => ['nullable', 'string', 'max:500'],
        ], [
            'reason.required' => 'Choose why the goods are going back.',
            'reason.in'       => 'Choose why the goods are going back.',
        ]);

        if ((float) ($data['refund'] ?? 0) > 0 && ! $request->user()->can('suppliers.pay')) {
            throw ValidationException::withMessages(['refund' => 'You may not take money from suppliers. Leave "money received back" empty.']);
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

        return back()->with('status', 'Return ' . $return->return_no . ' saved. Stock and the supplier\'s account are updated.');
    }

    private function canManage(Request $request): bool
    {
        return ! DeviceIdentity::isCounter() && $request->user()->can('purchases.manage');
    }
}
