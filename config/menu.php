<?php

/*
|--------------------------------------------------------------------------
| Sidebar menu
|--------------------------------------------------------------------------
|
| One entry per menu item: label, icon (name from resources/views/components/icon.blade.php),
| route, feature key (the item is hidden when the user cannot View it) and area letter.
|
| "children" are sub-links. "flat" => true keeps the sub-links always expanded
| (Inquiries and Booking never hide their actions behind a dropdown).
| "badge" => 'reminders' shows the red flight-reminder count.
|
*/

return [
    [
        'group' => null,
        'items' => [
            ['label' => 'Dashboard', 'icon' => 'home', 'route' => 'dashboard', 'feature' => null],
        ],
    ],
    [
        'group' => 'Flight sales',
        'area' => 'A',
        'items' => [
            [
                'label' => 'Inquiries', 'icon' => 'inbox', 'route' => 'sales.inquiries.index', 'feature' => 'inquiry', 'flat' => true,
                'children' => [
                    ['label' => 'All', 'route' => 'sales.inquiries.index', 'params' => ['filter' => 'all']],
                    ['label' => 'Unassigned', 'route' => 'sales.inquiries.index', 'params' => ['filter' => 'unassigned']],
                    ['label' => 'Mine', 'route' => 'sales.inquiries.index', 'params' => ['filter' => 'mine']],
                ],
            ],
            ['label' => 'Follow-up', 'icon' => 'phone', 'route' => 'sales.followups.index', 'feature' => 'followup'],
            [
                'label' => 'Booking', 'icon' => 'plane', 'route' => 'sales.bookings.index', 'feature' => 'booking', 'flat' => true,
                'children' => [
                    ['label' => 'New', 'route' => 'sales.bookings.index', 'params' => ['list' => 'new']],
                    ['label' => 'View', 'route' => 'sales.bookings.index', 'params' => ['list' => 'view']],
                    ['label' => 'Issued', 'route' => 'sales.bookings.index', 'params' => ['list' => 'issued']],
                    ['label' => 'Clear', 'route' => 'sales.bookings.index', 'params' => ['list' => 'clear']],
                    ['label' => 'Flight reminder', 'route' => 'sales.bookings.index', 'params' => ['list' => 'reminder'], 'badge' => 'reminders'],
                ],
            ],
            ['label' => 'Booking drafts', 'icon' => 'file', 'route' => 'sales.drafts.index', 'feature' => 'booking_draft'],
            ['label' => 'Performance', 'icon' => 'chart', 'route' => 'sales.performance.index', 'feature' => 'performance'],
            ['label' => 'Supplier', 'icon' => 'truck', 'route' => 'sales.suppliers.index', 'feature' => 'supplier'],
            ['label' => 'Airline', 'icon' => 'ticket', 'route' => 'sales.airlines.index', 'feature' => 'airline'],
            ['label' => 'Customers', 'icon' => 'users', 'route' => 'sales.customers.index', 'feature' => 'customer'],
        ],
    ],
    [
        'group' => 'People and payroll',
        'area' => 'B',
        'items' => [
            ['label' => 'Role', 'icon' => 'shield', 'route' => 'people.roles.index', 'feature' => 'role'],
            ['label' => 'User', 'icon' => 'user', 'route' => 'people.users.index', 'feature' => 'user'],
            ['label' => 'Department', 'icon' => 'building', 'route' => 'people.departments.index', 'feature' => 'department'],
            ['label' => 'Designation', 'icon' => 'badge', 'route' => 'people.designations.index', 'feature' => 'designation'],
            ['label' => 'Attendance', 'icon' => 'clock', 'route' => 'people.attendance.index', 'feature' => 'attendance'],
            ['label' => 'Leaves', 'icon' => 'calendar', 'route' => 'people.leaves.index', 'feature' => 'leave'],
            ['label' => 'Restrictions and fines', 'icon' => 'alert', 'route' => 'people.penalties.index', 'feature' => 'restriction'],
            ['label' => 'My salary', 'icon' => 'wallet', 'route' => 'people.my-salary.index', 'feature' => 'my_salary'],
            ['label' => 'Team salary', 'icon' => 'coins', 'route' => 'people.team-salary.index', 'feature' => 'team_salary'],
            [
                'label' => 'Finance', 'icon' => 'bank', 'route' => null, 'feature' => null,
                'children' => [
                    ['label' => 'Securities', 'route' => 'people.securities.index', 'feature' => 'security_deposit'],
                    ['label' => 'Advance', 'route' => 'people.advances.index', 'feature' => 'advance'],
                    ['label' => 'Salary slips', 'route' => 'people.salaries.index', 'feature' => 'salary'],
                ],
            ],
        ],
    ],
    [
        'group' => 'Finance and control',
        'area' => 'C',
        'items' => [
            ['label' => 'Exchange rates', 'icon' => 'exchange', 'route' => 'finance.rates.index', 'feature' => 'exchange_rate'],
            ['label' => 'Supplier ledger', 'icon' => 'ledger', 'route' => 'finance.ledger.index', 'feature' => 'supplier_ledger'],
            ['label' => 'Bank reconciliation', 'icon' => 'scale', 'route' => 'finance.reconciliation.index', 'feature' => 'bank_reconciliation'],
            ['label' => 'Audit trail', 'icon' => 'history', 'route' => 'admin.audit.index', 'feature' => 'audit_trail'],
            ['label' => 'Settings', 'icon' => 'settings', 'route' => 'admin.settings.index', 'feature' => 'setting'],
            ['label' => 'Lookups', 'icon' => 'list', 'route' => 'admin.lookups.index', 'feature' => 'lookup'],
        ],
    ],
    [
        'group' => 'Account',
        'items' => [
            ['label' => 'Profile', 'icon' => 'id', 'route' => 'profile.show', 'feature' => null],
        ],
    ],
];
