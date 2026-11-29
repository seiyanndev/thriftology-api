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

    'supabase' => [
        // e.g. https://abcdefghijklmnop.supabase.co
        'url' => env('SUPABASE_URL'),
        'audience' => env('SUPABASE_JWT_AUDIENCE', 'authenticated'),
        'jwks_cache_seconds' => (int) env('SUPABASE_JWKS_CACHE_SECONDS', 600),
        // Server-only key for Storage. Never expose it to a browser or commit it.
        'secret_key' => env('SUPABASE_SECRET_KEY'),
        'storage_bucket' => env('SUPABASE_STORAGE_BUCKET', 'item-photos'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

];
