<?php

use Database\Seeders\AccessSeeder;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Also adds the permissions to delete tax invoices and payment receipts. No role gets them by itself. */
    public function up(): void
    {
        Schema::table('receipts', fn (Blueprint $table) => $table->softDeletes()); // a deleted receipt's number is never given out again
        (new AccessSeeder)->run();
    }

    public function down(): void
    {
        Schema::table('receipts', fn (Blueprint $table) => $table->dropSoftDeletes());
    }
};
