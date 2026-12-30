<?php

$messagingEnabled = filter_var(env('FIREBASE_MESSAGING_ENABLED', false), FILTER_VALIDATE_BOOL);
$pushEnabled      = filter_var(env('PUSH_NOTIFICATION_ENABLED', false), FILTER_VALIDATE_BOOL);
$fcmEnabled       = $messagingEnabled && $pushEnabled;

$webApiKey        = trim((string) env('FIREBASE_WEB_API_KEY', ''));
$webSenderId      = trim((string) env('FIREBASE_WEB_MESSAGING_SENDER_ID', ''));
$webAppId         = trim((string) env('FIREBASE_WEB_APP_ID', ''));
$webVapidKey      = trim((string) env('FIREBASE_WEB_VAPID_KEY', ''));
$projectId        = trim((string) env('FIREBASE_PROJECT_ID', ''));

return [
    /*
    |--------------------------------------------------------------------------
    | Firebase Cloud Messaging (HTTP v1) Configuration
    |--------------------------------------------------------------------------
    */
    'project_id'        => $projectId,
    'credentials'       => env('FIREBASE_CREDENTIALS', ''),
    'messaging_enabled' => $messagingEnabled,
    'enabled'           => $fcmEnabled,
    'topic'             => trim((string) env('FIREBASE_DEFAULT_TOPIC', 'all_users')),
    'channel_id'        => trim((string) env('FIREBASE_ANDROID_CHANNEL_ID', 'mubk_alerts')),
    'timeout'           => max(5, (int) env('FIREBASE_TIMEOUT', 15)),
    'connect_timeout'   => max(2, (int) env('FIREBASE_CONNECT_TIMEOUT', 5)),

    /*
    |--------------------------------------------------------------------------
    | Firebase Web Push Configuration (Admin Panel Browser Notifications)
    |--------------------------------------------------------------------------
    */
    'web' => [
        'enabled'             => $fcmEnabled
            && $projectId !== ''
            && $webApiKey !== ''
            && $webSenderId !== ''
            && $webAppId !== ''
            && $webVapidKey !== '',
        'api_key'             => $webApiKey,
        'auth_domain'         => trim((string) env('FIREBASE_WEB_AUTH_DOMAIN', '')),
        'project_id'          => $projectId,
        'storage_bucket'      => trim((string) env('FIREBASE_WEB_STORAGE_BUCKET', '')),
        'messaging_sender_id' => $webSenderId,
        'app_id'              => $webAppId,
        'vapid_key'           => $webVapidKey,
        'icon_path'           => trim((string) env('FIREBASE_WEB_ICON_PATH', 'images/logo.png')),
    ],
];