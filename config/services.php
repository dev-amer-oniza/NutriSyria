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
    /* The Python the matching tools run with (SourceMatchingTools). Read here, never with env()
       in the code: after `php artisan config:cache` env() outside config returns null. */
    'python' => [
        'bin' => env('PYTHON_BIN', 'python'),
    ],

    /* USDA FoodData Central: the admin's live search (ImportReview\Pages\UsdaSearch). A free key
       from api.data.gov, in .env only. */
    'fdc' => [
        'key' => env('FDC_API_KEY'),
        'url' => env('FDC_API_URL', 'https://api.nal.usda.gov/fdc/v1'),
    ],

    /* Pushes to the admin's phone (App\Services\Notifications\Ntfy): a long random topic, and a
       token for a protected server. In .env only; no topic, no push. */
    'ntfy' => [
        'url' => env('NTFY_URL', 'https://ntfy.sh'),
        'topic' => env('NTFY_TOPIC'),
        'token' => env('NTFY_TOKEN'),
    ],

    /* "Continue with Google" on the public site (Laravel Socialite). Values live in .env only. */
    'google' => [
        'client_id' => env('GOOGLE_CLIENT_ID'),
        'client_secret' => env('GOOGLE_CLIENT_SECRET'),
        'redirect' => env('GOOGLE_REDIRECT_URI', '/auth/google/callback'),
    ],

];
