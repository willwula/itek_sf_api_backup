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
        'token' => env('POSTMARK_TOKEN'),
    ],

    'resend' => [
        'key' => env('RESEND_KEY'),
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

    /*
    |--------------------------------------------------------------------------
    | Smart Fire Safety System Configuration
    |--------------------------------------------------------------------------
    */

    'relay' => [
        'base_url' => env('RELAY_BASE_URL', 'http://localhost:3001'),
        'api_token' => env('RELAY_API_TOKEN'),
        'timeout' => env('RELAY_TIMEOUT', 10)
    ],
    
    'alert_thresholds' => [
        'warning' => env('TEMP_WARNING_THRESHOLD', 160.0),
        'critical' => env('TEMP_CRITICAL_THRESHOLD', 240.0)
    ],

    'fire_suppression' => [
        'auto_trigger' => env('FIRE_SUPPRESSION_AUTO_TRIGGER', true),
        'max_concurrent_actions' => env('FIRE_SUPPRESSION_MAX_CONCURRENT', 5),
        'cooldown_seconds' => env('FIRE_SUPPRESSION_COOLDOWN', 30)
    ],

    'pusher' => [
        'app_id' => env('PUSHER_APP_ID'),
        'key' => env('PUSHER_APP_KEY'),
        'secret' => env('PUSHER_APP_SECRET'),
        'cluster' => env('PUSHER_APP_CLUSTER', 'mt1'),
        'scheme' => env('PUSHER_SCHEME', 'https'),
        'host' => env('PUSHER_HOST'),
        'port' => env('PUSHER_PORT', 443),
        'useTLS' => env('PUSHER_SCHEME', 'https') === 'https',
    ],

];
