<?php

return [

    'pagination' => [
        'default_per_page' => 20,
        'max_per_page' => 100,
    ],

    'idempotency' => [
        // How long a stored response can be replayed for the same Idempotency-Key.
        'ttl_hours' => (int) env('IDEMPOTENCY_TTL_HOURS', 24),
    ],

    'auth' => [
        // Wrong passwords before the account is temporarily locked, and for how long.
        'max_login_attempts' => 5,
        'lock_minutes' => (int) env('AUTH_LOCK_MINUTES', 15),

        // Request rate limits on /auth/* (per IP, and per IP+phone).
        'ip_rate_per_minute' => (int) env('AUTH_IP_RATE_PER_MINUTE', 30),
        'phone_rate_per_minute' => (int) env('AUTH_PHONE_RATE_PER_MINUTE', 10),

        // Bearer token lifetime in days; null = until logout / password change / account disable.
        'token_ttl_days' => env('AUTH_TOKEN_TTL_DAYS'),
    ],

    'activation' => [
        'length' => 8,
        'ttl_days' => 7,
        'max_attempts' => 5,
        'lock_minutes' => 15,
    ],

    'gym' => [
        // The gym's own clock: "today" for attendance, subscriptions and appointments.
        // Timestamps in responses stay ISO 8601 UTC.
        'timezone' => env('GYM_TIMEZONE', 'Asia/Damascus'),

        // Currency of plans, subscriptions and payments.
        'currency' => env('GYM_CURRENCY', 'SYP'),
    ],

    'notifications' => [
        // Language of notification titles and bodies (they are saved once, for every device).
        'locale' => env('NOTIFICATIONS_LOCALE', 'ar'),
    ],

    'shop' => [
        // A variant is "low stock" when qty_sellable is at or below this.
        'low_stock_threshold' => (int) env('SHOP_LOW_STOCK_THRESHOLD', 3),
    ],

];
