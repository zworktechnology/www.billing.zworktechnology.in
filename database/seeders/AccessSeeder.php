<?php

namespace Database\Seeders;

use App\Models\Permission;
use App\Models\Role;
use App\Support\Access;
use Illuminate\Database\Seeder;
use Spatie\Permission\PermissionRegistrar;

/** Creates the built-in permissions and roles from config/access.php. Safe to re-run: roles that exist keep their permissions; Developer and Super Admin also get the new ones meant for them. */
class AccessSeeder extends Seeder
{
    public function run(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $known = Permission::where('guard_name', 'web')->pluck('name')->all();
        $new = array_values(array_diff(Access::systemPermissions(), $known));

        foreach ($new as $name) {
            Permission::create(['name' => $name, 'guard_name' => 'web']);
        }

        foreach (config('access.roles') as $name => $role) {
            $existing = Role::withCount('permissions')->where('name', $name)->where('guard_name', 'web')->first();

            if (! $existing) {
                Role::create(['name' => $name, 'guard_name' => 'web'])->syncPermissions(Access::defaults($name));
            } elseif (($role['top'] ?? false) && $existing->permissions_count > 0) {
                $existing->givePermissionTo(array_values(array_filter($new, fn ($p) => Access::startsWith($name, $p))));
            }
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
}
