# Build progress

Source of truth: `C:\laragon\bin\YourFlights_ERP_Build_Spec.md` (phases in section 26, definition of done in section 27).
Template: `/front` (Veylix static export). App: repository root. Local URL: http://dashboardtemplate.test

## Status

| Phase | What | Status |
|---|---|---|
| 0 | Project, packages, theme, animation system, layouts, components, login, error pages | Done |
| 1 | Auth, settings, lookups, roles and permission grid, users, departments, designations, audit foundation | Done |
| 2 | Suppliers, airlines, currencies, exchange rates, customers | Done |
| 3 | Bookings: calculator, invoice numbers, form, payments, receipts, requests, stages, duplicate, lists, detail | Done |
| 4 | Documents (local + Cloudinary drivers), Flight Details images, drafts and draft types | Done |
| 5 | Inquiries + public API, follow-ups and tags, notifications, reminders, due alerts, Discord, scheduler | Done |
| 6 | Performance board, graphs, targets, dashboard widgets | Done |
| 7 | Attendance screen, leave, restrictions and penalties, deposits, advances, salary, my/team salary | Done |
| 8 | Supplier ledger, bank reconciliation | Done |
| 9 | Audit UI + archive tab, demo seeder, smoke and responsive pass | Done |
| 10 | Docs, factories for every model, Larastan level 5, full run, definition-of-done checks | Done |

Each finished phase is a git commit `phase N: ...`. Run `php artisan test` (Pest, SQLite in memory).

## How the pieces fit (for the next session)

- Routes: `routes/{web,api,sales,people,finance,admin}.php`. Area files are loaded in `bootstrap/app.php` inside `web+auth+app`. `Route::crud()` macro (AppServiceProvider) makes the standard List/Add/Edit/Delete-confirm routes.
- Permissions: every route name must resolve in `config/permissions.php` (resources + suffix rules + custom). `EnsurePermission` denies anything unmapped. `RouteMapCompletenessTest` and `PermissionMatrixTest` enforce it; when you add a route with `{id}` parameters add a fixture in `tests/Support/RouteProbe.php`.
- Data scope: `->visibleTo($user)` (trait `VisibleToUser`, owner column per model) and `$record->isVisibleTo($user)`. Policies: `ScopedPolicy`, `BookingPolicy`, `UserPolicy`.
- Simple CRUD modules extend `App\Http\Controllers\ResourceController` and share `resources/views/crud/*`.
- Money: `App\Support\Money` (bcmath). Settings: `Settings::get()`. Lookups: `Lookup::options()`.
- Dates: `date` columns compare with `whereDate()` (SQLite stores `Y-m-d 00:00:00`); compare dates as strings, not Carbon instants across time zones.
- Views that extend `layouts.app` cannot use the `$shell*` variables (they are composed for the layout only).

## Notes

- Local admin sign-in is in `.env` (`ADMIN_EMAIL`, `ADMIN_PASSWORD`).
- Writing PHP through bash heredocs/sed is unreliable on this machine; use the editor tools or `php -r` replacements.
- Larastan: `phpstan.neon` sets `parseModelCastsMethod: true` so enum and date casts in `casts()` are understood. `ResourceController` is generic (`@extends ResourceController<Model>` on each subclass).
- Animation hooks are checked by `tests/Feature/Theme/AnimationCatalogueTest.php`; keep `docs/ANIMATIONS.md` in step.
