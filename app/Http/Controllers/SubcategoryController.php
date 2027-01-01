<?php

namespace App\Http\Controllers;

use App\Models\Category;
use App\Models\Product;
use App\Models\Subcategory;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class SubcategoryController extends Controller
{
    public function index(Request $request)
    {
        $f = $request->validate(['category' => ['nullable', 'integer'], 'edit' => ['nullable', 'integer']]);

        return view('pages.sub-categories', [
            'categories' => Category::query()->orderBy('name')->get(['id', 'name', 'is_active']),
            'list' => Subcategory::query()->with('category:id,name')->withCount('products')
                ->when($f['category'] ?? null, fn ($q, $id) => $q->where('category_id', $id))
                ->get()->sortBy(fn (Subcategory $s) => mb_strtolower($s->category->name.'|'.$s->name))->values(),
            'category' => isset($f['category']) ? (int) $f['category'] : null,
            'editing' => isset($f['edit']) ? Subcategory::find($f['edit']) : null,
        ]);
    }

    public function store(Request $request)
    {
        $sub = Subcategory::create($this->validated($request));

        // Stay with this category: several sub categories are usually added one after the other
        return redirect()->route('sub-categories', ['category' => $sub->category_id])->with('status', "\"{$sub->name}\" added.");
    }

    public function update(Request $request, Subcategory $subcategory)
    {
        $data = $this->validated($request, $subcategory);

        DB::transaction(function () use ($subcategory, $data) {
            $moved = (int) $data['category_id'] !== (int) $subcategory->category_id;
            $subcategory->update($data);

            // Its products and offers move along: a product is always in the category of its sub category
            if ($moved) {
                foreach ([Product::class, ...Subcategory::RULE_MODELS] as $model) {
                    $model::query()->where('subcategory_id', $subcategory->id)->get()
                        ->each(fn ($m) => $m->update(['category_id' => $data['category_id'], 'subcategory_id' => $subcategory->id]));
                }
            }
        });

        return redirect()->route('sub-categories', ['category' => $subcategory->category_id])->with('status', "\"{$subcategory->name}\" saved.");
    }

    public function destroy(Subcategory $subcategory)
    {
        if ($count = $subcategory->products()->count()) {
            return back()->with('error', __('Cannot delete ":subcategory": :count product(s) use it. Change those products first, or switch it off.', ['subcategory' => $subcategory->name, 'count' => $count]));
        }
        if ($count = $subcategory->ruleCount()) {
            return back()->with('error', __('Cannot delete ":subcategory": :count offer(s), timed price(s) or scheme(s) use it. Change those first.', ['subcategory' => $subcategory->name, 'count' => $count]));
        }

        $subcategory->delete();

        return redirect()->route('sub-categories', ['category' => $subcategory->category_id])->with('status', "\"{$subcategory->name}\" deleted.");
    }

    private function validated(Request $request, ?Subcategory $current = null): array
    {
        $request->merge(['name' => trim((string) $request->name)]);

        $data = $request->validate([
            'category_id' => ['required', 'integer', 'exists:categories,id'],
            'name' => ['required', 'string', 'max:255', function ($attribute, $value, $fail) use ($request, $current) {
                $taken = Subcategory::query()->where('category_id', (int) $request->category_id)
                    ->whereRaw('LOWER(name) = ?', [mb_strtolower($value)])->when($current, fn ($q) => $q->whereKeyNot($current->id))->exists();
                if ($taken) {
                    $fail(__('This category already has a sub category named ":value".', ['value' => $value]));
                }
            }],
        ], ['category_id.required' => __('Choose the category.'), 'name.required' => __('Enter the sub category name.')]);

        return $data + ['is_active' => $request->boolean('is_active')];
    }
}
