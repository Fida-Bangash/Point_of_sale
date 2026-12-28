<?php

/*
|--------------------------------------------------------------------------
| Roles & permissions
|--------------------------------------------------------------------------
| - super_admin always has every permission (it cannot be restricted).
| - The other roles start from the "defaults" below. The Super Admin can
|   change them on the Roles & Permissions screen; the changes are stored in
|   the `role_permissions` table and win over these defaults.
| - 'super_only' permissions can never be given to any other role.
*/

return [

    // Roles in order of power. super_admin is locked (all access).
    'roles' => [
        'super_admin' => 'Super Admin',
        'admin'       => 'Admin',
        'manager'     => 'Manager',
        'cashier'     => 'Cashier',
        'stock'       => 'Stock',
    ],

    // One line per role, shown on the Roles & Permissions and Users pages.
    'role_help' => [
        'super_admin' => 'Owner of the system: everything, on every shop.',
        'admin'       => 'Runs the shop: everything except managing shops and roles.',
        'manager'     => 'Day-to-day boss: sales, stock, purchases, customers, reports.',
        'cashier'     => 'Sells on the POS, takes cash, sees customers and quotations.',
        'stock'       => 'Store keeper: products, rates, purchases and stock counts.',
    ],

    // group => [permission key => label]
    'groups' => [
        'Sales & POS' => [
            'pos.use'             => 'Open POS, checkout and held bills',
            'pos.see_margin'      => 'See cost price / profit on POS',
            'held.view_all'       => 'See held bills of other users and PCs',
            'sales.view'          => 'View sales list and receipts',
            'quotations.view'     => 'View and print quotations',
            'quotations.manage'   => 'Create, edit and delete quotations',
            'quotations.convert'  => 'Convert a quotation into a bill',
            'sales.return'        => 'Sales returns',
            'sales.exchange'      => 'Exchanges',
            'discounts.manage'    => 'Discount offers and customer discounts',
        ],
        'Customers & credit' => [
            'customers.view'           => 'View customers, ledger and reminders',
            'customers.manage'         => 'Add and edit customers',
            'customers.set_limit'      => 'Set a customer\'s credit limit',
            'credit.override_limit'    => 'Sell past a customer\'s credit limit',
            'customers.payment.create' => 'Receive customer payments',
            'customers.payment.cancel' => 'Cancel a customer payment',
            'customers.adjust'         => 'Adjust a customer balance by hand',
            'customers.statement'      => 'View / print customer statements',
            'customers.reports'        => 'Credit reports (debtors, aging, collections)',
        ],
        'Suppliers & purchases' => [
            'suppliers.view'   => 'View suppliers and their ledger',
            'suppliers.manage' => 'Add and edit suppliers',
            'suppliers.pay'    => 'Pay suppliers and take refunds (money from the accounts)',
            'purchases.view'   => 'View purchases and purchase returns',
            'purchases.manage' => 'Record purchases (adds stock, updates rates), return goods, make purchase orders and answer requests',
            'purchases.request' => 'Ask the office for goods (purchase requests)',
        ],
        'Inventory' => [
            'products.view'   => 'View products',
            'products.manage' => 'Add, edit and delete products',
            'products.rates'  => "Change today's rates (selling and purchase rates of many products)",
            'catalog.manage'  => 'Categories, sub categories, brands and units',
            'inventory.view'  => 'Stock report, low stock list and stock adjustments (view)',
            'inventory.adjust' => 'Adjust stock by hand (damaged, expired, lost, stock count)',
        ],
        'Reports & finance' => [
            'reports.view'  => 'Sales, purchase, inventory and profit reports',
            'expenses.view' => 'Expenses and coupons',
        ],
        'Cash & day close' => [
    'cash.operate' => 'Open and close the cash drawer, record cash in / out',
    'cash.history' => 'View closed days and cash differences',
    'cash.adjust'  => 'Correct the difference of a closed day (Admin only by default)',
    ],

    'Accounts & money' => [
        'accounts.view'   => 'View accounts and balances (where the money is)',
        'accounts.entry'  => 'Record transfers between accounts and expenses',
        'accounts.manage' => 'Add or edit accounts, opening balances and corrections',
        'cheques.manage'  => 'Cheque register: add cheques and mark them cleared or bounced',
        'notes.manage'    => 'Issue credit / debit notes to customers and suppliers',
        'accounting.manage' => 'Accounting: heads, entries and the balance sheet',
        'schemes.manage'  => 'Company schemes: what companies owe and the claims received',
],
        'Administration' => [
            'users.manage'    => 'Create and edit users',
            'settings.manage' => 'Company, invoice, printer and tax settings',
            'sync.manage'     => 'Cloud sync',
            'backup.manage'   => 'Backup',
            'updates.manage'  => 'App updates',
            'hr.manage'       => 'HR sample pages (theme demo, not in the menu)',
            'roles.manage'    => 'Roles & permissions',
            'activity.view'   => 'Activity log: who changed what (on every PC)',
            'shops.manage'    => 'Create and manage client shops',
        ],
    ],

    // Only the Super Admin may hold these.
    'super_only' => ['roles.manage', 'shops.manage'],

    /*
    | What a ticked permission actually changes in the desktop app:
    |   menu - adds a link to the sidebar
    |   page - unlocks a button or section INSIDE a page (no sidebar link)
    | Keep this in step with resources/views/partials/sidebar-native.blade.php (a test checks the "menu" ones).
    */
    'surface' => [
        'pos.use' => 'menu', 'sales.view' => 'menu', 'sales.return' => 'menu', 'sales.exchange' => 'menu',
        'quotations.view' => 'menu', 'customers.view' => 'menu', 'customers.reports' => 'menu',
        'products.view' => 'menu', 'products.manage' => 'menu', 'catalog.manage' => 'menu',
        'cash.operate' => 'menu', 'cash.history' => 'menu', 'accounts.view' => 'menu',
        'users.manage' => 'menu', 'settings.manage' => 'menu', 'sync.manage' => 'menu',
        'backup.manage' => 'menu', 'updates.manage' => 'menu', 'roles.manage' => 'menu', 'shops.manage' => 'menu',

        'pos.see_margin' => 'page', 'held.view_all' => 'menu',
        'quotations.manage' => 'page', 'quotations.convert' => 'page',
        'customers.manage' => 'page', 'customers.set_limit' => 'page', 'credit.override_limit' => 'page',
        'customers.payment.create' => 'page', 'customers.payment.cancel' => 'page',
        'customers.adjust' => 'page', 'customers.statement' => 'page',
        'cash.adjust' => 'page', 'accounts.entry' => 'page', 'accounts.manage' => 'page',
        'suppliers.view' => 'menu', 'suppliers.manage' => 'page', 'suppliers.pay' => 'page',
        'purchases.view' => 'menu', 'purchases.manage' => 'page', 'purchases.request' => 'menu',
        'inventory.adjust' => 'page', 'products.rates' => 'page',
        'discounts.manage' => 'menu', 'activity.view' => 'menu',
        'cheques.manage' => 'menu', 'notes.manage' => 'menu', 'accounting.manage' => 'menu', 'schemes.manage' => 'menu',

        // Linked under "More (sample pages)": these open the template pages, which show sample data only.
        'inventory.view' => 'menu', 'reports.view' => 'menu', 'expenses.view' => 'menu', 'hr.manage' => 'page',
    ],

    // Starting point for each role ('*' = everything except super_only).
    // These match what the app allowed before permissions became editable.
    'defaults' => [
        'admin' => ['*'],

        'manager' => [
            'pos.use', 'pos.see_margin', 'held.view_all',
            'sales.view', 'sales.return', 'sales.exchange',
            'quotations.view', 'quotations.manage', 'quotations.convert',
            'customers.view', 'customers.manage', 'customers.set_limit', 'credit.override_limit',
            'customers.payment.create', 'customers.adjust', 'customers.statement', 'customers.reports',
            'products.view', 'products.manage', 'catalog.manage', 'inventory.view',
            'reports.view', 'expenses.view', 'cash.operate', 'cash.history', 'accounts.view', 'accounts.entry',
            'suppliers.view', 'suppliers.manage', 'suppliers.pay', 'purchases.view', 'purchases.manage',
            'inventory.adjust', 'products.rates', 'discounts.manage', 'purchases.request',
            'cheques.manage', 'notes.manage', 'schemes.manage',
        ],

        // A cashier sells, looks at sales, quotations and customers, and runs the cash drawer.
        // Taking customer payments and editing customers or quotations is for the office.
        'cashier' => [
            'pos.use',
            'sales.view',
            'quotations.view',
            'customers.view',
            'cash.operate',
            'purchases.request',
        ],

        'stock' => [
            'products.view', 'products.manage', 'catalog.manage', 'inventory.view',
            'suppliers.view', 'purchases.view', 'purchases.manage', 'inventory.adjust', 'products.rates',
            'purchases.request',
        ],
    ],

    // Template pages (Route::view) and the permission that opens each one.
    'pages' => [

        'varriant-attributes' => 'inventory.view',
        'warranty' => 'inventory.view',
        'stock-transfer' => 'inventory.view',
        'warehouse' => 'inventory.view',

        'sales-dashboard' => 'reports.view',
        'income-report' => 'reports.view',

        'coupons' => 'expenses.view',

        'currency-settings' => 'settings.manage',
        'pos-settings' => 'settings.manage',
        'prefixes' => 'settings.manage',
        'countries' => 'settings.manage', 'states' => 'settings.manage',
        'store-list' => 'settings.manage', 'activities' => 'settings.manage',
        'email' => 'settings.manage',

        'employees-grid' => 'hr.manage', 'employees-list' => 'hr.manage',
        'add-employee' => 'hr.manage', 'edit-employee' => 'hr.manage',
        'department-grid' => 'hr.manage', 'department-list' => 'hr.manage',
        'designation' => 'hr.manage', 'shift' => 'hr.manage', 'holidays' => 'hr.manage',
        'attendance-admin' => 'hr.manage', 'attendance-employee' => 'hr.manage',
        'leaves-admin' => 'hr.manage', 'leaves-employee' => 'hr.manage',
        'leave-types' => 'hr.manage', 'payroll-list' => 'hr.manage', 'payslip' => 'hr.manage',
    ],

    // Other URLs the sidebar links to (the pages above are added automatically).
    'routes' => [
        '/pos'                => 'pos.use',
        '/sales-list'         => 'sales.view',
        '/held-bills'         => 'held.view_all',
        '/quotation-list'    => 'quotations.view',
        '/sales-returns'      => 'sales.return',
        '/exchanges'          => 'sales.exchange',
        '/customers'          => 'customers.view',
        '/suppliers'          => 'suppliers.view',
        '/purchases'          => 'purchases.view',
        '/purchase-list'      => 'purchases.view',
        '/purchase-returns'   => 'purchases.view',
        '/purchase-orders'    => 'purchases.view',
        '/reorder'            => 'purchases.view',
        '/purchase-requests'  => 'purchases.request',
        '/inventory-report'   => 'inventory.view',
        '/manage-stocks'      => 'inventory.view',
        '/invoice-report'     => 'sales.view',
        '/tax-reports'        => 'reports.view',
        '/purchase-order-report' => 'reports.view',
        '/low-stocks'         => 'inventory.view',
        '/slow-stock'         => 'inventory.view',
        '/expiry'             => 'inventory.view',
        '/stock-adjustment'   => 'inventory.view',
        '/purchase-report'    => 'reports.view',
        '/sales-report'       => 'reports.view',
        '/company-report'     => 'reports.view',
        '/ledger'             => 'reports.view',
        '/supplier-report'    => 'reports.view',
        '/customer-report'    => 'customers.reports',
        '/product-list'       => 'products.view',
        '/add-product'        => 'products.manage',
        '/rates'              => 'products.view',
        '/labels'             => 'products.view',
        '/barcode'            => 'products.view',
        '/qrcode'             => 'products.view',
        '/products/import'    => 'products.manage',
        '/category-list'      => 'catalog.manage',
        '/sub-categories'     => 'catalog.manage',
        '/brand-list'         => 'catalog.manage',
        '/units'              => 'catalog.manage',
        '/users'              => 'users.manage',
        '/roles-permissions'  => 'roles.manage',
        '/shops'              => 'shops.manage',
        '/sync'               => 'sync.manage',
        '/backup'             => 'backup.manage',
        '/updates'            => 'updates.manage',
        '/company-settings'   => 'settings.manage',
        '/tax-rates'          => 'settings.manage',
        '/printer-settings'   => 'settings.manage',
        '/receipt-design'     => 'settings.manage',
        '/invoice-settings'   => 'settings.manage',
        '/discounts'          => 'discounts.manage',
        '/activity-log'       => 'activity.view',
        '/timed-prices'       => 'discounts.manage',
        '/schemes'            => 'schemes.manage',
        '/accounting'         => 'accounting.manage',
        '/balance-sheet'      => 'accounting.manage',
        '/account-notes'      => 'notes.manage',
        '/cheques'            => 'cheques.manage',
        '/cash-drawer'        => 'cash.operate',
        '/cash-history'       => 'cash.history',
        '/accounts'           => 'accounts.view',
        '/expense-list'       => 'expenses.view',
        '/expense-category'   => 'expenses.view',
        '/expense-report'     => 'reports.view',
        '/profit-and-loss'    => 'reports.view',
    ],
];
