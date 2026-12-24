<?php

namespace App\Support;

use App\Models\Domain;
use Illuminate\Support\Facades\Auth;

/** The sidebar menu. The path at the top of each page and the permission list use the same section names. */
class Navigation
{
    /** section => [route, icon (without -line or -fill), label, permission(s), other routes that belong to it] */
    private const MENU = [
        '' => [
            ['home', 'ri-dashboard-3', 'Dashboard'],
        ],
        'Sales' => [
            ['customers.index', 'ri-user-star', 'Customers', 'customers.view'],
            ['proformas.index', 'ri-draft', 'Proforma invoices', 'proformas.view'],
            ['tax-invoices.index', 'ri-bill', 'Tax invoices', 'tax-invoices.view'],
            ['non-tax-invoices.index', 'ri-file-text', 'Non tax invoices', 'non-tax-invoices.view'],
            ['payment-receipts.index', 'ri-hand-coin', 'Payment receipts', 'payment-receipts.view'],
            ['domains.index', 'ri-global', 'Domains', 'domains.view'],
        ],
        'Expenses & banking' => [
            ['expenses.index', 'ri-shopping-bag-3', 'Expenses', 'expenses.view', ['expense-categories.*']],
            ['vendors.index', 'ri-store-2', 'Vendors', 'vendors.view'],
            ['banks.index', 'ri-bank', 'Bank accounts', 'banks.view', ['bank-entries.*']],
        ],
        'Reports' => [
            ['gst.index', 'ri-percent', 'GST', 'gst.view'],
            ['performance.index', 'ri-line-chart', 'Performance', 'reports.performance'],
            ['ledger.index', 'ri-book-2', 'Ledger', 'reports.ledger'],
            ['ageing.index', 'ri-hourglass', 'Ageing', 'reports.ageing'],
        ],
        'Administration' => [
            ['admin.branches.index', 'ri-building-2', 'Branches', 'branches.view'],
            ['admin.financial-years.index', 'ri-calendar-2', 'Financial years', 'financial-years.view'],
            ['admin.access.index', 'ri-user-shared', 'Access', 'access.view'],
            ['admin.roles.index', 'ri-shield-user', 'Roles & permissions', ['roles.view', 'permissions.view'], ['admin.permissions.*']],
            ['admin.logs.whatsapp', 'ri-whatsapp', 'WhatsApp log', 'logs.whatsapp'],
            ['admin.logs.application', 'ri-terminal-box', 'Application log', 'logs.application'],
        ],
    ];

    /**
     * Only what this person may open.
     *
     * @return list<array{name: string, items: list<array{url: string, icon: string, label: string, active: bool}>}>
     */
    public static function sections(): array
    {
        $user = Auth::user();
        $sections = [];

        foreach (self::MENU as $name => $menu) {
            $items = [];

            foreach ($menu as $item) {
                [$route, $icon, $label] = $item;

                if (isset($item[3]) && ! $user->canAny((array) $item[3])) {
                    continue;
                }

                // Someone may see permissions but not roles.
                if ($route === 'admin.roles.index' && ! $user->can('roles.view')) {
                    $route = 'admin.permissions.index';
                }

                $active = self::isOpen($item);
                $items[] = ['url' => route($route), 'icon' => $icon.($active ? '-fill' : '-line'), 'label' => $label, 'active' => $active,
                    'count' => $route === 'domains.index' ? Domain::waiting()->count() : 0];
            }

            if ($items) {
                $sections[] = ['name' => $name, 'items' => $items];
            }
        }

        return $sections;
    }

    /** The section of the page that is open. */
    public static function current(): ?string
    {
        if (request()->routeIs('account.*')) {
            return 'Settings';
        }

        foreach (self::MENU as $name => $items) {
            foreach ($items as $item) {
                if (self::isOpen($item)) {
                    return $name ?: null;
                }
            }
        }

        return null;
    }

    /** customers.index also covers customers.create, customers.show and so on. */
    private static function isOpen(array $item): bool
    {
        return request()->routeIs(preg_replace('/\.index$/', '.*', $item[0]), ...$item[4] ?? []);
    }
}
