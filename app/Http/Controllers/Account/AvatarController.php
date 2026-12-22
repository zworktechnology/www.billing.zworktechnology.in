<?php

namespace App\Http\Controllers\Account;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\Auth\AuthLogger;
use App\Services\Avatars;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class AvatarController extends Controller
{
    public function __construct(private readonly Avatars $avatars, private readonly AuthLogger $log) {}

    /** Your own picture, or anyone's if you may open the Access page. */
    public function show(Request $request, User $user): Response
    {
        $path = "avatars/{$user->avatar}";
        $allowed = $request->user()->is($user) || $request->user()->can('access.view');

        abort_unless($allowed && $user->avatar && $this->avatars->disk()->exists($path), 404);

        // The address changes with every new picture, so the browser may keep this one.
        return response($this->avatars->disk()->get($path), 200, [
            'Content-Type' => 'image/jpeg',
            'Cache-Control' => 'private, max-age=604800',
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $request->validateWithBag('avatar', [
            'avatar' => ['bail', 'required', 'file', 'max:2048', 'mimes:jpg,jpeg,png,webp', function (string $attribute, mixed $file, Closure $fail) {
                [$width, $height] = @getimagesize($file->getRealPath()) ?: [0, 0];

                if ($width * $height === 0) {
                    $fail('This picture could not be read. Try another one.');
                } elseif ($width * $height > Avatars::MAX_PIXELS) {
                    $fail('This picture is too large. Try a smaller one.');
                }
            }],
        ], [
            'avatar.required' => 'Choose a picture first.',
            'avatar.uploaded' => 'The picture must be smaller than 2 MB.',
            'avatar.max' => 'The picture must be smaller than 2 MB.',
            'avatar.mimes' => 'Use a JPG, PNG or WebP picture.',
        ]);

        if (! $this->avatars->save($request->user(), $request->file('avatar'))) {
            return back()->withErrors(['avatar' => 'This picture could not be saved. Try another one.'], 'avatar');
        }

        $this->log->record('avatar.changed', $request->user());

        return redirect()->route('account.profile')->with('success', 'Profile picture updated.');
    }

    public function destroy(Request $request): RedirectResponse
    {
        if ($request->user()->avatar) {
            $this->avatars->remove($request->user());
            $this->log->record('avatar.removed', $request->user());
        }

        return redirect()->route('account.profile')->with('success', 'Profile picture removed.');
    }
}
