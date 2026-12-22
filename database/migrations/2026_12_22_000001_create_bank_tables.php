<?php

use App\Models\Role;
use Database\Seeders\AccessSeeder;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Bank accounts (and cash in hand), the branches using them, and the money going in and out. */
    public function up(): void
    {
        Schema::create('bank_accounts', function (Blueprint $table) {
            $table->id();
            $table->string('uid', 16)->unique();
            $table->string('name', 80)->unique();
            $table->string('type', 10); // current | savings | overdraft | cash
            $table->string('bank_name', 120)->nullable();
            $table->string('holder', 120)->nullable();
            $table->text('account_number')->nullable(); // encrypted
            $table->string('ifsc', 11)->nullable();
            $table->string('bank_branch', 120)->nullable();
            $table->string('upi_id', 100)->nullable();
            $table->decimal('overdraft_limit', 15, 2)->nullable();
            // The balance is never stored: it is always opening balance + money in - money out.
            $table->decimal('opening_balance', 15, 2)->default(0);
            $table->date('opening_date');
            $table->text('notes')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('bank_account_branch', function (Blueprint $table) {
            $table->foreignId('bank_account_id')->constrained()->cascadeOnDelete();
            $table->foreignId('branch_id')->constrained()->cascadeOnDelete();
            $table->primary(['bank_account_id', 'branch_id']);
        });

        Schema::create('bank_entries', function (Blueprint $table) {
            $table->id();
            $table->string('uid', 16)->unique();
            $table->foreignId('bank_account_id')->constrained()->restrictOnDelete();
            $table->foreignId('branch_id')->constrained()->restrictOnDelete();
            $table->date('entry_date');
            $table->string('direction', 3); // in | out
            $table->decimal('amount', 15, 2); // always above zero
            $table->string('category', 30);
            $table->string('person', 160)->nullable(); // received from / paid to
            $table->string('method', 20)->nullable();
            $table->string('reference', 80)->nullable();
            $table->string('details')->nullable();
            $table->string('transfer', 16)->nullable()->index(); // the same code on both halves of a transfer
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['bank_account_id', 'entry_date', 'id']);
        });

        // The new permissions, also for an Accountant role that was created before them.
        (new AccessSeeder)->run();
        Role::where('name', 'Accountant')->first()?->givePermissionTo(['banks.view', 'banks.create', 'banks.update', 'bank-entries.create', 'bank-entries.update']);
    }

    public function down(): void
    {
        Schema::dropIfExists('bank_entries');
        Schema::dropIfExists('bank_account_branch');
        Schema::dropIfExists('bank_accounts');
    }
};
