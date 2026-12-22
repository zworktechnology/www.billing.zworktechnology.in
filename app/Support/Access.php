<?php

namespace App\Support;

use App\Models\Permission;
use App\Models\Role;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/** Helpers around config/access.php. */
class Access
{
    /** Roles that manage the others: Developer and Super Admin. @return list<string> */
    public static function topRoles(): array
    {
        return array_keys(array_filter(config('access.roles'), fn ($r) => $r['top'] ?? false));
    }

    public static function isTop(Role $role): bool
    {
        return in_array($role->name, self::topRoles(), true);
    }

    /** A top role can't lose these. */
    public static function isFixed(Role $role, string $permission): bool
    {
        return self::isTop($role) && in_array($permission, config('access.always'), true);
    }

    /** The built-in permissions a built-in role starts with. @return list<string> */
    public static function defaults(string $role): array
    {
        return array_values(array_filter(self::systemPermissions(), fn ($p) => self::startsWith($role, $p)));
    }

    /** Whether a built-in role gets this permission when either of them is new. */
    public static function startsWith(string $role, string $permission): bool
    {
        return Str::is(config('access.roles')[$role]['permissions'] ?? [], $permission);
    }

    public static function isBuiltIn(?string $role): bool
    {
        return isset(config('access.roles')[$role]);
    }

    /**
     * Built-in roles in config order, then the others A–Z.
     *
     * @param  Collection<int, Role>  $roles
     * @return Collection<int, Role>
     */
    public static function sortRoles(Collection $roles): Collection
    {
        $order = array_flip(array_keys(config('access.roles')));

        return $roles->sortBy(fn ($r) => [$order[$r->name] ?? PHP_INT_MAX, $r->name])->values();
    }

    /**
     * Rows of the permission matrix, by section.
     *
     * @param  Collection<int, Permission>  $permissions
     * @return Collection<string, list<array{label: string, permissions: list<array{name: string, letter: string, tone: string, label: string, help: string}>}>>
     */
    public static function matrix(Collection $permissions): Collection
    {
        $rows = [];

        foreach (self::group($permissions) as $module => $items) {
            $split = config("access.modules.{$module}.rows", []);
            $section = config("access.modules.{$module}.group", 'Other');

            foreach ($items as $permission) {
                $action = self::action($permission->name);
                $label = $split[$action] ?? self::moduleLabel($module);
                $rows[$section][$label]['label'] = $label;
                $rows[$section][$label]['permissions'][] = ['name' => $permission->name]
                    + self::letter(isset($split[$action]) ? 'view' : $action)
                    + ['help' => config("access.modules.{$module}.actions.{$action}") ?? Str::headline($action)];
            }
        }

        return collect($rows)->map(fn ($section) => array_values($section));
    }

    /** @return array{letter: string, tone: string, label: string} */
    private static function letter(string $action): array
    {
        foreach (config('access.letters') as $letter => $info) {
            if (in_array($action, $info['actions'], true)) {
                return ['letter' => $letter, 'tone' => strtolower($letter), 'label' => $info['label']];
            }
        }

        return ['letter' => mb_strtoupper(mb_substr($action, 0, 1)), 'tone' => 'other', 'label' => Str::headline($action)];
    }

    /** @return list<string> */
    public static function systemPermissions(): array
    {
        return collect(config('access.modules'))
            ->flatMap(fn ($m, $module) => array_map(fn ($a) => "{$module}.{$a}", array_keys($m['actions'])))
            ->values()->all();
    }

    public static function isSystem(string $permission): bool
    {
        return in_array($permission, self::systemPermissions(), true);
    }

    public static function module(string $permission): string
    {
        return Str::before($permission, '.');
    }

    public static function action(string $permission): string
    {
        return Str::contains($permission, '.') ? Str::after($permission, '.') : $permission;
    }

    /** What a permission allows, in words. */
    public static function describe(string $permission): string
    {
        return config('access.modules')[self::module($permission)]['actions'][self::action($permission)]
            ?? self::moduleLabel(self::module($permission)).': '.Str::headline(self::action($permission));
    }

    public static function moduleLabel(string $module): string
    {
        return config("access.modules.{$module}.label") ?? Str::headline($module);
    }

    /**
     * Permissions grouped by module, built-in modules first.
     *
     * @param  Collection<int, Permission>  $permissions
     * @return Collection<string, Collection>
     */
    public static function group(Collection $permissions): Collection
    {
        $order = array_keys(config('access.modules'));

        return $permissions->groupBy(fn ($p) => self::module($p->name))
            ->map(function (Collection $items, string $module) {
                $actions = array_keys(config("access.modules.{$module}.actions", []));

                // Built-in actions in their natural order (view, create, update, delete), then custom ones A–Z.
                return $items->sortBy(fn ($p) => [
                    ($i = array_search(self::action($p->name), $actions, true)) === false ? PHP_INT_MAX : $i,
                    $p->name,
                ])->values();
            })
            ->sortBy(fn ($items, $module) => [array_search($module, $order, true) === false ? 1 : 0, array_search($module, $order, true), $module]);
    }
}
