<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Permission;
use App\Models\Role;
use App\Services\Auth\AuthLogger;
use App\Support\Access;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class PermissionController extends Controller implements HasMiddleware
{
    public function __construct(private readonly AuthLogger $log) {}

    public static function middleware(): array
    {
        return [
            new Middleware('permission:permissions.view', only: ['index']),
            new Middleware('permission:permissions.create', only: ['store']),
            new Middleware('permission:permissions.delete', only: ['destroy']),
        ];
    }

    public function index(): View
    {
        $permissions = Permission::withCount('roles')->orderBy('name')->get();

        return view('admin.permissions.index', [
            'groups' => Access::group($permissions),
            'total' => $permissions->count(),
            'modules' => collect(config('access.modules'))->keys()
                ->merge($permissions->map(fn ($p) => Access::module($p->name)))->unique()->values(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $request->merge([
            'module' => str((string) $request->input('module'))->trim()->lower()->replace([' ', '-'], '_')->toString(),
            'action' => str((string) $request->input('action'))->trim()->lower()->replace([' ', '-'], '_')->toString(),
        ]);
        $request->merge(['name' => $request->input('module').'.'.$request->input('action')]);

        $request->validateWithBag('permission', [
            'module' => ['required', 'string', 'max:40', 'regex:/^[a-z][a-z0-9_]*$/'],
            'action' => ['required', 'string', 'max:40', 'regex:/^[a-z][a-z0-9_]*$/'],
            'name' => [Rule::unique('permissions', 'name')->where('guard_name', 'web')],
        ], [
            'module.regex' => 'Start with a letter; use letters, numbers and underscores.',
            'action.regex' => 'Start with a letter; use letters, numbers and underscores.',
            'name.unique' => 'This permission already exists.',
        ]);

        $permission = Permission::create(['name' => $request->input('name'), 'guard_name' => 'web']);
        $holders = array_values(array_filter(Access::topRoles(), fn ($role) => Access::startsWith($role, $permission->name)));
        Role::whereIn('name', $holders)->get()->each->givePermissionTo($permission);
        $this->log->record('permission.created', $request->user(), ['permission' => $permission->name]);

        return redirect()->route('admin.permissions.index')->with('success', "Permission {$permission->name} created".($holders ? ' and given to '.implode(' and ', $holders) : '').'.');
    }

    public function destroy(Request $request, Permission $permission): RedirectResponse
    {
        if (Access::isSystem($permission->name)) {
            return redirect()->route('admin.permissions.index')->with('warning', "{$permission->name} is built in and can't be deleted.");
        }

        $permission->delete();
        $this->log->record('permission.deleted', $request->user(), ['permission' => $permission->name]);

        return redirect()->route('admin.permissions.index')->with('success', "Permission {$permission->name} deleted.");
    }
}
