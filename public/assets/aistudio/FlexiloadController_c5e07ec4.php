<?php

namespace App\Http\Controllers\User;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\NotificationService;
use App\Services\OfferPushNotificationService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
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

    private const NOTIFICATION_TABLES = [
        'notifications',
        'website_notifications',
        'user_notifications',
    ];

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

    private function normalizeBdPhone(string $raw): string
    {
        $digits = preg_replace('/\D+/', '', trim($raw));
        if (str_starts_with($digits, '880') && strlen($digits) === 13) {
            return '0' . substr($digits, 3);
        }
        if (str_starts_with($digits, '88') && strlen($digits) === 13) {
            return substr($digits, 2);
        }
        return $digits;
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

    private function loadOperators(): array
    {
        $defaults = [
            ['id' => 1, 'name' => 'Grameenphone', 'code' => 'GP', 'min' => 10, 'max' => 25000, 'active' => true],
            ['id' => 2, 'name' => 'Robi',         'code' => 'RB', 'min' => 10, 'max' => 25000, 'active' => true],
            ['id' => 3, 'name' => 'Airtel',       'code' => 'AT', 'min' => 10, 'max' => 25000, 'active' => true],
            ['id' => 4, 'name' => 'Banglalink',   'code' => 'BL', 'min' => 10, 'max' => 25000, 'active' => true],
            ['id' => 5, 'name' => 'Teletalk',     'code' => 'TT', 'min' => 10, 'max' => 25000, 'active' => true],
        ];

        $opTable = $this->resolveOperatorTable();
        if (!$opTable) {
            return $defaults;
        }

        try {
            $rows = DB::table($opTable)->orderBy('id', 'asc')->get();
            if ($rows->isEmpty()) {
                return $defaults;
            }

            $list = [];
            foreach ($rows as $r) {
                $name = trim((string) ($r->name ?? $r->operator_name ?? 'Operator'));
                $code = strtoupper(trim((string) ($r->opcode ?? $r->code ?? substr(preg_replace('/[^A-Za-z]/', '', $name), 0, 2))));
                $active = true;
                if (isset($r->status) && trim((string) $r->status) !== '') {
                    $active = in_array(strtolower(trim((string) $r->status)), ['1', 'active', 'enabled', 'on'], true);
                } elseif (isset($r->is_active)) {
                    $active = ((int) $r->is_active) === 1;
                }

                if ($active) {
                    $list[] = [
                        'id'     => (int) $r->id,
                        'name'   => $name,
                        'code'   => $code ?: 'GP',
                        'min'    => (float) ($r->min_amount ?? 10),
                        'max'    => (float) ($r->max_amount ?? 25000),
                        'active' => true,
                    ];
                }
            }

            return !empty($list) ? $list : $defaults;
        } catch (\Throwable $e) {
            return $defaults;
        }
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
                    $opCode = match (true) {
                        str_contains($rawOp, 'GP') || str_contains($rawOp, 'GRAMEEN')    => 'GP',
                        str_contains($rawOp, 'RB') || str_contains($rawOp, 'ROBI')       => 'RB',
                        str_contains($rawOp, 'AT') || str_contains($rawOp, 'AIRTEL')     => 'AT',
                        str_contains($rawOp, 'BL') || str_contains($rawOp, 'BANGLALINK') => 'BL',
                        str_contains($rawOp, 'TT') || str_contains($rawOp, 'TELETALK')   => 'TT',
                        default                                                         => 'ALL',
                    };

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

        foreach (['pin', 'security_pin', 'transaction_pin'] as $col) {
            if (isset($user->{$col}) && trim((string) $user->{$col}) !== '') {
                $stored = trim((string) $user->{$col});
                if (str_starts_with($stored, '$2y$') || str_starts_with($stored, '$2a$') || str_starts_with($stored, '$argon2')) {
                    return Hash::check($plainPin, $stored);
                }
                return hash_equals($stored, $plainPin);
            }
        }

        return false;
    }

    /**
     * Enqueue a pending job for Android Modem / Retailer SIM / Personal MFS execution.
     */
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
     */
    private function tryApiRecharge(array $opInfo, string $simType, string $phone, float $amount, string $trxId): array
    {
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

                    $method = strtoupper(trim((string) ($api->http_method ?? 'POST')));
                    $payload = [
                        'phone'    => $phone,
                        'number'   => $phone,
                        'operator' => $opInfo['code'],
                        'sim_type' => $simType,
                        'amount'   => $amount,
                        'trx_id'   => $trxId,
                    ];

                    $req = Http::timeout(15)->withHeaders([
                        'Accept'        => 'application/json',
                        'Authorization' => $apiKey !== '' ? 'Bearer ' . $apiKey : '',
                        'X-API-KEY'     => $apiKey,
                    ]);

                    $resp = $method === 'GET'
                        ? $req->get($endpoint, $payload)
                        : $req->post($endpoint, $payload);

                    if ($resp->successful()) {
                        $json = $resp->json() ?? [];
                        $statusVal = strtolower((string) ($json['status'] ?? $json['success'] ?? ''));
                        if (in_array($statusVal, ['success', 'ok', 'completed', 'true', '1'], true)) {
                            $providerName = trim((string) ($api->provider_name ?? $api->name ?? 'API'));
                            return [
                                'success' => true,
                                'channel' => 'API (' . $providerName . ')',
                                'trx_id'  => (string) ($json['trx_id'] ?? $json['data']['trx_id'] ?? $trxId),
                                'message' => "{$providerName} API এর মাধ্যমে রিচার্জ সফল হয়েছে",
                            ];
                        }
                    }
                }
            } catch (\Throwable $e) {
                Log::warning('Flexiload DB API routing warning: ' . $e->getMessage());
            }
        }

        $apiUrl = trim((string) (config('services.flexiload.api_url') ?: env('FLEXILOAD_API_URL', '')));
        $apiKey = trim((string) (config('services.flexiload.api_key') ?: env('FLEXILOAD_API_KEY', '')));

        if ($apiUrl === '' || $apiKey === '') {
            return ['success' => false, 'channel' => 'API', 'message' => 'সক্রিয় API কানেক্ট নেই'];
        }

        try {
            $resp = Http::timeout(15)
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

            if ($resp->successful()) {
                $json = $resp->json() ?? [];
                $statusVal = strtolower((string) ($json['status'] ?? $json['success'] ?? ''));
                if (in_array($statusVal, ['success', 'ok', 'completed', 'true', '1'], true)) {
                    return [
                        'success' => true,
                        'channel' => 'API Connect',
                        'trx_id'  => (string) ($json['trx_id'] ?? $json['data']['trx_id'] ?? $trxId),
                        'message' => 'API এর মাধ্যমে রিচার্জ সফল হয়েছে',
                    ];
                }
            }

            return ['success' => false, 'channel' => 'API', 'message' => 'API থেকে সফল রেসপন্স পাওয়া যায়নি'];
        } catch (\Throwable $e) {
            Log::warning('Flexiload API failed: ' . $e->getMessage());
            return ['success' => false, 'channel' => 'API', 'message' => 'API কানেকশন ব্যর্থ হয়েছে'];
        }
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

                $sims = $q->get();
                foreach ($sims as $sim) {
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
     * Priority 3: Any Active Personal bKash / Nagad / Rocket with sufficient balance
     * Ordered dynamically by priority ASC, balance DESC so whichever channel has balance is used.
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

                $rows = $q->get();
                foreach ($rows as $row) {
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

        if (empty($candidates)) {
            return [
                'success' => false,
                'channel' => 'None',
                'message' => 'কোনো সক্রিয় Personal bKash / Nagad / Rocket পাওয়া যায়নি',
            ];
        }

        foreach ($candidates as $item) {
            $tbl      = $item['table'];
            $row      = $item['row'];
            $mfs      = $item['mfs'];
            $availBal = $item['balance'];
            $limit    = $item['daily_limit'];

            if ($availBal < $amount) {
                continue;
            }
            if ($limit !== null && $amount > $limit) {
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
            'message' => 'API, Retailer SIM ও Personal bKash/Nagad/Rocket কোনোটিতেই রিচার্জের মতো পর্যাপ্ত ব্যালেন্স নেই',
        ];
    }

    /**
     * Send Push Notification (Website + App via FCM v1 NotificationService & DB) ONLY to the specific user on BOTH Success & Failed.
     */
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

        $title = $isSuccess
            ? "Flexiload Successful — ৳{$amtStr} ({$opInfo['name']})"
            : "Flexiload Failed — ৳{$amtStr} ({$opInfo['name']})";

        $body = $isSuccess
            ? "নম্বর {$phone}-এ ৳{$amtStr} রিচার্জ সফল হয়েছে ({$channel})। Main Balance থেকে ৳{$amtStr} কাটা হয়েছে। বর্তমান ব্যালেন্স: ৳{$balStr}।"
            : "নম্বর {$phone}-এ ৳{$amtStr} রিচার্জ ব্যর্থ হয়েছে। কাটা ৳{$amtStr} Main Balance-এ রিটার্ন জমা হয়েছে। বর্তমান ব্যালেন্স: ৳{$balStr}।" . ($reason !== '' ? " কারণ: {$reason}" : '');

        // 1. Primary FCM v1 Push Notification (Website & Mobile App tokens for this specific user)
        try {
            app(NotificationService::class)->notifyUserOrderStatus(
                (int) $user->id,
                $isSuccess ? 'success' : 'cancelled',
                [
                    'id'     => (string) ($this->activeRecordId ?? ''),
                    'number' => $phone,
                    'amount' => $amtStr,
                    'mode'   => 'auto',
                    'url'    => url('/user/history'),
                ]
            );
        } catch (\Throwable $e) {
            Log::warning('NotificationService recharge push skipped: ' . $e->getMessage());
        }

        // 2. Fallback OfferPushNotificationService (if present)
        try {
            if (class_exists(OfferPushNotificationService::class)) {
                app(OfferPushNotificationService::class)->sendOfferNotification(
                    'flexiload',
                    $isSuccess ? 'success' : 'failed',
                    [
                        'id'            => $user->id,
                        'operator_name' => $opInfo['name'],
                        'title'         => $title,
                        'offer_price'   => $amount,
                        'validity'      => $phone,
                    ]
                );
            }
        } catch (\Throwable $e) {
            Log::warning('OfferPushNotificationService skipped: ' . $e->getMessage());
        }

        // 3. In-app / Website DB notification table insert
        foreach (self::NOTIFICATION_TABLES as $tbl) {
            if (!Schema::hasTable($tbl)) {
                continue;
            }
            try {
                $row = ['created_at' => now(), 'updated_at' => now()];
                if (Schema::hasColumn($tbl, 'user_id')) $row['user_id'] = $user->id;
                if (Schema::hasColumn($tbl, 'title')) $row['title'] = $title;
                if (Schema::hasColumn($tbl, 'message')) $row['message'] = $body;
                if (Schema::hasColumn($tbl, 'body')) $row['body'] = $body;
                if (Schema::hasColumn($tbl, 'type')) $row['type'] = 'flexiload_' . $status;
                if (Schema::hasColumn($tbl, 'is_read')) $row['is_read'] = 0;

                $clean = array_filter($row, fn ($k) => Schema::hasColumn($tbl, $k), ARRAY_FILTER_USE_KEY);
                if (!empty($clean)) {
                    DB::table($tbl)->insert($clean);
                }
            } catch (\Throwable $e) {
                Log::warning("Notification insert on {$tbl} failed: " . $e->getMessage());
            }
        }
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

        return view($this->resolveViewName('index'), [
            'user'        => $user,
            'operators'   => $operators,
            'offers'      => $offers,
            'mainBalance' => (float) ($user->balance ?? 0),
            'nowDhaka'    => Carbon::now('Asia/Dhaka')->format('d M Y, h:i:s A'),
        ]);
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
     * 24/7 Automatic Flexiload:
     * 1. Deducts Main Balance IMMEDIATELY upon request (0 commission on recharge; commission is added once on Auto Add Money only)
     * 2. Tries: API -> Retailer SIM -> Personal bKash/Nagad/Rocket (NO admin pending request)
     * 3. If successful: enqueues modem job when using SIM/MFS, marks success, sends Push Notification
     * 4. If all channels fail: auto-refunds deducted amount back to Main Balance, marks failed, sends Push Notification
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
            'number'   => ['required', 'string', 'min:11', 'max:15'],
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

        $updatedBalance = (float) ($authUser->balance ?? 0);
        $recordId = null;
        $rechargeTable = $this->resolveRechargeTable();

        try {
            DB::transaction(function () use ($authUser, $amount, &$updatedBalance, &$recordId, $rechargeTable, $phone, $opInfo, $simType, $trxId) {
                $lockedUser = User::where('id', $authUser->id)->lockForUpdate()->first();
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
                    if (Schema::hasColumn($rechargeTable, 'status')) $row['status'] = 'processing';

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

        // 24/7 Auto Fallback Chain: API -> Retailer SIM -> Personal bKash/Nagad/Rocket
        $attempt = $this->tryApiRecharge($opInfo, $simType, $phone, $amount, $trxId);
        if (!$attempt['success']) {
            $attempt = $this->tryRetailerSimRecharge($opInfo, $simType, $phone, $amount, $trxId);
        }
        if (!$attempt['success']) {
            $attempt = $this->tryPersonalMfsRecharge($opInfo, $simType, $phone, $amount, $trxId);
        }

        $usedChannel = (string) ($attempt['channel'] ?? 'None');
        $resultMsg = (string) ($attempt['message'] ?? '');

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

        // All channels failed -> NO admin pending request -> Auto-refund to Main Balance
        DB::transaction(function () use ($authUser, $amount, &$updatedBalance, $rechargeTable, $recordId, $usedChannel, $resultMsg, $opInfo, $phone, $trxId) {
            $lockedUser = User::where('id', $authUser->id)->lockForUpdate()->first();
            if ($lockedUser) {
                $updatedBalance = round(((float) ($lockedUser->balance ?? 0)) + $amount, 2);
                DB::table('users')->where('id', $lockedUser->id)->update([
                    'balance'    => $updatedBalance,
                    'updated_at' => now(),
                ]);
            }

            if ($rechargeTable && $recordId) {
                $upd = ['updated_at' => now()];
                if (Schema::hasColumn($rechargeTable, 'status')) $upd['status'] = 'failed';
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

        $this->notifyRechargeResult($authUser, 'failed', $opInfo, $phone, $amount, $updatedBalance, $usedChannel, $resultMsg);

        return back()->withInput()->with(
            'error',
            "{$phone} নম্বরে রিচার্জ ব্যর্থ হয়েছে ({$resultMsg})। কাটা ৳" . number_format($amount, 2) . " অটোমেটিক আপনার Main Balance-এ রিটার্ন জমা হয়েছে। বর্তমান ব্যালেন্স: ৳" . number_format($updatedBalance, 2)
        );
    }
}
