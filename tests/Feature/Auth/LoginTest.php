<?php

namespace Tests\Feature\Auth;

use App\Models\AuthLog;
use App\Models\OtpCode;

class LoginTest extends AuthTestCase
{
    public function test_login_page_renders(): void
    {
        $this->get('/login')->assertOk()->assertSee('Welcome back')->assertHeader('X-Frame-Options', 'DENY');
    }

    public function test_wrong_password_is_rejected_without_sending_a_code(): void
    {
        $user = $this->makeUser();

        $this->post('/login', ['login' => 'asha', 'password' => 'nope'])
            ->assertSessionHasErrors(['login' => 'These credentials do not match our records.']);

        $this->assertGuest();
        $this->assertSame([], $this->whatsapp->sent);
        $this->assertDatabaseHas('auth_logs', ['user_id' => $user->id, 'event' => 'login.failed']);
    }

    public function test_unknown_user_gets_the_same_message(): void
    {
        $this->post('/login', ['login' => 'ghost', 'password' => 'whatever'])
            ->assertSessionHasErrors(['login' => 'These credentials do not match our records.']);
    }

    public function test_inactive_or_deleted_users_cannot_sign_in(): void
    {
        $this->makeUser(['active_status' => 1]);

        $this->post('/login', ['login' => 'asha', 'password' => self::PASSWORD])
            ->assertSessionHasErrors('login');

        $this->assertGuest();
        $this->assertSame([], $this->whatsapp->sent);
    }

    public function test_correct_password_sends_a_whatsapp_code_but_does_not_sign_in(): void
    {
        $user = $this->makeUser();

        $code = $this->passPasswordStep($user);

        $this->assertGuest();
        $this->assertSame('919876543210', $this->whatsapp->lastTo());
        $this->assertMatchesRegularExpression('/^[23456789ABCDEFGHJKMNPQRSTUVWXYZ]{4}$/', $code);
        $this->get('/home')->assertRedirect('/login');
    }

    public function test_email_works_as_the_login_identifier(): void
    {
        $user = $this->makeUser();

        $this->post('/login', ['login' => $user->email, 'password' => self::PASSWORD])
            ->assertRedirect(route('login.otp'));
    }

    public function test_code_is_stored_only_as_a_hash(): void
    {
        $code = $this->passPasswordStep($this->makeUser());
        $otp = OtpCode::sole();

        $this->assertNotSame($code, $otp->code_hash);
        $this->assertSame(64, strlen($otp->code_hash));
        $this->assertStringNotContainsString($code, $otp->code_hash);
    }

    public function test_correct_code_signs_the_user_in(): void
    {
        $user = $this->makeUser();
        $code = $this->passPasswordStep($user);

        $this->get('/login/verify')->assertOk()->assertSee('+91 ••••••3210');

        $this->post('/login/verify', ['code' => strtolower($code)])->assertRedirect(route('home'));

        $this->assertAuthenticatedAs($user);
        $this->assertNotNull($user->fresh()->last_login_at);
        $this->assertDatabaseHas('auth_logs', ['user_id' => $user->id, 'event' => 'login.success']);
    }

    public function test_code_is_single_use(): void
    {
        $user = $this->makeUser();
        $code = $this->passPasswordStep($user);
        $this->post('/login/verify', ['code' => $code]);
        $this->post('/logout');

        $this->post('/login', ['login' => 'asha', 'password' => self::PASSWORD]);
        $this->travel(61)->seconds(); // past the resend cool-down, but reuse the OLD code
        $this->post('/login/verify', ['code' => $code])->assertSessionHasErrors('code');
        $this->assertGuest();
    }

    public function test_the_old_hardcoded_backdoor_code_no_longer_works(): void
    {
        $this->passPasswordStep($this->makeUser());

        foreach (['1234', '0000'] as $code) {
            $this->post('/login/verify', ['code' => $code]);
        }

        $this->assertGuest();
    }

    public function test_code_expires(): void
    {
        $code = $this->passPasswordStep($this->makeUser());

        $this->travel(config('otp.ttl') + 1)->minutes();

        // The pending step outlives the code (10 vs 5 min), so we reach the code check.
        $this->post('/login/verify', ['code' => $code])
            ->assertSessionHasErrors(['code' => 'This code has expired. Request a new one.']);
        $this->assertGuest();
    }

    public function test_five_wrong_codes_burn_the_code_and_restart_sign_in(): void
    {
        $user = $this->makeUser();
        $code = $this->passPasswordStep($user);
        $wrong = $code === 'AAAA' ? 'BBBB' : 'AAAA';

        for ($i = 1; $i < config('otp.max_attempts'); $i++) {
            $this->post('/login/verify', ['code' => $wrong])->assertSessionHasErrors('code');
        }

        $this->post('/login/verify', ['code' => $wrong])
            ->assertRedirect(route('login'))
            ->assertSessionHas('danger');

        // Even the right code is useless now.
        $this->post('/login/verify', ['code' => $code])->assertRedirect(route('login'));
        $this->assertGuest();
        $this->assertDatabaseHas('auth_logs', ['user_id' => $user->id, 'event' => 'otp.locked']);
    }

    public function test_resend_respects_the_cooldown_and_replaces_the_old_code(): void
    {
        $user = $this->makeUser();
        $first = $this->passPasswordStep($user);

        $this->post('/login/resend')->assertSessionHas('warning');
        $this->assertCount(1, $this->whatsapp->sent);

        $this->travel(config('otp.resend_cooldown') + 1)->seconds();
        $this->post('/login/resend')->assertSessionHas('success');
        $second = $this->whatsapp->lastCode();
        $this->assertCount(2, $this->whatsapp->sent);

        if ($first !== $second) {
            $this->post('/login/verify', ['code' => $first])->assertSessionHasErrors('code');
        }
        $this->post('/login/verify', ['code' => $second])->assertRedirect(route('home'));
        $this->assertAuthenticatedAs($user);
    }

    public function test_hourly_send_cap(): void
    {
        $user = $this->makeUser();
        $this->passPasswordStep($user);

        for ($i = 1; $i < config('otp.max_sends_per_hour'); $i++) {
            $this->travel(config('otp.resend_cooldown') + 1)->seconds();
            $this->post('/login/resend')->assertSessionHas('success');
        }

        $this->travel(config('otp.resend_cooldown') + 1)->seconds();
        $this->post('/login/resend')->assertSessionHas('warning');
        $this->assertCount(config('otp.max_sends_per_hour'), $this->whatsapp->sent);
    }

    public function test_verify_page_needs_a_pending_sign_in(): void
    {
        $this->get('/login/verify')->assertRedirect(route('login'));
        $this->post('/login/verify', ['code' => 'ABCD'])->assertRedirect(route('login'));
    }

    public function test_pending_sign_in_expires(): void
    {
        $this->passPasswordStep($this->makeUser());
        $this->travel(config('otp.pending_ttl') + 1)->minutes();

        $this->get('/login/verify')->assertRedirect(route('login'));
    }

    public function test_whatsapp_failure_does_not_strand_the_user(): void
    {
        $this->makeUser();
        $this->whatsapp->fail = true;

        // They land on the code page, where another method can be picked.
        $this->post('/login', ['login' => 'asha', 'password' => self::PASSWORD])
            ->assertRedirect(route('login.otp'))->assertSessionHas('danger');

        $this->assertSame(0, OtpCode::count());
        $this->get('/login/verify')->assertOk()->assertSee('Choose how you want to get your code.')->assertDontSee('Verify and continue');
        $this->assertGuest();
    }

    public function test_password_step_is_rate_limited(): void
    {
        $this->makeUser();

        for ($i = 0; $i < 5; $i++) {
            $this->post('/login', ['login' => 'asha', 'password' => 'wrong']);
        }

        $this->post('/login', ['login' => 'asha', 'password' => self::PASSWORD])
            ->assertSessionHas('danger', fn ($m) => str_contains($m, 'Too many attempts'));
        $this->assertSame([], $this->whatsapp->sent);
    }

    public function test_logout_ends_the_session(): void
    {
        $user = $this->makeUser();
        $this->post('/login/verify', ['code' => $this->passPasswordStep($user)]);

        $this->post('/logout')->assertRedirect(route('login'));
        $this->assertGuest();
        $this->assertSame(1, AuthLog::where('event', 'logout')->count());
    }

    public function test_signed_in_users_are_sent_away_from_guest_pages(): void
    {
        $this->actingAs($this->makeUser())->get('/login')->assertRedirect(route('home'));
    }
}
