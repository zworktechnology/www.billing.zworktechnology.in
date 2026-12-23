<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** What a customer still owed from bills made by hand. A payment for it has no invoice. */
    public function up(): void
    {
        Schema::table('parties', function (Blueprint $table) {
            $table->decimal('old_balance', 15, 2)->nullable()->after('tds_percent');
            $table->date('old_balance_date')->nullable()->after('old_balance');
            $table->foreignId('old_balance_branch_id')->nullable()->after('old_balance_date')->constrained('branches')->restrictOnDelete();
        });

        Schema::table('receipt_allocations', fn (Blueprint $table) => $table->unsignedBigInteger('invoice_id')->nullable()->change());
    }

    public function down(): void
    {
        DB::table('receipt_allocations')->whereNull('invoice_id')->delete();
        Schema::table('receipt_allocations', fn (Blueprint $table) => $table->unsignedBigInteger('invoice_id')->nullable(false)->change());
        Schema::table('parties', fn (Blueprint $table) => $table->dropConstrainedForeignId('old_balance_branch_id'));
        Schema::table('parties', fn (Blueprint $table) => $table->dropColumn(['old_balance', 'old_balance_date']));
    }
};
