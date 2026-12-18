# Changelog

All notable changes. When the client asks for a change: follow `docs/ADJUSTING.md`, add a test, update `docs/REQUIREMENTS.md` and add a line here.

## Client changes — 2026-12-18

- **Payment alerts for the admin:** when a payment is added, every admin (Creator role) gets a prominent notification: a green pop-up with an Open bank reconciliation button, a short aircraft cabin chime and a desktop notification, plus a highlighted row in the bell. It links to the payment in Bank reconciliation, where the receipt is highlighted. Agents and the person who added the payment do not get it. The bell has Turn on desktop alerts and Test sound.

## Client changes — 2026-12-16

- **Logo in the e-mail copy** is served by the portal (`/brand/logo`), not from a file in the public folder, so it shows whichever folder the host serves.
- **Invoice preview:** new **Copy for e-mail** button. It copies the invoice laid out for Outlook and webmail, so it can be pasted straight into a message.
- **Bookings and profit are counted separately:** the bookings count (dashboard, targets, performance, top destinations) goes by the month the booking was made, while profit and sales go by the month it was issued, also when it is Clear now. Moving a booking back to Booking clears its issue date; issuing it again sets it. The bookings count includes every stage; profit and sales only Issued and Clear.
- **Fixed: timed Discord messages were lost.** Reminders and reports run by the cron URL were marked as sent but never posted. They are now posted at once.
- **Creator dashboard:** the top card shows the whole business this month (total sales, bookings, profit, and how much of each is issued) in place of the Creator's own target, and the Total Sales card shows overall (all-time) figures. Everyone else still sees their own.
- **Dashboard:** "Today's Booking" is now **New Bookings**: the bookings created in a month, with the current month first and earlier months one click away.
- **Follow-ups:** passenger name and contact number on every call (filled in from the booking or inquiry), shown in the list and the Discord message; Schedule Call button also on the dashboard.
- **Timed Discord reminders:** they need the every-minute cron job. While it is not running, page visits now post due reminders as a backup, and Settings → System check shows that it is not running.
- **E-mail:** when the mail server refuses the bookings@ / noreply@ address, the message is sent from the mailbox itself with that address as Reply-To. The error now says why, payment requests are sent at once (no queue needed), and Settings has "Send test e-mail".
- **Payment receipt:** new e-mail layout with the company logo and the PDF receipt attached; the PDF also lists passengers and payments.

## Client changes — 2026-12-15

- **Dashboard:** bookings target and profit target are shown together; Due-date alerts (overdue, due today, due soon) and Booking Pipeline swapped places.
- **Inquiries:** number of passengers, and an Agent filter for management.
- **Follow-ups:** messages to the #follow-ups Discord channel when a call is set and when its time arrives (`php artisan followups:remind`, every minute); Agent filter on the follow-up page.
- **Booking stages:** agents can only move a booking into Issued; the Admin, managers and team leaders move files both ways.
- **Passwords:** only the Creator can set or change a password (their own and other people's). The Reset password button and the forced change at the next sign-in are switched off (commented out) for now.
- **Charts:** progress bars no longer stay empty; graph tooltips follow the chosen measure; top destinations count one airport once; the month graph stops at today; curves no longer dip past the real figures; amounts stay on one line.
- **Targets page:** shows the bookings target as well as the profit target, each with achieved, remaining and progress.
- **Target card:** redesigned as two tiles (bookings and profit) with the amount achieved, a progress bar and what is left or above the goal.
- **Performance page:** bookings, sales and profit (board and graphs) now count by issue date, the same as the targets.
- **Clear files:** clearing a file (commission given) keeps its issue date, and its profit still counts towards that month's target and profit. The update puts back issue dates that clearing had overwritten.
- **Due dates:** messages to the #due-date Discord channel when a date is set, on the day, and daily while overdue (`php artisan duedates:remind`).
- **E-mail:** payment receipts (from noreply@) and booking drafts (from bookings@) are sent at once instead of waiting in the queue; the screen says when one could not be sent. A mail server still has to be set in `.env`.
- **Supplier payments:** new button on Bank reconciliation.
- **Icon:** a globe with a crossing plane replaces the plain plane on the portal mark and the browser tab.

## Client changes — 2026-12-12

- **Inquiries:** "Add inquiry" button and form; stages are now Intake, Engaged, Converted (old Closed inquiries became Engaged).
- **Bookings:** new list columns and search in the same order; View button removed (the invoice number opens the booking); Duplicate, stage move, Note, Payments, Assign file and Delete moved to the booking and its edit form; notes are yellow; baggage field; Agent column and agent filter in the search row.
- **Customer invoice:** own design with logo, on screen and as PDF (the logo is redrawn as a sharp vector file, `public/assets/img/company-logo.svg`, and used on every PDF). Supplier cost and profit are never shown. The Booking Terms & Conditions are printed in full and can be edited in Settings.
- **Payments:** Delete works with one click (it needed a press-and-hold before); receipt PDF redesigned with logo; "How it works" on the payment request page.
- **Flight reminders:** e-mailed to the agent of the file as well as to the customer.
- **Drafts:** "New draft" button on the drafts page; the date-change draft writes the customer's confirmation letter; internal notes no longer go to the customer.
- **Payroll:** month profit counts the files moved to Issued in that month; salary slip with logo and original name; fines come off My salary straight away; agents download their own slip.
- **Supplier ledger:** weekly ticket costs per consolidator, costs added by hand, and "Mark as paid".
- **Teams:** the user form has a **Manager** field that puts a person in a Team Manager's team; the users list shows and filters by manager. A Team Manager now sees only their team (bookings, inquiries, salary slips, leaves, fines) and adds fines, leaves and targets for them; company penalties stay with the Creator.
- **Documents and receipts:** documents are stored on Cloudinary (existing files moved with `php artisan documents:move-to-cloudinary`); a payment takes a receipt file as PDF, Word or any image, opened from the payment row.
- **Inquiry notes:** inquiries have notes like bookings (add a note, author and date, newest first); the latest shows in yellow under the client name on the inquiry and in the list. Existing comments became each inquiry's first note.
- **Supplier ledger:** every unpaid ticket has its own Mark as paid button (weekly page and supplier statement), and every ledger table has a From / To date filter.
- **Bank balances:** each bank shows what it holds (opening balance, set on the account, plus money in less money out) with a total per currency; **Withdraw money** records withdrawals by hand.
- **Instant Discord alerts:** sign-in and sign-out, late marks, fines, leave, new leads, new files and assignments are posted as soon as they happen, without a queue worker or cron job.
- **Invoice baggage:** the invoice prints the booking's Baggage field and no longer says "As per ticket"; imported bookings had their baggage copied into that field.
- **Production data only:** the demo seeder is removed, and `legacy:import --fresh` clears everything recorded in the app before importing the old portal.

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
