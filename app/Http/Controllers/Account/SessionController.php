<?php

namespace App\Http\Controllers\Account;

use App\Http\Controllers\Controller;
use App\Services\Auth\AuthLogger;
use App\Services\Auth\SessionRepository;
use App\Services\Auth\TrustedDevices;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;

class SessionController extends Controller
{
    public function __construct(
        private readonly SessionRepository $sessions,
        private readonly AuthLogger $log,
    ) {}

    public function index(Request $request): View
    {
        return view('account.sessions', [
            'supported' => $this->sessions->supported(),
            'sessions' => $this->sessions->forUser($request->user(), $request->session()->getId()),
            'trustedCount' => app(TrustedDevices::class)->count($request->user()),
            'thisTrusted' => app(TrustedDevices::class)->currentIsTrusted($request->user()),
            'rememberDays' => app(TrustedDevices::class)->days(),
        ]);
    }

    public function destroy(Request $request, string $key): RedirectResponse
    {
        $ended = $this->sessions->destroy($request->user(), $key, $request->session()->getId());

        if (! $ended) {
            return back()->with('warning', 'That session has already ended.');
        }

        $this->log->record('session.revoked', $request->user());

        return back()->with('success', 'The device has been signed out.');
    }

    /** Signing out every other device needs the password, like Laravel's logoutOtherDevices(). */
    public function forgetDevices(Request $request, TrustedDevices $trusted): RedirectResponse
    {
        $count = $trusted->forgetAll($request->user());
        $this->log->record('trusted_devices.forgotten', $request->user(), ['count' => $count]);

        return back()->with('success', 'Remembered devices cleared. The sign-in code will be asked again on every browser.');
    }

    public function destroyOthers(Request $request): RedirectResponse
    {
        $request->validateWithBag('sessions', [
            'current_password' => ['required', 'string', 'current_password:web'],
        ], [
            'current_password.current_password' => 'Your password is incorrect.',
        ]);

        $count = $this->sessions->destroyOthers($request->user(), $request->session()->getId());
        $request->user()->forceFill(['remember_token' => Str::random(60)])->saveQuietly();
        app(TrustedDevices::class)->forgetAll($request->user(), keepCurrent: true);
        $this->log->record('session.revoked_others', $request->user(), ['count' => $count]);

        return back()->with('success', $count === 1
            ? '1 other device has been signed out.'
            : "{$count} other devices have been signed out.");
    }
}
