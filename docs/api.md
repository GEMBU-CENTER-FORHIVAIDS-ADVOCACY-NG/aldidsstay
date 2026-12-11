# Public & Admin API (v1)

The guest-facing site (rooms, booking, restaurant ordering) can be hosted
on a separate origin — a static site, SPA or another app — and talk to the
AldidsStay admin backend over this REST API. Everything the admin manages
(room types, menu, tables, gallery, prices) is served from the same
database the admin panel writes to, so changes in **Settings / Rooms / Menu**
appear on the public site immediately.

- **Base URL:** `https://<your-domain>/api/v1`
- **Format:** JSON. Errors use Laravel’s standard shape
  (`422` validation `{message, errors}`, `401`/`403`/`404` with `message`).
- **Rate limits:** writes are throttled (10/min/IP); reads use the default
  API limiter.
- **CORS:** set `API_CORS_ORIGINS` to your public site’s origin(s).

## Public endpoints (no key required)

Hotel-scoped by slug; unknown, private or suspended hotels return `404`.

| Method | Endpoint                                                                               | Notes                                                 |
| ------ | -------------------------------------------------------------------------------------- | ----------------------------------------------------- |
| GET    | `/hotels?q=`                                                                           | Public hotels list (search by name/city/state)        |
| GET    | `/hotels/{slug}`                                                                       | Hotel profile, contact, check-in/out times, currency  |
| GET    | `/hotels/{slug}/rooms?capacity=&max_price=&amenity=&check_in=&check_out=`              | Room types with images + availability filter          |
| GET    | `/hotels/{slug}/rooms/{roomSlug}`                                                      | Room type detail + amenities                          |
| GET    | `/hotels/{slug}/availability?check_in=&check_out=&capacity=&promo_code=`               | Available rooms per type + server pricing quote       |
| GET    | `/hotels/{slug}/menu?search=&category=&dietary=&max_price=`                            | Menu grouped by category                              |
| GET    | `/hotels/{slug}/restaurant/tables`                                                     | Active restaurant tables                              |
| GET    | `/hotels/{slug}/gallery`                                                               | Gallery images (paginated)                            |
| GET    | `/hotels/{slug}/reviews?limit=`                                                        | Approved reviews                                      |
| POST   | `/hotels/{slug}/contact`                                                               | Contact form → admin inbox                            |
| POST   | `/hotels/{slug}/bookings`                                                              | Create booking (see below)                            |
| GET    | `/hotels/{slug}/bookings/{reference}?email=`                                           | Track a booking (email must match the guest)          |
| POST   | `/hotels/{slug}/bookings/{reference}/cancel` `{email, reason?}`                        | Cancel + wallet refund reversal                       |
| POST   | `/hotels/{slug}/bookings/{reference}/pay-initialize` `{email, provider, payment_type}` | Returns `{checkout_url}` for Paystack/Flutterwave     |
| POST   | `/hotels/{slug}/orders`                                                                | Create food order (see below)                         |
| GET    | `/hotels/{slug}/orders/{orderNumber}?email=`                                           | Track an order (email must match)                     |
| POST   | `/hotels/{slug}/orders/{orderNumber}/pay-initialize` `{email, provider}`               | Returns `{checkout_url}`                              |
| POST   | `/hotels/{slug}/reservations`                                                          | Table reservation (capacity + blocked dates enforced) |

### Create a booking

```bash
curl -X POST $BASE/hotels/lagos-grand/bookings -H 'Content-Type: application/json' -d '{
  "room_type_id": 3,
  "check_in": "2026-12-24", "check_out": "2026-12-26",
  "adults": 2, "children": 0,
  "full_name": "Ada Guest", "email": "ada@example.com", "phone": "+234...",
  "notes": "Late arrival", "promo_code": "FESTIVE10"
}'
# → 201 { data: { reference, total, outstanding, … },
#         payment: { providers: [...], full_amount, deposit_amount, initialize_url } }
```

Send either `room_id` (specific room) or `room_type_id` (server picks the
first available room). Pricing is always computed server-side; overlapping
bookings are rejected with `422`. The booking starts `pending` and holds the
room for `hotel.booking.pending_expiry_hours` (24h) until paid — pay via
`pay-initialize`, which returns the gateway checkout URL to redirect the
guest to. Gateway booking payments charge the **full outstanding balance**
(`payment_type` is accepted for backwards compatibility, including legacy
`deposit` requests). Gateway callbacks/webhooks stay on this backend, so payment
confirmation works exactly as on the built-in site.

### Create a food order

```bash
curl -X POST $BASE/hotels/lagos-grand/orders -H 'Content-Type: application/json' -d '{
  "type": "takeaway",
  "contact_name": "Ada Guest", "contact_phone": "+234...",
  "contact_email": "ada@example.com",
  "payment_method": "pay_at_hotel",
  "items": [{"menu_item_id": 12, "quantity": 2, "notes": "no pepper"}]
}'
# type: dine_in (needs restaurant_table_id) | takeaway | room_service
#       (room_service needs booking_reference of a checked-in booking
#        whose guest email matches contact_email; charged to the folio)
# payment_method: pay_at_hotel | paystack | flutterwave
# → 201 { data: { order_number, total, status, … }, payment: { checkout_url } }
```

Item prices are re-checked server-side; unavailable items and occupied
tables are rejected with `422`. Orders appear instantly on the kitchen
board and POS.

## Admin endpoints (API key required)

Generate a per-hotel key in **Settings → API access** (shown once; only its
hash is stored). Send it as `X-Api-Key: ask_…`. A key only ever sees its own
hotel.

| Method | Endpoint                                                       | Notes                                                                                      |
| ------ | -------------------------------------------------------------- | ------------------------------------------------------------------------------------------ |
| GET    | `/admin/hotels/{slug}/bookings?status=&from=&to=&q=&per_page=` | Bookings list                                                                              |
| POST   | `/admin/hotels/{slug}/bookings`                                | Upsert a booking by reference (offline→online push; see below)                             |
| GET    | `/admin/hotels/{slug}/orders?status=&q=`                       | Orders list                                                                                |
| POST   | `/admin/hotels/{slug}/orders`                                  | Upsert an order by number (offline→online push; see below)                                 |
| GET    | `/admin/hotels/{slug}/rooms`                                   | Room types with rooms + statuses                                                           |
| POST   | `/admin/hotels/{slug}/room-types`                              | Upsert a room type by slug (offline→online push; see below)                                |
| POST   | `/admin/hotels/{slug}/rooms`                                   | Upsert a room by number (offline→online push; see below)                                   |
| GET    | `/admin/hotels/{slug}/rates`                                   | Seasonal rate overrides list (pulled by offline sync)                                      |
| POST   | `/admin/hotels/{slug}/rates`                                   | Upsert a seasonal rate by room type + start date (offline→online push)                     |
| GET    | `/admin/hotels/{slug}/menu`                                    | Menu items incl. station/barcode                                                           |
| GET    | `/admin/hotels/{slug}/summary`                                 | Today: arrivals, departures, due/overdue check-outs, in-house, pending, occupancy, revenue |

```bash
curl $BASE/admin/hotels/lagos-grand/summary -H "X-Api-Key: ask_..."
```

## Syncing the hosted copy into a local copy

The hosted (production) copy is the source of truth for guest transactions.
A local/development copy pulls bookings and orders from it — idempotently,
keyed by booking reference / order number — with:

```bash
# .env (local only — never on the server)
ONLINE_API_BASE_URL=https://hotel.aldids.ng/api/v1
ONLINE_API_KEY=ask_...        # from the ONLINE hotel's Settings → API access

php artisan sync:online                  # incremental (watermark per hotel)
php artisan sync:online --hotel=lagos-grand
php artisan sync:online --full           # refetch everything
```

- Uses the admin endpoints above with that hotel’s `X-Api-Key`; the catalog
  (room types/rooms and menu items/categories) is synced first — room
  types by slug, categories/items by normalized name (slug fallback;
  seeded slugs carry suffixes and slug-only matching re-inserted duplicate
  categories on every sync) — then bookings/orders reference rooms by
  number and menu items/tables by name, guests by email/phone (created
  locally when missing). Online user accounts are **not** copied —
  synced bookings/orders attach to local guest records instead.
- Only changes since the last sync are fetched (`updated_since` watermark
  stored per hotel in local settings, `api_sync.{slug}.last_synced_at`).
  Status changes made online (check-in, order ready/served, cancellations)
  update the local copies on the next run; payments upsert by reference.
- When the two env vars above are set, an open staff tab also triggers it
  automatically: the React poll (`POST /{hotel}/react-poll`, every 30s
  while visible) syncs the current hotel at most once per 30-second
  window — no Lerd queue/schedule workers needed locally (see
  `docs/local-development.md`). Leave the vars blank on the server itself;
  production keeps Supervisor + cron.
- **Push (offline → online):** catalog (room types, rooms, seasonal
  rates), bookings and orders created/changed on the local copy (e.g. a
  front-desk walk-in, a new room, a rate change, or a POS ticket status
  change) are pushed back with `php artisan sync:push --hotel={slug}`
  (also run automatically by the React poll before each pull, so pulling
  never overwrites a not-yet-pushed local change). It POSTs records
  changed locally since the last push/pull — tracked via
  `synced_from_online_at` / `pushed_online_at` timestamps — to the admin
  upsert endpoints above, in catalog-first order: room types by slug,
  rooms by **number**, rates by room type + start date, bookings by
  reference (with an overlap check so a room already booked online is
  rejected, 422, instead of double-booked), orders by order number with
  items matched by name. Guest/payments are upserted by email/phone and
  payment reference. Seasonal rates also pull **down** (`GET …/rates`).
  Online remains the source of truth for records it originated: once a
  record has been pulled from online, later online changes win on the
  next pull — unless the local copy changed it first, in which case the
  push lands first.

## Notes

- **Payments:** gateway keys remain per-hotel in Settings → Payments;
  `pay-initialize` uses that hotel’s enabled gateway. Webhook URLs are the
  existing per-hotel `/webhooks/{hotel}/paystack|flutterwave` on this backend.
- **Tracking endpoints** require the booking/order email as a lightweight
  shared secret (the reference alone is not enough). For guest accounts,
  the hosted frontend should use its own auth and pass the account email.
- **Wallet payments** are only available through the built-in logged-in
  site in v1; the API supports pay-at-hotel and online gateway payments.
