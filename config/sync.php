<?php

return [
    'url' => env('SYNC_SERVER_URL'),
    'enroll_key' => env('SYNC_ENROLL_KEY'),
    'shop_code' => env('SYNC_SHOP_CODE'),

    // Sync in the queue worker instead of the request. Empty: only inside the desktop app.
    'background' => env('SYNC_BACKGROUND'),

    // Master data: only an office PC uploads it. A counter (cashier) PC receives it. Keep in step with the server.
    'office_only' => [
        'units', 'categories', 'subcategories', 'brands', 'products', 'shop_settings', 'customers',
        'quotations', 'quotation_items', 'expense_categories', 'money_accounts', 'account_entries', 'cash_adjustments', 'users',
        'suppliers', 'supplier_ledger', 'purchases', 'purchase_items', 'purchase_returns', 'purchase_return_items', 'purchase_voids',
        'stock_adjustments', 'price_changes', 'discount_rules', 'purchase_orders', 'purchase_order_items',
        'timed_prices', 'company_schemes', 'scheme_claims', 'ledger_heads', 'journal_entries', 'account_notes', 'cheques',
    ],
];
