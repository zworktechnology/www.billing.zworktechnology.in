<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Whether a branch files GST returns. Each year keeps its own answer, so earlier
     * years stay right when a branch registers for GST or gives it up.
     */
    public function up(): void
    {
        Schema::table('branches', function (Blueprint $table) {
            $table->boolean('files_gst')->default(true)->after('code');
        });

        Schema::table('financial_years', function (Blueprint $table) {
            $table->boolean('files_gst')->default(true)->after('ends_on');
        });
    }

    public function down(): void
    {
        Schema::table('branches', fn (Blueprint $table) => $table->dropColumn('files_gst'));
        Schema::table('financial_years', fn (Blueprint $table) => $table->dropColumn('files_gst'));
    }
};
