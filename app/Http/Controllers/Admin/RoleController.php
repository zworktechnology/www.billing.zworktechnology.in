<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Services\Auth\AuthLogger;
use App\Support\Access;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class RoleController extends Controller implements HasMiddleware
{
    public function __construct(private readonly AuthLogger $log) {}

    public static function middleware(): array
    {
        return [
            new Middleware('permission:roles.view', only: ['index']),
            new Middleware('permission:roles.create', only: ['create', 'store']),
            new Middleware('permission:roles.update', only: ['edit', 'update', 'editMatrix', 'updateMatrix']),
            new Middleware('permission:roles.delete', only: ['destroy']),
        ];
    }

    public function index(): View
    {
        return view('admin.roles.index', $this->matrixData());
    }

    /** The matrix with tick boxes: change every role at once. */
    public function editMatrix(Request $request): View
    {
        return view('admin.roles.matrix', $this->matrixData() + ['grantable' => $this->grantable($request->user())]);
    }

    public function updateMatrix(Request $request): RedirectResponse
    {
        $grantable = $this->grantable($request->user());

        // "complete" is the form's last field: without it part of the form was lost and saving would remove permissions.
        $data = $request->validate([
            'roles' => ['required', 'array'],
            'roles.*' => ['string'],
            'matrix' => ['array'],
            'matrix.*' => ['array'],
            'matrix.*.*' => ['string', Rule::in($grantable->all())],
            'complete' => ['required'],
        ], [
            'matrix.*.*.in' => 'You can only change permissions you have yourself.',
            'complete.required' => 'The form did not arrive completely, so nothing was saved. Try again.',
        ]);

        $changed = 0;

        DB::transaction(function () use ($data, $request, $grantable, &$changed) {
            foreach (Role::with('permissions')->whereIn('uid', $data['roles'])->get() as $role) {
                if (! $this->isLocked($request, $role)) {
                    $changed += (int) $this->setPermissions($request, $role, $data['matrix'][$role->uid] ?? [], $grantable);
                }
            }
        });

        return redirect()->route('admin.roles.index')->with('success', $changed
            ? "Permissions updated for {$changed} ".str('role')->plural($changed).'.'
            : 'Nothing was changed.');
    }

    public function create(Request $request): View
    {
        return $this->form($request, new Role);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request);

        $role = Role::create(['name' => $data['name'], 'guard_name' => 'web']);
        $role->syncPermissions($data['permissions']);
        $this->log->record('role.created', $request->user(), ['role' => $role->name, 'permissions' => count($data['permissions'])]);

        return redirect()->route('admin.roles.index')->with('success', "Role {$role->name} created.");
    }

    public function edit(Request $request, Role $role): View|RedirectResponse
    {
        if ($this->isLocked($request, $role)) {
            return redirect()->route('admin.roles.index')->with('warning', "Only a Developer or Super Admin can change the {$role->name} role.");
        }

        return $this->form($request, $role);
    }

    public function update(Request $request, Role $role): RedirectResponse
    {
        if ($this->isLocked($request, $role)) {
            return redirect()->route('admin.roles.index')->with('warning', "Only a Developer or Super Admin can change the {$role->name} role.");
        }

        $data = $this->validated($request, $role);

        $renamed = ! Access::isBuiltIn($role->name) && $role->name !== $data['name'];

        if ($renamed) {
            $role->update(['name' => $data['name']]);
        }

        if (! $this->setPermissions($request, $role, $data['permissions'], $this->grantable($request->user())) && $renamed) {
            $this->log->record('role.updated', $request->user(), ['role' => $role->name, 'added' => [], 'removed' => []]);
        }

        return redirect()->route('admin.roles.index')->with('success', "Role {$role->name} updated.");
    }

    public function destroy(Request $request, Role $role): RedirectResponse
    {
        if (Access::isBuiltIn($role->name)) {
            return redirect()->route('admin.roles.index')->with('warning', "{$role->name} is a built-in role and can't be deleted.");
        }

        if (($users = $role->users()->count()) > 0) {
            return redirect()->route('admin.roles.index')
                ->with('warning', "Role {$role->name} is assigned to {$users} ".str('user')->plural($users).'. Remove it from them first.');
        }

        $role->delete();
        $this->log->record('role.deleted', $request->user(), ['role' => $role->name]);

        return redirect()->route('admin.roles.index')->with('success', "Role {$role->name} deleted.");
    }

    private function matrixData(): array
    {
        $permissions = Permission::orderBy('name')->get();

        return [
            'roles' => Access::sortRoles(Role::with('permissions:id,name')->withCount('users')->get()),
            'sections' => Access::matrix($permissions),
        ];
    }

    /** Saves a role's permissions. Those the editor may not touch stay as they were, and a top role keeps the ones it always has. Returns whether anything changed. */
    private function setPermissions(Request $request, Role $role, array $wanted, Collection $grantable): bool
    {
        $before = $role->permissions->pluck('name')->all();
        $kept = array_diff($before, $grantable->all());
        $final = array_values(array_unique([...$kept, ...$wanted, ...(Access::isTop($role) ? config('access.always') : [])]));
        $added = array_values(array_diff($final, $before));
        $removed = array_values(array_diff($before, $final));

        if (! $added && ! $removed) {
            return false;
        }

        $role->syncPermissions($final);
        $this->log->record('role.updated', $request->user(), ['role' => $role->name, 'added' => $added, 'removed' => $removed]);

        return true;
    }

    private function form(Request $request, Role $role): View
    {
        return view('admin.roles.form', [
            'role' => $role,
            'groups' => Access::group(Permission::orderBy('name')->get()),
            'selected' => old('permissions', $role->exists ? $role->permissions->pluck('name')->all() : []),
            'grantable' => $this->grantable($request->user()),
        ]);
    }

    private function validated(Request $request, ?Role $role = null): array
    {
        $fixed = $role && Access::isBuiltIn($role->name);
        $request->merge(['name' => $fixed ? $role->name : preg_replace('/\s+/', ' ', trim((string) $request->input('name')))]);
        $grantable = $this->grantable($request->user());

        return $request->validate([
            'name' => [
                'required', 'string', 'min:2', 'max:60', "regex:/^[\pL\pN][\pL\pN .&_-]*$/u",
                function (string $attribute, mixed $value, Closure $fail) use ($fixed) {
                    if (! $fixed && in_array(mb_strtolower($value), array_map('mb_strtolower', array_keys(config('access.roles'))), true)) {
                        $fail('This name is reserved for a built-in role.');
                    }
                },
                Rule::unique('roles', 'name')->where('guard_name', 'web')->ignore($role?->id),
            ],
            'permissions' => ['array'],
            'permissions.*' => ['string', Rule::in($grantable->all())],
        ], [
            'name.regex' => 'Use letters, numbers, spaces, dots, dashes, & or underscores.',
            'permissions.*.in' => 'You can only grant permissions you have yourself.',
        ]) + ['permissions' => []];
    }

    /** A top role may grant anything; everyone else only what they hold themselves. */
    private function grantable(User $user): Collection
    {
        return $user->hasTopRole()
            ? Permission::pluck('name')
            : $user->getAllPermissions()->pluck('name');
    }

    /** Developer and Super Admin are changed only by someone who is one of them. */
    private function isLocked(Request $request, Role $role): bool
    {
        return Access::isTop($role) && ! $request->user()->hasTopRole();
    }
}
