<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Resend, Postmark, AWS, and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    // Payment gateway API hosts. Credentials are NOT configured here: each agency
    // stores its own keys (encrypted) in payment_gateways.
    'paystack' => ['base_url' => env('PAYSTACK_BASE_URL', 'https://api.paystack.co')],
    'flutterwave' => ['base_url' => env('FLUTTERWAVE_BASE_URL', 'https://api.flutterwave.com')],
    'stripe' => ['base_url' => env('STRIPE_BASE_URL', 'https://api.stripe.com')],
    'duffel' => ['base_url' => env('DUFFEL_BASE_URL', 'https://api.duffel.com')],

    'postmark' => [
        'key' => env('POSTMARK_API_KEY'),
    ],

    'resend' => [
        'key' => env('RESEND_API_KEY'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

];
