# Local development (Laragon / Windows)

The queue and scheduler that Lerd runs as managed workers on Linux/macOS
have no Laragon equivalent — run them manually with Laravel's own commands.
They are **development-only**: production uses Supervisor + cron
(see `deployment.md` §3).

## Start the workers

Double-click **`scripts/start-workers.bat`** (finds Laragon's PHP
automatically), or in two terminals from the project root:

```bat
php artisan queue:work --tries=3 --timeout=90
php artisan schedule:work
```

Keep both windows open while you work; close them to stop.

- `queue:work` processes the `jobs` table: all queued mail notifications
  (booking/order confirmations, payment receipts, wallet alerts,
  reservation confirmations, staff alerts…).
- `schedule:work` loops every minute and runs due scheduled tasks from
  `routes/console.php`: hourly pending-booking expiry + check-in reminders,
  stale-payment re-verification every 15 minutes, daily 08:00 cleaning
  round, daily expired-invitation cleanup and wallet reconciliation.

## If the workers are not running

- Emails/notifications accumulate in the `jobs` table and are sent the next
  time the queue worker runs — nothing is lost, they are just delayed.
- Scheduled jobs simply don't fire until `schedule:work` (or a manual
  `php artisan schedule:run`) runs; missed hourly/daily jobs catch up on
  the next tick (reminders/expiry check their windows each run, the daily
  cleaning round skips rooms that already have an open task).
- Quick alternative for casual local tinkering: set `QUEUE_CONNECTION=sync`
  in `.env` so notifications send inline during the request — but scheduled
  tasks still need `schedule:work` or a Windows Task Scheduler entry
  (`php artisan schedule:run` every minute) to fire at all.

## Laragon-specific `.env` notes

- Database is Laragon's MySQL (default user `root`, no password): create
  the database, then match `DB_HOST=127.0.0.1`, `DB_PORT=3306`,
  `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD` in `.env` and run
  `php artisan migrate` (and optionally `php artisan db:seed`).
- Mail: Laragon has no Mailpit service — use `MAIL_MAILER=log` (mail goes
  to `storage/logs/laravel.log`) or install Mailpit separately and point
  `MAIL_HOST` at it (`127.0.0.1:1025`).
- Queue/cache/session drivers can stay on `database` (the defaults) — the
  workers above are what makes them move.
