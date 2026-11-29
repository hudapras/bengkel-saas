<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Konfigurasi Inti Bengkel Management System (BMS SaaS)
    |--------------------------------------------------------------------------
    */

    'name' => env('APP_NAME', 'Bengkel Management System'),
    'currency' => env('BMS_CURRENCY', 'IDR'),
    'default_timezone' => env('BMS_TIMEZONE', 'Asia/Jakarta'),
    'default_tax_percentage' => (float) env('BMS_DEFAULT_TAX_PERCENTAGE', 11.00),

    /*
    |--------------------------------------------------------------------------
    | Kebijakan Langganan & Masa Trial Default (OQ-02)
    |--------------------------------------------------------------------------
    */

    'subscription' => [
        'default_trial_days' => (int) env('BMS_DEFAULT_TRIAL_DAYS', 14),
        'grace_period_days' => (int) env('BMS_GRACE_PERIOD_DAYS', 7),
        'allow_readonly_when_expired' => (bool) env('BMS_ALLOW_READONLY_WHEN_EXPIRED', true),
    ],

    /*
    |--------------------------------------------------------------------------
    | Undangan Pengguna & Keamanan
    |--------------------------------------------------------------------------
    */

    'invitation_expiry_hours' => (int) env('BMS_INVITATION_EXPIRY_HOURS', 72),
    'private_disk' => env('BMS_PRIVATE_DISK', 'local'),

    /*
    |--------------------------------------------------------------------------
    | Integrasi Aplikasi Manajemen Kendaraan (Section I & OQ-08)
    |--------------------------------------------------------------------------
    | Driver: 'mock' (default fase fondasi/pengujian) atau 'http' (API eksternal).
    */

    'vehicle_integration' => [
        'driver' => env('BMS_VEHICLE_INTEGRATION_DRIVER', 'mock'),
        'base_url' => env('VEHICLE_APP_BASE_URL', ''),
        'timeout_seconds' => (int) env('VEHICLE_APP_TIMEOUT', 10),
        'max_retry_attempts' => (int) env('VEHICLE_APP_MAX_RETRIES', 3),
        'oauth' => [
            'issuer_url' => env('VEHICLE_APP_OAUTH_ISSUER', ''),
            'token_url' => env('VEHICLE_APP_OAUTH_TOKEN_URL', ''),
            'client_id' => env('VEHICLE_APP_OAUTH_CLIENT_ID', ''),
            'client_secret' => env('VEHICLE_APP_OAUTH_CLIENT_SECRET', ''),
            'scopes' => env('VEHICLE_APP_OAUTH_SCOPES', 'vehicles:read vehicles:write odometer:write'),
        ],
    ],
];
