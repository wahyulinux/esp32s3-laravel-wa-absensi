<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Mailgun, Postmark, AWS and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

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

    'wa' => [
        'driver' => env('WA_DRIVER', 'evolution'),
        'evolution' => [
            'url' => env('EVOLUTION_API_URL', 'http://evolution-api:8080'),
            'api_key' => env('EVOLUTION_API_KEY'),
            'instance' => env('EVOLUTION_INSTANCE', 'absensi'),
        ],
        'legacy' => [
            'url' => env('WA_GATEWAY_URL', 'http://wa-gateway:3001'),
            'public_url' => env('WA_GATEWAY_PUBLIC_URL', 'http://localhost:3001'),
        ],
    ],

    'absensi_photo' => [
        'max_bytes' => (int) env('ABSENSI_MAX_PHOTO_BYTES', 5242880),
    ],

    'wa_queue' => [
        'min_delay_ms' => (int) env('WA_MIN_DELAY_MS', 3000),
        'max_delay_ms' => (int) env('WA_MAX_DELAY_MS', 8000),
    ],

];
