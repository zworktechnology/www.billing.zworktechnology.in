<?php

namespace Tests\Feature\Admin;

use App\Enums\OtpPurpose;
use App\Models\User;
use App\Models\WhatsAppMessage;
use App\Services\Otp\OtpService;
use App\Services\WhatsApp\OtpSender;
use App\Services\WhatsApp\WhatsAppDeliveryException;
use Illuminate\Support\Facades\File;
use Tests\Feature\Auth\FakeOtpSender;

class LogsTest extends AdminTestCase
{
    private FakeOtpSender $whatsapp;

    protected function setUp(): void
    {
        parent::setUp();
        $this->whatsapp = new FakeOtpSender;
        $this->app->instance(OtpSender::class, $this->whatsapp);
    }

    public function test_every_whatsapp_send_is_logged_without_the_code(): void
    {
        $user = User::factory()->create(['mobile' => '9876543210']);
        $otp = app(OtpService::class);

        $otp->send($user, OtpPurpose::Login, ip: '203.0.113.9');
        $code = $this->whatsapp->lastCode();

        $this->whatsapp->fail = true;
        $this->travel(2)->minutes();
        try {
            $otp->send($user, OtpPurpose::PasswordReset);
        } catch (WhatsAppDeliveryException) {
        }

        $this->assertDatabaseHas('whatsapp_messages', ['user_id' => $user->id, 'purpose' => 'login', 'recipient' => '919876543210', 'status' => 'sent', 'provider_message_id' => 'wamid.fake1', 'ip_address' => '203.0.113.9']);
        $this->assertDatabaseHas('whatsapp_messages', ['purpose' => 'password_reset', 'status' => 'failed', 'http_status' => 400]);
        $this->assertStringContainsString('#131026', WhatsAppMessage::where('status', 'failed')->value('error'));

        foreach (WhatsAppMessage::all() as $row) {
            $this->assertStringNotContainsString($code, json_encode($row->getAttributes()));
        }
    }

    public function test_whatsapp_log_page_lists_and_filters(): void
    {
        $user = User::factory()->create(['name' => 'Asha Raman']);
        WhatsAppMessage::create(['user_id' => $user->id, 'purpose' => 'login', 'recipient' => '919876543210', 'driver' => 'meta', 'status' => 'sent', 'provider_message_id' => 'wamid.ABC']);
        WhatsAppMessage::create(['user_id' => $user->id, 'purpose' => 'password_reset', 'recipient' => '919111111111', 'driver' => 'meta', 'status' => 'failed', 'http_status' => 400, 'error' => 'WhatsApp rejected the message. #131026 Message undeliverable']);

        $admin = $this->superAdmin();
        $this->actingAs($admin)->get('/admin/logs/whatsapp')->assertOk()
            ->assertSee('+91 98765 43210')->assertSee('wamid.ABC')->assertSee('Asha Raman')->assertSee('#131026');
        $this->actingAs($admin)->get('/admin/logs/whatsapp?status=failed')->assertSee('#131026')->assertDontSee('wamid.ABC');
        $this->actingAs($admin)->get('/admin/logs/whatsapp?q=98765')->assertSee('wamid.ABC')->assertDontSee('#131026');
    }

    public function test_application_log_page_reads_hides_codes_and_filters(): void
    {
        $dir = storage_path('logs');
        File::ensureDirectoryExists($dir);
        $file = $dir.'/zz-test-'.uniqid().'.log';
        File::put($file, implode("\n", [
            '[2026-12-10 09:00:00] testing.INFO: [WhatsApp OTP — log driver, NOT SENT] to ****3210: K7QM',
            '[2026-12-10 09:01:00] testing.ERROR: Something broke badly {"exception":"x"}',
            '#0 /app/Foo.php(12): bar()',
            '[2026-12-10 09:02:00] testing.WARNING: Disk almost full',
            '[2026-12-10 09:03:00] testing.INFO: [WhatsApp activation — log driver, NOT SENT] to ****3210: Asha, valid 3 days: http://localhost/activate/'.str_repeat('Zq9', 13).'Z',
            '',
        ]));

        try {
            $admin = $this->developer();
            $name = basename($file);

            $this->actingAs($admin)->get('/admin/logs/application?file='.$name)->assertOk()
                ->assertSee('Something broke badly')->assertSee('#0 /app/Foo.php(12)', false)->assertSee('Disk almost full')
                ->assertSee('NOT SENT] to ****3210: ••••', false)->assertDontSee('K7QM')
                ->assertSee('/activate/••••', false)->assertDontSee(str_repeat('Zq9', 13));

            $this->actingAs($admin)->get('/admin/logs/application?level=error&file='.$name)
                ->assertSee('Something broke badly')->assertDontSee('Disk almost full');

            // Paths outside storage/logs are never read: unknown names fall back to a listed file.
            $this->actingAs($admin)->get('/admin/logs/application?file=../../.env')->assertOk()->assertDontSee('APP_KEY');
        } finally {
            File::delete($file);
        }
    }

    public function test_log_pages_need_their_permissions(): void
    {
        $this->actingAs(User::factory()->create())->get('/admin/logs/whatsapp')->assertForbidden();
        $this->actingAs(User::factory()->create())->get('/admin/logs/application')->assertForbidden();

        $user = $this->userWith('logs.whatsapp');
        $this->actingAs($user)->get('/admin/logs/whatsapp')->assertOk();
        $this->actingAs($user)->get('/admin/logs/application')->assertForbidden();
        $this->actingAs($user)->get('/home')->assertSee('WhatsApp log')->assertDontSee('Application log');
    }
}
