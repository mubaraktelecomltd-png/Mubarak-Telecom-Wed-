<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Mailgun
    |--------------------------------------------------------------------------
    */
    'mailgun' => [
        'domain' => env('MAILGUN_DOMAIN'),
        'secret' => env('MAILGUN_SECRET'),
        'endpoint' => env('MAILGUN_ENDPOINT', 'api.mailgun.net'),
        'scheme' => 'https',
    ],

    /*
    |--------------------------------------------------------------------------
    | Postmark
    |--------------------------------------------------------------------------
    */
    'postmark' => [
        'token' => env('POSTMARK_TOKEN'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Amazon SES
    |--------------------------------------------------------------------------
    */
    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    /*
    |--------------------------------------------------------------------------
    | AWS
    |--------------------------------------------------------------------------
    */
    'aws' => [
        'access_key_id' => env('AWS_ACCESS_KEY_ID'),
        'secret_access_key' => env('AWS_SECRET_ACCESS_KEY'),
        'default_region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
        'bucket' => env('AWS_BUCKET'),
        'use_path_style_endpoint' => env('AWS_USE_PATH_STYLE_ENDPOINT', false),
    ],

    /*
    |--------------------------------------------------------------------------
    | Slack
    |--------------------------------------------------------------------------
    */
    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Firebase Cloud Messaging
    |--------------------------------------------------------------------------
    */
    'firebase' => [
        'project_id' => env('FIREBASE_PROJECT_ID', 'mubarak-digital'),

        'credentials' => env(
            'FIREBASE_CREDENTIALS',
            storage_path('app/firebase/mubarak-digital-firebase-adminsdk-fbsvc-5d85971b8f.json')
        ),

        'web_api_key' => env('FIREBASE_WEB_API_KEY'),
        'web_auth_domain' => env('FIREBASE_WEB_AUTH_DOMAIN'),
        'web_project_id' => env('FIREBASE_WEB_PROJECT_ID'),
        'web_storage_bucket' => env('FIREBASE_WEB_STORAGE_BUCKET'),
        'web_messaging_sender_id' => env('FIREBASE_WEB_MESSAGING_SENDER_ID'),
        'web_app_id' => env('FIREBASE_WEB_APP_ID'),
        'web_vapid_key' => env('FIREBASE_WEB_VAPID_KEY'),

        'messaging_enabled' => filter_var(env('FIREBASE_MESSAGING_ENABLED', false), FILTER_VALIDATE_BOOL),
        'enabled' => filter_var(env('FIREBASE_MESSAGING_ENABLED', false), FILTER_VALIDATE_BOOL)
                     && filter_var(env('PUSH_NOTIFICATION_ENABLED', false), FILTER_VALIDATE_BOOL),
    ],

    /*
    |--------------------------------------------------------------------------
    | Telegram Notification
    |--------------------------------------------------------------------------
    */
    'telegram' => [
        'bot_token' => env('TELEGRAM_BOT_TOKEN'),
        'chat_id' => env('TELEGRAM_CHAT_ID'),
        'enabled' => env('TELEGRAM_NOTIFICATION_ENABLED', false),
    ],

];
