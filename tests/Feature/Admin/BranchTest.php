<?php

namespace Tests\Feature\Admin;

use App\Models\Branch;
use App\Models\User;

class BranchTest extends AdminTestCase
{
    public function test_guests_and_users_without_permission_are_blocked(): void
    {
        $this->get('/admin/branches')->assertRedirect('/login');
        $this->actingAs(User::factory()->create())->get('/admin/branches')->assertForbidden();
    }

    public function test_view_only_user_sees_the_list_but_cannot_change_anything(): void
    {
        $branch = Branch::factory()->create(['name' => 'Madurai Branch']);
        $user = $this->userWith('branches.view');

        $this->actingAs($user)->get('/admin/branches')->assertOk()->assertSee('Madurai Branch')->assertDontSee('New branch');
        $this->actingAs($user)->get('/admin/branches/create')->assertForbidden();
        $this->actingAs($user)->post('/admin/branches', ['name' => 'X', 'code' => 'X'])->assertForbidden();
        $this->actingAs($user)->put("/admin/branches/{$branch->uid}", ['name' => 'Y', 'code' => 'Y'])->assertForbidden();
        $this->actingAs($user)->delete("/admin/branches/{$branch->uid}")->assertForbidden();
        $this->assertDatabaseHas('branches', ['id' => $branch->id, 'name' => 'Madurai Branch']);
    }

    public function test_create_update_and_delete(): void
    {
        $admin = $this->superAdmin();

        $this->actingAs($admin)->post('/admin/branches', [
            'name' => 'Chennai Head Office', 'code' => ' chn-ho ', 'email' => 'CHN@Example.test',
            'phone' => '044 2345 6789', 'city' => 'Chennai', 'state' => 'Tamil Nadu', 'pincode' => '600001', 'is_active' => '1',
        ])->assertRedirect('/admin/branches')->assertSessionHas('success');

        $branch = Branch::where('code', 'CHN-HO')->firstOrFail();
        $this->assertSame('chn@example.test', $branch->email);
        $this->assertTrue($branch->is_active);

        $this->actingAs($admin)->put("/admin/branches/{$branch->uid}", ['name' => 'Chennai HQ', 'code' => 'CHN-HO', 'is_active' => '0'])
            ->assertSessionHas('success');
        $this->assertFalse($branch->fresh()->is_active);
        $this->assertSame('Chennai HQ', $branch->fresh()->name);

        $this->actingAs($admin)->get('/admin/branches?status=inactive')->assertSee('Chennai HQ');
        $this->actingAs($admin)->get('/admin/branches?status=active')->assertDontSee('Chennai HQ');
        $this->actingAs($admin)->get('/admin/branches?q=nomatch')->assertSee('No branches match');

        $this->actingAs($admin)->delete("/admin/branches/{$branch->uid}")->assertSessionHas('success');
        $this->assertDatabaseMissing('branches', ['id' => $branch->id]);
        $this->assertDatabaseHas('auth_logs', ['user_id' => $admin->id, 'event' => 'branch.deleted']);
    }

    public function test_validation(): void
    {
        Branch::factory()->create(['code' => 'TAKEN']);

        $this->actingAs($this->superAdmin())->post('/admin/branches', [
            'name' => '', 'code' => 'taken', 'email' => 'nope', 'pincode' => '12', 'phone' => 'abc',
        ])->assertSessionHasErrors(['name', 'code', 'email', 'pincode', 'phone']);
    }

    public function test_gstin_is_checked_and_saved(): void
    {
        $this->actingAs($this->superAdmin());
        $post = fn (string $code, array $extra) => $this->post('/admin/branches', ['name' => 'Mumbai', 'code' => $code, 'is_active' => 1] + $extra);

        // Wrong check character, wrong shape, unknown state.
        foreach (['27AAPFU0939F1ZA', '27AAPFU0939F1Z', '99AAPFU0939F1ZV', 'HELLO'] as $bad) {
            $post('BAD', ['gstin' => $bad])->assertSessionHasErrors('gstin');
        }
        $post('BAD', ['gstin' => '27AAPFU0939F1ZV', 'state' => 'tamilnadu'])->assertSessionHasErrors('gstin');

        // Typed loosely, and the state is filled in from the number.
        $post('MUM', ['gstin' => ' 27aapfu0939f1zv '])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('branches', ['code' => 'MUM', 'gstin' => '27AAPFU0939F1ZV', 'state' => 'Maharashtra']);

        // Two branches may share a number, and it stays optional.
        $post('PUN', ['gstin' => '27AAPFU0939F1ZV', 'state' => 'Maharashtra'])->assertSessionHasNoErrors();
        $post('NON', ['gstin' => ''])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('branches', ['code' => 'NON', 'gstin' => null, 'state' => null]);

        $this->get('/admin/branches?q=0939F')->assertOk()->assertSee('MUM')->assertSee('27AAPFU0939F1ZV')->assertDontSee('code-tag">NON<', false);
    }
}
