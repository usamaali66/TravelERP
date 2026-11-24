# Your Flight Hub Ltd promo video: report

## Files

All in `video/out/`: `YourFlightHub_Promo_Main.mp4`, `YourFlightHub_Promo_45s.mp4`, `YourFlightHub_Promo_Vertical.mp4`, `YourFlightHub_Promo_Main.srt`, `poster.png`, `script.md`, `README.md`, `REPORT.md`.

## Tools used

| Step | Tool |
|---|---|
| App | Your Flight Hub Ltd ERP (Laravel 13, PHP 8.3) served by PHP's built-in server on `127.0.0.1:8090`, pointed at a **separate database `yourflights_video`** (your dev database `dashboardtemplate` was not touched) |
| Demo data | `migrate:fresh --seed`, `DemoSeeder`, then `video/tools/demo-extras.php` (bookings dated today, two weeks of attendance, four leaves, six drafts, five generic demo documents, a second payment and a supplier payment, all through the app's own services), then the app's own `payments:due-alerts`, `flights:remind`, `followups:flag-overdue`, `targets:check` once |
| Screen recording | Playwright 1.49 driving the installed Google Chrome (headless). Frames come from the Chrome DevTools screencast at 2400x1350 (1.25x), about 55 fps, resampled to a constant 30 fps H.264 (CRF 15). Playwright's own `recordVideo` was not used because it is soft and capped near 16 fps on this machine |
| On-camera helpers (injected only while recording) | Fake cursor with eased glide and click ripple; privacy blur (customer, lead and passenger names, e-mails, phone numbers, post codes, document thumbnails, sign-in fields); hidden scrollbars |
| Edit | Remotion 4.0.242 (React), one project for all cuts; text, timings, clips and zooms in `scenes.json`, colours and font in `theme.json` |
| Font | Manrope (the app's own font, SIL OFL), bundled locally |
| QA | ffmpeg 6 / ffprobe (ffmpeg-static), frames every 2 s plus every scene start and end, contact sheets |

Music: none was provided (`music.mp3` absent), so every cut is **silent** (no audio track). Voice-over lines are written in `script.md` and the `.srt` for a later recording.

Logo: no logo file reached the project folder (the image sent in chat cannot be saved from chat, and it appeared white on transparent). The app's own plane mark is used; swapping in your logo is one line in `theme.json` (see README).

## Coverage (scene → feature → shown)

| # | Scene (main cut time) | Feature | Shown | Where / note |
|---|---|---|---|---|
| 1 | Intro 0:00–0:06 | Brand, tagline, plane on route line | Yes | Animated |
| 2 | Secure sign-in 0:06–0:13 | Animated login, take-off on success, role-based access | Yes | Fields blurred; no typing shown |
| 3 | Dashboard 0:13–0:22 | Hero airport scene, KPI chips, target progress, follow-up tags, Today's Booking, bell, live clock | Yes | Agent view (shows the agent's target) |
| 4 | Bookings 0:22–0:34 | Booking form (customer, flight, passengers, money box with supplier cost in PKR, profit), detail page | Yes | Zoom on the money box |
| 5 | Stages, duplicate, customers 0:34–0:46 | Customer history tab, Booking → Issued with plane and toast, Duplicate file → new file YFHL41 "Duplicated from YFHL4", returning customer linked | Yes | Suggestion list while typing not shown (see below) |
| 6 | Payments 0:46–0:54 | Payments tab: two part payments, sources PayPal and Teya, paid bar, Resend receipt / PDF, Send payment request | Yes | |
| 7 | Reminders and alerts 0:54–1:02 | Flight reminder list and red sidebar badge, overdue row, notification dropdown | Yes | Discord shown as a chip only (no app screen exists) |
| 8 | Inquiries and follow-up 1:02–1:12 | Inquiry list with Assign / Update, follow-up board with Completed / Pending / Overdue tags | Yes | Leader view |
| 9 | Booking drafts 1:12–1:18 | Drafts list (date change and e-ticket, statuses), a draft's detail | Yes | |
| 10 | Documents 1:18–1:24 | Documents panel with folders (Passports, Visas, E-tickets ...), upload zone | Yes | Thumbnails blurred; generic demo files |
| 11 | Performance 1:24–1:36 | Performance board, graph Month → 6 months → Year with target line, agent's own view | Yes | |
| 12 | Roles and permissions 1:36–1:48 | Permission grid (View/Create/Edit/Update/Delete, scope), switches toggled (not saved), users with online dots | Yes | |
| 13 | Attendance and leave 1:48–1:56 | Attendance list with Late flags, leave balances and leave list | Yes | Calendar view does not exist |
| 14 | Restrictions and fines 1:56–2:02 | Agent and company penalties, restriction rules | Yes | |
| 15 | Salary 2:02–2:14 | Salary slip (lines, total profit, reached-threshold row, net PKR), My salary months with GBP | Yes | |
| 16 | Multi-currency 2:14–2:20 | Exchange rates (GBP 1, PKR, USD), booking supplier cost PKR × rate = GBP | Yes | |
| 17 | Supplier ledger 2:20–2:26 | Summary with balances, supplier statement with running balance, Print / PDF / Excel | Yes | |
| 18 | Bank reconciliation 2:26–2:34 | Suggested match (score 100), Confirm match → Matched, unmatched line flagged | Yes | |
| 19 | Audit trail 2:34–2:40 | Entries with user, role, time, IP; field diff expanded; Archive tab | Yes | |
| 20 | Settings and lookups 2:40–2:48 | Settings groups (Bookings, Payroll), lookup lists with tabs | Yes | |
| 21 | Design montage 2:48–2:58 | Login take-off, dashboard, payments, performance bars, empty-state plane, 404 travel page | Yes | |
| 22 | Outro 2:58–3:08 | Logo, tagline, plane along route line, clean end card | Yes | No contact line (none provided) |

Every on-screen claim was checked against the app (`docs/REQUIREMENTS.md` IDs and the running screens). Nothing from the "never claim" list is mentioned: no WhatsApp, no automatic exchange rates or commission, no payment-provider integrations, no customer portal, mobile app or AI, no invented numbers, testimonials, logos or pricing. "Live" is used only for the clock.

## QA evidence

**ffprobe** (`qa/*/ffprobe.txt`):

| File | Codec | Size | Pixel format | fps | Duration | File size | Audio |
|---|---|---|---|---|---|---|---|
| `YourFlightHub_Promo_Main.mp4` | H.264 High | 1920x1080 | yuv420p | 30 | 3:08.0 (188.0 s) | 38.9 MB | none (no music provided) |
| `YourFlightHub_Promo_45s.mp4` | H.264 High | 1920x1080 | yuv420p | 30 | 45.0 s | 13.4 MB | none |
| `YourFlightHub_Promo_Vertical.mp4` | H.264 High | 1080x1920 | yuv420p | 30 | 20.0 s | 6.0 MB | none |

**Frames inspected:** `node tools/qa.mjs` extracts a frame every 2 s plus 0.2 s after every scene start and before every scene end: 138 frames for the main cut (`qa/YourFlightHub_Promo_Main/frames/`, listed in `frames.txt`), 39 for the 45 s cut and 20 for the vertical cut, laid out in labelled contact sheets (`qa/*/sheet-*.png`). Every sheet was viewed, plus full-size frames of the attendance (1:50), booking zoom (0:24) and the sign-in, stage-move and duplicate moments. Source clips were also checked one by one with their own contact sheets before editing.

**Problems found and fixed during QA:**

| Found | Fix |
|---|---|
| Screencast timestamps not monotonic (clips stretched 2x, about 16 fps) | Frames timed by arrival; installed Chrome headless now captures about 55 fps |
| Cursor glide slowed by one browser round-trip per step | Cursor animates inside the page in one call |
| Login clip ended before the take-off | Waits for the redirect; take-off and dashboard now on screen |
| Booking detail page showed raw JavaScript at the bottom | App bug fixed (missing `<script>` tag), with a regression test |
| Key actions (payments tab, documents tab, duplicate, confirm match, follow-up board, leave, rules, ledger statement, lookups) fell outside the scene window | Clip windows retimed, using two windows per scene where needed |
| Text card covered the payments table, the reminder list, the Assign buttons and the attendance flags | Cards moved to free corners |
| Salary scene ended on a half-loaded page; montage opened on a loading page | Windows moved earlier/later |
| Booking zoom cropped the money box amounts | Zoom origin moved; the 0:20–0:36 stretch re-rendered and spliced (seams checked) |
| Remotion output was full-range `yuvj420p` with a silent AAC track | Final encode step: TV-range `yuv420p`, no audio track |
| Intro route line crossed the tagline; poster tagline ran into the mockup; vertical layout left a gap | Layout adjusted |

**Checked on every sheet:** no error page other than the designed 404 travel page in the montage (as the storyboard asks), no empty table, no spinner left on screen, no console-error toast, no address bar, file path, terminal, dev tools, `.env` or secret. Customer, lead and passenger names, e-mails, phone numbers, post codes, the sign-in fields and document thumbnails are blurred. All 22 scenes appear in order; every on-screen claim was checked against the app.

## Could not show (and why)

| Item | Why |
|---|---|
| Returning-customer **suggestion list** while typing | It only appears while typing a name, phone or e-mail into the booking form, and the brief forbids typing on camera. Shown instead: the "Returning customer linked" note on the duplicated file and the Customer history tab |
| A **Discord** reminder card | The app has no screen that shows Discord messages (they go to the webhook, or to the log when no webhook is set). The chip states the real feature (REM-03); no fake Discord UI was drawn |
| Leave **calendar with a highlighted range** | The leave screen is a list with balance rings, not a calendar. Shown: balances, the policy note, and the leave list |
| Picking an agent in the **Assign** dialog | Native dropdown pop-ups are not captured by a headless browser, and choosing a value is data entry. Shown: the Assign / Update buttons and the follow-up board |
| Document **preview** of a PDF | The headless browser has no built-in PDF viewer. Shown: the documents panel with folders and blurred thumbnails |

## Changes made outside `video/`

1. **Bug fix in the app:** `resources/views/sales/documents/panel.blade.php` was missing an opening `<script>` tag, so on every booking page the upload-zone JavaScript was printed as visible text at the bottom of the page, and the drag-over pulse and plane progress bar on uploads never ran. Added the tag.
2. **Regression test:** `tests/Feature/Sales/DocumentTest.php`: "the documents panel upload script runs as a script instead of showing as page text" (fails without the fix, passes with it).
3. **Brand renamed to "Your Flight Hub Ltd"** (your request): the `company_name` default in `config/yourflights.php` and every `setting('company_name', …)` fallback (page title, sidebar, login card, dashboard greeting, all e-mails and PDFs, Discord digest, mail subjects), `APP_NAME` in `.env` and `.env.example`, and the header comments of the five `public/assets/app` files. The stored `company_name` setting in your dev database (`dashboardtemplate`) was updated to the new name through `Settings::set` (seeders never overwrite stored settings). Docs in `docs/` and internal names (`config/yourflights.php`, the `YFHL` invoice prefix) are unchanged. The full test suite passes (398 tests).

Nothing is committed.

## Recording-only adjustments (disclosed)

- `.c-row-actions { flex-wrap: nowrap }` while recording. At 1920 px the booking lists have 14 columns, so the 7 row buttons (View, Edit, Duplicate, To Issued, Note, Payment, Delete) stack vertically in a 112 px column and each row grows to about 317 px. The video keeps them on one line (they sit off-screen to the right). This is a real layout issue in the app; see suggestions.
- Agent names, salaries and money figures are shown (all fake demo values and central to the features); customer and contact details are blurred.

## Suggestions

App:
1. Booking lists: put the row actions in a compact icon group or a sticky last column, or hide less-used columns below 1600 px, so rows stay one line high.
2. Dashboard for the Creator shows "Target: Not set". Hide the target strip for roles without a target, or show the team total.
3. Add a small "Sent reminders" screen over `reminder_logs` (channel, status, time). It would make the Discord and e-mail reminders visible to owners, and showable in a demo.
4. Leave: a month calendar view with the range highlighted would read faster than the list.

Video:
1. Add a licensed music bed and a voice-over (lines are ready in `script.md`).
2. Replace the placeholder mark with your logo file and re-render (`npm run render:all`).
3. Add your contact line in `scenes.json` → `contactLine` for the end card once you have one to publish.
