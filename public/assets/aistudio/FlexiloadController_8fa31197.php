<?php

namespace App\Http\Controllers\User;

use App\Http\Controllers\Controller;
use App\Models\User;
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

    private const REGULAR_OFFER_TABLES = [
        'regular_offers',
        'offers',
        'packages',
    ];

    private const OFFER_TABLES = [
        'regular_offers',
        'offers',
        'packages',
        'drive_offers',
    ];

    private const SETTINGS_TABLES = [
        'site_settings',
        'general_settings',
        'settings',
        'app_settings',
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

    /**
     * Strictly resolve Main Balance column (NEVER drive_balance).
     */
    private function resolveMainBalanceColumn(object $userRow): ?string
    {
        foreach (['balance', 'main_balance', 'wallet_balance'] as $col) {
            if (property_exists($userRow, $col)) {
                return $col;
            }
        }
        return null;
    }

    private function readRawMainBalance(int $userId, float $fallback = 0.0): float
    {
        try {
            $row = DB::table('users')->where('id', $userId)->first();
            if ($row) {
                $col = $this->resolveMainBalanceColumn($row);
                if ($col !== null && $row->{$col} !== null) {
                    return round((float) $row->{$col}, 2);
                }
            }
        } catch (\Throwable $e) {
            Log::warning('FlexiloadController raw main balance read warning: ' . $e->getMessage());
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

    private function mapCanonicalOperatorCode(string $rawName, string $rawCode = '', string $shortCode = ''): ?string
    {
        $haystack = strtoupper(trim($rawCode . ' ' . $shortCode . ' ' . $rawName));

        return match (true) {
            preg_match('/\bGP\b|GRAMEEN/i', $haystack) === 1    => 'GP',
            preg_match('/\bRB\b|\bROBI\b/i', $haystack) === 1   => 'RB',
            preg_match('/\bAT\b|AIRTEL/i', $haystack) === 1     => 'AT',
            preg_match('/\bBL\b|BANGLALINK/i', $haystack) === 1 => 'BL',
            preg_match('/\bTT\b|TELETALK/i', $haystack) === 1   => 'TT',
            default                                             => null,
        };
    }

    /**
     * Parse prefixes stored as JSON array (longtext) or CSV string.
     */
    private function parsePrefixes(mixed $raw): array
    {
        if (is_array($raw)) {
            $items = $raw;
        } else {
            $str = trim((string) ($raw ?? ''));
            if ($str === '') {
                return [];
            }

            $decoded = json_decode($str, true);
            if (is_array($decoded)) {
                $items = $decoded;
            } else {
                $items = preg_split('/[\s,;|]+/', $str) ?: [];
            }
        }

        $prefixes = [];
        foreach ($items as $item) {
            $digits = preg_replace('/\D+/', '', (string) $item);
            if ($digits !== '') {
                $prefixes[] = $digits;
            }
        }

        return array_values(array_unique($prefixes));
    }

    private function resolveLogoUrl(mixed $rawPath): ?string
    {
        $path = trim((string) ($rawPath ?? ''));
        if ($path === '') {
            return null;
        }
        if (str_starts_with($path, 'http://') || str_starts_with($path, 'https://') || str_starts_with($path, '//')) {
            return $path;
        }
        $trimmed = ltrim($path, '/');
        if (str_starts_with($trimmed, 'storage/') || str_starts_with($trimmed, 'uploads/') || str_starts_with($trimmed, 'images/') || str_starts_with($trimmed, 'assets/')) {
            return asset($trimmed);
        }
        return asset('storage/' . $trimmed);
    }

    /**
     * Load strictly the 5 canonical BD operators (GP, RB, AT, BL, TT) from DB table `operators`.
     * Matches exact mubkbdto_demo4.operators schema:
     * id, code, short_code, account_type, color, service_charge, sort_order, status, name, logo_path, icon, prefixes, is_active
     */
    private function loadOperators(): array
    {
        $defaults = [
            'GP' => [
                'id'             => 1,
                'name'           => 'Grameenphone',
                'code'           => 'GP',
                'short_code'     => 'GP',
                'slug'           => 'gp',
                'account_type'   => 'both',
                'color'          => '#0088cc',
                'service_charge' => 0.00,
                'sort_order'     => 1,
                'logo_path'      => null,
                'logo_url'       => null,
                'icon'           => null,
                'prefixes'       => ['017', '013'],
                'min'            => 10.0,
                'max'            => 25000.0,
                'active'         => true,
            ],
            'RB' => [
                'id'             => 2,
                'name'           => 'Robi',
                'code'           => 'RB',
                'short_code'     => 'RB',
                'slug'           => 'robi',
                'account_type'   => 'both',
                'color'          => '#e31c23',
                'service_charge' => 0.00,
                'sort_order'     => 2,
                'logo_path'      => null,
                'logo_url'       => null,
                'icon'           => null,
                'prefixes'       => ['018'],
                'min'            => 10.0,
                'max'            => 25000.0,
                'active'         => true,
            ],
            'AT' => [
                'id'             => 3,
                'name'           => 'Airtel',
                'code'           => 'AT',
                'short_code'     => 'AT',
                'slug'           => 'airtel',
                'account_type'   => 'both',
                'color'          => '#ed1c24',
                'service_charge' => 0.00,
                'sort_order'     => 3,
                'logo_path'      => null,
                'logo_url'       => null,
                'icon'           => null,
                'prefixes'       => ['016'],
                'min'            => 10.0,
                'max'            => 25000.0,
                'active'         => true,
            ],
            'BL' => [
                'id'             => 4,
                'name'           => 'Banglalink',
                'code'           => 'BL',
                'short_code'     => 'BL',
                'slug'           => 'banglalink',
                'account_type'   => 'both',
                'color'          => '#f26522',
                'service_charge' => 0.00,
                'sort_order'     => 4,
                'logo_path'      => null,
                'logo_url'       => null,
                'icon'           => null,
                'prefixes'       => ['019', '014'],
                'min'            => 10.0,
                'max'            => 25000.0,
                'active'         => true,
            ],
            'TT' => [
                'id'             => 5,
                'name'           => 'Teletalk',
                'code'           => 'TT',
                'short_code'     => 'TT',
                'slug'           => 'teletalk',
                'account_type'   => 'both',
                'color'          => '#00a651',
                'service_charge' => 0.00,
                'sort_order'     => 5,
                'logo_path'      => null,
                'logo_url'       => null,
                'icon'           => null,
                'prefixes'       => ['015'],
                'min'            => 10.0,
                'max'            => 25000.0,
                'active'         => true,
            ],
        ];

        $opTable = $this->resolveOperatorTable();
        if (!$opTable) {
            return array_values($defaults);
        }

        try {
            $query = DB::table($opTable);
            if (Schema::hasColumn($opTable, 'sort_order')) {
                $query->orderBy('sort_order', 'asc');
            }
            $rows = $query->orderBy('id', 'asc')->get();

            if ($rows->isEmpty()) {
                return array_values($defaults);
            }

            $deduped = [];
            foreach ($rows as $r) {
                $name = trim((string) ($r->name ?? $r->operator_name ?? ''));
                $rawCode = strtoupper(trim((string) ($r->code ?? $r->opcode ?? '')));
                $shortCode = strtoupper(trim((string) ($r->short_code ?? '')));
                $canonical = $this->mapCanonicalOperatorCode($name, $rawCode, $shortCode);

                // Strictly keep only the 5 unique BD operators (GP, RB, AT, BL, TT)
                if ($canonical === null || isset($deduped[$canonical])) {
                    continue;
                }

                // Both `status` (tinyint) and `is_active` (tinyint) must be active when present
                $statusActive = true;
                if (property_exists($r, 'status') && $r->status !== null && trim((string) $r->status) !== '') {
                    $statusActive = in_array(strtolower(trim((string) $r->status)), ['1', 'active', 'enabled', 'on', 'true'], true);
                }

                $flagActive = true;
                if (property_exists($r, 'is_active') && $r->is_active !== null) {
                    $flagActive = ((int) $r->is_active) === 1;
                }

                if (!$statusActive || !$flagActive) {
                    continue;
                }

                $rawLogo = $r->logo_path ?? $r->icon ?? $r->logo ?? $r->image ?? $r->photo ?? null;
                $parsedPrefixes = property_exists($r, 'prefixes') ? $this->parsePrefixes($r->prefixes) : [];
                $acctType = strtolower(trim((string) ($r->account_type ?? 'both')));
                if (!in_array($acctType, ['prepaid', 'postpaid', 'both'], true)) {
                    $acctType = 'both';
                }

                $minAmt = (property_exists($r, 'min_amount') && $r->min_amount !== null)
                    ? max(1.0, (float) $r->min_amount)
                    : $defaults[$canonical]['min'];
                $maxAmt = (property_exists($r, 'max_amount') && $r->max_amount !== null)
                    ? max($minAmt, (float) $r->max_amount)
                    : $defaults[$canonical]['max'];

                $deduped[$canonical] = [
                    'id'             => (int) $r->id,
                    'name'           => $name !== '' ? $name : $defaults[$canonical]['name'],
                    'code'           => $canonical,
                    'short_code'     => $shortCode !== '' ? $shortCode : $canonical,
                    'slug'           => $defaults[$canonical]['slug'],
                    'account_type'   => $acctType,
                    'color'          => trim((string) ($r->color ?? '')) !== '' ? trim((string) $r->color) : $defaults[$canonical]['color'],
                    'service_charge' => max(0.0, round((float) ($r->service_charge ?? 0.0), 2)),
                    'sort_order'     => (int) ($r->sort_order ?? $defaults[$canonical]['sort_order']),
                    'logo_path'      => $rawLogo !== null && trim((string) $rawLogo) !== '' ? trim((string) $rawLogo) : null,
                    'logo_url'       => $this->resolveLogoUrl($rawLogo),
                    'icon'           => property_exists($r, 'icon') && trim((string) ($r->icon ?? '')) !== '' ? trim((string) $r->icon) : null,
                    'prefixes'       => !empty($parsedPrefixes) ? $parsedPrefixes : $defaults[$canonical]['prefixes'],
                    'min'            => $minAmt,
                    'max'            => $maxAmt,
                    'active'         => true,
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

            // Respect DB sort_order, then canonical order
            usort($ordered, function (array $a, array $b): int {
                if ($a['sort_order'] !== $b['sort_order']) {
                    return $a['sort_order'] <=> $b['sort_order'];
                }
                return array_search($a['code'], self::OPERATOR_ORDER, true)
                    <=> array_search($b['code'], self::OPERATOR_ORDER, true);
            });

            return !empty($ordered) ? array_values($ordered) : array_values($defaults);
        } catch (\Throwable $e) {
            Log::warning('FlexiloadController loadOperators error: ' . $e->getMessage());
            return array_values($defaults);
        }
    }

    /**
     * Resolve submitted operator strictly against DB-loaded operators (using code, short_code, name, then DB prefixes).
     */
    private function resolveOperatorFromDb(array $operators, string $input, string $phone): ?array
    {
        $canonicalInput = $this->mapCanonicalOperatorCode($input, $input, $input);

        if ($canonicalInput !== null) {
            foreach ($operators as $op) {
                if ($op['code'] === $canonicalInput) {
                    return $op;
                }
            }
        }

        // Auto-detect by DB prefixes
        $phonePrefix3 = substr($phone, 0, 3);
        foreach ($operators as $op) {
            foreach ($op['prefixes'] as $pfx) {
                if ($pfx !== '' && str_starts_with($phone, $pfx)) {
                    return $op;
                }
            }
            if (in_array($phonePrefix3, $op['prefixes'], true)) {
                return $op;
            }
        }

        return $operators[0] ?? null;
    }

    /**
     * Check if Admin explicitly enabled Manual Flexiload mode in settings tables.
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
     * Check if at least one active recharge API (DB or env/config) is connected.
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
     * Load available Regular & Drive offers so the Blade view can match by amount & operator.
     * Regular offers always deduct from Main Balance (`wallet => 'main'`).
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

                foreach ($q->limit(250)->get() as $row) {
                    $arr = (array) $row;
                    $price = (float) ($arr['offer_price'] ?? $arr['price'] ?? $arr['amount'] ?? 0);
                    if ($price <= 0) {
                        continue;
                    }

                    $rawType = strtolower((string) ($arr['offer_type'] ?? $arr['type'] ?? $arr['category'] ?? (str_contains($tbl, 'drive') ? 'drive' : 'regular')));
                    $type = str_contains($rawType, 'drive') ? 'drive' : 'regular';

                    $rawOp = strtoupper((string) ($arr['operator_code'] ?? $arr['operator'] ?? 'ALL'));
                    $opCode = $this->mapCanonicalOperatorCode($rawOp, $rawOp) ?? 'ALL';

                    $offers[] = [
                        'id'         => (int) ($arr['id'] ?? 0),
                        'table'      => $tbl,
                        'type'       => $type,
                        'wallet'     => $type === 'regular' ? 'main' : 'drive',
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

    /**
     * Authoritatively look up a submitted Regular Offer from DB so prices cannot be tampered with.
     * Returns null if not found; throws \RuntimeException if it is a Drive offer.
     */
    private function findRegularOfferById(int $offerId, ?string $preferredTable = null): ?array
    {
        $tables = self::REGULAR_OFFER_TABLES;
        if ($preferredTable !== null && in_array($preferredTable, self::OFFER_TABLES, true)) {
            if (str_contains($preferredTable, 'drive')) {
                throw new \RuntimeException('ড্রাইভ অফার ফ্লেক্সিলোড পেজ থেকে কেনা যাবে না! অনুগ্রহ করে Drive Offer পেজ ব্যবহার করুন।');
            }
            array_unshift($tables, $preferredTable);
            $tables = array_values(array_unique($tables));
        }

        foreach ($tables as $tbl) {
            if (!Schema::hasTable($tbl)) {
                continue;
            }
            try {
                $row = DB::table($tbl)->where('id', $offerId)->first();
                if (!$row) {
                    continue;
                }
                $arr = (array) $row;

                // Block Drive offers here so they don't deduct from Main Balance
                $rawType = strtolower((string) ($arr['offer_type'] ?? $arr['type'] ?? $arr['category'] ?? 'regular'));
                if (str_contains($rawType, 'drive')) {
                    throw new \RuntimeException('ড্রাইভ অফার ফ্লেক্সিলোড পেজ থেকে কেনা যাবে না! ড্রাইভ অফার Drive Balance থেকে কাটে।');
                }

                // Check active status
                if (isset($arr['status']) && trim((string) $arr['status']) !== '') {
                    if (!in_array(strtolower(trim((string) $arr['status'])), ['active', 'enabled', '1', 'on'], true)) {
                        throw new \RuntimeException('নির্বাচিত রেগুলার অফারটি বর্তমানে বন্ধ রয়েছে।');
                    }
                } elseif (isset($arr['is_active']) && ((int) $arr['is_active']) !== 1) {
                    throw new \RuntimeException('নির্বাচিত রেগুলার অফারটি বর্তমানে বন্ধ রয়েছে।');
                }

                $price = round((float) ($arr['offer_price'] ?? $arr['price'] ?? $arr['amount'] ?? 0), 2);
                if ($price <= 0) {
                    continue;
                }

                $rawOp = strtoupper((string) ($arr['operator_code'] ?? $arr['operator'] ?? 'ALL'));
                return [
                    'id'       => (int) ($arr['id'] ?? $offerId),
                    'table'    => $tbl,
                    'type'     => 'regular',
                    'operator' => $this->mapCanonicalOperatorCode($rawOp, $rawOp) ?? 'ALL',
                    'price'    => $price,
                    'title'    => (string) ($arr['title'] ?? $arr['name'] ?? $arr['package_name'] ?? ('Regular Offer ৳' . number_format($price, 0))),
                ];
            } catch (\RuntimeException $e) {
                throw $e;
            } catch (\Throwable $e) {
                Log::warning("FlexiloadController offer lookup [{$tbl}] skipped: " . $e->getMessage());
            }
        }

        return null;
    }

    /**
     * Match a regular offer by operator + exact amount (used when user types a regular offer amount).
     */
    private function matchRegularOfferByAmount(array $offers, string $operatorCode, float $amount): ?array
    {
        foreach ($offers as $offer) {
            if (($offer['type'] ?? '') !== 'regular') {
                continue;
            }
            $opMatch = ($offer['operator'] ?? 'ALL') === 'ALL' || ($offer['operator'] ?? '') === $operatorCode;
            if ($opMatch && abs(((float) $offer['price']) - $amount) < 0.01) {
                return $offer;
            }
        }
        return null;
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

    private function insertBalanceTransferLog(array $payload): void
    {
        if (!Schema::hasTable('balance_transfers')) {
            return;
        }
        try {
            $clean = [];
            foreach ($payload as $col => $val) {
                if (Schema::hasColumn('balance_transfers', $col)) {
                    $clean[$col] = $val;
                }
            }
            if (!empty($clean)) {
                DB::table('balance_transfers')->insert($clean);
            }
        } catch (\Throwable $e) {
            Log::warning('FlexiloadController balance_transfers insert skipped: ' . $e->getMessage());
        }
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

            $row = [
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
            ];

            $clean = [];
            foreach ($row as $col => $val) {
                if (Schema::hasColumn(self::QUEUE_TABLE, $col)) {
                    $clean[$col] = $val;
                }
            }
            if (!empty($clean)) {
                DB::table(self::QUEUE_TABLE)->insert($clean);
            }
        } catch (\Throwable $e) {
            Log::error('enqueueModemJob failed: ' . $e->getMessage());
        }
    }

    /**
     * Priority 1: Active APIs from `recharge_apis` (ordered by priority ASC) or env/config fallback.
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

                foreach ($q->get() as $api) {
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

                    $headers = ['Accept' => 'application/json'];
                    if ($apiKey !== '') {
                        $headers['Authorization'] = 'Bearer ' . $apiKey;
                        $headers['X-API-KEY'] = $apiKey;
                    }

                    $req = Http::timeout(20)->withHeaders($headers);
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
     * Resolve Firebase Admin SDK credentials JSON path safely (strictly outside public/).
     */
    private static function resolveFirebaseCredentialsPath(): ?string
    {
        $candidates = array_filter([
            trim((string) env('FIREBASE_CREDENTIALS', '')),
            trim((string) config('services.firebase.credentials', '')),
            storage_path('app/firebase/mubarak-digital-firebase-adminsdk-fbsvc-5d85971b8f.json'),
            base_path('storage/app/firebase/mubarak-digital-firebase-adminsdk-fbsvc-5d85971b8f.json'),
            dirname(base_path()) . '/demo5.mubkbd.top/storage/app/firebase/mubarak-digital-firebase-adminsdk-fbsvc-5d85971b8f.json',
            dirname(base_path()) . '/mubkbd.top/storage/app/firebase/mubarak-digital-firebase-adminsdk-fbsvc-5d85971b8f.json',
        ]);

        foreach ($candidates as $path) {
            if (is_file($path) && is_readable($path)) {
                return $path;
            }
        }

        foreach ([
            storage_path('app/firebase'),
            dirname(base_path()) . '/demo5.mubkbd.top/storage/app/firebase',
            dirname(base_path()) . '/mubkbd.top/storage/app/firebase',
        ] as $dir) {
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
     * Send direct Firebase FCM HTTP v1 push ONLY to active tokens belonging to $userId.
     * IMPORTANT: Does NOT save anything into notifications / website_notifications / user_notifications tables.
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
     * Call FlexiloadController::pushAdminOrderStatus($userId, 'success'|'cancelled', $phone, $amount, $opName, $reason)
     * Direct FCM HTTP v1 push ONLY — NO database notification writes.
     */
    public static function pushAdminOrderStatus(
        int $userId,
        string $status,
        string $phone,
        float $amount,
        string $operatorName = 'Flexiload',
        string $reason = ''
    ): bool {
        $isSuccess = in_array(strtolower(trim($status)), ['success', 'completed', 'approved', 'done'], true);
        $amtStr = number_format($amount, 2);
        $url = url('/user/history');
        $type = $isSuccess ? 'flexiload_success' : 'flexiload_cancelled';

        $title = $isSuccess
            ? "ফ্লেক্সিলোড সফল — ৳{$amtStr} ({$operatorName})"
            : "ফ্লেক্সিলোড ক্যান্সেল — ৳{$amtStr} ({$operatorName})";

        $body = $isSuccess
            ? "আপনার {$phone} নম্বরে ৳{$amtStr} রিচার্জ সফলভাবে সম্পন্ন হয়েছে।"
            : "আপনার {$phone} নম্বরে ৳{$amtStr} রিচার্জ রিকোয়েস্ট ক্যান্সেল করা হয়েছে।" . ($reason !== '' ? " কারণ: {$reason}" : '');

        return self::sendDirectFcmToUser($userId, $title, $body, $url, $type);
    }

    private function notifyRechargeResult(
        User $user,
        string $status,
        array $opInfo,
        string $phone,
        float $totalDeduct,
        float $updatedMainBalance,
        string $channel,
        bool $isRegularOffer,
        string $reason = ''
    ): void {
        $isSuccess = $status === 'success';
        $amtStr = number_format($totalDeduct, 2);
        $balStr = number_format($updatedMainBalance, 2);
        $label = $isRegularOffer ? 'রেগুলার অফার' : 'ফ্লেক্সিলোড';
        $url = url('/user/history');
        $type = ($isRegularOffer ? 'regular_offer_' : 'flexiload_') . ($isSuccess ? 'success' : 'cancelled');

        $title = $isSuccess
            ? "{$label} সফল — ৳{$amtStr} ({$opInfo['name']})"
            : "{$label} ক্যান্সেল — ৳{$amtStr} ({$opInfo['name']})";

        $body = $isSuccess
            ? "নম্বর {$phone}-এ ৳{$amtStr} {$label} সফল হয়েছে ({$channel})। বর্তমান Main Balance: ৳{$balStr}।"
            : "নম্বর {$phone}-এ ৳{$amtStr} {$label} সম্পন্ন হয়নি। কাটা ৳{$amtStr} Main Balance-এ রিটার্ন জমা হয়েছে। বর্তমান ব্যালেন্স: ৳{$balStr}।" . ($reason !== '' ? " কারণ: {$reason}" : '');

        // Direct FCM HTTP v1 push ONLY — NO DB notification table inserts
        self::sendDirectFcmToUser((int) $user->id, $title, $body, $url, $type);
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
        $mainBalance = $user ? $this->readRawMainBalance((int) $user->id, (float) ($user->balance ?? 0)) : 0.0;
        $manualModeForced = $this->isManualModeForced();
        $apiConnected = !$manualModeForced && $this->hasConnectedApi();

        return response()
            ->view($this->resolveViewName('index'), [
                'user'          => $user,
                'operators'     => $operators,
                'offers'        => $offers,
                'mainBalance'   => $mainBalance,
                'apiConnected'  => $apiConnected,
                'flexiloadMode' => $apiConnected ? 'auto' : 'manual',
                'nowDhaka'      => Carbon::now('Asia/Dhaka')->format('d M Y, h:i:s A'),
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
     * Mobile Recharge (Flexiload) & Regular Offer Store:
     * - Strictly deducts (amount + operator service_charge) from MAIN BALANCE ONLY (never Drive Balance).
     * - Drive offers are explicitly rejected on this endpoint.
     * - Loads strictly 5 unique operators (GP, RB, AT, BL, TT) from DB table `operators`.
     * - Auto API mode (when API connected & manual not forced) executes API -> SIM -> Personal MFS.
     * - Manual mode (or no API connected) saves status = 'pending' for Admin Panel approval/cancel.
     * - Push notifications are sent DIRECTLY via Firebase FCM HTTP v1 ONLY (zero DB notification saves).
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
            'number'      => ['required', 'string', 'min:11', 'max:18'],
            'operator'    => ['required', 'string', 'max:40'],
            'sim_type'    => ['required', 'in:prepaid,postpaid,skitto'],
            'amount'      => ['required', 'numeric', 'min:10', 'max:25000'],
            'pin'         => ['required', 'string', 'min:4', 'max:10'],
            'offer_id'    => ['nullable', 'integer', 'min:1'],
            'offer_table' => ['nullable', 'string', 'max:60'],
            'offer_type'  => ['nullable', 'string', 'max:30'],
            'offer_title' => ['nullable', 'string', 'max:180'],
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

        $rawOfferType = strtolower(trim((string) ($validated['offer_type'] ?? '')));
        if (str_contains($rawOfferType, 'drive')) {
            return back()->withInput()->with('error', 'ড্রাইভ অফার ফ্লেক্সিলোড পেজ থেকে কেনা যাবে না! ড্রাইভ অফার Drive Balance থেকে কাটে।');
        }

        $phone = $this->normalizeBdPhone((string) $validated['number']);
        if (!preg_match('/^01[3-9]\d{8}$/', $phone)) {
            return back()->withInput()->with('error', 'সঠিক ১১ ডিজিটের মোবাইল নম্বর দিন (যেমন: 017XXXXXXXX)।');
        }

        $operators = $this->loadOperators();
        $opInfo = $this->resolveOperatorFromDb($operators, (string) $validated['operator'], $phone);
        if (!$opInfo) {
            return back()->withInput()->with('error', 'নির্বাচিত অপারেটরটি বর্তমানে বন্ধ আছে।');
        }

        $simType = strtolower(trim((string) $validated['sim_type']));
        $dbAccountType = strtolower(trim((string) ($opInfo['account_type'] ?? 'both')));
        if ($simType === 'skitto') {
            if ($opInfo['code'] !== 'GP' || $dbAccountType === 'postpaid') {
                return back()->withInput()->with('error', 'Skitto শুধু Grameenphone (Prepaid) সিমের জন্য প্রযোজ্য।');
            }
        } elseif ($dbAccountType !== 'both' && $dbAccountType !== $simType) {
            return back()->withInput()->with(
                'error',
                $opInfo['name'] . ' অপারেটরে শুধু ' . strtoupper($dbAccountType) . ' রিচার্জ চালু আছে।'
            );
        }

        $amount = round((float) $validated['amount'], 2);
        $isRegularOffer = ($rawOfferType === 'regular' || $rawOfferType === 'regular_offer');
        $matchedOfferId = null;
        $matchedOfferTitle = trim((string) ($validated['offer_title'] ?? ''));

        // If an offer_id is submitted, verify from DB that it is a Regular Offer & lock its authoritative price
        if (!empty($validated['offer_id'])) {
            try {
                $dbOffer = $this->findRegularOfferById(
                    (int) $validated['offer_id'],
                    !empty($validated['offer_table']) ? (string) $validated['offer_table'] : null
                );
                if (!$dbOffer) {
                    return back()->withInput()->with('error', 'নির্বাচিত রেগুলার অফারটি পাওয়া যায়নি।');
                }
                if ($dbOffer['operator'] !== 'ALL' && $dbOffer['operator'] !== $opInfo['code']) {
                    return back()->withInput()->with('error', 'এই রেগুলার অফারটি নির্বাচিত অপারেটরের জন্য নয়।');
                }
                $amount = round((float) $dbOffer['price'], 2);
                $isRegularOffer = true;
                $matchedOfferId = (int) $dbOffer['id'];
                $matchedOfferTitle = (string) $dbOffer['title'];
            } catch (\RuntimeException $e) {
                return back()->withInput()->with('error', $e->getMessage());
            }
        } elseif (!$isRegularOffer) {
            // Auto-detect if entered amount matches an active Regular Offer for this operator
            $autoOffer = $this->matchRegularOfferByAmount($this->loadAvailableOffers(), $opInfo['code'], $amount);
            if ($autoOffer !== null) {
                $isRegularOffer = true;
                $matchedOfferId = !empty($autoOffer['id']) ? (int) $autoOffer['id'] : null;
                $matchedOfferTitle = (string) ($autoOffer['title'] ?? '');
            }
        }

        $minAmount = (float) ($opInfo['min'] ?? 10.0);
        $maxAmount = (float) ($opInfo['max'] ?? 25000.0);
        if ($amount < $minAmount || $amount > $maxAmount) {
            return back()->withInput()->with(
                'error',
                $opInfo['name'] . ' রিচার্জের সীমা ৳' . number_format($minAmount, 0) . ' থেকে ৳' . number_format($maxAmount, 0) . '।'
            );
        }

        $serviceCharge = max(0.0, round((float) ($opInfo['service_charge'] ?? 0.0), 2));
        $totalDeduct = round($amount + $serviceCharge, 2);
        $serviceType = $isRegularOffer ? 'regular_offer' : 'flexiload';
        $serviceLabel = $isRegularOffer ? 'রেগুলার অফার' : 'ফ্লেক্সিলোড';
        $trxId = ($isRegularOffer ? 'REG' : 'FLX') . strtoupper(Str::random(8));

        $updatedMainBalance = $this->readRawMainBalance((int) $authUser->id, (float) ($authUser->balance ?? 0));
        $recordId = null;
        $rechargeTable = $this->resolveRechargeTable();
        $manualModeForced = $this->isManualModeForced();
        $apiConnected = !$manualModeForced && $this->hasConnectedApi();

        // Atomic debit strictly from MAIN BALANCE (never drive_balance)
        try {
            DB::transaction(function () use (
                $authUser,
                $amount,
                $serviceCharge,
                $totalDeduct,
                &$updatedMainBalance,
                &$recordId,
                $rechargeTable,
                $phone,
                $opInfo,
                $simType,
                $trxId,
                $serviceType,
                $isRegularOffer,
                $matchedOfferId,
                $matchedOfferTitle,
                $manualModeForced
            ) {
                $lockedUser = DB::table('users')->where('id', $authUser->id)->lockForUpdate()->first();
                if (!$lockedUser) {
                    throw new \RuntimeException('ইউজার অ্যাকাউন্ট পাওয়া যায়নি।');
                }

                $balCol = $this->resolveMainBalanceColumn($lockedUser);
                if ($balCol === null) {
                    throw new \RuntimeException('Main Balance কলাম পাওয়া যায়নি।');
                }

                $currentBal = round((float) ($lockedUser->{$balCol} ?? 0), 2);
                if ($currentBal < $totalDeduct) {
                    $chargeNote = $serviceCharge > 0 ? ' (চার্জ ৳' . number_format($serviceCharge, 2) . ' সহ)' : '';
                    throw new \RuntimeException(
                        'পর্যাপ্ত Main Balance নেই! প্রয়োজন ৳' . number_format($totalDeduct, 2) . $chargeNote
                        . ' (আপনার Main Balance: ৳' . number_format($currentBal, 2) . ')'
                    );
                }

                $updatedMainBalance = round($currentBal - $totalDeduct, 2);
                DB::table('users')->where('id', $lockedUser->id)->update([
                    $balCol      => $updatedMainBalance,
                    'updated_at' => now(),
                ]);

                if ($rechargeTable) {
                    $row = ['created_at' => now(), 'updated_at' => now()];
                    if (Schema::hasColumn($rechargeTable, 'user_id')) $row['user_id'] = $lockedUser->id;
                    if (Schema::hasColumn($rechargeTable, 'number')) $row['number'] = $phone;
                    if (Schema::hasColumn($rechargeTable, 'phone')) $row['phone'] = $phone;
                    if (Schema::hasColumn($rechargeTable, 'operator')) $row['operator'] = $opInfo['code'];
                    if (Schema::hasColumn($rechargeTable, 'operator_id')) $row['operator_id'] = $opInfo['id'];
                    if (Schema::hasColumn($rechargeTable, 'operator_name')) $row['operator_name'] = $opInfo['name'];
                    if (Schema::hasColumn($rechargeTable, 'sim_type')) $row['sim_type'] = $simType;
                    if (Schema::hasColumn($rechargeTable, 'type')) $row['type'] = $serviceType;
                    if (Schema::hasColumn($rechargeTable, 'service_type')) $row['service_type'] = $serviceType;
                    if (Schema::hasColumn($rechargeTable, 'offer_type') && $isRegularOffer) $row['offer_type'] = 'regular';
                    if (Schema::hasColumn($rechargeTable, 'offer_id') && $matchedOfferId) $row['offer_id'] = $matchedOfferId;
                    if (Schema::hasColumn($rechargeTable, 'offer_title') && $matchedOfferTitle !== '') $row['offer_title'] = $matchedOfferTitle;
                    if (Schema::hasColumn($rechargeTable, 'wallet')) $row['wallet'] = 'main';
                    if (Schema::hasColumn($rechargeTable, 'balance_source')) $row['balance_source'] = 'main';
                    if (Schema::hasColumn($rechargeTable, 'amount')) $row['amount'] = $amount;
                    if (Schema::hasColumn($rechargeTable, 'charge')) $row['charge'] = $serviceCharge;
                    if (Schema::hasColumn($rechargeTable, 'service_charge')) $row['service_charge'] = $serviceCharge;
                    if (Schema::hasColumn($rechargeTable, 'total_amount')) $row['total_amount'] = $totalDeduct;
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

        // Manual mode forced -> Queue for Admin Panel immediately
        if ($manualModeForced) {
            $this->logPendingTransfer($authUser->id, $amount, $serviceCharge, $opInfo, $phone, $trxId, $isRegularOffer, $matchedOfferTitle);

            return back()->with(
                'success',
                "{$opInfo['name']} ({$phone}) নম্বরে ৳" . number_format($amount, 2)
                . " {$serviceLabel} রিকোয়েস্ট Main Balance থেকে কেটে জমা হয়েছে (TrxID: {$trxId})। অ্যাডমিন প্যানেল থেকে সফল বা ক্যান্সেল হলে সাথে সাথে নোটিফিকেশন পাবেন।"
            );
        }

        // Auto Execution Chain: API -> Retailer SIM -> Personal MFS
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

            $noteTag = $isRegularOffer
                ? ($opInfo['code'] . ' Regular Offer' . ($matchedOfferTitle !== '' ? ' - ' . $matchedOfferTitle : ''))
                : ($opInfo['code'] . ' Flexiload');

            $this->insertBalanceTransferLog([
                'sender_id'   => $authUser->id,
                'receiver_id' => 0,
                'amount'      => $amount,
                'charge'      => $serviceCharge,
                'source'      => 'main',
                'status'      => 'completed',
                'trx_id'      => $finalTrx,
                'note'        => $noteTag . ' (' . $phone . ') • ' . $usedChannel,
                'created_at'  => now(),
                'updated_at'  => now(),
            ]);

            $this->notifyRechargeResult($authUser, 'success', $opInfo, $phone, $totalDeduct, $updatedMainBalance, $usedChannel, $isRegularOffer);

            return back()->with(
                'success',
                "{$opInfo['name']} ({$phone}) নম্বরে ৳" . number_format($amount, 2)
                . " {$serviceLabel} সফল হয়েছে ({$usedChannel}, TrxID: {$finalTrx})। Main Balance: ৳" . number_format($updatedMainBalance, 2)
            );
        }

        // Not explicitly rejected (no API connected or ambiguous upstream response) -> keep pending for Admin Panel
        if (empty($apiAttempt['api_rejected'])) {
            if ($rechargeTable && $recordId) {
                $upd = ['updated_at' => now()];
                if (Schema::hasColumn($rechargeTable, 'status')) $upd['status'] = 'pending';
                if (Schema::hasColumn($rechargeTable, 'channel')) $upd['channel'] = $apiConnected ? 'Manual Review' : 'Manual';
                if (Schema::hasColumn($rechargeTable, 'mode')) $upd['mode'] = 'manual';
                if (Schema::hasColumn($rechargeTable, 'note') && $resultMsg !== '') $upd['note'] = $resultMsg;
                DB::table($rechargeTable)->where('id', $recordId)->update($upd);
            }

            $this->logPendingTransfer($authUser->id, $amount, $serviceCharge, $opInfo, $phone, $trxId, $isRegularOffer, $matchedOfferTitle);

            $pendingMsg = $apiConnected
                ? "{$opInfo['name']} ({$phone}) নম্বরে ৳" . number_format($amount, 2) . " {$serviceLabel} রিকোয়েস্ট ভেরিফিকেশনের জন্য পেন্ডিং আছে (TrxID: {$trxId})। অ্যাডমিন কনফার্ম বা ক্যান্সেল করলে সাথে সাথে পুশ নোটিফিকেশন পাবেন।"
                : "{$opInfo['name']} ({$phone}) নম্বরে ৳" . number_format($amount, 2) . " {$serviceLabel} রিকোয়েস্ট অ্যাডমিন প্যানেলে পেন্ডিং হিসেবে জমা হয়েছে (TrxID: {$trxId})। অ্যাডমিন সফল বা ক্যান্সেল করলে সাথে সাথে আপনার ফোনে পুশ নোটিফিকেশন যাবে।";

            return back()->with('success', $pendingMsg);
        }

        // Connected API explicitly rejected -> Auto-refund FULL ($totalDeduct = amount + service_charge) strictly to MAIN BALANCE
        DB::transaction(function () use (
            $authUser,
            $amount,
            $serviceCharge,
            $totalDeduct,
            &$updatedMainBalance,
            $rechargeTable,
            $recordId,
            $usedChannel,
            $resultMsg,
            $opInfo,
            $phone,
            $trxId,
            $isRegularOffer
        ) {
            $lockedUser = DB::table('users')->where('id', $authUser->id)->lockForUpdate()->first();
            if ($lockedUser) {
                $balCol = $this->resolveMainBalanceColumn($lockedUser) ?? 'balance';
                $updatedMainBalance = round(((float) ($lockedUser->{$balCol} ?? 0)) + $totalDeduct, 2);
                DB::table('users')->where('id', $lockedUser->id)->update([
                    $balCol      => $updatedMainBalance,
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

            $refundLabel = $isRegularOffer ? 'Regular Offer' : 'Flexiload';
            $this->insertBalanceTransferLog([
                'sender_id'   => 0,
                'receiver_id' => $authUser->id,
                'amount'      => $amount,
                'charge'      => $serviceCharge,
                'source'      => 'main',
                'status'      => 'refunded',
                'trx_id'      => 'REF' . $trxId,
                'note'        => "Auto Refund Failed {$refundLabel} ({$opInfo['code']} • {$phone})",
                'created_at'  => now(),
                'updated_at'  => now(),
            ]);
        });

        $this->notifyRechargeResult($authUser, 'cancelled', $opInfo, $phone, $totalDeduct, $updatedMainBalance, $usedChannel, $isRegularOffer, $resultMsg);

        return back()->withInput()->with(
            'error',
            "{$phone} নম্বরে {$serviceLabel} বাতিল হয়েছে ({$resultMsg})। কাটা ৳" . number_format($totalDeduct, 2)
            . " অটোমেটিক আপনার Main Balance-এ রিটার্ন জমা হয়েছে। বর্তমান ব্যালেন্স: ৳" . number_format($updatedMainBalance, 2)
        );
    }

    private function logPendingTransfer(
        int $userId,
        float $amount,
        float $serviceCharge,
        array $opInfo,
        string $phone,
        string $trxId,
        bool $isRegularOffer,
        string $offerTitle = ''
    ): void {
        $label = $isRegularOffer
            ? ($opInfo['code'] . ' Regular Offer' . ($offerTitle !== '' ? ' - ' . $offerTitle : ''))
            : ($opInfo['code'] . ' Flexiload');

        $this->insertBalanceTransferLog([
            'sender_id'   => $userId,
            'receiver_id' => 0,
            'amount'      => $amount,
            'charge'      => $serviceCharge,
            'source'      => 'main',
            'status'      => 'pending',
            'trx_id'      => $trxId,
            'note'        => $label . ' (' . $phone . ') • Manual Pending',
            'created_at'  => now(),
            'updated_at'  => now(),
        ]);
    }
}