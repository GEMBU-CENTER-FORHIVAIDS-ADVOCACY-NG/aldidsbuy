# Deploying AldidsBuy to production

Work through this top to bottom. Items marked ⛔ are hard blockers — the app
can technically serve pages without them, but core journeys (sign-up email
verification, queued messages/imports, scheduled jobs) will silently not work.

## 0. Before you start

- ⛔ **Commit the code.** The repo currently has a single initial commit with
  everything else uncommitted — deploy from a commit, not a dirty tree:
  `git add -A && git commit -m "AldidsBuy v1"` (then push if deploying via git).
- ⛔ **Do not copy the local `.env` or database to production.** Create a fresh
  production `.env` (step 2). The local Termii key has been shared outside the
  server during development — **rotate it** in the Termii dashboard and only
  put the new key on the production server.
- ⛔ **Do not run the demo seeder in production.** `php artisan db:seed` is
  safe (it only seeds currencies; demo data is local/testing-only), but never
  run `DemoSeeder` explicitly, and never import the local database.

## 1. Server prerequisites

- PHP **8.3+** (see `composer.json`) with extensions: pdo_mysql, mbstring,
  xml, curl, zip, gd (image optimization), bcmath, intl.
- Composer 2, MySQL 8 or MariaDB 10.6+, Nginx/Apache pointing the docroot
  at `public/`. (Node is **not** needed on the server — assets ship
  pre-built in `public/build`; see step 2.)
- A directory the web user **and** the queue-worker user can write:
  `storage/` and `bootstrap/cache/`.

## 2. Install

```bash
git clone <repo> /var/www/aldidsbuy && cd /var/www/aldidsbuy
composer install --no-dev --optimize-autoloader
cp .env.example .env
php artisan key:generate
```

Frontend assets ship **pre-built**: `public/build` (incl. `manifest.json`
and `fonts-manifest.json`) is committed to the repo because the production
server has no Node.js. After changing frontend code locally, run
`npm run build` and commit the updated `public/build` before pushing.
On the server there is nothing to build — just deploy the commit.

## 3. Production `.env` (the important part)

| Variable | Production value | Why |
|---|---|---|
| `APP_ENV` | `production` | ⛔ |
| `APP_DEBUG` | `false` | ⛔ error pages leak internals |
| `APP_URL` | `https://your-domain` | ⛔ HTTPS required for secure cookies, passkeys, WebUSB printing |
| `DB_*` | production MySQL credentials | |
| `MAIL_MAILER` | `smtp` (+ `MAIL_HOST/PORT/USERNAME/PASSWORD`, `MAIL_FROM_ADDRESS` on your real domain) | ⛔ Email verification OTPs, password resets, and shop invitations are all email-based — with `log` mailer nobody can sign up |
| `QUEUE_CONNECTION` | `database` (or `redis`) | ⛔ `sync` would block requests; needs a worker (step 5) |
| `SESSION_DRIVER` | `database` | |
| `MESSAGE_PROVIDER` | `termii` or `whatsapp` (or `log` to disable sending) | ⛔ see step 6 |
| `TERMII_API_KEY` / `TERMII_SENDER_ID` | rotated key + your approved sender ID | ⛔ |
| `WHATSAPP_*` | phone number ID, access token, template name, verify token, app secret | only for WhatsApp |
| `SENTRY_DSN` | your Sentry DSN | strongly recommended — otherwise exceptions only reach logs |
| `BACKUP_DISK` | `local` or `s3` | daily DB backups at 02:30 via scheduler |

## 4. Laravel setup

```bash
php artisan migrate --force
php artisan db:seed            # currencies only — safe in production
php artisan storage:link
php artisan config:cache && php artisan route:cache && php artisan event:cache
php artisan shop:preflight --strict   # must pass before launch
```

Serve `public/` as the web root over HTTPS (HSTS on). Make sure the web
server user owns `storage/` and `bootstrap/cache/`.

## 5. Background processes (both are ⛔ required)

Queued imports, receipts, reminders, retries, and scheduled backups only run
if these processes run:

**Queue worker** (Supervisor example):

```ini
[program:aldidsbuy-queue]
command=php artisan queue:work --queue=default --tries=3 --timeout=60
directory=/var/www/aldidsbuy
autostart=true
autorestart=true
user=www-data
numprocs=2
```

**Scheduler** (crontab):

```cron
* * * * * cd /var/www/aldidsbuy && php artisan schedule:run >> /dev/null 2>&1
```

This drives: daily DB backups (02:30, retention 14d — copy `BACKUP_PATH`
off-server regularly; a backup on the same disk as the database doesn't
survive disk loss), hourly failed-message retries, debtor reminders,
exchange-rate updates.

## 6. Messaging go-live blockers

Run `php artisan shop:check-messaging` on the server; the Messages page shows
the same checklist. Remaining manual steps:

- ⛔ **Termii**: approve your sender ID in the Termii dashboard
  (sends fail with `SENDER_ID_NOT_APPROVED` until then), then register the
  callback URL `https://your-domain/webhooks/termii`.
- ⛔ **WhatsApp** (if used): create and get approved a utility message
  template with a single `{{1}}` body parameter in Meta Business Settings →
  WhatsApp → Message templates, set `WHATSAPP_TEMPLATE_NAME`, configure Meta
  webhook → `https://your-domain/webhooks/whatsapp` with
  `WHATSAPP_VERIFY_TOKEN` / `WHATSAPP_APP_SECRET`.
- Until these are done, keep `MESSAGE_PROVIDER=log` or accept that sends land
  in Messages as Failed with the provider error (visible, retryable).

## 7. Smoke test after deploy

1. `php artisan shop:preflight --strict` — zero errors.
2. Register a fresh account → verification OTP arrives by email → complete it.
3. Create a shop, invite a second user → invitation arrives by email.
4. Add a product (with image), run a POS sale, check stock deducted.
5. CSV-import a few products → watch the queued progress complete (needs the
   queue worker); check `/queues` monitor (owner/manager).
6. Send a test receipt/reminder → status flips to sent on the page.
7. Run `php artisan shop:backup` once manually; confirm a `.sql.gz` appears.
8. Print a receipt and a barcode label from a real till/printer —
   **hardware is not yet physically verified**; use `/pos/hardware`
   (Printer & cash drawer) with your thermal printer and a scanner before
   relying on them in-store.

## 8. Ongoing

- Watch `/queues` and the `failed_jobs` table; alert on Sentry if configured.
- Rotate secrets if any were ever shared in chat/tickets (Termii key, DB creds).
- Backups: verify restore works (`zcat backup-*.sql.gz | mysql db`) at least once.
