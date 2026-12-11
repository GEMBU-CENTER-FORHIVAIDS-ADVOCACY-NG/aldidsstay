# Data model (ERD)

Single database, shared schema. Every hotel-owned table carries `team_id`
(the starter kit's **Team** = a **Hotel**) with an index and a foreign key.
`App\Concerns\BelongsToHotel` fills `team_id` on create and applies
`App\Scopes\HotelScope`, so queries can never cross hotels. `users` is global;
a user's staff role lives on the `team_members` membership pivot, so the same
person can be a manager in one hotel and a waiter in another. Guests are
ordinary users who are **not** team members; their per-hotel profile lives in
`guests` (`user_id` nullable for walk-ins).

```mermaid
erDiagram
    users ||--o{ team_members : "staff of (role)"
    teams ||--o{ team_members : "has staff"
    teams ||--o{ team_invitations : "invites"
    users ||--o{ team_invitations : "accepts"

    teams ||--o{ room_types : "owns"
    room_types ||--o{ rooms : "has"
    room_types ||--o{ room_images : "gallery"
    room_types }o--o{ amenities : "amenity_room_type"

    teams ||--o{ guests : "has"
    users ||--o{ guests : "may be linked to"
    guests ||--o{ bookings : "books"
    rooms ||--o{ bookings : "reserved by"
    users ||--o{ bookings : "online booking"
    bookings ||--o{ booking_charges : "folio"
    bookings ||--o{ payments : "payable"
    bookings ||--o{ reviews : "reviewed"

    teams ||--o{ menu_categories : "owns"
    menu_categories ||--o{ menu_items : "has"
    menu_items ||--o{ order_items : "ordered in"
    menu_items ||--o{ menu_item_ingredients : "recipe"
    inventory_items ||--o{ menu_item_ingredients : "consumed by"
    inventory_items ||--o{ stock_movements : "ledger"

    teams ||--o{ restaurant_tables : "owns"
    restaurant_tables ||--o{ table_reservations : "reserved"
    guests ||--o{ table_reservations : "makes"
    restaurant_tables ||--o{ orders : "dine-in at"
    bookings ||--o{ orders : "room service for"
    orders ||--o{ order_items : "contains"
    orders ||--o{ order_payments : "settled by"
    orders ||--o{ payments : "payable online"
    users ||--o{ pos_shifts : "cashier"
    pos_shifts ||--o{ orders : "taken during"
    pos_shifts ||--o{ cash_movements : "pay in/out"
    orders ||--o{ reviews : "reviewed"

    teams ||--o{ payment_gateways : "per-hotel keys"
    payments }o--|| payment_gateways : "via"
    payments ||--o{ refunds : "refunded by"
    payments ||--o{ payment_webhook_events : "idempotency log"
    teams ||--o{ payment_webhook_events : "scoped to"

    teams ||--o{ wallets : "per-hotel wallet"
    users ||--o{ wallets : "owner (user)"
    guests ||--o{ wallets : "owner (walk-in)"
    customers ||--o{ wallets : "owner (customer)"
    wallets ||--o{ wallet_transactions : "append-only ledger"
    wallets ||--o{ wallet_topups : "funded by"
    wallets ||--o{ wallet_adjustments : "manual adjustments"
    wallet_topups ||--o{ payments : "payable"

    teams ||--o{ settings : "key/value"
    teams ||--o{ gallery_images : "public gallery"
    teams ||--o{ offers : "promos"
    bookings }o--|| offers : "promo applied"
    teams ||--o{ contact_messages : "inbox"
    teams ||--o{ newsletter_subscribers : "list"
    teams ||--o{ customers : "restaurant customers"
    teams ||--o{ audit_logs : "who did what"
```

## Key constraints

- Composite uniqueness is always scoped by hotel: `teams.slug`,
  `rooms(team_id, number)`, `bookings(team_id, reference)`,
  `menu_categories(team_id, slug)`, `payment_gateways(team_id, provider, mode)`,
  `wallets(team_id, user_id)` (and guest/customer variants),
  `wallet_transactions.reference` (global idempotency key),
  `orders(team_id, order_number)`.
- `wallet_transactions` is append-only: money corrections are reversal rows,
  balances are cached on `wallets` and reconciled against the ledger by the
  `wallets:reconcile` scheduled command.
- `payments` is polymorphic (`payable`): bookings, orders and wallet top-ups
  all settle through the same Paystack/Flutterwave gateway layer.
- Gateway secrets are stored encrypted (`encrypted` cast) per hotel in
  `payment_gateways`; they are never serialised to the frontend.
