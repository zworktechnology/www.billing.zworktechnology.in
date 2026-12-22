<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Support\Facades\Hash;

class AccountTest extends AuthTestCase
{
    private const NEW_PASSWORD = 'Brand-New-Pass-77';

    public function test_signed_in_pages_render(): void
    {
        $user = $this->makeUser();

        $this->actingAs($user)->get('/home')->assertOk()->assertSee('Welcome back')->assertDontSee('Administration');
        $this->actingAs($user)->get('/account/profile')->assertOk()->assertSee('Personal details')->assertSee('Contact details')
            ->assertSee('+91 ••••••3210')->assertDontSee('9876543210');
        $this->actingAs($user)->get('/account/security')->assertOk()->assertSee('Change password')
            ->assertSee('How your account is protected');
        $this->actingAs($user)->get('/account/sessions')->assertOk()->assertSee('Active sessions');
        $this->actingAs($user)->get('/account/activity')->assertOk()->assertSee('Security events');
    }

    public function test_profile_requires_sign_in(): void
    {
        $this->get('/account/profile')->assertRedirect('/login');
    }

    public function test_update_name_and_username(): void
    {
        $user = $this->makeUser();

        $this->actingAs($user)->put('/account/profile', ['name' => "Asha O'Neil", 'username' => 'asha.o'])
            ->assertRedirect(route('account.profile'))
            ->assertSessionHasNoErrors();

        $this->assertSame('asha.o', $user->fresh()->username);
        $this->assertDatabaseHas('auth_logs', ['user_id' => $user->id, 'event' => 'profile.updated']);
    }

    public function test_profile_validation(): void
    {
        $user = $this->makeUser();
        User::factory()->create(['username' => 'taken']);

        $this->actingAs($user)->put('/account/profile', ['name' => '<script>', 'username' => 'taken'])
            ->assertSessionHasErrorsIn('details', ['name', 'username']);

        $this->actingAs($user)->put('/account/profile', ['name' => 'Asha', 'username' => 'has spaces'])
            ->assertSessionHasErrorsIn('details', ['username']);
    }

    public function test_profile_update_cannot_change_mobile_email_or_password(): void
    {
        $user = $this->makeUser();

        $this->actingAs($user)->put('/account/profile', [
            'name' => 'Asha', 'username' => 'asha',
            'mobile' => '9000000000', 'email' => 'evil@example.test', 'password' => 'x', 'active_status' => 1,
        ]);

        $fresh = $user->fresh();
        $this->assertSame('9876543210', $fresh->mobile);
        $this->assertSame('asha@example.test', $fresh->email);
        $this->assertSame(0, (int) $fresh->active_status);
    }

    public function test_change_password_requires_the_current_one(): void
    {
        $user = $this->makeUser();

        $this->actingAs($user)->put('/account/password', [
            'current_password' => 'wrong',
            'password' => self::NEW_PASSWORD,
            'password_confirmation' => self::NEW_PASSWORD,
        ])->assertSessionHasErrorsIn('password', ['current_password']);

        $this->assertTrue(Hash::check(self::PASSWORD, $user->fresh()->password));
    }

    public function test_change_password(): void
    {
        $user = $this->makeUser();

        $this->actingAs($user)->put('/account/password', [
            'current_password' => self::PASSWORD,
            'password' => self::NEW_PASSWORD,
            'password_confirmation' => self::NEW_PASSWORD,
        ])->assertRedirect(route('account.security'))->assertSessionHasNoErrors();

        $user->refresh();
        $this->assertTrue(Hash::check(self::NEW_PASSWORD, $user->password));
        $this->assertNotNull($user->password_changed_at);
        $this->assertAuthenticatedAs($user);
        $this->assertDatabaseHas('auth_logs', ['user_id' => $user->id, 'event' => 'password.changed']);
    }

    public function test_new_password_must_be_strong_and_different(): void
    {
        $user = $this->makeUser();

        $this->actingAs($user)->put('/account/password', [
            'current_password' => self::PASSWORD,
            'password' => self::PASSWORD,
            'password_confirmation' => self::PASSWORD,
        ])->assertSessionHasErrorsIn('password', ['password']);

        $this->actingAs($user)->put('/account/password', [
            'current_password' => self::PASSWORD,
            'password' => 'weakpass',
            'password_confirmation' => 'weakpass',
        ])->assertSessionHasErrorsIn('password', ['password']);
    }

    public function test_temporary_password_must_be_replaced_first(): void
    {
        $user = $this->makeUser();
        $user->forceFill(['force_password_change' => true])->save();

        $this->actingAs($user)->get('/home')->assertRedirect(route('password.force'));
        $this->actingAs($user)->get('/account/profile')->assertRedirect(route('password.force'));
        $this->actingAs($user)->get('/account/set-password')->assertOk()->assertSee('Set your own password');

        $this->actingAs($user)->put('/account/password', [
            'current_password' => self::PASSWORD,
            'password' => self::NEW_PASSWORD,
            'password_confirmation' => self::NEW_PASSWORD,
        ])->assertRedirect(route('home'));

        $this->assertFalse($user->fresh()->force_password_change);
        $this->actingAs($user->fresh())->get('/account/set-password')->assertRedirect(route('home'));
    }
}
