<?php

use App\Models\Booking;
use App\Models\Customer;
use Illuminate\Support\Facades\File;

/*
| The animation catalogue (section 4). Each entry is listed in docs/ANIMATIONS.md with its file;
| this test keeps that list true: the screen renders, and the file still carries the hook.
*/

dataset('animation catalogue', [
    // Global (every page)
    'ANI-01 page enter' => ['ANI-01', 'dashboard', [
        'resources/views/layouts/app.blade.php' => ['page-fade'],
        'resources/views/dashboard/index.blade.php' => ['data-anim-stagger'],
        'public/assets/app/animations.js' => ['sidebar-enter'],
    ]],
    'ANI-02 route bar' => ['ANI-02', 'dashboard', [
        'resources/views/layouts/app.blade.php' => ['<x-anim.route-bar'],
        'resources/views/components/anim/route-bar.blade.php' => ['route-bar-plane'],
        'public/assets/app/animations.js' => ['routeBar.start()'],
    ]],
    'ANI-03 sidebar' => ['ANI-03', 'dashboard', [
        'public/assets/app/animations.css' => ['.nav-link:hover > .icon', '.nav-children:not([hidden])', '.sidebar-collapse .icon'],
        'public/assets/app/animations.js' => ['active.animate('],
    ]],
    'ANI-04 cards and buttons' => ['ANI-04', 'dashboard', [
        'public/assets/app/animations.css' => ['.lift:hover', 'yf-shine', '.primary-button:active'],
        'public/assets/app/animations.js' => ['yf-ripple'],
    ]],
    'ANI-05 top bar' => ['ANI-05', 'dashboard', [
        'resources/views/partials/topbar.blade.php' => ['clock-digit', 'bell', 'count-badge'],
        'public/assets/app/app.js' => ['is-ringing', "'is-pop'"],
    ]],
    'ANI-06 numbers and charts' => ['ANI-06', 'dashboard', [
        'resources/views/components/stat-card.blade.php' => ['data-count-to'],
        'public/assets/app/animations.css' => ['.progress-fill.is-in', '[data-grow="y"]'],
        'public/assets/app/charts.js' => ['bars grow from the baseline'],
    ]],
    'ANI-07 toasts' => ['ANI-07', 'dashboard', [
        'public/assets/app/app.js' => ['toast-plane', 'check-draw'],
        'public/assets/app/animations.css' => ['yf-fly-off', '.toast.is-error'],
    ]],
    'ANI-08 modals, menus, tabs' => ['ANI-08', 'dashboard', [
        'public/assets/app/animations.css' => ['dialog[open]', '.header-popover', '.tabs-underline'],
        'resources/views/components/tabs.blade.php' => ['tabs-underline'],
    ]],
    'ANI-09 forms' => ['ANI-09', 'people.departments.create', [
        'public/assets/app/animations.css' => ['.c-field.has-error input', '.c-form-error:not(:empty)', 'select:focus'],
        'resources/views/components/button.blade.php' => ['btn-loader'],
    ]],
    'ANI-10 tables' => ['ANI-10', 'people.departments.index', [
        'resources/views/components/table.blade.php' => ['stagger-rows'],
        'public/assets/app/animations.css' => ['.sort-icon', '.skeleton::after', '.c-status.is-swap'],
        'public/assets/app/app.js' => ['skeleton', "'is-swap'"],
    ]],
    'ANI-11 scroll reveal and parallax' => ['ANI-11', 'dashboard', [
        'public/assets/app/animations.js' => ['IntersectionObserver', 'data-parallax'],
        'resources/views/components/scenes/hero.blade.php' => ['data-parallax'],
    ]],
    'ANI-12 confirm delete' => ['ANI-12', 'people.departments.index', [
        'resources/views/components/confirm-delete.blade.php' => ['confirm-icon', 'hold-button'],
        'public/assets/app/app.js' => ['.hold-button'],
    ]],
    'ANI-13 scenes on errors and empty states' => ['ANI-13', 'people.departments.index', [
        'resources/views/errors/layout.blade.php' => ['x-scenes.error'],
        'resources/views/components/empty-state.blade.php' => ['x-scenes.empty'],
    ]],

    // Login and dashboard
    'ANI-14 login' => ['ANI-14', 'login', [
        'resources/views/layouts/auth.blade.php' => ['x-scenes.login'],
        'resources/views/auth/login.blade.php' => ['takeoff', 'is-wrong', 'turbulence-icon'],
    ]],
    'ANI-15 hero and greeting' => ['ANI-15', 'dashboard', [
        'resources/views/dashboard/index.blade.php' => ['x-scenes.hero', 'greeting'],
        'resources/views/components/scenes/hero.blade.php' => ['sc-plane', 'sc-moon'],
    ]],
    'ANI-16 today\'s booking' => ['ANI-16', 'dashboard', [
        'resources/views/dashboard/index.blade.php' => ['stagger-rows', 'row-new'],
    ]],
    'ANI-17 booking pipeline' => ['ANI-17', 'dashboard', [
        'resources/views/dashboard/index.blade.php' => ['pipeline', 'data-grow'],
    ]],
    'ANI-18 upcoming flights' => ['ANI-18', 'dashboard', [
        'resources/views/dashboard/index.blade.php' => ['split-flap', 'pulse-fast'],
    ]],
    'ANI-19 payment sources' => ['ANI-19', 'dashboard', [
        'resources/views/dashboard/index.blade.php' => ['sources', 'progress-fill', 'data-count-to'],
    ]],
    'ANI-20 top destinations and target' => ['ANI-20', 'dashboard', [
        'resources/views/dashboard/index.blade.php' => ['x-scenes.route-map'],
        'resources/views/components/scenes/route-map.blade.php' => ['sc-pin-ring', 'data-draw'],
        'resources/views/partials/target-strip.blade.php' => ['climb-plane'],
    ]],
    'ANI-21 KPI chips' => ['ANI-21', 'dashboard', [
        'resources/views/partials/topbar.blade.php' => ['data-count-to', 'pulse-soft'],
    ]],

    // Sales area
    'ANI-22 stage pipeline' => ['ANI-22', 'booking', [
        'resources/views/sales/bookings/show.blade.php' => ['gate-plane', 'data-stage-form'],
        'resources/views/sales/bookings/index.blade.php' => ['data-stage-inline'],
    ]],
    'ANI-23 booking form' => ['ANI-23', 'sales.bookings.create', [
        'public/assets/app/booking-form.js' => ["'expand-in'", 'anim.tick(', "'data-draw'"],
    ]],
    'ANI-24 save stamp' => ['ANI-24', 'booking', [
        'resources/views/sales/bookings/show.blade.php' => ['stamp-in'],
        'public/assets/app/animations.css' => ['yf-stamp'],
    ]],
    'ANI-25 duplicate clone' => ['ANI-25', 'sales.bookings.index', [
        'resources/views/sales/bookings/index.blade.php' => ['YF.anim.ghost'],
        'resources/views/sales/bookings/show.blade.php' => ['YF.anim.ghost'],
    ]],
    'ANI-26 boarding pass' => ['ANI-26', 'booking', [
        'resources/views/sales/bookings/show.blade.php' => ['boarding-pass'],
        'resources/views/components/tabs.blade.php' => ['tabs-underline'],
    ]],
    'ANI-27 payments tab' => ['ANI-27', 'booking', [
        'resources/views/sales/bookings/show.blade.php' => ['paid-share', 'YF.anim.confetti', 'odometer'],
    ]],
    'ANI-28 inquiries and follow-up tags' => ['ANI-28', 'sales.followups.index', [
        'resources/views/sales/inquiries/index.blade.php' => ['row-new'],
        'resources/views/sales/inquiries/show.blade.php' => ['avatar-glide'],
        'resources/views/sales/followups/table.blade.php' => ['tag-red', 'row-green'],
        'resources/views/partials/followup-tags.blade.php' => ['pulse-fast', 'pulse-soft'],
    ]],
    'ANI-29 drafts' => ['ANI-29', 'sales.drafts.index', [
        'resources/views/sales/drafts/panel.blade.php' => ['fan-stack'],
        'resources/views/sales/drafts/index.blade.php' => ['chip-step'],
    ]],
    'ANI-30 performance' => ['ANI-30', 'sales.performance.index', [
        'resources/views/sales/performance/index.blade.php' => ['medal', 'rank-slide'],
        'public/assets/app/charts.js' => ['morphs'],
    ]],
    'ANI-31 customer history' => ['ANI-31', 'customer', [
        'resources/views/sales/customers/history.blade.php' => ['data-anim-stagger'],
    ]],
    'ANI-32 documents' => ['ANI-32', 'booking', [
        'resources/views/sales/documents/panel.blade.php' => ['dropzone', 'drop-plane', 'thumb-pop', 'data-doc-preview'],
    ]],

    // People and payroll
    'ANI-33 permission grid' => ['ANI-33', 'people.roles.create', [
        'resources/views/people/roles/form.blade.php' => ['perm-cell', 'is-auto', 'data-perm-row-all'],
        'resources/views/people/users/index.blade.php' => ['online-dot'],
    ]],
    'ANI-34 attendance' => ['ANI-34', 'people.attendance.index', [
        'resources/views/people/attendance/index.blade.php' => ['timeline-fill', 'chip-shake'],
    ]],
    'ANI-35 leave' => ['ANI-35', 'people.leaves.index', [
        'resources/views/people/leaves/index.blade.php' => ['range-sweep', 'balance-ring'],
    ]],
    'ANI-36 restrictions and fines' => ['ANI-36', 'people.penalties.index', [
        'resources/views/people/penalties/index.blade.php' => ['row-red-edge'],
    ]],
    'ANI-37 salary' => ['ANI-37', 'people.salaries.index', [
        'resources/views/people/salaries/slip.blade.php' => ['net-reveal', 'data-count-to'],
        'resources/views/people/salaries/show.blade.php' => ['sparkle'],
    ]],

    // Finance and control
    'ANI-38 exchange rates' => ['ANI-38', 'finance.rates.index', [
        'resources/views/finance/rates/index.blade.php' => ['split-flap'],
    ]],
    'ANI-39 supplier ledger' => ['ANI-39', 'finance.ledger.index', [
        'resources/views/finance/ledger/index.blade.php' => ['progress-fill'],
        'resources/views/finance/ledger/statement.blade.php' => ['odometer', 'stagger-rows'],
    ]],
    'ANI-40 bank reconciliation' => ['ANI-40', 'finance.reconciliation.index', [
        'resources/views/finance/reconciliation/index.blade.php' => ['snap-together', 'row-green', 'pulse-soft'],
    ]],
    'ANI-41 audit trail' => ['ANI-41', 'admin.audit.index', [
        'resources/views/partials/audit-timeline.blade.php' => ['data-anim-stagger', '<details'],
    ]],
    'ANI-42 settings and lookups' => ['ANI-42', 'admin.lookups.index', [
        'resources/views/admin/settings/index.blade.php' => ['saved-check'],
        'resources/views/components/form/checkbox.blade.php' => ['toggle-spring'],
        'resources/views/admin/lookups/index.blade.php' => ['draggable', 'settle'],
    ]],
    'ANI-43 notifications' => ['ANI-43', 'notifications.index', [
        'resources/views/partials/notification-items.blade.php' => ['unread-dot'],
        'public/assets/app/animations.css' => ['.header-notification-list > *', '.unread-dot.is-read'],
    ]],
]);

test('each catalogue animation is wired into its screen', function (string $id, string $screen, array $hooks) {
    $creator = creator();

    $url = match ($screen) {
        'booking' => route('sales.bookings.show', Booking::factory()->ownedBy($creator)->create()->id),
        'customer' => route('sales.customers.show', Customer::query()->create(['title' => 'Mr', 'name' => 'Test Traveller', 'phone' => '+447700900111'])->id),
        default => route($screen),
    };

    if ($screen !== 'login') {
        $this->actingAs($creator);
    }
    $this->get($url)->assertOk();

    foreach ($hooks as $file => $needles) {
        $source = File::get(base_path($file));
        foreach ($needles as $needle) {
            expect(str_contains($source, $needle))->toBeTrue("{$id}: [{$needle}] is missing from {$file}");
        }
    }

    expect(File::get(base_path('docs/ANIMATIONS.md')))->toContain($id);
})->with('animation catalogue')->group('ANI-01', 'ANI-02', 'ANI-03', 'ANI-04', 'ANI-05', 'ANI-06', 'ANI-07', 'ANI-08', 'ANI-09', 'ANI-10', 'ANI-11', 'ANI-12', 'ANI-13', 'ANI-14', 'ANI-15', 'ANI-16', 'ANI-17', 'ANI-18', 'ANI-19', 'ANI-20', 'ANI-21', 'ANI-22', 'ANI-23', 'ANI-24', 'ANI-25', 'ANI-26', 'ANI-27', 'ANI-28', 'ANI-29', 'ANI-30', 'ANI-31', 'ANI-32', 'ANI-33', 'ANI-34', 'ANI-35', 'ANI-36', 'ANI-37', 'ANI-38', 'ANI-39', 'ANI-40', 'ANI-41', 'ANI-42', 'ANI-43');
