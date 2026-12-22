<?php

namespace Tests\Feature\Auth;

use App\Mail\OtpCodeMail;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use PragmaRX\Google2FA\Google2FA;

class TwoFactorTest extends AuthTestCase
{
    private const SECRET = 'JBSWY3DPEHPK3PXPJBSWY3DPEHPK3PXP';

    private function withApp(array $extra = []): User
    {
        $user = $this->makeUser();
        $user->forceFill(['authenticator_secret' => self::SECRET, 'authenticator_enabled_at' => now()] + $extra)->save();

        return $user;
    }

    private function appCode(string $secret = self::SECRET): string
    {
        return (new Google2FA)->getCurrentOtp($secret);
    }

    private function wrongAppCode(): string
    {
        $totp = new Google2FA;
        $now = $totp->getTimestamp();
        $near = array_map(fn ($i) => $totp->oathTotp(self::SECRET, $now + $i), range(-2, 3));

        return collect(['000000', '111111', '222222', '333333', '444444', '555555', '666666'])->first(fn ($c) => ! in_array($c, $near, true));
    }

    private function password(): void
    {
        $this->post('/login', ['login' => 'asha', 'password' => self::PASSWORD])->assertRedirect(route('login.otp'));
    }

    // ---- signing in ----

    public function test_email_code_signs_in(): void
    {
        Mail::fake();
        $user = $this->makeUser();
        $this->password();
        $this->get('/login/verify')->assertSee('WhatsApp')->assertSee('Email')->assertDontSee('Authenticator app');

        $this->post('/login/method', ['method' => 'email'])->assertRedirect(route('login.otp'));

        $code = null;
        Mail::assertSent(OtpCodeMail::class, function ($m) use (&$code) {
            $code = $m->code;

            return $m->hasTo('asha@example.test');
        });

        $this->get('/login/verify')->assertSee('as••@example.test')->assertDontSee('asha@example.test');
        $this->post('/login/verify', ['code' => $code])->assertRedirect(route('home'));
        $this->assertAuthenticatedAs($user);
    }

    public function test_a_code_only_works_for_the_method_it_was_sent_by_and_dies_after_sign_in(): void
    {
        Mail::fake();
        $user = $this->makeUser();
        $whatsapp = $this->passPasswordStep($user);
        $this->post('/login/method', ['method' => 'email']);
        $email = Mail::sent(OtpCodeMail::class)->first()->code;

        if ($whatsapp !== $email) {
            $this->post('/login/verify', ['code' => $whatsapp])->assertSessionHasErrors('code');
        }

        // Going back within the cool-down keeps the first WhatsApp code usable.
        $this->post('/login/method', ['method' => 'whatsapp'])->assertSessionHas('warning');
        $this->post('/login/verify', ['code' => $whatsapp])->assertRedirect(route('home'));
        $this->assertDatabaseMissing('otp_codes', ['user_id' => $user->id, 'consumed_at' => null]);
    }

    public function test_app_code_signs_in_without_sending_anything_and_works_once(): void
    {
        $user = $this->withApp();
        $code = $this->appCode();

        $this->password();
        $this->assertSame([], $this->whatsapp->sent);
        $this->get('/login/verify')->assertSee('6-digit code');
        $this->post('/login/verify', ['code' => $code])->assertRedirect(route('home'));
        $this->assertAuthenticatedAs($user);

        $this->post('/logout');
        $this->password();
        $this->post('/login/verify', ['code' => $code])->assertSessionHasErrors('code');
        $this->assertGuest();
    }

    public function test_wrong_app_codes_lock_the_app_for_the_account_even_after_starting_again(): void
    {
        $user = $this->withApp();
        $wrong = $this->wrongAppCode();
        $this->password();

        for ($i = 1; $i < config('otp.app_max_attempts'); $i++) {
            $this->post('/login/verify', ['code' => $wrong])->assertSessionHasErrors('code');
        }
        $this->post('/login/verify', ['code' => $wrong])->assertRedirect(route('login'))->assertSessionHas('danger');

        $this->password();
        $this->post('/login/verify', ['code' => $this->appCode()])->assertRedirect(route('login'));
        $this->assertGuest();

        // WhatsApp is still open to the real owner.
        $this->password();
        $this->post('/login/method', ['method' => 'whatsapp']);
        $this->post('/login/verify', ['code' => $this->whatsapp->lastCode()])->assertRedirect(route('home'));
        $this->assertAuthenticatedAs($user);
    }

    public function test_methods_that_are_off_or_not_set_up_cannot_be_used(): void
    {
        $user = $this->makeUser();
        $user->forceFill(['two_factor_off' => ['email']])->save();
        $this->password();

        foreach (['email', 'app', 'recovery', 'sms'] as $method) {
            $this->post('/login/method', ['method' => $method])->assertSessionHasErrors('method');
        }
    }

    public function test_main_method_is_used_first(): void
    {
        Mail::fake();
        $this->withApp(['two_factor_main' => 'email']);
        $this->password();

        Mail::assertSent(OtpCodeMail::class, 1);
        $this->assertSame([], $this->whatsapp->sent);
    }

    public function test_choosing_a_method_needs_the_password_step(): void
    {
        $this->post('/login/method', ['method' => 'email'])->assertRedirect(route('login'));
    }

    public function test_recovery_code_works_once_and_never_remembers_the_device(): void
    {
        $user = $this->makeUser();
        $user->forceFill(['recovery_codes' => ['ABCDE-FGH23', 'JKMNP-QRS45']])->save();

        $this->password();
        $this->post('/login/method', ['method' => 'recovery']);
        $this->get('/login/verify')->assertSee('Recovery code')->assertDontSee('Remember this device');
        $this->post('/login/verify', ['code' => 'abcdefgh23', 'remember_device' => 1])->assertRedirect(route('home'));
        $this->assertAuthenticatedAs($user);
        $this->assertSame(['JKMNP-QRS45'], $user->fresh()->recovery_codes);
        $this->assertDatabaseCount('trusted_devices', 0);

        $this->post('/logout');
        $this->password();
        $this->post('/login/method', ['method' => 'recovery']);
        $this->post('/login/verify', ['code' => 'ABCDE-FGH23'])->assertSessionHasErrors('code');
        $this->assertGuest();
    }

    // ---- settings ----

    public function test_set_up_the_app(): void
    {
        $user = $this->makeUser();
        $this->actingAs($user);

        $this->post('/account/two-factor/app', ['current_password' => 'wrong'])->assertSessionHas('danger');
        $this->get('/account/security')->assertDontSee('otpauth://', false);

        $this->post('/account/two-factor/app', ['current_password' => self::PASSWORD]);
        $html = $this->get('/account/security')->assertSee('<svg', false)->getContent();
        preg_match('/<code>([A-Z2-7 ]+)<\/code>/', $html, $m);
        $secret = str_replace(' ', '', $m[1]);

        $this->assertFalse($user->fresh()->hasAuthenticator());
        $this->post('/account/two-factor/app/confirm', ['code' => 'abc'])->assertSessionHasErrorsIn('authenticator', ['code']);
        $this->post('/account/two-factor/app/confirm', ['code' => $this->appCode($secret)])->assertSessionHas('success');

        $user->refresh();
        $this->assertTrue($user->hasAuthenticator());
        $this->assertCount(10, $user->recovery_codes);
        $this->get('/account/security')->assertSee('Main method')->assertSee($user->recovery_codes[0]);
        $this->get('/account/security')->assertDontSee($user->recovery_codes[0]);

        // Nothing readable in the database.
        $row = DB::table('users')->find($user->id);
        $this->assertStringNotContainsString($secret, $row->authenticator_secret);
        $this->assertStringNotContainsString($user->recovery_codes[0], $row->recovery_codes);
    }

    public function test_at_least_one_method_stays_on(): void
    {
        $user = $this->makeUser();
        $this->actingAs($user);
        $off = ['on' => 0, 'current_password' => self::PASSWORD];

        $this->patch('/account/two-factor/whatsapp', ['on' => 0, 'current_password' => 'wrong'])->assertSessionHas('danger');
        $this->assertNull($user->fresh()->two_factor_off);

        $this->patch('/account/two-factor/whatsapp', $off)->assertSessionHas('success');
        $this->patch('/account/two-factor/email', $off)->assertSessionHas('warning');
        $this->assertSame(['whatsapp'], $user->fresh()->two_factor_off);

        $this->patch('/account/two-factor/whatsapp', ['on' => 1, 'current_password' => self::PASSWORD]);
        $this->assertSame([], $user->fresh()->two_factor_off);
    }

    public function test_the_app_cannot_be_removed_when_it_is_the_only_method(): void
    {
        $user = $this->withApp(['two_factor_off' => ['whatsapp', 'email']]);
        $this->actingAs($user)->delete('/account/two-factor/app', ['current_password' => self::PASSWORD])->assertSessionHas('warning');
        $this->assertTrue($user->fresh()->hasAuthenticator());

        $user->forceFill(['two_factor_off' => []])->save();
        $this->delete('/account/two-factor/app', ['current_password' => self::PASSWORD])->assertSessionHas('success');
        $this->assertFalse($user->fresh()->hasAuthenticator());
    }

    public function test_make_main_only_accepts_a_method_that_is_on(): void
    {
        $user = $this->makeUser();
        $this->actingAs($user);

        $this->patch('/account/two-factor/main', ['method' => 'app'])->assertSessionHasErrors('method');
        $this->patch('/account/two-factor/main', ['method' => 'email'])->assertSessionHas('success');
        $this->assertSame('email', $user->fresh()->two_factor_main);
    }

    public function test_recovery_codes_need_the_password_and_new_ones_replace_old(): void
    {
        $user = $this->makeUser();
        $user->forceFill(['recovery_codes' => ['ABCDE-FGH23']])->save();
        $this->actingAs($user);

        $this->post('/account/two-factor/recovery-codes/view', ['current_password' => 'wrong'])->assertSessionHas('danger');
        $this->get('/account/security')->assertSee('1 of 10 left')->assertDontSee('ABCDE-FGH23');
        $this->post('/account/two-factor/recovery-codes/view', ['current_password' => self::PASSWORD]);
        $this->get('/account/security')->assertSee('ABCDE-FGH23');

        $this->post('/account/two-factor/recovery-codes', ['current_password' => self::PASSWORD]);
        $this->assertCount(10, $user->fresh()->recovery_codes);
        $this->assertNotContains('ABCDE-FGH23', $user->fresh()->recovery_codes);
    }
}
