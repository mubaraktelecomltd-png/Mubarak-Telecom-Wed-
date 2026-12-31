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
    private const FCM_CONNECT_TIMEOUT = 5;
    private const FCM_DEFAULT_TOPIC = 'all_users';
    private const FCM_CHANNEL_ID = 'mubk_alerts';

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
            $url = $this->normalizeUrl((string) ($payload['url'] ?? $defaultUrl));

            $parts = array_filter([
                $userName !== '' ? $userName : ($userId !== '' ? "User #{$userId}" : 'নতুন ইউজার'),
                $operator !== '' ? $operator : null,
                $number !== '' ? $number : null,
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

    public function notifyAllUsersNotification(array|object $notification): void
    {
        $notification = $this->toArray($notification);
        $enabled = $notification['enabled'] ?? $notification['is_active'] ?? true;

        if (!filter_var($enabled, FILTER_VALIDATE_BOOLEAN)) {
            return;
        }

        $title = trim((string) ($notification['title'] ?? 'নতুন নোটিফিকেশন')) ?: 'নতুন নোটিফিকেশন';
        $body = trim((string) (
            $notification['body']
            ?? $notification['message']
            ?? $notification['description']
            ?? 'বিস্তারিত দেখতে অ্যাপ খুলুন।'
        ));
        $url = $this->normalizeUrl((string) ($notification['url'] ?? '/user/notice'));

        $scopedUserId = (int) ($notification['user_id'] ?? 0);
        if ($scopedUserId > 0) {
            $this->notifyUser($scopedUserId, $title, $body, [
                'type'            => 'user_notification',
                'notification_id' => (string) ($notification['id'] ?? ''),
                'url'             => $url,
            ]);
            return;
        }

        $this->broadcastToAllUsers($title, $body, [
            'type'            => 'admin_notification',
            'notification_id' => (string) ($notification['id'] ?? ''),
            'url'             => $url,
        ]);
    }

    public function notifyAllUsersNewOffer(
        string $offerType,
        array|object $offer,
        string $action = 'created'
    ): void {
        try {
            $offer = $this->toArray($offer);
            $normalizedType = strtolower(trim($offerType));
            $isDrive = in_array($normalizedType, ['drive', 'drive_offer', 'drive_pack'], true);
            $isUpdated = in_array(strtolower(trim($action)), ['update', 'updated', 'edit', 'edited'], true);

            $offerTitle = trim((string) (
                $offer['title']
                ?? $offer['name']
                ?? $offer['package_name']
                ?? $offer['pack_title']
                ?? 'অফার'
            ));

            $title = (
                $isDrive
                    ? ($isUpdated ? 'ড্রাইভ অফার আপডেট: ' : 'নতুন ড্রাইভ অফার: ')
                    : ($isUpdated ? 'রেগুলার অফার আপডেট: ' : 'নতুন রেগুলার অফার: ')
            ) . ($offerTitle !== '' ? $offerTitle : 'অফার');

            $parts = [];
            $operator = trim((string) (
                $offer['operator_name']
                ?? $offer['operator']
                ?? $offer['sim_name']
                ?? ''
            ));
            $price = $offer['offer_price'] ?? $offer['price'] ?? $offer['amount'] ?? null;
            $validity = trim((string) ($offer['validity'] ?? $offer['duration'] ?? ''));

            if ($operator !== '') {
                $parts[] = $operator;
            }
            if ($price !== null && $price !== '') {
                $parts[] = 'মূল্য ৳' . $price;
            }
            if ($validity !== '') {
                $parts[] = 'মেয়াদ ' . $validity;
            }

            $parts[] = $isUpdated
                ? 'অফারটি আপডেট করা হয়েছে।'
                : 'নতুন অফারটি এখনই দেখুন।';

            $defaultPath = $isDrive ? '/user/drive-pack' : '/user/regular-pack';

            $this->broadcastToAllUsers($title, implode(' — ', $parts), [
                'type'       => $isUpdated ? 'updated_offer' : 'new_offer',
                'offer_type' => $isDrive ? 'drive' : 'regular',
                'offer_id'   => (string) ($offer['id'] ?? ''),
                'url'        => $this->normalizeUrl((string) ($offer['url'] ?? $defaultPath)),
            ]);
        } catch (Throwable $e) {
            Log::error('Offer push notification failed', [
                'offer_type' => $offerType,
                'action'     => $action,
                'error'      => $e->getMessage(),
            ]);
        }
    }

    public function notifyAllUsersUpdatedOffer(string $offerType, array|object $offer): void
    {
        $this->notifyAllUsersNewOffer($offerType, $offer, 'updated');
    }

    public function notifyAllUsersAdminNotice(array|object $notice): void
    {
        $notice = $this->toArray($notice);
        $title = trim((string) ($notice['title'] ?? 'নতুন নোটিশ')) ?: 'নতুন নোটিশ';
        $body = trim((string) (
            $notice['body']
            ?? $notice['message']
            ?? $notice['description']
            ?? 'বিস্তারিত দেখতে প্রবেশ করুন।'
        ));
        $url = $this->normalizeUrl((string) ($notice['url'] ?? '/user/notice'));

        $scopedUserId = (int) ($notice['user_id'] ?? 0);
        if ($scopedUserId > 0) {
            $this->notifyUser($scopedUserId, $title, $body, [
                'type'      => 'user_notice',
                'notice_id' => (string) ($notice['id'] ?? ''),
                'url'       => $url,
            ]);
            return;
        }

        $this->broadcastToAllUsers($title, $body, [
            'type'      => 'admin_notice',
            'notice_id' => (string) ($notice['id'] ?? ''),
            'url'       => $url,
        ]);
    }

    public function notifyUserAddMoneyStatus(
        int $userId,
        string $status,
        array $transaction = []
    ): void {
        if ($userId <= 0) {
            return;
        }

        $success = $this->isSuccess($status);
        $failed = $this->isFailed($status);
        $amount = trim((string) ($transaction['amount'] ?? ''));
        $totalCredit = trim((string) ($transaction['total_credit'] ?? ''));
        $provider = strtoupper(trim((string) ($transaction['provider'] ?? '')));
        $reference = trim((string) ($transaction['invoice_id'] ?? $transaction['trx_id'] ?? $transaction['id'] ?? ''));

        $title = $success
            ? 'Add Money সফল হয়েছে'
            : ($failed ? 'Add Money বাতিল হয়েছে' : 'Add Money স্ট্যাটাস আপডেট');

        $displayAmount = $totalCredit !== '' ? $totalCredit : $amount;

        if ($success && $displayAmount !== '') {
            $body = ($provider !== '' ? "{$provider}: " : '')
                . "৳{$displayAmount} আপনার ব্যালেন্সে যোগ হয়েছে।"
                . ($reference !== '' ? " (Ref: {$reference})" : '');
        } elseif ($failed && $amount !== '') {
            $body = ($provider !== '' ? "{$provider}: " : '')
                . "৳{$amount} Add Money রিকোয়েস্ট বাতিল হয়েছে।"
                . ($reference !== '' ? " (Ref: {$reference})" : '');
        } elseif ($amount !== '') {
            $body = "৳{$amount} Add Money রিকোয়েস্টের অবস্থা: {$status}";
        } else {
            $body = "Add Money রিকোয়েস্টের অবস্থা: {$status}";
        }

        $this->notifyUser($userId, $title, $body, [
            'type'           => 'add_money_status',
            'status'         => strtolower($status),
            'provider'       => strtolower($provider),
            'amount'         => $amount,
            'total_credit'   => $totalCredit,
            'transaction_id' => $reference,
            'url'            => $this->normalizeUrl((string) ($transaction['url'] ?? '/user/add-money')),
        ]);
    }

    public function notifyOfferOrderStatus(
        int $userId,
        string $offerType,
        string $status,
        array $order
    ): void {
        if ($userId <= 0) {
            return;
        }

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
            'url'        => $this->normalizeUrl((string) ($order['url'] ?? '/user/history')),
        ]);
    }

    public function notifyUserOrderStatus(
        int $userId,
        string $status,
        array $order
    ): void {
        if ($userId <= 0) {
            return;
        }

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
            'url'      => $this->normalizeUrl((string) ($order['url'] ?? '/user/history')),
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
        if ($userId <= 0 || !in_array(strtolower($direction), ['credit', 'debit'], true)) {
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
            'url'            => $this->normalizeUrl((string) ($transaction['url'] ?? '/user/history')),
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
                'url'     => $this->normalizeUrl('/admin/pending-requests'),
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

        $title = 'নতুন পেন্ডিং MFS রিকোয়েস্ট' . ($id !== '' ? " #{$id}" : '');
        $body = implode(' | ', array_filter([$method, $operator, $number, $amount !== '' ? "৳{$amount}" : '']));
        $data = [
            'type'         => 'admin_pending_mfs',
            'request_type' => 'mfs',
            'request_id'   => $id,
            'order_id'     => $id,
            'url'          => $this->normalizeUrl('/admin/pending-requests/mobile-banking'),
        ];

        $this->notifyAdminPush($title, $body, $data);
        $this->sendAdminEmail($title, $body);
        $this->sendAdminTelegram($title . "\n" . $body);
    }

    /**
     * Kept for backward compatibility. Intentionally NO DB notification inserts.
     */
    protected function storeAdminNotification(
        string $title,
        string $body,
        string $type = 'admin_alert',
        string $url = '/admin/pending-requests',
        array $meta = []
    ): void {
        // Direct FCM only — zero database persistence.
    }

    /**
     * Strictly targets ONLY active FCM tokens owned by $userId.
     */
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
            $hasIsActive = Schema::hasColumn('fcm_tokens', 'is_active');
            $hasUpdatedAt = Schema::hasColumn('fcm_tokens', 'updated_at');
            $hasId = Schema::hasColumn('fcm_tokens', 'id');

            $query = DB::table('fcm_tokens')
                ->where('user_id', $userId)
                ->whereNotNull('fcm_token')
                ->where('fcm_token', '<>', '');

            if ($hasIsActive) {
                $query->where('is_active', 1);
            }

            $rows = $query->select(array_filter([
                $hasId ? 'id' : null,
                'fcm_token',
                $hasUpdatedAt ? 'updated_at' : null,
            ]))->get();

            if ($rows->isEmpty()) {
                Log::error('User FCM push skipped: no active token for user.', [
                    'user_id' => $userId,
                ]);
                return;
            }

            $validTokens = [];
            foreach ($rows as $row) {
                $token = trim((string) ($row->fcm_token ?? ''));
                if ($token === '') {
                    continue;
                }

                $newerOwnerQuery = DB::table('fcm_tokens')
                    ->where('fcm_token', $token)
                    ->whereNotNull('user_id')
                    ->where('user_id', '!=', $userId);

                if ($hasIsActive) {
                    $newerOwnerQuery->where('is_active', 1);
                }

                if ($hasUpdatedAt && !empty($row->updated_at)) {
                    $newerOwnerQuery->where('updated_at', '>', $row->updated_at);
                } elseif ($hasId && isset($row->id)) {
                    $newerOwnerQuery->where('id', '>', $row->id);
                } else {
                    $newerOwnerQuery = null;
                }

                if ($newerOwnerQuery !== null && $newerOwnerQuery->exists()) {
                    $this->markTokenInvalid($token, 'Superseded by newer user session', $userId);
                    continue;
                }

                $validTokens[] = $token;
            }

            $validTokens = array_values(array_unique($validTokens));
            if (!empty($validTokens)) {
                $data['target_user_id'] = (string) $userId;
                $this->sendFcmToTokens($validTokens, $title, $body, $data, $userId, false);
            }
        } catch (Throwable $e) {
            Log::error('User push notification failed', [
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
            Log::error('Admin FCM push skipped: push notifications are disabled in config/.env.');
            return;
        }

        $tokens = $this->adminTokens();
        if (empty($tokens)) {
            Log::error('Admin FCM push skipped: no active admin tokens found in fcm_tokens.');
            return;
        }

        $this->sendFcmToTokens($tokens, $title, $body, $data, null, true);
    }

    protected function broadcastToAllUsers(
        string $title,
        string $body,
        array $data = []
    ): array {
        $topic = trim((string) config('firebase.topic', env('FIREBASE_DEFAULT_TOPIC', self::FCM_DEFAULT_TOPIC)));
        if ($topic === '') {
            $topic = self::FCM_DEFAULT_TOPIC;
        }

        return $this->sendFcmToTopic($topic, $title, $body, $data);
    }

    public function sendFcmToTopic(
        string $topic,
        string $title,
        string $body,
        array $data = []
    ): array {
        $topic = trim($topic);
        if (!$this->pushEnabled() || $topic === '') {
            return ['sent' => 0, 'failed' => 0, 'skipped' => true];
        }

        try {
            [$projectId, $accessToken] = $this->resolveFirebaseAuth();
            if ($projectId === null || $accessToken === null) {
                return ['sent' => 0, 'failed' => 1];
            }

            $endpoint = 'https://fcm.googleapis.com/v1/projects/'
                . rawurlencode($projectId)
                . '/messages:send';

            $timeout = (int) config('firebase.timeout', self::FCM_TIMEOUT);
            $connectTimeout = (int) config('firebase.connect_timeout', self::FCM_CONNECT_TIMEOUT);
            $channelId = trim((string) config('firebase.channel_id', self::FCM_CHANNEL_ID)) ?: self::FCM_CHANNEL_ID;

            $data = $this->enrichMultilingualData($data, $title, $body, '/user/dashboard');

            $response = Http::timeout($timeout)
                ->connectTimeout($connectTimeout)
                ->withToken($accessToken)
                ->acceptJson()
                ->post($endpoint, [
                    'message' => [
                        'topic' => $topic,
                        'notification' => [
                            'title' => $title,
                            'body'  => $body,
                        ],
                        'data' => $data,
                        'android' => [
                            'priority' => 'HIGH',
                            'notification' => [
                                'sound'      => 'default',
                                'channel_id' => $channelId,
                            ],
                        ],
                    ],
                ]);

            if ($response->successful()) {
                return ['sent' => 1, 'failed' => 0, 'topic' => $topic];
            }

            Log::error('FCM topic delivery rejected', [
                'topic'   => $topic,
                'status'  => $response->status(),
                'message' => (string) data_get($response->json(), 'error.message', $response->body()),
            ]);

            return ['sent' => 0, 'failed' => 1, 'topic' => $topic];
        } catch (Throwable $e) {
            Log::error('FCM topic delivery exception', [
                'topic' => $topic,
                'error' => $e->getMessage(),
            ]);

            return ['sent' => 0, 'failed' => 1, 'topic' => $topic];
        }
    }

    public function sendFcmToTokens(
        array $tokens,
        string $title,
        string $body,
        array $data = [],
        ?int $targetUserId = null,
        bool $adminOnly = false
    ): array {
        if (!$this->pushEnabled() || empty($tokens)) {
            return ['sent' => 0, 'failed' => 0, 'skipped' => true];
        }

        $tokens = array_values(array_unique(array_filter(
            array_map(static fn ($token) => trim((string) $token), $tokens)
        )));

        if (empty($tokens)) {
            return ['sent' => 0, 'failed' => 0, 'skipped' => true];
        }

        $sent = 0;
        $failed = 0;

        try {
            [$projectId, $accessToken] = $this->resolveFirebaseAuth();
            if ($projectId === null || $accessToken === null) {
                return ['sent' => 0, 'failed' => count($tokens)];
            }

            $endpoint = 'https://fcm.googleapis.com/v1/projects/'
                . rawurlencode($projectId)
                . '/messages:send';

            $timeout = (int) config('firebase.timeout', self::FCM_TIMEOUT);
            $connectTimeout = (int) config('firebase.connect_timeout', self::FCM_CONNECT_TIMEOUT);
            $channelId = trim((string) config('firebase.channel_id', self::FCM_CHANNEL_ID)) ?: self::FCM_CHANNEL_ID;
            $iconUrl = $this->resolveIconUrl();

            $defaultUrl = $adminOnly ? '/admin/pending-requests' : '/user/dashboard';
            $data = $this->enrichMultilingualData($data, $title, $body, $defaultUrl);

            $tag = 'mubk-' . ($data['request_type'] ?? $data['type'] ?? 'alert')
                . '-' . ($data['request_id'] ?? $data['order_id'] ?? (string) time());

            // Batch lookup platform per token (no N+1 query)
            $platformMap = [];
            if (Schema::hasTable('fcm_tokens') && Schema::hasColumn('fcm_tokens', 'platform')) {
                try {
                    $platformMap = DB::table('fcm_tokens')
                        ->whereIn('fcm_token', $tokens)
                        ->pluck('platform', 'fcm_token')
                        ->map(static fn ($p) => strtolower(trim((string) $p)))
                        ->all();
                } catch (Throwable) {
                    $platformMap = [];
                }
            }

            foreach ($tokens as $token) {
                try {
                    $platform = $platformMap[$token] ?? ($adminOnly ? 'web' : 'android');
                    $isWeb = $platform === 'web';

                    $message = [
                        'token' => $token,
                        'notification' => [
                            'title' => $title,
                            'body'  => $body,
                        ],
                        'data' => $data,
                    ];

                    if (!$isWeb) {
                        $message['android'] = [
                            'priority' => 'HIGH',
                            'notification' => [
                                'sound'      => 'default',
                                'channel_id' => $channelId,
                            ],
                        ];
                    }

                    if ($isWeb || $adminOnly) {
                        $message['webpush'] = [
                            'headers' => [
                                'Urgency' => 'high',
                                'TTL'     => '3600',
                            ],
                            'notification' => [
                                'title'              => $title,
                                'body'               => $body,
                                'icon'               => $iconUrl,
                                'badge'              => $iconUrl,
                                'dir'                => 'auto',
                                'lang'               => $data['lang'],
                                'tag'                => $tag,
                                'renotify'           => true,
                                'requireInteraction' => $adminOnly,
                            ],
                            'fcm_options' => [
                                'link' => $data['url'],
                            ],
                        ];
                    }

                    $response = Http::timeout($timeout)
                        ->connectTimeout($connectTimeout)
                        ->withToken($accessToken)
                        ->acceptJson()
                        ->post($endpoint, ['message' => $message]);

                    if ($response->successful()) {
                        $sent++;
                        $this->markTokenUsed($token, $targetUserId, $adminOnly);
                        continue;
                    }

                    $failed++;
                    $payload = $response->json();
                    $errorMessage = (string) data_get($payload, 'error.message', $response->body());
                    $statusCode = $response->status();

                    if ($this->isUnregistered($statusCode, $payload)) {
                        $this->markTokenInvalid($token, $errorMessage, $targetUserId);
                    } else {
                        // Record real Firebase rejection in last_error without killing the token row
                        $this->recordTokenError($token, "HTTP {$statusCode}: {$errorMessage}", $targetUserId);
                        Log::error('FCM delivery rejected', [
                            'status'   => $statusCode,
                            'admin'    => $adminOnly,
                            'platform' => $platform,
                            'message'  => $errorMessage,
                        ]);
                    }
                } catch (Throwable $e) {
                    $failed++;
                    $this->recordTokenError($token, $e->getMessage(), $targetUserId);
                    Log::error('FCM token delivery exception', [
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

    /**
     * Strictly returns tokens explicitly marked as admin.
     */
    protected function adminTokens(): array
    {
        if (!Schema::hasTable('fcm_tokens')) {
            return [];
        }

        $hasAdminId    = Schema::hasColumn('fcm_tokens', 'admin_id');
        $hasIsAdmin    = Schema::hasColumn('fcm_tokens', 'is_admin');
        $hasRole       = Schema::hasColumn('fcm_tokens', 'role');
        $hasOwnerScope = Schema::hasColumn('fcm_tokens', 'owner_scope');

        if (!$hasAdminId && !$hasIsAdmin && !$hasRole && !$hasOwnerScope) {
            return [];
        }

        try {
            $query = DB::table('fcm_tokens')
                ->whereNotNull('fcm_token')
                ->where('fcm_token', '<>', '');

            if (Schema::hasColumn('fcm_tokens', 'is_active')) {
                $query->where('is_active', 1);
            }

            $query->where(function ($q) use ($hasAdminId, $hasIsAdmin, $hasRole, $hasOwnerScope) {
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
                    $applied = true;
                }

                if ($hasOwnerScope) {
                    $applied ? $q->orWhere('owner_scope', 'admin') : $q->where('owner_scope', 'admin');
                }
            });

            return $query->pluck('fcm_token')
                ->filter()
                ->unique()
                ->values()
                ->all();
        } catch (Throwable $e) {
            Log::error('Admin FCM token query failed', [
                'error' => $e->getMessage(),
            ]);

            return [];
        }
    }

    private function resolveFirebaseAuth(): array
    {
        $projectId = trim((string) config(
            'firebase.project_id',
            config('services.firebase.project_id', env('FIREBASE_PROJECT_ID', 'mubarak-digital'))
        ));

        $configuredPath = trim((string) config(
            'firebase.credentials',
            config('services.firebase.credentials', env('FIREBASE_CREDENTIALS', ''))
        ));

        $credentialsPath = $this->locateCredentialsFile($configuredPath, $projectId);

        if ($projectId === '' || $credentialsPath === '') {
            Log::error('FCM skipped: project ID or readable Firebase service-account JSON not found.', [
                'project_id' => $projectId,
            ]);
            return [null, null];
        }

        $accessToken = $this->googleAccessToken($credentialsPath);
        if (!$accessToken) {
            return [null, null];
        }

        return [$projectId, $accessToken];
    }

    private function locateCredentialsFile(string $rawPath, string $projectId): string
    {
        $rawPath = trim($rawPath);

        if ($rawPath !== '' && !str_contains($rawPath, 'KEEP_YOUR_EXISTING')) {
            $candidates = [$rawPath];
            if (!str_starts_with($rawPath, '/')) {
                $candidates[] = base_path($rawPath);
            } else {
                $trimmed = ltrim($rawPath, '/');
                $candidates[] = base_path($trimmed);
                if (str_contains($trimmed, '/storage/')) {
                    $candidates[] = base_path(substr($trimmed, strpos($trimmed, '/storage/') + 1));
                }
            }

            foreach ($candidates as $candidate) {
                if ($candidate !== '' && is_file($candidate) && is_readable($candidate)) {
                    return $candidate;
                }
            }
        }

        // Auto-discover readable Admin SDK JSON inside storage/app/firebase/
        $firebaseDir = storage_path('app/firebase');
        $files = is_dir($firebaseDir) ? (glob($firebaseDir . '/*.json') ?: []) : [];
        $fallback = '';

        foreach ($files as $file) {
            if (!is_file($file) || !is_readable($file)) {
                continue;
            }
            $parsed = json_decode((string) @file_get_contents($file), true);
            if (!is_array($parsed) || empty($parsed['client_email']) || empty($parsed['private_key'])) {
                continue;
            }
            if ($projectId !== '' && (($parsed['project_id'] ?? '') === $projectId)) {
                return $file;
            }
            if ($fallback === '') {
                $fallback = $file;
            }
        }

        return $fallback;
    }

    private function googleAccessToken(string $credentialsPath): ?string
    {
        if (!is_readable($credentialsPath)) {
            return null;
        }

        $cacheKey = 'firebase_fcm_oauth_' . sha1(
            $credentialsPath . '|' . (string) @filemtime($credentialsPath)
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
            strtr(base64_encode((string) json_encode($value, JSON_UNESCAPED_SLASHES)), '+/', '-_'),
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
            config('notifications.admin_email_enabled', env('ADMIN_EMAIL_NOTIFICATION_ENABLED', false)),
            FILTER_VALIDATE_BOOLEAN
        )) {
            return;
        }

        $to = trim((string) config('notifications.admin_email', env('ADMIN_NOTIFICATION_EMAIL', '')));
        if (!filter_var($to, FILTER_VALIDATE_EMAIL)) {
            Log::warning('Admin email skipped: invalid email address.');
            return;
        }

        try {
            Mail::raw($body, function ($message) use ($to, $subject) {
                $message->to($to)->subject($subject);
            });
        } catch (Throwable $e) {
            Log::error('Admin email send failed', [
                'error' => $e->getMessage(),
            ]);
        }
    }

    protected function sendAdminTelegram(string $message): void
    {
        $enabled = config('services.telegram.enabled', env('TELEGRAM_NOTIFICATION_ENABLED', false));
        if (!filter_var($enabled, FILTER_VALIDATE_BOOLEAN)) {
            return;
        }

        $token = trim((string) config('services.telegram.bot_token', env('TELEGRAM_BOT_TOKEN', env('ADMIN_TELEGRAM_BOT_TOKEN', ''))));
        $chatId = trim((string) config('services.telegram.chat_id', env('TELEGRAM_ADMIN_CHAT_ID', env('ADMIN_TELEGRAM_CHAT_ID', ''))));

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
            Log::error('Admin Telegram send failed', [
                'error' => $e->getMessage(),
            ]);
        }
    }

    private function enrichMultilingualData(array $data, string $title, string $body, string $defaultUrl): array
    {
        $data = $this->stringifyData($data);
        $data['url'] = $this->normalizeUrl($data['url'] ?? $defaultUrl);
        $data['title'] = $title;
        $data['body'] = $body;
        $data['site_name'] = trim((string) config('firebase.site_name', env('APP_NAME', 'মোবারক টেলিকম')));
        $data['lang'] = trim((string) ($data['lang'] ?? config('firebase.default_locale', app()->getLocale() ?: 'bn')));
        $data['dir'] = 'auto';

        return $data;
    }

    private function resolveIconUrl(): string
    {
        $base = rtrim((string) config('app.url', 'https://demo5.mubkbd.top'), '/');
        $raw = trim((string) config('firebase.web.icon_path', 'favicon.ico'));
        if ($raw === '') {
            return $base . '/favicon.ico';
        }
        if (str_starts_with($raw, 'https://') || str_starts_with($raw, 'http://')) {
            return $raw;
        }
        return $base . '/' . ltrim($raw, '/');
    }

    private function normalizeUrl(string $url): string
    {
        $url = trim($url);
        $base = rtrim((string) config('app.url', 'https://demo5.mubkbd.top'), '/');

        if ($url === '') {
            return $base . '/user/dashboard';
        }
        if (str_starts_with($url, 'https://')) {
            return $url;
        }
        if (str_starts_with($url, '/') && !str_starts_with($url, '//')) {
            return $base . $url;
        }

        return $base . '/user/dashboard';
    }

    private function toArray(array|object $value): array
    {
        if (is_array($value)) {
            return $value;
        }
        if (method_exists($value, 'toArray')) {
            return (array) $value->toArray();
        }
        return (array) $value;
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

        $details = is_array($payload) ? (string) json_encode($payload) : (string) $payload;

        return str_contains($details, 'UNREGISTERED')
            || str_contains($details, 'NOT_FOUND')
            || str_contains($details, 'Requested entity was not found');
    }

    private function markTokenUsed(string $token, ?int $targetUserId = null, bool $adminOnly = false): void
    {
        try {
            if (!Schema::hasTable('fcm_tokens')) {
                return;
            }

            $query = DB::table('fcm_tokens')->where('fcm_token', $token);

            if ($targetUserId !== null && $targetUserId > 0) {
                $query->where('user_id', $targetUserId);
            } elseif ($adminOnly) {
                $hasAdminId    = Schema::hasColumn('fcm_tokens', 'admin_id');
                $hasIsAdmin    = Schema::hasColumn('fcm_tokens', 'is_admin');
                $hasRole       = Schema::hasColumn('fcm_tokens', 'role');
                $hasOwnerScope = Schema::hasColumn('fcm_tokens', 'owner_scope');

                if (!$hasAdminId && !$hasIsAdmin && !$hasRole && !$hasOwnerScope) {
                    return;
                }
                $query->where(function ($q) use ($hasAdminId, $hasIsAdmin, $hasRole, $hasOwnerScope) {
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
                        $applied = true;
                    }
                    if ($hasOwnerScope) {
                        $applied ? $q->orWhere('owner_scope', 'admin') : $q->where('owner_scope', 'admin');
                    }
                });
            }

            if (Schema::hasColumn('fcm_tokens', 'is_active')) {
                $query->where('is_active', 1);
            }

            $updates = [];
            if (Schema::hasColumn('fcm_tokens', 'last_error')) {
                $updates['last_error'] = null;
            }
            if (Schema::hasColumn('fcm_tokens', 'last_used_at')) {
                $updates['last_used_at'] = now();
            }
            if (Schema::hasColumn('fcm_tokens', 'updated_at')) {
                $updates['updated_at'] = now();
            }

            if (!empty($updates)) {
                $query->update($updates);
            }
        } catch (Throwable) {
            // Ignore secondary bookkeeping errors.
        }
    }

    private function recordTokenError(string $token, string $error, ?int $targetUserId = null): void
    {
        try {
            if (!Schema::hasTable('fcm_tokens') || !Schema::hasColumn('fcm_tokens', 'last_error')) {
                return;
            }

            $query = DB::table('fcm_tokens')->where('fcm_token', $token);
            if ($targetUserId !== null && $targetUserId > 0) {
                $query->where('user_id', $targetUserId);
            }

            $updates = ['last_error' => mb_substr($error, 0, 1000)];
            if (Schema::hasColumn('fcm_tokens', 'updated_at')) {
                $updates['updated_at'] = now();
            }

            $query->update($updates);
        } catch (Throwable) {
            // Ignore secondary bookkeeping errors.
        }
    }

    private function markTokenInvalid(string $token, string $error, ?int $targetUserId = null): void
    {
        try {
            if (!Schema::hasTable('fcm_tokens')) {
                return;
            }

            $query = DB::table('fcm_tokens')->where('fcm_token', $token);
            if ($targetUserId !== null && $targetUserId > 0) {
                $query->where('user_id', $targetUserId);
            }

            $updates = [];
            if (Schema::hasColumn('fcm_tokens', 'is_active')) {
                $updates['is_active'] = 0;
            }
            if (Schema::hasColumn('fcm_tokens', 'last_error')) {
                $updates['last_error'] = mb_substr($error, 0, 1000);
            }
            if (Schema::hasColumn('fcm_tokens', 'updated_at')) {
                $updates['updated_at'] = now();
            }

            if (!empty($updates)) {
                $query->update($updates);
            }
        } catch (Throwable $e) {
            Log::error('Failed to deactivate invalid FCM token', [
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
                '/admin/pending-requests/drive-offer',
            ],
            'regular', 'regular_pack', 'regular_offer' => [
                'নতুন রেগুলার অফার রিকোয়েস্ট' . $suffix,
                '/admin/pending-requests/regular-pack',
            ],
            'internet', 'internet_pack' => [
                'নতুন ইন্টারনেট প্যাক রিকোয়েস্ট' . $suffix,
                '/admin/pending-requests/internet-pack',
            ],
            'voice', 'minute', 'voice_pack' => [
                'নতুন ভয়েস/মিনিট প্যাক রিকোয়েস্ট' . $suffix,
                '/admin/pending-requests/voice-pack',
            ],
            'sms', 'sms_pack' => [
                'নতুন SMS প্যাক রিকোয়েস্ট' . $suffix,
                '/admin/pending-requests/sms-pack',
            ],
            'recharge', 'topup', 'flexiload' => [
                'নতুন ফ্লেক্সিলোড রিকোয়েস্ট' . $suffix,
                '/admin/pending-requests/flexiload',
            ],
            'bill', 'paybill', 'pay_bill' => [
                'নতুন বিল পেমেন্ট রিকোয়েস্ট' . $suffix,
                '/admin/pending-requests/pay-bill',
            ],
            'mfs', 'mobile_banking', 'bkash', 'nagad', 'rocket' => [
                'নতুন মোবাইল ব্যাংকিং রিকোয়েস্ট' . $suffix,
                '/admin/pending-requests/mobile-banking',
            ],
            'add_money', 'deposit', 'balance' => [
                'নতুন Add Money রিকোয়েস্ট' . $suffix,
                '/admin/pending-requests/add-money',
            ],
            'withdraw', 'payout' => [
                'নতুন Withdraw রিকোয়েস্ট' . $suffix,
                '/admin/pending-requests',
            ],
            'registration', 'register', 'signup' => [
                'নতুন ইউজার রেজিস্ট্রেশন' . $suffix,
                '/admin/pending-requests/registrations',
            ],
            default => [
                'নতুন ইউজার রিকোয়েস্ট' . $suffix,
                '/admin/pending-requests',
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
            ['failed', 'cancelled', 'canceled', 'rejected', 'declined', 'error'],
            true
        );
    }

    private function pushEnabled(): bool
    {
        $firebaseEnabled = config('firebase.enabled', config('services.firebase.enabled'));
        if ($firebaseEnabled !== null) {
            return filter_var($firebaseEnabled, FILTER_VALIDATE_BOOLEAN);
        }

        $pushFlag = filter_var(env('PUSH_NOTIFICATION_ENABLED', false), FILTER_VALIDATE_BOOLEAN);
        $fcmFlag = filter_var(env('FIREBASE_MESSAGING_ENABLED', false), FILTER_VALIDATE_BOOLEAN);

        return $pushFlag && $fcmFlag;
    }
}