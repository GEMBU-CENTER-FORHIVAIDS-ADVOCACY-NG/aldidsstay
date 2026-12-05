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

Login credentials: `owner@example.com` / `password` and
`manager@example.com` / `password`.

## Online booking flow

Guests can search availability and book at `/h/{slug}/book`. Room selection,
overlap checks and pricing all happen on the server; pending bookings hold a room
until `config('hotel.booking.pending_expiry_hours')` elapses. A confirmation link
is signed so guests without accounts can view or print their booking, while
signed-in guests can manage their own bookings under `/h/{slug}/my-bookings`.
Emails cover confirmation, cancellation, a 24-hour reminder and staff
notification; the hourly schedule expires stale pending bookings.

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
- Use HTTPS, queue workers and a scheduler; see `todo.md` Phase 10.
- Never enable a gateway in live mode without verifying its webhook URL and
  signature secret in that hotel's Settings → Payments page.

## Roadmap

`todo.md` is the full build plan. Phases 0, 0A and 1 (foundation, tenancy,
schema, models, factories, seeders, policies and isolation tests), the public
site (Phase 3), the online booking flow (Phase 4), hotel settings and the
room/menu administration screens are complete; work continues through payments,
wallet, front desk, POS and deployment.
