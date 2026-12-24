<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Only where the first version of the domains table was made; it is not created with these any more. */
    public function up(): void
    {
        $columns = array_values(array_filter(['domain_charge', 'server_charge'], fn (string $c) => Schema::hasColumn('domains', $c)));

        if ($columns) {
            Schema::table('domains', fn (Blueprint $table) => $table->dropColumn($columns));
        }
    }

    public function down(): void {}
};
