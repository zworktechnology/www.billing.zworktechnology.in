<?php

namespace App\Http\Controllers\Account;

use App\Enums\SignInMethod;
use App\Http\Controllers\Controller;
use App\Models\AuthLog;
use App\Services\Auth\Authenticator;
use App\Services\Auth\PendingStep;
use App\Services\Auth\SessionRepository;
use App\Support\Phone;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\View\View;

class SecurityController extends Controller
{
    public function show(Request $request, SessionRepository $sessions, Authenticator $authenticator): View
    {
        $user = $request->user();

        $pending = PendingStep::authenticatorSetup($request->session());
        $setup = null;

        if ($pending->active() && (int) $pending->get('user_id') === $user->id) {
            $secret = Crypt::decryptString($pending->get('secret'));
            $uri = $authenticator->uri($user, $secret);
            $setup = (object) ['key' => trim(chunk_split($secret, 4, ' ')), 'uri' => $uri, 'qr' => $authenticator->qrSvg($uri)];
        }

        return view('account.security', [
            'setup' => $setup,
            'methodsOn' => SignInMethod::availableTo($user),
            'mainMethod' => SignInMethod::defaultFor($user),
            'recoveryCodes' => $user->recovery_codes ?? [],
            'showRecovery' => (bool) $request->session()->get('show_recovery_codes'),
            'user' => $user,
            'maskedMobile' => Phone::mask($user->mobile),
            'sessionCount' => $sessions->supported() ? $sessions->forUser($user, $request->session()->getId())->count() : null,
            'events' => AuthLog::where('user_id', $user->id)
                ->whereIn('event', ['password.changed', 'password.reset', 'mobile.changed', 'email.changed', 'authenticator.enabled', 'authenticator.disabled', 'two_factor.main', 'two_factor.on', 'two_factor.off', 'recovery_codes.created', 'recovery_codes.used', 'session.revoked', 'session.revoked_others', 'otp.locked', 'login.failed'])
                ->latest('id')->limit(5)->get(),
        ]);
    }
}
