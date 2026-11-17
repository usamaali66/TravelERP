# Template map

The supplied template ("Veylix", in `/front`) is a static export of a commerce admin: 96 HTML pages, one compiled stylesheet, one small script and PNG chart images. The app reuses its layout and component classes, re-coloured to light blue and white. The `/front` folder is the untouched source; `php artisan template:recolor` copies the needed assets into `public/assets/template/assets/` and rewrites every warm colour (decision 3 in `DECISIONS.md`).

## Libraries and assets

| Template asset | What it is | Used as |
|---|---|---|
| `assets/index-pOWtHxrr.css` | Compiled Tailwind stylesheet with all component classes | Loaded on every page (re-coloured copy in `public/assets/template/assets/`), then `theme.css`, `app.css`, `animations.css` on top |
| `assets/veylix.js` | Sidebar collapse, mobile drawer, nav groups | Loaded by `layouts/app.blade.php` |
| `assets/manrope-latin-wght-normal-*.woff2` | Manrope variable font | Served locally (no Google Fonts) |
| `assets/charts/*.png` | Pictures of charts (no chart library) | Not used: charts are drawn with Chart.js 4 (`public/assets/vendor/chartjs`, decision 5) through `<x-chart>` |
| `assets/images/veylix-logo.svg`, `favicon.svg` | Brand | Replaced by the YourFlights logo and favicon (`public/assets/img`); the logo can be uploaded in Settings |
| `assets/images/products.webp` | Isometric warehouse illustration | Replaced by the travel hero scene `<x-scenes.hero>` |
| (none) | Rich-text editor | Quill 2 served locally (`public/assets/vendor/quill`, decision 6) |

## Layout pieces → Blade

| Template piece (class) | Blade view / component |
|---|---|
| App shell `.app-shell`, page layout | `resources/views/layouts/app.blade.php` |
| Sidebar `.sidebar`, `.navigation`, `.nav-link`, `.nav-parent`, `.nav-children`, `.nav-group-label` | `resources/views/partials/sidebar.blade.php` (items from `config/menu.php`) |
| Top bar: search pill, `.header-metric` chips, `.header-menu-wrap`, `.header-popover` (notifications, profile) | `resources/views/partials/topbar.blade.php`, `partials/notification-items.blade.php` |
| Shared `<head>` | `resources/views/partials/head.blade.php` |
| Cards `.glass-card`, `.card-heading` | `<x-card>` (`components/card.blade.php`) |
| Metric cards `.metric-card`, `.metric-copy`, `.icon-tile` | `<x-stat-card>` |
| Tables `.c-table`, `.table-link`, `.c-row-actions`, `.c-pagination` | `<x-table>`, `<x-th>`, `partials/pagination.blade.php`, `crud/index.blade.php` |
| Toolbar filters `.c-toolbar`, `.c-filter` | `<x-filters>` |
| Status badges `.c-status`, `.badge` | `<x-badge>` |
| Alerts `.alert` | `components/flash.blade.php` and inline alerts |
| Tabs | `<x-tabs>` (sliding underline added) |
| Dialogs | `<x-modal>` (native `<dialog>`) |
| Form fields `.c-field`, `.c-form`, `.checkout-switch` | `components/form/{input,select,textarea,date,money,file,checkbox}.blade.php` |
| Buttons `.primary-button`, `.secondary-button`, `.danger-button` | `<x-button>` (with the plane loader) |
| Progress `.progress-track`, `.progress-fill` | Used directly in views (fills animate) |
| Page header and breadcrumb | `<x-page-header>` |
| Empty states | `<x-empty-state>` with `<x-scenes.empty>` |
| Confirm delete | `<x-confirm-delete>` and `crud/delete.blade.php` |
| Login page | No login page in the template. Built from its `.glass-card` and form classes: `layouts/auth.blade.php`, `auth/login.blade.php`, `<x-scenes.login>` |
| Profile page | Built from the profile popover and form classes: `profile/show.blade.php` |
| Error pages | `errors/layout.blade.php` + `errors/{403,404,419,500,503}.blade.php` with `<x-scenes.error>` |

## Template page → Blade view

| Template page | Becomes | Notes |
|---|---|---|
| `index.html` (Overview) | `dashboard/index.blade.php` | Metric cards → user/role/department/designation counts; "Order Fulfillment" → booking pipeline; "Live Shipments" → upcoming flights; "Sales Channels" → payment sources; region list → top destinations with `<x-scenes.route-map>`; warehouse picture → `<x-scenes.hero>`; low-stock list → due-date alerts |
| `commerce-orders.html` | `sales/bookings/index.blade.php` | Booking list with button strip, filters, row actions |
| `commerce-checkout.html` | `sales/bookings/form.blade.php` | Multi-part form, money box, Full/Partial switch |
| Order detail patterns on `commerce-orders.html` | `sales/bookings/show.blade.php` | Boarding-pass header, tabs |
| `commerce-transactions.html` | Booking detail Payments tab, `sales/payments/*` | Payment rows |
| `commerce-payment-links.html` | `sales/payments/request.blade.php` | Plain e-mail payment request (no provider API) |
| `commerce-customers.html` | `sales/customers` list (via `crud/*`), `sales/customers/show.blade.php`, `sales/customers/history.blade.php` | |
| `commerce-suppliers.html` | `sales/suppliers` (via `crud/*`) | |
| `commerce-carriers.html` | `sales/airlines` (via `crud/*`) | |
| `commerce-tickets.html`, `commerce-contacts.html` | `sales/inquiries/index.blade.php`, `sales/inquiries/show.blade.php` | |
| `commerce-automations.html` | `sales/followups/index.blade.php`, `partials/followup-tags.blade.php` | Call list with green/yellow/red tags |
| `commerce-approvals.html` | `sales/drafts/index.blade.php`, `sales/drafts/show.blade.php` | Status chips |
| `commerce-files.html`, `commerce-media.html` | `sales/documents/panel.blade.php` | Folders, thumbnails, drag-and-drop upload |
| `commerce-report-sales.html` | `sales/performance/index.blade.php`, `sales/performance/agent.blade.php` | Charts redrawn with Chart.js |
| `commerce-commissions.html` | `sales/targets/index.blade.php` | Targets and history |
| `commerce-users.html` | `people/users/index.blade.php`, `people/users/show.blade.php`, `people/users/form.blade.php` | |
| `commerce-roles.html`, `commerce-permissions.html` | `people/roles/index.blade.php`, `people/roles/form.blade.php` | Module × switch grid |
| `commerce-teams.html` | `people/departments`, `people/designations` (via `crud/*`) | |
| `commerce-stock.html` (daily rows) | `people/attendance/index.blade.php` | Day timeline bars |
| `commerce-returns.html` (calendar/list patterns) | `people/leaves/index.blade.php` | |
| `commerce-disputes.html` | `people/penalties/index.blade.php`, `people/restrictions` | Fines and rules |
| `commerce-payouts.html` | `people/salaries/*`, `people/my-salary/*`, `people/team-salary/*` | Slip lines and totals |
| `commerce-settlements.html` | `people/securities/*`, `people/advances` | Deposits and advances |
| `commerce-taxes.html` | `finance/rates/index.blade.php` | Exchange rates |
| `commerce-vendor-orders.html` | `finance/ledger/index.blade.php`, `finance/ledger/statement.blade.php` | Supplier ledger and statement |
| `commerce-adjustments.html` | `finance/ledger/adjustment.blade.php`, `finance/ledger/payment.blade.php` | |
| `commerce-report-payments.html` | `finance/reconciliation/index.blade.php`, `finance/reconciliation/report.blade.php` | |
| `commerce-integrations.html` | `finance/bank-accounts` (via `crud/*`), `finance/reconciliation/import.blade.php` | CSV statement import |
| `commerce-audit.html` | `admin/audit/index.blade.php`, `partials/audit-timeline.blade.php` | |
| `commerce-settings-general.html` (and the other `commerce-settings-*` pages) | `admin/settings/index.blade.php` (view and edit modes) | One settings screen grouped by section |
| `commerce-tags.html`, `commerce-attributes.html` | `admin/lookups/index.blade.php` (+ `crud/form`) | Drag to reorder |
| `commerce-notifications.html` | `notifications/index.blade.php` | |
| `commerce-email-templates.html` | `mail/*.blade.php` (`layout`, `receipt`, `payment-request`, `draft`, `flight-reminder`) | Blue palette, no animation |

**Not used** (outside the specification, appendix B "leave it out"): products, variants, categories, brands, collections, stock transfers, warehouses, replenishment, coupons, discounts, gift cards, promotions, campaigns, popups, segments, reviews, testimonials, blog, pages, menus, FAQs, knowledge base, chat, e-mail inbox, AI studio/history/voice/workflows/prompts, marketplace, vendors, providers, applications, store, abandoned carts, cancellations, deliveries, fulfillment, shipping rules, refunds, webhooks, the remaining report pages (channels, customers, inventory, marketing, orders, products, returns, vendors) and the marketplace/SEO/storage/localization/maintenance settings pages.
