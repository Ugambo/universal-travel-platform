<?php

return [
    'name' => env('APP_NAME', 'Universal Travel Platform'),

    // Public URL of the central SPA (used for links in e-mails sent outside an agency context).
    'frontend_url' => rtrim((string) env('FRONTEND_URL', 'http://localhost:5173'), '/'),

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

    // Requests per minute per signed-in user (or per IP for guests) across the API.
    // Sign-in, forms, uploads and payments have their own, stricter limits.
    'api_rate_limit_per_minute' => max(1, (int) env('API_RATE_LIMIT_PER_MINUTE', 180)),
];
