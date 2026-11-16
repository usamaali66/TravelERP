# Decisions

One line per decision the build specification left open: what was chosen and why.

| # | Decision | Why |
|---|---|---|
| 1 | **Laravel 13.42** (PHP 8.3) instead of 12. | The project root was already created with Laravel 13; every package in the spec installs on it. Downgrading would add risk for no benefit. |
| 2 | The app lives in the repository root and the template stays in `/front` (source only). | That is how the folders were supplied. `php artisan template:recolor` copies what the app needs into `public/assets/template/`. |
| 3 | The template CSS is **re-coloured by a command** (`template:recolor`), not by overrides alone. | The template ships one compiled stylesheet with ~1,100 hard-coded beige/yellow hex values and almost no variables, so overriding tokens cannot remove them. The command maps every warm hue to the blue hue and is repeatable. `theme.css` then sets the exact palette tokens on top. |
| 4 | Template pages are **static exports of a React app** (popovers, dialogs, toasts and charts were rendered by its JS, and charts are PNG images). Behaviour is re-implemented in small vanilla JS (`public/assets/app/app.js`); the template CSS classes are reused. | The template has no usable JS beyond the sidebar toggle. |
| 5 | **Chart.js 4** is added locally (`public/assets/vendor/chartjs`). | The template has no chart library (its charts are images). The spec allows Chart.js in that case. |
| 6 | **Quill 2** is added locally for the "Flight Details" editor. | The template has no rich-text editor. |
| 7 | Toasts use the template's own `.toast` style with our JS (no SweetAlert/Toastr). | The template already ships the toast styling. |
| 8 | Icons are one in-house SVG set (`<x-icon>`), not the template's icon files. | The template inlines icons per page with no travel icons (plane, ticket, passport). One set keeps every screen consistent. |
| 9 | `app.timezone` stays **UTC**; `APP_TIMEZONE` seeds the *company* time zone setting. | The spec requires dates stored in UTC and shown in the company zone. Setting Laravel's own time zone to Asia/Karachi would store local times. |
| 10 | Tests run on **SQLite in memory**; development and production use MySQL 8. | Hundreds of permission-matrix requests run in seconds on SQLite. The schema uses portable column types, and the audit-log immutability triggers are created for both drivers. `migrate:fresh --seed` is verified on MySQL. |
| 11 | Status-like columns are `string` columns cast to PHP enums, not MySQL `ENUM`. | Adding a stage or status is then a code change only (see ADJUSTING.md), and the schema stays portable. |
| 12 | Extra services folder `app/Services/Access` (permissions, data scope, users, roles). | The spec's list has no home for the permission engine; keeping it together is clearer than spreading it. |
| 13 | The permission middleware resolves the switch from the **route name** (`config/permissions.php`), not from `perm:feature,switch` parameters on each route. | Section 5.2 requires that nothing relies on someone remembering to add a check; one map plus a completeness test guarantees it. |
| 14 | Sun, lightning and other decorative shapes in the travel scenes are white/blue. Amber appears only for warning status (and the 503 maintenance light). | "Only `--warning` may be amber, and only for warning status." |
| 15 | The login form posts with `fetch` (falls back to a normal post) so the take-off animation can finish before the redirect. | Required by the login animation; without JS the form still works. |
| 16 | Staff photos and the company logo: photos are on the private disk and streamed to signed-in staff; the logo is on the public disk. | The logo must show on the login page; photos are personal data. |
| 17 | "First admin" = the user with the lowest id. | Simplest stable definition for "the first admin cannot be deleted". |
| 18 | Mass assignment is open on models (`$guarded = []`) except `User`. | Every write passes through a Form Request (`validated()` only) and a service; nothing is filled from raw input. |
