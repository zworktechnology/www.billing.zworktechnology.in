<?php

use Database\Seeders\AccessSeeder;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    /** GST inside expenses, and which returns were filed. Developer and Super Admin get the permissions, other roles keep what they have. */
    public function up(): void
    {
        Schema::table('expenses', function (Blueprint $table) {
            $table->decimal('gst_amount', 12, 2)->nullable()->after('amount');
            $table->string('supplier_gstin', 15)->nullable()->after('gst_amount');
        });

        Schema::create('gst_filings', function (Blueprint $table) {
            $table->id();
            $table->string('uid', 16)->unique();
            $table->string('gstin', 15);
            $table->string('period', 10); // as in GstCalendar
            $table->string('name', 60);
            $table->date('filed_on');
            $table->string('arn', 20)->nullable();
            $table->decimal('tax_paid', 14, 2)->nullable();
            $table->json('figures')->nullable(); // to notice changes made after filing
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['gstin', 'period', 'name']);
        });

        (new AccessSeeder)->run();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        Schema::dropIfExists('gst_filings');
        Schema::table('expenses', fn (Blueprint $table) => $table->dropColumn(['gst_amount', 'supplier_gstin']));
    }
};
