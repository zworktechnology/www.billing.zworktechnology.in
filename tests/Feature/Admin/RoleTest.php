<?php

namespace Tests\Feature\Admin;

use App\Models\Role;
use App\Models\User;
use App\Support\Access;
use Database\Seeders\AccessSeeder;

class RoleTest extends AdminTestCase
{
    public function test_create_role_with_permissions(): void
    {
        $admin = $this->superAdmin();

        $this->actingAs($admin)->get('/admin/roles/create')->assertOk()->assertSee('Branches')->assertSee('branches.view');

        $this->actingAs($admin)->post('/admin/roles', ['name' => 'Branch Manager', 'permissions' => ['branches.view', 'branches.update']])
            ->assertRedirect('/admin/roles');

        $role = Role::findByName('Branch Manager');
        $this->assertEqualsCanonicalizing(['branches.view', 'branches.update'], $role->permissions->pluck('name')->all());

        $user = User::factory()->create()->assignRole($role);
        $this->actingAs($user)->get('/admin/branches')->assertOk();
        $this->actingAs($user)->get('/admin/branches/create')->assertForbidden();
    }

    public function test_top_roles_have_their_own_permissions_and_can_be_changed(): void
    {
        $names = fn (string $role) => Role::findByName($role)->permissions()->pluck('name');
        [$admin, $developer] = [$this->superAdmin(), $this->developer()];

        // Both start with everything, as real permissions.
        $this->assertEqualsCanonicalizing(Access::systemPermissions(), $names('Super Admin')->all());
        $this->assertEqualsCanonicalizing(Access::systemPermissions(), $names('Developer')->all());
        $this->actingAs($developer)->get('/tax-invoices')->assertOk();

        // They change each other and themselves, but always keep what is needed to manage people and roles.
        $role = Role::findByName('Super Admin');
        $this->actingAs($admin)->get("/admin/roles/{$role->uid}/edit")->assertOk()->assertSee('Always on for this role');
        $this->put("/admin/roles/{$role->uid}", ['name' => 'Renamed', 'permissions' => ['logs.application']])->assertSessionHas('success');
        $this->assertEqualsCanonicalizing(['logs.application', 'access.view', 'access.update', 'roles.view', 'roles.update'], $names('Super Admin')->all());
        $this->app->forgetScopedInstances();
        $this->actingAs($admin->fresh())->get('/admin/logs/application')->assertOk();
        $this->get('/tax-invoices')->assertForbidden();
        $this->delete("/admin/roles/{$role->uid}")->assertForbidden();

        // Nobody else may touch them, not even with the right to change roles.
        $this->actingAs($this->userWith('roles.view', 'roles.update', 'roles.delete', 'logs.application'));
        $this->get("/admin/roles/{$role->uid}/edit")->assertRedirect('/admin/roles');
        $this->put("/admin/roles/{$role->uid}", ['name' => 'Super Admin', 'permissions' => []])->assertSessionHas('warning');
        $this->put('/admin/roles/permissions', ['roles' => [$role->uid], 'matrix' => [], 'complete' => 1])->assertSessionHas('success', 'Nothing was changed.');
        $this->delete("/admin/roles/{$role->uid}")->assertSessionHas('warning');
        $this->assertCount(5, $names('Super Admin'));
    }

    public function test_the_upgrade_fills_empty_top_roles_and_later_permissions_reach_them(): void
    {
        $count = fn (string $role) => Role::findByName($role)->permissions()->count();
        $all = $count('Super Admin');
        Role::findByName('Super Admin')->syncPermissions([]);
        Role::findByName('Developer')->syncPermissions(['roles.view']);

        (require database_path('migrations/2026_12_22_000014_give_top_roles_their_own_permissions.php'))->up();
        $this->assertSame([$all, 1], [$count('Super Admin'), $count('Developer')]);

        // A module added in a later version
        config(['access.modules.quotes' => ['label' => 'Quotes', 'group' => 'Sales', 'actions' => ['view' => 'See quotes', 'create' => 'Make quotes']]]);
        $this->seed(AccessSeeder::class);
        $this->assertSame([$all + 2, 3], [$count('Super Admin'), $count('Developer')]);
    }

    public function test_cannot_delete_a_role_that_is_in_use(): void
    {
        $admin = $this->superAdmin();
        $role = Role::create(['name' => 'Clerk', 'guard_name' => 'web']);
        $user = User::factory()->create()->assignRole($role);

        $this->actingAs($admin)->delete("/admin/roles/{$role->uid}")->assertSessionHas('warning');
        $this->assertDatabaseHas('roles', ['id' => $role->id]);

        $user->removeRole($role);
        $this->actingAs($admin)->delete("/admin/roles/{$role->uid}")->assertSessionHas('success');
        $this->assertDatabaseMissing('roles', ['id' => $role->id]);
    }

    public function test_editors_cannot_grant_permissions_they_do_not_have(): void
    {
        $editor = $this->userWith('roles.view', 'roles.update', 'branches.view');
        $editorRole = $editor->roles->first();

        // Trying to give their own role full power is rejected.
        $this->actingAs($editor)->put("/admin/roles/{$editorRole->uid}", [
            'name' => $editorRole->name, 'permissions' => ['roles.view', 'roles.update', 'branches.view', 'permissions.delete'],
        ])->assertSessionHasErrors('permissions.3');
        $this->assertFalse($editor->fresh()->can('permissions.delete'));

        // Permissions the editor doesn't hold are kept untouched on other roles.
        $other = Role::create(['name' => 'Auditor', 'guard_name' => 'web'])->syncPermissions(['permissions.view', 'branches.view']);
        $this->actingAs($editor)->put("/admin/roles/{$other->uid}", ['name' => 'Auditor', 'permissions' => []])->assertSessionHas('success');
        $this->assertEqualsCanonicalizing(['permissions.view'], $other->fresh()->permissions->pluck('name')->all());
    }

    public function test_role_pages_need_permission(): void
    {
        $this->actingAs(User::factory()->create())->get('/admin/roles')->assertForbidden();
        $this->actingAs($this->userWith('roles.view'))->get('/admin/roles/create')->assertForbidden();
    }

    public function test_built_in_roles_are_created_and_shown_in_order(): void
    {
        $this->actingAs($this->superAdmin())->get('/admin/roles')->assertOk()
            ->assertSeeInOrder(['5 roles', 'Developer', 'Super Admin', 'Accountant', 'Client', 'Vendor', 'Permission matrix', 'Financial years', 'WhatsApp log'])
            ->assertSee('Edit permissions');

        $this->assertTrue(Role::findByName('Accountant')->hasPermissionTo('financial-years.close'));
        $this->assertCount(0, Role::findByName('Client')->permissions);
        $this->assertCount(0, Role::findByName('Vendor')->permissions);
    }

    public function test_built_in_roles_come_with_the_database_without_seeding(): void
    {
        Role::query()->delete();
        Role::create(['name' => 'Accountant', 'guard_name' => 'web']);

        (require database_path('migrations/2026_12_21_000008_add_built_in_roles.php'))->up();

        $this->assertEqualsCanonicalizing(['Developer', 'Super Admin', 'Accountant', 'Client', 'Vendor'], Role::pluck('name')->all());
        $this->assertCount(0, Role::findByName('Accountant')->permissions); // an existing role is not touched
    }

    public function test_seeding_again_keeps_changes_made_in_the_panel(): void
    {
        Role::findByName('Accountant')->syncPermissions(['branches.view']);
        $this->seed(AccessSeeder::class);

        $this->assertSame(['branches.view'], Role::findByName('Accountant')->permissions->pluck('name')->all());
        $this->assertSame(5, Role::count());
    }

    public function test_a_developer_opens_the_technical_pages_and_the_others_do_not(): void
    {
        $this->actingAs(User::factory()->create()->assignRole('Developer'));
        foreach (['roles', 'access', 'branches', 'logs/application'] as $page) {
            $this->get("/admin/{$page}")->assertOk();
        }

        $this->actingAs(User::factory()->create()->assignRole('Accountant'))->get('/admin/branches')->assertOk();
        $this->get('/admin/roles')->assertForbidden();
        $this->actingAs(User::factory()->create()->assignRole('Client'))->get('/home')->assertOk()->assertDontSee('Administration');
        $this->get('/admin/branches')->assertForbidden();
    }

    public function test_built_in_roles_cannot_be_renamed_deleted_or_copied(): void
    {
        $this->actingAs($this->superAdmin());
        $role = Role::findByName('Accountant');

        $this->put("/admin/roles/{$role->uid}", ['name' => 'Bookkeeper', 'permissions' => ['branches.view']])->assertSessionHas('success');
        $this->assertSame('Accountant', $role->fresh()->name);
        $this->assertCount(1, $role->fresh()->permissions);

        $this->delete("/admin/roles/{$role->uid}")->assertSessionHas('warning');
        $this->assertModelExists($role);

        $this->post('/admin/roles', ['name' => 'developer'])->assertSessionHasErrors('name');
    }

    public function test_matrix_changes_several_roles_at_once(): void
    {
        $this->actingAs($this->superAdmin());
        [$developer, $accountant, $client, $vendor] = array_map(Role::findByName(...), ['Developer', 'Accountant', 'Client', 'Vendor']);

        $this->get('/admin/roles/permissions')->assertOk()->assertSee('name="matrix['.$client->uid.'][]"', false);
        $this->put('/admin/roles/permissions', [
            'roles' => [$developer->uid, $accountant->uid, $client->uid],
            'matrix' => [$developer->uid => ['branches.view'], $client->uid => ['branches.view']],
            'complete' => 1,
        ])->assertRedirect('/admin/roles')->assertSessionHas('success', 'Permissions updated for 3 roles.');

        $names = fn (Role $r) => $r->fresh()->permissions->pluck('name')->all();
        $this->assertEqualsCanonicalizing(['branches.view', 'access.view', 'access.update', 'roles.view', 'roles.update'], $names($developer));
        $this->assertSame([[], ['branches.view'], []], [$names($accountant), $names($client), $names($vendor)]);
        $this->assertDatabaseHas('auth_logs', ['event' => 'role.updated']);
    }

    public function test_a_cut_off_matrix_form_saves_nothing(): void
    {
        $accountant = Role::findByName('Accountant');
        $before = $accountant->permissions->count();

        $this->actingAs($this->superAdmin())->put('/admin/roles/permissions', ['roles' => [$accountant->uid]])->assertSessionHasErrors('complete');
        $this->assertCount($before, $accountant->fresh()->permissions);
    }

    public function test_matrix_editors_can_only_change_what_they_hold(): void
    {
        $this->actingAs($this->userWith('roles.view', 'roles.update', 'branches.view'));
        $accountant = Role::findByName('Accountant');
        $put = fn (array $permissions) => $this->put('/admin/roles/permissions', ['roles' => [$accountant->uid], 'matrix' => [$accountant->uid => $permissions], 'complete' => 1]);

        $put(['access.delete'])->assertSessionHasErrors("matrix.{$accountant->uid}.0");
        $put([])->assertSessionHas('success');

        $left = $accountant->fresh()->permissions->pluck('name');
        $this->assertFalse($left->contains('branches.view'));
        $this->assertTrue($left->contains('financial-years.close'));

        $this->actingAs($this->userWith('roles.view'))->get('/admin/roles')->assertOk()->assertDontSee('Edit permissions');
        $this->get('/admin/roles/permissions')->assertForbidden();
        $this->put('/admin/roles/permissions')->assertForbidden();
    }

    public function test_only_a_top_role_can_hand_out_or_change_a_top_role(): void
    {
        $developer = User::factory()->create()->assignRole('Developer');
        $this->actingAs($this->userWith('access.view', 'access.create', 'access.update'));

        $this->get('/admin/access/create')->assertOk()->assertDontSee('value="Developer"', false);
        $this->get("/admin/access/{$developer->uid}/edit")->assertForbidden();
        $this->patch("/admin/access/{$developer->uid}/suspend")->assertForbidden();
    }
}
