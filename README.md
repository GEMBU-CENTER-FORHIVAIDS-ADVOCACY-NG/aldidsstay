# Aldids Stay

Multi-hotel booking and restaurant platform built on the Laravel + React starter kit
(Inertia 3, React 19, Tailwind 4, shadcn/ui, Fortify, Wayfinder).

Each hotel is a **Team** internally (for starter-kit upgrade compatibility) and is
labelled "Hotel" everywhere in the UI. All business data is hotel-scoped.

## Requirements

- PHP 8.5+, Composer, Node.js
- MySQL (via [lerd](https://lerd.dev) in local development)
- Redis (optional; database queue/cache/session are used by default)

## Local setup (lerd)

```bash
# The site is registered at https://aldidsstay.test
lerd service start mysql
lerd service start mailpit

cp .env.example .env
php artisan key:generate          # or: lerd env setup

php artisan migrate
php artisan db:seed               # creates two demo hotels + staff
php artisan storage:link

npm install
npm run build

lerd worker start queue
lerd worker start schedule
```

Useful lerd commands:

```bash
lerd site list
lerd exec artisan migrate --force
lerd exec artisan db:seed --force
lerd exec phpunit               # or: lerd exec vendor_run bin=phpunit
```

Mail is sent to Mailpit at `lerd-mailpit:1025`; the inbox is served by lerd on
the Mailpit service port.

## Test data

`php artisan db:seed` creates:

- **Lagos Grand Hotel** (`/h/lagos-grand`) — owner + manager, room types, rooms,
  guests, bookings, menu, tables, orders and wallets.
- **Abuja Serenity Suites** (`/h/abuja-serenity`) — a completely separate set of
  the same records.

Login credentials (password is `password` for all sample staff):

| Email                      | Role at each seeded hotel |
| -------------------------- | ------------------------- |
| `owner@example.com`        | Owner                     |
| `manager@example.com`      | Manager                   |
| `receptionist@example.com` | Receptionist              |
| `waiter@example.com`       | Waiter                    |
| `cashier@example.com`      | Cashier                   |
| `kitchen@example.com`      | Kitchen                   |
| `housekeeper@example.com`  | Housekeeping              |

`SampleStaffSeeder` creates/reuses these accounts and attaches them to every
non-personal hotel in the database, so it can also be run on its own against
an existing database: `php artisan db:seed --class=SampleStaffSeeder`.

## Online booking flow

Guests can search availability and book at `/h/{slug}/book`. Room selection,
overlap checks and pricing all happen on the server; pending bookings hold a room
until `config('hotel.booking.pending_expiry_hours')` elapses. A confirmation link
is signed so guests without accounts can view or print their booking, while
signed-in guests can manage their own bookings under `/h/{slug}/my-bookings`.
Emails cover confirmation, cancellation, a 24-hour reminder and staff
notification; the hourly schedule expires stale pending bookings.

## Restaurant ordering & reservations

Guests can add dishes to a basket from `/h/{slug}/menu` (the basket persists
per hotel in local storage) and check out at `/h/{slug}/order` for takeaway,
dine-in (choose a table) or room service (enter a checked-in booking
reference; the total is charged to that booking's folio). Payment options at
checkout are pay at the hotel / charge to room, the guest's hotel wallet
(full or part), or online with the hotel's own Paystack/Flutterwave keys.
Orders appear on the kitchen board and in the POS; guests track them —
including live status and paying any balance — at `/h/{slug}/my-orders`.

Table reservations are made at `/h/{slug}/reserve` with the same availability
rules the admin screens use (capacity, 2-hour turnover, staff-blocked
dates/times), confirmed by email, and managed under
`/h/{slug}/my-reservations`.

## Roless

Roles live on the hotel membership, so the same user can be a manager in one
hotel and a waiter in another.

| Role         | Key capabilities                                                |
| ------------ | --------------------------------------------------------------- |
| Owner        | Everything, including billing keys, transfer and hotel deletion |
| Manager      | Staff management, bookings, orders, shifts, reports, settings   |
| Receptionist | Bookings, check-in/out, folio, payments, reports                |
| Cashier      | Payments, POS shifts, reports                                   |
| Waiter       | Take orders                                                     |
| Kitchen      | Prepare orders                                                  |

Guests are ordinary users who are **not** team members. A booking never grants
staff access. Guest profiles live in `guests` with a nullable `user_id`, so a
single login can have a separate profile, history and wallet per hotel.

## Tenancy design

- Single database, shared schema. Every tenant table has `team_id`.
- `App\Concerns\BelongsToHotel` fills `team_id` on create, applies
  `App\Scopes\HotelScope`, and scopes implicit route binding.
- `App\Support\HotelContext` is the single source of truth for the active hotel.
  Helpers: `currentHotel()`, `currentHotelId()`, `hotelContext()`.
- `ResolveHotelContext` middleware resolves the hotel from the `{hotel}` route
  parameter on public pages, otherwise from the signed-in user's current team.
- `withoutHotelScope()` and `hotelScope()` are explicit escape hatches for
  platform-level work only.
- Policies check membership and permission against the **record's** hotel, not
  the currently selected one.
- Gateway secrets are stored with the `encrypted` cast and hidden from arrays /
  Inertia props.

## Layout

```
app/Concerns/BelongsToHotel.php    Tenant trait (auto team_id + global scope)
app/Scopes/HotelScope.php          Global scope
app/Support/HotelContext.php       Active-hotel service
app/Http/Middleware/ResolveHotelContext.php
app/Enums/                         Booking, payment, order, wallet, role enums
app/Models/                        Tenant models
app/Policies/                      Hotel-aware policies
database/migrations/               001–010 hotel domain schema
database/factories/                Tenant factories
database/seeders/HotelSeeder.php   Two independent demo hotels
tests/Feature/Tenancy/             Tenant-isolation tests
```

## Testing

```bash
php artisan test
# or through lerd
lerd exec vendor_run bin=phpunit args='["--testsuite=Feature"]'
```

The isolation suite covers global scoping, auto-filled `team_id`, empty context,
scoped route binding, cross-hotel policy denial, per-hotel roles, guest access,
explicit scope escape hatches, secret hiding and two-hotel seed isolation.

## Production notes

- Set `APP_KEY` securely and back it up: gateway secrets are encrypted with it.
- Use HTTPS, queue workers and a scheduler; full steps are in
  [`docs/deployment.md`](docs/deployment.md) (with `.env.production.example`).
- Never enable a gateway in live mode without verifying its webhook URL and
  signature secret in that hotel's Settings → Payments page.

### Rotating payment keys

If a gateway key leaks: generate replacements in the provider dashboard,
paste them into that hotel's Settings → Payments (and update the webhook
secret there too), click **Test connection**, then revoke the old keys in the
provider dashboard. Old payments keep their references; refunds use the
current credentials for that hotel.

## Documentation

- [`docs/ERD.md`](docs/ERD.md) — data model and per-hotel constraints.
- [`docs/deployment.md`](docs/deployment.md) — production setup, workers,
  scheduler, backups and key rotation.

## Roadmap

`todo.md` is the full build plan. Phases 0–9 are implemented (multi-hotel
foundation, public site, bookings, restaurant ordering & reservations,
payments, wallets, front desk, POS, reports, tests) and Phase 10 ships as
deployment artifacts (`docs/deployment.md`, `.env.production.example`, CI).
Remaining optional items are listed at the end of `todo.md` (housekeeping,
SMS/WhatsApp, loyalty, multi-language) plus the subscription/plans features
noted for later.
