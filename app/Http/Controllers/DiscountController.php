<?php

namespace App\Http\Controllers;

use App\Models\Category;
use App\Models\Customer;
use App\Models\DiscountRule;
use App\Models\Product;
use App\Models\Subcategory;
use App\Support\DeviceIdentity;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Discount offers (rules the POS applies by itself) and customers' own discounts.
 * Offers are made on the office PC only; a counter PC receives them through sync.
 */
class DiscountController extends Controller
{
    public function index(Request $request)
    {
        $rules = DiscountRule::query()->with(['category:id,name', 'subcategory:id,name', 'product:id,name'])
            ->orderByDesc('is_active')->orderBy('name')->get();

        return view('pages.discounts', [
            'rules' => $rules,
            'categories' => Category::choices(),
            'products' => Product::query()->where('is_active', true)->orderBy('name')->get(['id', 'name', 'sku', 'selling_price']),
            'customers' => Customer::query()->where('discount_percent', '>', 0)->orderBy('name')->get(),
            'allCustomers' => Customer::query()->where(fn ($w) => $w->where('is_active', true)->orWhere('discount_percent', '>', 0))->orderBy('name')->get(['id', 'name', 'phone', 'discount_percent']),
            'counterPc' => DeviceIdentity::isCounter(),
            'editing' => $request->integer('edit') ? $rules->firstWhere('id', $request->integer('edit')) : null,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->assertOffice();
        DiscountRule::create($this->validated($request));

        return redirect()->route('discounts')->with('status', __('Offer saved. The POS applies it from now on.'));
    }

    public function update(Request $request, DiscountRule $rule): RedirectResponse
    {
        $this->assertOffice();
        $rule->update($this->validated($request));

        return redirect()->route('discounts')->with('status', __('Offer updated.'));
    }

    public function toggle(DiscountRule $rule): RedirectResponse
    {
        $this->assertOffice();
        $rule->update(['is_active' => ! $rule->is_active]);

        return back()->with('status', $rule->is_active ? __('":rule" is switched on.', ['rule' => $rule->name]) : __('":rule" is switched off.', ['rule' => $rule->name]));
    }

    public function destroy(DiscountRule $rule): RedirectResponse
    {
        $this->assertOffice();
        $name = $rule->name;
        $rule->delete();   // old bills keep the discount they were given

        return back()->with('status', __('":name" deleted. Old bills keep the discount they were given.', ['name' => $name]));
    }

    /** Set (or remove, with 0) the discount % a regular customer always gets. */
    public function customer(Request $request): RedirectResponse
    {
        $this->assertOffice();
        $data = $request->validate([
            'customer_id' => ['required', 'integer', 'exists:customers,id'],
            'discount_percent' => ['required', 'numeric', 'min:0', 'max:100'],
        ]);

        $customer = Customer::findOrFail($data['customer_id']);
        $customer->update(['discount_percent' => round((float) $data['discount_percent'], 2)]);

        return back()->with('status', (float) $customer->discount_percent > 0
            ? __(':customer now gets :discount_text off every bill.', ['customer' => $customer->name, 'discount_text' => $customer->discountText()])
            : __(':customer no longer gets a discount.', ['customer' => $customer->name]));
    }

    private function validated(Request $request): array
    {
        Subcategory::splitChoice($request);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'type' => ['required', Rule::in([DiscountRule::PERCENT, DiscountRule::AMOUNT])],
            'value' => ['required', 'numeric', 'gt:0', 'max:9999999'],
            'scope' => ['required', Rule::in(array_keys(DiscountRule::SCOPES))],
            'category_id' => ['nullable', 'required_if:scope,category', 'integer', 'exists:categories,id'],
            'product_id' => ['nullable', 'required_if:scope,product', 'integer', 'exists:products,id'],
            'min_quantity' => ['nullable', 'numeric', 'min:0', 'max:9999999'],
            'starts_on' => ['nullable', 'date'],
            'ends_on' => ['nullable', 'date', 'after_or_equal:starts_on'],
            'is_active' => ['nullable', 'boolean'],
        ], [
            'category_id.required_if' => __('Choose the category this offer is for.'),
            'product_id.required_if' => __('Choose the product this offer is for.'),
            'ends_on.after_or_equal' => __('The last day cannot be before the first day.'),
        ]);

        if ($data['type'] === DiscountRule::PERCENT && (float) $data['value'] > 100) {
            throw ValidationException::withMessages(['value' => __('A % discount cannot be more than 100%.')]);
        }

        // Only the field that belongs to the chosen scope is kept
        $data['category_id'] = $data['scope'] === 'category' ? $data['category_id'] : null;
        $data['subcategory_id'] = $data['scope'] === 'category' ? $request->input('subcategory_id') : null;
        $data['product_id'] = $data['scope'] === 'product' ? $data['product_id'] : null;
        $data['min_quantity'] = (float) ($data['min_quantity'] ?? 0);
        $data['is_active'] = $request->boolean('is_active');

        return $data;
    }

    private function assertOffice(): void
    {
        if (DeviceIdentity::isCounter()) {
            throw ValidationException::withMessages(['name' => __('Discount offers are made on the office PC. This counter PC receives them through sync.')]);
        }
    }
}
