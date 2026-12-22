<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Models\Role;
use App\Models\User;
use App\Models\UserInvitation;
use App\Services\Access\Invitations;
use App\Services\Auth\AuthLogger;
use App\Services\Auth\UserSessions;
use App\Support\Access;
use App\Support\Phone;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * ACCESS: invite people (account created switched off, activation link sent on
 * WhatsApp), resend or cancel invites, edit what they can do, suspend/restore.
 */
class AccessController extends Controller implements HasMiddleware
{
    public const STATUSES = ['pending' => 'Pending', 'expired' => 'Link expired', 'active' => 'Active', 'suspended' => 'Suspended'];

    public function __construct(
        private readonly Invitations $invitations,
        private readonly AuthLogger $log,
    ) {}

    public static function middleware(): array
    {
        return [
            new Middleware('permission:access.view', only: ['index']),
            new Middleware('permission:access.create', only: ['create', 'store', 'resend', 'username']),
            new Middleware('permission:access.update', only: ['edit', 'update', 'suspend', 'restore']),
            new Middleware('permission:access.delete', only: ['destroy']),
        ];
    }

    public function index(Request $request): View
    {
        $status = array_key_exists($request->query('status'), self::STATUSES) ? $request->query('status') : null;
        $term = trim((string) $request->query('q'));

        $users = $this->listable()
            ->with(['invitation.inviter:id,name', 'roles:id,name', 'branches:id,name'])
            ->accessStatus($status)
            ->when($term !== '', function ($q) use ($term) {
                $like = '%'.addcslashes($term, '%_\\').'%';
                $q->where(fn ($w) => $w->where('name', 'like', $like)->orWhere('username', 'like', $like)
                    ->orWhere('email', 'like', $like)->orWhere('mobile', 'like', $like)->orWhere('designation', 'like', $like));
            })
            ->orderByRaw('activated_at is null and active_status = 1 desc') // waiting people first
            ->latest('id')
            ->paginate(20)
            ->withQueryString();

        $counts = collect(array_keys(self::STATUSES))->mapWithKeys(fn ($s) => [$s => $this->listable()->accessStatus($s)->count()]);

        return view('admin.access.index', [
            'users' => $users,
            'status' => $status,
            'counts' => $counts->put('all', $this->listable()->count()),
            'templateMissing' => config('services.whatsapp.driver') === 'meta' && blank(config('services.whatsapp.activation_template')),
        ]);
    }

    public function create(): View
    {
        return view('admin.access.form', $this->formData(new User, new UserInvitation(['valid_hours' => UserInvitation::DEFAULT_VALIDITY])));
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request);

        [$user, $error] = $this->invitations->invite($data, $request->user());

        $redirect = redirect()->route('admin.access.index');

        return $error
            ? $redirect->with('warning', "{$user->name} was added, but the WhatsApp message could not be sent ({$error}). Fix the problem and use Resend.")
            : $redirect->with('success', "Access created. {$user->name} will get an activation link on WhatsApp at ".Phone::mask($user->mobile).'.');
    }

    public function edit(Request $request, User $user): View
    {
        $this->guard($request, $user);

        return view('admin.access.form', $this->formData($user, $user->invitation ?? new UserInvitation(['valid_hours' => UserInvitation::DEFAULT_VALIDITY])));
    }

    public function update(Request $request, User $user): RedirectResponse
    {
        $this->guard($request, $user);
        $data = $this->validated($request, $user);
        $waiting = $user->activated_at === null && (int) $user->active_status === 1;

        $user->fill(collect($data)->only($waiting ? ['name', 'designation', 'username', 'email', 'mobile'] : ['name', 'designation', 'username'])->all());
        $changed = array_keys($user->getDirty());
        $user->save();

        // Your own roles are not changed here; roles you may not give are kept as they are.
        if ($request->user()->isNot($user)) {
            $assignable = $this->assignableRoles($request->user())->pluck('name');
            $kept = $user->roles->pluck('name')->diff($assignable);
            $user->syncRoles($kept->merge($data['roles'] ?? [])->unique()->values()->all());
        }
        $user->branches()->sync($data['branches']);

        if ($waiting && $user->invitation) {
            $user->invitation->forceFill(['note' => $data['note'] ?? null, 'valid_hours' => (int) $data['valid_hours']])->save();
        }

        $this->log->record('access.updated', $request->user(), ['user' => $user->username, 'fields' => $changed]);

        $message = "Access for {$user->name} updated.";
        if ($waiting && in_array('mobile', $changed, true)) {
            $message .= ' The WhatsApp number changed: use Resend to send the link to the new number.';
        }

        return redirect()->route('admin.access.index')->with('success', $message);
    }

    public function resend(Request $request, User $user): RedirectResponse
    {
        $this->guard($request, $user);
        $invitation = $user->invitation;

        if (! $invitation || $invitation->accepted_at || $user->activated_at) {
            return back()->with('warning', "{$user->name} has already activated their account.");
        }

        if ($wait = $this->invitations->secondsUntilResend($invitation)) {
            return back()->with('warning', "Please wait {$wait} seconds before sending another link to {$user->name}.");
        }

        $error = $this->invitations->send($invitation, $request->user());

        return $error
            ? back()->with('danger', "The WhatsApp message to {$user->name} could not be sent: {$error}")
            : back()->with('success', "A new activation link is on its way to {$user->name}. Older links no longer work.");
    }

    public function destroy(Request $request, User $user): RedirectResponse
    {
        $this->guard($request, $user);

        if ($user->activated_at !== null || (int) $user->active_status === 0 || ! $user->invitation) {
            return back()->with('warning', 'Only invitations that were never activated can be cancelled. Suspend the account instead.');
        }

        $this->invitations->cancel($user, $request->user());

        return redirect()->route('admin.access.index')->with('success', "Invitation for {$user->name} cancelled.");
    }

    public function suspend(Request $request, User $user, UserSessions $sessions): RedirectResponse
    {
        $this->guard($request, $user);

        if ($request->user()->is($user)) {
            return back()->with('warning', 'You cannot suspend your own access.');
        }

        $user->forceFill(['active_status' => 1])->save();
        $sessions->revoke($user); // signs them out everywhere and forgets remembered devices
        $this->log->record('access.suspended', $request->user(), ['user' => $user->username]);

        return back()->with('success', "{$user->name} has been suspended and signed out everywhere.");
    }

    public function restore(Request $request, User $user): RedirectResponse
    {
        $this->guard($request, $user);

        if ($user->activated_at === null && $user->invitation && ! $user->invitation->accepted_at) {
            return back()->with('warning', "{$user->name} has not activated their account yet. Use Resend instead.");
        }

        $user->forceFill(['active_status' => 0])->save();
        $this->log->record('access.restored', $request->user(), ['user' => $user->username]);

        return back()->with('success', "{$user->name} can sign in again.");
    }

    /** Live username suggestion for the form: GET ?name=…&username=…&ignore=uid */
    public function username(Request $request): JsonResponse
    {
        $request->validate([
            'name' => ['nullable', 'string', 'max:100'],
            'username' => ['nullable', 'string', 'max:30'],
            'ignore' => ['nullable', 'string', 'max:16'],
        ]);

        $ignore = $request->input('ignore');
        $username = (string) $request->input('username');

        return response()->json([
            'suggestion' => Invitations::suggestUsername((string) $request->input('name'), $ignore),
            'available' => $username !== '' ? ! Invitations::usernameTaken($username, $ignore) : null,
        ]);
    }

    /* ---------------------------------------------------------------- */

    private function listable()
    {
        return User::query()->where('deleted', 0);
    }

    /** Only someone with a top role may manage a person with a top role. */
    private function guard(Request $request, User $user): void
    {
        abort_if((int) $user->deleted === 1, 404);

        abort_if($user->hasTopRole() && ! $request->user()->hasTopRole(), 403, 'Only a Developer or Super Admin can change this person.');
    }

    /**
     * Roles the current admin may hand out: someone with a top role may give any role;
     * anyone else only roles whose permissions they hold themselves.
     *
     * @return Collection<int, Role>
     */
    private function assignableRoles(User $by): Collection
    {
        $roles = Access::sortRoles(Role::with('permissions:id,name')->get());

        if ($by->hasTopRole()) {
            return $roles;
        }

        $held = $by->getAllPermissions()->pluck('name');

        return $roles->reject(fn ($r) => Access::isTop($r) || $r->permissions->pluck('name')->diff($held)->isNotEmpty())->values();
    }

    private function formData(User $user, UserInvitation $invitation): array
    {
        return [
            'user' => $user,
            'invitation' => $invitation,
            'roles' => $this->assignableRoles(request()->user()),
            'branches' => Branch::orderBy('name')->get(['id', 'uid', 'name', 'code', 'is_active']),
            'validity' => UserInvitation::VALIDITY,
            'waiting' => ! $user->exists || ($user->activated_at === null && (int) $user->active_status === 1),
            'self' => $user->exists && request()->user()->is($user),
        ];
    }

    private function validated(Request $request, ?User $user = null): array
    {
        $request->merge([
            'name' => preg_replace('/\s+/', ' ', trim((string) $request->input('name'))),
            'username' => mb_strtolower(trim((string) $request->input('username'))),
            'email' => mb_strtolower(trim((string) $request->input('email'))),
            'mobile' => preg_replace('/\D+/', '', (string) $request->input('mobile')),
            'designation' => trim((string) $request->input('designation')) ?: null,
            'note' => trim((string) $request->input('note')) ?: null,
        ]);

        // Strip a leading country code / 0 so "+91 98765 43210" and "098765 43210" both work.
        $mobile = $request->input('mobile');
        if (strlen($mobile) === 12 && str_starts_with($mobile, '91')) {
            $request->merge(['mobile' => substr($mobile, 2)]);
        } elseif (strlen($mobile) === 11 && str_starts_with($mobile, '0')) {
            $request->merge(['mobile' => substr($mobile, 1)]);
        }

        $roleIds = $this->assignableRoles($request->user())->pluck('name')->all();

        $data = $request->validate([
            'name' => ['required', 'string', 'min:2', 'max:100', "regex:/^[\pL\s.'-]+$/u"],
            'designation' => ['nullable', 'string', 'max:100'],
            'username' => ['required', 'string', 'min:3', 'max:30', 'regex:/^[a-z0-9._-]+$/', Rule::unique('users', 'username')->ignore($user?->id)],
            'email' => ['required', 'email:rfc', 'max:255', Rule::unique('users', 'email')->ignore($user?->id)],
            'mobile' => ['required', 'regex:'.Phone::LOCAL_PATTERN, Rule::unique('users', 'mobile')->ignore($user?->id)],
            'note' => ['nullable', 'string', 'max:1000'],
            'valid_hours' => ['required', 'integer', Rule::in(array_keys(UserInvitation::VALIDITY))],
            'roles' => ['nullable', 'array'],
            'roles.*' => ['string', Rule::in($roleIds)],
            'branches' => ['nullable', 'array'],
            'branches.*' => ['string', 'exists:branches,uid'],
        ], [
            'name.regex' => 'Name may contain letters, spaces, dots, apostrophes and hyphens only.',
            'username.regex' => 'Use lowercase letters, numbers, dots, dashes or underscores.',
            'username.unique' => 'This username is already taken.',
            'email.unique' => 'Another account already uses this email.',
            'mobile.regex' => 'Enter a valid 10-digit Indian mobile number.',
            'mobile.unique' => 'Another account already uses this WhatsApp number.',
            'roles.*.in' => 'You cannot give one of the selected roles.',
        ]);

        // The form sends the branches' codes; the rest of the app works with their ids.
        $data['branches'] = Branch::whereIn('uid', $data['branches'] ?? [])->pluck('id')->all();

        return $data;
    }
}
