# Hotel Web App (with Restaurant) – Build TODO

Stack: Laravel + React starter kit (Inertia.js, TypeScript, Tailwind, shadcn/ui), already installed.

**Multi-hotel model:** the starter kit's **Teams** feature = **Hotels**. One user can own or work in many hotels, and every hotel has its own rooms, menu, staff, guests, wallets, payment keys and settings. Everything below is **hotel-scoped** unless marked "platform-level". See Phase 0A.
Legend: `[ ]` to do · `[x]` done · **(MVP)** = needed for first launch

---

## Phase 0 – Project Setup & Foundations

- [ ] **Local environment: Lerd** (Podman-based Herd-like setup for Linux/macOS/WSL2)
    - [ ] Park the projects folder (`lerd park ~/Projects`) or link the project so it is served at `http://<project>.test`
    - [ ] Pick the PHP version for this project and enable HTTPS for the `.test` domain (needed for secure cookies and gateway callbacks)
    - [ ] Start the database (MySQL/PostgreSQL), Redis and Mailpit from Lerd's services and match the credentials in `.env`
    - [ ] Check how Lerd handles subdomains (for `{hotel-slug}.project.test`); if wildcard subdomains aren't supported, start with path-based hotel URLs (`/h/{slug}`) or add extra site aliases
    - [ ] Run queue workers and the scheduler locally (via Lerd's worker support if available, otherwise `php artisan queue:work` and `php artisan schedule:work`), since emails are queued
    - [ ] Add a webhook tunnel (Expose/ngrok/Cloudflare Tunnel) for testing Paystack/Flutterwave callbacks against the local `.test` site
- [ ] Confirm starter kit runs: `composer install`, `npm install`, `cp .env.example .env`, `php artisan key:generate`
- [ ] Configure database in `.env` (MySQL/PostgreSQL) and run `php artisan migrate`
- [ ] Run `composer run dev` and verify register/login/dashboard pages work
- [ ] Set app name, timezone (`Africa/Lagos`), currency (NGN) and locale in `config/app.php`
- [ ] Initialize Git repo, branch strategy (`main`, `develop`, feature branches)
- [ ] Install dev tooling: Pest/PHPUnit, Laravel Pint, ESLint/Prettier (check what the kit already ships)
- [ ] Set up storage link: `php artisan storage:link`
- [ ] **Local mail with Mailpit (via Lerd):**
    - [ ] Start Mailpit from Lerd (Services tab in the Lerd dashboard, or the `lerd` CLI service commands; check `lerd --help` for the exact syntax in your version)
    - [ ] Set `.env`: `MAIL_MAILER=smtp`, `MAIL_PORT=1025`, `MAIL_USERNAME=null`, `MAIL_PASSWORD=null`, `MAIL_ENCRYPTION=null`
    - [ ] Set `MAIL_HOST` to the host Lerd gives Mailpit (Lerd can write service settings into `.env`; check what it generates, as it may be the Mailpit container name rather than `localhost`)
    - [ ] Set a per-hotel-friendly default sender: `MAIL_FROM_ADDRESS="hello@hotel.test"` and `MAIL_FROM_NAME="${APP_NAME}"` (overridden per hotel later)
    - [ ] Open the Mailpit web inbox (default port 8025, or the link shown in Lerd) and send a test email (`php artisan tinker` → `Mail::raw('Test', fn($m) => $m->to('test@example.com')->subject('Mailpit test'));`)
    - [ ] Verify the starter kit's emails land in Mailpit: registration/email verification, password reset, staff invitation
    - [ ] Keep production mail settings out of `.env.example` defaults; use Mailpit values there for dev only
- [ ] Configure queue driver (`database` or `redis`) and run a worker locally
- [ ] Decide folder conventions (Actions/Services, Form Requests, Policies, Enums, Resources)
- [ ] Write a short README with setup steps

---

## Phase 0A – Multi-Hotel Foundation (Teams = Hotels) **(MVP)**

Do this **before** building any hotel feature, because retrofitting tenancy later is painful.

### Audit the starter kit's teams support

- [ ] Confirm the kit was installed with teams enabled (if not, enable/re-scaffold now while the project is empty)
- [ ] Read the existing team code: Team model, membership pivot, invitations, roles, current-team switching, team settings pages, middleware, policies, tests
- [ ] Decide naming: keep `Team` internally (easier starter-kit upgrades) and relabel to **"Hotel"** in all UI text, routes and emails, or rename classes fully
- [ ] Extend teams with hotel fields: `slug` (unique), logo, cover image, description, address, city, state, country, phone, email, website, timezone, currency, star rating, status (active/suspended/archived)
- [ ] Add hotel-level defaults: tax %, service charge %, check-in/out times, policies

### Tenancy design

- [ ] Use a **single database, shared schema** with `team_id` (hotel) on every tenant table
- [ ] Create `BelongsToHotel` trait: auto-fills `team_id` on create and applies a global scope for the current hotel
- [ ] Add `currentHotel()` helper and a `HotelContext` service as the one source of truth for the active hotel
- [ ] Resolve the current hotel: staff area → user's selected team; public guest site → URL (slug/subdomain); queued jobs/commands → pass hotel id explicitly and set context in the job
- [ ] Use composite unique indexes (e.g. `team_id + room number`, `team_id + slug`, `team_id + booking reference`)
- [ ] Scope route-model binding so `/bookings/{booking}` can never load another hotel's record
- [ ] Prefix cache keys, storage paths (`hotels/{id}/...`) and queue tags with the hotel id
- [ ] Provide an explicit `withoutHotelScope()` escape hatch for platform admin and system reports only

### Staff vs guests (important)

- [ ] **Staff** = team members with a role in that hotel. **Guests/customers** = ordinary users who are **not** team members
- [ ] Guests must never appear in the hotel's team/staff list or gain admin access by booking
- [ ] Link guests to hotels via the `guests` table (`team_id`, `user_id` nullable) so one login can book at many hotels with a separate profile, history and wallet per hotel
- [ ] Optional platform-level `super_admin` role to manage all hotels and support

### Roles & permissions per hotel

- [ ] Roles live on the **membership**, not the user: `owner`, `manager`, `receptionist`, `waiter`, `cashier`, `kitchen` (same person can be manager in Hotel A and waiter in Hotel B)
- [ ] Extend the starter kit's membership roles, or use `spatie/laravel-permission` with its teams option, keyed by hotel
- [ ] Policies and middleware always check role **in the current hotel**
- [ ] Staff invitations: invite by email with a role, accept flow, resend/revoke, pending list
- [ ] Owner-only actions: delete/archive hotel, transfer ownership, change payment keys
- [ ] Optional limit on number of hotels per owner (plans/subscriptions later)

### Hotel onboarding & switching

- [ ] "Create hotel" wizard: name, slug, address, currency, timezone, logo, tax settings, optional starter data (sample room types/menu)
- [ ] Hotel switcher in the sidebar (relabel the kit's team switcher); remember last used hotel
- [ ] Post-login redirect: no hotel → create/join or guest area; one hotel → straight in; many → last used
- [ ] Hotel settings area (profile, branding, staff, danger zone)
- [ ] Archive/delete hotel with confirmation, retention rules and data export

### Public site per hotel

- [ ] Pick routing: path (`/h/{slug}`), subdomain (`{slug}.yourdomain.com`) or custom domain (start with path or subdomain)
- [ ] Reserve system slugs (`admin`, `api`, `login`, etc.) and validate slug uniqueness
- [ ] Optional platform landing page listing all hotels with search
- [ ] Per-hotel branding (logo, colors, SEO title/description) applied to public layout and emails

---

## Phase 1 – Planning & Database Design

- [ ] Define roles per hotel membership: `owner`, `manager`, `receptionist`, `waiter`, `cashier`, `kitchen`; guests/customers are regular users who are not team members (see Phase 0A)
- [ ] Define permissions per role (e.g. receptionist: bookings/check-in; waiter: take orders; cashier: take payments, close shifts; manager: discounts, voids, reports)
- [ ] Draw ERD for all modules below
- [ ] Create enums: `BookingStatus`, `PaymentStatus`, `OrderStatus`, `RoomStatus`, `UserRole`
- [ ] Plan seeders & factories for realistic demo data, including **at least two hotels** with separate staff, rooms and menus to test isolation

### Core tables (migrations + models + factories)

- [ ] **Add `team_id` (hotel) + index + FK to every table below** that belongs to a hotel (rooms, bookings, menu, orders, payments, wallets, settings, etc.) and use the `BelongsToHotel` trait on its model
- [ ] Extend the starter kit `teams` table with hotel profile fields (see Phase 0A); keep `users` global

- [ ] `roles` / role column on `users` (or use `spatie/laravel-permission`)
- [ ] `room_types` (name, slug, description, base_price, capacity, bed_type, size, amenities)
- [ ] `rooms` (room_type_id, number, floor, status)
- [ ] `room_images` (room_type_id, path, sort_order)
- [ ] `amenities` + `amenity_room_type` pivot
- [ ] `bookings` (user_id, room_id, check_in, check_out, adults, children, total, status, reference, notes)
- [ ] `payments` (payable morph, provider, reference, gateway_reference, amount, fee, currency, status, channel, raw_response JSON, paid_at)
- [ ] `payment_gateways` (`team_id`, provider, is_enabled, mode, encrypted keys, webhook secret, extra JSON; unique per hotel + provider + mode); see Phase 6
- [ ] `payment_webhook_events` (provider, event_id, payload, processed_at) for idempotency and debugging
- [ ] `refunds` (payment_id, amount, reason, status, gateway_reference, processed_by)

### Wallet tables

- [ ] `wallets` (`team_id`, user_id, optional `guest_id` for walk-in guests, currency, balance, status: active/frozen/closed, pin_hash nullable, timestamps; unique per hotel + user, so each hotel has its own wallet balance)
- [ ] `wallet_transactions` (wallet_id, type: credit/debit, category: topup/payment/refund/adjustment/transfer/bonus/reversal, amount, balance_before, balance_after, reference unique, `source` morph (payment, booking, order, refund), description, meta JSON, created_by, created_at). Treat as append-only: never update or delete rows
- [ ] `wallet_topups` (wallet_id, payment_id, amount, status) or reuse `payments` with a `wallet_funding` payable type
- [ ] `wallet_adjustments` (wallet_id, type, amount, reason, requested_by, approved_by, status) for manual admin credits/debits needing approval
- [ ] `wallet_settings` entries in `settings`: min/max top-up, max wallet balance, daily spend limit, low-balance alert threshold, bonus rules
- [ ] `menu_categories` (name, slug, sort_order, is_active)
- [ ] `menu_items` (category_id, name, description, price, image, is_available, is_featured, dietary tags)
- [ ] `restaurant_tables` (name, capacity, location, is_active)
- [ ] `table_reservations` (user_id, table_id, date, time, party_size, status, special_requests)
- [ ] `orders` (user_id, booking_id nullable, type: room-service/dine-in/takeaway, status, total, notes)
- [ ] `order_items` (order_id, menu_item_id, quantity, unit_price)
- [ ] `reviews` (user_id, reviewable morph, rating, comment, is_approved)
- [ ] `settings` (key/value for hotel info, tax rate, check-in/out times)
- [ ] `contact_messages`
- [ ] `gallery_images`, `offers/promotions` (optional)

### Additional tables for Front Desk & POS

- [ ] `guests` (full_name, phone, email, ID type/number, address, nationality, notes; `user_id` nullable so walk-in guests don't need an account)
- [ ] Update `bookings`: add `guest_id`, `source` (online/walk_in/phone/agent), `created_by` (staff user), `deposit_paid`, `internal_notes`
- [ ] `booking_charges` / folio (booking_id, description, amount, source: room/restaurant/laundry/other, posted_by)
- [ ] Update `orders`: add `channel` (online/pos), `table_id`, `waiter_id`, `cashier_id`, `discount`, `tax`, `service_charge`, `order_number`, `shift_id`
- [ ] `order_payments` (order_id, method: cash/card/transfer/room_charge, amount, reference, received_by) to support split payments
- [ ] `pos_shifts` (cashier_id, opened_at, closed_at, opening_float, expected_cash, counted_cash, variance)
- [ ] `cash_movements` (shift_id, type: pay_in/pay_out, amount, reason)
- [ ] `order_item_modifiers` / notes (e.g. "no pepper", extras) (optional)
- [ ] `inventory_items` and `stock_movements` (optional, for stock deduction on sale)
- [ ] `audit_logs` for voids, refunds, discounts and price overrides

---

## Phase 2 – Authentication, Roles & Access Control

- [ ] Review the starter kit's auth flows (register, login, reset, email verification, 2FA if included)
- [ ] Separate sign-up paths: **staff/owner** (creates or joins a hotel) vs **guest/customer** (registers from a hotel's public site, not added to the team)
- [ ] Share `currentHotel`, the user's hotel list and their role in the current hotel via Inertia shared props
- [ ] Add `role` to users and update registration/profile (phone number, address)
- [ ] Install & configure permissions (`spatie/laravel-permission`) or build simple role middleware
- [ ] Create policies for Booking, Order, Reservation, MenuItem, Room
- [ ] Share auth user + role/permissions via Inertia `HandleInertiaRequests` middleware
- [ ] Protect admin routes with `role:admin|manager|receptionist` middleware
- [ ] Seed default admin account
- [ ] Redirect users after login based on role (guest → home/my bookings, staff → admin dashboard)

---

## Phase 3 – Public Website (Guest-Facing) **(MVP)**

- [ ] Create a public layout (header, nav, footer, mobile menu) in `resources/js/layouts`
- [ ] Make the public layout **hotel-aware**: hotel logo, name, contact details, colors and SEO come from the hotel resolved by slug/subdomain
- [ ] All public queries (rooms, menu, gallery, reviews) are scoped to the resolved hotel; unknown or suspended hotel slug shows a 404
- [ ] Define SEO defaults with Inertia `<Head>` (title, meta description, OG tags)
- [ ] **Home page**: hero, search/availability widget, featured rooms, restaurant teaser, amenities, testimonials, CTA
- [ ] **About** page
- [ ] **Rooms listing** page with filters (price, capacity, amenities, dates) and pagination
- [ ] **Room detail** page: gallery/carousel, description, amenities, price, reviews, "Book now"
- [ ] **Restaurant landing** page (see Phase 5)
- [ ] **Gallery** page
- [ ] **Contact** page with form, map embed, validation, email notification
- [ ] Footer links: Terms, Privacy, FAQ
- [ ] Custom 404/500 error pages
- [ ] Reusable components: `RoomCard`, `MenuItemCard`, `RatingStars`, `DateRangePicker`, `PageHeader`, `EmptyState`
- [ ] Ensure fully responsive and accessible (keyboard nav, alt text, contrast)
- [ ] Dark mode check (starter kit includes appearance toggle)

---

## Phase 4 – Room Booking Module **(MVP)**

### Availability & booking

- [ ] Build availability query/service (rooms not overlapping with confirmed/pending bookings)
- [ ] Availability search endpoint (check-in, check-out, guests)
- [ ] Price calculation service (nights × rate, taxes, service charge, discounts)
- [ ] Booking form: dates, guests, special requests, guest details
- [ ] Prevent double-booking using DB transaction + row locking
- [ ] Generate unique booking reference (e.g. `HTL-20261130-AB12`)
- [ ] Booking summary / confirmation page
- [ ] Booking statuses: pending → confirmed → checked_in → checked_out / cancelled / no_show
- [ ] Auto-expire unpaid pending bookings (scheduled job)

### Guest account area

- [ ] "My Bookings" list and detail page
- [ ] Cancel booking (with cancellation policy rules)
- [ ] Modify dates (optional, later)
- [ ] Download/print booking confirmation (PDF)
- [ ] Profile & password settings (starter kit settings pages – extend with phone/address)

### Notifications

- [ ] Booking confirmation email (queued), branded per hotel (name, logo, address, reply-to)
- [ ] Cancellation email
- [ ] Reminder email 24h before check-in (scheduled)
- [ ] Notify staff of new booking

---

## Phase 5 – Restaurant Module **(MVP)**

### Public menu

- [ ] Restaurant landing page: story, hours, gallery, featured dishes, CTA
- [ ] Menu page grouped by category with tabs/anchors
- [ ] Search & filter (category, price, vegetarian/vegan/spicy/gluten-free tags)
- [ ] Menu item detail dialog (image, description, price, allergens)
- [ ] Show unavailable items as "sold out" instead of hiding (configurable)

### Table reservations

- [ ] Reservation form: date, time slot, party size, contact info, special requests
- [ ] Table availability logic (capacity, time slots, turnover duration)
- [ ] Reservation confirmation email/SMS
- [ ] "My Reservations" page (view/cancel)
- [ ] Block dates/time slots (holidays, private events)

### Ordering (room service / dine-in / takeaway)

- [ ] Cart state (React context or Zustand) persisted to localStorage
- [ ] Cart drawer/page with quantity edit, notes, subtotal
- [ ] Checkout: order type, room number (link to active booking) or table number, payment method
- [ ] Order placement endpoint with validation & price re-check on server
- [ ] Order statuses: pending → preparing → ready → delivered / cancelled
- [ ] Order history + order tracking page for guests
- [ ] Charge to room option (adds to booking folio)
- [ ] Order confirmation email

### Kitchen / staff view

- [ ] Live order board for restaurant staff (polling or Laravel Reverb broadcasting)
- [ ] Change order status with one click
- [ ] Sound/visual alert for new orders
- [ ] Print kitchen ticket (optional)

---

## Phase 6 – Payments **(MVP)**

Goal: accept online payments via **Paystack** and **Flutterwave**, with API keys managed from the admin Settings page (no code or `.env` edits needed to change them).

**Per-hotel keys:** each hotel connects its **own** Paystack/Flutterwave account so money goes straight to that hotel. Credentials, mode, enabled gateways and webhook URLs are all stored and resolved per hotel.

- [x] `PaymentSettings` resolves credentials for the **current hotel** (from hotel context, or from the payment record's hotel inside webhooks/jobs)
- [x] Hotel-specific webhook URLs, e.g. `/webhooks/{hotel}/paystack` and `/webhooks/{hotel}/flutterwave`, so the right keys verify the signature
- [x] Only the hotel `owner` (and optionally `manager`) can view/edit that hotel's payment keys
- [x] Optional platform-level fallback gateway for hotels that haven't connected their own (decide whether to allow)
- [x] Payments, refunds and reports are always filtered by hotel

### Settings-driven credentials (design)

- [x] Create `payment_gateways` table: `provider` (paystack/flutterwave), `is_enabled`, `mode` (test/live), `public_key`, `secret_key`, `webhook_secret` / `secret_hash`, `encryption_key` (Flutterwave v3), `extra` (JSON), timestamps
- [x] Store secrets **encrypted** using Eloquent `encrypted` cast; never return secrets to the frontend (only masked values like `sk_live_••••1234`)
- [x] Keep separate test and live key sets (or one row per provider + mode) so switching mode doesn't require re-entering keys
- [x] Create `PaymentSettings` service/repository that resolves credentials: DB value first, fallback to `.env`/`config/services.php`
- [x] Cache resolved settings and clear the cache whenever settings are saved
- [x] Add `payment_settings` permission; only `admin` (and optionally `manager`) can view/edit
- [x] Log every credentials change in `audit_logs` (who, when, which provider; never the secret value)

### Admin Settings page: Payments tab (React + Inertia)

- [x] Add `Settings → Payments` page using the starter kit's settings layout style
- [x] Card per provider (Paystack, Flutterwave) with: enable toggle, test/live mode switch, public key, secret key, webhook secret/hash
- [x] Secret inputs are password-type, show masked value when already saved, and only overwrite if a new value is entered
- [x] Show the **hotel-specific webhook URL** for each provider with a copy button (e.g. `/webhooks/{hotel-slug}/paystack`) and short setup instructions
- [x] "Test connection" button (calls the provider API with the saved keys and reports success/failure)
- [x] Choose default gateway and which gateways show at checkout
- [x] Set currency (default NGN), minimum amount, and deposit percentage for bookings
- [x] Form Request validation (key prefix checks such as `pk_`/`sk_` for Paystack, `FLWPUBK`/`FLWSECK` for Flutterwave)
- [x] Prevent enabling a gateway when required keys are missing

### Gateway abstraction (backend)

- [x] Create `PaymentGateway` interface: `initialize()`, `verify()`, `refund()`, `handleWebhook()`
- [x] Implement `PaystackGateway` (initialize transaction, verify by reference, refund, webhook signature via `x-paystack-signature` HMAC SHA512)
- [x] Implement `FlutterwaveGateway` (create payment link, verify transaction, refund, webhook check via `verif-hash` header)
- [x] Create `PaymentManager` factory that returns the right gateway and loads credentials from `PaymentSettings` at runtime
- [x] Use Laravel `Http` client (or official SDKs) with timeouts and retries
- [x] Support amounts in the correct unit (Paystack uses kobo, so convert NGN × 100)

### Payment flow

- [ ] Payment initialization endpoint for bookings (deposit or full) and online restaurant orders
- [x] Create `payments` row (status `pending`) with unique server-generated reference **before** redirecting
- [x] Redirect to hosted checkout (or use inline popup with the public key passed via Inertia props)
- [x] Callback/redirect page: always **verify server-side** with the gateway before marking as paid
- [ ] **Webhook** endpoints: verify signature, ensure idempotency (ignore already-processed events), then update payment, booking and order status
- [x] Exclude webhook routes from CSRF and apply rate limiting
- [ ] Handle states: pending, successful, failed, abandoned, refunded, partially refunded
- [ ] Confirm booking/order only after successful verification; send confirmation email
- [ ] Retry payment link for failed/pending payments from "My Bookings" and "My Orders"
- [x] Scheduled job to re-verify stale pending payments and expire unpaid bookings
- [ ] Support pay-at-hotel option and offline methods (cash, transfer) recorded by staff
- [ ] Front desk: send a payment link to a guest by email/SMS for phone bookings
- [ ] POS: optional "pay online" via QR/payment link for card/transfer payments (optional)
- [x] Reconcile amount and currency from the gateway response against the expected amount (reject mismatches)

### Refunds, receipts & history

- [x] Admin-initiated refund (full/partial) through the gateway API with reason and permission check
- [x] Update booking/order and folio after refund
- [ ] Invoice/receipt generation (PDF) with gateway reference
- [ ] Payment history in guest account and admin payments table (filter by gateway, status, date)
- [ ] Admin payments report: totals by gateway, fees, refunds, failed payments
- [ ] Export transactions to CSV/Excel

### Testing payments

- [ ] Use Paystack/Flutterwave test keys and test cards in local/staging
- [x] Use `Http::fake()` for unit/feature tests of both gateways
- [x] Test webhook with valid, invalid and duplicate signatures
- [x] Test settings page: secrets masked, update without re-entering, unauthorized access blocked
- [ ] Test switching between test/live mode and between gateways
- [ ] Use a tunnel (Expose/ngrok) to receive webhooks locally

---

## Phase 6A – Wallet Management for Guests & Customers **(MVP)**

Goal: every guest/customer has a wallet they can fund online (Paystack/Flutterwave) or at the front desk, and spend on room bookings, restaurant orders, POS bills and folio charges. Refunds can go back to the wallet.

### Core wallet engine (backend)

- [ ] Wallets are **per hotel**: create a guest's wallet for a hotel the first time they register/book/fund there (not globally at sign-up); funds in Hotel A can't be spent at Hotel B
- [ ] Decide handling for walk-in guests: wallet attached to `guests` record, then **merged into the user's wallet** when they later create an account (match by verified email/phone)
- [ ] Build `WalletService` as the **only** place that changes balances: `credit()`, `debit()`, `transfer()`, `freeze()`, `reverse()`
- [ ] Wrap every balance change in a DB transaction with `lockForUpdate()` on the wallet row to prevent race conditions and double spending
- [ ] Reject debits that exceed the balance (no negative balances unless explicitly allowed for staff)
- [ ] Idempotency: unique `reference` per transaction so retries and duplicate webhooks never credit twice
- [ ] Store `balance_before` / `balance_after` on each ledger row; balance column is a cache that must match the ledger sum
- [ ] Store money as integer minor units (kobo) or `decimal(15,2)`; never floats
- [ ] Custom exceptions (`InsufficientBalance`, `WalletFrozen`, `LimitExceeded`) with friendly messages
- [ ] Policies: users can only view their own wallet; staff access by permission
- [ ] Artisan command/scheduled job to reconcile wallet balances against ledger and report mismatches

### Funding the wallet (top-up)

- [ ] "Fund wallet" page with amount input, quick-amount buttons and gateway choice (Paystack/Flutterwave, whichever are enabled in Settings)
- [ ] Reuse the Phase 6 gateway abstraction: initialize → redirect/popup → verify → **credit wallet only after verified success**
- [ ] Webhook handler credits the wallet idempotently, even if the user closes the browser before the callback
- [ ] Enforce min/max top-up and max wallet balance from Settings
- [ ] Pending/failed top-ups shown in history with retry option
- [ ] Front desk top-up: receptionist records cash/transfer/card deposit for a guest wallet (shift-linked, receipt printed, audit logged)
- [ ] Optional bonuses/promos on top-up (e.g. fund ₦50,000 get ₦2,000 bonus) driven by Settings

### Spending from the wallet

- [ ] "Pay with wallet" option at **online booking checkout**; support full or partial wallet payment with the balance paid via gateway
- [ ] "Pay with wallet" for **online restaurant orders** and table-reservation deposits
- [ ] **Front desk**: pay booking deposit/balance and folio settlement from guest wallet
- [ ] **POS**: pay bill from wallet by searching guest (name/phone/QR); require wallet PIN or OTP for confirmation
- [ ] Combine methods in split payments (wallet + cash + card)
- [ ] Record each spend as a `wallet_transactions` debit linked to the booking/order/payment
- [ ] Block spending if wallet is frozen; enforce daily/per-transaction limits from Settings
- [ ] Send receipt/notification after each debit

### Refunds & adjustments

- [ ] Cancellation/refund flow with choice: refund to original payment method or **refund to wallet** (instant)
- [ ] Policy setting: refund to wallet only (e.g. for non-refundable rates)
- [ ] Reversal of wallet payments when an order/booking is cancelled or a POS order is voided
- [ ] Admin manual credit/debit with required reason; large amounts require second-person approval
- [ ] Freeze/unfreeze wallet with reason (fraud, dispute)
- [ ] Wallet-to-wallet transfer between guests (optional, off by default)
- [ ] Withdrawal of wallet balance to bank (optional, with approval and gateway transfer API)

### Guest/customer wallet UI (React + Inertia)

- [ ] Wallet dashboard: current balance, "Fund wallet" button, recent transactions, pending top-ups
- [ ] Transaction history with filters (type, category, date range), pagination and CSV/PDF statement download
- [ ] Transaction detail with linked booking/order and receipt
- [ ] Set/change wallet PIN (hashed) and optional OTP for large payments
- [ ] Low-balance and top-up success notifications (email/SMS/in-app)
- [ ] Show wallet balance in header/user menu and at checkout
- [ ] Empty, loading and error states; skeletons for balance and history

### Staff/admin wallet management

- [ ] Admin **Wallets** page: search users/guests, balances, status, total liabilities (sum of all wallet balances)
- [ ] Wallet detail: full ledger, top-ups, adjustments, linked guest profile, freeze/unfreeze, manual credit/debit
- [ ] Front desk quick view of a guest's wallet balance inside booking and folio screens
- [ ] Reports: total top-ups, wallet spend by module (rooms/restaurant), refunds to wallet, outstanding balances, adjustments by staff
- [ ] Export wallet transactions to CSV/Excel
- [ ] Settings → **Wallet** tab: enable/disable wallet, min/max top-up, max balance, daily limit, PIN/OTP requirement, bonus rules, refund-to-wallet default

### Notifications & audit

- [ ] Notifications: top-up success, payment from wallet, refund to wallet, adjustment, low balance, wallet frozen
- [ ] Audit log for all staff actions (manual credit/debit, freeze, approvals) with who/why/when
- [ ] Alerts to admin for suspicious activity (many failed PIN attempts, unusual top-up/spend patterns)

---

## Phase 7 – Admin / Staff Dashboard **(MVP)**

- [ ] Admin layout with sidebar (extend starter kit's app sidebar layout) with the **hotel switcher** at the top
- [ ] Sidebar menu items shown/hidden by the user's role in the current hotel
- [ ] Owner **portfolio overview** across all their hotels (revenue, occupancy, orders per hotel) with drill-down into each hotel
- [ ] Hotel-scoped staff management: list members, change role, remove, pending invitations
- [ ] Dashboard overview: today's check-ins/outs, occupancy %, revenue, pending orders, upcoming reservations
- [ ] Charts (Recharts): revenue, occupancy, top menu items

### Hotel management

- [ ] CRUD room types (with multi-image upload, amenities)
- [ ] CRUD rooms + status management (available, occupied, cleaning, maintenance)
- [ ] Bookings table: search, filter by status/date, view detail
- [ ] Create booking manually (walk-in/phone)
- [ ] Check-in / check-out actions
- [ ] Calendar/timeline view of room occupancy
- [ ] Seasonal pricing / special rates (optional)

### Restaurant management

- [ ] CRUD menu categories (drag-and-drop sorting)
- [ ] CRUD menu items (image upload, tags, availability toggle)
- [ ] Manage tables and time slots
- [ ] Reservations list with confirm/cancel/seat actions
- [ ] Orders list + detail + status updates

### General management

- [ ] Guests/users management (list, view history, change role, deactivate)
- [ ] Reviews moderation (approve/reject)
- [ ] Contact messages inbox
- [ ] Hotel settings (name, address, phone, tax %, check-in/out times, policies, opening hours)
- [ ] Settings page **per hotel** with tabs: General/Profile, Booking, Restaurant/POS, **Payments (Paystack/Flutterwave keys)**, **Wallet**, Email/SMS, Notifications, Staff & Roles
- [ ] Settings page restricted to admin; secret fields masked and encrypted at rest
- [ ] Reusable data table component (sorting, filters, pagination) with shadcn/ui + TanStack Table
- [ ] Activity log (optional: `spatie/laravel-activitylog`)

---

## Phase 7A – Front Desk: Receptionist Booking for Walk-in/Phone Guests **(MVP)**

Dedicated area (`/front-desk`) for receptionists, separate from the guest-facing booking flow.

### Guest handling

- [ ] Front-desk dashboard: today's arrivals, departures, in-house guests, available rooms, pending payments
- [ ] Guest search by name/phone/email/booking reference
- [ ] Quick "New Guest" form (no account or password required)
- [ ] Reuse existing guest profile if phone/email matches (avoid duplicates)
- [ ] Capture ID details (type, number) and notes; optional ID photo upload
- [ ] Option to invite guest to create an account later (send link by email/SMS)

### Create booking on behalf of guest

- [ ] Booking wizard: dates → available rooms → guest details → rates → payment → confirm
- [ ] Reuse the same availability and price services as online booking (single source of truth)
- [ ] Room selection by specific room number (not just type), with room status shown
- [ ] Rate override with permission + reason (logged in audit log)
- [ ] Apply discount/promo code (permission-controlled)
- [ ] Record booking source: walk-in / phone / agent / other
- [ ] Record payment: cash, POS card terminal, bank transfer, partial deposit, or pay later
- [ ] Issue receipt/invoice (PDF + print-friendly view)
- [ ] Send confirmation by email/SMS if guest provides contact details

### Stay operations

- [ ] Immediate check-in for walk-ins (create + check in in one action)
- [ ] Check-in / check-out flow with room status updates (occupied → cleaning)
- [ ] Extend stay, shorten stay, change room (with rate adjustment)
- [ ] Cancel / mark no-show with reason
- [ ] Guest folio: view all charges (room, restaurant room-charges, extras), add manual charges
- [ ] Settle bill at checkout (split payments, partial payment, outstanding balance warning)
- [ ] Print final invoice / folio
- [ ] Block double-booking when two staff book the same room (DB locking + clear error message)
- [ ] Room rack / calendar view (drag to book optional)
- [ ] Shift handover notes between receptionists

### Permissions & logs

- [ ] `receptionist` role can create/edit bookings but not delete or edit past financial records
- [ ] Log who created/modified each booking (`created_by`, activity log)

---

## Phase 7B – Restaurant Point of Sale (POS) for Staff **(MVP)**

Staff-only interface (`/pos`), optimized for tablet/touch and fast order entry. Separate layout from the admin dashboard.

### POS setup

- [ ] Create POS layout: full-screen, large touch targets, minimal navigation
- [ ] Role-based access: `waiter`, `cashier`, `manager`; PIN login for quick staff switching (optional)
- [ ] Open/close **shift** with opening float (cashier)
- [ ] Block sales if no shift is open

### Order taking

- [ ] Table map/grid with live status (free, occupied, bill requested, reserved)
- [ ] Menu panel: category tabs, search, item grid with images/prices, unavailable items disabled
- [ ] Add items to ticket with quantity, notes and modifiers
- [ ] Order types: dine-in (table), takeaway, room service (select in-house guest/room)
- [ ] Open multiple tabs/orders simultaneously; hold and resume orders
- [ ] Edit an open order (add items, change quantity) with kitchen notified of changes
- [ ] Transfer order to another table; merge tables; split bill by item or by person
- [ ] Assign waiter automatically from logged-in user
- [ ] Server-side price and total calculation (tax, service charge, discount)

### Kitchen & bar flow

- [ ] Send to kitchen action generates tickets by station (kitchen/bar)
- [ ] Kitchen display screen (KDS) with live updates (Laravel Reverb or polling)
- [ ] Item/order status: new → preparing → ready → served
- [ ] Notify waiter when order is ready
- [ ] Print kitchen ticket (browser print or ESC/POS thermal printer, optional)
- [ ] Online orders and POS orders appear in the same queue (distinguished by channel)

### Billing & payment

- [ ] Bill preview and print/share receipt (thermal-friendly 80mm layout)
- [ ] Payment methods: cash (with change calculation), card terminal, bank transfer, **charge to room**
- [ ] Split payments (e.g. part cash, part card)
- [ ] Charge to room: search in-house guest, validate checked-in booking, post to guest folio
- [ ] Discounts (percentage/fixed) requiring manager approval
- [ ] Void item / void order / refund requiring manager PIN + reason (audit logged)
- [ ] Tips field (optional)
- [ ] Auto-free table after payment

### Cash management & reporting

- [ ] Pay-in / pay-out cash movements with reason
- [ ] Close shift: expected vs counted cash, variance report
- [ ] X-report (mid-shift) and Z-report (end of day)
- [ ] Daily sales summary: by payment method, category, waiter, item
- [ ] Order history with search/filter and reprint receipt
- [ ] Export sales to CSV/Excel

### Extras

- [ ] Offline resilience: queue orders locally if connection drops (optional, advanced)
- [ ] Low-stock alerts and auto-deduct inventory on sale (optional)
- [ ] Barcode/QR scanning for table or room (optional)
- [ ] Sound alerts for ready orders

---

## Phase 8 – Reports & Extras

- [x] Reports: separate hotel and restaurant reports (occupancy, revenue by period, booking sources, restaurant sales, best sellers)
- [x] Export to CSV/Excel/PDF
- [x] Reviews & ratings submission by guests after checkout/order
- [x] Promo codes / discounts
- [x] Newsletter signup
- [ ] Multi-language (optional)
- [ ] Loyalty points (optional)
- [ ] SMS/WhatsApp notifications (optional)
- [ ] Housekeeping module (optional)

---

## Phase 9 – Quality, Security & Performance

### Testing

- [ ] Feature tests: auth, booking flow, availability, double-booking prevention
- [ ] Feature tests: ordering, reservation, payment webhook
- [ ] Feature tests: receptionist walk-in booking, immediate check-in, folio settlement, concurrent booking of same room
- [ ] Feature tests: POS order flow, split payment, charge to room, void/discount approval, shift close variance
- [ ] Authorization tests: waiter cannot void/discount without manager, receptionist cannot access POS reports
- [ ] Wallet tests: credit/debit, insufficient balance, frozen wallet, limits, ledger vs balance reconciliation
- [ ] Wallet concurrency tests: simultaneous debits cannot overspend; duplicate webhook cannot double-credit
- [ ] Wallet flow tests: top-up via gateway, partial wallet + gateway checkout, refund to wallet, POS wallet payment with PIN, admin adjustment approval
- [ ] Guest-to-account wallet merge test and wallet policy tests (users can't view other wallets)
- [ ] **Tenant isolation tests:** user in Hotel A cannot list, view, edit or delete Hotel B's rooms, bookings, orders, wallets, payments or settings (including by guessing IDs)
- [ ] Hotel switching test: data and permissions change correctly when the user switches hotel
- [ ] Role-per-hotel test: same user is manager in Hotel A and has no access in Hotel B
- [ ] Guests are not team members: booking never grants staff access
- [ ] Webhook test: payment for Hotel A is verified with Hotel A's keys and updates only Hotel A's records
- [ ] Jobs/queues test: queued jobs and scheduled commands run with the correct hotel context
- [ ] Policy/authorization tests (guest can't access admin or others' bookings)
- [ ] Unit tests: price calculator, availability service
- [ ] Frontend component tests (Vitest/React Testing Library) for key components
- [ ] Optional E2E tests (Playwright) for booking and ordering

### Security

- [ ] Validate everything with Form Requests; never trust client prices
- [ ] **Tenant isolation:** global scope on all tenant models, scoped route binding, and policies that check the hotel; review every raw query/`DB::table` call and every `withoutGlobalScopes()` use
- [ ] Never accept `team_id`/`hotel_id` from the client for tenant writes; take it from the server-side hotel context
- [ ] Validate `exists`/`unique` rules with the hotel scope so IDs from other hotels are rejected
- [ ] Separate file storage per hotel and authorize access to private files (ID photos, invoices)
- [ ] Rate limit auth, contact form, booking and payment endpoints
- [ ] Verify webhook signatures
- [ ] Keep `APP_KEY` safe and backed up: gateway secrets are encrypted with it, and losing it makes saved keys unreadable
- [ ] Never log or expose gateway secret keys (hide from error pages, Inertia props, and logs)
- [ ] Rotate keys immediately if leaked; document the rotation process
- [ ] Wallet: rate-limit PIN attempts and lock after repeated failures; hash PINs; require re-auth for sensitive actions
- [ ] Wallet: make `wallet_transactions` append-only (no update/delete in code; consider DB-level restrictions) and corrections via reversal entries
- [ ] Wallet: never trust client-sent amounts or balances; all calculations happen server-side
- [ ] Wallet: check local regulations/compliance (stored-value limits, KYC) before enabling withdrawals or large balances
- [ ] Sanitize/validate uploads (type, size), store outside public where needed
- [ ] Enable HTTPS, secure cookies, CSRF (default), security headers
- [ ] Review mass assignment (`$fillable`) and authorization on every controller

### Performance

- [ ] Eager load relationships (avoid N+1; use Telescope/Debugbar locally)
- [ ] Add DB indexes (booking dates, room status, order status, slugs)
- [ ] Cache menu, room types, settings (cache keys always include the hotel id)
- [ ] Optimize images (resize/WebP, lazy loading)
- [ ] Code-splitting with Inertia lazy page resolving; deferred props where useful
- [ ] Queue emails, PDFs and notifications

---

## Phase 10 – Deployment & Launch

- [ ] Choose hosting (VPS with Forge/Ploi, or shared/managed platform)
- [ ] Production `.env`, `APP_DEBUG=false`, `php artisan config:cache route:cache view:cache`
- [ ] Build assets: `npm run build`
- [ ] Set up MySQL/PostgreSQL, Redis, queue worker (Supervisor), scheduler cron
- [ ] Configure domain, SSL, email provider (SES/Mailgun/Postmark), file storage (S3 optional)
- [ ] If using subdomains: wildcard DNS + wildcard SSL; if custom domains: domain verification and automatic SSL issuance
- [ ] Per-hotel sender name/reply-to for emails (and optional per-hotel SMTP later)
- [ ] Set up CI (GitHub Actions: tests, Pint, lint, build)
- [ ] Database backups & error monitoring (Sentry/Flare)
- [ ] Seed production data (admin, hotel settings, menu, rooms)
- [ ] Final QA checklist across devices/browsers
- [ ] Go live and monitor logs

---

## Suggested Build Order (MVP Path)

1. Phase 0 → **Phase 0A (multi-hotel foundation)** → Phase 1 → Phase 2
2. Admin CRUD for rooms and menu (Phase 7, partial) so there's data to display
3. Public pages (Phase 3)
4. Booking flow (Phase 4) → Payments (Phase 6)
5. Wallet engine and top-up (Phase 6A), built on the gateway layer from step 4, then wire "pay with wallet" into the booking checkout
6. Front desk booking for walk-in guests (Phase 7A), reusing the booking services from step 4 and adding wallet top-up/payment
7. Restaurant menu + reservations + online ordering (Phase 5), with wallet payment at checkout
8. POS for restaurant staff (Phase 7B), reusing orders/menu from step 7, including charge-to-room via the folio from 7A and wallet payment with PIN
9. Remaining admin features, reports, testing, deployment

## Handy Commands

```bash
php artisan make:model Room -mfsc --policy      # model, migration, factory, seeder, controller, policy
php artisan make:request StoreBookingRequest
php artisan make:enum BookingStatus             # or create manually in app/Enums
php artisan make:job SendBookingReminder
php artisan make:notification BookingConfirmed
php artisan make:test BookingFlowTest --pest
composer run dev
```
