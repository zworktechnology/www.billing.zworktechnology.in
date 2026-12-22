<?php

use App\Models\Role;
use Database\Seeders\AccessSeeder;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    /** Expenses, and the categories they are sorted into. */
    public function up(): void
    {
        Schema::create('expense_categories', function (Blueprint $table) {
            $table->id();
            $table->string('uid', 16)->unique();
            $table->string('name', 60)->unique();
            $table->timestamps();
        });

        Schema::create('expenses', function (Blueprint $table) {
            $table->id();
            $table->string('uid', 16)->unique();
            $table->string('type', 12); // a key of Expense::TYPES
            $table->foreignId('branch_id')->constrained()->restrictOnDelete();
            $table->foreignId('bank_account_id')->constrained()->restrictOnDelete();
            $table->foreignId('bank_entry_id')->unique()->constrained()->restrictOnDelete(); // the money leaving the account
            $table->foreignId('expense_category_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('party_id')->nullable()->constrained()->restrictOnDelete(); // the customer of a client payment
            $table->date('salary_month')->nullable(); // its first day
            $table->date('expense_date');
            $table->decimal('amount', 15, 2);
            $table->string('paid_to', 160)->nullable();
            $table->string('description')->nullable();
            $table->string('method', 10)->nullable();
            $table->string('reference', 80)->nullable();
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['branch_id', 'expense_date']);
        });

        foreach (['Tea and snacks', 'Stationery', 'Travel and fuel', 'Courier and postage', 'Repairs and maintenance', 'Cleaning', 'Electricity, phone and internet', 'Software, servers and domains', 'Advertising', 'Rent', 'Miscellaneous'] as $name) {
            DB::table('expense_categories')->insert(['uid' => Str::lower(Str::random(16)), 'name' => $name, 'created_at' => now(), 'updated_at' => now()]);
        }

        (new AccessSeeder)->run();
        Role::where('name', 'Accountant')->first()?->givePermissionTo(['expenses.view', 'expenses.create', 'expenses.update']);
    }

    public function down(): void
    {
        Schema::dropIfExists('expenses');
        Schema::dropIfExists('expense_categories');
    }
};
