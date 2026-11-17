# Changelog

All notable changes. When the client asks for a change: follow `docs/ADJUSTING.md`, add a test, update `docs/REQUIREMENTS.md` and add a line here.

## 1.0.0 — 2026-11-18

First complete release, built in phases (one commit each).

- **Phase 0:** project setup, template re-colour to light blue and white (`template:recolor`), theme tokens, animation system (`animations.css/js`, `data-anim` API, route bar, travel scenes), layouts, components, animated login and error pages.
- **Phase 1:** sign-in, settings, lookups, roles with the permission grid and data scope, users, departments, designations, audit-trail foundation (immutable, with database triggers).
- **Phase 2:** suppliers, airlines, currencies, manual exchange rates, customers.
- **Phase 3:** bookings: calculator (worked example 800 / 650 / 150 / 500), never-reused invoice numbers, form, payments, receipts, payment requests, stages, duplicate file, lists and detail page.
- **Phase 4:** documents (local and Cloudinary drivers, preview, replace, purge, audited passport views), Flight Details images, drafts and draft types.
- **Phase 5:** inquiries and the public API, follow-ups and tags, notifications, flight reminders, due-date alerts, Discord digest, scheduler.
- **Phase 6:** performance board, conversion, graphs, targets, dashboard widgets.
- **Phase 7:** attendance screen, leave (4-day leave deducts 4), restrictions and fines, security deposits, advances, salary slips (worked example net PKR 47,500), my and team salary.
- **Phase 8:** supplier ledger (summary, statements, payments, adjustments, PDF/Excel) and bank reconciliation (CSV import, suggestions, match, dispute, report).
- **Phase 9:** audit trail screen with archive and export, demo seeder, smoke and responsive pass.
- **Phase 10:** Larastan level 5 clean with no ignores or baseline; factories for every model; booking-list stage moves in place (badge cross-fade, row sweep); latest note with author and date on the booking list; document preview in a dialog; inquiry assignee avatar glide; bell shimmer while loading; exchange-rate overrides on new bookings are now audited; animation catalogue test; documentation (`REQUIREMENTS`, `ADJUSTING`, `RUNBOOK`, `TEMPLATE_MAP`, `ANIMATIONS`, `README`).
