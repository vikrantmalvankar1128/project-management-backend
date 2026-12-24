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

    'node' => [
        'url' => env('NODE_SERVICE_URL'),
        'secret' => env('NODE_SERVICE_SECRET'),
    ],

    'http_retry' => [
        'attempts' => (int) env('HTTP_RETRY_ATTEMPTS', 3),
        'base_delay_ms' => (int) env('HTTP_RETRY_BASE_DELAY_MS', 200),
        'max_delay_ms' => (int) env('HTTP_RETRY_MAX_DELAY_MS', 4000),
        'sleep' => env('HTTP_RETRY_SLEEP', true),
    ],

];
