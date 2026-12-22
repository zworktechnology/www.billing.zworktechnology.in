<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('financial_years', function (Blueprint $table) {
            $table->id();
            $table->string('code', 10)->unique(); // e.g. 2026-27
            $table->date('starts_on');
            $table->date('ends_on')->unique(); // always 31 March, so this also stops two people adding the same year

            // GST settings that can change from one year to the next
            $table->string('gst_scheme', 12)->default('regular'); // regular | composition
            $table->string('gst_filing', 10)->default('monthly'); // monthly | quarterly
            $table->decimal('previous_turnover', 15, 2)->nullable();
            $table->boolean('e_invoicing')->default(false);
            $table->string('lut_arn', 15)->nullable();

            // Invoice numbering starts again every year
            $table->string('invoice_prefix', 5);
            $table->unsignedInteger('invoice_start')->default(1);

            $table->timestamp('closed_at')->nullable();
            $table->foreignId('closed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('financial_years');
    }
};
