<?php

namespace App\Http\Controllers;

use App\Models\Category;
use App\Models\Product;
use App\Models\ShopSetting;
use App\Support\Barcode;
use App\Support\DeviceIdentity;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/** Barcode and QR labels to stick on products and shelves. */
class LabelController extends Controller
{
    public const SIZES = [
        '38x25' => 'Small sticker 38 × 25 mm (label printer)',
        '50x30' => 'Medium sticker 50 × 30 mm (label printer)',
        'a4'    => 'A4 sheet, 24 labels (3 × 8)',
    ];

    public function index(Request $request)
    {
        $f = $request->validate([
            'category_id' => ['nullable', 'integer'],
            'q'           => ['nullable', 'string', 'max:100'],
            'type'        => ['nullable', Rule::in(['barcode', 'qr', 'both'])],
        ]);

        $q = trim((string) ($f['q'] ?? ''));

        return view('pages.labels', [
            'products'   => Product::query()->with('unit:id,short_name')->where('is_active', true)
                ->when($f['category_id'] ?? null, fn ($w, $id) => $w->where('category_id', $id))
                ->when($q !== '', fn ($w) => $w->where(fn ($x) => $x->where('name', 'like', "%{$q}%")->orWhere('sku', 'like', "%{$q}%")->orWhere('barcode', $q)))
                ->orderBy('name')->get(['id', 'name', 'sku', 'barcode', 'selling_price', 'quantity', 'unit_id']),
            'categories' => Category::query()->orderBy('name')->get(['id', 'name']),
            'filters'    => ['category_id' => $f['category_id'] ?? null, 'q' => $q, 'type' => $f['type'] ?? 'barcode'],
            'sizes'      => self::SIZES,
            'canAssign'  => ! DeviceIdentity::isCounter() && $request->user()->can('products.manage'),
        ]);
    }

    public function print(Request $request)
    {
        $data = $request->validate([
            'items'   => ['required', 'array'],
            'items.*' => ['nullable', 'integer', 'min:0', 'max:500'],
            'type'    => ['required', Rule::in(['barcode', 'qr', 'both'])],
            'size'    => ['required', Rule::in(array_keys(self::SIZES))],
            'name'    => ['nullable', 'boolean'],
            'price'   => ['nullable', 'boolean'],
        ], ['items.required' => 'Choose at least one product.']);

        $counts   = array_filter(array_map('intval', $data['items']), fn ($n) => $n > 0);
        $products = Product::query()->whereIn('id', array_keys($counts))->orderBy('name')->get()->keyBy('id');
        $labels   = [];
        $skipped  = [];

        foreach ($counts as $id => $n) {
            $p = $products[$id] ?? null;

            if (! $p) {
                continue;
            }

            if (! $p->barcode) {
                $skipped[] = $p->name;
                continue;
            }

            $codes = [
                'barcode' => in_array($data['type'], ['barcode', 'both'], true) ? Barcode::code128Svg($p->barcode) : null,
                'qr'      => in_array($data['type'], ['qr', 'both'], true) ? Barcode::qrSvg($p->barcode) : null,
            ];

            for ($i = 0; $i < $n; $i++) {
                $labels[] = ['product' => $p] + $codes;
            }
        }

        if (count($labels) > 3000) {
            return back()->withErrors(['items' => 'Print at most 3000 labels at a time.']);
        }

        return view('pages.labels-print', [
            'labels'  => $labels,
            'skipped' => $skipped,
            'size'    => $data['size'],
            'type'    => $data['type'],
            'name'    => (bool) ($data['name'] ?? false),
            'price'   => (bool) ($data['price'] ?? false),
            'shop'    => ShopSetting::current(),
        ]);
    }

    /** Give every chosen product that has no barcode an internal one, so its labels can be scanned at the POS. */
    public function assignBarcodes(Request $request)
    {
        abort_if(DeviceIdentity::isCounter(), 403);

        $data = $request->validate([
            'ids'   => ['required', 'array'],
            'ids.*' => ['integer'],
        ], ['ids.required' => 'Choose the products.']);

        $done = DB::transaction(function () use ($data) {
            $done = 0;

            foreach (Product::query()->whereIn('id', $data['ids'])->whereNull('barcode')->lockForUpdate()->get() as $p) {
                $code = Barcode::internalEan13($p->id);

                if (Product::query()->where('barcode', $code)->exists()) {
                    continue;
                }

                $p->barcode = $code;
                $p->save();
                $done++;
            }

            return $done;
        });

        return back()->with('status', $done === 0 ? 'No barcode was added.' : ($done === 1 ? '1 product got a barcode.' : "{$done} products got a barcode."));
    }
}
