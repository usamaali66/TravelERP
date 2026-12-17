<?php

/*
|--------------------------------------------------------------------------
| Route name => permission map
|--------------------------------------------------------------------------
|
| EnsurePermission runs on every authenticated route. It resolves the route
| name with App\Support\PermissionMap, in this order:
|
|   1. "always"    signed-in users need no feature switch
|   2. "custom"    explicit [feature, switch] (or several: [[f1, s1], [f2, s2]])
|   3. "resources" + "suffixes"   sales.bookings + .edit  =>  booking / edit
|
| A route that matches nothing is DENIED, and RouteMapCompletenessTest fails.
| To add a module: add its prefix to "resources" (see docs/ADJUSTING.md).
|
*/

return [

    'always' => [
        'login',
        'login.store',
        'logout',
        'dashboard',
        'profile.*',
        'notifications.*',
        'password.*',
        'api.public.*',
        'brand.*',
        'cron.*',
    ],

    'suffixes' => [
        'index' => 'view',
        'show' => 'view',
        'export' => 'view',
        'print' => 'view',
        'pdf' => 'view',
        'suggest' => 'view',
        'graph' => 'view',
        'badge' => 'view',
        'download' => 'view',
        'create' => 'create',
        'store' => 'create',
        'edit' => 'edit',
        'update' => 'update',
        'delete' => 'delete',
        'destroy' => 'delete',
    ],

    'resources' => [
        // A. Flight sales
        'sales.inquiries' => 'inquiry',
        'sales.followups' => 'followup',
        'sales.bookings' => 'booking',
        'sales.payments' => 'payment',
        'sales.documents' => 'document',
        'sales.drafts' => 'booking_draft',
        'sales.draft-types' => 'draft_type',
        'sales.customers' => 'customer',
        'sales.performance' => 'performance',
        'sales.targets' => 'target',
        'sales.suppliers' => 'supplier',
        'sales.airlines' => 'airline',

        // B. People and payroll
        'people.roles' => 'role',
        'people.users' => 'user',
        'people.departments' => 'department',
        'people.designations' => 'designation',
        'people.attendance' => 'attendance',
        'people.leaves' => 'leave',
        'people.restrictions' => 'restriction',
        'people.penalties' => 'restriction',
        'people.securities' => 'security_deposit',
        'people.advances' => 'advance',
        'people.salaries' => 'salary',
        'people.my-salary' => 'my_salary',
        'people.team-salary' => 'team_salary',

        // C. Finance and control
        'finance.rates' => 'exchange_rate',
        'finance.ledger' => 'supplier_ledger',
        'finance.ledger-payments' => 'supplier_ledger',
        'finance.ledger-costs' => 'supplier_ledger',
        'finance.ledger-adjustments' => 'supplier_ledger',
        'finance.reconciliation' => 'bank_reconciliation',
        'finance.bank-accounts' => 'bank_reconciliation',
        'finance.bank-imports' => 'bank_reconciliation',
        'finance.bank-lines' => 'bank_reconciliation',
        'finance.bank-withdrawals' => 'bank_reconciliation',
        'admin.audit' => 'audit_trail',
        'admin.settings' => 'setting',
        'admin.lookups' => 'lookup',
    ],

    'custom' => [
        // Bookings
        'sales.bookings.duplicate' => ['booking', 'create'],
        'sales.bookings.stage' => ['booking', 'edit'],
        'sales.bookings.assign' => ['booking', 'edit'],
        'sales.bookings.invoice' => ['booking', 'view'],
        'sales.bookings.invoice-pdf' => ['booking', 'view'],
        'sales.bookings.notes' => ['booking', 'view'],
        'sales.inquiries.notes' => ['inquiry', 'view'],
        'sales.bookings.upload' => [['booking', 'view'], ['document', 'create']],

        // Payments
        'sales.payments.request' => ['payment', 'create'],
        'sales.payments.request-send' => ['payment', 'create'],
        'sales.payments.resend' => ['payment', 'create'],
        'sales.payments.receipt' => ['payment', 'view'],

        // Documents
        'sales.documents.preview' => ['document', 'view'],
        'sales.documents.flight-image' => [['booking', 'view'], ['document', 'create']],

        // Drafts
        'sales.drafts.status' => ['booking_draft', 'update'],
        'sales.drafts.apply' => [['booking_draft', 'update'], ['booking', 'edit']],
        'sales.drafts.email' => ['booking_draft', 'view'],

        // Inquiries and follow-ups
        'sales.followups.complete' => ['followup', 'update'],

        // Performance
        'sales.performance.agent' => ['performance', 'view'],

        // Users
        'people.users.password' => ['user', 'update'],
        'admin.settings.mail-test' => ['setting', 'update'],
        'people.users.toggle' => ['user', 'update'],

        // Leave, penalties, payroll
        'people.leaves.decide' => ['leave', 'update'],
        'people.penalties.cancel' => ['restriction', 'update'],
        'people.penalties.relief' => ['restriction', 'update'],
        'people.penalties.relief.save' => ['restriction', 'update'],
        'people.salaries.preview' => ['salary', 'create'],

        // Exchange rates
        'finance.rates.currency' => ['exchange_rate', 'create'],

        // Supplier ledger
        'finance.ledger.statement' => ['supplier_ledger', 'view'],
        'finance.ledger.excel' => ['supplier_ledger', 'view'],
        'finance.ledger.weekly' => ['supplier_ledger', 'view'],
        'finance.ledger.weekly-pay' => ['supplier_ledger', 'create'],
        'finance.ledger.statement-pay' => ['supplier_ledger', 'create'],

        // Bank reconciliation
        'finance.bank-imports.preview' => ['bank_reconciliation', 'create'],
        'finance.bank-supplier-payments.create' => [['bank_reconciliation', 'create'], ['supplier_ledger', 'create']],
        'finance.bank-supplier-payments.store' => [['bank_reconciliation', 'create'], ['supplier_ledger', 'create']],
        'finance.bank-lines.match' => ['bank_reconciliation', 'update'],
        'finance.bank-lines.unmatch' => ['bank_reconciliation', 'update'],
        'finance.bank-lines.dispute' => ['bank_reconciliation', 'update'],
        'finance.reconciliation.report' => ['bank_reconciliation', 'view'],
        'finance.reconciliation.report-pdf' => ['bank_reconciliation', 'view'],

        // Admin
        'admin.audit.archive' => ['audit_trail', 'view'],
        'admin.lookups.reorder' => ['lookup', 'update'],
    ],
];
