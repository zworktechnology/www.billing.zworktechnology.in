<?php

use App\Models\Expense;
use App\Models\ExpenseCategory;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Day-to-day office costs belong to petty cash; bills like rent and electricity to "Other". */
    private const CATEGORIES = [
        'petty_cash' => ['Tea and snacks', 'Food and meals', 'Drinking water', 'Groceries', 'Stationery', 'Travel and fuel', 'Courier and postage', 'Cleaning', 'Repairs and maintenance', 'Medical', 'Pooja and festivals', 'Miscellaneous'],
        'other' => ['EB bill', 'Rent', 'Phone and internet', 'Software, servers and domains', 'Advertising', 'Office equipment', 'Insurance', 'Memberships and renewals', 'Taxes and government fees', 'Bank charges', 'Miscellaneous'],
    ];

    public function up(): void
    {
        Schema::table('expense_categories', function (Blueprint $table) {
            $table->string('type', 12)->default('petty_cash')->after('uid'); // one of Expense::CATEGORISED
            $table->dropUnique(['name']);
            $table->unique(['type', 'name']);
        });

        Schema::table('expenses', function (Blueprint $table) {
            $table->foreignId('vendor_id')->nullable()->after('party_id')->constrained('parties')->restrictOnDelete();
            $table->string('file', 60)->nullable()->after('reference'); // the bill, kept in private storage
            $table->string('file_name', 160)->nullable()->after('file'); // what it was called when uploaded
            $table->text('description')->nullable()->change();
        });

        $this->sortCategories();
        $this->sortExpenses();
    }

    private function sortCategories(): void
    {
        ExpenseCategory::where('name', 'Electricity, phone and internet')->update(['name' => 'EB bill']);

        foreach (ExpenseCategory::all() as $category) {
            $known = in_array($category->name, self::CATEGORIES['petty_cash'], true) || in_array($category->name, self::CATEGORIES['other'], true);
            // One you added yourself goes where it was used most
            $other = $known
                ? ! in_array($category->name, self::CATEGORIES['petty_cash'], true)
                : $category->expenses()->where('type', 'other')->count() > $category->expenses()->where('type', 'petty_cash')->count();
            $category->update(['type' => $other ? 'other' : 'petty_cash']);
        }

        foreach (self::CATEGORIES as $type => $names) {
            foreach ($names as $name) {
                ExpenseCategory::firstOrCreate(['type' => $type, 'name' => $name]);
            }
        }
    }

    /** Only the type and category change: amounts, dates and accounts stay, so every balance does too. */
    private function sortExpenses(): void
    {
        $phone = ExpenseCategory::firstWhere(['type' => 'other', 'name' => 'Phone and internet']);

        foreach (Expense::with('category')->whereIn('type', ['petty_cash', 'other'])->whereNotNull('expense_category_id')->get() as $expense) {
            $category = $expense->category;

            if ($category->name === 'EB bill' && preg_match('/\b(jio|airtel|bsnl|phone|mobile|recharge|internet|broadband|wi-?fi)\b/i', (string) $expense->description)) {
                $category = $phone;
            }

            if ($category->type === 'other') {
                $expense->type = 'other';
            } elseif ($expense->type === 'other') {
                $category = ExpenseCategory::firstOrCreate(['type' => 'other', 'name' => $category->name]);
            }

            $expense->expense_category_id = $category->id;

            if ($expense->isDirty()) {
                $expense->unsetRelation('category')->save();
                $expense->bankEntry?->update(['details' => $expense->entryFields()['details']]);
            }
        }
    }

    /** Moved expenses stay where they are. */
    public function down(): void
    {
        foreach (ExpenseCategory::orderBy('id')->get()->groupBy('name') as $same) {
            foreach ($same->skip(1) as $double) {
                Expense::where('expense_category_id', $double->id)->update(['expense_category_id' => $same->first()->id]);
                $double->delete();
            }
        }

        Schema::table('expense_categories', function (Blueprint $table) {
            $table->dropUnique(['type', 'name']);
            $table->dropColumn('type');
            $table->unique('name');
        });
        Schema::table('expenses', function (Blueprint $table) {
            $table->dropConstrainedForeignId('vendor_id');
            $table->dropColumn(['file', 'file_name']);
        });
    }
};
