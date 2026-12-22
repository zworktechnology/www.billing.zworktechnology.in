<?php

use App\Support\UidColumn;
use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    private const TABLES = ['users', 'branches', 'roles', 'permissions', 'financial_years'];

    /** A random code for links and forms, instead of the id. Dated before the built-in roles, which already need it. */
    public function up(): void
    {
        array_map(UidColumn::addTo(...), self::TABLES);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        array_map(UidColumn::dropFrom(...), self::TABLES);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
