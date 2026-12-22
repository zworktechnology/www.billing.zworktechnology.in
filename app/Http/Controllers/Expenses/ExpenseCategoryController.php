<?php

namespace App\Http\Controllers\Expenses;

use App\Http\Controllers\Controller;
use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Services\Auth\AuthLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class ExpenseCategoryController extends Controller implements HasMiddleware
{
    public function __construct(private readonly AuthLogger $log) {}

    public static function middleware(): array
    {
        return [new Middleware('permission:expenses.update')];
    }

    public function index(): View
    {
        return view('expenses.categories', ['categories' => ExpenseCategory::withCount('expenses')->orderBy('name')->get()->groupBy('type')]);
    }

    public function store(Request $request): RedirectResponse
    {
        $type = $request->validate(['type' => ['required', Rule::in(Expense::CATEGORISED)]])['type'];
        $category = ExpenseCategory::create(['type' => $type, 'name' => $this->name($request, $type)]);
        $this->log->record('expense_category.created', $request->user(), ['name' => $category->name]);

        return redirect()->route('expense-categories.index')->with('success', "{$category->name} added.");
    }

    public function update(Request $request, ExpenseCategory $category): RedirectResponse
    {
        $old = $category->name;
        $category->update(['name' => $this->name($request, $category->type, $category)]);

        if ($category->wasChanged('name')) {
            $this->log->record('expense_category.updated', $request->user(), ['from' => $old, 'name' => $category->name]);
        }

        return redirect()->route('expense-categories.index')->with('success', "{$category->name} saved.");
    }

    public function destroy(Request $request, ExpenseCategory $category): RedirectResponse
    {
        if ($category->expenses()->exists()) {
            return back()->with('warning', "{$category->name} has expenses, so it can't be deleted. You can rename it.");
        }

        $category->delete();
        $this->log->record('expense_category.deleted', $request->user(), ['name' => $category->name]);

        return redirect()->route('expense-categories.index')->with('success', "{$category->name} deleted.");
    }

    private function name(Request $request, string $type, ?ExpenseCategory $category = null): string
    {
        $name = $request->input('name');
        $request->merge(['name' => is_scalar($name) ? preg_replace('/\s+/', ' ', trim((string) $name)) : null]);

        return $request->validateWithBag($category ? $category->uid : $type, [
            'name' => ['required', 'string', 'max:60', Rule::unique('expense_categories')->where('type', $type)->ignore($category?->id)],
        ], ['name.required' => 'Enter a name.', 'name.unique' => 'This category is already there.'])['name'];
    }
}
