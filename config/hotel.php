<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Default hotel settings
    |--------------------------------------------------------------------------
    |
    | These values are used as fallbacks when a hotel has not overridden them
    | in its own settings. Hotel-scoped values always take precedence.
    |
    */

    'currency' => env('APP_CURRENCY', 'NGN'),

    'locale' => env('APP_LOCALE', 'en'),

    'timezone' => env('APP_TIMEZONE', 'Africa/Lagos'),

    'tax_percent' => 0,

    'service_charge_percent' => 0,

    'check_in_time' => '14:00',

    'check_out_time' => '12:00',

    'min_topup_amount' => 1000,

    'max_topup_amount' => 1000000,

    'max_wallet_balance' => 5000000,

    'daily_spend_limit' => 1000000,

    'wallet' => [
        'enabled' => true,
        'per_transaction_limit' => 500000,
        'requires_pin' => false,
        'pin_attempts' => 3,
        'pin_lock_minutes' => 15,
        'refund_to_wallet_default' => true,
        'bonus_rules' => [],
    ],

    'payments' => [
        // Pending payments are re-verified this many minutes after creation.
        'stale_verification_minutes' => 30,
    ],

    /*
    |--------------------------------------------------------------------------
    | Bookings
    |--------------------------------------------------------------------------
    */

    'booking' => [
        // Unpaid pending bookings are released after this many hours.
        'pending_expiry_hours' => 24,
        // Reminder email sent this many hours before check-in.
        'reminder_hours_before' => 24,
        // Percentage of the total required as a deposit when paying online.
        'deposit_percent' => 30,
        // Bookings that are still blocking rooms even though unpaid.
        'blocking_statuses' => ['pending', 'confirmed', 'checked_in'],
    ],

    /*
    |--------------------------------------------------------------------------
    | Public hotel routing
    |--------------------------------------------------------------------------
    |
    | Public hotel pages are path-based by default (/h/{slug}). Switch to
    | 'subdomain' once wildcard DNS and certificates are configured.
    |
    */

    'public_routing' => env('HOTEL_PUBLIC_ROUTING', 'path'),

    'public_path_prefix' => 'h',

    /*
    |--------------------------------------------------------------------------
    | Reserved hotel slugs
    |--------------------------------------------------------------------------
    */

    'reserved_slugs' => [
        'admin', 'api', 'login', 'register', 'logout', 'settings', 'dashboard',
        'hotel', 'hotels', 'rooms', 'bookings', 'menu', 'orders', 'payments',
        'webhooks', 'up', 'health', 'www', 'mail', 'cdn', 'assets', 'storage',
    ],

];
