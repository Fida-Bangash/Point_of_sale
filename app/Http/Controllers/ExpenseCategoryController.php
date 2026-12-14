<?php

namespace App\Http\Controllers;

use App\Models\ExpenseCategory;
use App\Services\ExpenseService;
use Illuminate\Http\Request;

class ExpenseCategoryController extends Controller
{
    public function index(ExpenseService $expenses)
    {
        $expenses->importCategories();

        return view('pages.expense-category', [
            'categories' => ExpenseCategory::query()->orderBy('name')->get(),
        ]);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100', 'unique:expense_categories,name'],
        ]);

        ExpenseCategory::create($data + ['is_active' => true]);

        return back()->with('success', 'Category added.');
    }

    public function toggle(ExpenseCategory $category)
    {
        $category->update(['is_active' => ! $category->is_active]);

        return back()->with('success', 'Category updated.');
    }
}