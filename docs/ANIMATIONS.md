# Animations

The template's warehouse illustration is replaced by travel scenes (planes, clouds, runways, route arcs, globe, pins, tickets), and every screen has light motion. The layer is built once and reused everywhere:

| Piece | File |
|---|---|
| Keyframes, utility classes, reduced-motion and `anim-off` rules | `public/assets/app/animations.css` |
| Helpers: scroll reveal, count-up, odometer tick, split-flap flip, ripple, route bar, confetti, sparkle, ghost clone, parallax, pause off screen | `public/assets/app/animations.js` (`window.YF.anim`) |
| Motion tokens (`--dur-fast`, `--dur`, `--dur-slow`, `--ease`, `--ease-spring`) | `public/assets/app/theme.css` |
| Loaders and the route bar | `resources/views/components/anim/` (`plane-loader`, `route-bar`) |
| Travel scenes (inline SVG, blue and white) | `resources/views/components/scenes/` (`hero`, `route-map`, `login`, `empty`, `error`) |
| Chart draw, grow, sweep and morph | `public/assets/app/charts.js` |

Pure CSS, inline SVG and the Web Animations API. No CDN, no animation library, no sound, no Lottie files.

## Rules the layer follows

- Only `transform` and `opacity` are animated (plus SVG `stroke-dashoffset` and the motion-path `offset-distance`). Nothing animates width, height, top or left, so there is no layout shift.
- No animation on a user action lasts longer than 600 ms (the login take-off is 700 ms and runs after the server has accepted the password). Looping scenes are slow and subtle.
- Looping scenes pause when they are off screen (`IntersectionObserver` adds `.anim-paused`) and when the tab is hidden (`.tab-hidden` on `<body>`).
- Nothing flashes more than three times a second. Nothing blocks a click.
- Phones (under 768 px) get lighter scenes: the third cloud layer and most stars are hidden, and parallax is off.
- **Reduced motion:** with `prefers-reduced-motion: reduce`, all movement stops, simple fades remain and scenes become static pictures.
- **Switches:** the admin setting `animations_enabled` (Settings → Appearance) and the per-user "Reduce motion" toggle on Profile both add `anim-off` to `<body>`, which disables everything except fades. Tested in `tests/Feature/Theme/ThemeAndAnimationTest.php`.

## Declarative API

Add attributes; `animations.js` does the rest. Elements animate once, when they enter the viewport.

| Attribute | Effect |
|---|---|
| `data-anim="fade-up\|fade-in\|slide-left\|slide-right\|zoom-in\|pop\|draw\|float\|pulse\|shake\|fly-in"` | Entrance (or loop, for `float` and `pulse`) |
| `data-anim-delay="1..10"` | Delay in 60 ms steps |
| `data-anim-stagger="fade-up"` (on a parent) | Cascades its children with the given entrance |
| `data-count-to="1248"` (+ `data-decimals`, `data-prefix`, `data-suffix`) | Counts up from 0 |
| `data-draw` (on an SVG path) | The stroke draws itself |
| `data-grow="x\|y"` | A bar grows from its baseline |
| `data-parallax="0.2"` | Moves slower than the scroll (desktop only) |
| class `progress-fill` | Progress bar fills from 0 |
| class `stagger-rows` (on `<tbody>`) | Table rows fade up one after another |

Imperative helpers on `window.YF.anim`: `tick(el, text)` (odometer), `flip(el, text)` (split-flap), `countTo(el, n)`, `pulseOnce(el, class)`, `restart(el, class)`, `confetti(el)`, `sparkle(el)`, `ghost(el, done)`, `routeBar.start()/done()`, `refresh(scope)` (prepare content added later), `isOff()`.

## Catalogue

Each row is checked by `tests/Feature/Theme/AnimationCatalogueTest.php`: the screen renders and the named file still carries the hook.

### Global (every page)

| ID | Screen | Element | Animation | File / component |
|---|---|---|---|---|
| ANI-01 | Every page | Page body, cards, sidebar | Page fades in; cards fade up with a stagger; sidebar slides in once per session | `layouts/app.blade.php` (`page-fade`), `data-anim-stagger` in screens, `animations.js` `sidebar()` |
| ANI-02 | Every page | Route progress bar | Thin bar with a tiny plane at its leading edge on every navigation and form submit | `components/anim/route-bar.blade.php`, `animations.js` `routeBar` |
| ANI-03 | Every page | Sidebar | Hover slides the item and wiggles its icon; the active pill glides to the new item; sub-links reveal; collapse icon rotates | `animations.css` (`.nav-link`, `.nav-children`, `.sidebar-collapse`), `animations.js` `sidebar()` |
| ANI-04 | Every page | Cards and buttons | Cards lift 2 px with a deeper shadow; buttons press down with a ripple; primary buttons get a shine sweep | `animations.css` (`.lift`, `yf-shine`), `animations.js` `ripple()` |
| ANI-05 | Top bar | Clock, bell, badges, online dot | Clock digits flip; the bell rings and its badge pops on a new notification; the Flight reminder badge pulses; online dot pulses | `partials/topbar.blade.php`, `app.js` (`initClock`, `initPolling`) |
| ANI-06 | Every stat and chart | Numbers, progress bars, charts | Count-up; progress bars fill; lines draw left to right; bars grow; rings sweep | `components/stat-card.blade.php`, `animations.css`, `charts.js` |
| ANI-07 | Every page | Toasts | Slide in from the top right; success draws a check; errors shake once; the paper plane flies off on dismiss | `app.js` `toast()`, `animations.css` (`.toast`) |
| ANI-08 | Every page | Dialogs, menus, tabs, tooltips | Dialogs scale in over a fading backdrop; menus fade and slide 6 px; tabs have a sliding underline; tooltips fade | `animations.css`, `components/modal.blade.php`, `components/tabs.blade.php` |
| ANI-09 | Every form | Fields and submit | Focus ring expands; validation shakes the field and slides the message in; submit turns into a plane loader; selects and date pickers open with a soft zoom | `animations.css` (`.c-field`), `components/button.blade.php`, `components/anim/plane-loader.blade.php` |
| ANI-10 | Every table | Rows, sort, badges, loading | Rows stagger in; hover highlight; sort arrows rotate; status badges cross-fade on change; pagination slides; skeleton shimmer while the bell loads | `components/table.blade.php`, `animations.css`, `app.js` (`loadFeed`, inline stage move) |
| ANI-11 | Dashboard and long pages | Cards below the fold, hero clouds | Scroll reveal; subtle parallax on the hero clouds | `animations.js` (`prepare`, `parallax`), `components/scenes/hero.blade.php` |
| ANI-12 | Confirm-delete pages | Warning icon, Delete button | Icon shakes once; Delete needs a short press-and-hold fill (keyboard works at once) | `components/confirm-delete.blade.php`, `app.js` (hold button) |
| ANI-13 | Error pages, empty states | Travel scenes | 404 lost plane, 403 swinging "No boarding" gate, 500 turbulence, 419 fluttering ticket, 503 runway cone with flashing light; empty states show a paper plane circling a cloud | `components/scenes/error.blade.php`, `components/scenes/empty.blade.php`, `errors/layout.blade.php`, `components/empty-state.blade.php` |

### Login and dashboard

| ID | Screen | Element | Animation | File / component |
|---|---|---|---|---|
| ANI-14 | Login | Background, card, button | Sky with drifting clouds, a plane on a dashed curve, rotating globe, twinkling dots; card floats in; wrong password shakes the card and wobbles a turbulence icon; success morphs the button into a plane that takes off, then the dashboard fades in | `components/scenes/login.blade.php`, `layouts/auth.blade.php`, `auth/login.blade.php` |
| ANI-15 | Dashboard | Hero airport scene, greeting | Terminal, blinking beacon, swaying windsock, moving luggage cart, plane loop (taxi, take-off, climb, land, about 14 s), three cloud layers, sun glow; hover speeds the plane up; greeting icon is a sun by day and moon and stars at night | `components/scenes/hero.blade.php`, `dashboard/index.blade.php` |
| ANI-16 | Dashboard | Today's Booking | Rows slide in one by one; a new booking flashes a soft blue highlight | `dashboard/index.blade.php` (`stagger-rows`, `row-new`) |
| ANI-17 | Dashboard | Booking pipeline (Booking, Issued, Clear) | Bars grow, counts tick up | `dashboard/index.blade.php` (`data-grow`, `data-count-to`) |
| ANI-18 | Dashboard | Upcoming flights | Departure-board split-flap when numbers change; status chips pulse (red pulses faster) | `dashboard/index.blade.php` (`split-flap`, `pulse-fast`) |
| ANI-19 | Dashboard | Payment sources | Percentage bars fill, amounts count up | `dashboard/index.blade.php` (`progress-fill`, `data-count-to`) |
| ANI-20 | Dashboard | Top destinations, target strip | Route map with pulsing pins, self-drawing arcs and a plane on each arc; target bar fills and a small plane climbs when the target is reached | `components/scenes/route-map.blade.php`, `partials/target-strip.blade.php` |
| ANI-21 | Top bar | KPI chips | Count up; pulse when above zero | `partials/topbar.blade.php` |

### Sales area

| ID | Screen | Element | Animation | File / component |
|---|---|---|---|---|
| ANI-22 | Booking detail and list | Stage pipeline | Flight path with three gates; moving a stage flies the plane to the next gate; on the list the badge cross-fades and the row sweeps blue | `sales/bookings/show.blade.php` (`gate-plane`), `sales/bookings/index.blade.php` (`data-stage-inline`), `app.js` |
| ANI-23 | New / edit booking | Form | Passenger blocks slide in and out; money box numbers tick like an odometer; the From → To line draws itself with a plane; return leg and due date expand in | `public/assets/app/booking-form.js` |
| ANI-24 | After save | Boarding-pass card | Invoice number stamps in; the "New Booking Added!" toast's paper plane flies off | `sales/bookings/show.blade.php` (`stamp-in`), `app.js` `toast()` |
| ANI-25 | Booking list and detail | Duplicate file | A ghost copy slides out of the card before Edit opens | `sales/bookings/index.blade.php`, `sales/bookings/show.blade.php` (`YF.anim.ghost`) |
| ANI-26 | Booking detail | Boarding pass, tabs | Perforated boarding-pass look with a route line and plane; tabs slide | `sales/bookings/show.blade.php`, `components/tabs.blade.php` |
| ANI-27 | Booking detail | Payments tab | New payment row drops in; received and remaining tick; paid-share bar fills; the final payment sends a confetti of paper planes | `sales/bookings/show.blade.php` (`paid-share`, `YF.anim.confetti`) |
| ANI-28 | Inquiries, follow-up | List, assignee, tags | New inquiries slide in; the assignee's avatar glides in after assigning; green settles with a check, yellow pulses, red pulses faster and shakes once; completing a call sweeps the row green | `sales/inquiries/index.blade.php`, `sales/inquiries/show.blade.php` (`avatar-glide`), `sales/followups/table.blade.php`, `partials/followup-tags.blade.php` |
| ANI-29 | Drafts | Cards, status chips | A stack of document cards fans out on hover; status chips pop through draft → sent → approved → applied | `sales/drafts/panel.blade.php` (`fan-stack`), `sales/drafts/index.blade.php` (`chip-step`) |
| ANI-30 | Performance | Board, graphs | Bars grow; ranks slide when sorting; top three get a medal pop; graphs draw and morph between month, 6 months and year; target line draws last | `sales/performance/index.blade.php`, `charts.js` (`YF.charts.update`) |
| ANI-31 | Customers | History timeline | Entries fade in in sequence | `sales/customers/history.blade.php` |
| ANI-32 | Booking documents | Upload, thumbnails, preview | Upload zone pulses on drag-over; a plane trails along the progress bar; thumbnails pop in; preview opens in a dialog with a soft zoom | `sales/documents/panel.blade.php` |

### People and payroll

| ID | Screen | Element | Animation | File / component |
|---|---|---|---|---|
| ANI-33 | Roles, users | Permission grid, user cards | Grid cells toggle with a springy tick; "select all" cascades along the row; dependency auto-ticks flash once; user cards lift; online dot pulses | `people/roles/form.blade.php`, `people/users/index.blade.php` |
| ANI-34 | Attendance | Day timeline, chips | Timeline bar fills from check-in to check-out; "Late" and "Left early" chips shake once; rows fade in | `people/attendance/index.blade.php` |
| ANI-35 | Leave | Calendar range, balance rings | The selected range sweeps a blue highlight; balance rings sweep down as days are deducted (planned first, then emergency) | `people/leaves/index.blade.php` |
| ANI-36 | Restrictions and fines | New penalty | Drops in with a soft red edge that fades | `people/penalties/index.blade.php` (`row-red-edge`) |
| ANI-37 | Salary | Slip, net, bonus | Slip lines stagger in; totals count up; Net salary slides in with a glow; reaching the profit threshold shows a sparkle burst | `people/salaries/slip.blade.php`, `people/salaries/show.blade.php`, `people/salaries/create.blade.php` |

### Finance and control

| ID | Screen | Element | Animation | File / component |
|---|---|---|---|---|
| ANI-38 | Exchange rates | Rate figures, history | A changed rate flips (split-flap); history slides in | `finance/rates/index.blade.php` |
| ANI-39 | Supplier ledger | Balances, statement | Balance bars grow; the running balance ticks; statement lines stagger in | `finance/ledger/index.blade.php`, `finance/ledger/statement.blade.php` |
| ANI-40 | Bank reconciliation | Matches, counters | Confirmed line and payment slide together and snap; the row sweeps green; unmatched items pulse softly | `finance/reconciliation/index.blade.php` |
| ANI-41 | Audit trail | Timeline, diff | Entries fade in in sequence down a timeline; opening a diff expands smoothly | `partials/audit-timeline.blade.php` |
| ANI-42 | Settings, lookups | Toggles, saved section, reorder | Toggles spring; a saved section shows a quick check; reordering lookups drags with a settle | `admin/settings/index.blade.php`, `components/form/checkbox.blade.php`, `admin/lookups/index.blade.php` |
| ANI-43 | Notifications | Bell dropdown | Items stagger in; unread blue dot pulses once; marking read fades the dot | `partials/notification-items.blade.php`, `animations.css` (`.header-notification-list`, `.unread-dot`) |

## How to add an animation

1. **Can an attribute do it?** Most entrances need only markup: `<div data-anim="fade-up" data-anim-delay="2">`, or `data-anim-stagger` on a parent. Numbers: `data-count-to`. Bars: `class="progress-fill"` or `data-grow`. Done; nothing else to write.
2. **A new effect:** add a `@keyframes yf-…` and a class in `public/assets/app/animations.css`. Animate only `transform` and `opacity`, use the tokens (`var(--dur)`, `var(--ease)`), and keep it under 600 ms if it answers a click.
3. **Triggered by script** (after an AJAX save, on a value change): call `YF.anim.restart(el, 'your-class')`, or `YF.anim.tick` / `YF.anim.flip` for changing numbers. These helpers already respect reduced motion and `anim-off`.
4. **A looping scene element:** give it an `sc-…` class inside a `.scene`; it pauses off screen automatically. Hide extras on phones in the `@media (max-width: 767px)` block.
5. **Switch it off properly:** check that it stops under `prefers-reduced-motion` and `body.anim-off` (the rules at the bottom of `animations.css` cover `animation` on every element; add a rule only if your effect uses a transition other than opacity or adds DOM nodes, like confetti).
6. **List it** in the catalogue above with the next free ANI id, add a row to the dataset in `tests/Feature/Theme/AnimationCatalogueTest.php`, and add the id to `docs/REQUIREMENTS.md`.
