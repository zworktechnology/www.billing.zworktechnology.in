<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** For a bill that was made outside this software: its number, and the day it was marked as paid. */
    public function up(): void
    {
        Schema::table('domain_bills', function (Blueprint $table) {
            $table->string('bill_number', 60)->nullable()->after('invoice_id');
            $table->date('paid_on')->nullable()->after('bill_number');
        });
    }

    public function down(): void
    {
        Schema::table('domain_bills', fn (Blueprint $table) => $table->dropColumn(['bill_number', 'paid_on']));
    }
};
