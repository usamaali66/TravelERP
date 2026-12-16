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

// Printed on the customer's invoice. A line starting with "## " is a heading; every other line is a paragraph.
$invoiceTerms = <<<'TERMS'
Please read these carefully as the person making this booking (either for themselves or for any other passenger) accepts all the below terms and conditions.
## Deposits and Tickets Are Neither Refundable Nor Changeable
(Terms & Conditions May Apply). Unless specified, all the deposits paid and tickets purchased/issued are non-refundable in case of cancellation or no-show (failure to arrive at departure airport on time), and non-changeable before or after departure (date change is not permitted). Once flights are reserved, bookings/tickets are non-transferable to any other person, meaning that name changes are not permitted. Issued tickets are also not re-routable.
## Advance Partial Payment
If you are reserving the flight by making the advance partial payment (initial deposit), then please note that fare/taxes may increase at any time without prior notice. This means the price is not guaranteed unless the ticket is issued because the airline/consolidator has the right to increase the price due to any reason. In that case, we will not be liable, and the passenger has to pay the fare/tax difference. We always recommend you pay ASAP and get your ticket issued to avoid this situation. Furthermore, if you cancel your reservation for any reason, the paid deposit(s) will not be refunded.
## Cancellation Charges Before Ticket Issuance
Regardless of any reason, £75 per person will be charged if you cancel your reservation before ticket issuance. After issuance, all payments are non-refundable.
## Checking All Flight Details & Passenger Name(s)
It is your responsibility to check all the details are correct, i.e., passenger names (as they appear on the passport/travel documents), travel dates, transit time, origin & destination, stopover, baggage allowance, and other flight information. Once the ticket is issued, no changes can be made.
## Passport, Visa and Immigration Requirements
You are responsible for checking all these items like passport, visa (including transit visa), and other immigration requirements. You must consult with the relevant embassy/consulate well before departure time for up-to-date information, as requirements may change from time to time. We cannot accept any liability if you are refused entry onto the flight or into any country due to failure on your part to carry the correct passport, visa, or other documents required by any airline, authority, or country.
## Reconfirming Return/Onward Flights
It is your responsibility to reconfirm your flights at least 72 hours before your departure time, either with your travel agent or the relevant airline directly. The company will not be liable for any additional costs due to your failure to reconfirm your flights.
## Insurance and Baggage Loss
We recommend that you purchase travel insurance. It is your responsibility to ensure you have valid travel insurance that covers your needs and also to ensure that you have complied with all the health and vaccination requirements for the countries you are traveling to. Advice can be obtained from your GP or travel clinic. We do not accept any claim for lost/stolen/damaged baggage—you must contact the relevant airline directly.
## Special Requests and Medical Problems
If you have any special requests like meal preference, seat allocation, or wheelchair requests, please advise us at the time of ticket issuance. We will try our best to fulfill these by passing the request to the relevant airline, but we cannot guarantee it. Failure to meet any special request will not make us liable for any claim.
## Very Important
We do not accept responsibility for any financial loss if the airline fails to operate. Passengers will be solely responsible for that, so it is highly recommended that separate travel insurance be arranged to protect yourself.
## Note
We advise you to read our complete terms and conditions mentioned on our website.
TERMS;

return [

    /* Backup for a server without a working cron job: page visits post any due Discord reminder. */
    'web_reminders' => env('WEB_REMINDERS', true),

    /* The From addresses the client asked for. The mail account on the server must be allowed to send as them. */
    'mail_from' => [
        'drafts' => env('MAIL_FROM_BOOKINGS', 'bookings@yourflighthub.co.uk'),
        'receipts' => env('MAIL_FROM_NOREPLY', 'noreply@yourflighthub.co.uk'),
    ],

    /*
    | Settings: key => [default, type, group, label].
    | Types: string, text, int, decimal, bool, time, image.
    */
    'settings' => [
        'company_name' => ['Your Flight Hub Ltd', 'string', 'Company', 'Company name'],
        'company_logo' => ['', 'image', 'Company', 'Company logo'],
        'company_email' => ['info@yourflighthub.co.uk', 'string', 'Company', 'Company e-mail'],
        'company_phone' => ['', 'string', 'Company', 'Company phone (printed on documents)'],
        'company_address' => ['Office No 17668, 182-184 High Street North, London, England, E6 2JA', 'string', 'Company', 'Company address (printed on documents)'],
        'timezone' => [env('APP_TIMEZONE', 'Asia/Karachi'), 'string', 'Company', 'Company time zone'],
        'base_currency' => ['GBP', 'string', 'Company', 'Base currency'],
        'bank_details_text' => ['', 'text', 'Company', 'Bank details printed in payment-request e-mails'],

        'invoice_prefix' => ['YFHL', 'string', 'Bookings', 'Invoice prefix'],
        'invoice_terms' => [$invoiceTerms, 'text', 'Bookings', 'Terms and conditions printed on customer invoices'],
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

        'inquiry' => ['Inquiries', 'Flight sales', $all],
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
        // Works with the people under them (user form > Manager): sees their records, adds their fines, leaves and targets.
        'team-manager' => ['Team Manager', 'team', [
            'dashboard' => 'V', 'inquiry' => 'VCEU', 'followup' => 'VCEU', 'booking' => 'VCEU', 'payment' => 'VCEU',
            'document' => 'VCEU', 'booking_draft' => 'VCEU', 'customer' => 'VEU', 'performance' => 'V', 'target' => 'VC',
            'supplier' => 'V', 'airline' => 'V', 'user' => 'V', 'department' => 'V', 'designation' => 'V',
            'attendance' => 'V', 'leave' => 'VCEU', 'restriction' => 'VC', 'advance' => 'V', 'salary' => 'V',
            'my_salary' => 'V', 'team_salary' => 'V',
        ]],
        'team-leader' => ['Team Leader', 'team', [
            'dashboard' => 'V', 'inquiry' => 'VCEU', 'followup' => 'VCEU', 'booking' => 'VCEU', 'payment' => 'VCEU',
            'document' => 'VCEU', 'booking_draft' => 'VCEU', 'customer' => 'V', 'performance' => 'V', 'target' => 'V',
            'supplier' => 'V', 'airline' => 'V', 'user' => 'V',
            'attendance' => 'V', 'leave' => 'VCEU', 'restriction' => 'V', 'my_salary' => 'V', 'team_salary' => 'V',
        ]],
        'agent' => ['Agent', 'own', [
            'dashboard' => 'V', 'inquiry' => 'VCEU', 'followup' => 'VCEU', 'booking' => 'VCEU', 'payment' => 'VCEU',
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
    'cron_key' => env('CRON_KEY'),
    'discord_webhook_url' => env('DISCORD_WEBHOOK_URL'),
    // One webhook per Discord channel (App\Enums\DiscordChannel). Flight reminders and the daily sales report
    // fall back to DISCORD_WEBHOOK_URL; any other channel left empty is only written to the log.
    'discord_webhooks' => [
        'flight_reminders' => env('DISCORD_WEBHOOK_FLIGHT_REMINDERS'),
        'daily_sales_report' => env('DISCORD_WEBHOOK_DAILY_SALES_REPORT'),
        'sales_team' => env('DISCORD_WEBHOOK_SALES_TEAM'),
        'new_leads' => env('DISCORD_WEBHOOK_NEW_LEADS'),
        'fines' => env('DISCORD_WEBHOOK_FINES'),
        'attendance' => env('DISCORD_WEBHOOK_ATTENDANCE'),
        'follow_ups' => env('DISCORD_WEBHOOK_FOLLOW_UPS'),
        'due_date' => env('DISCORD_WEBHOOK_DUE_DATE'),
    ],
    'document_disk' => env('DOCUMENT_DISK', 'local'),
    'cloudinary_url' => env('CLOUDINARY_URL'),
];
