<?php

namespace App\Http\Controllers;

use App\Models\Brand;
use App\Models\Category;
use App\Models\CompanyScheme;
use App\Models\MoneyAccount;
use App\Models\Product;
use App\Models\ShopSetting;
use App\Models\Supplier;
use App\Services\SchemeService;
use App\Support\DeviceIdentity;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Company schemes: what each company owes the shop, and the claims received. */
class SchemeController extends Controller
{
    public function __construct(private readonly SchemeService $schemes)
    {
    }

    public function index(Request $request)
    {
        $list = CompanyScheme::query()->with(['supplier:id,name', 'product:id,name', 'category:id,name', 'subcategory:id,name', 'brand:id,name'])
            ->orderByDesc('is_active')->orderByDesc('ends_on')->get();

        return view('pages.schemes', [
            'schemes'    => $list,
            'figures'    => $list->mapWithKeys(fn (CompanyScheme $s) => [$s->id => $this->schemes->figures($s)]),
            'editing'    => $request->integer('edit') ? $list->firstWhere('id', $request->integer('edit')) : null,
            'suppliers'  => Supplier::query()->orderBy('name')->get(['id', 'name']),
            'products'   => Product::query()->where('is_active', true)->orderBy('name')->get(['id', 'name']),
            'categories' => Category::choices(),
            'brands'     => Brand::query()->orderBy('name')->get(['id', 'name']),
            'shop'       => ShopSetting::current(),
            'counterPc'  => DeviceIdentity::isCounter(),
        ]);
    }

    public function show(CompanyScheme $scheme)
    {
        $scheme->load(['supplier', 'product', 'category', 'subcategory', 'brand', 'claims.account:id,name', 'claims.user:id,name']);

        return view('pages.scheme-show', [
            'scheme'    => $scheme,
            'f'         => $this->schemes->figures($scheme),
            'accounts'  => MoneyAccount::query()->where('is_active', true)->orderBy('id')->get(['id', 'name']),
            'shop'      => ShopSetting::current(),
            'counterPc' => DeviceIdentity::isCounter(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->schemes->assertOffice();
        $scheme = CompanyScheme::create($this->validated($request));

        return redirect()->route('schemes.show', $scheme)->with('status', 'Scheme saved. Its claim grows with every sale / purchase in its dates.');
    }

    public function update(Request $request, CompanyScheme $scheme): RedirectResponse
    {
        $this->schemes->assertOffice();
        $scheme->update($this->validated($request));

        return redirect()->route('schemes.show', $scheme)->with('status', 'Scheme updated.');
    }

    public function receive(Request $request, CompanyScheme $scheme): RedirectResponse
    {
        $data = $request->validate([
            'amount'           => ['required', 'numeric', 'gt:0', 'max:9999999999.99'],
            'method'           => ['required', Rule::in(['account', 'supplier'])],
            'money_account_id' => ['nullable', 'integer'],
            'received_on'      => ['nullable', 'date_format:Y-m-d', 'before_or_equal:today'],
            'note'             => ['nullable', 'string', 'max:500'],
        ]);

        $this->schemes->receive($scheme, $data, $request->user()->id);

        return back()->with('status', 'Claim of ' . number_format((float) $data['amount'], 2) . ' recorded.');
    }

    private function validated(Request $request): array
    {
        \App\Models\Subcategory::splitChoice($request);

        $data = $request->validate([
            'name'        => ['required', 'string', 'max:100'],
            'company'     => ['nullable', 'string', 'max:100'],
            'supplier_id' => ['nullable', 'integer', 'exists:suppliers,id'],
            'scope'       => ['required', Rule::in(array_keys(CompanyScheme::SCOPES))],
            'product_id'  => ['nullable', 'required_if:scope,product', 'integer', 'exists:products,id'],
            'category_id' => ['nullable', 'required_if:scope,category', 'integer', 'exists:categories,id'],
            'brand_id'    => ['nullable', 'required_if:scope,brand', 'integer', 'exists:brands,id'],
            'basis'       => ['required', Rule::in(array_keys(CompanyScheme::BASES))],
            'claim_type'  => ['required', Rule::in(array_keys(CompanyScheme::CLAIMS))],
            'claim_value' => ['required', 'numeric', 'gt:0', 'max:9999999'],
            'starts_on'   => ['required', 'date'],
            'ends_on'     => ['required', 'date', 'after_or_equal:starts_on'],
            'note'        => ['nullable', 'string', 'max:500'],
        ], [
            'product_id.required_if'  => 'Choose the product.',
            'category_id.required_if' => 'Choose the category.',
            'brand_id.required_if'    => 'Choose the brand.',
            'ends_on.after_or_equal'  => 'The last day cannot be before the first day.',
        ]);

        if ($data['claim_type'] === 'percent' && (float) $data['claim_value'] > 100) {
            throw \Illuminate\Validation\ValidationException::withMessages(['claim_value' => 'A % claim cannot be more than 100%.']);
        }

        $data['product_id']  = $data['scope'] === 'product' ? $data['product_id'] : null;
        $data['category_id'] = $data['scope'] === 'category' ? $data['category_id'] : null;
        $data['subcategory_id'] = $data['scope'] === 'category' ? $request->input('subcategory_id') : null;
        $data['brand_id']    = $data['scope'] === 'brand' ? $data['brand_id'] : null;
        $data['is_active']   = $request->boolean('is_active');

        return $data;
    }
}
