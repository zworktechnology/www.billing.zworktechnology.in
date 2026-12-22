<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** The proforma an invoice was made from. */
    public function up(): void
    {
        Schema::table('invoices', fn (Blueprint $table) => $table->foreignId('proforma_id')->nullable()->after('party_id')->constrained()->nullOnDelete());
    }

    public function down(): void
    {
        Schema::table('invoices', fn (Blueprint $table) => $table->dropConstrainedForeignId('proforma_id'));
    }
};
