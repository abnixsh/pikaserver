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

    'mailgun' => [
        'domain' => env('MAILGUN_DOMAIN'),
        'secret' => env('MAILGUN_SECRET'),
        'endpoint' => env('MAILGUN_ENDPOINT', 'api.mailgun.net'),
        'scheme' => 'https',
    ],

    'postmark' => [
        'token' => env('POSTMARK_TOKEN'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'stark' => [
        'require_email_verification' => (bool) env('AUTH_REQUIRE_EMAIL_VERIFICATION', true),
        'default_max_resets' => (int) env('STARK_DEFAULT_MAX_RESETS', 3),
        'reset_token_ttl_hours' => (int) env('STARK_RESET_TOKEN_TTL_HOURS', 24),
        'challenge_ttl_seconds' => (int) env('STARK_CHALLENGE_TTL_SECONDS', 180),
        'offline_grace_hours' => (int) env('STARK_OFFLINE_GRACE_HOURS', 24),
        'admin_contact' => env('TELEGRAM_ADMIN_USERNAME', '@ImSergioMoreio'),
    ],

    'telegram' => [
        'bot_token' => env('TELEGRAM_BOT_TOKEN'),
        'webhook_secret' => env('TELEGRAM_WEBHOOK_SECRET'),
        'admin_ids' => env('TELEGRAM_ADMIN_IDS', ''),
        'admin_chat_id' => env('TELEGRAM_ADMIN_CHAT_ID'),
        'admin_username' => env('TELEGRAM_ADMIN_USERNAME', '@ImSergioMoreio'),
    ],

];
