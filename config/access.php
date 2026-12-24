<?php

return [

    /*
    | Built-in roles, in the order the panel shows them. The seeder creates
    | them; their names are fixed because the code refers to them.
    |  top         – only someone with a top role may give, change or manage a
    |                top role; and they may hand out every permission
    |  permissions – what the role starts with; later changes are made in the panel.
    |                "*" stands for anything: "*.view" is the view action of every module
    */
    'roles' => [
        'Developer' => ['top' => true, 'color' => '#18181b', 'about' => 'Builds and looks after the software.', 'permissions' => ['*']],
        'Super Admin' => ['top' => true, 'color' => '#2b3490', 'about' => 'Runs the business and manages everyone.', 'permissions' => ['*']],
        'Accountant' => ['color' => '#7a4a16', 'about' => 'Handles billing, accounts and GST.', 'permissions' => [
            'proformas.view', 'proformas.create', 'proformas.update', 'proformas.cancel', 'proformas.download',
            'tax-invoices.view', 'tax-invoices.create', 'tax-invoices.update', 'tax-invoices.cancel', 'tax-invoices.download',
            'non-tax-invoices.view', 'non-tax-invoices.create', 'non-tax-invoices.update', 'non-tax-invoices.cancel', 'non-tax-invoices.download',
            'payment-receipts.view', 'payment-receipts.create', 'payment-receipts.update', 'payment-receipts.cancel', 'payment-receipts.download',
            'domains.view', 'domains.create', 'domains.update',
            'expenses.view', 'expenses.create', 'expenses.update',
            'customers.view', 'customers.create', 'customers.update', 'vendors.view', 'vendors.create', 'vendors.update',
            'banks.view', 'banks.create', 'banks.update', 'bank-entries.create', 'bank-entries.update',
            'reports.ledger', 'reports.ageing', 'gst.view', 'gst.update',
            'branches.view', 'financial-years.view', 'financial-years.create', 'financial-years.update', 'financial-years.close',
        ]],
        'Client' => ['color' => '#0f766e', 'about' => 'A customer you bill.', 'permissions' => []],
        'Vendor' => ['color' => '#b4530a', 'about' => 'A supplier who bills you.', 'permissions' => []],
    ],

    /*
    | The top roles always keep these, so nobody can lock everyone out of the panel.
    */
    'always' => ['access.view', 'access.update', 'roles.view', 'roles.update'],

    /*
    | The role given to the first administrator by the database seeder.
    */
    'super_admin' => 'Super Admin',

    /*
    | Built-in permissions, grouped by module. The seeder creates them, the
    | routes check them, and the panel will not delete or rename them.
    | Format: "<module>.<action>". Each action has a short explanation, shown
    | in the permission matrix. "rows" gives every action its own matrix row.
    */
    'modules' => [
        'proformas' => ['label' => 'Proforma invoices', 'group' => 'Sales', 'actions' => [
            'view' => 'See proforma invoices of every branch',
            'create' => 'Make proforma invoices',
            'update' => 'Change proforma invoices',
            'cancel' => 'Cancel proforma invoices and open them again',
            'download' => 'Download and print proforma invoices',
            'delete' => 'Delete proforma invoices',
        ]],
        'tax-invoices' => ['label' => 'Tax invoices', 'group' => 'Sales', 'actions' => [
            'view' => 'See tax invoices of every branch',
            'create' => 'Make tax invoices',
            'update' => 'Change tax invoices',
            'cancel' => 'Cancel tax invoices and open them again',
            'download' => 'Download and print tax invoices',
            'delete' => 'Delete tax invoices',
        ]],
        'non-tax-invoices' => ['label' => 'Non tax invoices', 'group' => 'Sales', 'actions' => [
            'view' => 'See non tax invoices of every branch',
            'create' => 'Make non tax invoices',
            'update' => 'Change non tax invoices',
            'cancel' => 'Cancel non tax invoices and open them again',
            'download' => 'Download and print non tax invoices',
            'delete' => 'Delete non tax invoices',
        ]],
        'payment-receipts' => ['label' => 'Payment receipts', 'group' => 'Sales', 'actions' => [
            'view' => 'See payment receipts of every branch',
            'create' => 'Record payments from customers',
            'update' => 'Change payment receipts',
            'cancel' => 'Cancel payment receipts',
            'download' => 'Download and print payment receipts',
            'delete' => 'Delete payment receipts',
        ]],
        'customers' => ['label' => 'Customers', 'group' => 'Sales', 'actions' => [
            'view' => 'See customers of every branch',
            'create' => 'Add customers',
            'update' => 'Change customers and their branches',
            'delete' => 'Delete customers',
        ]],
        'domains' => ['label' => 'Domains', 'group' => 'Sales', 'actions' => [
            'view' => 'See domains, servers and their renewal dates in every branch',
            'create' => 'Add domains and servers',
            'update' => 'Change them, and mark renewals as billed',
            'delete' => 'Delete domains and servers',
        ]],
        'vendors' => ['label' => 'Vendors', 'group' => 'Expenses & banking', 'actions' => [
            'view' => 'See vendors of every branch',
            'create' => 'Add vendors',
            'update' => 'Change vendors, their branches and bank details',
            'delete' => 'Delete vendors',
        ]],
        'expenses' => ['label' => 'Expenses', 'group' => 'Expenses & banking', 'actions' => [
            'view' => 'See expenses of every branch, salaries included',
            'create' => 'Record expenses',
            'update' => 'Change expenses and their categories',
            'delete' => 'Delete expenses',
        ]],
        'banks' => ['label' => 'Bank accounts', 'group' => 'Expenses & banking', 'actions' => [
            'view' => 'See bank accounts, balances and transactions of every branch',
            'create' => 'Add bank accounts',
            'update' => 'Change bank accounts, their branches and opening balance',
            'delete' => 'Delete bank accounts without transactions',
        ]],
        'bank-entries' => ['label' => 'Bank transactions', 'group' => 'Expenses & banking', 'actions' => [
            'create' => 'Record money in, money out and transfers',
            'update' => 'Change transactions',
            'delete' => 'Delete transactions',
        ]],
        'reports' => ['label' => 'Reports', 'group' => 'Reports', 'rows' => ['performance' => 'Performance', 'ledger' => 'Ledger', 'ageing' => 'Ageing'], 'actions' => [
            'performance' => 'See what each customer and vendor brings in, costs and the profit, in all branches',
            'ledger' => 'See every invoice and payment of a customer, in all branches',
            'ageing' => 'See how long unpaid invoices are waiting, in all branches',
        ]],
        'gst' => ['label' => 'GST', 'group' => 'Reports', 'actions' => [
            'view' => 'See and download the figures for GST returns',
            'update' => 'Mark GST returns as filed',
        ]],
        'access' => ['label' => 'Access', 'group' => 'Administration', 'actions' => [
            'view' => 'See people and their access',
            'create' => 'Invite people',
            'update' => 'Change, suspend and restore people',
            'delete' => 'Cancel invitations',
        ]],
        'branches' => ['label' => 'Branches', 'group' => 'Administration', 'actions' => [
            'view' => 'See branches',
            'create' => 'Add branches',
            'update' => 'Change branch details and GSTIN',
            'delete' => 'Delete branches',
        ]],
        'financial-years' => ['label' => 'Financial years', 'group' => 'Administration', 'actions' => [
            'view' => 'See years and GST return dates',
            'create' => 'Add years',
            'update' => 'Change dates, GST settings and number codes',
            'delete' => 'Delete years',
            'close' => 'Close a finished year, or reopen it',
        ]],
        'roles' => ['label' => 'Roles', 'group' => 'Administration', 'actions' => [
            'view' => 'See this page',
            'create' => 'Add roles',
            'update' => 'Change what roles can do',
            'delete' => 'Delete roles nobody has',
        ]],
        'permissions' => ['label' => 'Permissions', 'group' => 'Administration', 'actions' => [
            'view' => 'See the full permission list',
            'create' => 'Add custom permissions',
            'delete' => 'Delete custom permissions',
        ]],
        'logs' => ['label' => 'Logs', 'group' => 'Administration', 'rows' => ['whatsapp' => 'WhatsApp log', 'application' => 'Application log'], 'actions' => [
            'whatsapp' => 'See WhatsApp messages and whether they arrived',
            'application' => 'See application errors',
        ]],
    ],

    /*
    | Matrix letters. Actions not listed here show their own first letter.
    */
    'letters' => [
        'V' => ['label' => 'View', 'actions' => ['view']],
        'C' => ['label' => 'Create', 'actions' => ['create']],
        'E' => ['label' => 'Edit', 'actions' => ['update']],
        'X' => ['label' => 'Cancel', 'actions' => ['cancel']],
        'P' => ['label' => 'Download / print', 'actions' => ['download']],
        'D' => ['label' => 'Delete', 'actions' => ['delete']],
        'A' => ['label' => 'Approve / close', 'actions' => ['approve', 'close']],
        'R' => ['label' => 'Report / export', 'actions' => ['report', 'export']],
    ],

];
