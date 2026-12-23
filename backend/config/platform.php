<?php

return [
    'name' => env('APP_NAME', 'Universal Travel Platform'),

    // Public URL of the central SPA (used for links in e-mails sent outside an agency context).
    'frontend_url' => rtrim((string) env('FRONTEND_URL', 'http://localhost:5173'), '/'),

    // The built website's index.html when Laravel serves the pages (shared hosting,
    // docs/cpanel-deployment.md). Kept outside public/ so Apache never serves it directly.
    // Currency of the platform's own figures (subscription plans) and the starting currency
    // offered to new agencies, until the super admin picks another in Platform settings.
    'default_currency' => strtoupper((string) env('PLATFORM_DEFAULT_CURRENCY', 'NGN')),

    // Optional fixed password for demo accounts created by db:seed (development only). Empty: random.
    'seed_password' => env('SEED_PASSWORD'),

    // Browser tests only (frontend/e2e, database/seeders/EndToEndSeeder.php): generated
    // for each test run by playwright.config.ts. Unset everywhere else.
    'e2e' => [
        'owner_email' => env('E2E_OWNER_EMAIL'),
        'owner_password' => env('E2E_OWNER_PASSWORD'),
        'paystack_secret' => env('E2E_PAYSTACK_SECRET'),
    ],

    'spa_index' => env('SPA_INDEX_PATH', resource_path('spa/index.html')),

    // Public base URL of the API, used for webhook URLs given to payment gateways.
    'api_url' => rtrim((string) (env('API_URL') ?: env('APP_URL', 'http://localhost:8000')), '/'),

    // One-time token required by the web installer (POST /api/v1/setup).
    // Leave empty to disable the web installer entirely and use `php artisan platform:install`.
    'setup_token' => env('SETUP_TOKEN'),

    'media_disk' => env('MEDIA_DISK', 'public'),

    'uploads' => [
        'image_max_kb' => (int) env('UPLOAD_IMAGE_MAX_KB', 4096),
        'image_mimes' => ['jpg', 'jpeg', 'png', 'webp', 'svg', 'ico'],
        // Private customer documents (visa applications). Never a public disk.
        'document_disk' => env('UPLOAD_DOCUMENT_DISK', 'local'),
        'document_max_kb' => (int) env('UPLOAD_DOCUMENT_MAX_KB', 5120),
    ],

    'password_reset_expire_minutes' => 60,

    // System status (GET /api/v1/health/details, platform console, php artisan system:status).
    'monitoring' => [
        // Bearer token for /api/v1/health/details (at least 32 characters). Empty: endpoint disabled.
        'token' => env('MONITORING_TOKEN'),
        // Oldest queued job older than this: the queue worker is reported as down or overloaded.
        'queue_max_wait_minutes' => max(1, (int) env('MONITOR_QUEUE_MAX_WAIT_MINUTES', 10)),
        // No scheduler heartbeat for longer than this: the scheduler is reported as stopped.
        'scheduler_max_silence_minutes' => max(2, (int) env('MONITOR_SCHEDULER_MAX_SILENCE_MINUTES', 5)),
        // Local upload disks with less free space than this (percent) are reported.
        'min_free_disk_percent' => (float) env('MONITOR_MIN_FREE_DISK_PERCENT', 10),
    ],

    // Requests per minute per signed-in user (or per IP for guests) across the API.
    // Sign-in, forms, uploads and payments have their own, stricter limits.
    'api_rate_limit_per_minute' => max(1, (int) env('API_RATE_LIMIT_PER_MINUTE', 180)),
];
