<?php

use App\Models\Role;
use Database\Seeders\AccessSeeder;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Customers and vendors ("parties"), and the branches each one is used in. */
    public function up(): void
    {
        Schema::create('parties', function (Blueprint $table) {
            $table->id();
            $table->string('type', 10); // customer | vendor
            $table->unsignedInteger('number'); // shown as CUS-0001 / VEN-0001
            $table->string('kind', 10); // business | individual

            // Personal
            $table->string('name', 120)->nullable();
            $table->string('designation', 100)->nullable();
            $table->string('mobile', 16)->nullable();
            $table->string('whatsapp', 16)->nullable(); // empty: same as mobile
            $table->string('email')->nullable();

            // Business and tax
            $table->string('company_name', 160)->nullable();
            $table->string('gst_treatment', 15);
            $table->string('gstin', 15)->nullable()->index();
            $table->string('pan', 10)->nullable();
            $table->string('udyam_number', 19)->nullable();
            $table->string('website')->nullable();

            // Billing address. The state decides between CGST+SGST and IGST.
            $table->string('address')->nullable();
            $table->string('city', 80)->nullable();
            $table->string('state', 80)->nullable();
            $table->string('pincode', 12)->nullable();
            $table->string('country', 80)->default('India');

            // Payment
            $table->unsignedSmallInteger('payment_days')->default(0);
            $table->decimal('credit_limit', 15, 2)->nullable();
            $table->decimal('tds_percent', 5, 2)->nullable();
            $table->string('bank_holder', 120)->nullable();
            $table->string('bank_name', 120)->nullable();
            $table->text('bank_account')->nullable(); // encrypted
            $table->string('bank_code', 11)->nullable(); // IFSC, or SWIFT outside India
            $table->string('upi_id', 100)->nullable();

            // Other
            $table->text('notes')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['type', 'number']);
        });

        Schema::create('branch_party', function (Blueprint $table) {
            $table->foreignId('branch_id')->constrained()->cascadeOnDelete();
            $table->foreignId('party_id')->constrained()->cascadeOnDelete();
            $table->primary(['branch_id', 'party_id']);
        });

        // The new permissions, also for an Accountant role that was created before them.
        (new AccessSeeder)->run();
        Role::where('name', 'Accountant')->first()?->givePermissionTo([
            'customers.view', 'customers.create', 'customers.update', 'vendors.view', 'vendors.create', 'vendors.update',
        ]);
    }

    public function down(): void
    {
        Schema::dropIfExists('branch_party');
        Schema::dropIfExists('parties');
    }
};
