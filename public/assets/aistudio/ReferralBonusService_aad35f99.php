<?php

namespace App\Services;

use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Throwable;

class ReferralBonusService
{
    public const TZ = 'Asia/Dhaka';

    public function nowBd(): Carbon
    {
        return Carbon::now(self::TZ);
    }

    /**
     * Find active referrer user row by referral code (checks referral_code, ref_code, username).
     */
    public function findReferrerByCode(string $rawCode): ?object
    {
        $code = strtoupper(trim($rawCode));
        if ($code === '') {
            return null;
        }

        $query = DB::table('users');
        $matched = false;

        foreach (['referral_code', 'ref_code', 'sponsor_code'] as $col) {
            if (Schema::hasColumn('users', $col)) {
                if (!$matched) {
                    $query->whereRaw("UPPER({$col}) = ?", [$code]);
                    $matched = true;
                } else {
                    $query->orWhereRaw("UPPER({$col}) = ?", [$code]);
                }
            }
        }

        if (!$matched) {
            return null;
        }

        return $query->first();
    }

    /**
     * Ensure a user has a unique uppercase referral code and return it.
     */
    public function ensureReferralCode(int $userId, ?string $username = null): string
    {
        $col = Schema::hasColumn('users', 'referral_code')
            ? 'referral_code'
            : (Schema::hasColumn('users', 'ref_code') ? 'ref_code' : null);

        if (!$col) {
            return 'REF' . $userId;
        }

        $existing = trim((string) DB::table('users')->where('id', $userId)->value($col));
        if ($existing !== '') {
            return $existing;
        }

        $prefix = strtoupper(preg_replace('/[^A-Z0-9]/i', '', (string) $username));
        $prefix = substr($prefix !== '' ? $prefix : 'MUBK', 0, 5);

        for ($i = 0; $i < 10; $i++) {
            $candidate = $prefix . strtoupper(Str::random(4));
            if (!DB::table('users')->where($col, $candidate)->exists()) {
                DB::table('users')->where('id', $userId)->update([
                    $col         => $candidate,
                    'updated_at' => $this->nowBd()->toDateTimeString(),
                ]);
                return $candidate;
            }
        }

        $fallback = 'MUB' . $userId . strtoupper(Str::random(2));
        DB::table('users')->where('id', $userId)->update([
            $col         => $fallback,
            'updated_at' => $this->nowBd()->toDateTimeString(),
        ]);

        return $fallback;
    }

    /**
     * Notify referrer via direct FCM HTTP v1 when a new user registers using their referral code.
     */
    public function notifyReferrerOnSignup(int $referrerId, int $newUserId, ?string $newUserName = null): void
    {
        if ($referrerId <= 0 || $referrerId === $newUserId) {
            return;
        }

        $totalActive = $this->countActiveReferrals($referrerId);
        $nowBd       = $this->nowBd();
        $label       = trim((string) $newUserName);

        $body = $label !== ''
            ? sprintf('A new user (%s) joined using your referral code. Active referrals: %d.', $label, $totalActive)
            : sprintf('A new user joined using your referral code. Active referrals: %d.', $totalActive);

        $this->sendFcmV1ToUser(
            $referrerId,
            'New Referral Joined',
            $body,
            [
                'type'             => 'referral_joined',
                'referred_user_id' => (string) $newUserId,
                'active_referrals' => (string) $totalActive,
                'timezone'         => self::TZ,
                'timestamp_bd'     => $nowBd->format('d M Y, h:i A') . ' BST',
            ],
            url('/user/referral')
        );
    }

    /**
     * Automatically credit referral bonus to referrer when a referred user adds money.
     * Strictly idempotent (unique event_type + source_trx_id + referrer_id) and pushes AFTER commit.
     */
    public function rewardReferrerOnAddMoney(int $referredUserId, float $depositAmount, string $sourceTrxId): ?array
    {
        $sourceTrxId   = trim($sourceTrxId);
        $depositAmount = round($depositAmount, 2);

        if ($referredUserId <= 0 || $depositAmount <= 0 || $sourceTrxId === '') {
            return null;
        }

        if (!Schema::hasColumn('users', 'referred_by') || !Schema::hasTable('referral_bonuses')) {
            return null;
        }

        $settings = $this->loadSettings();
        if (($settings['enabled'] ?? '1') !== '1') {
            return null;
        }

        $minAddMoney = (float) ($settings['min_add_money'] ?? 0);
        if ($depositAmount < $minAddMoney) {
            return null;
        }

        $referredUser = DB::table('users')->where('id', $referredUserId)->first();
        if (!$referredUser || empty($referredUser->referred_by)) {
            return null;
        }

        $referrerId = (int) $referredUser->referred_by;
        if ($referrerId <= 0 || $referrerId === $referredUserId) {
            return null;
        }

        $mode = strtolower((string) ($settings['mode'] ?? 'first_only'));
        $nowBd = $this->nowBd();
        $trxId = 'RFB' . $nowBd->format('ymdHis') . strtoupper(Str::random(4));
        $pushData = null;

        try {
            DB::transaction(function () use (
                $referrerId,
                $referredUserId,
                $referredUser,
                $depositAmount,
                $sourceTrxId,
                $mode,
                $settings,
                $trxId,
                $nowBd,
                &$pushData
            ) {
                // Idempotency: prevent duplicate bonus for the exact same add-money TrxID
                $alreadyForSource = DB::table('referral_bonuses')
                    ->where('event_type', 'add_money')
                    ->where('source_trx_id', $sourceTrxId)
                    ->where('referrer_id', $referrerId)
                    ->exists();

                if ($alreadyForSource) {
                    return;
                }

                if ($mode === 'first_only') {
                    $alreadyRewardedUser = DB::table('referral_bonuses')
                        ->where('event_type', 'add_money')
                        ->where('referrer_id', $referrerId)
                        ->where('referred_user_id', $referredUserId)
                        ->where('status', 'credited')
                        ->exists();

                    if ($alreadyRewardedUser) {
                        return;
                    }
                }

                // Lock referrer row atomically via raw query builder
                $lockedReferrer = DB::table('users')
                    ->where('id', $referrerId)
                    ->lockForUpdate()
                    ->first();

                if (!$lockedReferrer) {
                    return;
                }

                $bonus = $this->calculateBonusAmount($referredUser, $depositAmount, $settings);
                if ($bonus <= 0) {
                    return;
                }

                $beforeBal = round((float) ($lockedReferrer->balance ?? 0), 2);
                $afterBal  = round($beforeBal + $bonus, 2);

                DB::table('users')
                    ->where('id', $referrerId)
                    ->update([
                        'balance'    => DB::raw('ROUND(balance + ' . number_format($bonus, 2, '.', '') . ', 2)'),
                        'updated_at' => $nowBd->toDateTimeString(),
                    ]);

                DB::table('referral_bonuses')->insert([
                    'trx_id'           => $trxId,
                    'referrer_id'      => $referrerId,
                    'referred_user_id' => $referredUserId,
                    'event_type'       => 'add_money',
                    'source_trx_id'    => $sourceTrxId,
                    'deposit_amount'   => $depositAmount,
                    'bonus_amount'     => $bonus,
                    'before_balance'   => $beforeBal,
                    'after_balance'    => $afterBal,
                    'status'           => 'credited',
                    'note'             => sprintf('Referral bonus from deposit %s (BDT %.2f)', $sourceTrxId, $depositAmount),
                    'created_at'       => $nowBd->toDateTimeString(),
                    'updated_at'       => $nowBd->toDateTimeString(),
                ]);

                $this->logWalletAudit($referrerId, $trxId, $bonus, $beforeBal, $afterBal, $sourceTrxId, $nowBd);

                $pushData = [
                    'referrer_id'   => $referrerId,
                    'trx_id'        => $trxId,
                    'source_trx_id' => $sourceTrxId,
                    'bonus'         => number_format($bonus, 2, '.', ''),
                    'deposit'       => number_format($depositAmount, 2, '.', ''),
                    'after_balance' => number_format($afterBal, 2, '.', ''),
                    'bd_time'       => $nowBd->format('d M Y, h:i A') . ' BST',
                ];
            });
        } catch (Throwable $e) {
            Log::error('ReferralBonusService reward failed', [
                'referrer_id'      => $referrerId,
                'referred_user_id' => $referredUserId,
                'source_trx_id'    => $sourceTrxId,
                'error'            => $e->getMessage(),
            ]);
            return null;
        }

        if ($pushData) {
            $this->sendFcmV1ToUser(
                $pushData['referrer_id'],
                'Referral Bonus Credited',
                sprintf(
                    'BDT %s has been added to your Main Balance from a referral deposit (BDT %s). New Balance: BDT %s. TrxID: %s',
                    $pushData['bonus'],
                    $pushData['deposit'],
                    $pushData['after_balance'],
                    $pushData['trx_id']
                ),
                [
                    'type'          => 'referral_bonus',
                    'trx_id'        => $pushData['trx_id'],
                    'source_trx_id' => $pushData['source_trx_id'],
                    'bonus'         => $pushData['bonus'],
                    'after_balance' => $pushData['after_balance'],
                    'timezone'      => self::TZ,
                    'timestamp_bd'  => $pushData['bd_time'],
                ],
                url('/user/referral')
            );
        }

        return $pushData;
    }

    public function countActiveReferrals(int $referrerId): int
    {
        if (!Schema::hasColumn('users', 'referred_by')) {
            return 0;
        }

        $q = DB::table('users')->where('referred_by', $referrerId);
        if (Schema::hasColumn('users', 'status')) {
            $q->whereRaw('LOWER(status) = ?', ['active']);
        } elseif (Schema::hasColumn('users', 'is_active')) {
            $q->where('is_active', 1);
        }

        return (int) $q->count();
    }

    private function calculateBonusAmount(object $referredUser, float $depositAmount, array $settings): float
    {
        $type = strtolower((string) ($settings['type'] ?? 'fixed'));

        if ($type === 'percent') {
            $percent = max(0.0, (float) ($settings['percent'] ?? 0));
            return round(($depositAmount * $percent) / 100, 2);
        }

        // Priority 1: reseller_levels.referral_bonus for the referred user's level
        if (
            Schema::hasTable('reseller_levels')
            && !empty($referredUser->reseller_level_id)
            && Schema::hasColumn('reseller_levels', 'referral_bonus')
        ) {
            $levelBonus = DB::table('reseller_levels')
                ->where('id', $referredUser->reseller_level_id)
                ->value('referral_bonus');

            if ($levelBonus !== null && (float) $levelBonus > 0) {
                return round((float) $levelBonus, 2);
            }
        }

        // Priority 2: fallback site_settings.referral_bonus_amount
        return max(0.0, round((float) ($settings['amount'] ?? 0), 2));
    }

    private function loadSettings(): array
    {
        $defaults = [
            'enabled'       => '1',
            'mode'          => 'first_only',
            'type'          => 'fixed',
            'amount'        => '20.00',
            'percent'       => '1.00',
            'min_add_money' => '100.00',
        ];

        if (!Schema::hasTable('site_settings')) {
            return $defaults;
        }

        if (Schema::hasColumn('site_settings', 'setting_key') && Schema::hasColumn('site_settings', 'setting_value')) {
            $pairs = DB::table('site_settings')
                ->whereIn('setting_key', [
                    'referral_bonus_enabled',
                    'referral_bonus_mode',
                    'referral_bonus_type',
                    'referral_bonus_amount',
                    'referral_bonus_percent',
                    'referral_min_add_money',
                ])
                ->pluck('setting_value', 'setting_key');

            return [
                'enabled'       => (string) ($pairs['referral_bonus_enabled'] ?? $defaults['enabled']),
                'mode'          => (string) ($pairs['referral_bonus_mode'] ?? $defaults['mode']),
                'type'          => (string) ($pairs['referral_bonus_type'] ?? $defaults['type']),
                'amount'        => (string) ($pairs['referral_bonus_amount'] ?? $defaults['amount']),
                'percent'       => (string) ($pairs['referral_bonus_percent'] ?? $defaults['percent']),
                'min_add_money' => (string) ($pairs['referral_min_add_money'] ?? $defaults['min_add_money']),
            ];
        }

        return $defaults;
    }

    private function logWalletAudit(
        int $userId,
        string $trxId,
        float $bonus,
        float $beforeBal,
        float $afterBal,
        string $sourceTrxId,
        Carbon $nowBd
    ): void {
        $note = "Referral Bonus (Deposit TrxID: {$sourceTrxId})";

        foreach (['wallet_ledgers', 'wallet_transactions'] as $table) {
            try {
                if (!Schema::hasTable($table)) {
                    continue;
                }
                $row = [
                    'user_id'        => $userId,
                    'wallet'         => 'main',
                    'wallet_type'    => 'main',
                    'type'           => 'credit',
                    'action'         => 'referral_bonus',
                    'trx_id'         => $trxId,
                    'amount'         => $bonus,
                    'before_balance' => $beforeBal,
                    'after_balance'  => $afterBal,
                    'description'    => $note,
                    'note'           => $note,
                    'created_at'     => $nowBd->toDateTimeString(),
                    'updated_at'     => $nowBd->toDateTimeString(),
                ];
                $filtered = [];
                foreach ($row as $col => $val) {
                    if (Schema::hasColumn($table, $col)) {
                        $filtered[$col] = $val;
                    }
                }
                if (!empty($filtered)) {
                    DB::table($table)->insert($filtered);
                }
            } catch (Throwable $e) {
                Log::warning("ReferralBonus {$table} log skipped: " . $e->getMessage());
            }
        }
    }

    /**
     * Direct FCM HTTP v1 push notification (zero DB notification table writes).
     */
    private function sendFcmV1ToUser(int $userId, string $title, string $body, array $meta, string $targetUrl): void
    {
        try {
            if (!Schema::hasTable('fcm_tokens')) {
                return;
            }

            $tokenCol = Schema::hasColumn('fcm_tokens', 'fcm_token')
                ? 'fcm_token'
                : (Schema::hasColumn('fcm_tokens', 'token') ? 'token' : null);

            if (!$tokenCol) {
                return;
            }

            $q = DB::table('fcm_tokens')->where('user_id', $userId);
            if (Schema::hasColumn('fcm_tokens', 'is_active')) {
                $q->where('is_active', 1);
            }
            $tokens = $q->pluck($tokenCol)->filter()->unique()->values()->all();
            if (empty($tokens)) {
                return;
            }

            $creds = $this->loadFirebaseCredentials();
            if (!$creds) {
                return;
            }

            $auth = $this->getFirebaseAccessToken($creds);
            if (!$auth) {
                return;
            }

            $projectId = trim((string) (config('services.firebase.project_id') ?? env('FIREBASE_PROJECT_ID', ''))) ?: (string) $creds['project_id'];
            $endpoint  = "https://fcm.googleapis.com/v1/projects/{$projectId}/messages:send";

            $data = [
                'title'   => $title,
                'body'    => $body,
                'message' => $body,
                'url'     => $targetUrl,
                'link'    => $targetUrl,
            ];
            foreach ($meta as $k => $v) {
                if ($v !== null) {
                    $data[(string) $k] = is_scalar($v) ? (string) $v : (string) json_encode($v, JSON_UNESCAPED_UNICODE);
                }
            }

            foreach ($tokens as $token) {
                $res = Http::timeout(8)
                    ->withToken($auth['token'])
                    ->acceptJson()
                    ->post($endpoint, [
                        'message' => [
                            'token'        => $token,
                            'notification' => ['title' => $title, 'body' => $body],
                            'data'         => $data,
                            'android'      => [
                                'priority'     => 'HIGH',
                                'notification' => [
                                    'channel_id' => 'mubk_alerts',
                                    'sound'      => 'default',
                                    'title'      => $title,
                                    'body'       => $body,
                                ],
                            ],
                        ],
                    ]);

                if ($res->successful()) {
                    continue;
                }

                $status = $res->status();
                if ($status === 401) {
                    Cache::forget($auth['cache_key']);
                }
                if ($status === 404 || str_contains($res->body(), 'UNREGISTERED') || str_contains($res->body(), 'NOT_FOUND')) {
                    if (Schema::hasColumn('fcm_tokens', 'is_active')) {
                        DB::table('fcm_tokens')->where($tokenCol, $token)->update(['is_active' => 0]);
                    }
                }
            }
        } catch (Throwable $e) {
            Log::warning('Referral FCM v1 push skipped: ' . $e->getMessage());
        }
    }

    private function loadFirebaseCredentials(): ?array
    {
        $candidates = [];
        $envPath = trim((string) (config('services.firebase.credentials') ?? env('FIREBASE_CREDENTIALS', '')), " \t\n\r\0\x0B\"'");
        if ($envPath !== '') {
            $candidates[] = str_starts_with($envPath, '/') ? $envPath : base_path($envPath);
        }

        $firebaseDir = storage_path('app/firebase');
        if (@is_dir($firebaseDir)) {
            foreach ((array) (@glob($firebaseDir . '/*.json') ?: []) as $file) {
                $candidates[] = $file;
            }
        }

        foreach (array_unique($candidates) as $path) {
            if (!@is_file($path) || !@is_readable($path)) {
                continue;
            }
            $decoded = json_decode((string) @file_get_contents($path), true);
            if (is_array($decoded) && !empty($decoded['client_email']) && !empty($decoded['private_key']) && !empty($decoded['project_id'])) {
                return $decoded;
            }
        }

        return null;
    }

    private function getFirebaseAccessToken(array $credentials): ?array
    {
        $clientEmail = (string) $credentials['client_email'];
        $privateKey  = (string) $credentials['private_key'];
        $tokenUri    = (string) ($credentials['token_uri'] ?? 'https://oauth2.googleapis.com/token');
        $cacheKey    = 'fcm_v1_oauth_token_' . sha1($clientEmail . '|' . (string) $credentials['project_id']);

        if ($cached = Cache::get($cacheKey)) {
            return ['token' => $cached, 'cache_key' => $cacheKey];
        }

        $now = time();
        $b64 = static fn (string $v): string => rtrim(strtr(base64_encode($v), '+/', '-_'), '=');
        $unsigned = $b64((string) json_encode(['alg' => 'RS256', 'typ' => 'JWT'])) . '.' .
            $b64((string) json_encode([
                'iss'   => $clientEmail,
                'scope' => 'https://www.googleapis.com/auth/firebase.messaging',
                'aud'   => $tokenUri,
                'iat'   => $now,
                'exp'   => $now + 3600,
            ]));

        $signature = '';
        if (!openssl_sign($unsigned, $signature, $privateKey, OPENSSL_ALGO_SHA256)) {
            return null;
        }

        $res = Http::asForm()->timeout(8)->post($tokenUri, [
            'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
            'assertion'  => $unsigned . '.' . $b64($signature),
        ]);

        if (!$res->successful()) {
            return null;
        }

        $token = (string) ($res->json('access_token') ?? '');
        if ($token === '') {
            return null;
        }

        Cache::put($cacheKey, $token, now()->addMinutes(50));
        return ['token' => $token, 'cache_key' => $cacheKey];
    }
}