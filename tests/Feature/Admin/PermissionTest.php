<?php

namespace Tests\Feature\Admin;

use App\Models\Permission;
use App\Models\Role;
use App\Models\User;

class PermissionTest extends AdminTestCase
{
    public function test_lists_permissions_grouped_by_module(): void
    {
        $this->actingAs($this->developer())->get('/admin/permissions')
            ->assertOk()->assertSee('Branches')->assertSee('roles.update')->assertSee('Add permission');
    }

    public function test_add_and_delete_a_custom_permission(): void
    {
        $admin = $this->developer();

        $this->actingAs($admin)->post('/admin/permissions', ['module' => ' Reports ', 'action' => 'Export Data'])
            ->assertSessionHas('success');
        $this->assertDatabaseHas('permissions', ['name' => 'reports.export_data']);
        $this->assertTrue(Role::findByName('Super Admin')->hasPermissionTo('reports.export_data')); // the top roles get new ones
        $this->assertFalse(Role::findByName('Accountant')->hasPermissionTo('reports.export_data'));

        $this->actingAs($admin)->post('/admin/permissions', ['module' => 'reports', 'action' => 'export_data'])
            ->assertSessionHasErrorsIn('permission', ['name']);
        $this->actingAs($admin)->post('/admin/permissions', ['module' => '9bad', 'action' => 'x!'])
            ->assertSessionHasErrorsIn('permission', ['module', 'action']);

        $permission = Permission::findByName('reports.export_data');
        $this->actingAs($admin)->delete("/admin/permissions/{$permission->uid}")->assertSessionHas('success');
        $this->assertDatabaseMissing('permissions', ['name' => 'reports.export_data']);
    }

    public function test_built_in_permissions_cannot_be_deleted(): void
    {
        $permission = Permission::findByName('branches.view');

        $this->actingAs($this->developer())->delete("/admin/permissions/{$permission->uid}")->assertSessionHas('warning');
        $this->assertDatabaseHas('permissions', ['name' => 'branches.view']);
    }

    public function test_the_sidebar_marks_the_open_page_and_the_path_names_its_group(): void
    {
        $this->actingAs($this->developer());
        $marked = fn (string $label) => '/app-nav__link is-active".*?<span>'.preg_quote($label, '/').'<\/span>/s';

        foreach (['/home' => 'Dashboard', '/customers' => 'Customers', '/expenses' => 'Expenses', '/expense-categories' => 'Expenses', '/admin/roles' => 'Roles &amp; permissions', '/admin/permissions' => 'Roles &amp; permissions', '/admin/logs/application' => 'Application log', '/account/profile' => 'Settings'] as $url => $label) {
            $page = $this->get($url)->assertOk()->getContent();
            $this->assertMatchesRegularExpression($marked($label), $page, $url);
            $this->assertSame(1, substr_count($page, 'app-nav__link is-active'), $url);
        }

        $this->get('/customers')->assertSeeInOrder(['aria-label="Breadcrumb"', '<span>Sales</span>'], false);
        $this->get('/admin/branches')->assertSeeInOrder(['aria-label="Breadcrumb"', '<span>Administration</span>'], false);

        // Without the right to see roles, the link goes to the permissions.
        $this->actingAs($this->userWith('permissions.view'))->get('/home')
            ->assertSee('href="'.route('admin.permissions.index').'"', false)->assertDontSee('href="'.route('admin.roles.index').'"', false);
    }

    public function test_sidebar_only_shows_allowed_modules(): void
    {
        $this->actingAs($this->userWith('branches.view'))->get('/home')
            ->assertSee('Administration')->assertSee('Branches')->assertDontSee('href="'.route('admin.roles.index').'"', false);

        $this->actingAs(User::factory()->create())->get('/home')->assertDontSee('Administration');
        $this->actingAs($this->userWith('branches.view'))->get('/admin/permissions')->assertForbidden();
    }

    public function test_the_sidebar_shows_every_page_in_order_with_nothing_folded_away(): void
    {
        $this->actingAs($this->superAdmin())->get('/home')
            ->assertSeeInOrder(['app-nav', 'Dashboard', 'Sales', 'Customers', 'Proforma invoices', 'Tax invoices', 'Non tax invoices', 'Payment receipts',
                'Expenses &amp; banking', 'Expenses', 'Vendors', 'Bank accounts', 'Reports', 'GST', 'Performance', 'Ledger', 'Ageing',
                'Administration', 'Branches', 'Financial years', 'Access', 'Roles &amp; permissions', 'WhatsApp log', 'Application log', 'Settings'], false)
            ->assertDontSee('Collapse menu')->assertDontSee('is-closed', false);
    }
}
