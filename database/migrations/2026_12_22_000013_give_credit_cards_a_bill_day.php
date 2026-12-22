<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** The day of the month a card's bill is made. The cards added so far are all billed on the 21st. */
    public function up(): void
    {
        Schema::table('bank_accounts', fn (Blueprint $table) => $table->unsignedTinyInteger('bill_day')->nullable()->after('overdraft_limit'));
        DB::table('bank_accounts')->where('type', 'card')->update(['bill_day' => 21]);
    }

    public function down(): void
    {
        Schema::table('bank_accounts', fn (Blueprint $table) => $table->dropColumn('bill_day'));
    }
};
