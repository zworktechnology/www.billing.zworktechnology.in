<?php

namespace Tests\Feature\Admin;

use App\Models\Branch;
use App\Models\User;

class BranchSwitchTest extends AdminTestCase
{
    public function test_top_bar_shows_the_current_branch_and_falls_back_to_the_first_active_one(): void
    {
        Branch::factory()->create(['name' => 'Zeta Branch']);
        Branch::factory()->create(['name' => 'Alpha Branch']);
        Branch::factory()->create(['name' => 'Closed Branch', 'is_active' => false]);

        $this->actingAs(User::factory()->create())->get('/home')
            ->assertOk()
            ->assertSeeInOrder(['Branch', 'Alpha Branch', 'Switch branch', 'Alpha Branch', 'Zeta Branch'])
            ->assertDontSee('Closed Branch');
    }

    public function test_switching_is_remembered(): void
    {
        $user = User::factory()->create();
        Branch::factory()->create(['name' => 'Alpha Branch']);
        $zeta = Branch::factory()->create(['name' => 'Zeta Branch']);

        $this->actingAs($user)->from('/account/profile')->post('/branch/switch', ['branch' => $zeta->uid])
            ->assertRedirect('/account/profile')->assertSessionHas('success', 'Switched to Zeta Branch.');

        $this->assertSame($zeta->id, $user->fresh()->current_branch_id);
        $this->assertDatabaseHas('auth_logs', ['user_id' => $user->id, 'event' => 'branch.switched']);
        $this->actingAs($user->fresh())->get('/home')->assertSeeInOrder(['Branch', 'Zeta Branch', 'Switch branch']);
    }

    public function test_cannot_switch_to_an_inactive_or_unknown_branch(): void
    {
        $user = User::factory()->create();
        $closed = Branch::factory()->create(['is_active' => false]);

        $this->actingAs($user)->post('/branch/switch', ['branch' => $closed->uid])->assertSessionHas('warning');
        $this->actingAs($user)->post('/branch/switch', ['branch' => '99999'])->assertSessionHas('warning');
        $this->actingAs($user)->post('/branch/switch', ['branch' => ['x']])->assertSessionHasErrors('branch');
        $this->assertNull($user->fresh()->current_branch_id);
    }

    public function test_deactivated_saved_branch_falls_back(): void
    {
        $alpha = Branch::factory()->create(['name' => 'Alpha Branch']);
        $zeta = Branch::factory()->create(['name' => 'Zeta Branch']);
        $user = User::factory()->create(['current_branch_id' => $zeta->id]);
        $zeta->update(['is_active' => false]);

        $this->actingAs($user)->get('/home')->assertSeeInOrder(['Branch', 'Alpha Branch', 'Switch branch']);
    }

    public function test_external_referer_is_not_followed(): void
    {
        $branch = Branch::factory()->create();

        $this->actingAs(User::factory()->create())->from('https://evil.example/x')
            ->post('/branch/switch', ['branch' => $branch->uid])->assertRedirect(route('home'));
    }

    public function test_empty_state_offers_to_add_a_branch_to_those_allowed(): void
    {
        $this->actingAs($this->superAdmin())->get('/home')->assertSee('No active branches yet.')->assertSee('Add a branch');
        $this->actingAs(User::factory()->create())->get('/home')->assertSee('No active branches yet.')->assertDontSee('Add a branch');
    }
}
