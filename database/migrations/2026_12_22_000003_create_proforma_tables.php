<?php

use App\Models\Role;
use Database\Seeders\AccessSeeder;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Proforma invoices, with or without GST, and their lines. */
    public function up(): void
    {
        Schema::create('proformas', function (Blueprint $table) {
            $table->id();
            $table->string('uid', 16)->unique();
            $table->foreignId('branch_id')->constrained()->restrictOnDelete();
            $table->foreignId('financial_year_id')->constrained()->restrictOnDelete();
            $table->foreignId('party_id')->constrained()->restrictOnDelete();
            $table->foreignId('bank_account_id')->nullable()->constrained()->nullOnDelete();
            $table->string('number', 24)->unique(); // PI-2627-1226-001
            $table->string('month', 4); // 1226
            $table->unsignedSmallInteger('sequence');
            $table->date('invoice_date');
            $table->date('valid_until')->nullable();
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

            $table->unique(['financial_year_id', 'month', 'sequence']);
            $table->index(['branch_id', 'invoice_date']);
        });

        Schema::create('proforma_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('proforma_id')->constrained()->cascadeOnDelete();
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

        Schema::table('bank_accounts', fn (Blueprint $table) => $table->string('upi_number', 10)->nullable()->after('upi_id'));

        (new AccessSeeder)->run();
        Role::where('name', 'Accountant')->first()?->givePermissionTo(['proformas.view', 'proformas.create', 'proformas.update']);
    }

    public function down(): void
    {
        Schema::table('bank_accounts', fn (Blueprint $table) => $table->dropColumn('upi_number'));
        Schema::dropIfExists('proforma_items');
        Schema::dropIfExists('proformas');
    }
};
