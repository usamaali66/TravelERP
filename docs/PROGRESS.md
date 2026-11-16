# Build progress

Source of truth: `C:\laragon\bin\YourFlights_ERP_Build_Spec.md` (phases in section 26, definition of done in section 27).
Template: `/front` (Veylix static export). App: repository root. Local URL: http://dashboardtemplate.test

## Status

| Phase | What | Status |
|---|---|---|
| 0 | Project, packages, template inventory, theme, animation system, layouts, components, login, error pages | **In progress** (docs TEMPLATE_MAP / ANIMATIONS still to write) |
| 1 | Auth, settings, lookups, roles and permissions, users, departments, designations, audit foundation | In progress (engine done; screens and tests pending) |
| 2 | Suppliers, airlines, currencies, exchange rates, customers | Not started |
| 3 | Bookings (calculator, invoice numbers, form, payments, stages, duplicate, lists, detail) | Not started |
| 4 | Documents, Flight Details uploads, drafts and draft types | Not started |
| 5 | Inquiries + public API, follow-ups, notifications, reminders, scheduler | Not started |
| 6 | Performance, graphs, targets, dashboard widgets | Not started (dashboard view + services already written) |
| 7 | Attendance, leave, penalties, deposits, advances, salary | Not started |
| 8 | Supplier ledger, bank reconciliation | Not started |
| 9 | Audit UI, settings polish, responsive pass | Not started |
| 10 | Demo seeder, docs, full test and static-analysis run | Not started |

## Done so far

- Packages: dompdf, maatwebsite/excel, cloudinary SDK, mews/purifier, larastan, Laravel Boost. Chart.js and Quill served locally.
- `php artisan template:recolor`: copies the template CSS/JS/font to `public/assets/template/` and re-colours every warm colour to blue.
- `public/assets/app/`: `theme.css` (tokens), `app.css` (new components), `animations.css` + `animations.js` (`data-anim` API, route bar, scenes), `app.js` (toasts, menus, dialogs, tabs, clock, polling), `charts.js`.
- Blade: `layouts/app`, `layouts/auth`, sidebar/top bar partials, components (card, page-header, stat-card, table, th, form/*, badge, button, modal, confirm-delete, filters, tabs, chart, flash, empty-state, can, icon, anim/*, scenes/*), error pages 403/404/419/500/503.
- Database: all tables from section 22 (4 migrations), audit-log immutability triggers (MySQL + SQLite).
- All 46 models with relations, casts and scopes. Enums. `Money`, `Settings`, `Lookup`, `PermissionMap`.
- Access engine: `PermissionService` (role grid cache), `ScopeResolver` (own/team/all), `EnsurePermission` middleware, `ScopedPolicy`, `OperationNotAllowed` (pop-up + redirect / JSON 403 + audit), `@perm` directive.
- Audit: `AuditLogger` + `Auditable` trait.
- Sign-in (throttle 5/min, login history, attendance check-in/out, forced password change), profile, notifications, public inquiry API endpoint.
- Seeders: settings, lookups, features, roles + default grid, currencies, departments, designations, draft types, Creator from `.env`.
- Verified in the browser: login page and app shell render in blue/white with no console errors.

## Next

1. Phase 1 screens: roles (grid), users, departments, designations, settings, lookups; policies; tests (route-map completeness, permission matrix).
2. Then phases 2 to 10 in order.

## Notes for the next session

- Local admin sign-in is in `.env` (`ADMIN_EMAIL`, `ADMIN_PASSWORD`).
- Writing PHP through shell heredocs is unreliable on this machine; create files with the editor tools.
