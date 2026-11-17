# Adjusting the system

Step-by-step recipes for the changes the client is most likely to ask for. Each names the exact files to touch.

**Every change, whatever it is:**

1. Make the change in the files below.
2. Add or update a feature test and tag it with the requirement ID: `->group('BKG-10')`.
3. Add or update the row in `docs/REQUIREMENTS.md` and a line in `docs/CHANGELOG.md`.
4. Run `vendor/bin/pint --dirty`, `vendor/bin/phpstan analyse --memory-limit=2G` and `php artisan test`.

Many changes need **no code**. Check Settings (Control → Settings) and Lookups (Control → Lookups) first: reminder window and send days, invoice prefix, working days, late rules, bonus threshold and amount, leave allowances, upload size and types, time zone, company name and logo, animations switch; and every drop-down list (titles, classes, flight types, payment methods, payment sources, document categories, follow-up outcomes).

---

## Add a field to the booking form

Example: a "Meal preference" text field on the booking.

1. **Migration:** `php artisan make:migration add_meal_preference_to_bookings_table --no-interaction`, then `$table->string('meal_preference', 120)->nullable()->after('booking_class');` (and `dropColumn` in `down()`). Run `php artisan migrate`.
2. **Validation:** `app/Http/Requests/SaveBookingRequest.php` → add `'meal_preference' => ['nullable', 'string', 'max:120']` to `rules()` and a label in `attributes()`.
3. **Saving:** `app/Services/Booking/BookingService.php` → add `'meal_preference'` to `FIELDS` (used by create and update). Duplicate file copies every column except the ones listed in `duplicate()`'s `replicate([...])`, so add it there only if it must **not** be copied.
4. **Form:** `resources/views/sales/bookings/form.blade.php` → add `<x-form.input name="meal_preference" label="Meal preference" :value="$booking?->meal_preference" />` in Part 1. A drop-down from a lookup: add the list to `config/yourflights.php` → `lookups`, run `php artisan db:seed --class=LookupSeeder`, and use `<x-form.select name="..." :options="\App\Support\Lookup::options('your_group')" />`.
5. **Show it:** `resources/views/sales/bookings/show.blade.php` (Overview tab). On the list: `resources/views/sales/bookings/index.blade.php` and the CSV columns in `BookingController::export()`. Searchable: add the column to the search in `app/Services/Booking/BookingListQuery.php`.
6. **Factory and demo data:** `database/factories/BookingFactory.php`.
7. **Test:** extend "the booking form validates its required rules on the server" in `tests/Feature/Sales/BookingLifecycleTest.php` (group `BKG-10`).

A field on each **passenger**: the same steps with the `booking_passengers` table, `PASSENGER_FIELDS` in `BookingService`, the `passengers.*.` rules in `SaveBookingRequest`, and the passenger block template in `form.blade.php` (the block is cloned by `public/assets/app/booking-form.js`, which needs no change for plain fields).

The audit trail picks up the new column automatically (`app/Traits/Auditable.php`).

## Add a booking stage

Example: "Ticketed" between Issued and Clear.

1. `app/Enums/BookingStage.php` → add `case Ticketed = 'ticketed';` and update `label()`, `badge()`, `position()`, `next()`, `previous()`, `allowedMoves()` and `isLocked()`. Stages are a string column cast to the enum (decision 11), so **no migration**.
2. Lists and counts: `app/Http/Controllers/Sales/BookingController.php` (`index()` counts per stage) and the button strip in `config/menu.php` (Booking → sub-links) if the stage gets its own list.
3. Detail page gates: `resources/views/sales/bookings/show.blade.php` loops over `BookingStage::cases()`, so the new gate appears; set its position in the `.gate-plane-N` CSS in `public/assets/app/app.css` (one rule per gate).
4. Dashboard pipeline: `app/Services/Performance/DashboardService.php` → `pipeline()`.
5. Audit archive: entries move to the archive when a booking reaches **Clear** (`app/Http/Controllers/Admin/AuditController.php`); leave it unless the client wants the new stage to archive too.
6. Test: extend "stages move booking → issued → clear and back, and nothing else" (`tests/Feature/Sales/BookingLifecycleTest.php`, group `BKG-01`) and the inline JS map in `show.blade.php` (`{ booking: 0, issued: 1, clear: 2 }`).

## Add a role or a feature

**A role** needs no code: Role screen → Add role, tick the grid, choose the scope per module. To make it part of every fresh install, also add it to `config/yourflights.php` → `roles` (`'slug' => ['Name', 'own|team|all', ['feature' => 'VCEUD', ...]]`) and run `php artisan db:seed --class=RoleSeeder` (it only adds what is missing and never overwrites a grid someone edited).

**A feature (module)**, for example "Visa applications":

1. `config/yourflights.php` → `features`: `'visa' => ['Visa applications', 'Flight sales', $all]` (the list of switches the module uses; unused switches are greyed out on the Role screen). Add letters for it to each role in `roles`.
2. Run `php artisan db:seed --class=FeatureSeeder` and `php artisan db:seed --class=RoleSeeder`.
3. Routes in `routes/sales.php` (or the area file): `Route::crud('visas', VisaController::class);` for list/add/edit/delete with a confirmation page. A simple module can extend `app/Http/Controllers/ResourceController.php` (see `DepartmentController` for the smallest example) with a Form Request from `php artisan make:request`.
4. **Map every route** in `config/permissions.php`: `'sales.visas' => 'visa'` under `resources` maps all CRUD routes; custom actions go under `custom` (`'sales.visas.approve' => ['visa', 'update']`). An unmapped route is denied and `tests/Feature/Access/RouteMapCompletenessTest.php` fails, so you cannot forget.
5. Data scope (own/team/all): add `use VisibleToUser;` and `public const SCOPE_FEATURE = 'visa';` to the model (`OWNER_COLUMN` if the owner column is not `created_by`).
6. Menu: `config/menu.php` (`'feature' => 'visa'` hides it from roles without View).
7. Audit: `use Auditable;` on the model.
8. Tests: add a fixture for any `{id}` route to `tests/Support/RouteProbe.php`; the permission matrix test then checks every role against its grid automatically.

## Change a formula

| Formula | File | Test |
|---|---|---|
| Booking: passenger total, sale price, supplier cost in GBP, card charges, **profit**, remaining | `app/Services/Booking/BookingCalculator.php` (server, authoritative) and the live preview in `public/assets/app/booking-form.js` (`figures = {...}`) | `tests/Unit/BookingCalculatorTest.php` |
| Salary: daily rate, deductions, lates, bonus, net, net GBP | `app/Services/Payroll/PayrollService.php` → `calculate()` | `tests/Unit/PayrollCalculationTest.php` |
| Conversion rate, margin | `app/Services/Performance/PerformanceService.php` → `figures()` | `tests/Feature/Sales/PerformanceTest.php` |
| Supplier balance | `app/Services/Ledger/LedgerService.php` | `tests/Feature/Finance/LedgerAndReconciliationTest.php` |
| Reconciliation scoring | `app/Services/Reconciliation/ReconciliationMatcher.php` → `score()` | same file |

Always do money with `App\Support\Money` (bcmath strings, round half up only at the end), never floats. Update the worked example in the test first, then the code. Saved bookings and slips keep their stored figures; a booking is recomputed the next time it is saved.

## Add a currency

No code. Finance → Exchange rates → **Add currency** (code, name, symbol), then add its first rate ("1 unit = X GBP"). It appears in the booking form's supplier-cost currency, supplier payments and adjustments. To include it in fresh installs, add it to `config/yourflights.php` → `currencies` and run `php artisan db:seed --class=CurrencySeeder`.

## Add a draft type

No code for an informational type: Flight sales → Draft types → Add (Creator only). Fields are a list of `{key, label, type: text|textarea|date|number|select, required, options}`; a `prefill` key copies a booking column into the field when a draft is started.

A type that **changes the booking** when applied (like the date change): add its slug constant in `app/Models/DraftType.php`, handle it in `app/Services/Booking/DraftService.php` → `apply()` (inside the existing transaction), and show the Apply button for it in `resources/views/sales/drafts/show.blade.php`. To seed it on fresh installs, add it to `database/seeders/DraftTypeSeeder.php`. Test in `tests/Feature/Sales/DraftTest.php` (group `DRF-04`).

## Change the reminder window

No code. Settings → Bookings:

- `reminder_min_days` / `reminder_max_days` (default 1 and 3) — the Flight reminder list, the red badge and the dashboard widget.
- `reminder_send_days` (default `3,1`) — which days before departure the Discord message and the client e-mail go out.
- `flight_reminder_time` — when the daily job runs (company time zone).

Code, if the rule itself changes: `app/Models/Booking.php` → `scopeInReminderWindow()` and `app/Services/Notifications/ReminderService.php`. Tests: `tests/Feature/Notifications/SchedulerTest.php` and `tests/Feature/Sales/BookingLifecycleTest.php` (groups `REM-01`, `REM-04`).

## Change the invoice prefix

No code. Settings → Bookings → `invoice_prefix` (default `YFHL`). New bookings get the new prefix; old numbers never change, and the counter continues (numbers are never reused, so changing the prefix does not restart at 1). Code: `app/Services/Invoice/InvoiceNumberGenerator.php`. Draft numbers (`DR-000001`) use the same generator with their own counter.

## Add a dashboard widget

1. Data: a public method in `app/Services/Performance/DashboardService.php` that takes the `User` and uses `Booking::query()->visibleTo($user)` (or the model's `visibleTo` scope) so the widget respects own/team/all.
2. Controller: `app/Http/Controllers/DashboardController.php` → pass it to the view, only when the user can view the feature (`$user->canDo('feature')`, the pattern used there).
3. View: a `<x-card>` in `resources/views/dashboard/index.blade.php`; numbers with `data-count-to`, bars with `progress-fill` (see `docs/ANIMATIONS.md`). A chart: `<x-chart>` (`public/assets/app/charts.js`).
4. Test: add assertions to "the dashboard shows every widget for the creator" and "dashboard widgets only count the user's own bookings for an agent" in `tests/Feature/Sales/PerformanceTest.php`.

## Add a new report

Example: "Sales by airline".

1. Query: a method in the matching service (for example `app/Services/Performance/PerformanceService.php`), scoped with `visibleTo($user)`.
2. Route: `routes/sales.php` → `Route::get('reports/airlines', [ReportController::class, 'airlines'])->name('reports.airlines');` plus `.export` / `.pdf` routes if needed.
3. Permission: map the route names in `config/permissions.php` → `custom` (for example `['performance', 'view']`), or add a new feature (see above).
4. Controller and view: `php artisan make:controller Sales/ReportController --no-interaction`; a view in `resources/views/sales/reports/` using `<x-page-header>`, `<x-filters>` and `<x-table>`.
5. Exports: CSV with `response()->streamDownload()` (see `BookingController::export()`), Excel with an export class in `app/Exports/` (see `LedgerStatementExport`), PDF with a view in `resources/views/pdf/` rendered by dompdf (see `LedgerController::pdf()`).
6. Menu: `config/menu.php`.
7. Tests: a feature test for figures and scope; the permission matrix covers the new routes once mapped.
