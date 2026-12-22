<?php

use App\Models\Role;
use Database\Seeders\AccessSeeder;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Payments from customers, and how each one was divided over their bills. */
    public function up(): void
    {
        Schema::create('receipts', function (Blueprint $table) {
            $table->id();
            $table->string('uid', 16)->unique();
            $table->foreignId('branch_id')->constrained()->restrictOnDelete();
            $table->foreignId('financial_year_id')->constrained()->restrictOnDelete();
            $table->foreignId('party_id')->constrained()->restrictOnDelete();
            $table->foreignId('bank_account_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('bank_entry_id')->nullable()->unique()->constrained()->nullOnDelete(); // none once cancelled
            $table->string('number', 24)->unique(); // PR-2627-1226-001
            $table->string('month', 4); // 1226
            $table->unsignedSmallInteger('sequence');
            $table->date('receipt_date');
            $table->decimal('amount', 15, 2);
            $table->string('method', 10);
            $table->string('reference', 80)->nullable();
            $table->text('notes')->nullable();
            // Copies, so a receipt already sent never changes when the branch or customer does.
            $table->json('seller');
            $table->json('buyer');
            $table->timestamp('cancelled_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['financial_year_id', 'month', 'sequence']);
            $table->index(['branch_id', 'receipt_date']);
        });

        Schema::create('receipt_allocations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('receipt_id')->constrained()->cascadeOnDelete();
            $table->foreignId('invoice_id')->constrained()->restrictOnDelete();
            $table->decimal('amount', 15, 2);
            $table->decimal('balance', 15, 2); // left to pay on the bill right after this
            $table->timestamps();
        });

        (new AccessSeeder)->run();
        Role::where('name', 'Accountant')->first()?->givePermissionTo(['payment-receipts.view', 'payment-receipts.create', 'payment-receipts.update']);
    }

    public function down(): void
    {
        Schema::dropIfExists('receipt_allocations');
        Schema::dropIfExists('receipts');
    }
};
