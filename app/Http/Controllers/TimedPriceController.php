<?php

namespace App\Http\Controllers;

use App\Models\Category;
use App\Models\Product;
use App\Models\ShopSetting;
use App\Models\Subcategory;
use App\Models\TimedPrice;
use App\Services\TimedPriceService;
use App\Support\DeviceIdentity;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Rates that change with the hour or the day. Made on the office PC; counters get them through sync. */
class TimedPriceController extends Controller
{
    public function index(Request $request, TimedPriceService $prices)
    {
        $rules = TimedPrice::query()->with(['category:id,name', 'subcategory:id,name', 'product:id,name,selling_price'])
            ->orderByDesc('is_active')->orderBy('name')->get();

        return view('pages.timed-prices', [
            'rules' => $rules,
            'categories' => Category::choices(),
            'products' => Product::query()->where('is_active', true)->orderBy('name')->get(['id', 'name', 'sku', 'selling_price']),
            'counterPc' => DeviceIdentity::isCounter(),
            'editing' => $request->integer('edit') ? $rules->firstWhere('id', $request->integer('edit')) : null,
            'shop' => ShopSetting::current(),
            'runningNow' => $rules->filter(fn (TimedPrice $r) => $r->runsAt(now()))->pluck('id')->all(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->assertOffice();
        TimedPrice::create($this->validated($request));

        return redirect()->route('timed-prices')->with('status', __('Timed price saved. The POS uses it during its hours.'));
    }

    public function update(Request $request, TimedPrice $timedPrice): RedirectResponse
    {
        $this->assertOffice();
        $timedPrice->update($this->validated($request));

        return redirect()->route('timed-prices')->with('status', __('Timed price updated.'));
    }

    public function toggle(TimedPrice $timedPrice): RedirectResponse
    {
        $this->assertOffice();
        $timedPrice->update(['is_active' => ! $timedPrice->is_active]);

        return back()->with('status', ($timedPrice->is_active ? __('":timed_price" is switched on.', ['timed_price' => $timedPrice->name]) : __('":timed_price" is switched off.', ['timed_price' => $timedPrice->name])));
    }

    public function destroy(TimedPrice $timedPrice): RedirectResponse
    {
        $this->assertOffice();
        $name = $timedPrice->name;
        $timedPrice->delete();   // old bills keep the price they were sold at

        return back()->with('status', __('":name" deleted. Old bills keep the price they were sold at.', ['name' => $name]));
    }

    private function validated(Request $request): array
    {
        Subcategory::splitChoice($request);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'scope' => ['required', Rule::in(array_keys(TimedPrice::SCOPES))],
            'category_id' => ['nullable', 'required_if:scope,category', 'integer', 'exists:categories,id'],
            'product_id' => ['nullable', 'required_if:scope,product', 'integer', 'exists:products,id'],
            'mode' => ['required', Rule::in(array_keys(TimedPrice::MODES))],
            'value' => ['required', 'numeric', 'min:-100', 'max:9999999'],
            'days' => ['nullable', 'array'],
            'days.*' => ['integer', 'between:1,7'],
            'start_time' => ['nullable', 'date_format:H:i'],
            'end_time' => ['nullable', 'date_format:H:i'],
            'starts_on' => ['nullable', 'date'],
            'ends_on' => ['nullable', 'date', 'after_or_equal:starts_on'],
        ], [
            'category_id.required_if' => __('Choose the category.'),
            'product_id.required_if' => __('Choose the product.'),
            'ends_on.after_or_equal' => __('The last day cannot be before the first day.'),
        ]);

        if ($data['mode'] === 'fixed') {
            if ($data['scope'] !== 'product') {
                throw ValidationException::withMessages(['mode' => __('A fixed price is for one product. For a category or all products use "% up or down".')]);
            }
            if ((float) $data['value'] < 0) {
                throw ValidationException::withMessages(['value' => __('The price cannot be below 0.')]);
            }
        } elseif ((float) $data['value'] == 0.0 || (float) $data['value'] > 500) {
            throw ValidationException::withMessages(['value' => __('Enter the % change, e.g. -20 for 20% cheaper or 10 for 10% dearer.')]);
        }

        if (($data['start_time'] ?? null) && ($data['end_time'] ?? null) && $data['start_time'] === $data['end_time']) {
            throw ValidationException::withMessages(['end_time' => __('The end time must differ from the start time.')]);
        }

        $days = array_values(array_unique(array_map('intval', $data['days'] ?? [])));
        sort($days);

        return [
            'name' => $data['name'],
            'scope' => $data['scope'],
            'category_id' => $data['scope'] === 'category' ? $data['category_id'] : null,
            'subcategory_id' => $data['scope'] === 'category' ? $request->input('subcategory_id') : null,
            'product_id' => $data['scope'] === 'product' ? $data['product_id'] : null,
            'mode' => $data['mode'],
            'value' => round((float) $data['value'], 2),
            'days' => $days && count($days) < 7 ? implode(',', $days) : null,
            'start_time' => $data['start_time'] ?? null,
            'end_time' => $data['end_time'] ?? null,
            'starts_on' => $data['starts_on'] ?? null,
            'ends_on' => $data['ends_on'] ?? null,
            'is_active' => $request->boolean('is_active'),
        ];
    }

    private function assertOffice(): void
    {
        if (DeviceIdentity::isCounter()) {
            throw ValidationException::withMessages(['name' => __('Timed prices are made on the office PC. This counter PC receives them through sync.')]);
        }
    }
}
