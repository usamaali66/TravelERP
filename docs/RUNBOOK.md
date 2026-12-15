# Runbook

How to install, run, schedule, back up and restore YourFlights ERP on Windows with Laragon. Commands run in the project folder (for example `C:\laragon\www\yourflights`) from Laragon's terminal (Menu → Terminal), which has PHP, Composer, MySQL and Node on the PATH.

## 1. Install on Laragon

**Needs:** Laragon Full with PHP 8.3 (extensions `bcmath`, `intl`, `gd` or `imagick`, `pdo_mysql`, `fileinfo`, `zip`, `mbstring`, `openssl`) and MySQL 8. Check with `php -m`.

1. Put the code in `C:\laragon\www\yourflights` (git clone or copy).
2. In Laragon: Menu → MySQL → Create database `yourflights` (utf8mb4).
3. Install and configure:

   ```bash
   composer install --no-dev --optimize-autoloader
   ```

   ```bash
   copy .env.example .env
   ```

   ```bash
   php artisan key:generate
   ```

   Edit `.env`:
   - `APP_URL=http://yourflights.test` (Laragon creates the `.test` host automatically after a restart), `APP_ENV=production`, `APP_DEBUG=false`.
   - `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD`.
   - `ADMIN_NAME`, `ADMIN_EMAIL`, `ADMIN_PASSWORD` (at least 10 characters). This is the first Creator account.
   - `INQUIRY_API_KEY`: a long random string; give the same value to the website that posts inquiries.
   - Optional integrations (the app runs without them, see section 6): `MAIL_*`, `DISCORD_WEBHOOK_URL`, `CLOUDINARY_URL` with `DOCUMENT_DISK=cloudinary`.
4. Create the tables and the base data (roles, permissions, settings, lookups, currencies, draft types, departments, the Creator):

   ```bash
   php artisan migrate --seed --force
   ```

   ```bash
   php artisan storage:link
   ```

5. Production caches (repeat after every deploy):

   ```bash
   php artisan optimize
   ```

6. Laragon → Menu → Apache (or Nginx) → Reload. Open `http://yourflights.test` and sign in with the `ADMIN_*` account.

**Old portal data:** load the old portal's SQL dump into its own database, set `LEGACY_DB_DATABASE` to that name, then run `php artisan legacy:import`. Run it again with a newer dump to bring in what changed. `php artisan legacy:import --fresh` first deletes everything recorded in this app (test entries included) and keeps only the old portal's data, plus settings, roles, departments, bank accounts and the audit trail (which cannot be deleted): take a database backup first. There are no demo seeders.

**HTTPS:** Laragon → Menu → Apache → SSL → Enable, then use `https://` in `APP_URL`. Use HTTPS for any copy reachable from outside the office (documents and passports travel over it).

## 2. Queue worker (e-mails)

Discord alerts for what people do in the portal (sign-in, late mark, fines, leave, new leads and files, assignments) are posted at once and need no worker and no cron job. Only the timed reports (flight reminders, daily digest, due and overdue alerts) need the scheduler or cron.

All e-mails (receipts, payment requests, drafts, flight reminders) are queued in the `jobs` table and sent by a worker. Without a worker nothing is lost: mails wait until it runs.

Run it while testing:

```bash
php artisan queue:work --tries=3 --timeout=90
```

**Keep it running on the server** with Windows Task Scheduler:

1. Task Scheduler → Create Task. Name: `YourFlights queue`. "Run whether user is logged on or not", "Run with highest privileges".
2. Trigger: **At startup**.
3. Action: Start a program
   - Program: `C:\laragon\bin\php\php-8.3.x-Win32-vs16-x64\php.exe` (your exact PHP folder)
   - Arguments: `artisan queue:work --tries=3 --timeout=90 --max-time=3600`
   - Start in: `C:\laragon\www\yourflights`
4. Settings: "If the task fails, restart every 1 minute", "Attempt to restart up to 999 times", untick "Stop the task if it runs longer than…". `--max-time=3600` makes the worker exit hourly so Task Scheduler restarts it fresh (picks up new code).

After a deploy run `php artisan queue:restart` so the worker reloads the code.

Failed jobs: `php artisan queue:failed` lists them, `php artisan queue:retry all` retries.

## 3. Scheduler (Windows Task Scheduler, every minute)

**No command-line cron on the host?** Use the cron URLs instead (cron-job.org or similar). Set `CRON_KEY` in `.env`, then call
`GET https://<portal>/api/cron/run?key=<CRON_KEY>` **every minute**. It runs the jobs below that are due (same times, from Settings)
and then sends the queue (Discord posts and e-mails), so no queue worker or Task Scheduler is needed. `/api/cron/queue` only sends the queue;
`/api/cron/flight-reminders`, `daily-report`, `due-alerts`, `followups`, `followup-reminders`, `due-date-reminders`, `targets`, `documents-purge` and `leave-rollover` run one job at once.
A wrong or missing key answers 404. Use either the cron URL or the Task Scheduler below, not both.

The jobs (in `routes/console.php`, times in the company time zone; reminder and digest times come from Settings):

| Command | When | What |
|---|---|---|
| `flights:remind` | daily at `flight_reminder_time` (09:00) | Discord message to the agent and e-mail to the client on the `reminder_send_days` |
| `discord:daily-digest` | daily at `discord_daily_time` (13:00) | Summary to Discord (or the log) |
| `payments:due-alerts` | daily 08:00 | "Call YFHL41 and collect GBP 500" notifications |
| `followups:flag-overdue` | every 5 minutes | Notifies agent and manager once when a call turns red |
| `followups:remind` | every minute | Discord message when a follow-up's call-back time arrives |
| `duedates:remind` | every 5 minutes, from 09:00 | Discord message on a payment's due date, and one daily list of overdue payments |
| `targets:check` | hourly | Target alert at `target_alert_percent` |
| `documents:purge` | daily 02:00 | Deletes files removed more than 30 days ago |
| `leave:rollover` | 1 January 00:10 | Next year's leave balances and holiday allowance |

Every command is safe to run twice (nothing is sent or created twice).

**Set up:**

1. Task Scheduler → Create Task. Name: `YourFlights scheduler`. "Run whether user is logged on or not".
2. Trigger: Daily, start today 00:00, **Repeat task every 1 minute for a duration of Indefinitely**.
3. Action: Start a program
   - Program: the same `php.exe` as above
   - Arguments: `artisan schedule:run`
   - Start in: `C:\laragon\www\yourflights`
4. Settings: "Do not start a new instance" if already running.

Check it: `php artisan schedule:list` shows each job and its next run. On a development machine you can instead keep `php artisan schedule:work` open in a terminal.

## 4. Backups

What to back up: **the database** and **`storage/app/private`** (local documents, staff photos) plus `storage/app/public` (logo). `.env` holds the keys, store a copy somewhere safe and separate. With Cloudinary, documents live in Cloudinary; back up the database anyway (it holds the document records).

**Nightly database dump** (Task Scheduler, daily 01:30), a `backup.bat` in a folder outside the web root, for example `C:\backups\yourflights\backup.bat`:

```bat
@echo off
set STAMP=%DATE:~-4%%DATE:~3,2%%DATE:~0,2%
set MYSQL=C:\laragon\bin\mysql\mysql-8.0.30-winx64\bin
"%MYSQL%\mysqldump.exe" --single-transaction --routines --triggers -u root yourflights > C:\backups\yourflights\db-%STAMP%.sql
powershell -Command "Compress-Archive -Path C:\laragon\www\yourflights\storage\app\private, C:\laragon\www\yourflights\storage\app\public -DestinationPath C:\backups\yourflights\files-%STAMP%.zip -Force"
forfiles /p C:\backups\yourflights /m *.* /d -30 /c "cmd /c del @path"
```

`--triggers` matters: the audit-trail protection is made of triggers. Adjust the MySQL folder and add `-p<password>` (or an option file) if root has a password. Copy the backup folder off the machine (another disk, OneDrive, NAS). The last line keeps 30 days.

**Restore:**

```bash
mysql -u root yourflights < C:\backups\yourflights\db-20261117.sql
```

Then unzip the files archive back into `storage\app\`, and run `php artisan optimize:clear` and `php artisan queue:restart`. Test a restore on a spare database every few months.

## 5. Deploy an update

```bash
php artisan down
```

```bash
git pull
```

```bash
composer install --no-dev --optimize-autoloader
```

```bash
php artisan migrate --force
```

```bash
php artisan db:seed --force
```

(the seeders only add missing roles, features, settings, lookups and currencies; they never overwrite changes made in the screens)

```bash
php artisan optimize
```

```bash
php artisan queue:restart
```

```bash
php artisan up
```

Back up first (section 4).

## 6. Integrations and their fallbacks

| Integration | Configured by | Without it |
|---|---|---|
| SMTP mail | `MAIL_MAILER=smtp`, `MAIL_HOST`, `MAIL_PORT`, `MAIL_USERNAME`, `MAIL_PASSWORD`, `MAIL_FROM_ADDRESS` | `MAIL_MAILER=log`: mails are written to `storage/logs/laravel.log` |
| Discord | `DISCORD_WEBHOOK_URL` | Messages go to the log; reminders are logged as "skipped", never an error |
| Cloudinary | `DOCUMENT_DISK=cloudinary`, `CLOUDINARY_URL` | Files are stored on the private local disk `storage/app/private` |
| Website inquiries | `INQUIRY_API_KEY` (header `X-Inquiry-Key` on `POST /api/public/inquiries`, 30 per minute) | The endpoint refuses every request |

After changing `.env` run `php artisan optimize` again (cached config ignores `.env` edits).

## 7. Everyday troubleshooting

| Symptom | Check |
|---|---|
| E-mails not arriving | Is the queue task running? `php artisan queue:failed`. Is `MAIL_MAILER` still `log`? |
| Reminders not sent | `php artisan schedule:list`; Task Scheduler history of the scheduler task; `storage/logs/laravel.log`; the `reminder_logs` table shows every send with its status |
| "Unable to locate file in Vite manifest" | Not used by this app (no build step); clear caches with `php artisan optimize:clear` |
| A change in `.env` has no effect | `php artisan optimize` (or `config:clear`) |
| Someone is locked out | Five wrong passwords lock sign-in for one minute. A Creator can reset a password on the user's page (forced change at next sign-in) |
| The only Creator forgot the password | Another Creator can reset it on the user page. If there is none, on the server run `php artisan tinker --execute 'App\Models\User::query()->where("email", "owner@company.com")->firstOrFail()->forceFill(["password" => "a-new-long-password", "must_change_password" => true])->save();'` (the password is hashed by the model and must be changed at the next sign-in) |
| Error page instead of a screen | `storage/logs/laravel.log` (the user sees the travel error page; the detail is in the log) |

Logs are written to one file by default. To get one file per day (kept 14 days), set `LOG_STACK=daily` in `.env` and run `php artisan optimize`.
