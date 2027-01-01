<?php

namespace App\Http\Controllers;

use App\Models\Customer;
use App\Models\Product;
use App\Models\Quotation;
use App\Models\Sale;
use App\Models\ShopSetting;
use App\Services\QuotationService;
use App\Support\Barcode;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class QuotationController extends Controller
{
    public function index(Request $request)
    {
        $q = trim((string) $request->query('q', ''));
        $status = (string) $request->query('status', '');

        $quotations = Quotation::query()
            ->withCount('items')
            ->when($q !== '', fn ($w) => $w->where(fn ($s) => $s
                ->where('quotation_no', 'like', "%{$q}%")
                ->orWhere('customer_name', 'like', "%{$q}%")))
            ->when($status === 'expired', fn ($w) => $w
                ->whereIn('status', Quotation::OPEN_STATUSES)
                ->whereDate('valid_until', '<', today()))
            ->when(array_key_exists($status, Quotation::STATUSES), fn ($w) => $w->where('status', $status))
            ->latest('quoted_at')
            ->latest('id')
            ->paginate(20)
            ->withQueryString();

        return view('pages.quotation-list', [
            'shop' => ShopSetting::current(),
            'quotations' => $quotations,
            'q' => $q,
            'status' => $status,
            'statuses' => array_map('__', Quotation::STATUSES) + ['expired' => __('Expired')],
            'methods' => Sale::checkoutMethods(),
        ]);
    }

    /** JSON for the product picker: ?q= matches name, SKU or barcode. Cost price is never sent. */
    public function products(Request $request): JsonResponse
    {
        $q = trim((string) $request->query('q', ''));

        $products = Product::query()
            ->where('is_active', true)
            ->with('unit:id,short_name')
            ->when(trim((string) $request->query('barcode', '')) !== '', fn ($w) => $w->whereKey(Product::findByCode((string) $request->query('barcode'))?->id ?? 0))
            ->when($q !== '', fn ($w) => $w->where(fn ($s) => $s
                ->where('name', 'like', "%{$q}%")
                ->orWhere('sku', 'like', "%{$q}%")
                ->orWhereIn('barcode', Barcode::variants($q))))
            ->orderBy('name')
            ->limit(20)
            ->get()
            ->map(fn (Product $p) => [
                'id' => $p->id,
                'name' => $p->name,
                'sku' => $p->sku,
                'barcode' => $p->barcode,
                'price' => (float) $p->selling_price,
                'stock' => (float) $p->quantity,
                'unit' => $p->unit?->short_name,
            ]);

        return response()->json($products);
    }

    public function create()
    {
        return $this->form(null);
    }

    public function store(Request $request, QuotationService $service): RedirectResponse
    {
        $quotation = $service->save($this->validated($request), $request->user()->id);

        return redirect()->route('quotation-list')
            ->with('status', __('Quotation :quotation_no saved.', ['quotation_no' => $quotation->quotation_no]));
    }

    public function edit(Quotation $quotation)
    {
        if (! $quotation->isEditable()) {
            return redirect()->route('quotation-list')
                ->withErrors(['quotation' => __('A converted quotation can no longer be changed.')]);
        }

        return $this->form($quotation);
    }

    public function update(Request $request, Quotation $quotation, QuotationService $service): RedirectResponse
    {
        $service->save($this->validated($request), $request->user()->id, $quotation);

        return redirect()->route('quotation-list')
            ->with('status', __('Quotation :quotation_no updated.', ['quotation_no' => $quotation->quotation_no]));
    }

    public function status(Request $request, Quotation $quotation): RedirectResponse
    {
        $data = $request->validate([
            'status' => ['required', Rule::in(Quotation::MANUAL_STATUSES)],
        ]);

        if (! $quotation->isEditable()) {
            return back()->withErrors(['quotation' => __('A converted quotation can no longer be changed.')]);
        }

        $quotation->update(['status' => $data['status']]);

        return back()->with('status', __('Quotation :quotation_no marked as :status.', ['quotation_no' => $quotation->quotation_no, 'status' => __(Quotation::STATUSES[$data['status']])]));
    }

    public function destroy(Quotation $quotation): RedirectResponse
    {
        if (! $quotation->isEditable()) {
            return back()->withErrors(['quotation' => __('A converted quotation is part of your sales history and cannot be deleted.')]);
        }

        // Delete one by one so every deletion is queued for cloud sync (a DB cascade would not be).
        $quotation->items()->get()->each->delete();
        $quotation->delete();

        return back()->with('status', __('Quotation :quotation_no deleted.', ['quotation_no' => $quotation->quotation_no]));
    }

    public function convert(Request $request, Quotation $quotation, QuotationService $service): RedirectResponse
    {
        $data = $request->validate([
            'payment_method' => ['required', Rule::in(array_keys(Sale::checkoutMethods()))],
            'paid' => ['required', 'numeric', 'min:0'],
            'override_credit_limit' => ['nullable', 'boolean'],
        ]);

        // Same rule as the POS checkout: only users with the permission may pass the credit limit.
        $data['allow_over_limit'] = $request->boolean('override_credit_limit')
            && $request->user()->can('credit.override_limit');

        $sale = $service->convert($quotation, $data, $request->user()->id);

        return redirect()->route('sales.receipt', $sale)
            ->with('status', __('Quotation :quotation_no converted to bill :invoice_no.', ['quotation_no' => $quotation->quotation_no, 'invoice_no' => $sale->invoice_no]));
    }

    public function print(Quotation $quotation)
    {
        $quotation->load(['items', 'user:id,name']);

        return view('pages.quotation-print', [
            'quotation' => $quotation,
            'shop' => ShopSetting::current(),
        ]);
    }

    // ------------------------------------------------------------------

    private function form(?Quotation $quotation)
    {
        return view('pages.quotation-form', [
            'shop' => ShopSetting::current(),
            'quotation' => $quotation,
            'customers' => Customer::where('is_active', true)->orderBy('name')->limit(500)->get(['id', 'name', 'phone']),
            'cart' => $this->cartFor($quotation),
            'validDays' => (int) config('pos.quotations.valid_days', 30),
        ]);
    }

    /** The lines shown in the form: the user's last input after a validation error, else the saved lines. */
    private function cartFor(?Quotation $quotation): array
    {
        $old = request()->old('items');

        if (is_array($old)) {
            return collect($old)->map(fn ($row) => [
                'id' => (int) ($row['product_id'] ?? 0),
                'name' => (string) ($row['name'] ?? __('Product')),
                'price' => (float) ($row['unit_price'] ?? 0),
                'qty' => (float) ($row['quantity'] ?? 1),
            ])->values()->all();
        }

        return $quotation
            ? $quotation->items->map(fn ($item) => [
                'id' => (int) $item->product_id,
                'name' => $item->product_name,
                'price' => (float) $item->unit_price,
                'qty' => (float) $item->quantity,
            ])->values()->all()
            : [];
    }

    private function validated(Request $request): array
    {
        return $request->validate([
            'customer_id' => ['nullable', 'integer', 'exists:customers,id'],
            'customer_name' => ['nullable', 'string', 'max:255'],
            'valid_until' => ['required', 'date', 'after_or_equal:today'],
            'discount' => ['nullable', 'numeric', 'min:0'],
            'note' => ['nullable', 'string', 'max:500'],
            'items' => ['required', 'array', 'min:1', 'max:200'],
            'items.*.product_id' => ['required', 'integer', 'exists:products,id'],
            'items.*.quantity' => ['required', 'numeric', 'gt:0', 'max:99999'],
            'items.*.unit_price' => ['required', 'numeric', 'min:0', 'max:9999999'],
        ]);
    }
}
