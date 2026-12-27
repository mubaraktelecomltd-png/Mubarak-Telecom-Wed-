<?php

namespace App\Http\Controllers\User;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\NotificationService;
use App\Services\OfferPushNotificationService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

class FlexiloadController extends Controller
{
    private ?int $activeUserId = null;
    private ?int $activeRecordId = null;

    private const QUEUE_TABLE = 'modem_recharge_queue';
    private const FCM_CHANNEL_ID = 'mubk_alerts';

    private const RECHARGE_TABLES = [
        'recharge_requests',
        'recharges',
        'flexiloads',
        'telecom_requests',
        'orders',
    ];

    private const OPERATOR_TABLES = [
        'operators',
        'mobile_operators',
        'telecom_operators',
    ];

    private const MODEM_TABLES = [
        'retailer_sims',
        'modems',
        'modem_devices',
        'sim_gateways',
    ];

    private const GATEWAY_TABLES = [
        'personal_numbers',
        'payment_gateways',
        'mobile_banking_numbers',
    ];

    private const OFFER_TABLES = [
        'offers',
        'drive_offers',
        'regular_offers',
        'packages',
    ];

    private const SETTINGS_TABLES = [
        'site_settings',
        'general_settings',
        'settings',
        'app_settings',
    ];

    private const NOTIFICATION_TABLES = [
        'notifications',
        'website_notifications',
        'user_notifications',
    ];

    private const OPERATOR_ORDER = ['GP', 'RB', 'AT', 'BL', 'TT'];

    private function currentUser(Request $request): ?User
    {
        $user = $request->user('web') ?? Auth::guard('web')->user() ?? $request->user();
        return $user instanceof User ? $user : null;
    }

    private function resolveActiveUserId(): int
    {
        if (!empty($this->activeUserId) && (int) $this->activeUserId > 0) {
            return (int) $this->activeUserId;
        }
        return (int) (auth()->id() ?? 0);
    }

    private function resolveRechargeTable(): ?string
    {
        foreach (self::RECHARGE_TABLES as $table) {
            if (Schema::hasTable($table)) {
                return $table;
            }
        }
        return null;
    }

    private function resolveOperatorTable(): ?string
    {
        foreach (self::OPERATOR_TABLES as $table) {
            if (Schema::hasTable($table)) {
                return $table;
            }
        }
        return null;
    }

    private function readRawBalance(int $userId, float $fallback = 0.0): float
    {
        try {
            $row = DB::table('users')->where('id', $userId)->first();
            if ($row) {
                foreach (['balance', 'main_balance', 'wallet_balance'] as $col) {
                    if (property_exists($row, $col) && $row->{$col} !== null) {
                        return round((float) $row->{$col}, 2);
                    }
                }
            }
        } catch (\Throwable $e) {
            Log::warning('FlexiloadController raw balance read warning: ' . $e->getMessage());
        }
        return round($fallback, 2);
    }

    private function normalizeBdPhone(string $raw): string
    {
        $digits = preg_replace('/\D+/', '', trim($raw));
        if (str_starts_with($digits, '88001') && strlen($digits) === 14) {
            return substr($digits, 3);
        }
        if (str_starts_with($digits, '880') && strlen($digits) === 13) {
            return '0' . substr($digits, 3);
        }
        if (str_starts_with($digits, '88') && strlen($digits) === 13) {
            return substr($digits, 2);
        }
        return $digits;
    }

    private function mapCanonicalOperatorCode(string $rawName, string $rawCode = ''): ?string
    {
        $haystack = strtoupper(trim($rawCode . ' ' . $rawName));

        return match (true) {
            preg_match('/\bGP\b|GRAMEEN/i', $haystack) === 1              => 'GP',
            preg_match('/\bRB\b|\bROBI\b/i', $haystack) === 1             => 'RB',
            preg_match('/\bAT\b|AIRTEL/i', $haystack) === 1               => 'AT',
            preg_match('/\bBL\b|BANGLALINK/i', $haystack) === 1           => 'BL',
            preg_match('/\bTT\b|TELETALK/i', $haystack) === 1             => 'TT',
            default                                                       => null,
        };
    }

    private function normalizeOperator(string $input, string $phone): array
    {
        $val = strtolower(trim($input));
        $map = [
            'gp'           => ['code' => 'GP', 'slug' => 'gp',         'name' => 'Grameenphone'],
            'grameenphone' => ['code' => 'GP', 'slug' => 'gp',         'name' => 'Grameenphone'],
            'rb'           => ['code' => 'RB', 'slug' => 'robi',       'name' => 'Robi'],
            'robi'         => ['code' => 'RB', 'slug' => 'robi',       'name' => 'Robi'],
            'at'           => ['code' => 'AT', 'slug' => 'airtel',     'name' => 'Airtel'],
            'airtel'       => ['code' => 'AT', 'slug' => 'airtel',     'name' => 'Airtel'],
            'bl'           => ['code' => 'BL', 'slug' => 'banglalink', 'name' => 'Banglalink'],
            'banglalink'   => ['code' => 'BL', 'slug' => 'banglalink', 'name' => 'Banglalink'],
            'tt'           => ['code' => 'TT', 'slug' => 'teletalk',   'name' => 'Teletalk'],
            'teletalk'     => ['code' => 'TT', 'slug' => 'teletalk',   'name' => 'Teletalk'],
        ];

        if (isset($map[$val])) {
            return $map[$val];
        }

        $prefix = substr($phone, 0, 3);
        return match ($prefix) {
            '017', '013' => $map['gp'],
            '018'        => $map['robi'],
            '016'        => $map['airtel'],
            '019', '014' => $map['banglalink'],
            '015'        => $map['teletalk'],
            default      => $map['gp'],
        };
    }

    /**
     * Load strictly the 5 canonical BD operators (GP, RB, AT, BL, TT), deduplicated & ordered.
     */
    private function loadOperators(): array
    {
        $defaults = [
            'GP' => ['id' => 1, 'name' => 'Grameenphone', 'code' => 'GP', 'min' => 10, 'max' => 25000, 'active' => true],
            'RB' => ['id' => 2, 'name' => 'Robi',         'code' => 'RB', 'min' => 10, 'max' => 25000, 'active' => true],
            'AT' => ['id' => 3, 'name' => 'Airtel',       'code' => 'AT', 'min' => 10, 'max' => 25000, 'active' => true],
            'BL' => ['id' => 4, 'name' => 'Banglalink',   'code' => 'BL', 'min' => 10, 'max' => 25000, 'active' => true],
            'TT' => ['id' => 5, 'name' => 'Teletalk',     'code' => 'TT', 'min' => 10, 'max' => 25000, 'active' => true],
        ];

        $opTable = $this->resolveOperatorTable();
        if (!$opTable) {
            return array_values($defaults);
        }

        try {
            $rows = DB::table($opTable)->orderBy('id', 'asc')->get();
            if ($rows->isEmpty()) {
                return array_values($defaults);
            }

            $deduped = [];
            foreach ($rows as $r) {
                $name = trim((string) ($r->name ?? $r->operator_name ?? ''));
                $rawCode = strtoupper(trim((string) ($r->opcode ?? $r->code ?? '')));
                $canonical = $this->mapCanonicalOperatorCode($name, $rawCode);

                // Ignore extra/duplicate/non-standard rows (e.g. 6th Skitto/duplicate entry)
                if ($canonical === null || isset($deduped[$canonical])) {
                    continue;
                }

                $active = true;
                if (property_exists($r, 'status') && trim((string) $r->status) !== '') {
                    $active = in_array(strtolower(trim((string) $r->status)), ['1', 'active', 'enabled', 'on'], true);
                } elseif (property_exists($r, 'is_active')) {
                    $active = ((int) $r->is_active) === 1;
                }

                if (!$active) {
                    continue;
                }

                $deduped[$canonical] = [
                    'id'     => (int) $r->id,
                    'name'   => $name !== '' ? $name : $defaults[$canonical]['name'],
                    'code'   => $canonical,
                    'min'    => (float) ($r->min_amount ?? 10),
                    'max'    => (float) ($r->max_amount ?? 25000),
                    'active' => true,
                ];
            }

            if (empty($deduped)) {
                return array_values($defaults);
            }

            $ordered = [];
            foreach (self::OPERATOR_ORDER as $code) {
                if (isset($deduped[$code])) {
                    $ordered[] = $deduped[$code];
                }
            }

            return !empty($ordered) ? $ordered : array_values($defaults);
        } catch (\Throwable $e) {
            Log::warning('FlexiloadController loadOperators error: ' . $e->getMessage());
            return array_values($defaults);
        }
    }

    /**
     * Check if Admin explicitly turned on Manual Flexiload mode in settings tables.
     */
    private function isManualModeForced(): bool
    {
        $manualKeys = ['flexiload_mode', 'recharge_mode', 'flexiload_auto_mode', 'auto_flexiload'];

        foreach (self::SETTINGS_TABLES as $tbl) {
            if (!Schema::hasTable($tbl)) {
                continue;
            }
            try {
                if (Schema::hasColumn($tbl, 'setting_key') && Schema::hasColumn($tbl, 'setting_value')) {
                    $rows = DB::table($tbl)->whereIn('setting_key', $manualKeys)->get(['setting_key', 'setting_value']);
                    foreach ($rows as $row) {
                        $val = strtolower(trim((string) ($row->setting_value ?? '')));
                        if ($row->setting_key === 'auto_flexiload' && in_array($val, ['0', 'false', 'off', 'no', 'disabled'], true)) {
                            return true;
                        }
                        if (in_array($val, ['manual', 'off', '0', 'disabled'], true)) {
                            return true;
                        }
                    }
                } else {
                    $row = DB::table($tbl)->orderBy('id', 'asc')->first();
                    if ($row) {
                        foreach ($manualKeys as $col) {
                            if (property_exists($row, $col) && $row->{$col} !== null) {
                                $val = strtolower(trim((string) $row->{$col}));
                                if ($col === 'auto_flexiload' && in_array($val, ['0', 'false', 'off', 'no', 'disabled'], true)) {
                                    return true;
                                }
                                if (in_array($val, ['manual', 'off', '0', 'disabled'], true)) {
                                    return true;
                                }
                            }
                        }
                    }
                }
            } catch (\Throwable $e) {
                Log::warning("FlexiloadController settings read [{$tbl}] skipped: " . $e->getMessage());
            }
        }

        return false;
    }

    /**
     * Check if at least one active API (DB or env) exists.
     */
    private function hasConnectedApi(): bool
    {
        if (Schema::hasTable('recharge_apis')) {
            try {
                $q = DB::table('recharge_apis');
                if (Schema::hasColumn('recharge_apis', 'is_active')) {
                    $q->where('is_active', 1);
                } elseif (Schema::hasColumn('recharge_apis', 'status')) {
                    $q->whereIn(DB::raw('LOWER(status)'), ['active', 'enabled', '1']);
                }
                foreach ($q->get() as $api) {
                    $endpoint = trim((string) ($api->endpoint_url ?? $api->api_url ?? $api->url ?? ''));
                    if ($endpoint !== '') {
                        return true;
                    }
                }
            } catch (\Throwable $e) {
                Log::warning('FlexiloadController hasConnectedApi warning: ' . $e->getMessage());
            }
        }

        $apiUrl = trim((string) (config('services.flexiload.api_url') ?: env('FLEXILOAD_API_URL', '')));
        $apiKey = trim((string) (config('services.flexiload.api_key') ?: env('FLEXILOAD_API_KEY', '')));

        return $apiUrl !== '' && $apiKey !== '';
    }

    /**
     * Load available Regular & Drive offers so the view can match by amount & operator.
     */
    private function loadAvailableOffers(): array
    {
        $offers = [];

        foreach (self::OFFER_TABLES as $tbl) {
            if (!Schema::hasTable($tbl)) {
                continue;
            }

            try {
                $q = DB::table($tbl);
                if (Schema::hasColumn($tbl, 'status')) {
                    $q->whereIn(DB::raw('LOWER(status)'), ['active', 'enabled', '1']);
                } elseif (Schema::hasColumn($tbl, 'is_active')) {
                    $q->where('is_active', 1);
                }

                foreach ($q->limit(200)->get() as $row) {
                    $arr = (array) $row;
                    $price = (float) ($arr['price'] ?? $arr['offer_price'] ?? $arr['amount'] ?? 0);
                    if ($price <= 0) {
                        continue;
                    }

                    $rawType = strtolower((string) ($arr['offer_type'] ?? $arr['type'] ?? $arr['category'] ?? (str_contains($tbl, 'drive') ? 'drive' : 'regular')));
                    $type = str_contains($rawType, 'drive') ? 'drive' : 'regular';

                    $rawOp = strtoupper((string) ($arr['operator_code'] ?? $arr['operator'] ?? 'ALL'));
                    $opCode = $this->mapCanonicalOperatorCode($rawOp, $rawOp) ?? 'ALL';

                    $offers[] = [
                        'type'       => $type,
                        'operator'   => $opCode,
                        'price'      => round($price, 2),
                        'title'      => (string) ($arr['title'] ?? $arr['name'] ?? $arr['package_name'] ?? ('৳' . number_format($price, 0) . ' Offer')),
                        'validity'   => (string) ($arr['validity'] ?? $arr['duration'] ?? ''),
                        'commission' => round((float) ($arr['commission'] ?? $arr['cashback'] ?? 0), 2),
                    ];
                }
            } catch (\Throwable $e) {
                Log::warning("FlexiloadController offer table [{$tbl}] read skipped: " . $e->getMessage());
            }
        }

        return $offers;
    }

    private function verifyUserPin(User $user, string $plainPin): bool
    {
        if ($plainPin === '') {
            return false;
        }

        $rawRow = null;
        try {
            $rawRow = DB::table('users')->where('id', $user->id)->first();
        } catch (\Throwable $e) {
            $rawRow = null;
        }

        $source = $rawRow ?? $user;
        foreach (['pin', 'security_pin', 'transaction_pin'] as $col) {
            $stored = '';
            if (is_object($source) && (property_exists($source, $col) || isset($source->{$col}))) {
                $stored = trim((string) ($source->{$col} ?? ''));
            }
            if ($stored !== '') {
                $info = password_get_info($stored);
                if (!empty($info['algo'])) {
                    return Hash::check($plainPin, $stored);
                }
                return hash_equals($stored, $plainPin);
            }
        }

        return false;
    }

    private function enqueueModemJob(
        int $userId,
        ?int $recordId,
        string $trxId,
        string $channelType,
        string $channelCode,
        string $sourceTable,
        int $sourceId,
        string $sourceNumber,
        ?string $deviceToken,
        string $phone,
        string $operator,
        string $simType,
        float $amount
    ): void {
        if (!Schema::hasTable(self::QUEUE_TABLE)) {
            Log::warning('enqueueModemJob skipped: ' . self::QUEUE_TABLE . ' table does not exist.');
            return;
        }

        try {
            $uid = $userId > 0 ? $userId : $this->resolveActiveUserId();
            $tok = ($deviceToken !== null && trim($deviceToken) !== '') ? trim($deviceToken) : null;

            DB::table(self::QUEUE_TABLE)->insert([
                'user_id'            => $uid,
                'recharge_record_id' => $recordId,
                'trx_id'             => $trxId,
                'channel_type'       => $channelType,
                'channel_code'       => strtoupper(trim($channelCode)),
                'source_table'       => $sourceTable,
                'source_id'          => $sourceId,
                'source_number'      => trim($sourceNumber),
                'device_token'       => $tok,
                'phone'              => trim($phone),
                'operator'           => strtoupper(trim($operator)),
                'sim_type'           => trim($simType) !== '' ? trim($simType) : 'prepaid',
                'amount'             => round($amount, 2),
                'status'             => 'pending',
                'created_at'         => now(),
                'updated_at'         => now(),
            ]);
        } catch (\Throwable $e) {
            Log::error('enqueueModemJob failed: ' . $e->getMessage());
        }
    }

    /**
     * Priority 1: Active APIs from `recharge_apis` (ordered by priority ASC) or env/config fallback.
     * Returns ['success' => bool, 'connected' => bool, 'api_rejected' => bool, 'channel' => string, 'trx_id' => string, 'message' => string]
     */
    private function tryApiRecharge(array $opInfo, string $simType, string $phone, float $amount, string $trxId): array
    {
        $connectedAny = false;
        $lastErrorMsg = '';

        if (Schema::hasTable('recharge_apis')) {
            try {
                $q = DB::table('recharge_apis');
                if (Schema::hasColumn('recharge_apis', 'is_active')) {
                    $q->where('is_active', 1);
                } elseif (Schema::hasColumn('recharge_apis', 'status')) {
                    $q->whereIn(DB::raw('LOWER(status)'), ['active', 'enabled', '1']);
                }
                if (Schema::hasColumn('recharge_apis', 'priority')) {
                    $q->orderBy('priority', 'asc');
                }
                $q->orderBy('id', 'asc');

                $apis = $q->get();
                foreach ($apis as $api) {
                    $endpoint = trim((string) ($api->endpoint_url ?? $api->api_url ?? $api->url ?? ''));
                    $apiKey = trim((string) ($api->api_key ?? $api->token ?? $api->secret_key ?? ''));
                    if ($endpoint === '') {
                        continue;
                    }

                    $connectedAny = true;
                    $providerName = trim((string) ($api->provider_name ?? $api->name ?? 'API'));
                    $method = strtoupper(trim((string) ($api->http_method ?? 'POST')));
                    $payload = [
                        'phone'    => $phone,
                        'number'   => $phone,
                        'operator' => $opInfo['code'],
                        'sim_type' => $simType,
                        'amount'   => $amount,
                        'trx_id'   => $trxId,
                    ];

                    $req = Http::timeout(20)->withHeaders([
                        'Accept'        => 'application/json',
                        'Authorization' => $apiKey !== '' ? 'Bearer ' . $apiKey : '',
                        'X-API-KEY'     => $apiKey,
                    ]);

                    $resp = $method === 'GET'
                        ? $req->get($endpoint, $payload)
                        : $req->post($endpoint, $payload);

                    $json = $resp->json() ?? [];
                    $statusVal = strtolower(trim((string) ($json['status'] ?? $json['success'] ?? '')));

                    if ($resp->successful() && in_array($statusVal, ['success', 'ok', 'completed', 'true', '1'], true)) {
                        return [
                            'success'      => true,
                            'connected'    => true,
                            'api_rejected' => false,
                            'channel'      => 'API (' . $providerName . ')',
                            'trx_id'       => (string) ($json['trx_id'] ?? $json['data']['trx_id'] ?? $trxId),
                            'message'      => "{$providerName} API এর মাধ্যমে রিচার্জ সফল হয়েছে",
                        ];
                    }

                    if (in_array($statusVal, ['failed', 'cancelled', 'canceled', 'rejected', 'error', 'false', '0'], true)) {
                        $lastErrorMsg = trim((string) ($json['message'] ?? $json['error'] ?? "{$providerName} API রিচার্জ বাতিল করেছে"));
                        return [
                            'success'      => false,
                            'connected'    => true,
                            'api_rejected' => true,
                            'channel'      => 'API (' . $providerName . ')',
                            'message'      => $lastErrorMsg !== '' ? $lastErrorMsg : 'API রিচার্জ বাতিল করেছে',
                        ];
                    }

                    $lastErrorMsg = trim((string) ($json['message'] ?? "{$providerName} API থেকে সঠিক রেসপন্স পাওয়া যায়নি"));
                }
            } catch (\Throwable $e) {
                Log::warning('Flexiload DB API routing warning: ' . $e->getMessage());
                $lastErrorMsg = 'API কানেকশন ব্যর্থ হয়েছে';
            }
        }

        $apiUrl = trim((string) (config('services.flexiload.api_url') ?: env('FLEXILOAD_API_URL', '')));
        $apiKey = trim((string) (config('services.flexiload.api_key') ?: env('FLEXILOAD_API_KEY', '')));

        if ($apiUrl !== '' && $apiKey !== '') {
            $connectedAny = true;
            try {
                $resp = Http::timeout(20)
                    ->withHeaders([
                        'Authorization' => 'Bearer ' . $apiKey,
                        'X-API-KEY'     => $apiKey,
                        'Accept'        => 'application/json',
                    ])
                    ->post($apiUrl, [
                        'phone'    => $phone,
                        'number'   => $phone,
                        'operator' => $opInfo['code'],
                        'sim_type' => $simType,
                        'amount'   => $amount,
                        'trx_id'   => $trxId,
                    ]);

                $json = $resp->json() ?? [];
                $statusVal = strtolower(trim((string) ($json['status'] ?? $json['success'] ?? '')));

                if ($resp->successful() && in_array($statusVal, ['success', 'ok', 'completed', 'true', '1'], true)) {
                    return [
                        'success'      => true,
                        'connected'    => true,
                        'api_rejected' => false,
                        'channel'      => 'API Connect',
                        'trx_id'       => (string) ($json['trx_id'] ?? $json['data']['trx_id'] ?? $trxId),
                        'message'      => 'API এর মাধ্যমে রিচার্জ সফল হয়েছে',
                    ];
                }

                if (in_array($statusVal, ['failed', 'cancelled', 'canceled', 'rejected', 'error', 'false', '0'], true)) {
                    $msg = trim((string) ($json['message'] ?? $json['error'] ?? 'API রিচার্জ বাতিল করেছে'));
                    return [
                        'success'      => false,
                        'connected'    => true,
                        'api_rejected' => true,
                        'channel'      => 'API Connect',
                        'message'      => $msg !== '' ? $msg : 'API রিচার্জ বাতিল করেছে',
                    ];
                }

                $lastErrorMsg = trim((string) ($json['message'] ?? 'API থেকে সফল রেসপন্স পাওয়া যায়নি'));
            } catch (\Throwable $e) {
                Log::warning('Flexiload env API failed: ' . $e->getMessage());
                $lastErrorMsg = 'API কানেকশন ব্যর্থ হয়েছে';
            }
        }

        return [
            'success'      => false,
            'connected'    => $connectedAny,
            'api_rejected' => false,
            'channel'      => 'API',
            'message'      => $lastErrorMsg !== '' ? $lastErrorMsg : 'সক্রিয় API কানেক্ট নেই',
        ];
    }

    /**
     * Priority 2: Active Operator Retailer SIM with sufficient balance & daily limit.
     */
    private function tryRetailerSimRecharge(array $opInfo, string $simType, string $phone, float $amount, string $trxId): array
    {
        foreach (self::MODEM_TABLES as $tbl) {
            if (!Schema::hasTable($tbl)) {
                continue;
            }

            try {
                $q = DB::table($tbl);
                if (Schema::hasColumn($tbl, 'status')) {
                    $q->whereIn(DB::raw('LOWER(status)'), ['active', 'online', 'connected', '1']);
                } elseif (Schema::hasColumn($tbl, 'is_active')) {
                    $q->where('is_active', 1);
                }

                if (Schema::hasColumn($tbl, 'operator_code')) {
                    $q->whereRaw('UPPER(operator_code) = ?', [strtoupper($opInfo['code'])]);
                } elseif (Schema::hasColumn($tbl, 'operator')) {
                    $q->whereRaw('UPPER(operator) IN (?, ?, ?)', [
                        strtoupper($opInfo['code']),
                        strtoupper($opInfo['slug']),
                        strtoupper($opInfo['name']),
                    ]);
                }

                if (Schema::hasColumn($tbl, 'priority')) {
                    $q->orderBy('priority', 'asc');
                }
                if (Schema::hasColumn($tbl, 'balance')) {
                    $q->orderBy('balance', 'desc');
                }
                $q->orderBy('id', 'asc');

                foreach ($q->get() as $sim) {
                    $balCol = Schema::hasColumn($tbl, 'balance')
                        ? 'balance'
                        : (Schema::hasColumn($tbl, 'sim_balance') ? 'sim_balance' : null);

                    if (!$balCol) {
                        continue;
                    }

                    $dailyLimit = isset($sim->daily_limit) && (float) $sim->daily_limit > 0
                        ? round((float) $sim->daily_limit, 2)
                        : null;

                    if ($dailyLimit !== null && $amount > $dailyLimit) {
                        continue;
                    }

                    $debited = false;
                    DB::transaction(function () use ($tbl, $sim, $balCol, $amount, &$debited) {
                        $locked = DB::table($tbl)->where('id', $sim->id)->lockForUpdate()->first();
                        if (!$locked) {
                            return;
                        }
                        $curr = round((float) ($locked->{$balCol} ?? 0), 2);
                        if ($curr < $amount) {
                            return;
                        }
                        DB::table($tbl)->where('id', $locked->id)->update([
                            $balCol      => round($curr - $amount, 2),
                            'updated_at' => now(),
                        ]);
                        $debited = true;
                    });

                    if ($debited) {
                        $srcNum = (string) ($sim->sim_number ?? $sim->number ?? $sim->phone ?? '');
                        $this->enqueueModemJob(
                            $this->resolveActiveUserId(),
                            $this->activeRecordId,
                            $trxId,
                            'retailer_sim',
                            $opInfo['code'],
                            $tbl,
                            (int) $sim->id,
                            $srcNum,
                            $sim->device_token ?? null,
                            $phone,
                            $opInfo['code'],
                            $simType,
                            $amount
                        );

                        return [
                            'success' => true,
                            'channel' => 'Retailer SIM (' . $opInfo['code'] . ($srcNum !== '' ? ' • ' . $srcNum : '') . ')',
                            'trx_id'  => 'SIM-' . $trxId,
                            'message' => $opInfo['name'] . ' Retailer SIM এর মাধ্যমে রিচার্জ সফল হয়েছে',
                        ];
                    }
                }
            } catch (\Throwable $e) {
                Log::warning("Retailer SIM [{$tbl}] error: " . $e->getMessage());
            }
        }

        return ['success' => false, 'channel' => 'Retailer SIM', 'message' => 'সক্রিয় Retailer SIM বা পর্যাপ্ত SIM ব্যালেন্স নেই'];
    }

    /**
     * Priority 3: Any Active Personal bKash / Nagad / Rocket with sufficient balance.
     */
    private function tryPersonalMfsRecharge(array $opInfo, string $simType, string $phone, float $amount, string $trxId): array
    {
        $candidates = [];

        foreach (self::GATEWAY_TABLES as $tbl) {
            if (!Schema::hasTable($tbl)) {
                continue;
            }

            try {
                $q = DB::table($tbl);
                if (Schema::hasColumn($tbl, 'status')) {
                    $q->whereIn(DB::raw('LOWER(status)'), ['active', 'enabled', '1']);
                } elseif (Schema::hasColumn($tbl, 'is_active')) {
                    $q->where('is_active', 1);
                }

                if (Schema::hasColumn($tbl, 'provider')) {
                    $q->whereRaw("UPPER(provider) IN ('BKASH', 'NAGAD', 'ROCKET')");
                } elseif (Schema::hasColumn($tbl, 'method')) {
                    $q->whereRaw("UPPER(method) IN ('BKASH', 'NAGAD', 'ROCKET')");
                }

                if (Schema::hasColumn($tbl, 'priority')) {
                    $q->orderBy('priority', 'asc');
                }
                if (Schema::hasColumn($tbl, 'balance')) {
                    $q->orderBy('balance', 'desc');
                }
                $q->orderBy('id', 'asc');

                foreach ($q->get() as $row) {
                    $rawLabel = strtoupper(trim((string) (
                        $row->provider ?? $row->method ?? $row->gateway ?? $row->type ?? $row->name ?? ''
                    )));

                    $mfsCode = null;
                    foreach (['BKASH', 'NAGAD', 'ROCKET'] as $candidateCode) {
                        if (str_contains($rawLabel, $candidateCode)) {
                            $mfsCode = $candidateCode;
                            break;
                        }
                    }

                    if (!$mfsCode) {
                        continue;
                    }

                    $availBal = isset($row->balance)
                        ? round((float) $row->balance, 2)
                        : (isset($row->amount) ? round((float) $row->amount, 2) : 0.0);

                    $dailyLimit = isset($row->daily_limit) && (float) $row->daily_limit > 0
                        ? round((float) $row->daily_limit, 2)
                        : null;

                    $candidates[] = [
                        'table'       => $tbl,
                        'row'         => $row,
                        'mfs'         => $mfsCode,
                        'balance'     => $availBal,
                        'daily_limit' => $dailyLimit,
                    ];
                }
            } catch (\Throwable $e) {
                Log::warning("Personal MFS scan [{$tbl}] failed: " . $e->getMessage());
            }
        }

        foreach ($candidates as $item) {
            $tbl      = $item['table'];
            $row      = $item['row'];
            $mfs      = $item['mfs'];
            $availBal = $item['balance'];
            $limit    = $item['daily_limit'];

            if ($availBal < $amount || ($limit !== null && $amount > $limit)) {
                continue;
            }

            try {
                $updated = false;
                DB::transaction(function () use ($tbl, $row, $amount, &$updated) {
                    $lockedRow = DB::table($tbl)->where('id', $row->id)->lockForUpdate()->first();
                    if (!$lockedRow) {
                        return;
                    }

                    $balCol = Schema::hasColumn($tbl, 'balance')
                        ? 'balance'
                        : (Schema::hasColumn($tbl, 'amount') ? 'amount' : null);

                    if (!$balCol) {
                        return;
                    }

                    $currentBal = round((float) ($lockedRow->{$balCol} ?? 0), 2);
                    if ($currentBal < $amount) {
                        return;
                    }

                    DB::table($tbl)->where('id', $lockedRow->id)->update([
                        $balCol      => round($currentBal - $amount, 2),
                        'updated_at' => now(),
                    ]);
                    $updated = true;
                });

                if ($updated) {
                    $srcNum = (string) ($row->number ?? $row->phone ?? $row->account_number ?? '');
                    $this->enqueueModemJob(
                        $this->resolveActiveUserId(),
                        $this->activeRecordId,
                        $trxId,
                        'personal_mfs',
                        $mfs,
                        $tbl,
                        (int) $row->id,
                        $srcNum,
                        $row->device_token ?? null,
                        $phone,
                        $opInfo['code'],
                        $simType,
                        $amount
                    );

                    $niceName = ucfirst(strtolower($mfs));
                    return [
                        'success' => true,
                        'channel' => 'Personal ' . $niceName,
                        'trx_id'  => $mfs . '-' . $trxId,
                        'message' => "Personal {$niceName} এর মাধ্যমে অটোমেটিক রিচার্জ সফল হয়েছে",
                    ];
                }
            } catch (\Throwable $e) {
                Log::warning("Personal MFS [{$mfs}] deduction error: " . $e->getMessage());
            }
        }

        return [
            'success' => false,
            'channel' => 'None',
            'message' => 'কোনো সক্রিয় অটো চ্যানেলে পর্যাপ্ত ব্যালেন্স পাওয়া যায়নি',
        ];
    }

    /**
     * Resolve Firebase Admin SDK credentials JSON path safely (outside public/).
     */
    private static function resolveFirebaseCredentialsPath(): ?string
    {
        $candidates = array_filter([
            trim((string) env('FIREBASE_CREDENTIALS', '')),
            trim((string) config('services.firebase.credentials', '')),
            storage_path('app/firebase/mubarak-digital-firebase-adminsdk-fbsvc-5d85971b8f.json'),
            base_path('storage/app/firebase/mubarak-digital-firebase-adminsdk-fbsvc-5d85971b8f.json'),
            dirname(base_path()) . '/mubkbd.top/storage/app/firebase/mubarak-digital-firebase-adminsdk-fbsvc-5d85971b8f.json',
        ]);

        foreach ($candidates as $path) {
            if (is_file($path) && is_readable($path)) {
                return $path;
            }
        }

        foreach ([storage_path('app/firebase'), dirname(base_path()) . '/mubkbd.top/storage/app/firebase'] as $dir) {
            if (!is_dir($dir)) {
                continue;
            }
            foreach (glob($dir . '/*firebase-adminsdk*.json') ?: [] as $file) {
                if (is_file($file) && is_readable($file)) {
                    return $file;
                }
            }
        }

        return null;
    }

    private static function base64UrlEncode(string $data): string
    {
        return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
    }

    private static function getFcmAccessToken(array $creds): ?string
    {
        $clientEmail = (string) ($creds['client_email'] ?? '');
        $privateKey  = (string) ($creds['private_key'] ?? '');
        if ($clientEmail === '' || $privateKey === '') {
            return null;
        }

        $cacheKey = 'mubk_fcm_v1_oauth_token_' . md5($clientEmail);
        $cached = Cache::get($cacheKey);
        if (is_string($cached) && $cached !== '') {
            return $cached;
        }

        $now = time();
        $header  = self::base64UrlEncode(json_encode(['alg' => 'RS256', 'typ' => 'JWT']));
        $payload = self::base64UrlEncode(json_encode([
            'iss'   => $clientEmail,
            'scope' => 'https://www.googleapis.com/auth/firebase.messaging',
            'aud'   => 'https://oauth2.googleapis.com/token',
            'iat'   => $now,
            'exp'   => $now + 3600,
        ]));

        $signature = '';
        if (!openssl_sign("{$header}.{$payload}", $signature, $privateKey, OPENSSL_ALGO_SHA256)) {
            Log::error('FCM v1 JWT signing failed.');
            return null;
        }

        $jwt = "{$header}.{$payload}." . self::base64UrlEncode($signature);

        try {
            $resp = Http::asForm()->timeout(12)->post('https://oauth2.googleapis.com/token', [
                'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
                'assertion'  => $jwt,
            ]);

            if ($resp->successful()) {
                $token = (string) ($resp->json('access_token') ?? '');
                if ($token !== '') {
                    Cache::put($cacheKey, $token, now()->addMinutes(50));
                    return $token;
                }
            }

            Log::error('FCM v1 OAuth token exchange failed: HTTP ' . $resp->status() . ' ' . $resp->body());
        } catch (\Throwable $e) {
            Log::error('FCM v1 OAuth token exception: ' . $e->getMessage());
        }

        return null;
    }

    /**
     * Send direct FCM HTTP v1 push ONLY to active tokens belonging to $userId.
     */
    private static function sendDirectFcmToUser(int $userId, string $title, string $body, string $url, string $type): bool
    {
        if ($userId <= 0 || !Schema::hasTable('fcm_tokens')) {
            return false;
        }

        $tokenCol = Schema::hasColumn('fcm_tokens', 'fcm_token')
            ? 'fcm_token'
            : (Schema::hasColumn('fcm_tokens', 'token') ? 'token' : null);

        if (!$tokenCol || !Schema::hasColumn('fcm_tokens', 'user_id')) {
            return false;
        }

        $q = DB::table('fcm_tokens')->where('user_id', $userId);
        if (Schema::hasColumn('fcm_tokens', 'is_active')) {
            $q->where('is_active', 1);
        }

        $tokens = $q->pluck($tokenCol)
            ->map(fn ($t) => trim((string) $t))
            ->filter(fn ($t) => $t !== '')
            ->unique()
            ->values()
            ->all();

        if (empty($tokens)) {
            Log::info("Flexiload FCM skipped: no active device tokens for user_id={$userId}");
            return false;
        }

        $credPath = self::resolveFirebaseCredentialsPath();
        if (!$credPath) {
            Log::error('FCM v1 credentials JSON missing for Flexiload push.');
            return false;
        }

        $creds = json_decode((string) file_get_contents($credPath), true);
        if (!is_array($creds)) {
            Log::error('FCM v1 credentials JSON invalid.');
            return false;
        }

        $projectId = trim((string) ($creds['project_id'] ?? env('FIREBASE_PROJECT_ID', 'mubarak-digital')));
        $accessToken = self::getFcmAccessToken($creds);
        if (!$accessToken || $projectId === '') {
            return false;
        }

        $endpoint = "https://fcm.googleapis.com/v1/projects/{$projectId}/messages:send";
        $sentAny = false;

        foreach ($tokens as $tok) {
            $message = [
                'message' => [
                    'token' => $tok,
                    'notification' => [
                        'title' => $title,
                        'body'  => $body,
                    ],
                    'data' => [
                        'title'   => (string) $title,
                        'body'    => (string) $body,
                        'message' => (string) $body,
                        'url'     => (string) $url,
                        'link'    => (string) $url,
                        'type'    => (string) $type,
                    ],
                    'android' => [
                        'priority' => 'HIGH',
                        'notification' => [
                            'channel_id' => self::FCM_CHANNEL_ID,
                            'sound'      => 'default',
                        ],
                    ],
                ],
            ];

            try {
                $resp = Http::timeout(12)
                    ->withToken($accessToken)
                    ->post($endpoint, $message);

                if ($resp->successful()) {
                    $sentAny = true;
                    continue;
                }

                $status = $resp->status();
                $respBody = $resp->body();
                Log::warning("FCM v1 push failed (user_id={$userId}, HTTP {$status}): {$respBody}");

                if ($status === 401) {
                    $clientEmail = (string) ($creds['client_email'] ?? '');
                    if ($clientEmail !== '') {
                        Cache::forget('mubk_fcm_v1_oauth_token_' . md5($clientEmail));
                    }
                    break;
                }

                if (
                    $status === 404
                    || str_contains($respBody, 'UNREGISTERED')
                    || str_contains($respBody, 'NOT_FOUND')
                ) {
                    $upd = [];
                    if (Schema::hasColumn('fcm_tokens', 'is_active')) $upd['is_active'] = 0;
                    if (Schema::hasColumn('fcm_tokens', 'updated_at')) $upd['updated_at'] = now();
                    if (!empty($upd)) {
                        DB::table('fcm_tokens')->where($tokenCol, $tok)->update($upd);
                    }
                }
            } catch (\Throwable $e) {
                Log::warning("FCM v1 push exception (user_id={$userId}): " . $e->getMessage());
            }
        }

        return $sentAny;
    }

    /**
     * Reusable static helper for Admin Panel controllers:
     * Call FlexiloadController::pushAdminOrderStatus($userId, 'success'|'cancelled', $phone, $amount, $opName, $reason, $recordId)
     * so when Admin approves or cancels a manual Flexiload order, ONLY that specific user receives the push notification.
     */
    public static function pushAdminOrderStatus(
        int $userId,
        string $status,
        string $phone,
        float $amount,
        string $operatorName = 'Flexiload',
        string $reason = '',
        ?int $recordId = null
    ): bool {
        $isSuccess = in_array(strtolower(trim($status)), ['success', 'completed', 'approved', 'done'], true);
        $amtStr = number_format($amount, 2);
        $url = url('/user/history');
        $type = $isSuccess ? 'flexiload_success' : 'flexiload_cancelled';

        $title = $isSuccess
            ? "ফ্লেক্সিলোড সফল — ৳{$amtStr} ({$operatorName})"
            : "ফ্লেক্সিলোড ক্যান্সেল — ৳{$amtStr} ({$operatorName})";

        $body = $isSuccess
            ? "আপনার {$phone} নম্বরে ৳{$amtStr} ফ্লেক্সিলোড সফলভাবে সম্পন্ন হয়েছে।"
            : "আপনার {$phone} নম্বরে ৳{$amtStr} ফ্লেক্সিলোড রিকোয়েস্ট ক্যান্সেল করা হয়েছে।" . ($reason !== '' ? " কারণ: {$reason}" : '');

        $sent = self::sendDirectFcmToUser($userId, $title, $body, $url, $type);

        if (!$sent) {
            try {
                if (class_exists(NotificationService::class)) {
                    app(NotificationService::class)->notifyUserOrderStatus(
                        $userId,
                        $isSuccess ? 'success' : 'cancelled',
                        [
                            'id'     => (string) ($recordId ?? ''),
                            'number' => $phone,
                            'amount' => $amtStr,
                            'mode'   => 'manual',
                            'url'    => $url,
                        ]
                    );
                    $sent = true;
                }
            } catch (\Throwable $e) {
                Log::warning('Admin order NotificationService fallback failed: ' . $e->getMessage());
            }
        }

        self::insertNotificationRows($userId, $title, $body, $type, $url);
        return $sent;
    }

    private static function insertNotificationRows(int $userId, string $title, string $body, string $type, string $url): void
    {
        foreach (self::NOTIFICATION_TABLES as $tbl) {
            if (!Schema::hasTable($tbl)) {
                continue;
            }
            try {
                $row = ['created_at' => now(), 'updated_at' => now()];
                if (Schema::hasColumn($tbl, 'user_id')) $row['user_id'] = $userId;
                if (Schema::hasColumn($tbl, 'title')) $row['title'] = $title;
                if (Schema::hasColumn($tbl, 'message')) $row['message'] = $body;
                if (Schema::hasColumn($tbl, 'body')) $row['body'] = $body;
                if (Schema::hasColumn($tbl, 'type')) $row['type'] = $type;
                if (Schema::hasColumn($tbl, 'link')) $row['link'] = $url;
                if (Schema::hasColumn($tbl, 'url')) $row['url'] = $url;
                if (Schema::hasColumn($tbl, 'is_read')) $row['is_read'] = 0;
                if (Schema::hasColumn($tbl, 'is_active')) $row['is_active'] = 1;
                if (Schema::hasColumn($tbl, 'status')) $row['status'] = 1;

                $clean = array_filter($row, fn ($k) => Schema::hasColumn($tbl, $k), ARRAY_FILTER_USE_KEY);
                if (!empty($clean)) {
                    DB::table($tbl)->insert($clean);
                }
            } catch (\Throwable $e) {
                Log::warning("Notification insert on {$tbl} failed: " . $e->getMessage());
            }
        }
    }

    private function notifyRechargeResult(
        User $user,
        string $status,
        array $opInfo,
        string $phone,
        float $amount,
        float $updatedBalance,
        string $channel,
        string $reason = ''
    ): void {
        $isSuccess = $status === 'success';
        $amtStr = number_format($amount, 2);
        $balStr = number_format($updatedBalance, 2);
        $url = url('/user/history');
        $type = 'flexiload_' . ($isSuccess ? 'success' : 'cancelled');

        $title = $isSuccess
            ? "ফ্লেক্সিলোড সফল — ৳{$amtStr} ({$opInfo['name']})"
            : "ফ্লেক্সিলোড ক্যান্সেল — ৳{$amtStr} ({$opInfo['name']})";

        $body = $isSuccess
            ? "নম্বর {$phone}-এ ৳{$amtStr} রিচার্জ সফল হয়েছে ({$channel})। বর্তমান Main Balance: ৳{$balStr}।"
            : "নম্বর {$phone}-এ ৳{$amtStr} রিচার্জ সম্পন্ন হয়নি। কাটা ৳{$amtStr} Main Balance-এ রিটার্ন জমা হয়েছে। বর্তমান ব্যালেন্স: ৳{$balStr}।" . ($reason !== '' ? " কারণ: {$reason}" : '');

        // 1. Direct FCM HTTP v1 push ONLY to this specific user
        $sent = self::sendDirectFcmToUser((int) $user->id, $title, $body, $url, $type);

        // 2. Fallback to NotificationService only if direct FCM did not send
        if (!$sent) {
            try {
                if (class_exists(NotificationService::class)) {
                    app(NotificationService::class)->notifyUserOrderStatus(
                        (int) $user->id,
                        $isSuccess ? 'success' : 'cancelled',
                        [
                            'id'     => (string) ($this->activeRecordId ?? ''),
                            'number' => $phone,
                            'amount' => $amtStr,
                            'mode'   => 'auto',
                            'url'    => $url,
                        ]
                    );
                }
            } catch (\Throwable $e) {
                Log::warning('NotificationService recharge push skipped: ' . $e->getMessage());
            }
        }

        // 3. Always save notification record in DB
        self::insertNotificationRows((int) $user->id, $title, $body, $type, $url);
    }

    private function resolveViewName(string $sub = 'index'): string
    {
        foreach (["user.flexiload.{$sub}", "user.Flexiload.{$sub}"] as $candidate) {
            if (view()->exists($candidate)) {
                return $candidate;
            }
        }
        return "user.flexiload.{$sub}";
    }

    public function index(Request $request)
    {
        $user = $this->currentUser($request);
        $operators = $this->loadOperators();
        $offers = $this->loadAvailableOffers();
        $mainBalance = $user ? $this->readRawBalance((int) $user->id, (float) ($user->balance ?? 0)) : 0.0;

        return response()
            ->view($this->resolveViewName('index'), [
                'user'        => $user,
                'operators'   => $operators,
                'offers'      => $offers,
                'mainBalance' => $mainBalance,
                'nowDhaka'    => Carbon::now('Asia/Dhaka')->format('d M Y, h:i:s A'),
            ])
            ->header('Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0')
            ->header('Pragma', 'no-cache')
            ->header('Expires', '0');
    }

    public function history(Request $request)
    {
        return redirect()->to(url('/user/history'));
    }

    public function show(Request $request, int $id)
    {
        $user = $this->currentUser($request);
        $rechargeTable = $this->resolveRechargeTable();
        $item = null;

        if ($rechargeTable && $user) {
            $q = DB::table($rechargeTable)->where('id', $id);
            if (Schema::hasColumn($rechargeTable, 'user_id')) {
                $q->where('user_id', $user->id);
            }
            $item = $q->first();
        }

        if (!$item) {
            return redirect()->to(url('/user/history'))->with('error', 'রিচার্জ রেকর্ড পাওয়া যায়নি।');
        }

        return view($this->resolveViewName('show'), [
            'user'     => $user,
            'item'     => $item,
            'nowDhaka' => Carbon::now('Asia/Dhaka')->format('d M Y, h:i:s A'),
        ]);
    }

    /**
     * Smart Flexiload Store:
     * - Deducts Main Balance atomically up front.
     * - If Manual mode is enabled OR no API/SIM/MFS is connected: keeps status = 'pending' for Admin Panel approval/cancel.
     *   (Admin action calls FlexiloadController::pushAdminOrderStatus / NotificationService to notify ONLY that specific user.)
     * - If API is connected (and manual mode NOT forced): executes automatically via API -> SIM -> Personal MFS.
     *   - On success: marks success + pushes FCM notification ONLY to that specific user.
     *   - On API rejection/failure: auto-refunds Main Balance + marks cancelled/failed + pushes FCM notification ONLY to that specific user.
     */
    public function store(Request $request)
    {
        $authUser = $this->currentUser($request);
        if (!$authUser) {
            return redirect()->route('login')->with('error', 'দয়া করে আগে লগইন করুন।');
        }

        $rawNumber = (string) ($request->input('number') ?: $request->input('phone', ''));
        $request->merge(['number' => $rawNumber]);

        $validated = $request->validate([
            'number'   => ['required', 'string', 'min:11', 'max:18'],
            'operator' => ['required', 'string', 'max:30'],
            'sim_type' => ['required', 'in:prepaid,postpaid,skitto'],
            'amount'   => ['required', 'numeric', 'min:10', 'max:25000'],
            'pin'      => ['required', 'string', 'min:4', 'max:10'],
        ], [
            'number.required'   => '১১ ডিজিটের মোবাইল নম্বর দিন।',
            'operator.required' => 'অপারেটর সিলেক্ট করুন।',
            'sim_type.required' => 'সিম টাইপ সিলেক্ট করুন।',
            'amount.required'   => 'রিচার্জের পরিমাণ দিন।',
            'amount.min'        => 'সর্বনিম্ন রিচার্জের পরিমাণ ৳10।',
            'pin.required'      => 'আপনার Security PIN দিন।',
        ]);

        if (!$this->verifyUserPin($authUser, trim((string) $validated['pin']))) {
            return back()->withInput()->with('error', 'আপনার দেওয়া Security PIN ভুল হয়েছে! রিচার্জ বাতিল করা হয়েছে।');
        }

        $phone = $this->normalizeBdPhone((string) $validated['number']);
        if (!preg_match('/^01[3-9]\d{8}$/', $phone)) {
            return back()->withInput()->with('error', 'সঠিক ১১ ডিজিটের মোবাইল নম্বর দিন (যেমন: 017XXXXXXXX)।');
        }

        $opInfo = $this->normalizeOperator((string) $validated['operator'], $phone);
        $simType = strtolower((string) $validated['sim_type']);
        $amount = round((float) $validated['amount'], 2);
        $trxId = 'FLX' . strtoupper(Str::random(8));

        $updatedBalance = $this->readRawBalance((int) $authUser->id, (float) ($authUser->balance ?? 0));
        $recordId = null;
        $rechargeTable = $this->resolveRechargeTable();
        $manualModeForced = $this->isManualModeForced();
        $apiConnected = !$manualModeForced && $this->hasConnectedApi();

        try {
            DB::transaction(function () use (
                $authUser,
                $amount,
                &$updatedBalance,
                &$recordId,
                $rechargeTable,
                $phone,
                $opInfo,
                $simType,
                $trxId,
                $manualModeForced
            ) {
                $lockedUser = DB::table('users')->where('id', $authUser->id)->lockForUpdate()->first();
                if (!$lockedUser) {
                    throw new \RuntimeException('ইউজার অ্যাকাউন্ট পাওয়া যায়নি।');
                }

                $currentBal = round((float) ($lockedUser->balance ?? 0), 2);
                if ($currentBal < $amount) {
                    throw new \RuntimeException(
                        'পর্যাপ্ত Main Balance নেই! প্রয়োজন ৳' . number_format($amount, 2)
                        . ' (আপনার Main Balance: ৳' . number_format($currentBal, 2) . ')'
                    );
                }

                $updatedBalance = round($currentBal - $amount, 2);
                DB::table('users')->where('id', $lockedUser->id)->update([
                    'balance'    => $updatedBalance,
                    'updated_at' => now(),
                ]);

                if ($rechargeTable) {
                    $row = ['created_at' => now(), 'updated_at' => now()];
                    if (Schema::hasColumn($rechargeTable, 'user_id')) $row['user_id'] = $lockedUser->id;
                    if (Schema::hasColumn($rechargeTable, 'number')) $row['number'] = $phone;
                    if (Schema::hasColumn($rechargeTable, 'phone')) $row['phone'] = $phone;
                    if (Schema::hasColumn($rechargeTable, 'operator')) $row['operator'] = $opInfo['code'];
                    if (Schema::hasColumn($rechargeTable, 'operator_name')) $row['operator_name'] = $opInfo['name'];
                    if (Schema::hasColumn($rechargeTable, 'sim_type')) $row['sim_type'] = $simType;
                    if (Schema::hasColumn($rechargeTable, 'type')) $row['type'] = 'flexiload';
                    if (Schema::hasColumn($rechargeTable, 'service_type')) $row['service_type'] = 'flexiload';
                    if (Schema::hasColumn($rechargeTable, 'amount')) $row['amount'] = $amount;
                    if (Schema::hasColumn($rechargeTable, 'trx_id')) $row['trx_id'] = $trxId;
                    if (Schema::hasColumn($rechargeTable, 'status')) $row['status'] = $manualModeForced ? 'pending' : 'processing';
                    if (Schema::hasColumn($rechargeTable, 'mode')) $row['mode'] = $manualModeForced ? 'manual' : 'auto';
                    if (Schema::hasColumn($rechargeTable, 'channel') && $manualModeForced) $row['channel'] = 'Manual';

                    $clean = array_filter($row, fn ($k) => Schema::hasColumn($rechargeTable, $k), ARRAY_FILTER_USE_KEY);
                    if (!empty($clean)) {
                        $recordId = DB::table($rechargeTable)->insertGetId($clean);
                    }
                }
            });
        } catch (\RuntimeException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        } catch (\Throwable $e) {
            Log::error('Flexiload debit error: ' . $e->getMessage());
            return back()->withInput()->with('error', 'রিচার্জ প্রসেস শুরু করা যায়নি। আবার চেষ্টা করুন।');
        }

        $this->activeUserId = (int) $authUser->id;
        $this->activeRecordId = $recordId ? (int) $recordId : null;

        // If Manual mode is explicitly enabled, queue for Admin Panel right away
        if ($manualModeForced) {
            $this->logPendingTransfer($authUser->id, $amount, $opInfo, $phone, $trxId);

            return back()->with(
                'success',
                "{$opInfo['name']} ({$phone}) নম্বরে ৳" . number_format($amount, 2) . " ফ্লেক্সিলোড রিকোয়েস্ট জমা হয়েছে (TrxID: {$trxId})। অ্যাডমিন প্যানেল থেকে সফল বা ক্যান্সেল হলে সাথে সাথে নোটিফিকেশন পাবেন।"
            );
        }

        // Try Auto Chain: API -> Retailer SIM -> Personal MFS
        $apiAttempt = $this->tryApiRecharge($opInfo, $simType, $phone, $amount, $trxId);
        $attempt = $apiAttempt;

        if (!$attempt['success'] && empty($apiAttempt['api_rejected'])) {
            $simAttempt = $this->tryRetailerSimRecharge($opInfo, $simType, $phone, $amount, $trxId);
            if ($simAttempt['success']) {
                $attempt = $simAttempt;
            } else {
                $mfsAttempt = $this->tryPersonalMfsRecharge($opInfo, $simType, $phone, $amount, $trxId);
                if ($mfsAttempt['success']) {
                    $attempt = $mfsAttempt;
                }
            }
        }

        $usedChannel = (string) ($attempt['channel'] ?? 'None');
        $resultMsg = (string) ($attempt['message'] ?? '');

        // Auto Success
        if ($attempt['success']) {
            $finalTrx = (string) ($attempt['trx_id'] ?? $trxId);

            if ($rechargeTable && $recordId) {
                $upd = ['updated_at' => now()];
                if (Schema::hasColumn($rechargeTable, 'status')) $upd['status'] = 'success';
                if (Schema::hasColumn($rechargeTable, 'channel')) $upd['channel'] = $usedChannel;
                if (Schema::hasColumn($rechargeTable, 'gateway')) $upd['gateway'] = $usedChannel;
                if (Schema::hasColumn($rechargeTable, 'trx_id')) $upd['trx_id'] = $finalTrx;
                DB::table($rechargeTable)->where('id', $recordId)->update($upd);
            }

            if (Schema::hasTable('balance_transfers')) {
                $logRow = [
                    'sender_id'   => $authUser->id,
                    'receiver_id' => 0,
                    'amount'      => $amount,
                    'charge'      => 0.00,
                    'source'      => 'main',
                    'note'        => $opInfo['code'] . ' Flexiload (' . $phone . ') • ' . $usedChannel,
                    'created_at'  => now(),
                    'updated_at'  => now(),
                ];
                if (Schema::hasColumn('balance_transfers', 'status')) $logRow['status'] = 'completed';
                if (Schema::hasColumn('balance_transfers', 'trx_id')) $logRow['trx_id'] = $finalTrx;
                DB::table('balance_transfers')->insert($logRow);
            }

            $this->notifyRechargeResult($authUser, 'success', $opInfo, $phone, $amount, $updatedBalance, $usedChannel);

            return back()->with(
                'success',
                "{$opInfo['name']} ({$phone}) নম্বরে ৳" . number_format($amount, 2) . " রিচার্জ সফল হয়েছে ({$usedChannel}, TrxID: {$finalTrx})। বর্তমান Main Balance: ৳" . number_format($updatedBalance, 2)
            );
        }

        // If NO API was connected (Manual fallback mode), keep status = 'pending' for Admin Panel action!
        if (!$apiConnected && empty($apiAttempt['api_rejected'])) {
            if ($rechargeTable && $recordId) {
                $upd = ['updated_at' => now()];
                if (Schema::hasColumn($rechargeTable, 'status')) $upd['status'] = 'pending';
                if (Schema::hasColumn($rechargeTable, 'channel')) $upd['channel'] = 'Manual';
                if (Schema::hasColumn($rechargeTable, 'mode')) $upd['mode'] = 'manual';
                DB::table($rechargeTable)->where('id', $recordId)->update($upd);
            }

            $this->logPendingTransfer($authUser->id, $amount, $opInfo, $phone, $trxId);

            return back()->with(
                'success',
                "{$opInfo['name']} ({$phone}) নম্বরে ৳" . number_format($amount, 2) . " ফ্লেক্সিলোড রিকোয়েস্ট অ্যাডমিন প্যানেলে পেন্ডিং হিসেবে জমা হয়েছে (TrxID: {$trxId})। অ্যাডমিন সফল বা ক্যান্সেল করলে সাথে সাথে আপনার ফোনে পুশ নোটিফিকেশন যাবে।"
            );
        }

        // Connected API explicitly rejected/failed -> Auto-refund & push notification ONLY to this user
        DB::transaction(function () use ($authUser, $amount, &$updatedBalance, $rechargeTable, $recordId, $usedChannel, $resultMsg, $opInfo, $phone, $trxId) {
            $lockedUser = DB::table('users')->where('id', $authUser->id)->lockForUpdate()->first();
            if ($lockedUser) {
                $updatedBalance = round(((float) ($lockedUser->balance ?? 0)) + $amount, 2);
                DB::table('users')->where('id', $lockedUser->id)->update([
                    'balance'    => $updatedBalance,
                    'updated_at' => now(),
                ]);
            }

            if ($rechargeTable && $recordId) {
                $upd = ['updated_at' => now()];
                if (Schema::hasColumn($rechargeTable, 'status')) $upd['status'] = 'cancelled';
                if (Schema::hasColumn($rechargeTable, 'channel')) $upd['channel'] = $usedChannel;
                if (Schema::hasColumn($rechargeTable, 'note')) $upd['note'] = $resultMsg;
                if (Schema::hasColumn($rechargeTable, 'remarks')) $upd['remarks'] = $resultMsg;
                DB::table($rechargeTable)->where('id', $recordId)->update($upd);
            }

            if (Schema::hasTable('balance_transfers')) {
                $refRow = [
                    'sender_id'   => 0,
                    'receiver_id' => $authUser->id,
                    'amount'      => $amount,
                    'charge'      => 0.00,
                    'source'      => 'main',
                    'note'        => 'Auto Refund Failed Flexiload (' . $opInfo['code'] . ' • ' . $phone . ')',
                    'created_at'  => now(),
                    'updated_at'  => now(),
                ];
                if (Schema::hasColumn('balance_transfers', 'status')) $refRow['status'] = 'refunded';
                if (Schema::hasColumn('balance_transfers', 'trx_id')) $refRow['trx_id'] = 'REF' . $trxId;
                DB::table('balance_transfers')->insert($refRow);
            }
        });

        $this->notifyRechargeResult($authUser, 'cancelled', $opInfo, $phone, $amount, $updatedBalance, $usedChannel, $resultMsg);

        return back()->withInput()->with(
            'error',
            "{$phone} নম্বরে রিচার্জ বাতিল হয়েছে ({$resultMsg})। কাটা ৳" . number_format($amount, 2) . " অটোমেটিক আপনার Main Balance-এ রিটার্ন জমা হয়েছে। বর্তমান ব্যালেন্স: ৳" . number_format($updatedBalance, 2)
        );
    }

    private function logPendingTransfer(int $userId, float $amount, array $opInfo, string $phone, string $trxId): void
    {
        if (!Schema::hasTable('balance_transfers')) {
            return;
        }
        try {
            $logRow = [
                'sender_id'   => $userId,
                'receiver_id' => 0,
                'amount'      => $amount,
                'charge'      => 0.00,
                'source'      => 'main',
                'note'        => $opInfo['code'] . ' Flexiload (' . $phone . ') • Manual Pending',
                'created_at'  => now(),
                'updated_at'  => now(),
            ];
            if (Schema::hasColumn('balance_transfers', 'status')) $logRow['status'] = 'pending';
            if (Schema::hasColumn('balance_transfers', 'trx_id')) $logRow['trx_id'] = $trxId;
            DB::table('balance_transfers')->insert($logRow);
        } catch (\Throwable $e) {
            Log::warning('Pending transfer log skipped: ' . $e->getMessage());
        }
    }
}