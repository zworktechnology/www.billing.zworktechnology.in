<?php

namespace Tests\Feature\Admin;

use App\Models\Role;
use App\Models\User;
use Database\Seeders\AccessSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

abstract class AdminTestCase extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(AccessSeeder::class);
    }

    protected function superAdmin(): User
    {
        return User::factory()->create()->assignRole(config('access.super_admin'));
    }

    protected function developer(): User
    {
        return User::factory()->create()->assignRole('Developer');
    }

    /** A user whose only role holds exactly these permissions. */
    protected function userWith(string ...$permissions): User
    {
        $role = Role::create(['name' => 'Role '.uniqid(), 'guard_name' => 'web'])->syncPermissions($permissions);

        return User::factory()->create()->assignRole($role);
    }
}
