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

    'turnstile' => [
        'site_key' => env('TURNSTILE_SITE_KEY'),
        'secret_key' => env('TURNSTILE_SECRET'),
        'hostnames' => array_values(array_filter(array_map(
            'trim',
            explode(',', (string) env('TURNSTILE_HOSTNAMES', 'localhost,127.0.0.1'))
        ))),
    ],

    'midtrans' => [
        'server_key' => env('MIDTRANS_SERVER_KEY'),
        'client_key' => env('MIDTRANS_CLIENT_KEY'),
        'is_production' => env('MIDTRANS_IS_PRODUCTION', false),
    ],

    'klikresi' => [
        'key' => env('KLIKRESI_KEY'),
        'origin_id' => env('KLIKRESI_ORIGIN'),
        // 'courier' => env('KLIKRESI_COURIER', 'jnt'),
        'courier' => env('KLIKRESI_COURIER', 'jnt'),
        'base_url' => env('KLIKRESI_BASE_URL', 'https://klikresi.com'),
        'rate_url' => env('KLIKRESI_RATE_URL', '/api/rates'),
        'tracking_url' => env('KLIKRESI_TRACKING_URL', '/api/trackings'),
        'tracking_fake' => env('TRACKING_FAKE', false),
    ],

    'wilayah' => [
        'base_url' => env('WILAYAH_BASE_URL', 'https://wilayah.id/api'),
    ],

    'whatsapp' => [
        'number' => env('WA_NUMBER'),
    ],

];
