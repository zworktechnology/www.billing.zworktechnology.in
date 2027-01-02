<?php

namespace Tests\Feature\Admin;

use App\Models\Branch;
use App\Models\Role;
use App\Models\User;
use App\Models\UserInvitation;
use App\Models\WhatsAppMessage;
use App\Services\WhatsApp\MetaCloudOtpSender;
use App\Services\WhatsApp\OtpSender;
use Illuminate\Support\Facades\Http;
use Tests\Feature\Auth\FakeOtpSender;

class AccessTest extends AdminTestCase
{
    private FakeOtpSender $whatsapp;

    protected function setUp(): void
    {
        parent::setUp();
        $this->whatsapp = new FakeOtpSender;
        $this->app->instance(OtpSender::class, $this->whatsapp);
    }

    private function form(array $overrides = []): array
    {
        return array_merge([
            'name' => 'Asha Raman',
            'designation' => 'Accounts Executive',
            'username' => 'asha.raman',
            'email' => 'Asha@Example.test',
            'mobile' => '+91 98765 43210',
            'note' => 'Joins accounts on Monday',
            'valid_hours' => '72', // forms send strings
            'roles' => [],
            'branches' => [],
        ], $overrides);
    }

    private function invite(?User $admin = null, array $overrides = []): User
    {
        $this->actingAs($admin ?? $this->superAdmin())->post('/admin/access', $this->form($overrides))
            ->assertRedirect(route('admin.access.index'))->assertSessionHas('success');
        auth()->logout();

        return User::where('username', $overrides['username'] ?? 'asha.raman')->firstOrFail();
    }

    public function test_inviting_creates_a_switched_off_account_and_sends_the_link_on_whatsapp(): void
    {
        $role = Role::create(['name' => 'Accounts', 'guard_name' => 'web']);
        $branch = Branch::factory()->create();

        $user = $this->invite(overrides: ['roles' => ['Accounts'], 'branches' => [$branch->uid]]);

        $this->assertSame('asha@example.test', $user->email);
        $this->assertSame('9876543210', $user->mobile);
        $this->assertSame('Accounts Executive', $user->designation);
        $this->assertSame(1, (int) $user->active_status);
        $this->assertNull($user->activated_at);
        $this->assertFalse($user->canSignIn());
        $this->assertTrue($user->hasRole($role));
        $this->assertEquals([$branch->id], $user->branches->pluck('id')->all());
        $this->assertSame('pending', $user->accessStatus());
        $this->assertSame('Joins accounts on Monday', $user->invitation->note);

        $this->assertCount(1, $this->whatsapp->activations);
        $sent = $this->whatsapp->activations[0];
        $this->assertSame('919876543210', $sent['to']);
        $this->assertSame('Asha Raman', $sent['name']);
        $this->assertSame($user->invitation->inviter->name, $sent['by']);
        $this->assertSame('Accounts', $sent['role']);
        $this->assertSame(3, $sent['days']);
        $this->assertMatchesRegularExpression('/^[A-Za-z0-9]{40}$/', $sent['token']);

        // Only a hash of the token is stored; the WhatsApp log has a row without it.
        $this->assertDatabaseMissing('user_invitations', ['token_hash' => $sent['token']]);
        $this->assertDatabaseHas('whatsapp_messages', ['user_id' => $user->id, 'purpose' => 'account_activation', 'status' => 'sent']);
        $this->assertStringNotContainsString($sent['token'], json_encode(WhatsAppMessage::all()->toArray()));

        // Cannot sign in before activation.
        $this->post('/login', ['login' => 'asha.raman', 'password' => 'anything'])->assertSessionHasErrors();
    }

    public function test_the_activation_message_says_who_added_them_and_as_what(): void
    {
        $admin = User::factory()->create(['name' => 'Meera Nair'])->assignRole('Super Admin');

        $this->invite($admin, ['roles' => ['Client', 'Accountant'], 'valid_hours' => '168']);
        $this->invite($admin, ['username' => 'ravi', 'email' => 'ravi@example.test', 'mobile' => '9876543211', 'valid_hours' => '24', 'designation' => "Sales\tExecutive"]);
        $this->invite($admin, ['username' => 'devi', 'email' => 'devi@example.test', 'mobile' => '9876543212', 'designation' => '']);

        $this->assertSame(['Meera Nair', 'Accountant and Client', 7], $this->said(0));
        $this->assertSame(['Meera Nair', 'Sales Executive', 1], $this->said(1)); // no role: their designation
        $this->assertSame(['Meera Nair', 'a team member', 3], $this->said(2));

        // Someone else sends it again: it still names the person who added them.
        $this->travel(2)->minutes();
        $this->actingAs($this->superAdmin())->post('/admin/access/'.User::where('username', 'ravi')->value('uid').'/resend')->assertSessionHas('success');
        $this->assertSame(['Meera Nair', 'Sales Executive', 1], $this->said(3));
    }

    /** @return array{0: string, 1: string, 2: int} */
    private function said(int $message): array
    {
        $sent = $this->whatsapp->activations[$message];

        return [$sent['by'], $sent['role'], $sent['days']];
    }

    public function test_activation_goes_to_whatsapp_in_the_shape_the_template_expects(): void
    {
        Http::fake(['*' => Http::response(['messages' => [['id' => 'wamid.1']]])]);
        $sender = new MetaCloudOtpSender([
            'api_url' => 'https://graph.example.test/v21.0', 'phone_number_id' => '100', 'access_token' => 'test-token',
            'activation_template' => 'zwork_billing_account_activate', 'activation_language' => 'en_US',
        ]);

        $this->assertSame('wamid.1', $sender->sendActivation('919876543210', 'Asha Raman', 'Meera Nair', 'Accountant', 3, str_repeat('a', 40)));

        Http::assertSent(fn ($request) => $request->url() === 'https://graph.example.test/v21.0/100/messages'
            && $request['to'] === '919876543210'
            && $request['template'] === [
                'name' => 'zwork_billing_account_activate',
                'language' => ['code' => 'en_US'],
                'components' => [
                    ['type' => 'body', 'parameters' => [
                        ['type' => 'text', 'text' => 'Asha Raman'],
                        ['type' => 'text', 'text' => 'Meera Nair'],
                        ['type' => 'text', 'text' => 'Accountant'],
                        ['type' => 'text', 'text' => '3'],
                    ]],
                    ['type' => 'button', 'sub_type' => 'url', 'index' => '0', 'parameters' => [['type' => 'text', 'text' => str_repeat('a', 40)]]],
                ],
            ]);
    }

    public function test_activation_link_sets_the_password_and_switches_the_account_on(): void
    {
        $user = $this->invite();
        $token = $this->whatsapp->activations[0]['token'];

        $this->get("/activate/{$token}")->assertOk()->assertSee('asha.raman')->assertSee('Activate my account');

        $this->post("/activate/{$token}", ['password' => 'short', 'password_confirmation' => 'short'])->assertSessionHasErrors('password');

        $this->post("/activate/{$token}", ['password' => 'Strong-Pass-2026!', 'password_confirmation' => 'Strong-Pass-2026!'])
            ->assertRedirect(route('login'))->assertSessionHas('success');

        $user->refresh();
        $this->assertTrue($user->canSignIn());
        $this->assertNotNull($user->activated_at);
        $this->assertSame('active', $user->accessStatus());
        $this->assertGuest();

        // The link is single-use.
        $this->get("/activate/{$token}")->assertStatus(410);
        $this->post("/activate/{$token}", ['password' => 'Other-Pass-2026!', 'password_confirmation' => 'Other-Pass-2026!'])->assertStatus(410);

        // And sign-in now goes to the WhatsApp code step.
        $this->post('/login', ['login' => 'asha.raman', 'password' => 'Strong-Pass-2026!'])->assertRedirect(route('login.otp'));
    }

    public function test_expired_wrong_or_replaced_links_do_not_work(): void
    {
        $admin = $this->superAdmin();
        $user = $this->invite($admin);
        $first = $this->whatsapp->activations[0]['token'];

        $this->get('/activate/'.str_repeat('a', 40))->assertStatus(410);
        $this->get('/activate/not-a-token')->assertStatus(410);

        // Resend replaces the token.
        $this->travel(2)->minutes();
        $this->actingAs($admin)->post("/admin/access/{$user->uid}/resend")->assertSessionHas('success');
        auth()->logout();
        $second = $this->whatsapp->activations[1]['token'];
        $this->get("/activate/{$first}")->assertStatus(410);
        $this->get("/activate/{$second}")->assertOk();

        $this->travel(73)->hours();
        $this->get("/activate/{$second}")->assertStatus(410);
        $this->assertSame('expired', $user->fresh()->accessStatus());
    }

    public function test_resend_has_a_cooldown(): void
    {
        $admin = $this->superAdmin();
        $user = $this->invite($admin);

        $this->actingAs($admin)->post("/admin/access/{$user->uid}/resend")->assertSessionHas('warning');
        $this->assertCount(1, $this->whatsapp->activations);
    }

    public function test_failed_whatsapp_keeps_the_invite_and_says_so(): void
    {
        $this->whatsapp->fail = true;

        $this->actingAs($this->superAdmin())->post('/admin/access', $this->form())->assertSessionHas('warning');

        $user = User::where('username', 'asha.raman')->first();
        $this->assertNotNull($user);
        $this->assertStringContainsString('#132001', $user->invitation->last_error);
        $this->assertDatabaseHas('whatsapp_messages', ['purpose' => 'account_activation', 'status' => 'failed']);
    }

    public function test_validation_uniqueness_and_username_suggestion(): void
    {
        $admin = $this->superAdmin();
        User::factory()->create(['username' => 'asha.raman', 'email' => 'taken@example.test', 'mobile' => '9123456789']);

        $this->actingAs($admin)->post('/admin/access', $this->form(['email' => 'taken@example.test', 'mobile' => '12345', 'username' => 'Asha Raman!']))
            ->assertSessionHasErrors(['email', 'mobile', 'username']);

        $this->actingAs($admin)->getJson('/admin/access/username?name='.urlencode('Asha Raman').'&username=asha.raman')
            ->assertOk()->assertJson(['suggestion' => 'asha.raman2', 'available' => false]);
        $this->actingAs($admin)->getJson('/admin/access/username?name='.urlencode('Élodie  D\'Souza'))
            ->assertJson(['suggestion' => 'elodie.d.souza']);
    }

    public function test_cannot_give_roles_you_do_not_hold(): void
    {
        $admin = $this->userWith('access.view', 'access.create', 'access.update');
        Role::create(['name' => 'Branch Manager', 'guard_name' => 'web'])->syncPermissions(['branches.view', 'branches.update']);

        $this->actingAs($admin)->get('/admin/access/create')->assertOk()->assertDontSee('Branch Manager')->assertDontSee('Super Admin');
        $this->actingAs($admin)->post('/admin/access', $this->form(['roles' => ['Super Admin']]))->assertSessionHasErrors('roles.0');
        $this->actingAs($admin)->post('/admin/access', $this->form(['roles' => ['Branch Manager']]))->assertSessionHasErrors('roles.0');
        $this->assertSame(0, User::where('username', 'asha.raman')->count());

        // A Super Admin's access cannot be touched by them either.
        $super = $this->superAdmin();
        $this->actingAs($admin)->get("/admin/access/{$super->uid}/edit")->assertForbidden();
    }

    public function test_editing_keeps_roles_the_editor_cannot_give(): void
    {
        $editor = $this->userWith('access.view', 'access.update', 'branches.view');
        $viewer = Role::create(['name' => 'Viewer', 'guard_name' => 'web'])->syncPermissions(['branches.view']);
        $boss = Role::create(['name' => 'Boss', 'guard_name' => 'web'])->syncPermissions(['roles.delete']);
        $target = User::factory()->create()->assignRole($boss);

        $this->actingAs($editor)->put("/admin/access/{$target->uid}", [
            'name' => 'New Name', 'username' => $target->username, 'email' => $target->email, 'mobile' => $target->mobile,
            'valid_hours' => 72, 'roles' => ['Viewer'],
        ])->assertRedirect(route('admin.access.index'));

        $target->refresh();
        $this->assertSame('New Name', $target->name);
        $this->assertEqualsCanonicalizing(['Boss', 'Viewer'], $target->getRoleNames()->all());
    }

    public function test_cancel_suspend_and_restore(): void
    {
        $admin = $this->superAdmin();
        $user = $this->invite($admin);

        $this->actingAs($admin)->delete("/admin/access/{$user->uid}")->assertSessionHas('success');
        $this->assertNull(User::find($user->id));

        $active = User::factory()->create();
        $this->actingAs($admin)->delete("/admin/access/{$active->uid}")->assertSessionHas('warning');
        $this->assertNotNull($active->fresh());

        $this->actingAs($admin)->patch("/admin/access/{$active->uid}/suspend")->assertSessionHas('success');
        $this->assertFalse($active->fresh()->canSignIn());
        $this->assertSame('suspended', $active->fresh()->accessStatus());

        $this->actingAs($admin)->patch("/admin/access/{$active->uid}/restore")->assertSessionHas('success');
        $this->assertTrue($active->fresh()->canSignIn());

        $this->actingAs($admin)->patch("/admin/access/{$admin->uid}/suspend")->assertSessionHas('warning');
        $this->assertTrue($admin->fresh()->canSignIn());
    }

    public function test_list_filters_and_permissions(): void
    {
        $admin = $this->superAdmin();
        $this->invite($admin);
        User::factory()->create(['name' => 'Ravi Kumar']);

        $this->actingAs($admin)->get('/admin/access')->assertOk()->assertSee('Asha Raman')->assertSee('Ravi Kumar')->assertSee('Pending');
        $this->actingAs($admin)->get('/admin/access?status=pending')->assertSee('Asha Raman')->assertDontSee('Ravi Kumar');
        $this->actingAs($admin)->get('/admin/access?q=ravi')->assertSee('Ravi Kumar')->assertDontSee('Asha Raman');

        $this->actingAs(User::factory()->create())->get('/admin/access')->assertForbidden();
        $viewer = $this->userWith('access.view');
        $this->actingAs($viewer)->get('/admin/access')->assertOk()->assertDontSee('Give access');
        $this->actingAs($viewer)->get('/admin/access/create')->assertForbidden();
        $this->actingAs($viewer)->get('/home')->assertSee('Access');
    }

    public function test_signed_in_users_cannot_use_an_activation_link(): void
    {
        $admin = $this->superAdmin();
        $this->invite($admin);
        $token = $this->whatsapp->activations[0]['token'];

        $this->actingAs($admin)->get("/activate/{$token}")->assertStatus(409)->assertSee('Sign out');
        $this->assertNull(UserInvitation::first()->accepted_at);
    }
}
