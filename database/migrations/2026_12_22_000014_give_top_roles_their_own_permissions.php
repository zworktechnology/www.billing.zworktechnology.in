<?php

use App\Models\Role;
use App\Support\Access;
use Database\Seeders\AccessSeeder;
use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    /** Developer and Super Admin used to pass every check without holding any permission. From now on they need their own. */
    public function up(): void
    {
        (new AccessSeeder)->run();

        foreach (Role::whereIn('name', Access::topRoles())->withCount('permissions')->get() as $role) {
            if ($role->permissions_count === 0) {
                $role->syncPermissions(Access::defaults($role->name));
            }
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void {}
};
