<?php

use App\Models\Role;
use Database\Seeders\AccessSeeder;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Tax and non tax invoices with their lines, and the signature a branch prints on them. */
    public function up(): void
    {
        Schema::create('invoices', function (Blueprint $table) {
            $table->id();
            $table->string('uid', 16)->unique();
            $table->string('type', 10); // tax | non_tax
            $table->foreignId('branch_id')->constrained()->restrictOnDelete();
            $table->foreignId('financial_year_id')->constrained()->restrictOnDelete();
            $table->foreignId('party_id')->constrained()->restrictOnDelete();
            $table->foreignId('bank_account_id')->nullable()->constrained()->nullOnDelete();
            $table->string('number', 24)->unique(); // ZW-2627-1226-001
            $table->string('month', 4); // 1226
            $table->unsignedSmallInteger('sequence');
            $table->date('invoice_date');
            $table->date('due_date')->nullable();
            $table->boolean('with_tax');
            $table->boolean('interstate')->default(false); // IGST instead of CGST + SGST
            $table->decimal('amount', 15, 2); // before tax
            $table->decimal('tax', 15, 2);
            $table->decimal('discount', 15, 2)->default(0); // taken off after tax
            $table->decimal('round_off', 4, 2)->default(0);
            $table->decimal('net', 15, 2);
            // Copies, so an invoice already sent never changes when a branch, customer or bank account does.
            $table->json('seller');
            $table->json('buyer');
            $table->text('payment')->nullable(); // encrypted
            $table->text('message')->nullable();
            $table->text('notes')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes(); // a deleted invoice's number is never given out again

            $table->unique(['financial_year_id', 'type', 'month', 'sequence']);
            $table->index(['branch_id', 'type', 'invoice_date']);
        });

        Schema::create('invoice_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('invoice_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('position');
            $table->string('description');
            $table->string('hsn', 8)->nullable();
            $table->decimal('quantity', 8, 2);
            $table->string('unit', 10);
            $table->decimal('rate', 12, 2);
            $table->decimal('tax_rate', 5, 2)->default(0);
            $table->decimal('amount', 15, 2);
            $table->decimal('tax', 15, 2);
        });

        Schema::table('branches', fn (Blueprint $table) => $table->string('signature', 60)->nullable()->after('pincode'));

        (new AccessSeeder)->run();
        Role::where('name', 'Accountant')->first()?->givePermissionTo([
            'tax-invoices.view', 'tax-invoices.create', 'tax-invoices.update',
            'non-tax-invoices.view', 'non-tax-invoices.create', 'non-tax-invoices.update',
        ]);
    }

    public function down(): void
    {
        Schema::table('branches', fn (Blueprint $table) => $table->dropColumn('signature'));
        Schema::dropIfExists('invoice_items');
        Schema::dropIfExists('invoices');
    }
};
