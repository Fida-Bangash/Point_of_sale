<?php

namespace App\Http\Controllers;

use App\Models\Product;
use App\Models\PurchaseOrder;
use App\Models\PurchaseRequest;
use App\Models\ShopSetting;
use App\Models\Supplier;
use App\Services\PurchaseOrderService;
use App\Support\DeviceIdentity;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Purchase orders, staff purchase requests and the "what to order" list. */
class PurchaseOrderController extends Controller
{
    public function __construct(private readonly PurchaseOrderService $orders) {}

    // ------------------------------------------------------------------ orders

    public function index(Request $request)
    {
        $f = $request->validate([
            'status' => ['nullable', Rule::in([...array_keys(PurchaseOrder::STATUSES), 'all'])],
            'supplier_id' => ['nullable', 'integer'],
        ]);
        $status = $f['status'] ?? 'waiting';

        $orders = PurchaseOrder::query()->with(['supplier:id,name', 'user:id,name'])->withCount('items')
            ->when($status === 'waiting', fn ($q) => $q->whereIn('status', [PurchaseOrder::OPEN, PurchaseOrder::PARTIAL]))
            ->when(isset(PurchaseOrder::STATUSES[$status]), fn ($q) => $q->where('status', $status))
            ->when($f['supplier_id'] ?? null, fn ($q, $id) => $q->where('supplier_id', $id))
            ->orderByDesc('ordered_at')->orderByDesc('id')
            ->paginate(30)->withQueryString();

        return view('pages.purchase-orders', [
            'orders' => $orders,
            'status' => $status,
            'filters' => $f,
            'suppliers' => Supplier::query()->orderBy('name')->get(['id', 'name']),
            'shop' => ShopSetting::current(),
            'canManage' => $this->canManage($request),
            'pending' => PurchaseRequest::query()->where('status', PurchaseRequest::PENDING)->count(),
        ]);
    }

    /** New order. Can start from staff requests (?requests[]=..) or the reorder list (?items[id]=qty&supplier_id=..). */
    public function create(Request $request)
    {
        abort_unless($this->canManage($request), 403);

        $prefill = collect();
        $requestIds = array_filter(array_map('intval', (array) $request->input('requests', [])));

        if ($requestIds) {
            PurchaseRequest::query()->whereIn('id', $requestIds)->where('status', PurchaseRequest::PENDING)->whereNotNull('product_id')
                ->get()->each(function (PurchaseRequest $r) use ($prefill) {
                    $prefill->push(['product_id' => $r->product_id, 'quantity' => (float) ($r->quantity ?: 1)]);
                });
        }

        foreach ((array) $request->input('items', []) as $productId => $qty) {
            if ((float) $qty > 0) {
                $prefill->push(['product_id' => (int) $productId, 'quantity' => (float) $qty]);
            }
        }

        return $this->form(null, $request->integer('supplier_id') ?: null, $prefill, $requestIds);
    }

    public function store(Request $request)
    {
        $order = $this->orders->create($this->validated($request), $request->user()->id);

        return redirect()->route('purchase-orders.show', $order)->with('status', __('Order :order_no saved. Print it or send it to the supplier.', ['order_no' => $order->order_no]));
    }

    public function edit(Request $request, PurchaseOrder $order)
    {
        abort_unless($this->canManage($request) && $order->isEditable(), 403);

        return $this->form($order, $order->supplier_id, $order->items->map(fn ($i) => [
            'product_id' => $i->product_id, 'quantity' => (float) $i->quantity, 'unit_cost' => (float) $i->unit_cost,
        ]), []);
    }

    public function update(Request $request, PurchaseOrder $order)
    {
        $this->orders->update($order, $this->validated($request), $request->user()->id);

        return redirect()->route('purchase-orders.show', $order)->with('status', __('Order :order_no updated.', ['order_no' => $order->order_no]));
    }

    public function show(Request $request, PurchaseOrder $order)
    {
        $order->load(['supplier', 'user:id,name', 'items.product:id,quantity', 'requests.user:id,name']);

        return view('pages.purchase-order-show', [
            'order' => $order,
            'shop' => ShopSetting::current(),
            'canManage' => $this->canManage($request),
        ]);
    }

    public function cancel(Request $request, PurchaseOrder $order)
    {
        $this->orders->cancel($order, $request->user()->id);

        return back()->with('status', __('Order :order_no is closed. Nothing more will be received on it.', ['order_no' => $order->order_no]));
    }

    // ------------------------------------------------------------------ requests

    public function requests(Request $request)
    {
        $f = $request->validate(['status' => ['nullable', Rule::in([...array_keys(PurchaseRequest::STATUSES), 'all'])]]);
        $status = $f['status'] ?? PurchaseRequest::PENDING;
        $seeAll = $request->user()->can('purchases.manage');

        $list = PurchaseRequest::query()->with(['user:id,name', 'handler:id,name', 'order:id,order_no', 'product:id,quantity,alert_quantity'])
            ->when(! $seeAll, fn ($q) => $q->where('user_id', $request->user()->id))
            ->when($status !== 'all', fn ($q) => $q->where('status', $status))
            ->orderByDesc('requested_at')->orderByDesc('id')
            ->paginate(50)->withQueryString();

        return view('pages.purchase-requests', [
            'list' => $list,
            'status' => $status,
            'seeAll' => $seeAll,
            'canManage' => $this->canManage($request),
            'products' => Product::query()->where('is_active', true)->orderBy('name')->get(['id', 'name', 'sku', 'barcode', 'quantity']),
            'counts' => PurchaseRequest::query()->when(! $seeAll, fn ($q) => $q->where('user_id', $request->user()->id))
                ->selectRaw('status, COUNT(*) AS n')->groupBy('status')->pluck('n', 'status'),
        ]);
    }

    public function storeRequest(Request $request)
    {
        $data = $request->validate([
            'product_id' => ['nullable', 'integer'],
            'product_name' => ['nullable', 'string', 'max:255'],
            'quantity' => ['nullable', 'numeric', 'min:0', 'max:9999999'],
            'note' => ['nullable', 'string', 'max:500'],
        ]);

        $r = $this->orders->request($data, $request->user()->id);

        return back()->with('status', __('Request :request_no sent. The office will see it on the next sync.', ['request_no' => $r->request_no]));
    }

    public function rejectRequest(Request $request, PurchaseRequest $purchaseRequest)
    {
        abort_unless($this->canManage($request), 403);
        $data = $request->validate(['reply' => ['nullable', 'string', 'max:500']]);

        $this->orders->reject($purchaseRequest, $data['reply'] ?? null, $request->user()->id);

        return back()->with('status', __('Request :request_no turned down.', ['request_no' => $purchaseRequest->request_no]));
    }

    /** Someone takes back their own request that nobody has acted on yet. */
    public function withdrawRequest(Request $request, PurchaseRequest $purchaseRequest)
    {
        abort_unless((int) $purchaseRequest->user_id === (int) $request->user()->id && $purchaseRequest->status === PurchaseRequest::PENDING, 403);

        $purchaseRequest->delete();

        return back()->with('status', __('Request withdrawn.'));
    }

    // ------------------------------------------------------------------ what to order

    public function reorder(Request $request)
    {
        $f = $request->validate([
            'cover' => ['nullable', 'integer', 'min:1', 'max:120'],
            'soon' => ['nullable', 'boolean'],
        ]);
        $cover = (int) ($f['cover'] ?? 14);
        $soon = (bool) ($f['soon'] ?? true);

        return view('pages.reorder', [
            'rows' => $this->orders->reorder(30, $cover, $soon),
            'cover' => $cover,
            'soon' => $soon,
            'suppliers' => Supplier::query()->active()->orderBy('name')->get(['id', 'name']),
            'shop' => ShopSetting::current(),
            'canManage' => $this->canManage($request),
        ]);
    }

    /** Ticked rows of the reorder list become one order per supplier. */
    public function fromReorder(Request $request)
    {
        abort_unless($this->canManage($request), 403);

        $data = $request->validate([
            'rows' => ['required', 'array'],
            'rows.*.pick' => ['nullable'],
            'rows.*.quantity' => ['nullable', 'numeric', 'min:0', 'max:9999999'],
            'rows.*.supplier_id' => ['nullable', 'integer'],
            'rows.*.unit_cost' => ['nullable', 'numeric', 'min:0', 'max:9999999999.99'],
        ]);

        $bySupplier = [];
        foreach ($data['rows'] as $productId => $row) {
            if (empty($row['pick']) || (float) ($row['quantity'] ?? 0) <= 0) {
                continue;
            }
            if (empty($row['supplier_id'])) {
                return back()->withInput()->withErrors(['rows' => __('Choose a supplier for every ticked product.')]);
            }
            $bySupplier[(int) $row['supplier_id']][] = [
                'product_id' => (int) $productId, 'quantity' => $row['quantity'], 'unit_cost' => $row['unit_cost'] ?? null,
            ];
        }

        if ($bySupplier === []) {
            return back()->withInput()->withErrors(['rows' => __('Tick at least one product and give it a quantity.')]);
        }

        $made = [];
        foreach ($bySupplier as $supplierId => $items) {
            // Staff requests for these products are now on the order
            $requestIds = PurchaseRequest::query()->where('status', PurchaseRequest::PENDING)
                ->whereIn('product_id', array_column($items, 'product_id'))->pluck('id')->all();

            $made[] = $this->orders->create(['supplier_id' => $supplierId, 'items' => $items, 'request_ids' => $requestIds], $request->user()->id);
        }

        if (count($made) === 1) {
            return redirect()->route('purchase-orders.show', $made[0])->with('status', __('Order :order_no made.', ['order_no' => $made[0]->order_no]));
        }

        return redirect()->route('purchase-orders')->with('status', __(':count orders made: :numbers.', ['count' => count($made), 'numbers' => collect($made)->pluck('order_no')->implode(', ')]));
    }

    // ------------------------------------------------------------------ helpers

    private function form(?PurchaseOrder $order, ?int $supplierId, $items, array $requestIds)
    {
        $products = Product::query()->where('is_active', true)->orderBy('name')
            ->get(['id', 'name', 'sku', 'barcode', 'purchase_price', 'quantity', 'alert_quantity']);

        return view('pages.purchase-order-form', [
            'order' => $order,
            'suppliers' => Supplier::query()->active()->orderBy('name')->get(['id', 'name', 'company']),
            'products' => $products,
            'supplierId' => $supplierId,
            'items' => collect($items)->values(),
            'requests' => PurchaseRequest::query()->with('user:id,name')->where('status', PurchaseRequest::PENDING)
                ->orderBy('requested_at')->get(),
            'picked' => $requestIds,
            'shop' => ShopSetting::current(),
        ]);
    }

    private function validated(Request $request): array
    {
        return $request->validate([
            'supplier_id' => ['required', 'integer'],
            'expected_on' => ['nullable', 'date_format:Y-m-d'],
            'note' => ['nullable', 'string', 'max:500'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.product_id' => ['nullable', 'integer'],
            'items.*.quantity' => ['nullable', 'numeric', 'max:9999999'],
            'items.*.unit_cost' => ['nullable', 'numeric', 'min:0', 'max:9999999999.99'],
            'request_ids' => ['nullable', 'array'],
            'request_ids.*' => ['integer'],
        ], [
            'supplier_id.required' => __('Choose the supplier.'),
            'items.required' => __('Add at least one product to the order.'),
        ]);
    }

    private function canManage(Request $request): bool
    {
        return ! DeviceIdentity::isCounter() && $request->user()->can('purchases.manage');
    }
}
