<?php

namespace App\Http\Controllers;

use App\Models\Category;
use App\Models\PriceChange;
use App\Models\Product;
use App\Models\ShopSetting;
use App\Support\DeviceIdentity;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Today's rates: change the selling (and purchase) rate of many products at once, e.g. flour and sugar
 * every morning. Every change is written to price_changes by the Product model.
 */
class RateController extends Controller
{
    public function index(Request $request)
    {
        $f = $this->filters($request);

        return view('pages.rates', [
            'products'   => $this->products($f),
            'categories' => Category::query()->orderBy('name')->get(['id', 'name']),
            'filters'    => $f,
            'shop'       => ShopSetting::current(),
            'canEdit'    => ! DeviceIdentity::isCounter() && $request->user()->can('products.rates'),
            'counterPc'  => DeviceIdentity::isCounter(),
            'changedToday' => PriceChange::query()->where('changed_at', '>=', now()->startOfDay())
                ->pluck('product_id')->filter()->flip(),
            'history'    => PriceChange::query()->with('user:id,name')->orderByDesc('changed_at')->orderByDesc('id')->limit(30)->get(),
        ]);
    }

    public function update(Request $request)
    {
        abort_if(DeviceIdentity::isCounter(), 403);

        $data = $request->validate([
            'rates'                  => ['required', 'array'],
            'rates.*.purchase_price' => ['nullable', 'numeric', 'min:0', 'max:9999999999'],
            'rates.*.selling_price'  => ['nullable', 'numeric', 'min:0', 'max:9999999999'],
        ], [
            'rates.*.purchase_price.*' => 'Each purchase rate must be a number of 0 or more.',
            'rates.*.selling_price.*'  => 'Each selling rate must be a number of 0 or more.',
        ]);

        $changed = DB::transaction(function () use ($data) {
            $products = Product::query()->whereIn('id', array_map('intval', array_keys($data['rates'])))->lockForUpdate()->get()->keyBy('id');
            $changed  = 0;

            foreach ($data['rates'] as $id => $row) {
                $product = $products[(int) $id] ?? null;

                if (! $product) {
                    continue;
                }

                foreach (['purchase_price', 'selling_price'] as $col) {
                    if (isset($row[$col]) && $row[$col] !== '' && round((float) $row[$col], 2) !== round((float) $product->{$col}, 2)) {
                        $product->{$col} = round((float) $row[$col], 2);
                    }
                }

                if ($product->isDirty()) {
                    if ((float) $product->selling_price <= 0) {
                        throw ValidationException::withMessages(['rates' => $product->name . ': the selling rate must be above 0.']);
                    }

                    $product->priceSource = 'rates';
                    $product->save();
                    $changed++;
                }
            }

            return $changed;
        });

        return redirect()->route('rates', $request->only(['category_id', 'q']))
            ->with('status', $changed === 0 ? 'No rate was changed.' : ($changed === 1 ? '1 rate updated.' : "{$changed} rates updated."));
    }

    /** A clean rate list to print and hang in the shop. */
    public function print(Request $request)
    {
        $f = $this->filters($request);

        return view('pages.rates-print', [
            'products' => $this->products($f),
            'category' => $f['category_id'] ? Category::query()->find($f['category_id']) : null,
            'shop'     => ShopSetting::current(),
        ]);
    }

    public function history(Request $request)
    {
        $f = $request->validate([
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to'   => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
            'q'    => ['nullable', 'string', 'max:100'],
        ]);

        $from = $f['from'] ?? now()->subDays(30)->toDateString();
        $to   = $f['to'] ?? now()->toDateString();
        $q    = trim((string) ($f['q'] ?? ''));

        return view('pages.rates-history', [
            'changes' => PriceChange::query()->with('user:id,name')
                ->whereBetween('changed_at', [Carbon::parse($from)->startOfDay(), Carbon::parse($to)->endOfDay()])
                ->when($q !== '', fn ($w) => $w->where('product_name', 'like', '%' . $q . '%'))
                ->orderByDesc('changed_at')->orderByDesc('id')->limit(1000)->get(),
            'filters' => ['from' => $from, 'to' => $to, 'q' => $q],
            'shop'    => ShopSetting::current(),
        ]);
    }

    private function filters(Request $request): array
    {
        $f = $request->validate([
            'category_id' => ['nullable', 'integer'],
            'q'           => ['nullable', 'string', 'max:100'],
        ]);

        return ['category_id' => $f['category_id'] ?? null, 'q' => trim((string) ($f['q'] ?? ''))];
    }

    private function products(array $f)
    {
        return Product::query()
            ->with(['category:id,name', 'unit:id,short_name'])
            ->where('is_active', true)
            ->when($f['category_id'], fn (Builder $q, $id) => $q->where('category_id', $id))
            ->when($f['q'] !== '', fn (Builder $q) => $q->where(fn (Builder $w) => $w
                ->where('name', 'like', '%' . $f['q'] . '%')
                ->orWhere('sku', 'like', '%' . $f['q'] . '%')
                ->orWhere('barcode', $f['q'])))
            ->orderBy('name')
            ->get();
    }
}
