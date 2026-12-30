<?php

namespace App\Http\Controllers\User;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

class BkashController extends Controller
{
    public function index(Request $request)
    {
        $user = auth()->user();
        $level = $this->resolveUserLevel($user);
        $rates = $this->resolveLevelRates($level);

        return view('user.mfs.bkash', [
            'user' => $user,
            'siteName' => $this->resolveSiteName(),
            'balance' => $this->resolveUserBalance($user),
            'service' => 'BKASH',
            'serviceLabel' => 'bKash',
            'routePrefix' => 'user.bkash',
            'storeUrl' => Route::has('user.bkash.store') ? route('user.bkash.store') : url('/user/bkash/store'),
            'sendMoneyChargePer1000' => $rates['send_money_charge'],
            'cashOutChargePer1000' => $rates['cash_out_charge'],
            'levelName' => $level->name ?? null,
        ]);
    }

    public function store(Request $request)
    {
        $user = auth()->user();
        if (!$user) {
            return redirect()->route('login')->with('error', 'অনুগ্রহ করে আগে লগইন করুন।');
        }

        $validated = $request->validate([
            'number' => ['required', 'regex:/^01[3-9][0-9]{8}$/'],
            'type' => ['required', 'in:cash_in,cash_out,send_money'],
            'amount' => ['required', 'numeric', 'min:1'],
            'pin' => ['required', 'string', 'min:4', 'max:6'],
        ], [
            'number.required' => 'মোবাইল নম্বর আবশ্যক।',
            'number.regex' => 'সঠিক ১১ ডিজিটের মোবাইল নম্বর দিন।',
            'amount.min' => 'সর্বনিম্ন ৳১ অ্যামাউন্ট হতে হবে।',
            'pin.required' => 'সিকিউরিটি PIN আবশ্যক।',
        ]);

        if (!$this->verifyUserPin($user, (string) $validated['pin'])) {
            return back()->withInput()->with('error', 'আপনার সিকিউরিটি PIN সঠিক নয়।');
        }

        $type = (string) $validated['type'];
        $number = (string) $validated['number'];
        $amount = round((float) $validated['amount'], 2);
        $trxId = 'BKASH-' . now()->format('YmdHis') . '-' . Str::upper(Str::random(5));
        $insertedId = null;
        $charge = 0.0;
        $totalDeduct = 0.0;

        try {
            DB::transaction(function () use ($user, $type, $number, $amount, $trxId, &$insertedId, &$charge, &$totalDeduct) {
                $userRow = DB::table('users')->where('id', $user->id)->lockForUpdate()->first();
                if (!$userRow) {
                    throw new \RuntimeException('ইউজার অ্যাকাউন্ট পাওয়া যায়নি।');
                }

                $level = $this->resolveUserLevel($userRow);
                $rates = $this->resolveLevelRates($level);

                $ratePer1000 = match ($type) {
                    'cash_out' => $rates['cash_out_charge'],
                    'send_money' => $rates['send_money_charge'],
                    default => 0.0,
                };

                $charge = round(($amount / 1000) * $ratePer1000, 2);
                $totalDeduct = round($amount + $charge, 2);

                $balCol = Schema::hasColumn('users', 'balance')
                    ? 'balance'
                    : (Schema::hasColumn('users', 'main_balance') ? 'main_balance' : null);

                if (!$balCol) {
                    throw new \RuntimeException('ব্যালেন্স কলাম পাওয়া যায়নি।');
                }

                $currentBalance = (float) ($userRow->{$balCol} ?? 0);
                if ($currentBalance < $totalDeduct) {
                    throw new \RuntimeException('পর্যাপ্ত ব্যালেন্স নেই। প্রয়োজন ৳' . number_format($totalDeduct, 2));
                }

                DB::table('users')
                    ->where('id', $user->id)
                    ->update([$balCol => round($currentBalance - $totalDeduct, 2)]);

                $insertedId = DB::table('mobile_banking_requests')->insertGetId([
                    'user_id' => $user->id,
                    'service' => 'BKASH',
                    'type' => $type,
                    'number' => $number,
                    'amount' => $amount,
                    'charge' => $charge,
                    'total' => $totalDeduct,
                    'trx_id' => $trxId,
                    'status' => 'pending',
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            });
        } catch (\Throwable $e) {
            return back()->withInput()->with('error', $e->getMessage() ?: 'রিকোয়েস্ট প্রসেস করা যায়নি।');
        }

        // Send push notification to the requesting user's active devices
        $typeLabel = strtoupper(str_replace('_', ' ', $type));
        self::sendPushToUser(
            (int) $user->id,
            'bKash Request Submitted',
            "{$typeLabel} ৳" . number_format($amount, 2) . " ({$number}) পেন্ডিং আছে। TrxID: {$trxId}",
            [
                'event' => 'mfs_request_submitted',
                'request_id' => (string) $insertedId,
                'service' => 'BKASH',
                'type' => $type,
                'status' => 'pending',
                'trx_id' => $trxId,
            ]
        );

        return redirect()
            ->route('user.bkash.index')
            ->with('success', "bKash ({$typeLabel}) রিকোয়েস্ট সফলভাবে জমা হয়েছে। TrxID: {$trxId}");
    }

    /**
     * Call from Admin panel when a bKash request is approved/completed or rejected/cancelled.
     */
    public static function notifyRequestStatus(int $requestId, string $status, ?string $adminNote = null): bool
    {
        if (!Schema::hasTable('mobile_banking_requests')) {
            return false;
        }

        $row = DB::table('mobile_banking_requests')->where('id', $requestId)->first();
        if (!$row || strtoupper((string) ($row->service ?? '')) !== 'BKASH') {
            return false;
        }

        $normalized = strtolower(trim($status));
        $isSuccess = in_array($normalized, ['approved', 'completed', 'success'], true);
        $isCancel = in_array($normalized, ['rejected', 'cancelled', 'canceled', 'failed'], true);

        if (!$isSuccess && !$isCancel) {
            return false;
        }

        $typeLabel = strtoupper(str_replace('_', ' ', (string) ($row->type ?? 'request')));
        $amountFmt = number_format((float) ($row->amount ?? 0), 2);
        $number = (string) ($row->number ?? '');
        $trxId = (string) ($row->trx_id ?? '');

        if ($isSuccess) {
            $title = 'bKash Request Approved';
            $body = "{$typeLabel} ৳{$amountFmt} ({$number}) সফলভাবে সম্পন্ন হয়েছে। TrxID: {$trxId}";
        } else {
            $title = 'bKash Request Cancelled';
            $body = "{$typeLabel} ৳{$amountFmt} ({$number}) বাতিল করা হয়েছে। TrxID: {$trxId}";
            if ($adminNote) {
                $body .= " ({$adminNote})";
            }
        }

        return self::sendPushToUser((int) $row->user_id, $title, $body, [
            'event' => 'mfs_request_status',
            'request_id' => (string) $row->id,
            'service' => 'BKASH',
            'status' => $normalized,
            'trx_id' => $trxId,
        ]);
    }

    public static function sendPushToUser(int $userId, string $title, string $body, array $data = []): bool
    {
        if ($userId <= 0 || !Schema::hasTable('fcm_tokens')) {
            return false;
        }

        $tokens = DB::table('fcm_tokens')
            ->where('user_id', $userId)
            ->where('is_active', 1)
            ->pluck('fcm_token')
            ->map(fn ($t) => trim((string) $t))
            ->filter(fn ($t) => strlen($t) >= 20)
            ->unique()
            ->values()
            ->all();

        if (empty($tokens)) {
            return false;
        }

        $accessToken = self::getFcmAccessToken();
        $projectId = self::resolveFirebaseProjectId();

        if ($accessToken && $projectId) {
            $sentAny = false;
            $endpoint = "https://fcm.googleapis.com/v1/projects/{$projectId}/messages:send";

            foreach ($tokens as $token) {
                try {
                    $stringData = array_map(fn ($v) => (string) $v, array_merge($data, [
                        'title' => $title,
                        'body' => $body,
                    ]));

                    $resp = Http::withToken($accessToken)
                        ->timeout(8)
                        ->post($endpoint, [
                            'message' => [
                                'token' => $token,
                                'notification' => [
                                    'title' => $title,
                                    'body' => $body,
                                ],
                                'data' => $stringData,
                                'android' => [
                                    'priority' => 'HIGH',
                                    'notification' => [
                                        'channel_id' => 'telecom_alerts',
                                        'sound' => 'default',
                                    ],
                                ],
                            ],
                        ]);

                    if ($resp->successful()) {
                        $sentAny = true;
                    } else {
                        $errCode = data_get($resp->json(), 'error.details.0.errorCode');
                        if (in_array($errCode, ['UNREGISTERED', 'INVALID_ARGUMENT'], true)) {
                            DB::table('fcm_tokens')
                                ->where('fcm_token', $token)
                                ->update(['is_active' => 0, 'last_error' => $errCode, 'updated_at' => now()]);
                        }
                    }
                } catch (\Throwable $e) {
                    Log::warning('FCM v1 send failed', ['user_id' => $userId, 'error' => $e->getMessage()]);
                }
            }
            return $sentAny;
        }

        // Legacy server key fallback (if configured)
        $legacyKey = trim((string) (config('services.fcm.server_key') ?: env('FCM_SERVER_KEY', '')));
        if ($legacyKey !== '') {
            try {
                $resp = Http::withHeaders([
                    'Authorization' => 'key=' . $legacyKey,
                    'Content-Type' => 'application/json',
                ])->timeout(8)->post('https://fcm.googleapis.com/fcm/send', [
                    'registration_ids' => $tokens,
                    'priority' => 'high',
                    'notification' => ['title' => $title, 'body' => $body, 'sound' => 'default'],
                    'data' => $data,
                ]);
                return $resp->successful();
            } catch (\Throwable $e) {
                Log::warning('FCM legacy send failed', ['user_id' => $userId, 'error' => $e->getMessage()]);
            }
        }

        return false;
    }

    private static function resolveFirebaseProjectId(): ?string
    {
        $envProject = trim((string) (config('services.fcm.project_id') ?: env('FIREBASE_PROJECT_ID', '')));
        if ($envProject !== '') {
            return $envProject;
        }
        $json = self::loadServiceAccountJson();
        return isset($json['project_id']) ? (string) $json['project_id'] : null;
    }

    private static function loadServiceAccountJson(): ?array
    {
        $path = trim((string) (config('services.fcm.credentials') ?: env('FIREBASE_CREDENTIALS', storage_path('app/firebase-service-account.json'))));
        if ($path === '' || !is_file($path)) {
            return null;
        }
        $decoded = json_decode((string) file_get_contents($path), true);
        return is_array($decoded) ? $decoded : null;
    }

    private static function getFcmAccessToken(): ?string
    {
        return Cache::remember('demo5_fcm_v1_access_token', 3300, function () {
            $sa = self::loadServiceAccountJson();
            if (!$sa || empty($sa['client_email']) || empty($sa['private_key'])) {
                return null;
            }

            $now = time();
            $header = self::base64UrlEncode(json_encode(['alg' => 'RS256', 'typ' => 'JWT']));
            $claim = self::base64UrlEncode(json_encode([
                'iss' => $sa['client_email'],
                'scope' => 'https://www.googleapis.com/auth/firebase.messaging',
                'aud' => 'https://oauth2.googleapis.com/token',
                'iat' => $now,
                'exp' => $now + 3600,
            ]));

            $signingInput = $header . '.' . $claim;
            $signature = '';
            $keyOk = openssl_sign($signingInput, $signature, $sa['private_key'], OPENSSL_ALGO_SHA256);
            if (!$keyOk) {
                return null;
            }

            $jwt = $signingInput . '.' . self::base64UrlEncode($signature);

            $resp = Http::asForm()->timeout(8)->post('https://oauth2.googleapis.com/token', [
                'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
                'assertion' => $jwt,
            ]);

            return $resp->successful() ? ($resp->json('access_token') ?: null) : null;
        });
    }

    private static function base64UrlEncode(string $data): string
    {
        return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
    }

    private function resolveUserLevel($userRow)
    {
        if (!$userRow || !Schema::hasTable('reseller_levels')) {
            return null;
        }
        $levelId = (int) ($userRow->reseller_level_id ?? 0);
        if ($levelId > 0) {
            $row = DB::table('reseller_levels')->where('id', $levelId)->first();
            if ($row) {
                return $row;
            }
        }
        return DB::table('reseller_levels')
            ->where('status', 1)
            ->orderBy('rank_order', 'asc')
            ->orderBy('id', 'asc')
            ->first();
    }

    private function resolveLevelRates($level): array
    {
        return [
            'send_money_charge' => max(0.0, $level && isset($level->send_money_charge) ? round((float) $level->send_money_charge, 2) : 0.0),
            'cash_out_charge' => max(0.0, $level && isset($level->cash_out_charge) ? round((float) $level->cash_out_charge, 2) : 18.5),
        ];
    }

    private function verifyUserPin($user, string $pin): bool
    {
        $storedPin = (string) ($user->pin ?? '');
        if ($storedPin === '') {
            return true;
        }
        if (Str::startsWith($storedPin, ['$2y$', '$2a$', '$argon2'])) {
            return Hash::check($pin, $storedPin);
        }
        return hash_equals($storedPin, $pin);
    }

    private function resolveUserBalance($user): float
    {
        if (!$user) {
            return 0.0;
        }
        foreach (['balance', 'main_balance', 'wallet_balance'] as $col) {
            if (isset($user->{$col}) && $user->{$col} !== null) {
                return (float) $user->{$col};
            }
        }
        return 0.0;
    }

    private function resolveSiteName(): string
    {
        foreach (['site_settings', 'general_settings', 'settings', 'app_settings', 'system_settings'] as $tbl) {
            try {
                if (!Schema::hasTable($tbl)) {
                    continue;
                }
                $cols = Schema::getColumnListing($tbl);
                foreach (['site_name', 'app_name', 'brand_name', 'company_name', 'title', 'name'] as $col) {
                    if (in_array($col, $cols, true)) {
                        $row = DB::table($tbl)->orderBy('id', 'asc')->first();
                        if ($row && isset($row->{$col}) && trim((string) $row->{$col}) !== '') {
                            return trim((string) $row->{$col});
                        }
                    }
                }
            } catch (\Throwable $e) {
            }
        }
        $fb = trim((string) config('app.name', 'Mubarak Telecom'));
        return ($fb === '' || strtolower($fb) === 'laravel') ? 'Mubarak Telecom' : $fb;
    }
}
