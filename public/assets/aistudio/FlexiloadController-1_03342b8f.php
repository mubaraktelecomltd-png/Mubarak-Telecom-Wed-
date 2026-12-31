<?php

namespace App\Http\Controllers\User;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\NotificationService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use ReflectionMethod;
use Throwable;

class FlexiloadController extends Controller
{
    private ?int $activeUserId = null;
    private ?int $activeRecordId = null;

    private const QUEUE_TABLE = 'modem_recharge_queue';
    private const FCM_CHANNEL_ID = 'mubk_alerts';
    private const FCM_SCOPE = 'https://www.googleapis.com/auth/firebase.messaging';

    private const ADMIN_FLEXILOAD_PENDING_URL = '/admin/pending-requests/flexiload';
    private const ADMIN_REGULAR_PENDING_URL = '/admin/pending-requests/regular-pack';
    private const USER_HISTORY_URL = '/user/history';

    private const PIN_MAX_ATTEMPTS = 5;
    private const PIN_LOCKOUT_SECONDS = 300;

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

    private const DEFAULT_OPERATORS = [
        'GP' => ['id' => 1, 'name' => 'Grameenphone', 'slug' => 'gp',         'color' => '#0088cc', 'prefixes' => ['017', '013']],
        'RB' => ['id' => 2, 'name' => 'Robi',         'slug' => 'robi',       'color' => '#e31c23', 'prefixes' => ['018']],
        'AT' => ['id' => 3, 'name' => 'Airtel',       'slug' => 'airtel',     'color' => '#ed1c24', 'prefixes' => ['016']],
        'BL' => ['id' => 4, 'name' => 'Banglalink',   'slug' => 'banglalink', 'color' => '#f26522', 'prefixes' => ['019', '014']],
        'TT' => ['id' => 5, 'name' => 'Teletalk',     'slug' => 'teletalk',   'color' => '#00a651', 'prefixes' => ['015']],
    ];

    private function currentUser(Request $request): ?User
    {
        $user = $request->user('web') ?? Auth::guard('web')->user() ?? $request->user();
        return $user instanceof User ? $user : null;
    }

    private function resolveActiveUserId(): int
    {
        if (!empty($this->activeUserId) && $this->activeUserId > 0) {
            return $this->activeUserId;
        }
        return (int) (auth()->id() ?? 0);
    }

    private function normalizeDigits(string $raw): string
    {
        return strtr(trim($raw), [
            "\u{09E6}" => '0', "\u{09E7}" => '1', "\u{09E8}" => '2', "\u{09E9}" => '3', "\u{09EA}" => '4',
            "\u{09EB}" => '5', "\u{09EC}" => '6', "\u{09ED}" => '7', "\u{09EE}" => '8', "\u{09EF}" => '9',
            "\u{0660}" => '0', "\u{0661}" => '1', "\u{0662}" => '2', "\u{0663}" => '3', "\u{0664}" => '4',
            "\u{0665}" => '5', "\u{0666}" => '6', "\u{0667}" => '7', "\u{0668}" => '8', "\u{0669}" => '9',
        ]);
    }

    private function normalizeBdPhone(string $raw): string
    {
        $digits = preg_replace('/\D+/', '', $this->normalizeDigits($raw)) ?? '';
        if (str_starts_with($digits, '88001') && strlen($digits) === 14) {
            return substr($digits, 3);
        }
        if (str_starts_with($digits, '880') && strlen($digits) === 13) {
            return '0' . substr($digits, 3);
        }
        if (str_starts_with($digits, '88') && strlen($digits) === 13) {
            return substr($digits, 2);
        }
        if (str_starts_with($digits, '1') && strlen($digits) === 10) {
            return '0' . $digits;
        }
        return $digits;
    }

    private static function firstNonEmpty(array|object $source, array $keys): string
    {
        $arr = is_array($source) ? $source : (array) $source;
        foreach ($keys as $key) {
            if (!array_key_exists($key, $arr) || $arr[$key] === null) {
                continue;
            }
            $value = trim((string) $arr[$key]);
            if ($value !== '') {
                return $value;
            }
        }
        return '';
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

    private static function resolveOperatorTable(): ?string
    {
        foreach (self::OPERATOR_TABLES as $table) {
            if (Schema::hasTable($table)) {
                return $table;
            }
        }
        return null;
    }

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
        } catch (Throwable $e) {
            Log::warning('FlexiloadController main balance read failed.', ['message' => $e->getMessage()]);
        }
        return round($fallback, 2);
    }

    private static function mapCanonicalOperatorCode(string $rawName, string $rawCode = '', string $shortCode = ''): ?string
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
            $items = is_array($decoded) ? $decoded : (preg_split('/[\s,;|]+/', $str) ?: []);
        }

        $prefixes = [];
        foreach ($items as $item) {
            $digits = preg_replace('/\D+/', '', (string) $item) ?? '';
            if ($digits !== '') {
                $prefixes[] = $digits;
            }
        }

        return array_values(array_unique($prefixes));
    }

    /**
     * Resolve an asset/logo URL reliably across public/ and public/storage/.
     */
    private static function resolveLogoUrl(mixed $rawPath): ?string
    {
        $path = trim((string) ($rawPath ?? ''));
        if ($path === '') {
            return null;
        }

        if (str_starts_with($path, 'data:image/')) {
            return $path;
        }

        if (str_starts_with($path, '//')) {
            return 'https:' . $path;
        }

        if (filter_var($path, FILTER_VALIDATE_URL)) {
            return $path;
        }

        $normalized = ltrim(str_replace('\\', '/', $path), '/');
        $withoutPublic = ltrim((string) preg_replace('#^public/#i', '', $normalized), '/');
        $withoutStorage = ltrim((string) preg_replace('#^storage/#i', '', $withoutPublic), '/');

        if (is_file(public_path($withoutPublic))) {
            return asset($withoutPublic);
        }

        if (is_file(public_path('storage/' . $withoutStorage))) {
            return asset('storage/' . $withoutStorage);
        }

        // Preserve relative paths pointing to known public directories if disk check differs on shared hosts
        if (preg_match('#^(storage|uploads|images|assets)/#i', $withoutPublic) === 1) {
            return asset($withoutPublic);
        }

        return asset('storage/' . $withoutStorage);
    }

    /**
     * Look up a local fallback operator icon on disk when DB logo columns are empty.
     */
    private static function resolveOperatorFallbackLogoUrl(string $canonicalCode): ?string
    {
        $meta = self::DEFAULT_OPERATORS[$canonicalCode] ?? null;
        if (!$meta) {
            return null;
        }

        $names = array_values(array_unique([
            $meta['slug'],
            strtolower($canonicalCode),
            strtolower($meta['name']),
        ]));

        $dirs = [
            'images/operators',
            'assets/operators',
            'uploads/operators',
            'storage/operators',
            'images',
            'assets/images',
        ];

        $exts = ['png', 'webp', 'svg', 'jpg', 'jpeg'];

        foreach ($dirs as $dir) {
            foreach ($names as $name) {
                foreach ($exts as $ext) {
                    $rel = "{$dir}/{$name}.{$ext}";
                    if (is_file(public_path($rel))) {
                        return asset($rel);
                    }
                }
            }
        }

        return null;
    }

    private static function resolveBrandIconUrl(): ?string
    {
        foreach (self::SETTINGS_TABLES as $tbl) {
            if (!Schema::hasTable($tbl)) {
                continue;
            }
            try {
                if (Schema::hasColumn($tbl, 'setting_key') && Schema::hasColumn($tbl, 'setting_value')) {
                    $rows = DB::table($tbl)
                        ->whereIn('setting_key', ['site_logo', 'logo', 'app_logo', 'company_logo', 'favicon'])
                        ->pluck('setting_value', 'setting_key');
                    foreach (['site_logo', 'logo', 'app_logo', 'company_logo', 'favicon'] as $key) {
                        $url = self::resolveLogoUrl($rows[$key] ?? '');
                        if ($url !== null) {
                            return $url;
                        }
                    }
                } else {
                    $row = DB::table($tbl)->orderBy('id', 'asc')->first();
                    if ($row) {
                        $raw = self::firstNonEmpty($row, ['site_logo', 'logo', 'app_logo', 'company_logo', 'favicon']);
                        $url = self::resolveLogoUrl($raw);
                        if ($url !== null) {
                            return $url;
                        }
                    }
                }
            } catch (Throwable) {
                // Continue fallback lookup
            }
        }

        foreach (['favicon.png', 'favicon.ico', 'images/logo.png', 'assets/images/logo.png'] as $rel) {
            if (is_file(public_path($rel))) {
                return asset($rel);
            }
        }

        return null;
    }

    /**
     * Resolve a single operator icon URL by code/name (used by static push helpers too).
     */
    private static function resolveOperatorLogoByCode(string $rawOperator): ?string
    {
        $canonical = self::mapCanonicalOperatorCode($rawOperator, $rawOperator, $rawOperator);
        $opTable = self::resolveOperatorTable();

        if ($opTable && $canonical !== null) {
            try {
                foreach (DB::table($opTable)->get() as $row) {
                    $name = trim((string) ($row->name ?? $row->operator_name ?? ''));
                    $code = strtoupper(trim((string) ($row->code ?? $row->opcode ?? '')));
                    $short = strtoupper(trim((string) ($row->short_code ?? '')));
                    if (self::mapCanonicalOperatorCode($name, $code, $short) !== $canonical) {
                        continue;
                    }
                    $rawLogo = self::firstNonEmpty($row, ['logo_path', 'logo_url', 'logo', 'icon_url', 'icon', 'image', 'photo']);
                    $url = self::resolveLogoUrl($rawLogo);
                    if ($url !== null) {
                        return $url;
                    }
                }
            } catch (Throwable) {
                // Fall back to local disk or brand icon
            }
        }

        if ($canonical !== null) {
            $diskUrl = self::resolveOperatorFallbackLogoUrl($canonical);
            if ($diskUrl !== null) {
                return $diskUrl;
            }
        }

        return self::resolveBrandIconUrl();
    }

    /**
     * Load strictly the 5 canonical BD operators (GP, RB, AT, BL, TT) from DB table `operators`.
     * Exposes `logo`, `logo_url`, `logo_path`, `icon`, `icon_url` so every Blade view renders exact icons.
     */
    private function loadOperators(): array
    {
        $defaults = [];
        $order = 1;
        foreach (self::OPERATOR_ORDER as $code) {
            $meta = self::DEFAULT_OPERATORS[$code];
            $fallbackLogo = self::resolveOperatorFallbackLogoUrl($code);
            $defaults[$code] = [
                'id'             => $meta['id'],
                'name'           => $meta['name'],
                'code'           => $code,
                'short_code'     => $code,
                'slug'           => $meta['slug'],
                'account_type'   => 'both',
                'color'          => $meta['color'],
                'service_charge' => 0.00,
                'sort_order'     => $order++,
                'logo'           => $fallbackLogo,
                'logo_path'      => $fallbackLogo,
                'logo_url'       => $fallbackLogo,
                'icon'           => $fallbackLogo,
                'icon_url'       => $fallbackLogo,
                'prefixes'       => $meta['prefixes'],
                'min'            => 10.0,
                'max'            => 25000.0,
                'active'         => true,
            ];
        }

        $opTable = self::resolveOperatorTable();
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
                $canonical = self::mapCanonicalOperatorCode($name, $rawCode, $shortCode);

                if ($canonical === null || isset($deduped[$canonical])) {
                    continue;
                }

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

                $rawLogo = self::firstNonEmpty($r, ['logo_path', 'logo_url', 'logo', 'icon_url', 'icon', 'image', 'photo']);
                $resolvedLogo = self::resolveLogoUrl($rawLogo) ?? $defaults[$canonical]['logo_url'];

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
                    'logo'           => $resolvedLogo,
                    'logo_path'      => $rawLogo !== '' ? $rawLogo : $resolvedLogo,
                    'logo_url'       => $resolvedLogo,
                    'icon'           => $resolvedLogo,
                    'icon_url'       => $resolvedLogo,
                    'prefixes'       => !empty($parsedPrefixes) ? $parsedPrefixes : $defaults[$canonical]['prefixes'],
                    'min'            => $minAmt,
                    'max'            => $maxAmt,
                    'active'         => true,
                ];
            }

            if (empty($deduped)) {
                return array_values($defaults);
            }

            $ordered = array_values($deduped);
            usort($ordered, static function (array $a, array $b): int {
                if ($a['sort_order'] !== $b['sort_order']) {
                    return $a['sort_order'] <=> $b['sort_order'];
                }
                return array_search($a['code'], self::OPERATOR_ORDER, true)
                    <=> array_search($b['code'], self::OPERATOR_ORDER, true);
            });

            return $ordered;
        } catch (Throwable $e) {
            Log::warning('FlexiloadController loadOperators failed.', ['message' => $e->getMessage()]);
            return array_values($defaults);
        }
    }

    private function resolveOperatorFromDb(array $operators, string $input, string $phone): ?array
    {
        $canonicalInput = self::mapCanonicalOperatorCode($input, $input, $input);

        if ($canonicalInput !== null) {
            foreach ($operators as $op) {
                if ($op['code'] === $canonicalInput) {
                    return $op;
                }
            }
        }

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
            } catch (Throwable $e) {
                Log::warning("FlexiloadController settings read [{$tbl}] skipped.", ['message' => $e->getMessage()]);
            }
        }

        return false;
    }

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
            } catch (Throwable $e) {
                Log::warning('FlexiloadController API check failed.', ['message' => $e->getMessage()]);
            }
        }

        $apiUrl = trim((string) (config('services.flexiload.api_url') ?: env('FLEXILOAD_API_URL', '')));
        $apiKey = trim((string) (config('services.flexiload.api_key') ?: env('FLEXILOAD_API_KEY', '')));

        return $apiUrl !== '' && $apiKey !== '';
    }

    private function loadAvailableOffers(array $operators = []): array
    {
        $opIndex = [];
        foreach ($operators as $op) {
            $opIndex[strtoupper((string) $op['code'])] = $op;
        }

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
                    $opCode = self::mapCanonicalOperatorCode($rawOp, $rawOp) ?? 'ALL';
                    $opMeta = $opIndex[$opCode] ?? null;

                    $offers[] = [
                        'id'             => (int) ($arr['id'] ?? 0),
                        'table'          => $tbl,
                        'type'           => $type,
                        'wallet'         => $type === 'regular' ? 'main' : 'drive',
                        'operator'       => $opCode,
                        'operator_logo'  => $opMeta['logo_url'] ?? null,
                        'operator_icon'  => $opMeta['icon_url'] ?? null,
                        'operator_color' => $opMeta['color'] ?? '#0284c7',
                        'price'          => round($price, 2),
                        'title'          => (string) ($arr['title'] ?? $arr['name'] ?? $arr['package_name'] ?? ('BDT ' . number_format($price, 0) . ' Offer')),
                        'validity'       => (string) ($arr['validity'] ?? $arr['duration'] ?? ''),
                        'commission'     => round((float) ($arr['commission'] ?? $arr['cashback'] ?? 0), 2),
                    ];
                }
            } catch (Throwable $e) {
                Log::warning("FlexiloadController offer table [{$tbl}] skipped.", ['message' => $e->getMessage()]);
            }
        }

        return $offers;
    }

    private function findRegularOfferById(int $offerId, ?string $preferredTable = null): ?array
    {
        $tables = self::REGULAR_OFFER_TABLES;
        if ($preferredTable !== null && in_array($preferredTable, self::OFFER_TABLES, true)) {
            if (str_contains($preferredTable, 'drive')) {
                throw new \RuntimeException('Drive offers cannot be purchased from the Flexiload page. Please use the Drive Offer page.');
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

                $rawType = strtolower((string) ($arr['offer_type'] ?? $arr['type'] ?? $arr['category'] ?? 'regular'));
                if (str_contains($rawType, 'drive')) {
                    throw new \RuntimeException('Drive offers cannot be purchased from the Flexiload page. Drive offers deduct from Drive Balance.');
                }

                if (isset($arr['status']) && trim((string) $arr['status']) !== '') {
                    if (!in_array(strtolower(trim((string) $arr['status'])), ['active', 'enabled', '1', 'on'], true)) {
                        throw new \RuntimeException('The selected regular offer is currently unavailable.');
                    }
                } elseif (isset($arr['is_active']) && ((int) $arr['is_active']) !== 1) {
                    throw new \RuntimeException('The selected regular offer is currently unavailable.');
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
                    'operator' => self::mapCanonicalOperatorCode($rawOp, $rawOp) ?? 'ALL',
                    'price'    => $price,
                    'title'    => (string) ($arr['title'] ?? $arr['name'] ?? $arr['package_name'] ?? ('Regular Offer BDT ' . number_format($price, 0))),
                ];
            } catch (\RuntimeException $e) {
                throw $e;
            } catch (Throwable $e) {
                Log::warning("FlexiloadController offer lookup [{$tbl}] skipped.", ['message' => $e->getMessage()]);
            }
        }

        return null;
    }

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
        } catch (Throwable) {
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
        } catch (Throwable $e) {
            Log::warning('FlexiloadController balance_transfers insert skipped.', ['message' => $e->getMessage()]);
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
            Log::warning('FlexiloadController enqueueModemJob skipped: queue table missing.');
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
        } catch (Throwable $e) {
            Log::error('FlexiloadController enqueueModemJob failed.', ['message' => $e->getMessage()]);
        }
    }

    /**
     * Priority 1: Active APIs from `recharge_apis` (ordered by priority ASC) or config/env fallback.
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
                            'message'      => "Recharge completed via {$providerName} API.",
                        ];
                    }

                    if (in_array($statusVal, ['failed', 'cancelled', 'canceled', 'rejected', 'error', 'false', '0'], true)) {
                        $lastErrorMsg = trim((string) ($json['message'] ?? $json['error'] ?? "{$providerName} API rejected the recharge request."));
                        return [
                            'success'      => false,
                            'connected'    => true,
                            'api_rejected' => true,
                            'channel'      => 'API (' . $providerName . ')',
                            'message'      => $lastErrorMsg !== '' ? $lastErrorMsg : 'API rejected the recharge request.',
                        ];
                    }

                    $lastErrorMsg = trim((string) ($json['message'] ?? "Unexpected response from {$providerName} API."));
                }
            } catch (Throwable $e) {
                Log::warning('Flexiload DB API routing failed.', ['message' => $e->getMessage()]);
                $lastErrorMsg = 'API connection failed.';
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
                        'message'      => 'Recharge completed via API.',
                    ];
                }

                if (in_array($statusVal, ['failed', 'cancelled', 'canceled', 'rejected', 'error', 'false', '0'], true)) {
                    $msg = trim((string) ($json['message'] ?? $json['error'] ?? 'API rejected the recharge request.'));
                    return [
                        'success'      => false,
                        'connected'    => true,
                        'api_rejected' => true,
                        'channel'      => 'API Connect',
                        'message'      => $msg !== '' ? $msg : 'API rejected the recharge request.',
                    ];
                }

                $lastErrorMsg = trim((string) ($json['message'] ?? 'No confirmation received from API.'));
            } catch (Throwable $e) {
                Log::warning('Flexiload env API failed.', ['message' => $e->getMessage()]);
                $lastErrorMsg = 'API connection failed.';
            }
        }

        return [
            'success'      => false,
            'connected'    => $connectedAny,
            'api_rejected' => false,
            'channel'      => 'API',
            'message'      => $lastErrorMsg !== '' ? $lastErrorMsg : 'No active recharge API is connected.',
        ];
    }

    /**
     * Priority 2: Active Operator Retailer SIM with sufficient balance and daily limit.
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
                    DB::transaction(function () use ($tbl, $sim, $balCol, $amount, &$debited): void {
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
                            'message' => $opInfo['name'] . ' Retailer SIM recharge queued successfully.',
                        ];
                    }
                }
            } catch (Throwable $e) {
                Log::warning("Retailer SIM [{$tbl}] error.", ['message' => $e->getMessage()]);
            }
        }

        return ['success' => false, 'channel' => 'Retailer SIM', 'message' => 'No active Retailer SIM with sufficient balance.'];
    }

    /**
     * Priority 3: Active Personal bKash / Nagad / Rocket account with sufficient balance.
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
            } catch (Throwable $e) {
                Log::warning("Personal MFS scan [{$tbl}] failed.", ['message' => $e->getMessage()]);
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
                DB::transaction(function () use ($tbl, $row, $amount, &$updated): void {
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
                        'message' => "Automated recharge queued via Personal {$niceName}.",
                    ];
                }
            } catch (Throwable $e) {
                Log::warning("Personal MFS [{$mfs}] deduction failed.", ['message' => $e->getMessage()]);
            }
        }

        return [
            'success' => false,
            'channel' => 'None',
            'message' => 'No active automated channel with sufficient balance.',
        ];
    }

    /**
     * Resolve Firebase Admin SDK credentials JSON strictly via config/env or storage directory glob.
     * Never exposes or hardcodes private JSON filenames.
     */
    private static function resolveFcmV1Config(): ?array
    {
        $configuredPaths = array_filter([
            trim((string) config('firebase.credentials', '')),
            trim((string) config('firebase.projects.app.credentials.file', '')),
            trim((string) config('services.firebase.credentials', '')),
            trim((string) env('FIREBASE_CREDENTIALS', '')),
            trim((string) env('GOOGLE_APPLICATION_CREDENTIALS', '')),
        ]);

        $credPath = null;
        foreach ($configuredPaths as $rawPath) {
            $candidate = str_starts_with($rawPath, '/') ? $rawPath : base_path($rawPath);
            if (is_file($candidate) && is_readable($candidate)) {
                $credPath = $candidate;
                break;
            }
        }

        if ($credPath === null) {
            foreach ([storage_path('app/firebase'), base_path('storage/app/firebase')] as $dir) {
                if (!is_dir($dir)) {
                    continue;
                }
                foreach (glob($dir . '/*.json') ?: [] as $file) {
                    if (is_file($file) && is_readable($file)) {
                        $credPath = $file;
                        break 2;
                    }
                }
            }
        }

        if ($credPath === null) {
            Log::error('Flexiload FCM v1 credentials JSON not found in configured path or storage/app/firebase.');
            return null;
        }

        $creds = json_decode((string) file_get_contents($credPath), true);
        if (!is_array($creds) || empty($creds['client_email']) || empty($creds['private_key'])) {
            Log::error('Flexiload FCM v1 credentials JSON is invalid or missing required keys.');
            return null;
        }

        $projectId = trim((string) ($creds['project_id'] ?? config('firebase.project_id', env('FIREBASE_PROJECT_ID', ''))));
        if ($projectId === '') {
            Log::error('Flexiload FCM v1 project_id is missing.');
            return null;
        }

        return [
            'project_id'   => $projectId,
            'client_email' => (string) $creds['client_email'],
            'private_key'  => (string) $creds['private_key'],
        ];
    }

    private static function base64UrlEncode(string $data): string
    {
        return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
    }

    private static function resolveDirectOAuthToken(array $cfg): ?string
    {
        $cacheKey = 'mubk_fcm_v1_oauth_token_' . md5($cfg['client_email']);
        $cached = Cache::get($cacheKey);
        if (is_string($cached) && $cached !== '') {
            return $cached;
        }

        $now = time();
        $header = self::base64UrlEncode((string) json_encode(['alg' => 'RS256', 'typ' => 'JWT']));
        $payload = self::base64UrlEncode((string) json_encode([
            'iss'   => $cfg['client_email'],
            'scope' => self::FCM_SCOPE,
            'aud'   => 'https://oauth2.googleapis.com/token',
            'iat'   => $now,
            'exp'   => $now + 3600,
        ]));

        $signature = '';
        if (!openssl_sign("{$header}.{$payload}", $signature, $cfg['private_key'], OPENSSL_ALGO_SHA256)) {
            Log::error('Flexiload FCM v1 JWT signing failed.');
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

            Log::error('Flexiload FCM v1 OAuth token exchange failed.', [
                'status' => $resp->status(),
                'body'   => $resp->body(),
            ]);
        } catch (Throwable $e) {
            Log::error('Flexiload FCM v1 OAuth token exception.', ['message' => $e->getMessage()]);
        }

        return null;
    }

    private static function updateTokenDeliveryState(string $token, bool $success, ?string $error = null, bool $deactivate = false): void
    {
        if (!Schema::hasTable('fcm_tokens')) {
            return;
        }

        try {
            $cols = Schema::getColumnListing('fcm_tokens');
            $upd = [];

            if (in_array('updated_at', $cols, true)) {
                $upd['updated_at'] = now();
            }
            if ($success) {
                if (in_array('last_used_at', $cols, true)) {
                    $upd['last_used_at'] = now();
                }
                if (in_array('last_error', $cols, true)) {
                    $upd['last_error'] = null;
                }
            } else {
                if (in_array('last_error', $cols, true) && $error !== null) {
                    $upd['last_error'] = Str::limit($error, 240);
                }
                if ($deactivate && in_array('is_active', $cols, true)) {
                    $upd['is_active'] = 0;
                }
            }

            if (empty($upd)) {
                return;
            }

            $q = DB::table('fcm_tokens');
            $hasToken = in_array('token', $cols, true);
            $hasFcmToken = in_array('fcm_token', $cols, true);

            if ($hasToken && $hasFcmToken) {
                $q->where(static function ($sub) use ($token): void {
                    $sub->where('token', $token)->orWhere('fcm_token', $token);
                });
            } elseif ($hasToken) {
                $q->where('token', $token);
            } elseif ($hasFcmToken) {
                $q->where('fcm_token', $token);
            } else {
                return;
            }

            $q->update($upd);
        } catch (Throwable) {
            // Non-blocking state update
        }
    }

    /**
     * Direct Firebase FCM HTTP v1 sender supporting Android & WebPush with operator icons.
     * NEVER inserts into `notifications` or `user_notifications`.
     *
     * @param array<int, string> $tokens
     * @param array<string, mixed> $data
     * @return array{sent: int, failed: int}
     */
    private static function sendDirectFcmHttpV1(
        array $tokens,
        string $title,
        string $body,
        array $data,
        ?string $iconUrl = null,
        bool $requireInteraction = false
    ): array {
        $tokens = array_values(array_unique(array_filter(
            array_map(static fn ($t) => trim((string) $t), $tokens),
            static fn (string $t) => strlen($t) >= 20
        )));

        if (empty($tokens)) {
            return ['sent' => 0, 'failed' => 0];
        }

        $cfg = self::resolveFcmV1Config();
        if (!$cfg) {
            return ['sent' => 0, 'failed' => count($tokens)];
        }

        $accessToken = self::resolveDirectOAuthToken($cfg);
        if (!$accessToken) {
            return ['sent' => 0, 'failed' => count($tokens)];
        }

        $brandIcon = self::resolveBrandIconUrl();
        $effectiveIcon = ($iconUrl !== null && trim($iconUrl) !== '') ? trim($iconUrl) : $brandIcon;
        $isHttpsIcon = $effectiveIcon !== null && str_starts_with($effectiveIcon, 'https://') && filter_var($effectiveIcon, FILTER_VALIDATE_URL);
        $isValidIcon = $effectiveIcon !== null && filter_var($effectiveIcon, FILTER_VALIDATE_URL);

        $stringData = [];
        foreach ($data as $k => $v) {
            if (is_scalar($v)) {
                $stringData[(string) $k] = (string) $v;
            }
        }
        $stringData['title'] = $title;
        $stringData['body'] = $body;
        $stringData['message'] = $body;
        if ($isValidIcon) {
            $stringData['icon'] = $effectiveIcon;
            $stringData['image'] = $effectiveIcon;
            $stringData['operator_icon'] = $effectiveIcon;
        }

        $clickUrl = (string) ($stringData['click_action'] ?? $stringData['url'] ?? url(self::USER_HISTORY_URL));
        $tag = (string) ($stringData['tag'] ?? 'mubk-flexiload');
        $endpoint = "https://fcm.googleapis.com/v1/projects/{$cfg['project_id']}/messages:send";

        $sent = 0;
        $failed = 0;

        foreach ($tokens as $tok) {
            $androidNotif = [
                'channel_id' => self::FCM_CHANNEL_ID,
                'sound'      => 'default',
            ];
            if ($isHttpsIcon) {
                $androidNotif['image'] = $effectiveIcon;
            }

            $webNotif = [
                'title'              => $title,
                'body'               => $body,
                'tag'                => $tag,
                'requireInteraction' => $requireInteraction,
                'renotify'           => true,
            ];
            if ($isValidIcon) {
                $webNotif['icon'] = $effectiveIcon;
            }
            if ($brandIcon !== null && filter_var($brandIcon, FILTER_VALIDATE_URL)) {
                $webNotif['badge'] = $brandIcon;
            } elseif ($isValidIcon) {
                $webNotif['badge'] = $effectiveIcon;
            }

            $message = [
                'message' => [
                    'token'        => $tok,
                    'notification' => [
                        'title' => $title,
                        'body'  => $body,
                    ],
                    'data'         => $stringData,
                    'android'      => [
                        'priority'     => 'HIGH',
                        'notification' => $androidNotif,
                    ],
                    'webpush'      => [
                        'headers'      => ['Urgency' => 'high'],
                        'notification' => $webNotif,
                        'fcm_options'  => ['link' => $clickUrl],
                    ],
                ],
            ];

            if ($isHttpsIcon) {
                $message['message']['notification']['image'] = $effectiveIcon;
            }

            try {
                $resp = Http::timeout(12)->withToken($accessToken)->post($endpoint, $message);

                if ($resp->successful()) {
                    $sent++;
                    self::updateTokenDeliveryState($tok, true);
                    continue;
                }

                $failed++;
                $status = $resp->status();
                $respBody = $resp->body();
                Log::error('Flexiload FCM v1 delivery failed.', [
                    'status' => $status,
                    'body'   => Str::limit($respBody, 400),
                ]);

                if ($status === 401) {
                    Cache::forget('mubk_fcm_v1_oauth_token_' . md5($cfg['client_email']));
                    $failed += max(0, count($tokens) - ($sent + $failed));
                    break;
                }

                $isDeadToken = $status === 404
                    || str_contains($respBody, 'UNREGISTERED')
                    || str_contains($respBody, 'NOT_FOUND')
                    || str_contains($respBody, 'SENDER_ID_MISMATCH')
                    || str_contains($respBody, 'registration token is not a valid');

                self::updateTokenDeliveryState($tok, false, "HTTP {$status}: {$respBody}", $isDeadToken);
            } catch (Throwable $e) {
                $failed++;
                Log::error('Flexiload FCM v1 exception.', ['message' => $e->getMessage()]);
                self::updateTokenDeliveryState($tok, false, $e->getMessage(), false);
            }
        }

        return ['sent' => $sent, 'failed' => $failed];
    }

    /** @return array<int, string> */
    private function resolveActiveAdminTokens(): array
    {
        $tokens = [];

        if (Schema::hasTable('fcm_tokens')) {
            $cols = Schema::getColumnListing('fcm_tokens');
            $tokenCols = array_values(array_intersect(['fcm_token', 'token'], $cols));

            if (!empty($tokenCols)) {
                $hasIsActive = in_array('is_active', $cols, true);
                $hasAdminId = in_array('admin_id', $cols, true);
                $hasIsAdmin = in_array('is_admin', $cols, true);
                $hasRole = in_array('role', $cols, true);
                $hasOwnerScope = in_array('owner_scope', $cols, true);
                $hasUserId = in_array('user_id', $cols, true);

                $adminUserIds = $hasUserId ? $this->resolveAdminUserIds() : [];
                $hasAnyMarker = $hasAdminId || $hasIsAdmin || $hasRole || $hasOwnerScope || !empty($adminUserIds);

                if ($hasAnyMarker) {
                    $query = DB::table('fcm_tokens');
                    if ($hasIsActive) {
                        $query->where('is_active', 1);
                    }

                    $query->where(static function ($q) use (
                        $hasAdminId,
                        $hasIsAdmin,
                        $hasRole,
                        $hasOwnerScope,
                        $adminUserIds
                    ): void {
                        $applied = false;
                        $roles = ['admin', 'super_admin', 'superadmin', 'manager', 'staff'];

                        if ($hasAdminId) {
                            $q->whereNotNull('admin_id')->where('admin_id', '>', 0);
                            $applied = true;
                        }
                        if ($hasIsAdmin) {
                            $applied ? $q->orWhere('is_admin', 1) : $q->where('is_admin', 1);
                            $applied = true;
                        }
                        if ($hasRole) {
                            $applied ? $q->orWhereIn('role', $roles) : $q->whereIn('role', $roles);
                            $applied = true;
                        }
                        if ($hasOwnerScope) {
                            $applied ? $q->orWhere('owner_scope', 'admin') : $q->where('owner_scope', 'admin');
                            $applied = true;
                        }
                        if (!empty($adminUserIds)) {
                            $applied ? $q->orWhereIn('user_id', $adminUserIds) : $q->whereIn('user_id', $adminUserIds);
                        }
                    });

                    foreach ($query->get($tokenCols) as $row) {
                        foreach ($tokenCols as $tc) {
                            $t = trim((string) ($row->{$tc} ?? ''));
                            if (strlen($t) >= 20) {
                                $tokens[] = $t;
                            }
                        }
                    }
                }
            }
        }

        if (Schema::hasTable('admins') && Schema::hasColumn('admins', 'fcm_token')) {
            try {
                $adminQuery = DB::table('admins')->whereNotNull('fcm_token')->where('fcm_token', '<>', '');
                if (Schema::hasColumn('admins', 'is_active')) {
                    $adminQuery->where('is_active', 1);
                } elseif (Schema::hasColumn('admins', 'status')) {
                    $adminQuery->whereIn('status', [1, '1', 'active', 'ACTIVE']);
                }
                foreach ($adminQuery->pluck('fcm_token') as $t) {
                    $t = trim((string) $t);
                    if (strlen($t) >= 20) {
                        $tokens[] = $t;
                    }
                }
            } catch (Throwable) {
                // Optional table lookup
            }
        }

        return array_values(array_unique($tokens));
    }

    /** @return array<int, int> */
    private function resolveAdminUserIds(): array
    {
        if (!Schema::hasTable('users')) {
            return [];
        }

        $cols = Schema::getColumnListing('users');
        $hasIsAdmin = in_array('is_admin', $cols, true);
        $hasRole = in_array('role', $cols, true);
        $hasUserType = in_array('user_type', $cols, true);
        $hasType = in_array('type', $cols, true);

        if (!$hasIsAdmin && !$hasRole && !$hasUserType && !$hasType) {
            return [];
        }

        try {
            $roles = ['admin', 'super_admin', 'superadmin', 'manager', 'staff'];
            return DB::table('users')
                ->where(static function ($q) use ($hasIsAdmin, $hasRole, $hasUserType, $hasType, $roles): void {
                    $applied = false;
                    if ($hasIsAdmin) {
                        $q->where('is_admin', 1);
                        $applied = true;
                    }
                    if ($hasRole) {
                        $applied ? $q->orWhereIn('role', $roles) : $q->whereIn('role', $roles);
                        $applied = true;
                    }
                    if ($hasUserType) {
                        $applied ? $q->orWhereIn('user_type', $roles) : $q->whereIn('user_type', $roles);
                        $applied = true;
                    }
                    if ($hasType) {
                        $applied ? $q->orWhereIn('type', $roles) : $q->whereIn('type', $roles);
                    }
                })
                ->pluck('id')
                ->map(static fn ($id) => (int) $id)
                ->all();
        } catch (Throwable) {
            return [];
        }
    }

    /** @return array<string, mixed> */
    private function collectAdminTokenDiagnostics(): array
    {
        $info = [
            'has_fcm_tokens_table' => Schema::hasTable('fcm_tokens'),
            'has_admins_fcm_col'   => Schema::hasTable('admins') && Schema::hasColumn('admins', 'fcm_token'),
            'total_tokens'         => 0,
            'active_tokens'        => 0,
        ];

        if ($info['has_fcm_tokens_table']) {
            try {
                $info['total_tokens'] = (int) DB::table('fcm_tokens')->count();
                if (Schema::hasColumn('fcm_tokens', 'is_active')) {
                    $info['active_tokens'] = (int) DB::table('fcm_tokens')->where('is_active', 1)->count();
                }
            } catch (Throwable) {
                // Ignore diagnostic failure
            }
        }

        return $info;
    }

    private function resolveNotificationService(): ?NotificationService
    {
        try {
            if (class_exists(NotificationService::class)) {
                return app(NotificationService::class);
            }
        } catch (Throwable $e) {
            Log::warning('Flexiload NotificationService resolution failed.', ['message' => $e->getMessage()]);
        }
        return null;
    }

    /**
     * Dispatch instant Admin Panel push via NotificationService first, falling back to direct FCM HTTP v1
     * strictly if NotificationService skips or sends 0 (no duplicate push).
     */
    private function dispatchAdminPushImmediately(
        string $title,
        string $body,
        array $data,
        ?string $iconUrl,
        int $recordId
    ): void {
        $tokens = $this->resolveActiveAdminTokens();
        if (empty($tokens)) {
            Log::error('Flexiload admin FCM push diagnostic: no active admin token matched.', [
                'record_id'   => $recordId,
                'diagnostics' => $this->collectAdminTokenDiagnostics(),
            ]);
            return;
        }

        $notifier = $this->resolveNotificationService();
        $sent = 0;

        if ($notifier !== null && method_exists($notifier, 'sendFcmToTokens')) {
            try {
                $reflection = new ReflectionMethod($notifier, 'sendFcmToTokens');
                $paramCount = $reflection->getNumberOfParameters();

                $result = match (true) {
                    $paramCount >= 6 => $notifier->sendFcmToTokens($tokens, $title, $body, $data, null, true),
                    $paramCount === 5 => $notifier->sendFcmToTokens($tokens, $title, $body, $data, null),
                    default => $notifier->sendFcmToTokens($tokens, $title, $body, $data),
                };

                $sent = (int) ($result['sent'] ?? 0);
                if ($sent > 0) {
                    return;
                }

                Log::error('Flexiload NotificationService sent 0 admin pushes; trying direct FCM HTTP v1 fallback.', [
                    'record_id' => $recordId,
                    'matched'   => count($tokens),
                    'failed'    => (int) ($result['failed'] ?? 0),
                    'skipped'   => (bool) ($result['skipped'] ?? false),
                ]);
            } catch (Throwable $e) {
                Log::error('Flexiload NotificationService admin push exception; trying direct FCM HTTP v1 fallback.', [
                    'record_id' => $recordId,
                    'message'   => $e->getMessage(),
                ]);
            }
        }

        if ($sent <= 0) {
            $fallbackResult = self::sendDirectFcmHttpV1($tokens, $title, $body, $data, $iconUrl, true);
            if ($fallbackResult['sent'] <= 0) {
                Log::error('Flexiload direct admin FCM HTTP v1 fallback sent 0 pushes.', [
                    'record_id' => $recordId,
                    'matched'   => count($tokens),
                    'failed'    => $fallbackResult['failed'],
                ]);
            }
        }
    }

    /**
     * Send direct Firebase FCM HTTP v1 push strictly to normal user tokens (excludes admin tabs).
     * NEVER writes to `notifications` or `user_notifications`.
     */
    private static function sendDirectFcmToUser(
        int $userId,
        string $title,
        string $body,
        string $url,
        string $type,
        ?string $iconUrl = null,
        array $extraData = []
    ): bool {
        if ($userId <= 0 || !Schema::hasTable('fcm_tokens')) {
            return false;
        }

        $cols = Schema::getColumnListing('fcm_tokens');
        $tokenCols = array_values(array_intersect(['fcm_token', 'token'], $cols));
        if (empty($tokenCols) || !in_array('user_id', $cols, true)) {
            return false;
        }

        $q = DB::table('fcm_tokens')->where('user_id', $userId);
        if (in_array('is_active', $cols, true)) {
            $q->where('is_active', 1);
        }
        if (in_array('admin_id', $cols, true)) {
            $q->where(static function ($sub): void {
                $sub->whereNull('admin_id')->orWhere('admin_id', 0);
            });
        }
        if (in_array('is_admin', $cols, true)) {
            $q->where(static function ($sub): void {
                $sub->whereNull('is_admin')->orWhere('is_admin', 0);
            });
        }
        if (in_array('owner_scope', $cols, true)) {
            $q->where(static function ($sub): void {
                $sub->whereNull('owner_scope')->orWhere('owner_scope', '<>', 'admin');
            });
        }

        $tokens = [];
        foreach ($q->get($tokenCols) as $row) {
            foreach ($tokenCols as $tc) {
                $t = trim((string) ($row->{$tc} ?? ''));
                if (strlen($t) >= 20) {
                    $tokens[] = $t;
                }
            }
        }
        $tokens = array_values(array_unique($tokens));

        if (empty($tokens)) {
            Log::info("Flexiload FCM skipped: no active device tokens for user_id={$userId}");
            return false;
        }

        $data = array_merge($extraData, [
            'url'          => $url,
            'link'         => $url,
            'click_action' => $url,
            'type'         => $type,
        ]);

        $result = self::sendDirectFcmHttpV1($tokens, $title, $body, $data, $iconUrl, false);
        return $result['sent'] > 0;
    }

    /**
     * Dispatch instant Admin Panel push FIRST, then User pending confirmation push.
     * Both carry the exact operator icon and pure English format.
     */
    private function notifyPendingRequest(
        User $user,
        int $recordId,
        array $opInfo,
        string $phone,
        string $simType,
        float $amount,
        float $totalDeduct,
        float $updatedMainBalance,
        string $trxId,
        bool $isRegularOffer,
        string $offerTitle = ''
    ): void {
        $amtStr = number_format($amount, 2);
        $deductStr = number_format($totalDeduct, 2);
        $balStr = number_format($updatedMainBalance, 2);
        $iconUrl = $opInfo['logo_url'] ?? $opInfo['logo'] ?? self::resolveBrandIconUrl();
        $userDisplay = trim((string) ($user->name ?? 'User #' . $user->id));
        $serviceLabel = $isRegularOffer ? 'Regular Offer' : 'Flexiload';
        $offerLine = ($isRegularOffer && $offerTitle !== '') ? " • {$offerTitle}" : '';
        $adminPath = $isRegularOffer ? self::ADMIN_REGULAR_PENDING_URL : self::ADMIN_FLEXILOAD_PENDING_URL;
        $adminUrl = url($adminPath);
        $userUrl = url(self::USER_HISTORY_URL);

        // 1. ADMIN PANEL INSTANT PUSH FIRST
        $adminTitle = "New {$serviceLabel} Request • {$opInfo['code']} BDT {$amtStr}";
        $adminBody = "{$userDisplay} • {$opInfo['name']}{$offerLine} • To: {$phone} (" . strtoupper($simType) . ") • Charged: BDT {$deductStr} • TrxID: {$trxId}";
        $adminData = [
            'type'                => $isRegularOffer ? 'admin_regular_order' : 'admin_flexiload_request',
            'request_type'        => $isRegularOffer ? 'regular' : 'flexiload',
            'request_id'          => (string) $recordId,
            'trx_id'              => $trxId,
            'user_id'             => (string) $user->id,
            'user_name'           => $userDisplay,
            'operator_code'       => (string) $opInfo['code'],
            'operator_name'       => (string) $opInfo['name'],
            'operator_icon'       => (string) ($iconUrl ?? ''),
            'phone'               => $phone,
            'amount'              => $amtStr,
            'event_type'          => 'admin_request',
            'priority'            => 'high',
            'require_interaction' => 'true',
            'tag'                 => ($isRegularOffer ? 'regular' : 'flexiload') . "-admin-req-{$recordId}",
            'url'                 => $adminPath,
            'click_action'        => $adminUrl,
        ];

        $this->dispatchAdminPushImmediately($adminTitle, $adminBody, $adminData, $iconUrl, $recordId);

        // 2. USER PENDING CONFIRMATION PUSH
        $userTitle = "{$serviceLabel} Submitted • {$opInfo['code']} BDT {$amtStr}";
        $userBody = "{$opInfo['name']}{$offerLine} • To: {$phone} • Charged: BDT {$deductStr} • Main Balance: BDT {$balStr} • TrxID: {$trxId}";

        self::sendDirectFcmToUser(
            (int) $user->id,
            $userTitle,
            $userBody,
            $userUrl,
            $isRegularOffer ? 'regular_offer_pending' : 'flexiload_pending',
            $iconUrl,
            [
                'request_id'    => (string) $recordId,
                'trx_id'        => $trxId,
                'operator_code' => (string) $opInfo['code'],
                'operator_name' => (string) $opInfo['name'],
                'tag'           => ($isRegularOffer ? 'regular' : 'flexiload') . "-user-req-{$recordId}",
            ]
        );
    }

    /**
     * Reusable static helper for Admin Panel controllers:
     * FlexiloadController::pushAdminOrderStatus($userId, 'success'|'cancelled', $phone, $amount, $opName, $reason)
     * Automatically attaches the matching operator icon.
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
        $url = url(self::USER_HISTORY_URL);
        $type = $isSuccess ? 'flexiload_success' : 'flexiload_cancelled';
        $iconUrl = self::resolveOperatorLogoByCode($operatorName);

        $title = $isSuccess
            ? "Flexiload Completed • {$operatorName} BDT {$amtStr}"
            : "Flexiload Cancelled • {$operatorName} BDT {$amtStr}";

        $body = $isSuccess
            ? "To: {$phone} • Amount: BDT {$amtStr} • Status: Completed"
            : "To: {$phone} • Amount: BDT {$amtStr} • Status: Cancelled" . ($reason !== '' ? " • Reason: {$reason}" : '');

        return self::sendDirectFcmToUser($userId, $title, $body, $url, $type, $iconUrl, [
            'operator_name' => $operatorName,
            'phone'         => $phone,
            'amount'        => $amtStr,
            'tag'           => "flexiload-status-{$userId}-" . preg_replace('/\D+/', '', $phone),
        ]);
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
        $label = $isRegularOffer ? 'Regular Offer' : 'Flexiload';
        $url = url(self::USER_HISTORY_URL);
        $type = ($isRegularOffer ? 'regular_offer_' : 'flexiload_') . ($isSuccess ? 'success' : 'cancelled');
        $iconUrl = $opInfo['logo_url'] ?? $opInfo['logo'] ?? self::resolveBrandIconUrl();

        $title = $isSuccess
            ? "{$label} Completed • {$opInfo['code']} BDT {$amtStr}"
            : "{$label} Cancelled • {$opInfo['code']} BDT {$amtStr}";

        $body = $isSuccess
            ? "{$opInfo['name']} • To: {$phone} • Channel: {$channel} • Main Balance: BDT {$balStr}"
            : "{$opInfo['name']} • To: {$phone} • Refunded BDT {$amtStr} to Main Balance • Balance: BDT {$balStr}" . ($reason !== '' ? " • Reason: {$reason}" : '');

        self::sendDirectFcmToUser((int) $user->id, $title, $body, $url, $type, $iconUrl, [
            'operator_code' => (string) $opInfo['code'],
            'operator_name' => (string) $opInfo['name'],
            'phone'         => $phone,
            'amount'        => $amtStr,
        ]);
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
        $offers = $this->loadAvailableOffers($operators);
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
        return redirect()->to(url(self::USER_HISTORY_URL));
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
            return redirect()->to(url(self::USER_HISTORY_URL))->with('error', 'Recharge record not found.');
        }

        $operatorCode = (string) ($item->operator ?? $item->operator_code ?? $item->operator_name ?? '');
        $operatorIcon = $operatorCode !== '' ? self::resolveOperatorLogoByCode($operatorCode) : null;

        return view($this->resolveViewName('show'), [
            'user'         => $user,
            'item'         => $item,
            'operatorIcon' => $operatorIcon,
            'nowDhaka'     => Carbon::now('Asia/Dhaka')->format('d M Y, h:i:s A'),
        ]);
    }

    /**
     * Mobile Recharge (Flexiload) & Regular Offer Store:
     * - Strictly deducts (amount + operator service_charge) from MAIN BALANCE ONLY.
     * - Blocks Drive offers on this endpoint.
     * - Uses PIN RateLimiter, digit normalization, and Cache::lock against duplicate submits.
     * - Dispatches instant Admin Panel FCM HTTP v1 push (with operator icon) on every pending request.
     * - ZERO database writes to `notifications` or `user_notifications`.
     */
    public function store(Request $request)
    {
        $authUser = $this->currentUser($request);
        if (!$authUser) {
            return redirect()->route('login')->with('error', 'Please log in to continue.');
        }

        $rawNumber = (string) ($request->input('number') ?: $request->input('phone', ''));
        $rawAmount = $this->normalizeDigits((string) $request->input('amount', ''));
        $rawPin = $this->normalizeDigits((string) $request->input('pin', ''));

        $request->merge([
            'number' => $this->normalizeDigits($rawNumber),
            'amount' => $rawAmount,
            'pin'    => $rawPin,
        ]);

        $validated = $request->validate([
            'number'      => ['required', 'string', 'min:10', 'max:18'],
            'operator'    => ['required', 'string', 'max:40'],
            'sim_type'    => ['required', 'in:prepaid,postpaid,skitto'],
            'amount'      => ['required', 'numeric', 'min:10', 'max:25000'],
            'pin'         => ['required', 'string', 'min:4', 'max:10'],
            'offer_id'    => ['nullable', 'integer', 'min:1'],
            'offer_table' => ['nullable', 'string', 'max:60'],
            'offer_type'  => ['nullable', 'string', 'max:30'],
            'offer_title' => ['nullable', 'string', 'max:180'],
        ], [
            'number.required'   => 'Please enter a valid 11-digit mobile number.',
            'operator.required' => 'Please select a mobile operator.',
            'sim_type.required' => 'Please select a SIM type.',
            'amount.required'   => 'Please enter a recharge amount.',
            'amount.min'        => 'Minimum recharge amount is BDT 10.',
            'pin.required'      => 'Please enter your Security PIN.',
        ]);

        $pinRateKey = 'flexiload_pin_attempts:' . (int) $authUser->id;
        if (RateLimiter::tooManyAttempts($pinRateKey, self::PIN_MAX_ATTEMPTS)) {
            $seconds = RateLimiter::availableIn($pinRateKey);
            return back()->withInput()->with('error', "Too many invalid PIN attempts. Please try again in {$seconds} seconds.");
        }

        if (!$this->verifyUserPin($authUser, trim((string) $validated['pin']))) {
            RateLimiter::hit($pinRateKey, self::PIN_LOCKOUT_SECONDS);
            return back()->withInput()->with('error', 'Incorrect Security PIN. Recharge request cancelled.');
        }
        RateLimiter::clear($pinRateKey);

        $rawOfferType = strtolower(trim((string) ($validated['offer_type'] ?? '')));
        if (str_contains($rawOfferType, 'drive')) {
            return back()->withInput()->with('error', 'Drive offers cannot be purchased from the Flexiload page. Please use Drive Offer.');
        }

        $phone = $this->normalizeBdPhone((string) $validated['number']);
        if (!preg_match('/^01[3-9]\d{8}$/', $phone)) {
            return back()->withInput()->with('error', 'Please enter a valid 11-digit Bangladesh mobile number (e.g., 017XXXXXXXX).');
        }

        $operators = $this->loadOperators();
        $opInfo = $this->resolveOperatorFromDb($operators, (string) $validated['operator'], $phone);
        if (!$opInfo) {
            return back()->withInput()->with('error', 'The selected operator is currently unavailable.');
        }

        $simType = strtolower(trim((string) $validated['sim_type']));
        $dbAccountType = strtolower(trim((string) ($opInfo['account_type'] ?? 'both')));
        if ($simType === 'skitto') {
            if ($opInfo['code'] !== 'GP' || $dbAccountType === 'postpaid') {
                return back()->withInput()->with('error', 'Skitto is only available for Grameenphone Prepaid.');
            }
        } elseif ($dbAccountType !== 'both' && $dbAccountType !== $simType) {
            return back()->withInput()->with(
                'error',
                $opInfo['name'] . ' currently supports ' . strtoupper($dbAccountType) . ' recharge only.'
            );
        }

        $lock = Cache::lock('flexiload_submit_lock:' . (int) $authUser->id, 10);
        if (!$lock->get()) {
            return back()->withInput()->with('error', 'A previous recharge request is still being processed. Please wait a moment.');
        }

        try {
            $amount = round((float) $validated['amount'], 2);
            $isRegularOffer = ($rawOfferType === 'regular' || $rawOfferType === 'regular_offer');
            $matchedOfferId = null;
            $matchedOfferTitle = trim((string) ($validated['offer_title'] ?? ''));

            if (!empty($validated['offer_id'])) {
                try {
                    $dbOffer = $this->findRegularOfferById(
                        (int) $validated['offer_id'],
                        !empty($validated['offer_table']) ? (string) $validated['offer_table'] : null
                    );
                    if (!$dbOffer) {
                        return back()->withInput()->with('error', 'The selected regular offer was not found.');
                    }
                    if ($dbOffer['operator'] !== 'ALL' && $dbOffer['operator'] !== $opInfo['code']) {
                        return back()->withInput()->with('error', 'This regular offer is not valid for the selected operator.');
                    }
                    $amount = round((float) $dbOffer['price'], 2);
                    $isRegularOffer = true;
                    $matchedOfferId = (int) $dbOffer['id'];
                    $matchedOfferTitle = (string) $dbOffer['title'];
                } catch (\RuntimeException $e) {
                    return back()->withInput()->with('error', $e->getMessage());
                }
            } elseif (!$isRegularOffer) {
                $autoOffer = $this->matchRegularOfferByAmount($this->loadAvailableOffers($operators), $opInfo['code'], $amount);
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
                    $opInfo['name'] . ' recharge limit is BDT ' . number_format($minAmount, 0) . ' to BDT ' . number_format($maxAmount, 0) . '.'
                );
            }

            $serviceCharge = max(0.0, round((float) ($opInfo['service_charge'] ?? 0.0), 2));
            $totalDeduct = round($amount + $serviceCharge, 2);
            $serviceType = $isRegularOffer ? 'regular_offer' : 'flexiload';
            $serviceLabel = $isRegularOffer ? 'Regular Offer' : 'Flexiload';
            $trxId = ($isRegularOffer ? 'REG' : 'FLX') . strtoupper(Str::random(8));

            $updatedMainBalance = $this->readRawMainBalance((int) $authUser->id, (float) ($authUser->balance ?? 0));
            $recordId = null;
            $rechargeTable = $this->resolveRechargeTable();
            $manualModeForced = $this->isManualModeForced();
            $apiConnected = !$manualModeForced && $this->hasConnectedApi();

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
                ): void {
                    $lockedUser = DB::table('users')->where('id', $authUser->id)->lockForUpdate()->first();
                    if (!$lockedUser) {
                        throw new \RuntimeException('User account not found.');
                    }

                    $balCol = $this->resolveMainBalanceColumn($lockedUser);
                    if ($balCol === null) {
                        throw new \RuntimeException('Main Balance column is missing.');
                    }

                    $currentBal = round((float) ($lockedUser->{$balCol} ?? 0), 2);
                    if ($currentBal < $totalDeduct) {
                        $chargeNote = $serviceCharge > 0 ? ' (incl. BDT ' . number_format($serviceCharge, 2) . ' fee)' : '';
                        throw new \RuntimeException(
                            'Insufficient Main Balance. Required: BDT ' . number_format($totalDeduct, 2) . $chargeNote
                            . ' (Available: BDT ' . number_format($currentBal, 2) . ').'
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

                        $clean = array_filter($row, static fn ($k) => Schema::hasColumn($rechargeTable, $k), ARRAY_FILTER_USE_KEY);
                        if (!empty($clean)) {
                            $recordId = DB::table($rechargeTable)->insertGetId($clean);
                        }
                    }
                });
            } catch (\RuntimeException $e) {
                return back()->withInput()->with('error', $e->getMessage());
            } catch (Throwable $e) {
                Log::error('Flexiload debit transaction failed.', ['message' => $e->getMessage()]);
                return back()->withInput()->with('error', 'Could not start the recharge request. Please try again.');
            }

            $this->activeUserId = (int) $authUser->id;
            $this->activeRecordId = $recordId ? (int) $recordId : null;

            // Manual mode -> save as pending and alert Admin Panel IMMEDIATELY
            if ($manualModeForced) {
                $this->logPendingTransfer($authUser->id, $amount, $serviceCharge, $opInfo, $phone, $trxId, $isRegularOffer, $matchedOfferTitle);
                $this->notifyPendingRequest(
                    $authUser,
                    (int) ($recordId ?? 0),
                    $opInfo,
                    $phone,
                    $simType,
                    $amount,
                    $totalDeduct,
                    $updatedMainBalance,
                    $trxId,
                    $isRegularOffer,
                    $matchedOfferTitle
                );

                return back()->with(
                    'success',
                    "{$serviceLabel} request for {$opInfo['name']} ({$phone}) of BDT " . number_format($amount, 2)
                    . " has been submitted as pending (TrxID: {$trxId})."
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
                    "{$serviceLabel} completed for {$opInfo['name']} ({$phone}) — BDT " . number_format($amount, 2)
                    . " via {$usedChannel} (TrxID: {$finalTrx})."
                );
            }

            // Not explicitly rejected -> keep pending and push Admin Panel IMMEDIATELY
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
                $this->notifyPendingRequest(
                    $authUser,
                    (int) ($recordId ?? 0),
                    $opInfo,
                    $phone,
                    $simType,
                    $amount,
                    $totalDeduct,
                    $updatedMainBalance,
                    $trxId,
                    $isRegularOffer,
                    $matchedOfferTitle
                );

                return back()->with(
                    'success',
                    "{$serviceLabel} request for {$opInfo['name']} ({$phone}) of BDT " . number_format($amount, 2)
                    . " has been submitted as pending (TrxID: {$trxId})."
                );
            }

            // Explicit API rejection -> atomic full refund strictly to Main Balance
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
            ): void {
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
                "{$serviceLabel} to {$phone} failed ({$resultMsg}). BDT " . number_format($totalDeduct, 2)
                . ' has been refunded to your Main Balance.'
            );
        } finally {
            optional($lock)->release();
        }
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