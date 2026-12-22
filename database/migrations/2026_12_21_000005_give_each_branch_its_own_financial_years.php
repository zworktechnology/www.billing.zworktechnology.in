<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $firstBranch = DB::table('branches')->orderByDesc('is_active')->orderBy('id')->value('id');

        if (! $firstBranch && DB::table('financial_years')->exists()) {
            throw new RuntimeException('Add a branch first: the existing financial years need one to belong to.');
        }

        Schema::table('financial_years', function (Blueprint $table) {
            $table->foreignId('branch_id')->nullable()->after('id')->constrained()->restrictOnDelete();
        });

        // Years added before this change go to the first branch.
        DB::table('financial_years')->update(['branch_id' => $firstBranch]);

        Schema::table('financial_years', function (Blueprint $table) {
            $table->unsignedBigInteger('branch_id')->nullable(false)->change();
            $table->dropUnique(['code']);
            $table->dropUnique(['ends_on']);
            $table->unique(['branch_id', 'code']);
            $table->unique(['branch_id', 'ends_on']);
            // Two branches with one code in the same year would give out the same invoice numbers.
            $table->unique(['ends_on', 'invoice_prefix']);
        });
    }

    public function down(): void
    {
        Schema::table('financial_years', function (Blueprint $table) {
            $table->dropForeign(['branch_id']);
            $table->dropUnique(['branch_id', 'code']);
            $table->dropUnique(['branch_id', 'ends_on']);
            $table->dropUnique(['ends_on', 'invoice_prefix']);
            $table->dropColumn('branch_id');
            $table->unique('code');
            $table->unique('ends_on');
        });
    }
};
