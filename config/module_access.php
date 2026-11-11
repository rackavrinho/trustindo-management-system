<?php

return [
    'modules' => [
        'sales' => [
            'label' => 'Sales & Marketing',
            'description' => 'Membatasi permission Sales yang telah diberikan melalui Role.',
            'available' => true,
        ],
        'purchasing' => [
            'label' => 'Purchasing',
            'description' => 'Membatasi permission Purchasing yang telah diberikan melalui Role.',
            'available' => true,
        ],
        'accounting' => [
            'label' => 'Accounting',
            'description' => 'Membatasi permission Accounting yang telah diberikan melalui Role.',
            'available' => true,
        ],
        'dashboard' => [
            'label' => 'Dashboard',
            'description' => 'Pembatas akses modul belum tersedia.',
            'available' => false,
        ],
        'ai_manager' => [
            'label' => 'AI Manager',
            'description' => 'Pembatas akses modul belum tersedia.',
            'available' => false,
        ],
        'operational' => [
            'label' => 'Operasional',
            'description' => 'Pembatas akses modul belum tersedia.',
            'available' => false,
        ],
        'hr_ga' => [
            'label' => 'HR & GA',
            'description' => 'Pembatas akses modul belum tersedia.',
            'available' => false,
        ],
        'qms' => [
            'label' => 'QMS',
            'description' => 'Pembatas akses modul belum tersedia.',
            'available' => false,
        ],
        'settings' => [
            'label' => 'Settings',
            'description' => 'Tetap mengikuti permission dan Policy Settings existing.',
            'available' => false,
        ],
    ],

    // This is intentionally explicit: permission prefixes/module columns do not
    // reliably represent the business context of cross-department permissions.
    'permission_modules' => [
        'customers.view' => 'sales',
        'customers.create' => 'sales',
        'customers.update' => 'sales',
        'trucking_calculations.view' => 'sales',
        'trucking_calculations.create' => 'sales',
        'trading_calculations.view' => 'sales',
        'trading_calculations.create' => 'sales',
        'quotations.view' => 'sales',
        'quotations.create' => 'sales',
        'customer_pos.view' => 'sales',
        'customer_pos.create' => 'sales',
        'customer_invoices.view' => 'sales',
        'customer_invoices.create' => 'sales',
        'delivery_notes.view' => 'sales',
        'delivery_notes.create' => 'sales',
        'service_completions.view' => 'sales',
        'service_completions.create' => 'sales',

        'suppliers.view' => 'purchasing',
        'suppliers.create' => 'purchasing',
        'vendor_quotations.view' => 'purchasing',
        'vendor_quotations.create' => 'purchasing',
        'purchasing.approved_purchase_requests.view' => 'purchasing',
        'purchasing.vendor_invoices.view' => 'purchasing',
        'vendor_purchase_orders.view' => 'purchasing',
        'vendor_purchase_orders.create' => 'purchasing',
        'goods_receipts.view' => 'purchasing',
        'goods_receipts.create' => 'purchasing',

        'purchase_requests.view' => 'accounting',
        'purchase_requests.create' => 'accounting',
        'payment_requests.view' => 'accounting',
        'payment_requests.create' => 'accounting',
        'accounting_accounts.view' => 'accounting',
        'accounting_accounts.create' => 'accounting',
        'customer_invoices.accounting_view' => 'accounting',
        'customer_pos.view_for_invoicing' => 'accounting',
        'vendor_invoices.view' => 'accounting',
        'vendor_invoices.create' => 'accounting',
        'reconciliation.view' => 'accounting',
        'reconciliation.create' => 'accounting',
    ],
];
