<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\User;
use Tests\Feature\Admin\AdminTestCase;

class ErrorPageTest extends AdminTestCase
{
    public function test_no_access_says_what_is_missing(): void
    {
        $this->actingAs($this->userWith('branches.view'))->get('/tax-invoices')->assertForbidden()
            ->assertSee('have access to this page')->assertSee('Permission needed')->assertSee(config('access.modules.tax-invoices.actions.view'))
            ->assertSee('ask your administrator')->assertSee('app-sidebar', false)
            ->assertDontSee('does not have the right permissions')->assertDontSee('Edit permissions');

        // Someone who can fix it gets a link to do so.
        Role::findByName('Super Admin')->revokePermissionTo('tax-invoices.view');
        $this->actingAs($this->superAdmin())->get('/tax-invoices')->assertForbidden()
            ->assertSee(route('admin.roles.matrix'))->assertDontSee('ask your administrator');
    }

    public function test_a_written_reason_is_shown(): void
    {
        $developer = User::factory()->create()->assignRole('Developer');

        $this->actingAs($this->userWith('access.view', 'access.update'))->get("/admin/access/{$developer->uid}/edit")
            ->assertForbidden()->assertSee('Only a Developer or Super Admin can change this person.');
    }

    public function test_other_errors_have_the_same_page(): void
    {
        $this->get('/no-such-page')->assertNotFound()->assertSee('find this page')->assertSee('Go to the start page')->assertDontSee('app-sidebar', false);
        $this->actingAs($this->superAdmin())->get('/customers/nothing')->assertNotFound()->assertSee('Go to dashboard')->assertSee('app-sidebar', false);

        \Log::spy(); // keeps the made-up error out of the real log
        config(['app.debug' => false]);
        \Route::get('/boom', fn () => throw new \RuntimeException('secret detail'));
        $this->get('/boom')->assertStatus(500)->assertSee('Something went wrong')->assertSee('Try again')->assertDontSee('secret detail');
    }
}
