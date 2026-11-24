<?php

/*
|--------------------------------------------------------------------------
| Your Flight Hub Ltd ERP defaults
|--------------------------------------------------------------------------
|
| Non-secret defaults. The seeders copy these into the database (settings,
| features, roles, lookups) and the admin screens edit the database copies.
| Changing a value here only affects a fresh install; see docs/ADJUSTING.md.
|
*/

$all = ['view', 'create', 'edit', 'update', 'delete'];

return [

    /*
    | Settings: key => [default, type, group, label].
    | Types: string, text, int, decimal, bool, time, image.
    */
    'settings' => [
        'company_name' => ['Your Flight Hub Ltd', 'string', 'Company', 'Company name'],
        'company_logo' => ['', 'image', 'Company', 'Company logo'],
        'company_email' => ['', 'string', 'Company', 'Company e-mail'],
        'timezone' => [env('APP_TIMEZONE', 'Asia/Karachi'), 'string', 'Company', 'Company time zone'],
        'base_currency' => ['GBP', 'string', 'Company', 'Base currency'],
        'bank_details_text' => ['', 'text', 'Company', 'Bank details printed in payment-request e-mails'],

        'invoice_prefix' => ['YFHL', 'string', 'Bookings', 'Invoice prefix'],
        'reminder_min_days' => ['1', 'int', 'Bookings', 'Flight reminder window: from (days)'],
        'reminder_max_days' => ['3', 'int', 'Bookings', 'Flight reminder window: to (days)'],
        'reminder_send_days' => ['3,1', 'string', 'Bookings', 'Days before departure to send reminders'],
        'flight_reminder_time' => ['09:00', 'time', 'Bookings', 'Time the flight reminders are sent'],
        'discord_daily_time' => ['13:00', 'time', 'Bookings', 'Time of the daily Discord digest'],
        'followup_green_days' => ['7', 'int', 'Bookings', 'Days a completed follow-up counts as Green'],

        'top_performers_count' => ['3', 'int', 'Performance', 'Top and bottom performers highlighted'],
        'target_alert_percent' => ['80', 'int', 'Performance', 'Target alert (percent reached)'],

        'working_days_per_month' => ['26', 'int', 'Payroll', 'Working days per month'],
        'late_fine_amount_pkr' => ['300', 'decimal', 'Payroll', 'Fine per late arrival (PKR, 0 = no late fines)'],
        'lates_per_day' => ['3', 'int', 'Payroll', 'Late arrivals that cost one day (only when the late fine is 0)'],
        'attendance_timezone' => [env('ATTENDANCE_TIMEZONE', 'Asia/Karachi'), 'string', 'Payroll', 'Attendance time zone (check-in, shifts, late and early)'],
        'late_grace_minutes' => ['0', 'int', 'Payroll', 'Grace minutes before a sign-in is late'],
        'leave_planned_days' => ['6', 'int', 'Payroll', 'Planned leave days per year'],
        'leave_emergency_days' => ['6', 'int', 'Payroll', 'Emergency leave days per year'],
        'leave_requires_approval' => ['0', 'bool', 'Payroll', 'Leave needs approval'],
        'profit_bonus_threshold_gbp' => ['500', 'decimal', 'Payroll', 'Profit bonus threshold (GBP)'],
        'profit_bonus_amount_pkr' => ['10000', 'decimal', 'Payroll', 'Profit bonus amount (PKR)'],

        'reconcile_date_window_days' => ['3', 'int', 'Finance', 'Reconciliation date window (days)'],
        'reconcile_fee_tolerance_percent' => ['3', 'decimal', 'Finance', 'Card / payment-link fee tolerance (percent)'],

        'session_timeout_minutes' => ['60', 'int', 'System', 'Idle sign-out (minutes)'],
        'upload_max_mb' => ['10', 'int', 'System', 'Largest upload (MB)'],
        'upload_allowed_types' => ['jpg,jpeg,png,webp,pdf', 'string', 'System', 'Allowed upload types'],
        'document_purge_days' => ['30', 'int', 'System', 'Days before a deleted document is purged'],
        'page_size' => ['25', 'int', 'System', 'Rows per page'],
        'animations_enabled' => ['1', 'bool', 'System', 'Animations enabled'],
    ],

    /*
    | Features (modules): key => [label, group, switches the module uses].
    | A new module = one new entry here + its rows in the role grid below.
    */
    'features' => [
        'dashboard' => ['Dashboard', 'General', ['view']],

        'inquiry' => ['Inquiries', 'Flight sales', ['view', 'edit', 'update', 'delete']],
        'followup' => ['Follow-ups', 'Flight sales', $all],
        'booking' => ['Bookings', 'Flight sales', $all],
        'payment' => ['Payments', 'Flight sales', $all],
        'document' => ['Documents', 'Flight sales', $all],
        'booking_draft' => ['Booking drafts', 'Flight sales', $all],
        'draft_type' => ['Draft types', 'Flight sales', $all],
        'customer' => ['Customers', 'Flight sales', $all],
        'performance' => ['Performance', 'Flight sales', ['view']],
        'target' => ['Targets', 'Flight sales', ['view', 'create']],
        'supplier' => ['Suppliers', 'Flight sales', $all],
        'airline' => ['Airlines', 'Flight sales', $all],

        'role' => ['Roles', 'People and payroll', $all],
        'user' => ['Users', 'People and payroll', $all],
        'department' => ['Departments', 'People and payroll', $all],
        'designation' => ['Designations', 'People and payroll', $all],
        'attendance' => ['Attendance', 'People and payroll', ['view']],
        'leave' => ['Leaves', 'People and payroll', $all],
        'restriction' => ['Restrictions and fines', 'People and payroll', $all],
        'security_deposit' => ['Security deposits', 'People and payroll', ['view', 'edit', 'update']],
        'advance' => ['Advances', 'People and payroll', $all],
        'salary' => ['Salary slips', 'People and payroll', ['view', 'create', 'delete']],
        'my_salary' => ['My salary', 'People and payroll', ['view']],
        'team_salary' => ['Team salary', 'People and payroll', ['view']],

        'exchange_rate' => ['Exchange rates', 'Finance and control', ['view', 'create']],
        'supplier_ledger' => ['Supplier ledger', 'Finance and control', $all],
        'bank_reconciliation' => ['Bank reconciliation', 'Finance and control', $all],
        'audit_trail' => ['Audit trail', 'Finance and control', ['view']],
        'setting' => ['Settings', 'Finance and control', ['view', 'edit', 'update']],
        'lookup' => ['Lookups', 'Finance and control', $all],
    ],

    /*
    | Seeded roles: slug => [name, default data scope, grid].
    | Grid: feature => string of switch letters (V C E U D). '*' = every switch the module uses.
    | The Creator always gets everything with scope "all" (not listed here).
    */
    'roles' => [
        'creator' => ['Creator', 'all', []],
        'team-manager' => ['Team Manager', 'all', [
            'dashboard' => 'V', 'inquiry' => 'VEU', 'followup' => 'VCEU', 'booking' => 'VCEU', 'payment' => 'VCEU',
            'document' => 'VCEU', 'booking_draft' => 'VCEU', 'customer' => 'VEU', 'performance' => 'V', 'target' => 'V',
            'supplier' => 'V', 'airline' => 'V', 'user' => 'V', 'department' => 'V', 'designation' => 'V',
            'attendance' => 'V', 'leave' => 'VCEU', 'restriction' => 'V', 'my_salary' => 'V', 'team_salary' => 'V',
        ]],
        'team-leader' => ['Team Leader', 'team', [
            'dashboard' => 'V', 'inquiry' => 'VEU', 'followup' => 'VCEU', 'booking' => 'VCEU', 'payment' => 'VCEU',
            'document' => 'VCEU', 'booking_draft' => 'VCEU', 'customer' => 'V', 'performance' => 'V', 'target' => 'V',
            'supplier' => 'V', 'airline' => 'V', 'user' => 'V',
            'attendance' => 'V', 'leave' => 'VCEU', 'restriction' => 'V', 'my_salary' => 'V', 'team_salary' => 'V',
        ]],
        'agent' => ['Agent', 'own', [
            'dashboard' => 'V', 'inquiry' => 'VEU', 'followup' => 'VCEU', 'booking' => 'VCEU', 'payment' => 'VCEU',
            'document' => 'VCEU', 'booking_draft' => 'VCEU', 'customer' => 'V', 'performance' => 'V', 'target' => 'V',
            'supplier' => 'V', 'airline' => 'V',
            'attendance' => 'V', 'leave' => 'VC', 'restriction' => 'V', 'my_salary' => 'V',
        ]],
        'read-only' => ['Read-only staff', 'own', [
            'dashboard' => 'V', 'inquiry' => 'V', 'followup' => 'V', 'booking' => 'V', 'payment' => 'V',
            'document' => 'V', 'booking_draft' => 'V', 'customer' => 'V', 'supplier' => 'V', 'airline' => 'V',
        ]],
    ],

    /*
    | Lookup lists: group => [group label, [key => label]].
    */
    'lookups' => [
        'titles' => ['Titles', ['mr' => 'Mr', 'mrs' => 'Mrs', 'miss' => 'Miss', 'ms' => 'Ms', 'dr' => 'Dr', 'prof' => 'Prof']],
        'booking_classes' => ['Booking classes', [
            'economy' => 'Economy', 'premium_economy' => 'Premium Economy', 'business' => 'Business Class', 'first' => 'First Class',
        ]],
        'flight_types' => ['Flight types', ['one_way' => 'One way', 'round' => 'Round']],
        'payment_methods' => ['Payment methods', [
            'card_charge' => 'Card Charge', 'payment_link' => 'Payment Link', 'bank_transfer' => 'Bank Transfer',
        ]],
        'payment_sources' => ['Payment sources', [
            'paypal' => 'PayPal', 'teya' => 'Teya', 'bank_transfer' => 'Bank Transfer', 'other' => 'Other',
        ]],
        'document_categories' => ['Document categories', [
            'passport' => 'Passports', 'visa' => 'Visas', 'eticket' => 'E-tickets',
            'payment_receipt' => 'Payment receipts', 'supplier_invoice' => 'Supplier invoices', 'other' => 'Other',
        ]],
        'followup_outcomes' => ['Follow-up outcomes', [
            'spoke' => 'Spoke to customer', 'no_answer' => 'No answer', 'call_back' => 'Call back later',
            'booked' => 'Booked', 'not_interested' => 'Not interested',
        ]],
        'penalty_reasons' => ['Penalty reasons', [
            'late_arrival' => 'Late arrival', 'missed_follow_up' => 'Missed follow-up',
            'booking_error' => 'Booking error', 'other' => 'Other',
        ]],
    ],

    /* Payment method => suggested payment source (the agent can change it). */
    'method_source' => [
        'card_charge' => 'paypal',
        'payment_link' => 'teya',
        'bank_transfer' => 'bank_transfer',
    ],

    /* Payment methods that may carry a processor fee (used by bank reconciliation). */
    'fee_methods' => ['card_charge', 'payment_link'],

    'currencies' => [
        'GBP' => ['Pound sterling', '£', true],
        'PKR' => ['Pakistani rupee', 'Rs', false],
        'USD' => ['US dollar', '$', false],
    ],

    'departments' => ['Sales', 'Operations', 'Accounts'],
    'designations' => ['Agent', 'Team Leader', 'Team Manager', 'Manager'],

    /* Secrets and environment switches (values come from .env). */
    'admin' => [
        'name' => env('ADMIN_NAME'),
        'email' => env('ADMIN_EMAIL'),
        'password' => env('ADMIN_PASSWORD'),
    ],
    'inquiry_api_key' => env('INQUIRY_API_KEY'),
    'discord_webhook_url' => env('DISCORD_WEBHOOK_URL'),
    'document_disk' => env('DOCUMENT_DISK', 'local'),
    'cloudinary_url' => env('CLOUDINARY_URL'),
];
