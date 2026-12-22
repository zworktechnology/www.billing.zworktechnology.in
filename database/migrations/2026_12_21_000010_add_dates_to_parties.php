<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('parties', function (Blueprint $table) {
            $table->date('birth_date')->nullable()->after('email');
            $table->date('wedding_date')->nullable()->after('birth_date');
            $table->date('opening_date')->nullable()->after('company_name'); // when the business opened
        });
    }

    public function down(): void
    {
        Schema::table('parties', fn (Blueprint $table) => $table->dropColumn(['birth_date', 'wedding_date', 'opening_date']));
    }
};
