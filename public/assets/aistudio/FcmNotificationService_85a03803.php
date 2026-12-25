<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class FcmNotificationService
{
    private ?string $credentialsPath;
    private ?string $projectId;
    private bool $enabled;
    private int $timeout;

    public function __construct()
    {
        $firebaseCfg = config('firebase', []);
        $servicesCfg = config('services.firebase', []);

        $this->credentialsPath = $firebaseCfg['credentials']
            ?? $servicesCfg['credentials']
            ?? env('FIREBASE_CREDENTIALS');

        $this->projectId = $firebaseCfg['project_id']
            ?? $servicesCfg['project_id']
            ?? env('FIREBASE_PROJECT_ID');

        $this->enabled = (bool) (
            $firebaseCfg['enabled']
            ?? $servicesCfg['enabled']
            ?? false
        );

        $this->timeout = (int) ($firebaseCfg['timeout'] ?? 15);
    }

    private function getAccessToken(): ?string
    {
        if (!$this->enabled) {
            return null;
        }

        if (!$this->credentialsPath || !is_file($this->credentialsPath)) {
            Log::error('FCM: credentials file missing at ' . ($this->credentialsPath ?? 'null'));
            return null;
        }

        $cacheKey = 'fcm_access_token_' . md5($this->credentialsPath);

        return Cache::remember($cacheKey, 3300, function () {
            $credentials = json_decode(file_get_contents($this->credentialsPath), true);
            if (
                empty($credentials['client_email']) ||
                empty($credentials['private_key']) ||
                empty($credentials['token_uri'])
            ) {
                Log::error('FCM: invalid service account JSON structure');
                return null;
            }

            $now = time();
            $b64Url = fn(string $data) => rtrim(strtr(base64_encode($data), '+/', '-_'), '=');

            $header = $b64Url(json_encode(['alg' => 'RS256', 'typ' => 'JWT']));
            $payload = $b64Url(json_encode([
                'iss'   => $credentials['client_email'],
                'scope' => 'https://www.googleapis.com/auth/firebase.messaging',
                'aud'   => $credentials['token_uri'],
                'iat'   => $now,
                'exp'   => $now + 3600,
            ]));

            $signature = '';
            if (!openssl_sign($header . '.' . $payload, $signature, $credentials['private_key'], OPENSSL_ALGO_SHA256)) {
                Log::error('FCM: openssl_sign failed');
                return null;
            }

            $jwt = $header . '.' . $payload . '.' . $b64Url($signature);

            $response = Http::asForm()
                ->timeout($this->timeout)
                ->post($credentials['token_uri'], [
                    'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
                    'assertion'  => $jwt,
                ]);

            if (!$response->successful()) {
                Log::error('FCM: token exchange failed: ' . $response->body());
                return null;
            }

            return $response->json('access_token');
        });
    }

    public function sendToTokens(array $tokens, string $title, string $body, ?string $url = null): array
    {
        $tokens = array_values(array_unique(array_filter($tokens)));

        if (!$this->enabled || empty($tokens)) {
            return ['sent' => 0, 'failed' => 0, 'skipped' => true];
        }

        $accessToken = $this->getAccessToken();
        $projectId = $this->projectId;

        if (!$accessToken || !$projectId) {
            return ['sent' => 0, 'failed' => count($tokens)];
        }

        $endpoint = "https://fcm.googleapis.com/v1/projects/{$projectId}/messages:send";
        $sent = 0;
        $failed = 0;

        foreach ($tokens as $token) {
            $response = Http::timeout($this->timeout)
                ->withToken($accessToken)
                ->post($endpoint, [
                    'message' => [
                        'token'        => $token,
                        'notification' => ['title' => $title, 'body' => $body],
                        'android'      => [
                            'priority'     => 'HIGH',
                            'notification' => ['sound' => 'default', 'channel_id' => 'default'],
                        ],
                        'data'         => ['url' => $url ?? url('/')],
                    ],
                ]);

            if ($response->successful()) {
                $sent++;
                DB::table('fcm_tokens')
                    ->where('fcm_token', $token)
                    ->update([
                        'is_active'    => 1,
                        'last_error'   => null,
                        'last_used_at' => now(),
                        'updated_at'   => now(),
                    ]);
                continue;
            }

            $failed++;
            $raw = $response->body();
            Log::warning("FCM failed for token: {$raw}");

            $updateData = [
                'last_error' => mb_substr($raw, 0, 1000),
                'updated_at' => now(),
            ];

            if (str_contains($raw, 'UNREGISTERED') || str_contains($raw, 'INVALID_ARGUMENT')) {
                $updateData['is_active'] = 0;
            }

            DB::table('fcm_tokens')
                ->where('fcm_token', $token)
                ->update($updateData);
        }

        return ['sent' => $sent, 'failed' => $failed];
    }
}
