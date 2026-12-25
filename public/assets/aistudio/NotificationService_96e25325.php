<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Throwable;

class NotificationService
{
    private const FCM_SCOPE = 'https://www.googleapis.com/auth/firebase.messaging';
    private const FCM_TIMEOUT = 15;
    private const FCM_BATCH_SIZE = 500;

    public function notifyAdminUserRequest(
        int|string $userIdOrType,
        string|array $requestTypeOrPayload,
        array $details = []
    ): void {
        try {
            if (is_string($userIdOrType) && is_array($requestTypeOrPayload)) {
                $type = strtolower(trim($userIdOrType));
                $payload = $requestTypeOrPayload;
            } else {
                $type = strtolower(trim((string) $requestTypeOrPayload));
                $payload = $details;
                $payload['user_id'] = $payload['user_id'] ?? (string) $userIdOrType;
            }

            $id = (string) (
                $payload['id']
                ?? $payload['order_id']
                ?? $payload['transaction_id']
                ?? ''
            );

            $userId = (string) ($payload['user_id'] ?? '');
            $userName = trim((string) (
                $payload['user_name']
                ?? $payload['username']
                ?? $payload['name']
                ?? ''
            ));
            $operator = trim((string) (
                $payload['operator']
                ?? $payload['provider']
                ?? $payload['method']
                ?? ''
            ));
            $number = trim((string) ($payload['number'] ?? $payload['mobile'] ?? ''));
            $amount = $payload['amount'] ?? $payload['price'] ?? null;

            [$title, $defaultUrl] = $this->requestMeta($type, $id);
            $url = trim((string) ($payload['url'] ?? $defaultUrl));

            $parts = array_filter([
                $userName ?: ($userId !== '' ? "User #{$userId}" : 'নতুন ইউজার'),
                $operator ?: null,
                $number ?: null,
                ($amount !== null && $amount !== '') ? '৳' . $amount : null,
                trim((string) ($payload['title'] ?? $payload['pack_title'] ?? '')) ?: null,
            ]);

            $body = $parts
                ? implode(' | ', $parts)
                : 'ইউজার প্যানেল থেকে নতুন রিকোয়েস্ট এসেছে।';

            $meta = [
                'type'         => 'admin_user_request',
                'request_type' => $type,
                'request_id'   => $id,
                'user_id'      => $userId,
                'operator'     => $operator,
                'number'       => $number,
                'amount'       => (string) ($amount ?? ''),
                'url'          => $url,
            ];

            $this->notifyAdminPush($title, $body, $meta);
            $this->sendAdminEmail($title, $body);
            $this->sendAdminTelegram($title . "\n" . $body);
        } catch (Throwable $e) {
            Log::error('Admin user request notification failed', [
                'error' => $e->getMessage(),
            ]);
        }
    }

    public function notifyAllUsersNotification(array $notification): void
    {
        $enabled = $notification['enabled'] ?? $notification['is_active'] ?? true;

        if (!filter_var($enabled, FILTER_VALIDATE_BOOLEAN)) {
            return;
        }

        $title = trim((string) ($notification['title'] ?? 'নতুন নোটিফিকেশন'))
            ?: 'নতুন নোটিফিকেশন';
        $body = trim((string) (
            $notification['body']
            ?? $notification['message']
            ?? $notification['description']
            ?? 'বিস্তারিত দেখতে অ্যাপ খুলুন।'
        ));

        $this->broadcastToAllUsers($title, $body, [
            'type'            => 'admin_notification',
            'notification_id' => (string) ($notification['id'] ?? ''),
            'url'             => (string) ($notification['url'] ?? '/user/notifications'),
        ]);
    }

    public function notifyAllUsersNewOffer(
        string $offerType,
        array $offer,
        string $action = 'created'
    ): void {
        $drive = strtolower($offerType) === 'drive';
        $updated = in_array(strtolower($action), ['update', 'updated'], true);
        $offerTitle = trim((string) ($offer['title'] ?? 'অফার'));

        $title = (
            $drive
                ? ($updated ? 'ড্রাইভ অফার আপডেট: ' : 'নতুন ড্রাইভ অফার: ')
                : ($updated ? 'রেগুলার অফার আপডেট: ' : 'নতুন রেগুলার অফার: ')
        ) . ($offerTitle ?: 'অফার');

        $parts = [];
        $operator = trim((string) ($offer['operator_name'] ?? $offer['operator'] ?? ''));
        $price = $offer['offer_price'] ?? $offer['price'] ?? null;

        if ($operator !== '') {
            $parts[] = $operator;
        }
        if ($price !== null && $price !== '') {
            $parts[] = 'মূল্য ৳' . $price;
        }

        $parts[] = $updated
            ? 'অফারটি আপডেট করা হয়েছে।'
            : 'নতুন অফারটি এখনই দেখুন।';

        $this->broadcastToAllUsers($title, implode(' — ', $parts), [
            'type'       => $updated ? 'updated_offer' : 'new_offer',
            'offer_type' => $drive ? 'drive' : 'regular',
            'offer_id'   => (string) ($offer['id'] ?? ''),
            'url'        => (string) (
                $offer['url'] ?? ($drive ? '/user/drive-pack' : '/user/regular-pack')
            ),
        ]);
    }

    public function notifyAllUsersUpdatedOffer(string $offerType, array $offer): void
    {
        $this->notifyAllUsersNewOffer($offerType, $offer, 'updated');
    }

    public function notifyAllUsersAdminNotice(array $notice): void
    {
        $title = trim((string) ($notice['title'] ?? 'নতুন নোটিশ')) ?: 'নতুন নোটিশ';
        $body = trim((string) (
            $notice['body']
            ?? $notice['message']
            ?? $notice['description']
            ?? 'বিস্তারিত দেখতে প্রবেশ করুন।'
        ));

        $this->broadcastToAllUsers($title, $body, [
            'type'      => 'admin_notice',
            'notice_id' => (string) ($notice['id'] ?? ''),
            'url'       => (string) ($notice['url'] ?? '/user/notice'),
        ]);
    }

    public function notifyUserAddMoneyStatus(
        int $userId,
        string $status,
        array $transaction = []
    ): void {
        $success = $this->isSuccess($status);
        $failed = $this->isFailed($status);
        $amount = (string) ($transaction['amount'] ?? '');

        $title = $success
            ? 'Add Money সফল হয়েছে'
            : ($failed ? 'Add Money বাতিল হয়েছে' : 'Add Money স্ট্যাটাস আপডেট');

        $body = $amount !== ''
            ? '৳' . $amount . (
                $success
                    ? ' আপনার ব্যালেন্সে যোগ হয়েছে।'
                    : ($failed ? ' রিকোয়েস্ট বাতিল হয়েছে।' : ' রিকোয়েস্টের অবস্থা: ' . $status)
            )
            : 'Add Money রিকোয়েস্টের অবস্থা: ' . $status;

        $this->notifyUser($userId, $title, $body, [
            'type'           => 'add_money_status',
            'status'         => strtolower($status),
            'transaction_id' => (string) ($transaction['id'] ?? ''),
            'url'            => (string) ($transaction['url'] ?? '/user/add-money'),
        ]);
    }

    public function notifyOfferOrderStatus(
        int $userId,
        string $offerType,
        string $status,
        array $order
    ): void {
        $label = strtolower($offerType) === 'drive' ? 'ড্রাইভ অফার' : 'রেগুলার অফার';
        $number = (string) ($order['number'] ?? '');
        $amount = (string) ($order['amount'] ?? '');
        $success = $this->isSuccess($status);
        $failed = $this->isFailed($status);

        $title = $success
            ? "{$label} সফল হয়েছে"
            : ($failed ? "{$label} বাতিল হয়েছে" : "{$label} স্ট্যাটাস আপডেট");

        $body = "{$number} নম্বরে ৳{$amount} {$label} " . (
            $success
                ? 'সফলভাবে সম্পন্ন হয়েছে।'
                : ($failed ? 'বাতিল হয়েছে।' : "অবস্থা: {$status}")
        );

        $this->notifyUser($userId, $title, $body, [
            'type'       => 'offer_order_status',
            'offer_type' => strtolower($offerType),
            'status'     => strtolower($status),
            'order_id'   => (string) ($order['id'] ?? ''),
            'url'        => (string) ($order['url'] ?? '/user/history'),
        ]);
    }

    public function notifyUserOrderStatus(
        int $userId,
        string $status,
        array $order
    ): void {
        $number = (string) ($order['number'] ?? '');
        $amount = (string) ($order['amount'] ?? '');
        $success = $this->isSuccess($status);
        $failed = $this->isFailed($status);

        $title = $success
            ? 'রিচার্জ সফল হয়েছে'
            : ($failed ? 'রিচার্জ ব্যর্থ হয়েছে' : 'রিচার্জ স্ট্যাটাস আপডেট');

        $body = "{$number} নম্বরে ৳{$amount} রিচার্জ " . (
            $success
                ? 'সফলভাবে সম্পন্ন হয়েছে।'
                : ($failed ? 'ব্যর্থ হয়েছে।' : "বর্তমান অবস্থা: {$status}")
        );

        $this->notifyUser($userId, $title, $body, [
            'type'     => 'user_order_status',
            'status'   => strtolower($status),
            'order_id' => (string) ($order['id'] ?? ''),
            'url'      => (string) ($order['url'] ?? '/user/history'),
        ]);
    }

    public function notifyWalletActivity(
        int $userId,
        string $walletType,
        string $direction,
        float|string $amount,
        float|string $balanceAfter,
        array $transaction = []
    ): void {
        if (!in_array(strtolower($direction), ['credit', 'debit'], true)) {
            return;
        }

        $walletType = strtolower($walletType) === 'drive' ? 'drive' : 'main';
        $credit = strtolower($direction) === 'credit';
        $amountText = number_format((float) $amount, 2, '.', '');
        $balanceText = number_format((float) $balanceAfter, 2, '.', '');
        $walletLabel = $walletType === 'drive' ? 'Drive Balance' : 'Main Balance';

        $title = $walletLabel . ($credit ? ' যোগ হয়েছে' : ' থেকে টাকা কাটা হয়েছে');
        $body = '৳' . $amountText
            . ($credit ? ' জমা হয়েছে।' : ' খরচ হয়েছে।')
            . ' বর্তমান ব্যালেন্স ৳' . $balanceText . '।';

        $data = [
            'type'           => 'wallet_transaction',
            'wallet_type'    => $walletType,
            'direction'      => strtolower($direction),
            'amount'         => $amountText,
            'balance_after'  => $balanceText,
            'transaction_id' => (string) ($transaction['id'] ?? ''),
            'url'            => (string) ($transaction['url'] ?? '/user/wallet/history'),
        ];

        $this->notifyUser($userId, $title, $body, $data);

        $this->notifyAdminPush(
            'Wallet Activity — ' . $walletLabel,
            (string) ($transaction['user_name'] ?? "User #{$userId}")
                . ' | ' . ($credit ? 'Credit' : 'Debit')
                . " ৳{$amountText}",
            array_merge($data, [
                'type'    => 'admin_wallet_activity',
                'user_id' => (string) $userId,
                'url'     => '/admin/wallet/transactions',
            ])
        );
    }

    public function notifyAdminPendingMfs(array $order): void
    {
        $id = (string) ($order['id'] ?? '');
        $method = (string) ($order['method'] ?? 'MFS');
        $operator = (string) ($order['operator'] ?? '');
        $number = (string) ($order['number'] ?? '');
        $amount = (string) ($order['amount'] ?? '');

        $title = 'নতুন পেন্ডিং MFS রিচার্জ #' . $id;
        $body = "{$method} | {$operator} | {$number} | ৳{$amount}";
        $data = [
            'type'     => 'admin_pending_mfs',
            'order_id' => $id,
            'url'      => '/admin/recharge-orders',
        ];

        $this->notifyAdminPush($title, $body, $data);
        $this->sendAdminEmail($title, $body);
        $this->sendAdminTelegram($title . "\n" . $body);
    }

    public function notifyUser(
        int $userId,
        string $title,
        string $body,
        array $data = []
    ): void {
        if ($userId <= 0 || !$this->pushEnabled() || !Schema::hasTable('fcm_tokens')) {
            return;
        }

        try {
            $query = DB::table('fcm_tokens')
                ->where('user_id', $userId)
                ->whereNotNull('fcm_token')
                ->where('fcm_token', '<>', '');

            if (Schema::hasColumn('fcm_tokens', 'is_active')) {
                $query->where('is_active', 1);
            }

            $tokens = $query->pluck('fcm_token')->all();
            $this->sendFcmToTokens($tokens, $title, $body, $data);
        } catch (Throwable $e) {
            Log::warning('User push notification failed', [
                'user_id' => $userId,
                'error'   => $e->getMessage(),
            ]);
        }
    }

    public function notifyAdminPush(
        string $title,
        string $body,
        array $data = []
    ): void {
        if (!$this->pushEnabled()) {
            return;
        }

        $this->sendFcmToTokens($this->adminTokens(), $title, $body, $data);
    }

    protected function broadcastToAllUsers(
        string $title,
        string $body,
        array $data = []
    ): void {
        if (!$this->pushEnabled() || !Schema::hasTable('fcm_tokens')) {
            return;
        }

        try {
            $query = DB::table('fcm_tokens')
                ->whereNotNull('fcm_token')
                ->where('fcm_token', '<>', '');

            if (Schema::hasColumn('fcm_tokens', 'is_active')) {
                $query->where('is_active', 1);
            }

            $query->select('id', 'fcm_token')
                ->orderBy('id')
                ->chunkById(self::FCM_BATCH_SIZE, function ($rows) use (
                    $title,
                    $body,
                    $data
                ) {
                    $tokens = $rows->pluck('fcm_token')
                        ->filter()
                        ->unique()
                        ->values()
                        ->all();

                    if (!empty($tokens)) {
                        $this->sendFcmToTokens($tokens, $title, $body, $data);
                    }
                }, 'id');
        } catch (Throwable $e) {
            Log::error('User push broadcast failed', [
                'error' => $e->getMessage(),
            ]);
        }
    }

    public function sendFcmToTokens(
        array $tokens,
        string $title,
        string $body,
        array $data = []
    ): array {
        if (!$this->pushEnabled() || empty($tokens)) {
            return ['sent' => 0, 'failed' => 0, 'skipped' => true];
        }

        $sent = 0;
        $failed = 0;

        try {
            $projectId = trim((string) config(
                'firebase.project_id',
                config('services.firebase.project_id', env('FIREBASE_PROJECT_ID', 'mubarak-digital'))
            ));

            $path = (string) config(
                'firebase.credentials',
                config(
                    'services.firebase.credentials',
                    env(
                        'FIREBASE_CREDENTIALS',
                        storage_path('app/firebase/mubarak-digital-firebase-adminsdk-fbsvc-5d85971b8f.json')
                    )
                )
            );

            $credentialsPath = str_starts_with($path, '/')
                ? $path
                : base_path($path);

            if ($projectId === '' || !is_readable($credentialsPath)) {
                Log::warning(
                    'FCM skipped: project ID or readable credentials missing.',
                    ['project_id' => $projectId, 'path' => $credentialsPath]
                );
                return ['sent' => 0, 'failed' => count($tokens)];
            }

            $accessToken = $this->googleAccessToken($credentialsPath);
            if (!$accessToken) {
                return ['sent' => 0, 'failed' => count($tokens)];
            }

            $endpoint = 'https://fcm.googleapis.com/v1/projects/'
                . rawurlencode($projectId)
                . '/messages:send';

            $timeout = (int) config('firebase.timeout', self::FCM_TIMEOUT);
            $data = $this->stringifyData($data);
            $tokens = array_values(array_unique(array_filter(
                array_map(static fn ($token) => trim((string) $token), $tokens)
            )));

            foreach ($tokens as $token) {
                try {
                    $response = Http::timeout($timeout)
                        ->connectTimeout(5)
                        ->withToken($accessToken)
                        ->acceptJson()
                        ->post($endpoint, [
                            'message' => [
                                'token' => $token,
                                'notification' => [
                                    'title' => $title,
                                    'body'  => $body,
                                ],
                                'data' => $data,
                                'android' => [
                                    'priority'     => 'HIGH',
                                    'notification' => [
                                        'sound'      => 'default',
                                        'channel_id' => 'default',
                                    ],
                                ],
                            ],
                        ]);

                    if ($response->successful()) {
                        $sent++;
                        $this->markTokenUsed($token);
                        continue;
                    }

                    $failed++;
                    $payload = $response->json();
                    $errorMessage = (string) data_get($payload, 'error.message', $response->body());

                    if ($this->isUnregistered($response->status(), $payload)) {
                        $this->markTokenInvalid($token, $errorMessage);
                    } else {
                        Log::warning('FCM delivery rejected', [
                            'status'  => $response->status(),
                            'message' => $errorMessage,
                        ]);
                    }
                } catch (Throwable $e) {
                    $failed++;
                    Log::warning('FCM token delivery exception', [
                        'error' => $e->getMessage(),
                    ]);
                }
            }
        } catch (Throwable $e) {
            Log::error('FCM initialization failed', [
                'error' => $e->getMessage(),
            ]);
        }

        return ['sent' => $sent, 'failed' => $failed];
    }

    protected function adminTokens(): array
    {
        if (!Schema::hasTable('fcm_tokens')) {
            return [];
        }

        try {
            $query = DB::table('fcm_tokens')
                ->whereNotNull('fcm_token')
                ->where('fcm_token', '<>', '');

            if (Schema::hasColumn('fcm_tokens', 'is_active')) {
                $query->where('is_active', 1);
            }

            $hasAdminId = Schema::hasColumn('fcm_tokens', 'admin_id');
            $hasIsAdmin = Schema::hasColumn('fcm_tokens', 'is_admin');
            $hasRole = Schema::hasColumn('fcm_tokens', 'role');

            if ($hasAdminId || $hasIsAdmin || $hasRole) {
                $query->where(function ($q) use ($hasAdminId, $hasIsAdmin, $hasRole) {
                    $applied = false;

                    if ($hasAdminId) {
                        $q->whereNotNull('admin_id');
                        $applied = true;
                    }

                if ($hasIsAdmin) {
                        $applied ? $q->orWhere('is_admin', 1) : $q->where('is_admin', 1);
                        $applied = true;
                    }

                    if ($hasRole) {
                        $roles = ['admin', 'super_admin', 'superadmin'];
                        $applied ? $q->orWhereIn('role', $roles) : $q->whereIn('role', $roles);
                    }
                });
            }

            return $query->pluck('fcm_token')
                ->filter()
                ->unique()
                ->values()
                ->all();
        } catch (Throwable $e) {
            Log::warning('Admin FCM token query failed', [
                'error' => $e->getMessage(),
            ]);

            return [];
        }
    }

    private function googleAccessToken(string $credentialsPath): ?string
    {
        if (!is_readable($credentialsPath)) {
            return null;
        }

        $cacheKey = 'firebase_fcm_oauth_' . sha1(
            $credentialsPath . '|' . filemtime($credentialsPath)
        );

        $cached = Cache::get($cacheKey);
        if (is_string($cached) && $cached !== '') {
            return $cached;
        }

        $credentials = json_decode((string) file_get_contents($credentialsPath), true);
        if (
            !is_array($credentials) ||
            empty($credentials['client_email']) ||
            empty($credentials['private_key']) ||
            empty($credentials['token_uri'])
        ) {
            Log::error('Firebase service account JSON is invalid.');
            return null;
        }

        $now = time();
        $encode = static fn ($value): string => rtrim(
            strtr(base64_encode(json_encode($value, JSON_UNESCAPED_SLASHES)), '+/', '-_'),
            '='
        );

        $header = $encode(['alg' => 'RS256', 'typ' => 'JWT']);
        $claim = $encode([
            'iss'   => $credentials['client_email'],
            'scope' => self::FCM_SCOPE,
            'aud'   => $credentials['token_uri'],
            'iat'   => $now,
            'exp'   => $now + 3600,
        ]);

        $unsigned = $header . '.' . $claim;
        $signature = '';
        $key = openssl_pkey_get_private($credentials['private_key']);

        if (!$key || !openssl_sign($unsigned, $signature, $key, OPENSSL_ALGO_SHA256)) {
            Log::error('Unable to sign Firebase service account JWT.');
            return null;
        }

        $assertion = $unsigned . '.' . rtrim(
            strtr(base64_encode($signature), '+/', '-_'),
            '='
        );

        $response = Http::asForm()
            ->timeout(10)
            ->post($credentials['token_uri'], [
                'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
                'assertion'  => $assertion,
            ]);

        if (!$response->successful() || !$response->json('access_token')) {
            Log::error('Firebase OAuth token request failed', [
                'status' => $response->status(),
                'error'  => $response->json('error'),
            ]);
            return null;
        }

        $accessToken = (string) $response->json('access_token');
        $expires = max(60, (int) $response->json('expires_in', 3600) - 120);

        Cache::put($cacheKey, $accessToken, now()->addSeconds($expires));

        return $accessToken;
    }

    protected function sendAdminEmail(string $subject, string $body): void
    {
        if (!filter_var(
            env('ADMIN_EMAIL_NOTIFICATION_ENABLED', false),
            FILTER_VALIDATE_BOOLEAN
        )) {
            return;
        }

        $to = trim((string) env('ADMIN_NOTIFICATION_EMAIL', ''));
        if (!filter_var($to, FILTER_VALIDATE_EMAIL)) {
            Log::warning('Admin email skipped: invalid email address.');
            return;
        }

        try {
            Mail::raw($body, function ($message) use ($to, $subject) {
                $message->to($to)->subject($subject);
            });
        } catch (Throwable $e) {
            Log::warning('Admin email send failed', [
                'error' => $e->getMessage(),
            ]);
        }
    }

    protected function sendAdminTelegram(string $message): void
    {
        $token = trim((string) env('TELEGRAM_BOT_TOKEN', env('ADMIN_TELEGRAM_BOT_TOKEN', '')));
        $chatId = trim((string) env('TELEGRAM_ADMIN_CHAT_ID', env('ADMIN_TELEGRAM_CHAT_ID', '')));

        if ($token === '' || $chatId === '') {
            return;
        }

        try {
            Http::timeout(8)->post("https://api.telegram.org/bot{$token}/sendMessage", [
                'chat_id'                  => $chatId,
                'text'                     => $message,
                'disable_web_page_preview' => true,
            ]);
        } catch (Throwable $e) {
            Log::warning('Admin Telegram send failed', [
                'error' => $e->getMessage(),
            ]);
        }
    }

private function stringifyData(array $data): array
    {
        $result = [];

        foreach ($data as $key => $value) {
            if (!is_string($key) || $key === '') {
                continue;
            }

            if (is_array($value) || is_object($value)) {
                $result[$key] = json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '';
            } elseif (is_bool($value)) {
                $result[$key] = $value ? 'true' : 'false';
            } elseif ($value === null) {
                $result[$key] = '';
            } else {
                $result[$key] = (string) $value;
            }
        }

        return $result;
    }

    private function isUnregistered(int $status, mixed $payload): bool
    {
        if ($status === 404) {
            return true;
        }

        $details = is_array($payload) ? json_encode($payload) : (string) $payload;

        return str_contains($details, 'UNREGISTERED')
            || str_contains($details, 'NOT_FOUND')
            || str_contains($details, 'Requested entity was not found');
    }

    private function markTokenUsed(string $token): void
    {
        try {
            if (!Schema::hasTable('fcm_tokens')) {
                return;
            }

            DB::table('fcm_tokens')
                ->where('fcm_token', $token)
                ->update([
                    'is_active'    => 1,
                    'last_error'   => null,
                    'last_used_at' => now(),
                    'updated_at'   => now(),
                ]);
        } catch (Throwable) {
            // Ignore secondary bookkeeping errors.
        }
    }

    private function markTokenInvalid(string $token, string $error): void
    {
        try {
            if (!Schema::hasTable('fcm_tokens')) {
                return;
            }

            DB::table('fcm_tokens')
                ->where('fcm_token', $token)
                ->update([
                    'is_active'  => 0,
                    'last_error' => mb_substr($error, 0, 1000),
                    'updated_at' => now(),
                ]);
        } catch (Throwable $e) {
            Log::warning('Failed to deactivate invalid FCM token', [
                'error' => $e->getMessage(),
            ]);
        }
    }

    private function requestMeta(string $type, string $id): array
    {
        $suffix = $id !== '' ? ' #' . $id : '';

        return match ($type) {
            'drive', 'drive_pack', 'drive_offer' => [
                'নতুন ড্রাইভ অফার রিকোয়েস্ট' . $suffix,
                '/admin/drive-offers',
            ],
            'regular', 'regular_pack', 'regular_offer' => [
                'নতুন রেগুলার অফার রিকোয়েস্ট' . $suffix,
                '/admin/regular-offers',
            ],
            'recharge', 'topup', 'flexiload' => [
                'নতুন রিচার্জ রিকোয়েস্ট' . $suffix,
                '/admin/recharge-orders',
            ],
            'add_money', 'deposit', 'balance' => [
                'নতুন Add Money রিকোয়েস্ট' . $suffix,
                '/admin/add-money',
            ],
            'withdraw', 'payout' => [
                'নতুন Withdraw রিকোয়েস্ট' . $suffix,
                '/admin/withdraws',
            ],
            'registration', 'register', 'signup' => [
                'নতুন ইউজার রেজিস্ট্রেশন' . $suffix,
                '/admin/users',
            ],
            default => [
                'নতুন ইউজার রিকোয়েস্ট' . $suffix,
                '/admin/dashboard',
            ],
        };
    }

private function isSuccess(string $status): bool
    {
        return in_array(
            strtolower(trim($status)),
            ['success', 'completed', 'approved'],
            true
        );
    }

    private function isFailed(string $status): bool
    {
        return in_array(
            strtolower(trim($status)),
            [
                'failed',
                'cancelled',
                'canceled',
                'rejected',
                'declined',
                'error',
            ],
            true
        );
    }

    private function pushEnabled(): bool
    {
        $firebaseEnabled = config('firebase.enabled', config('services.firebase.enabled'));
        if ($firebaseEnabled !== null) {
            return filter_var($firebaseEnabled, FILTER_VALIDATE_BOOLEAN);
        }

        return filter_var(env('PUSH_NOTIFICATION_ENABLED', true), FILTER_VALIDATE_BOOLEAN);
    }
}
                     