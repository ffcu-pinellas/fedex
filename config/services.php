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

    /*
    | Telegram ops bot. Settings rows (Admin > Settings) take precedence; these
    | env values are deployment fallbacks. Leave empty to keep the bot inert —
    | the webhook fails closed while telegram_webhook_secret is empty.
    */
    'telegram' => [
        // Optional CA bundle for environments whose PHP build has no system CA store.
        'ca_bundle' => env('TELEGRAM_CA_BUNDLE'),
        'bot_token' => env('TELEGRAM_BOT_TOKEN'),
        'chat_id' => env('TELEGRAM_CHAT_ID'),
        'webhook_secret' => env('TELEGRAM_WEBHOOK_SECRET'),
        'api_base' => env('TELEGRAM_API_BASE', 'https://api.telegram.org'),
    ],

    /*
    | HTTPS GeoIP provider used by the activity-notification envelope.
    | No API key required; response: {success, city, region, country}.
    */
    'geoip' => [
        'url' => env('GEOIP_URL', 'https://ipwho.is/'),
    ],

];
