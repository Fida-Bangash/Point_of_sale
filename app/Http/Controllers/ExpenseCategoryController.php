<?php

namespace App\Http\Controllers;

use App\Models\AccountEntry;
use App\Models\ExpenseCategory;
use App\Services\ExpenseService;
use App\Support\DeviceIdentity;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class ExpenseCategoryController extends Controller
{
    public function __construct(private readonly ExpenseService $expenses) {}

    public function index()
    {
        $categories = ExpenseCategory::query()->orderBy('name')->get();
        $used = AccountEntry::query()->where('type', AccountEntry::EXPENSE)
            ->whereIn('category', $categories->pluck('name'))
            ->selectRaw('category, COUNT(*) as n')->groupBy('category')->pluck('n', 'category');

        return view('pages.expense-category', [
            'categories' => $categories,
            'used' => $used,
            'counterPc' => DeviceIdentity::isCounter(),
        ]);
    }

    public function store(Request $request)
    {
        $this->expenses->assertOfficePc();
        $name = $this->name($request);

        ExpenseCategory::createNamed($name);

        return back()->with('success', __('Category added.'));
    }

    /** Rename: only while no expense is filed under the old name (expenses keep the name itself). */
    public function update(Request $request, ExpenseCategory $category)
    {
        $this->expenses->assertOfficePc();
        $name = $this->name($request, $category);

        if ($name !== $category->name && $category->isUsed()) {
            throw ValidationException::withMessages([
                'name' => __('":category" already has expenses, so it cannot be renamed. Switch it off and add a new category instead.', ['category' => $category->name]),
            ]);
        }

        $category->update(['name' => $name]);

        return back()->with('success', __('Category renamed.'));
    }

    public function toggle(ExpenseCategory $category)
    {
        $this->expenses->assertOfficePc();
        $category->update(['is_active' => ! $category->is_active]);

        return back()->with('success', $category->is_active ? __('Category switched on.') : __('Category switched off.'));
    }

    /** Delete: only a category that was never used. A used one is switched off instead. */
    public function destroy(ExpenseCategory $category)
    {
        $this->expenses->assertOfficePc();

        if ($category->isUsed()) {
            throw ValidationException::withMessages([
                'name' => __('":category" already has expenses, so it cannot be deleted. Switch it off instead.', ['category' => $category->name]),
            ]);
        }

        $category->delete();

        return back()->with('success', __('Category deleted.'));
    }

    private function name(Request $request, ?ExpenseCategory $ignore = null): string
    {
        $name = trim((string) $request->validate([
            'name' => ['required', 'string', 'max:100'],
        ])['name']);

        if ($name === '') {
            throw ValidationException::withMessages(['name' => __('Enter a category name.')]);
        }

        $existing = ExpenseCategory::findByName($name);

        if ($existing && $existing->id !== $ignore?->id) {
            throw ValidationException::withMessages(['name' => __('A category called ":existing" already exists.', ['existing' => $existing->name])]);
        }

        return $name;
    }
}
