# Deployment

The app is a standard Laravel 13 + Inertia/React application. It can run on
any PHP 8.3+ host with MySQL/PostgreSQL, Redis (optional — database
queue/cache/session drivers work out of the box), and a system scheduler.
The reference setup below uses a single VPS with Supervisor; the same steps
apply under Forge, Ploi, Deployer or a container platform.

## 1. Server prerequisites

- PHP 8.3+ with extensions: `bcmath`, `ctype`, `dom`, `fileinfo`, `json`,
  `mbstring`, `openssl`, `pcre`, `pdo_mysql` (or `pdo_pgsql`), `tokenizer`,
  `xml`, `zip`, plus `gd` if you resize uploaded images.
- Composer 2, Node.js 22+, Nginx (or Apache), MySQL 8 / PostgreSQL 15+.
- At least 2 GB RAM is recommended (queue worker + Vite build).

## 2. First deploy

```bash
git clone <your-repo> /var/www/aldidsstay
cd /var/www/aldidsstay
composer install --no-dev --optimize-autoloader
cp .env.production.example .env   # then edit every value
php artisan key:generate          # once — back this APP_KEY up (see below)
php artisan migrate --force
npm ci
npm run build
php artisan storage:link
php artisan config:cache route:cache view:cache
```

Then point the web server's document root at `/var/www/aldidsstay/public`,
enable HTTPS (Let's Encrypt), and set `APP_URL` to the public origin.

## 3. Queue worker & scheduler

Emails, notifications and payment reconciliation run through the queue.
With Supervisor (`/etc/supervisor/conf.d/aldidsstay.conf`):

```ini
[program:aldidsstay-queue]
process_name=%(program_name)s_%(process_num)02d
command=php /var/www/aldidsstay/artisan queue:work --tries=3 --timeout=90
autostart=true
autorestart=true
numprocs=2
user=www-data
redirect_stderr=true
stdout_logfile=/var/www/aldidsstay/storage/logs/worker.log
stopwaitsecs=3600
```

Scheduler (expires unpaid bookings hourly, sends 24h reminders, re-verifies
stale payments every 15 minutes, reconciles wallets daily):

```cron
* * * * * cd /var/www/aldidsstay && php artisan schedule:run >> /var/log/aldidsstay-schedule.log 2>&1
```

On Forge/Ploi, use the equivalent worker and scheduler controls instead.

## 4. Per-hotel configuration checklist (after deploy)

1. Create the super-admin / first hotel owner account and sign in.
2. Create each hotel (Settings → Hotels): profile, logo, currency (NGN),
   timezone (Africa/Lagos), tax/service-charge defaults, public slug.
3. Settings → Payments: connect each hotel's own Paystack/Flutterwave keys
   (test mode first), copy the hotel-specific webhook URL
   (`/webhooks/{hotel-slug}/paystack`) into the provider dashboard, send one
   test payment, then switch to live mode.
4. Settings → Wallet: confirm top-up limits and bonuses.
5. Seed/demo data only on staging: `php artisan db:seed`.
6. Rooms, room types, menu, tables and gallery photos: upload from the
   admin dashboard (files land in `storage/app/public/hotels/{id}/…`).

## 5. Backups & monitoring

- Back up the database nightly (e.g. `mysqldump` or your provider snapshot)
  **and** the `.env` file: gateway secrets are encrypted with `APP_KEY`, so
  losing the key makes saved payment keys unreadable. Store both in your
  secret manager, never in git.
- Monitor `storage/logs/laravel.log` and the failed-jobs table; wire up
  Sentry/Flare by setting its DSN in `.env` if you use one.
- Rotate gateway keys immediately if leaked: generate new keys in the
  provider dashboard, paste them into Settings → Payments, update the
  webhook secret, and verify with the "Test connection" button. **Never**
  commit real keys or enable a live gateway from `.env` examples.

## 6. Updates

```bash
git pull
composer install --no-dev --optimize-autoloader
php artisan migrate --force
npm ci && npm run build
php artisan config:cache route:cache view:cache
php artisan queue:restart
```

Run `composer ci:check` (Pint, phpstan, frontend checks + tests) in CI on
every pull request before deploying (see `.github/workflows/tests.yml`).

## 7. Local copy ↔ online copy

There is **one online (production) copy and one local (development) copy** —
they do not share a database. Treat the online database as the single
source of truth for bookings, orders, wallets and payments:

| Direction             | Mechanism                                                                                                                                                                                                                                                                     |
| --------------------- | ----------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Code: local → online  | Git: push to your remote; the server runs the _Updates_ steps above (`git pull`, migrate, build)                                                                                                                                                                              |
| Data: online → local  | One-way snapshot for development: `scripts/db-pull-online.sh` (backs up your local DB first, then restores the online dump) — or incremental bookings/orders sync via `php artisan sync:online` (`ONLINE_API_BASE_URL` + `ONLINE_API_KEY` in local `.env`, see `docs/api.md`) |
| Data: local → online  | **Never push a development database over production.** Seed production data once through the admin UI / `db:seed` on the server itself                                                                                                                                        |
| Public site → backend | If the guest site is hosted separately, it calls this backend’s REST API (`docs/api.md`) — set `API_CORS_ORIGINS` to its origin. Admin API endpoints need the hotel’s `X-Api-Key` (Settings → API access); never embed that key in browser JavaScript                         |
| Payments/mail         | Webhooks, queue workers, scheduler and real mail (SES/Mailgun/…) run **only online** against your public domain. Locally, keep Mailpit and use a tunnel only for webhook testing                                                                                              |

Setup checklist:

1. **Git remote:** `git remote add origin <your-repo-url>` locally and push
   `main` (and `develop`); clone the same repo on the server (§2).
2. **Online `.env`** from `.env.production.example`: public `APP_URL`,
   database, mail provider, `API_CORS_ORIGINS=https://<public-site-origin>`.
   Each hotel gets its **own** `APP_KEY`-encrypted gateway keys in
   Settings → Payments — keys are per-server, so set them up online too.
3. **Pull a dev snapshot** whenever you want realistic data locally:
    ```bash
    export ONLINE_HOST=user@your-server
    export ONLINE_PATH=/var/www/aldidsstay
    ./scripts/db-pull-online.sh        # asks for confirmation; backs up local DB first
    ```
    The local dump contains real guest emails/phones — treat it as sensitive
    and prefer seeding (`php artisan db:seed`) for shared development data.
4. **Files:** uploads live in `storage/app/public/hotels/{id}/…` on whichever
   server received them. To mirror online photos locally:
   `rsync -avz $ONLINE_HOST:$ONLINE_PATH/storage/app/public/hotels/ storage/app/public/hotels/`
   (or switch both servers to the same S3 bucket via `FILESYSTEM_DISK=s3`).
5. **Never** edit code on the server or data in production from your local
   copy’s admin panel — deploy code, manage data in the online admin.
