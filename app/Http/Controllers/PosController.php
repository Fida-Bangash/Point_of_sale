<?php

namespace App\Http\Controllers;

use App\Models\CashSession;
use App\Models\Category;
use App\Models\Customer;
use App\Models\DiscountRule;
use App\Models\HeldBill;
use App\Models\HeldBillRecord;
use App\Models\Product;
use App\Models\Sale;
use App\Models\ShopSetting;
use App\Services\SaleService;
use App\Models\Subcategory;
use App\Models\Unit;
use App\Support\DeviceIdentity;
use Illuminate\Validation\ValidationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class PosController extends Controller
{
    public function index(Request $request)
    {
        return view('pages.pos', [
            'shop'         => ShopSetting::current(),
            'methods'      => Sale::checkoutMethods(),
            'dayOpen'      => ! config('pos.require_open_day', true) || CashSession::shopIsOpen(),
            'canOverrideCreditLimit' => $this->canOverrideCreditLimit($request),
            'categories'   => Category::where('is_active', true)->orderBy('name')
                ->with(['subcategories' => fn ($q) => $q->where('is_active', true)])->get(['id', 'name']),
            'canSeeMargin' => $this->canSeeMargin($request),
            // The POS shows the same discounts and tax the server will charge (SaleService::price)
            'offers'       => DiscountRule::query()->running()->get()->map(fn (DiscountRule $r) => [
                'id' => $r->id, 'name' => $r->name, 'type' => $r->type, 'value' => (float) $r->value, 'scope' => $r->scope,
                'category_id' => $r->category_id, 'subcategory_id' => $r->subcategory_id, 'product_id' => $r->product_id, 'min_quantity' => (float) $r->min_quantity,
            ])->values(),
            'tax'          => array_combine(['name', 'rate', 'mode'], ShopSetting::current()->tax()),
            // An unknown barcode can be turned into a product here, by whoever may add products (never on a counter PC)
            'scanAdd'      => ! DeviceIdentity::isCounter() && $request->user()->can('products.manage')
                ? ['categories' => Category::choices(), 'units' => Unit::query()->where('is_active', true)->orderBy('id')->get(['id', 'name', 'short_name'])] : null,
            // This PC's printer setting: print every receipt by itself, or only with "Instant print"
            'autoPrint'    => \App\Support\PrinterSettings::all()['auto_print'] !== 'off',
        ]);
    }

    /** JSON for the POS screen: ?barcode= (exact), ?q= (search), ?category= (5, or s7 for a sub category) */
    public function products(Request $request): JsonResponse
    {
        $barcode    = trim((string) $request->query('barcode', ''));
        $q          = trim((string) $request->query('q', ''));
        $margin     = $this->canSeeMargin($request);

        $query = Product::query()
            ->where('is_active', true)
            ->with(['unit:id,short_name', 'category:id,name', 'subcategory:id,name'])
            ->inCategory(is_string($c = $request->query('category')) ? $c : null);

        if ($barcode !== '') {
            $query->whereKey(Product::findByCode($barcode)?->id ?? 0);
        } elseif ($q !== '') {
            $query->where(function ($w) use ($q) {
                $w->where('name', 'like', "%{$q}%")
                    ->orWhere('sku', 'like', "%{$q}%")
                    ->orWhere('barcode', $q);
            });
        }

        $timed = app(\App\Services\TimedPriceService::class);

        $products = $query
            ->orderByRaw('quantity <= 0')   // sold-out items go last
            ->orderBy('name')
            ->limit(200)
            ->get()
            ->map(fn (Product $p) => $this->row($p, $margin, $timed));

        return response()->json($products);
    }

    /**
     * What was scanned: found, sold_out, inactive, receipt (the barcode of a bill) or unknown.
     * Always a normal answer, so the screen can tell "not in the list" from "could not ask".
     */
    public function scan(Request $request): JsonResponse
    {
        $code    = is_string($c = $request->query('code')) ? trim($c) : '';
        $product = Product::findByCode($code);

        if (! $product) {
            $receipt = $code !== '' && Sale::query()->where('invoice_no', $code)->exists();

            return response()->json([
                'status'  => $receipt ? 'receipt' : 'unknown',
                'message' => $receipt ? "{$code} is a receipt, not a product. Scan it on the Sales page to open that bill."
                    : "No product has the barcode {$code}.",
            ]);
        }

        if (! $product->is_active) {
            return response()->json(['status' => 'inactive', 'message' => "\"{$product->name}\" is switched off, so it cannot be sold."]);
        }

        return response()->json($this->scanned($product, $request));
    }

    /** Give a scanned, unknown barcode to a product that has none yet. */
    public function attachBarcode(Request $request): JsonResponse
    {
        abort_if(DeviceIdentity::isCounter(), 403, 'Products are changed on the office PC.');

        $data    = $request->validate(['code' => $this->newCodeRule(), 'product_id' => ['required', 'integer', 'exists:products,id']]);
        $product = Product::query()->findOrFail($data['product_id']);

        if ($product->barcode !== null) {
            throw ValidationException::withMessages(['product_id' => "\"{$product->name}\" already has the barcode {$product->barcode}. Change it on the product's page."]);
        }

        $product->update(['barcode' => trim($data['code'])]);

        return response()->json($this->scanned($product, $request));
    }

    /** A new product straight from a scan, with only what the shop needs to sell it. */
    public function quickProduct(Request $request): JsonResponse
    {
        abort_if(DeviceIdentity::isCounter(), 403, 'Products are changed on the office PC.');

        Subcategory::splitChoice($request);
        $request->merge(['name' => trim((string) $request->name)]);

        $data = $request->validate([
            'code'           => $this->newCodeRule(),
            'name'           => ['required', 'string', 'max:255'],
            'category_id'    => ['required', 'integer', 'exists:categories,id'],
            'unit_id'        => ['required', 'integer', 'exists:units,id'],
            'selling_price'  => ['required', 'numeric', 'gt:0', 'max:9999999999'],
            'purchase_price' => ['nullable', 'numeric', 'min:0', 'max:9999999999'],
            'quantity'       => ['required', 'numeric', 'min:0', 'max:999999999'],
        ], ['category_id.required' => 'Choose the category.', 'name.required' => 'Enter the product name.', 'quantity.required' => 'Enter how many are in stock.']);

        $product = DB::transaction(function () use ($data, $request) {
            $product = Product::create([
                'name' => $data['name'], 'barcode' => trim($data['code']), 'category_id' => $data['category_id'],
                'subcategory_id' => $request->input('subcategory_id'), 'unit_id' => $data['unit_id'],
                'selling_price' => $data['selling_price'], 'purchase_price' => $data['purchase_price'] ?? 0,
                'quantity' => $data['quantity'], 'alert_quantity' => 5, 'is_active' => true,
            ]);
            $product->update(['sku' => 'SKU-' . str_pad((string) $product->id, 6, '0', STR_PAD_LEFT)]);

            return $product;
        });

        return response()->json($this->scanned($product, $request));
    }

    private function scanned(Product $product, Request $request): array
    {
        $product->refresh()->load(['unit:id,short_name', 'category:id,name', 'subcategory:id,name']);

        return [
            'status'  => (float) $product->quantity > 0 ? 'found' : 'sold_out',
            'message' => (float) $product->quantity > 0 ? null : "\"{$product->name}\" is sold out.",
            'product' => $this->row($product, $this->canSeeMargin($request), app(\App\Services\TimedPriceService::class)),
        ];
    }

    private function newCodeRule(): array
    {
        return ['required', 'string', 'max:100', function ($attribute, $value, $fail) {
            if ($taken = Product::findByCode($value)) {
                $fail("\"{$taken->name}\" already uses this barcode.");
            }
        }];
    }

    /** One product as the POS screen needs it. */
    private function row(Product $p, bool $margin, \App\Services\TimedPriceService $timed): array
    {
        [$price, $rule] = $timed->priceFor($p);   // a timed rate, if one runs now
        $row = [
            'id'       => $p->id,
            'name'     => $p->name,
            'sku'      => $p->sku,
            'barcode'  => $p->barcode,
            'category' => $p->categoryLabel(''),
            'category_id' => $p->category_id,
            'subcategory_id' => $p->subcategory_id,
            'price'    => $price,
            'base_price' => (float) $p->selling_price,
            'timed'    => $rule?->name,
            'stock'    => (float) $p->quantity,
            'alert'    => (float) $p->alert_quantity,
            'unit'     => $p->unit?->short_name,
            'image'    => $p->imageUrl(),
        ];

        // Cost-based numbers are only sent to admin/manager
        if ($margin) {
            $profit = round((float) $p->selling_price - (float) $p->purchase_price, 2);
            $row['profit']     = $profit;
            $row['margin_pct'] = (float) $p->selling_price > 0
                ? (int) round($profit / (float) $p->selling_price * 100)
                : 0;
        }

        return $row;
    }

    public function checkout(Request $request, SaleService $sales): JsonResponse
    {
        $data = $request->validate([
            'items'                => ['required', 'array', 'min:1', 'max:200'],
            'items.*.product_id'   => ['required', 'integer', 'exists:products,id'],
            'items.*.quantity'     => ['required', 'numeric', 'gt:0', 'max:99999'],
            'discount'             => ['nullable', 'numeric', 'min:0'],
            'paid'                 => ['required', 'numeric', 'min:0'],
            'paid_exact'           => ['nullable', 'boolean'],
            'payment_method'       => ['required', Rule::in(array_keys(Sale::checkoutMethods()))],
            'customer_id'          => ['nullable', 'integer', 'exists:customers,id'],
            'customer_name'        => ['nullable', 'string', 'max:255'],
            'override_credit_limit' => ['nullable', 'boolean'],
            'note'                 => ['nullable', 'string', 'max:500'],
            'held_uuid'            => ['nullable', 'uuid'],
        ]);

        $user = $request->user();

        // Only admin/manager may push a customer past the credit limit. A cashier who sends the
        // flag anyway simply gets the normal "limit exceeded" error.
        $data['allow_over_limit'] = $request->boolean('override_credit_limit')
            && $this->canOverrideCreditLimit($request);

        // The sale and the removal of its held bill succeed or fail together
        $sale = DB::transaction(function () use ($sales, $data, $user) {
            $sale = $sales->create($data, $user->id);

            if (! empty($data['held_uuid'])) {
                HeldBill::visibleTo($user)->where('uuid', $data['held_uuid'])->first()
                    ?->finish(HeldBillRecord::COMPLETED, $user, $sale->invoice_no);
            }

            return $sale;
        });

        return response()->json([
            'sale_id'     => $sale->id,
            'invoice_no'  => $sale->invoice_no,
            'receipt_url' => route('sales.receipt', $sale),
        ]);
    }

    /** JSON for the customer picker on the POS screen: ?q= matches name or phone (active customers only). */
    public function customers(Request $request): JsonResponse
    {
        $q = trim((string) $request->query('q', ''));

        $query = Customer::query()
            ->where('is_active', true)
            ->withSum('ledger as balance', 'amount');

        if ($q !== '') {
            $phone = Customer::normalizePhone($q);

            $query->where(function ($w) use ($q, $phone) {
                $w->where('name', 'like', "%{$q}%")
                    ->orWhere('phone', 'like', "%{$phone}%");
            });
        }

        $customers = $query->orderBy('name')->limit(15)->get()
            ->map(fn (Customer $c) => $c->toPosArray());

        return response()->json($customers);
    }

    /**
     * "New customer" shortcut at the checkout: only the fields needed to start selling.
     * Everything else (address, credit limit, opening balance) is edited on the Customers page.
     */
    public function storeCustomer(Request $request): JsonResponse
    {
        $request->merge([
            'name'  => trim((string) $request->input('name')),
            'phone' => Customer::normalizePhone((string) $request->input('phone')),
        ]);

        $data = $request->validate([
            'name'  => ['required', 'string', 'max:255'],
            'phone' => ['required', 'regex:' . Customer::PHONE_REGEX, Rule::unique('customers', 'phone')],
        ], [
            'phone.regex'  => 'Phone number must be 11 digits and start with 03 (e.g. 03001234567).',
            'phone.unique' => 'A customer with this phone number already exists.',
        ]);

        $customer = Customer::create($data + ['is_active' => true]);

        return response()->json($customer->toPosArray(), 201);
    }

    private function canOverrideCreditLimit(Request $request): bool
    {
        return $request->user()->can('credit.override_limit');
    }

    private function canSeeMargin(Request $request): bool
    {
        return $request->user()->can('pos.see_margin');
    }
}