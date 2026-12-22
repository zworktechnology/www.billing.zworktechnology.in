<?php

namespace App\Providers;

use App\Models\NonTaxInvoice;
use App\Models\Proforma;
use App\Models\TaxInvoice;
use App\Services\CurrentBranch;
use App\Services\WhatsApp\LogOtpSender;
use App\Services\WhatsApp\MetaCloudOtpSender;
use App\Services\WhatsApp\OtpSender;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use LogicException;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->scoped(CurrentBranch::class);

        $this->app->singleton(OtpSender::class, function ($app) {
            $config = $app['config']['services.whatsapp'];

            if ($config['driver'] === 'log') {
                if ($app->isProduction()) {
                    throw new LogicException('WHATSAPP_DRIVER=log is not allowed in production.');
                }

                return new LogOtpSender;
            }

            return new MetaCloudOtpSender($config);
        });
    }

    public function boot(): void
    {
        Password::defaults(function () {
            $rule = Password::min(10)->max(128)->letters()->mixedCase()->numbers()->symbols();

            // Have I Been Pwned check (k-anonymity, only a hash prefix leaves the server).
            return $this->app->isProduction() ? $rule->uncompromised() : $rule;
        });

        // The invoice pages share one controller, which can't name the model it wants.
        Route::model('proforma', Proforma::class);
        Route::model('tax_invoice', TaxInvoice::class);
        Route::model('non_tax_invoice', NonTaxInvoice::class);

        $this->configureRateLimiting();
    }

    private function configureRateLimiting(): void
    {
        $identifier = fn (Request $r) => Str::lower(trim((string) $r->input('login')));

        // Password step: per account+IP and per IP, so one IP can't spray many accounts.
        RateLimiter::for('login', fn (Request $r) => [
            Limit::perMinute(5)->by('login:'.$identifier($r).'|'.$r->ip()),
            Limit::perMinute(20)->by('login-ip:'.$r->ip()),
        ]);

        // Code entry / resend. Each code also has its own 5-attempt limit.
        RateLimiter::for('otp', fn (Request $r) => [
            Limit::perMinute(10)->by('otp:'.$r->session()->getId()),
            Limit::perMinute(30)->by('otp-ip:'.$r->ip()),
        ]);

        RateLimiter::for('forgot-password', fn (Request $r) => [
            Limit::perMinutes(10, 3)->by('forgot:'.$identifier($r).'|'.$r->ip()),
            Limit::perHour(20)->by('forgot-ip:'.$r->ip()),
        ]);

        // Activation links: guessing a 40-character token is hopeless, but keep scanners slow.
        RateLimiter::for('activation', fn (Request $r) => [
            Limit::perMinute(15)->by('activate-ip:'.$r->ip()),
        ]);

        RateLimiter::for('account-security', fn (Request $r) => [
            Limit::perMinute(6)->by('acct:'.($r->user()?->id ?? $r->ip())),
        ]);
    }
}
