<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** NOV01, NOV02 ...: one count a month for tax and non tax invoices of all branches together. */
    public function up(): void
    {
        Schema::table('invoices', fn (Blueprint $table) => $table->unsignedSmallInteger('project_number')->nullable()->after('sequence'));

        // Invoices made before this get theirs in the order they were made.
        $last = [];
        foreach (DB::table('invoices')->orderBy('id')->get(['id', 'month']) as $invoice) {
            $last[$invoice->month] = ($last[$invoice->month] ?? 0) + 1;
            DB::table('invoices')->where('id', $invoice->id)->update(['project_number' => $last[$invoice->month]]);
        }

        Schema::table('invoices', fn (Blueprint $table) => $table->unique(['month', 'project_number']));
    }

    public function down(): void
    {
        Schema::table('invoices', function (Blueprint $table) {
            $table->dropUnique(['month', 'project_number']);
            $table->dropColumn('project_number');
        });
    }
};
