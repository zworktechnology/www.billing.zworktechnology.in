<?php

use App\Models\ExpenseCategory;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    private const NAMES = ['Home and groceries', 'Family', 'Food and outings', 'Shopping', 'Travel and fuel', 'Medical', 'Education', 'Gifts and functions', 'Entertainment', 'Miscellaneous'];

    public function up(): void
    {
        foreach (self::NAMES as $name) {
            ExpenseCategory::firstOrCreate(['type' => 'personal', 'name' => $name]);
        }
    }

    /** Categories in use stay. */
    public function down(): void
    {
        ExpenseCategory::where('type', 'personal')->whereDoesntHave('expenses')->delete();
    }
};
