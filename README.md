# YourFlights ERP

Staff portal for a travel agency: flight bookings and payments, inquiries and follow-ups, drafts, performance and targets, people (attendance, leave, fines, payroll) and finance (exchange rates, supplier ledger, bank reconciliation), with a role-based permission grid and an immutable audit trail.

Laravel 13 · PHP 8.3 · MySQL 8 · Blade on the Veylix template, re-coloured light blue and white, with travel animations.

## First run

```bash
composer install
```

```bash
cp .env.example .env && php artisan key:generate
```

Fill in `.env`: `DB_*`, `ADMIN_NAME` / `ADMIN_EMAIL` / `ADMIN_PASSWORD` (the first Creator account, password at least 10 characters) and `INQUIRY_API_KEY`. Mail, Discord and Cloudinary are optional: without them mail goes to the log, Discord messages go to the log and documents are stored on the private local disk.

```bash
php artisan migrate --seed
```

```bash
php artisan storage:link
```

```bash
php artisan serve
```

(or use the Laragon virtual host, for example `http://yourflights.test`)

In separate terminals:

```bash
php artisan queue:work
```

```bash
php artisan schedule:work
```

In production the scheduler runs every minute from Windows Task Scheduler (see `docs/RUNBOOK.md`).

Sign in with the `ADMIN_EMAIL` account. Optional demo data (fake users `demo.*@example.test` with the `ADMIN_PASSWORD`, 40 bookings, inquiries, follow-ups, a salary slip, bank lines):

```bash
php artisan db:seed --class=DemoSeeder
```

There is no front-end build step: CSS and JS are plain files in `public/assets`.

## Checks

```bash
php artisan test
```

```bash
vendor/bin/pint --test
```

```bash
vendor/bin/phpstan analyse --memory-limit=2G
```

Tests run on SQLite in memory. Each feature test is tagged with its requirement IDs, so `php artisan test --group=BKG-01` runs the tests for one requirement.

## Documentation

| File | What |
|---|---|
| `docs/REQUIREMENTS.md` | Every requirement ID → files → tests |
| `docs/ADJUSTING.md` | Recipes: add a booking field, a stage, a role or feature, change a formula, add a currency, draft type, widget or report |
| `docs/RUNBOOK.md` | Install on Laragon, queue worker, scheduler (Windows Task Scheduler), backups, deploys, troubleshooting |
| `docs/DECISIONS.md` | Choices the specification left open, and why |
| `docs/TEMPLATE_MAP.md` | Template pages and pieces → Blade views and components |
| `docs/ANIMATIONS.md` | Animation catalogue, declarative API, how to add one |
| `docs/CHANGELOG.md` | Changes by version |
| `docs/PROGRESS.md` | Build phases and status |

## Where things are

- Routes per area: `routes/{sales,people,finance,admin}.php`; every route name is mapped to a feature switch in `config/permissions.php` (unmapped routes are denied).
- Roles, features, settings, lookups, currencies: `config/yourflights.php` (seeded; editable in the screens).
- Business logic: `app/Services/*` (booking calculator, invoice numbers, payroll, ledger, reconciliation, reminders).
- Money uses `App\Support\Money` (bcmath strings, never floats).
