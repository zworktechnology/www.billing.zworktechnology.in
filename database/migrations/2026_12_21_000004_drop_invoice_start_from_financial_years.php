<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Invoice numbers restart at 001 every month, so a year has no first number of its own. */
    public function up(): void
    {
        Schema::table('financial_years', function (Blueprint $table) {
            $table->dropColumn('invoice_start');
        });
    }

    public function down(): void
    {
        Schema::table('financial_years', function (Blueprint $table) {
            $table->unsignedInteger('invoice_start')->default(1);
        });
    }
};
