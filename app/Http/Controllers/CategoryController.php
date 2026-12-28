<?php

namespace App\Http\Controllers;

use App\Models\Category;
use Illuminate\Support\Str;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class CategoryController extends Controller
{
    private const MESSAGES = [
        'name.unique' => 'A category named ":input" already exists. Please use a different name.',
        'slug.unique' => 'Another category already uses the slug ":input". Please use a different name or slug.',
    ];

    public function index()
    {
        return view('pages.category-list',[
        'categories' => Category::withCount(['products', 'subcategories'])->orderBy('name')->get(),
        ]);
    }


    public function store(Request $request)
    {
        $this->prepare($request);

        $data = $request->validate([
            'name'       => ['required', 'string', 'max:255','unique:categories,name'],
            'slug'       => ['required', 'string', 'max:255','unique:categories,slug'],
            'is_active'  => ['required', 'boolean'],
        ], self::MESSAGES);

        Category::create($data);

        return back()->with('status','Category created successfully.');
    }

    public function update(Request $request, Category $Category)
    {
        $this->prepare($request);

        $data = $request->validate([
            'name'      => ['required', 'string', 'max:255', Rule::unique('categories', 'name')->ignore($Category->id)],
            'slug'      => ['required', 'string', 'max:255', Rule::unique('categories', 'slug')->ignore($Category->id)],
            'is_active' => ['required', 'boolean'],
        ], self::MESSAGES);

        $Category->update($data);

        return back()->with('status','Category updated successfully.');
    }

    public function destroy(Category $Category)
    {

    $count = $Category->products()->count();
    if($count > 0) {
        return back()->with('error', "Cannot delete \"{$Category->name}\": {$count} product(s) use it. Change or delete those products first.");
    }
    if ($count = $Category->subcategories()->count()) {
        return back()->with('error', "Cannot delete \"{$Category->name}\": it has {$count} sub categor" . ($count === 1 ? 'y' : 'ies') . '. Delete those first.');
    }
        $Category->delete();

        return back()->with('status','Category deleted successfully.');
    }


    private function prepare(Request $request): void
    {
        $name = trim((string) $request->name);

        $request->merge([
            'name' => $name,
            'slug' => Str::slug($request->slug ?: $name),
        ]);
    }

}
