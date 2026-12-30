<?php

namespace App\Http\Controllers\User;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

class SendMoneyController extends Controller
{
    /**
     * Resolve site name and logo from database settings if available.
     */
    private function resolveBranding(): array
    {
        $siteName = null;
        $logoUrl = null;

        foreach (['general_settings', 'site_settings', 'settings', 'app_settings'] as $table) {
            if (!Schema::hasTable($table)) {
                continue;
            }
            $row = DB::table($table)->orderBy('id', 'asc')->first();
            if (!$row) {
                continue;
            }

            foreach (['site_name', 'app_name', 'brand_name', 'company_name', 'title', 'name'] as $col) {
                if (isset($row->{$col}) && trim((string) $row->{$col}) !== '') {
                    $siteName = trim((string) $row->{$col});
                    break;
                }
            }

            foreach (['site_logo', 'logo', 'app_logo', 'brand_logo', 'header_logo', 'favicon'] as $logoCol) {
                if (isset($row->{$logoCol}) && trim((string) $row->{$logoCol}) !== '') {
                    $rawLogo = trim((string) $row->{$logoCol});
                    if (preg_match('#^https?://#i', $rawLogo)) {
                        $logoUrl = $rawLogo;
                    } else {
                        $cleanPath = ltrim(preg_replace('#^(public/|storage/)#', '', $rawLogo), '/');
                        if (file_exists(public_path($cleanPath))) {
                            $logoUrl = asset($cleanPath);
                        } elseif (file_exists(public_path('storage/' . $cleanPath))) {
                            $logoUrl = asset('storage/' . $cleanPath);
                        } else {
                            $logoUrl = asset($cleanPath);
                        }
                    }
                    break;
                }
            }

            if ($siteName || $logoUrl) {
                break;
            }
        }

        if (!$siteName) {
            $envName = (string) config('app.name', '');
            $siteName = ($envName !== '' && strtoupper($envName) !== 'TELECOM SERVER PRO')
                ? $envName
                : 'TELECOM MY';
        }

        if (!$logoUrl) {
            foreach (['images/logo.png', 'images/logo.jpg', 'assets/images/logo.png', 'uploads/logo.png', 'logo.png'] as $file) {
                if (file_exists(public_path($file))) {
                    $logoUrl = asset($file);
                    break;
                }
            }
        }

        return [
            'siteName' => $siteName,
            'logoUrl'  => $logoUrl,
        ];
    }

    /**
     * Resolve service charge rate (per 1000 BDT) based on sender reseller level.
     */
    private function resolveChargeRatePerThousand(object $sender): float
    {
        if (Schema::hasTable('reseller_levels') && !empty($sender->reseller_level_id)) {
            $level = DB::table('reseller_levels')->where('id', $sender->reseller_level_id)->first();
            if ($level) {
                foreach (['transfer_charge_per_1000', 'send_money_charge', 'service_charge', 'charge_rate'] as $col) {
                    if (isset($level->{$col}) && is_numeric($level->{$col})) {
                        return max(0.0, (float) $level->{$col});
                    }
                }
            }
        }

        return 0.0;
    }

    /**
     * Verify user PIN (supports bcrypt/argon2 hashed or legacy plain PIN).
     */
    private function verifyPin(object $user, string $plainPin): bool
    {
        $storedPin = (string) ($user->pin ?? '');
        if ($storedPin === '' || $plainPin === '') {
            return false;
        }

        $info = password_get_info($storedPin);
        if (!empty($info['algo'])) {
            return Hash::check($plainPin, $storedPin);
        }

        return hash_equals($storedPin, $plainPin);
    }

    /**
     * Check whether recipient is a registered & active account.
     */
    private function isRecipientRegisteredAndActive(object $recipient): bool
    {
        if (isset($recipient->status)) {
            $st = strtolower(trim((string) $recipient->status));
            if (in_array($st, ['inactive', 'suspended', 'banned', 'blocked', 'pending'], true)) {
                return false;
            }
        }

        if (isset($recipient->is_active) && !$recipient->is_active) {
            return false;
        }

        if (isset($recipient->is_banned) && $recipient->is_banned) {
            return false;
        }

        return true;
    }

    /**
     * Find registered recipient by username or phone number variants (8801..., 01..., +8801...).
     */
    private function findRecipientByIdentifier(string $rawIdentifier): ?User
    {
        $clean = ltrim(trim($rawIdentifier), '@');
        if ($clean === '') {
            return null;
        }

        $byUsername = User::whereRaw('LOWER(username) = ?', [mb_strtolower($clean)])->first();
        if ($byUsername) {
            return $byUsername;
        }

        if (!Schema::hasColumn('users', 'phone')) {
            return null;
        }

        $digitsOnly = preg_replace('/\D+/', '', $clean);
        if ($digitsOnly === '') {
            return null;
        }

        $candidates = [$clean, $digitsOnly];
        if (str_starts_with($digitsOnly, '880') && strlen($digitsOnly) >= 13) {
            $local = '0' . substr($digitsOnly, 3);
            $candidates[] = $local;
            $candidates[] = '+88' . $local;
        } elseif (str_starts_with($digitsOnly, '01') && strlen($digitsOnly) === 11) {
            $intl = '88' . $digitsOnly;
            $candidates[] = $intl;
            $candidates[] = '+' . $intl;
        }

        $candidates = array_values(array_unique(array_filter($candidates)));

        return User::whereIn('phone', $candidates)->first();
    }

    /**
     * Resolve wallet column name directly from a raw DB row first (bypasses Schema::hasColumn quirks),
     * falling back safely to Schema::hasColumn when no row is supplied.
     */
    private function resolveWalletColumn(string $wallet, ?object $rawUserRow = null): ?string
    {
        $candidates = $wallet === 'drive'
            ? ['drive_balance', 'drive', 'drive_wallet']
            : ['balance', 'main_balance', 'wallet_balance'];

        if ($rawUserRow !== null) {
            foreach ($candidates as $col) {
                if (property_exists($rawUserRow, $col)) {
                    return $col;
                }
            }
        }

        foreach ($candidates as $col) {
            try {
                if (Schema::hasColumn('users', $col)) {
                    return $col;
                }
            } catch (\Throwable $e) {
                // continue fallback
            }
        }

        return null;
    }

    /**
     * Safe URL-safe base64 encoding for JWT.
     */
    private function base64UrlEncode(string $data): string
    {
        return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
    }

    /**
     * Resolve boolean feature flag safely from config or env.
     */
    private function isFeatureEnabled(string $configKey, string $envKey, bool $default = true): bool
    {
        $val = config($configKey);
        if ($val === null) {
            $val = env($envKey, $default);
        }

        return filter_var($val, FILTER_VALIDATE_BOOLEAN);
    }

    /**
     * Load Firebase Admin SDK service account JSON credentials.
     * Supports absolute path in FIREBASE_CREDENTIALS, relative path under base_path(),
     * exact project filename, and sibling cPanel storage/app/firebase fallback.
     */
    private function loadFirebaseCredentials(): ?array
    {
        $candidates = [];

        $envPath = trim((string) (config('services.firebase.credentials') ?? env('FIREBASE_CREDENTIALS', '')), " \t\n\r\0\x0B\"'");
        if ($envPath !== '') {
            $candidates[] = $envPath;
            if (!str_starts_with($envPath, '/')) {
                $candidates[] = base_path($envPath);
            }
        }

        $candidates[] = storage_path('app/firebase/mubarak-digital-firebase-adminsdk-fbsvc-5d85971b8f.json');
        $candidates[] = storage_path('app/firebase/service-account.json');
        $candidates[] = storage_path('app/firebase/firebase_credentials.json');

        $firebaseDir = storage_path('app/firebase');
        if (@is_dir($firebaseDir)) {
            $globFiles = @glob($firebaseDir . '/*.json');
            if (is_array($globFiles)) {
                $candidates = array_merge($candidates, $globFiles);
            }
        }

        $siblingDir = dirname(base_path()) . '/mubkbd.top/storage/app/firebase';
        if (@is_dir($siblingDir)) {
            $siblingExact = $siblingDir . '/mubarak-digital-firebase-adminsdk-fbsvc-5d85971b8f.json';
            $candidates[] = $siblingExact;
            $siblingGlob = @glob($siblingDir . '/*.json');
            if (is_array($siblingGlob)) {
                $candidates = array_merge($candidates, $siblingGlob);
            }
        }

        $candidates = array_values(array_unique(array_filter($candidates)));

        foreach ($candidates as $path) {
            if (!@is_file($path) || !@is_readable($path)) {
                continue;
            }

            $raw = @file_get_contents($path);
            if ($raw === false || trim($raw) === '') {
                continue;
            }

            $decoded = json_decode($raw, true);
            if (
                is_array($decoded)
                && !empty($decoded['client_email'])
                && !empty($decoded['private_key'])
                && !empty($decoded['project_id'])
            ) {
                return $decoded;
            }

            Log::error('FCM v1 credentials JSON invalid format', ['path' => $path]);
        }

        Log::error('FCM v1 credentials JSON missing or unreadable', ['checked' => $candidates]);
        return null;
    }

    /**
     * Mint & cache OAuth2 access token for FCM HTTP v1 using pure PHP OpenSSL RS256 JWT.
     */
    private function getFirebaseAccessToken(array $credentials): ?array
    {
        $clientEmail = (string) $credentials['client_email'];
        $privateKey = (string) $credentials['private_key'];
        $tokenUri = (string) ($credentials['token_uri'] ?? 'https://oauth2.googleapis.com/token');
        $projectId = (string) ($credentials['project_id'] ?? '');

        $cacheKey = 'fcm_v1_oauth_token_' . sha1($clientEmail . '|' . $projectId);

        $cachedToken = Cache::get($cacheKey);
        if (is_string($cachedToken) && $cachedToken !== '') {
            return [
                'token'     => $cachedToken,
                'cache_key' => $cacheKey,
            ];
        }

        $now = time();
        $header = $this->base64UrlEncode(json_encode([
            'alg' => 'RS256',
            'typ' => 'JWT',
        ]));

        $claim = $this->base64UrlEncode(json_encode([
            'iss'   => $clientEmail,
            'scope' => 'https://www.googleapis.com/auth/firebase.messaging',
            'aud'   => $tokenUri,
            'iat'   => $now,
            'exp'   => $now + 3600,
        ]));

        $unsignedJwt = $header . '.' . $claim;
        $signature = '';

        $signed = @openssl_sign($unsignedJwt, $signature, $privateKey, OPENSSL_ALGO_SHA256);
        if (!$signed) {
            Log::error('FCM v1 JWT signing failed', ['openssl_error' => openssl_error_string()]);
            return null;
        }

        $jwt = $unsignedJwt . '.' . $this->base64UrlEncode($signature);

        $response = Http::asForm()
            ->timeout(10)
            ->post($tokenUri, [
                'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
                'assertion'  => $jwt,
            ]);

        if (!$response->successful()) {
            Log::error('FCM v1 OAuth token exchange failed', [
                'status' => $response->status(),
                'body'   => $response->body(),
            ]);
            return null;
        }

        $accessToken = (string) $response->json('access_token', '');
        if ($accessToken === '') {
            Log::error('FCM v1 OAuth token response missing access_token', [
                'body' => $response->body(),
            ]);
            return null;
        }

        Cache::put($cacheKey, $accessToken, now()->addMinutes(50));

        return [
            'token'     => $accessToken,
            'cache_key' => $cacheKey,
        ];
    }

    /**
     * Collect only active FCM / push device tokens belonging to a user.
     */
    private function collectActiveUserTokens(object $targetUser): array
    {
        $tokens = [];

        foreach (['fcm_token', 'device_token', 'push_token', 'onesignal_player_id'] as $tokCol) {
            if (isset($targetUser->{$tokCol}) && trim((string) $targetUser->{$tokCol}) !== '') {
                $tokens[] = trim((string) $targetUser->{$tokCol});
            }
        }

        foreach (['fcm_tokens', 'device_tokens', 'user_devices'] as $devTable) {
            if (!Schema::hasTable($devTable) || !Schema::hasColumn($devTable, 'user_id')) {
                continue;
            }

            $colName = Schema::hasColumn($devTable, 'token')
                ? 'token'
                : (Schema::hasColumn($devTable, 'fcm_token')
                    ? 'fcm_token'
                    : (Schema::hasColumn($devTable, 'device_token') ? 'device_token' : null));

            if (!$colName) {
                continue;
            }

            $query = DB::table($devTable)->where('user_id', $targetUser->id);

            // Prevent logged-out devices from receiving private balance alerts
            if (Schema::hasColumn($devTable, 'is_active')) {
                $query->where('is_active', 1);
            }

            $extraTokens = $query
                ->pluck($colName)
                ->filter()
                ->map(fn ($t) => trim((string) $t))
                ->all();

            $tokens = array_merge($tokens, $extraTokens);
        }

        return array_values(array_unique(array_filter($tokens)));
    }

    /**
     * Mark expired or unregistered FCM token as inactive so future sends stay clean.
     */
    private function deactivateDeadToken(string $token): void
    {
        foreach (['fcm_tokens', 'device_tokens', 'user_devices'] as $devTable) {
            if (!Schema::hasTable($devTable) || !Schema::hasColumn($devTable, 'is_active')) {
                continue;
            }

            $colName = Schema::hasColumn($devTable, 'token')
                ? 'token'
                : (Schema::hasColumn($devTable, 'fcm_token')
                    ? 'fcm_token'
                    : (Schema::hasColumn($devTable, 'device_token') ? 'device_token' : null));

            if (!$colName) {
                continue;
            }

            $update = ['is_active' => 0];
            if (Schema::hasColumn($devTable, 'updated_at')) {
                $update['updated_at'] = now();
            }

            DB::table($devTable)->where($colName, $token)->update($update);
        }
    }

    /**
     * Send push notifications via Firebase Cloud Messaging HTTP v1 API.
     * Payload matches Android MubkMessagingService.kt expectations (channel: mubk_alerts).
     */
    private function sendFcmV1Push(array $tokens, string $title, string $message, array $meta, string $targetUrl): void
    {
        if (
            !$this->isFeatureEnabled('services.firebase.push_enabled', 'PUSH_NOTIFICATION_ENABLED', true)
            || !$this->isFeatureEnabled('services.firebase.messaging_enabled', 'FIREBASE_MESSAGING_ENABLED', true)
        ) {
            return;
        }

        $credentials = $this->loadFirebaseCredentials();
        if (!$credentials) {
            return;
        }

        $projectId = trim((string) (config('services.firebase.project_id') ?? env('FIREBASE_PROJECT_ID', '')));
        if ($projectId === '') {
            $projectId = (string) $credentials['project_id'];
        }

        $auth = $this->getFirebaseAccessToken($credentials);
        if (!$auth) {
            return;
        }

        $accessToken = $auth['token'];
        $cacheKey = $auth['cache_key'];
        $endpoint = "https://fcm.googleapis.com/v1/projects/{$projectId}/messages:send";

        // FCM HTTP v1 strictly requires all data map values to be strings
        $dataPayload = [
            'title'   => (string) $title,
            'body'    => (string) $message,
            'message' => (string) $message,
            'url'     => (string) $targetUrl,
            'link'    => (string) $targetUrl,
        ];

        foreach ($meta as $k => $v) {
            if ($v === null) {
                continue;
            }
            $dataPayload[(string) $k] = is_scalar($v) ? (string) $v : (string) json_encode($v, JSON_UNESCAPED_UNICODE);
        }

        foreach ($tokens as $token) {
            $payload = [
                'message' => [
                    'token'        => $token,
                    'notification' => [
                        'title' => (string) $title,
                        'body'  => (string) $message,
                    ],
                    'data'         => $dataPayload,
                    'android'      => [
                        'priority'     => 'HIGH',
                        'notification' => [
                            'channel_id' => 'mubk_alerts',
                            'sound'      => 'default',
                            'title'      => (string) $title,
                            'body'       => (string) $message,
                        ],
                    ],
                ],
            ];

            $response = Http::timeout(8)
                ->withToken($accessToken)
                ->acceptJson()
                ->post($endpoint, $payload);

            if ($response->successful()) {
                continue;
            }

            $status = $response->status();
            $body = $response->body();

            if ($status === 401) {
                Cache::forget($cacheKey);
            }

            if (
                $status === 404
                || str_contains($body, 'UNREGISTERED')
                || str_contains($body, 'NOT_FOUND')
            ) {
                $this->deactivateDeadToken($token);
            }

            Log::error('FCM v1 push failed', [
                'status'       => $status,
                'token_prefix' => substr($token, 0, 16) . '...',
                'body'         => $body,
            ]);
        }
    }

    /**
     * Store in-app notification & send FCM HTTP v1 push notification (plus optional OneSignal fallback).
     */
    private function sendPushNotificationToUser(
        object $targetUser,
        string $title,
        string $message,
        array $meta = [],
        ?string $targetUrl = null
    ): void {
        try {
            if (!$targetUrl) {
                try {
                    $targetUrl = route('user.history', ['category' => 'payment']);
                } catch (\Throwable $e) {
                    $targetUrl = url('/user/history?category=payment');
                }
            }

            $meta['url'] = $targetUrl;

            // 1. Save into database notifications table if available
            foreach (['notifications', 'user_notifications'] as $notifTable) {
                if (!Schema::hasTable($notifTable)) {
                    continue;
                }

                $row = [];
                if (Schema::hasColumn($notifTable, 'user_id')) {
                    $row['user_id'] = $targetUser->id;
                } elseif (Schema::hasColumn($notifTable, 'notifiable_id')) {
                    $row['notifiable_id'] = $targetUser->id;
                    if (Schema::hasColumn($notifTable, 'notifiable_type')) {
                        $row['notifiable_type'] = User::class;
                    }
                }

                if (Schema::hasColumn($notifTable, 'title')) {
                    $row['title'] = $title;
                }
                if (Schema::hasColumn($notifTable, 'message')) {
                    $row['message'] = $message;
                } elseif (Schema::hasColumn($notifTable, 'body')) {
                    $row['body'] = $message;
                }

                if (Schema::hasColumn($notifTable, 'type') && !empty($meta['type'])) {
                    $row['type'] = (string) $meta['type'];
                }
                if (Schema::hasColumn($notifTable, 'link')) {
                    $row['link'] = $targetUrl;
                }
                if (Schema::hasColumn($notifTable, 'url')) {
                    $row['url'] = $targetUrl;
                }
                if (Schema::hasColumn($notifTable, 'data')) {
                    $row['data'] = json_encode($meta, JSON_UNESCAPED_UNICODE);
                }
                if (Schema::hasColumn($notifTable, 'is_read')) {
                    $row['is_read'] = 0;
                }
                if (Schema::hasColumn($notifTable, 'status')) {
                    $row['status'] = 1;
                }
                if (Schema::hasColumn($notifTable, 'is_active')) {
                    $row['is_active'] = 1;
                }
                if (Schema::hasColumn($notifTable, 'created_at')) {
                    $row['created_at'] = now();
                }
                if (Schema::hasColumn($notifTable, 'updated_at')) {
                    $row['updated_at'] = now();
                }

                if (!empty($row)) {
                    DB::table($notifTable)->insert($row);
                }
                break;
            }

            // 2. Collect active device push tokens belonging to this user
            $tokens = $this->collectActiveUserTokens($targetUser);
            if (empty($tokens)) {
                Log::error('SendMoney FCM skipped: no active device tokens found for user', [
                    'user_id' => $targetUser->id,
                    'type'    => $meta['type'] ?? 'send_money',
                ]);
                return;
            }

            // 3. Dispatch via Firebase Cloud Messaging HTTP v1 API
            $this->sendFcmV1Push($tokens, $title, $message, $meta, $targetUrl);

            // 4. Optional OneSignal REST API fallback (only if configured)
            $onesignalAppId = (string) (config('services.onesignal.app_id') ?? env('ONESIGNAL_APP_ID', ''));
            $onesignalApiKey = (string) (config('services.onesignal.rest_api_key') ?? env('ONESIGNAL_REST_API_KEY', ''));
            if ($onesignalAppId !== '' && $onesignalApiKey !== '') {
                Http::timeout(6)
                    ->withHeaders([
                        'Authorization' => 'Basic ' . $onesignalApiKey,
                        'Content-Type'  => 'application/json',
                    ])
                    ->post('https://onesignal.com/api/v1/notifications', [
                        'app_id'             => $onesignalAppId,
                        'include_player_ids' => $tokens,
                        'headings'           => ['en' => $title],
                        'contents'           => ['en' => $message],
                        'data'               => $meta,
                    ]);
            }
        } catch (\Throwable $e) {
            Log::error('SendMoney push notification exception: ' . $e->getMessage(), [
                'user_id' => $targetUser->id,
            ]);
        }
    }

    public function index(Request $request)
    {
        /** @var User $authUser */
        $authUser = Auth::guard('web')->user();

        // Direct raw MySQL read (bypasses Eloquent accessors & Schema::hasColumn quirks)
        $rawRow = DB::table('users')->where('id', $authUser->id)->first();
        $user = $authUser->fresh() ?? $authUser;

        $mainCol = $this->resolveWalletColumn('main', $rawRow);
        $driveCol = $this->resolveWalletColumn('drive', $rawRow);

        $mainBalance = ($rawRow && $mainCol && property_exists($rawRow, $mainCol))
            ? round((float) ($rawRow->{$mainCol} ?? 0), 2)
            : 0.00;
        $driveBalance = ($rawRow && $driveCol && property_exists($rawRow, $driveCol))
            ? round((float) ($rawRow->{$driveCol} ?? 0), 2)
            : 0.00;

        $branding = $this->resolveBranding();
        $chargePer1000 = $this->resolveChargeRatePerThousand($rawRow ?? $user);

        return response()
            ->view('user.send-money', [
                'user'          => $user,
                'mainBalance'   => $mainBalance,
                'driveBalance'  => $driveBalance,
                'siteName'      => $branding['siteName'],
                'logoUrl'       => $branding['logoUrl'],
                'chargePer1000' => $chargePer1000,
            ])
            ->header('Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0')
            ->header('Pragma', 'no-cache')
            ->header('Expires', '0');
    }

    public function checkUsername(Request $request)
    {
        /** @var User $currentUser */
        $currentUser = Auth::guard('web')->user();
        $raw = trim((string) $request->query('username', ''));
        $clean = ltrim($raw, '@');

        if ($clean === '') {
            return response()->json([
                'valid'   => false,
                'message' => 'ইউজারনেম বা রেজিস্টার্ড নম্বর লিখুন।',
            ]);
        }

        $recipient = $this->findRecipientByIdentifier($clean);

        if (!$recipient) {
            return response()->json([
                'valid'   => false,
                'message' => 'এই ইউজার বা নম্বরটি রেজিস্ট্রেশন করা নেই!',
            ]);
        }

        if ((int) $recipient->id === (int) $currentUser->id) {
            return response()->json([
                'valid'   => false,
                'message' => 'নিজের অ্যাকাউন্টে সেন্ড মানি করা যাবে না।',
            ]);
        }

        if (!$this->isRecipientRegisteredAndActive($recipient)) {
            return response()->json([
                'valid'   => false,
                'message' => 'এই ইউজার অ্যাকাউন্টটি বর্তমানে সক্রিয় (Active) নেই!',
            ]);
        }

        $displayId = $recipient->username ?: ($recipient->phone ?: ('User #' . $recipient->id));

        return response()->json([
            'valid'    => true,
            'username' => $recipient->username ?: $recipient->phone,
            'name'     => $recipient->name ?: $displayId,
            'message'  => 'Verified Registered User: ' . $displayId . ' (Active)',
        ]);
    }

    public function store(Request $request)
    {
        /** @var User $authUser */
        $authUser = Auth::guard('web')->user();
        $rawSenderRow = DB::table('users')->where('id', $authUser->id)->first();

        if (!$rawSenderRow) {
            return back()->withInput()->with('error', 'প্রেরক অ্যাকাউন্ট পাওয়া যায়নি।');
        }

        $validated = $request->validate([
            'from_wallet'        => ['required', 'in:main,drive'],
            'to_wallet'          => ['required', 'in:main,drive'],
            'recipient_username' => ['required', 'string', 'max:100'],
            'amount'             => ['required', 'numeric', 'min:1'],
            'note'               => ['nullable', 'string', 'max:255'],
            'pin'                => ['required', 'string', 'min:4', 'max:6'],
        ], [
            'from_wallet.required'        => 'আপনার কোন ব্যালেন্স থেকে কাটবে তা সিলেক্ট করুন।',
            'to_wallet.required'          => 'প্রাপকের কোন ব্যালেন্সে জমা হবে তা সিলেক্ট করুন।',
            'recipient_username.required' => 'প্রাপকের রেজিস্টার্ড ইউজারনেম বা নম্বর দিন।',
            'amount.required'             => 'ট্রান্সফার অ্যামাউন্ট লিখুন।',
            'amount.min'                  => 'সর্বনিম্ন ৳1.00 ট্রান্সফার করা যাবে।',
            'pin.required'                => 'Security PIN দিন।',
        ]);

        if (!$this->verifyPin($rawSenderRow, (string) $validated['pin'])) {
            return back()->withInput()->with('error', 'ভুল Security PIN দিয়েছেন! লেনদেন বাতিল করা হয়েছে।');
        }

        $cleanIdentifier = ltrim(trim((string) $validated['recipient_username']), '@');
        $amount = round((float) $validated['amount'], 2);
        $fromWallet = strtolower((string) $validated['from_wallet']);
        $toWallet = strtolower((string) $validated['to_wallet']);
        $note = trim((string) ($validated['note'] ?? ''));

        $senderCol = $this->resolveWalletColumn($fromWallet, $rawSenderRow);
        $receiverCol = $this->resolveWalletColumn($toWallet, $rawSenderRow);

        if (!$senderCol) {
            return back()->withInput()->with('error', 'Sender wallet (' . strtoupper($fromWallet) . ') কলাম পাওয়া যায়নি।');
        }

        if (!$receiverCol) {
            return back()->withInput()->with('error', 'Receiver wallet (' . strtoupper($toWallet) . ') কলাম পাওয়া যায়নি।');
        }

        $resolvedTargetLabel = $cleanIdentifier;
        $trxRef = 'SM' . strtoupper(uniqid());
        $senderNotifData = null;
        $receiverNotifData = null;

        try {
            DB::transaction(function () use (
                $authUser,
                $validated,
                $cleanIdentifier,
                $amount,
                $fromWallet,
                $toWallet,
                $senderCol,
                $receiverCol,
                $note,
                $trxRef,
                &$resolvedTargetLabel,
                &$senderNotifData,
                &$receiverNotifData
            ) {
                $found = $this->findRecipientByIdentifier($cleanIdentifier);
                if (!$found) {
                    throw new \RuntimeException('প্রাপক ইউজার বা নম্বরটি রেজিস্ট্রেশন করা নেই!');
                }

                if ((int) $found->id === (int) $authUser->id) {
                    throw new \RuntimeException('নিজের অ্যাকাউন্টে সেন্ড মানি করা যাবে না।');
                }

                // Deadlock-safe ascending ID raw row locking (direct MySQL values)
                $lockIds = [(int) $authUser->id, (int) $found->id];
                sort($lockIds, SORT_NUMERIC);

                $lockedRows = DB::table('users')
                    ->whereIn('id', $lockIds)
                    ->orderBy('id', 'asc')
                    ->lockForUpdate()
                    ->get()
                    ->keyBy('id');

                $sender = $lockedRows->get((int) $authUser->id);
                $recipient = $lockedRows->get((int) $found->id);

                if (!$sender) {
                    throw new \RuntimeException('প্রেরক অ্যাকাউন্ট পাওয়া যায়নি।');
                }

                if (!$recipient) {
                    throw new \RuntimeException('প্রাপক অ্যাকাউন্ট পাওয়া যায়নি।');
                }

                if (!$this->verifyPin($sender, (string) $validated['pin'])) {
                    throw new \RuntimeException('ভুল Security PIN দিয়েছেন! লেনদেন বাতিল করা হয়েছে।');
                }

                if (!$this->isRecipientRegisteredAndActive($recipient)) {
                    throw new \RuntimeException('প্রাপক ইউজার অ্যাকাউন্টটি Active নয়!');
                }

                $chargePer1000 = $this->resolveChargeRatePerThousand($sender);
                $charge = round(($amount / 1000.0) * $chargePer1000, 2);
                $totalDebit = round($amount + $charge, 2);

                $resolvedTargetLabel = ($recipient->username ?? '') ?: (($recipient->phone ?? '') ?: ('User #' . $recipient->id));
                $senderLabel = ($sender->username ?? '') ?: (($sender->phone ?? '') ?: ('User #' . $sender->id));

                $senderCurrentBal = round((float) ($sender->{$senderCol} ?? 0), 2);
                if ($senderCurrentBal < $totalDebit) {
                    throw new \RuntimeException(
                        'পর্যাপ্ত ' . strtoupper($fromWallet) . ' ব্যালেন্স নেই! প্রয়োজন: ৳' . number_format($totalDebit, 2)
                        . ' (বর্তমান ব্যালেন্স: ৳' . number_format($senderCurrentBal, 2) . ')'
                    );
                }

                $senderAfterBal = round($senderCurrentBal - $totalDebit, 2);
                $receiverCurrentBal = round((float) ($recipient->{$receiverCol} ?? 0), 2);
                $receiverAfterBal = round($receiverCurrentBal + $amount, 2);

                // Automatic instant balance update on both sender & receiver selected wallets
                DB::table('users')
                    ->where('id', $sender->id)
                    ->update([
                        $senderCol   => $senderAfterBal,
                        'updated_at' => now(),
                    ]);

                DB::table('users')
                    ->where('id', $recipient->id)
                    ->update([
                        $receiverCol => $receiverAfterBal,
                        'updated_at' => now(),
                    ]);

                if (Schema::hasTable('balance_transfers')) {
                    $insertData = [
                        'sender_id'   => $sender->id,
                        'receiver_id' => $recipient->id,
                        'amount'      => $amount,
                        'charge'      => $charge,
                        'source'      => $fromWallet,
                        'note'        => $note !== ''
                            ? $note
                            : ('Auto Send Money (' . strtoupper($fromWallet) . ' → ' . strtoupper($toWallet) . ')'),
                        'created_at'  => now(),
                        'updated_at'  => now(),
                    ];

                    if (Schema::hasColumn('balance_transfers', 'to_wallet')) {
                        $insertData['to_wallet'] = $toWallet;
                    } elseif (Schema::hasColumn('balance_transfers', 'target_wallet')) {
                        $insertData['target_wallet'] = $toWallet;
                    }

                    if (Schema::hasColumn('balance_transfers', 'status')) {
                        $insertData['status'] = 'completed';
                    }

                    if (Schema::hasColumn('balance_transfers', 'trx_id')) {
                        $insertData['trx_id'] = $trxRef;
                    }

                    DB::table('balance_transfers')->insert($insertData);
                }

                $fromWalletLabel = strtoupper($fromWallet) === 'DRIVE' ? 'Drive Balance' : 'Main Balance';
                $toWalletLabel = strtoupper($toWallet) === 'DRIVE' ? 'Drive Balance' : 'Main Balance';

                // Prepare push notifications for BOTH sender and receiver (sent strictly after commit)
                $senderNotifData = [
                    'user'    => $sender,
                    'title'   => 'Send Money সফল হয়েছে!',
                    'message' => '@' . $resolvedTargetLabel . ' এর অ্যাকাউন্টে ৳' . number_format($amount, 2)
                        . ' (' . $fromWalletLabel . ' → ' . $toWalletLabel . ') পাঠানো হয়েছে।'
                        . ' চার্জ: ৳' . number_format($charge, 2)
                        . ', নতুন ' . $fromWalletLabel . ': ৳' . number_format($senderAfterBal, 2)
                        . ' (Ref: ' . $trxRef . ')',
                    'meta'    => [
                        'type'          => 'send_money_sent',
                        'trx_id'        => $trxRef,
                        'amount'        => number_format($amount, 2, '.', ''),
                        'charge'        => number_format($charge, 2, '.', ''),
                        'from_wallet'   => $fromWallet,
                        'to_wallet'     => $toWallet,
                        'recipient'     => $resolvedTargetLabel,
                        'after_balance' => number_format($senderAfterBal, 2, '.', ''),
                    ],
                ];

                $receiverNotifData = [
                    'user'    => $recipient,
                    'title'   => 'ব্যালেন্স রিসিভ হয়েছে!',
                    'message' => '@' . $senderLabel . ' থেকে ৳' . number_format($amount, 2)
                        . ' আপনার ' . $toWalletLabel . '-এ যুক্ত হয়েছে।'
                        . ' নতুন ' . $toWalletLabel . ': ৳' . number_format($receiverAfterBal, 2)
                        . ' (Ref: ' . $trxRef . ')',
                    'meta'    => [
                        'type'          => 'send_money_received',
                        'trx_id'        => $trxRef,
                        'amount'        => number_format($amount, 2, '.', ''),
                        'from_wallet'   => $fromWallet,
                        'to_wallet'     => $toWallet,
                        'sender'        => $senderLabel,
                        'after_balance' => number_format($receiverAfterBal, 2, '.', ''),
                    ],
                ];
            });
        } catch (\RuntimeException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        } catch (\Throwable $e) {
            Log::error('SendMoney transfer failed: ' . $e->getMessage(), [
                'sender_id' => $authUser->id,
                'target'    => $cleanIdentifier,
                'trx_id'    => $trxRef,
            ]);

            return back()->withInput()->with('error', 'সেন্ড মানি সম্পন্ন করা যায়নি। অনুগ্রহ করে আবার চেষ্টা করুন।');
        }

        $historyUrl = url('/user/history?category=payment');
        try {
            $historyUrl = route('user.history', ['category' => 'payment']);
        } catch (\Throwable $e) {
            // fallback already set
        }

        // Send push notifications strictly AFTER DB transaction commits
        if ($senderNotifData !== null) {
            $this->sendPushNotificationToUser(
                $senderNotifData['user'],
                $senderNotifData['title'],
                $senderNotifData['message'],
                $senderNotifData['meta'],
                $historyUrl
            );
        }

        if ($receiverNotifData !== null) {
            $this->sendPushNotificationToUser(
                $receiverNotifData['user'],
                $receiverNotifData['title'],
                $receiverNotifData['message'],
                $receiverNotifData['meta'],
                $historyUrl
            );
        }

        return redirect()
            ->route('user.history', ['category' => 'payment'])
            ->with(
                'success',
                'সফলভাবে ৳' . number_format($amount, 2)
                . ' (' . strtoupper($fromWallet) . ' → ' . strtoupper($toWallet) . ') '
                . '@' . $resolvedTargetLabel . ' এর অ্যাকাউন্টে পাঠানো হয়েছে এবং উভয় ইউজারে নোটিফিকেশন পাঠানো হয়েছে!'
            );
    }
}