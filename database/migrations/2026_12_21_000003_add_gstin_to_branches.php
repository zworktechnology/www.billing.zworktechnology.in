<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Not unique: branches in the same state normally share one GSTIN. */
    public function up(): void
    {
        Schema::table('branches', function (Blueprint $table) {
            $table->string('gstin', 15)->nullable()->after('code');
        });
    }

    public function down(): void
    {
        Schema::table('branches', function (Blueprint $table) {
            $table->dropColumn('gstin');
        });
    }
};
