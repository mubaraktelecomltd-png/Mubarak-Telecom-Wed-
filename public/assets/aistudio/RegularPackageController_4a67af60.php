<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\OfferPushNotificationService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

class RegularPackageController extends Controller
{
    private const PACKAGE_TABLES = [
        'regular_packages',
        'regular_offers',
        'regular_packs',
    ];

    private const OPERATOR_TABLES = [
        'operators',
        'mobile_operators',
        'telecom_operators',
    ];

    private const VALIDITIES = [3, 7, 15, 30];

    private const ALLOWED_CATEGORIES = ['All', 'Internet', 'Minute', 'Bundle'];

    private const BANNER_DIRECTORY = 'regular-banners';

    private function extractCleanString(mixed $value): string
    {
        if (is_null($value)) {
            return '';
        }

        if (is_array($value)) {
            foreach (['display_name', 'name', 'title', 'label', 'site_name'] as $key) {
                if (!empty($value[$key]) && is_scalar($value[$key])) {
                    return trim((string) $value[$key]);
                }
            }
            return '';
        }

        if (is_object($value)) {
            foreach (['display_name', 'name', 'title', 'label', 'site_name'] as $key) {
                if (isset($value->{$key}) && is_scalar($value->{$key}) && trim((string) $value->{$key}) !== '') {
                    return trim((string) $value->{$key});
                }
            }
            return '';
        }

        $str = trim((string) $value);
        if ($str === '') {
            return '';
        }

        if (str_starts_with($str, '{') || str_starts_with($str, '[')) {
            $decoded = json_decode($str, true);
            if (is_array($decoded)) {
                return $this->extractCleanString($decoded);
            }
        }

        return $str;
    }

    private function resolveAssetUrl(mixed $rawPath, mixed $updatedAt = null): ?string
    {
        $path = $this->extractCleanString($rawPath);
        if ($path === '') {
            return null;
        }

        if (str_starts_with($path, 'data:image/')) {
            return $path;
        }

        $rel = $path;
        if (preg_match('#^https?://#i', $path)) {
            $parsed = parse_url($path, PHP_URL_PATH);
            if (!is_string($parsed) || $parsed === '') {
                return $path;
            }
            $rel = $parsed;
        }

        $clean = ltrim(preg_replace('#^(public/|storage/)#', '', ltrim((string) $rel, '/')), '/');
        if ($clean === '') {
            return null;
        }

        $baseName = basename($clean);
        $candidates = [
            $clean,
            'operators/' . $baseName,
            'uploads/operators/' . $baseName,
            self::BANNER_DIRECTORY . '/' . $baseName,
            'storage/' . $clean,
        ];

        foreach (array_unique($candidates) as $cand) {
            $rootFile = base_path($cand);
            if (is_file($rootFile) && is_readable($rootFile)) {
                $ver = (string) (@filemtime($rootFile) ?: ($updatedAt ? strtotime((string) $updatedAt) : ''));
                return url($cand) . ($ver !== '' ? '?v=' . $ver : '');
            }

            $pubFile = public_path($cand);
            if (is_file($pubFile) && is_readable($pubFile)) {
                if (realpath(base_path()) !== realpath(public_path()) && !is_file(base_path($cand))) {
                    $mime = @mime_content_type($pubFile) ?: 'image/png';
                    $bytes = @file_get_contents($pubFile);
                    if ($bytes !== false && $bytes !== '') {
                        return 'data:' . $mime . ';base64,' . base64_encode($bytes);
                    }
                }
                $ver = (string) (@filemtime($pubFile) ?: ($updatedAt ? strtotime((string) $updatedAt) : ''));
                return url($cand) . ($ver !== '' ? '?v=' . $ver : '');
            }
        }

        if (preg_match('#^https?://#i', $path)) {
            return $path;
        }

        $ver = $updatedAt ? (string) strtotime((string) $updatedAt) : '';
        return url($clean) . ($ver !== '' ? '?v=' . $ver : '');
    }

    private function extractRawLogo(object $row): ?string
    {
        foreach (['logo_path', 'logo', 'icon', 'image', 'logo_url', 'icon_url'] as $col) {
            if (isset($row->{$col})) {
                $clean = $this->extractCleanString($row->{$col});
                if ($clean !== '') {
                    return $clean;
                }
            }
        }
        return null;
    }

    private function extractRawBanner(object $row): ?string
    {
        foreach (['banner_path', 'banner', 'banner_url', 'banner_image', 'offer_banner', 'thumbnail'] as $col) {
            if (isset($row->{$col})) {
                $clean = $this->extractCleanString($row->{$col});
                if ($clean !== '') {
                    return $clean;
                }
            }
        }
        return null;
    }

    private function storeBanner(Request $request, int $operatorId): ?string
    {
        if (!$request->hasFile('banner')) {
            return null;
        }

        $file = $request->file('banner');
        if (!$file || !$file->isValid()) {
            throw new \RuntimeException('Uploaded banner file is invalid.');
        }

        $ext = strtolower($file->extension() ?: ($file->getClientOriginalExtension() ?: 'png'));
        $filename = 'regular_op' . $operatorId . '_' . Str::uuid() . '.' . $ext;

        $rootDir = base_path(self::BANNER_DIRECTORY);
        $publicDir = public_path(self::BANNER_DIRECTORY);
        $isRootIndex = is_file(base_path('index.php')) && realpath(base_path()) !== realpath(public_path());
        $primaryDir = $isRootIndex ? $rootDir : $publicDir;

        if (!is_dir($primaryDir) && !mkdir($primaryDir, 0755, true) && !is_dir($primaryDir)) {
            throw new \RuntimeException('Could not create banner directory.');
        }
        @chmod($primaryDir, 0755);

        $file->move($primaryDir, $filename);
        $primaryFile = $primaryDir . DIRECTORY_SEPARATOR . $filename;
        @chmod($primaryFile, 0644);

        $secondaryDir = $isRootIndex ? $publicDir : $rootDir;
        if (realpath($primaryDir) !== realpath($secondaryDir)) {
            if (!is_dir($secondaryDir)) {
                @mkdir($secondaryDir, 0755, true);
            }
            if (is_dir($secondaryDir)) {
                @chmod($secondaryDir, 0755);
                $secFile = $secondaryDir . DIRECTORY_SEPARATOR . $filename;
                @copy($primaryFile, $secFile);
                @chmod($secFile, 0644);
            }
        }

        return self::BANNER_DIRECTORY . '/' . $filename;
    }

    private function removeStoredFile(?string $path, string $folder): void
    {
        $clean = $this->extractCleanString($path);
        if ($clean === '' || str_starts_with($clean, 'data:image/') || preg_match('#^https?://#i', $clean)) {
            return;
        }

        $rel = ltrim(preg_replace('#^(public/|storage/)#', '', ltrim($clean, '/')), '/');
        if (!str_contains($rel, '/')) {
            $rel = $folder . '/' . $rel;
        }

        foreach ([base_path(), public_path()] as $root) {
            $base = realpath($root . DIRECTORY_SEPARATOR . $folder);
            $target = realpath($root . DIRECTORY_SEPARATOR . $rel);
            if ($base && $target && is_file($target) && str_starts_with($target, $base . DIRECTORY_SEPARATOR)) {
                @unlink($target);
            }
        }
    }

    private function resolveBranding(): array
    {
        $siteName = null;
        $siteLogo = null;

        foreach (['general_settings', 'site_settings', 'settings', 'app_settings'] as $table) {
            if (!Schema::hasTable($table)) {
                continue;
            }

            if (
                $table === 'site_settings'
                && Schema::hasColumn($table, 'setting_key')
                && Schema::hasColumn($table, 'setting_value')
            ) {
                if (!$siteName) {
                    $val = DB::table($table)->where('setting_key', 'site_name')->value('setting_value');
                    $clean = $this->extractCleanString($val);
                    if ($clean !== '') {
                        $siteName = $clean;
                    }
                }
                if (!$siteLogo) {
                    $logoVal = DB::table($table)
                        ->whereIn('setting_key', ['site_logo', 'logo', 'app_logo', 'brand_logo'])
                        ->value('setting_value');
                    $cleanLogo = $this->extractCleanString($logoVal);
                    if ($cleanLogo !== '') {
                        $siteLogo = $this->resolveAssetUrl($cleanLogo) ?: $cleanLogo;
                    }
                }
            } else {
                $row = DB::table($table)->orderBy('id', 'asc')->first();
                if ($row) {
                    if (!$siteName) {
                        foreach (['site_name', 'app_name', 'brand_name', 'company_name', 'title', 'name'] as $col) {
                            if (isset($row->{$col})) {
                                $clean = $this->extractCleanString($row->{$col});
                                if ($clean !== '') {
                                    $siteName = $clean;
                                    break;
                                }
                            }
                        }
                    }
                    if (!$siteLogo) {
                        foreach (['site_logo', 'logo', 'app_logo', 'brand_logo', 'header_logo'] as $lcol) {
                            if (isset($row->{$lcol})) {
                                $cleanLogo = $this->extractCleanString($row->{$lcol});
                                if ($cleanLogo !== '') {
                                    $siteLogo = $this->resolveAssetUrl($cleanLogo) ?: $cleanLogo;
                                    break;
                                }
                            }
                        }
                    }
                }
            }

            if ($siteName && $siteLogo) {
                break;
            }
        }

        return [
            'siteName' => $siteName ?: (config('app.name') ?: 'Telecom Server Pro'),
            'siteLogo' => $siteLogo,
        ];
    }

    private function resolvePackageTable(): ?string
    {
        foreach (self::PACKAGE_TABLES as $table) {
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

    private function resolveOperatorRecord(int $operatorId): ?object
    {
        $opTable = $this->resolveOperatorTable();
        if (!$opTable || $operatorId <= 0) {
            return null;
        }
        return DB::table($opTable)->where('id', $operatorId)->first();
    }

    private function resolveOperatorNameById(int $operatorId): string
    {
        $opRow = $this->resolveOperatorRecord($operatorId);
        if ($opRow) {
            $name = $this->extractCleanString($opRow->name ?? $opRow->operator_name ?? $opRow->title ?? '');
            if ($name !== '') {
                return $name;
            }
        }
        return 'Operator';
    }

    private function normalizeCategories(mixed $raw): array
    {
        $items = [];

        if (is_array($raw)) {
            $items = $raw;
        } elseif (is_string($raw)) {
            $trimmed = trim($raw);
            if ($trimmed !== '') {
                if (str_starts_with($trimmed, '[')) {
                    $decoded = json_decode($trimmed, true);
                    if (is_array($decoded)) {
                        $items = $decoded;
                    }
                }
                if (empty($items)) {
                    $items = explode(',', $trimmed);
                }
            }
        }

        $map = [
            'all'      => 'All',
            'internet' => 'Internet',
            'data'     => 'Internet',
            'minute'   => 'Minute',
            'minutes'  => 'Minute',
            'bundle'   => 'Bundle',
            'bundles'  => 'Bundle',
        ];

        $normalized = [];
        foreach ($items as $item) {
            $clean = strtolower(trim((string) $item));
            if ($clean === '') {
                continue;
            }
            if (isset($map[$clean]) && !in_array($map[$clean], $normalized, true)) {
                $normalized[] = $map[$clean];
            }
        }

        return array_values(array_unique($normalized));
    }

    private function normalizeValidity(mixed $raw): int
    {
        $digits = (int) preg_replace('/[^0-9]/', '', (string) $raw);
        if (in_array($digits, self::VALIDITIES, true)) {
            return $digits;
        }
        return 30;
    }

    private function computePricing(array $validated): array
    {
        $regularPrice = round((float) ($validated['regular_price'] ?? 0), 2);
        $costPrice    = round((float) ($validated['cost_price'] ?? 0), 2);
        $commission   = round((float) ($validated['commission'] ?? 0), 2);

        if (isset($validated['offer_price']) && $validated['offer_price'] !== null && (string) $validated['offer_price'] !== '') {
            $offerPrice = max(0.0, round((float) $validated['offer_price'], 2));
            if ($commission > 0 && $regularPrice > 0 && round($regularPrice - $commission, 2) !== $offerPrice) {
                $offerPrice = max(0.0, round($regularPrice - $commission, 2));
            }
        } else {
            $offerPrice = max(0.0, round($regularPrice - $commission, 2));
        }

        $discount = max(0.0, round($regularPrice - $offerPrice, 2));

        return [
            'regular_price' => $regularPrice,
            'cost_price'    => $costPrice,
            'commission'    => $commission,
            'offer_price'   => $offerPrice,
            'discount'      => $discount,
        ];
    }

    private function isOfferActive(object $offer): bool
    {
        if (isset($offer->status) && trim((string) $offer->status) !== '') {
            $st = strtolower(trim((string) $offer->status));
            return in_array($st, ['1', 'active', 'enabled', 'on', 'published'], true);
        }
        if (isset($offer->is_active)) {
            return ((int) $offer->is_active) === 1;
        }
        return true;
    }

    private function normalizeOfferRow(object $row, array $operatorsMap = []): object
    {
        $opId = (int) ($row->operator_id ?? $row->operator ?? 0);
        $opObj = $operatorsMap[$opId] ?? null;

        $opName = $opObj->name
            ?? ($this->extractCleanString($row->operator_name ?? '') ?: 'Operator');
        $opCode = $opObj->code
            ?? ($this->extractCleanString($row->opcode ?? $row->code ?? '') ?: strtoupper(substr($opName, 0, 2)));
        $opLogo = $opObj->logo
            ?? $opObj->icon_url
            ?? $this->resolveAssetUrl($row->operator_logo ?? null, $row->updated_at ?? null);
        $opColor = $opObj->color ?? '#0f766e';

        $bannerRaw = $this->extractRawBanner($row);
        $bannerUrl = $this->resolveAssetUrl($bannerRaw, $row->updated_at ?? null);

        $title = $this->extractCleanString(
            $row->title ?? $row->name ?? $row->offer_name ?? $row->package_name ?? ''
        );
        if ($title === '') {
            $title = 'Regular Offer #' . $row->id;
        }

        $catsArray = $this->normalizeCategories($row->categories ?? ($row->category ?? 'All'));
        if (empty($catsArray)) {
            $catsArray = ['All'];
        }
        $categoryText = implode(', ', $catsArray);
        $primaryCategory = $catsArray[0] ?? 'All';

        $validityDays = $this->normalizeValidity($row->validity_days ?? ($row->validity ?? $row->duration ?? 30));
        $validityLabel = $validityDays . ' Days';

        $regularPrice = isset($row->regular_price) && is_numeric($row->regular_price)
            ? round((float) $row->regular_price, 2)
            : round((float) ($row->amount ?? $row->price ?? 0), 2);

        $costPrice = isset($row->cost_price) && is_numeric($row->cost_price)
            ? round((float) $row->cost_price, 2)
            : 0.00;

        $commission = isset($row->commission) && is_numeric($row->commission)
            ? round((float) $row->commission, 2)
            : 0.00;

        $offerPrice = isset($row->offer_price) && is_numeric($row->offer_price) && (float) $row->offer_price > 0
            ? round((float) $row->offer_price, 2)
            : (isset($row->price) && is_numeric($row->price) && (float) $row->price > 0
                ? round((float) $row->price, 2)
                : max(0.0, round($regularPrice - $commission, 2)));

        $active = $this->isOfferActive($row);
        $featured = !empty($row->is_featured) || !empty($row->featured);

        return (object) [
            'id'               => (int) $row->id,
            'operator_id'      => $opId,
            'operator_name'    => $opName,
            'operator_code'    => $opCode,
            'operator_logo'    => $opLogo,
            'operator_color'   => $opColor,
            'title'            => $title,
            'category'         => $categoryText,
            'primary_category' => $primaryCategory,
            'categories'       => $catsArray,
            'service_type'     => strtoupper((string) ($row->service_type ?? 'API')),
            'regular_price'    => $regularPrice,
            'cost_price'       => $costPrice,
            'commission'       => $commission,
            'offer_price'      => $offerPrice,
            'validity_days'    => $validityDays,
            'validity'         => $validityLabel,
            'banner_path'      => $bannerRaw,
            'banner_url'       => $bannerUrl,
            'sort_order'       => (int) ($row->sort_order ?? 0),
            'api_package_id'   => $this->extractCleanString($row->api_package_id ?? $row->package_code ?? ''),
            'api_code'         => $this->extractCleanString($row->api_code ?? $row->code ?? ''),
            'description'      => $this->extractCleanString($row->description ?? $row->details ?? ''),
            'is_active'        => $active,
            'status'           => $active ? 'active' : 'inactive',
            'is_featured'      => $featured,
            'created_at'       => $row->created_at ?? null,
            'updated_at'       => $row->updated_at ?? null,
        ];
    }

    private function loadOperatorsWithStats(?string $packageTable): array
    {
        $opTable = $this->resolveOperatorTable();
        $operators = [];
        $operatorsMap = [];

        if ($opTable) {
            $orderCol = Schema::hasColumn($opTable, 'sort_order') ? 'sort_order' : 'id';
            $rows = DB::table($opTable)->orderBy($orderCol, 'asc')->orderBy('id', 'asc')->get();

            foreach ($rows as $idx => $r) {
                $id = (int) ($r->id ?? ($idx + 1));
                $name = $this->extractCleanString($r->name ?? $r->operator_name ?? $r->title ?? '') ?: ('Operator #' . $id);
                $code = strtoupper($this->extractCleanString($r->opcode ?? $r->code ?? $r->short_code ?? '') ?: substr(preg_replace('/[^A-Za-z]/', '', $name), 0, 2));
                $type = $this->extractCleanString($r->type ?? $r->sim_type ?? 'Prepaid') ?: 'Prepaid';
                $rawLogo = $this->extractRawLogo($r);
                $resolvedLogo = $this->resolveAssetUrl($rawLogo, $r->updated_at ?? null);
                $color = $this->extractCleanString($r->color ?? '') ?: '#0f766e';

                $opActive = true;
                if (isset($r->status) && trim((string) $r->status) !== '') {
                    $opActive = in_array(strtolower(trim((string) $r->status)), ['1', 'active', 'enabled', 'on'], true);
                } elseif (isset($r->is_active)) {
                    $opActive = ((int) $r->is_active) === 1;
                }

                $item = (object) [
                    'id'              => $id,
                    'serial_no'       => $idx + 1,
                    'name'            => $name,
                    'code'            => $code ?: 'OP',
                    'type'            => $type,
                    'logo'            => $resolvedLogo,
                    'icon_url'        => $resolvedLogo,
                    'color'           => $color,
                    'is_active'       => $opActive,
                    'active_offers'   => 0,
                    'inactive_offers' => 0,
                    'total_offers'    => 0,
                ];
                $operators[] = $item;
                $operatorsMap[$id] = $item;
            }
        }

        if ($packageTable && !empty($operatorsMap)) {
            $offerRows = DB::table($packageTable)->get();
            foreach ($offerRows as $off) {
                $opId = (int) ($off->operator_id ?? $off->operator ?? 0);
                if (!isset($operatorsMap[$opId])) {
                    continue;
                }

                $isAct = $this->isOfferActive($off);
                $operatorsMap[$opId]->total_offers += 1;
                if ($isAct) {
                    $operatorsMap[$opId]->active_offers += 1;
                } else {
                    $operatorsMap[$opId]->inactive_offers += 1;
                }
            }
        }

        return [$operators, $operatorsMap];
    }

    private function resolveView(string $subView): string
    {
        $candidates = [
            "admin.regular.{$subView}",
            "admin.regular-packs.{$subView}",
            "admin.regular_packs.{$subView}",
        ];
        foreach ($candidates as $v) {
            if (view()->exists($v)) {
                return $v;
            }
        }
        return $candidates[0];
    }

    private function clearViewCacheQuietly(): void
    {
        try {
            Artisan::call('view:clear');
        } catch (\Throwable $e) {
            // ignore
        }
    }

    private function sendOfferPushSafely(string $event, array $payload): void
    {
        try {
            if (class_exists(OfferPushNotificationService::class)) {
                app(OfferPushNotificationService::class)->sendOfferNotification('regular', $event, $payload);
            }
        } catch (\Throwable $e) {
            Log::warning('RegularPackageController push notification skipped/failed: ' . $e->getMessage());
        }
    }

    public function operatorList(Request $request)
    {
        $branding = $this->resolveBranding();
        $packageTable = $this->resolvePackageTable();
        [$operators, ] = $this->loadOperatorsWithStats($packageTable);

        $search = trim((string) $request->query('search', ''));
        if ($search !== '') {
            $q = mb_strtolower($search);
            $operators = array_values(array_filter($operators, function ($op) use ($q) {
                return str_contains(mb_strtolower($op->name), $q)
                    || str_contains(mb_strtolower($op->code), $q)
                    || str_contains(mb_strtolower($op->type), $q);
            }));
        }

        $totalActive   = array_sum(array_map(fn ($o) => (int) $o->active_offers, $operators));
        $totalInactive = array_sum(array_map(fn ($o) => (int) $o->inactive_offers, $operators));

        return view($this->resolveView('index'), [
            'siteName'             => $branding['siteName'],
            'siteLogo'             => $branding['siteLogo'],
            'operators'            => $operators,
            'search'               => $search,
            'totalActiveRegular'   => $totalActive,
            'totalInactiveRegular' => $totalInactive,
            'offerType'            => 'regular',
        ]);
    }

    public function index(Request $request, ?int $operatorId = null)
    {
        $branding = $this->resolveBranding();
        $packageTable = $this->resolvePackageTable();
        [$operators, $operatorsMap] = $this->loadOperatorsWithStats($packageTable);

        $selectedOpId = (int) ($operatorId ?? $request->query('operator_id', 0));
        $selectedOperator = $selectedOpId > 0 ? ($operatorsMap[$selectedOpId] ?? null) : null;

        $search = trim((string) $request->query('search', ''));
        $statusFilter = trim((string) $request->query('status', ''));
        $categoryFilter = trim((string) $request->query('category', ''));
        $validityFilter = trim((string) $request->query('validity', ''));

        $offers = [];
        if ($packageTable) {
            $query = DB::table($packageTable);

            if ($selectedOpId > 0 && Schema::hasColumn($packageTable, 'operator_id')) {
                $query->where('operator_id', $selectedOpId);
            }

            $orderCol = Schema::hasColumn($packageTable, 'sort_order') ? 'sort_order' : 'id';
            $rows = $query->orderBy($orderCol, 'asc')->orderBy('id', 'desc')->get();

            foreach ($rows as $row) {
                $norm = $this->normalizeOfferRow($row, $operatorsMap);

                if ($search !== '') {
                    $q = mb_strtolower($search);
                    $hay = mb_strtolower($norm->title . ' ' . $norm->category . ' ' . $norm->validity . ' ' . $norm->api_code);
                    if (!str_contains($hay, $q)) {
                        continue;
                    }
                }

                if ($statusFilter !== '' && strtolower($norm->status) !== strtolower($statusFilter)) {
                    continue;
                }

                if ($categoryFilter !== '' && strtolower($categoryFilter) !== 'all') {
                    $catMatch = in_array(ucfirst(strtolower($categoryFilter)), $norm->categories, true)
                        || str_contains(mb_strtolower($norm->category), mb_strtolower($categoryFilter));
                    if (!$catMatch) {
                        continue;
                    }
                }

                if ($validityFilter !== '' && (string) $norm->validity_days !== (string) preg_replace('/[^0-9]/', '', $validityFilter)) {
                    continue;
                }

                $offers[] = $norm;
            }
        }

        return view($this->resolveView('offers'), [
            'siteName'         => $branding['siteName'],
            'siteLogo'         => $branding['siteLogo'],
            'operators'        => $operators,
            'selectedOperator' => $selectedOperator,
            'selectedOpId'     => $selectedOpId,
            'offers'           => $offers,
            'search'           => $search,
            'statusFilter'     => $statusFilter,
            'categoryFilter'   => $categoryFilter,
            'validityFilter'   => $validityFilter,
            'validities'       => self::VALIDITIES,
            'offerType'        => 'regular',
        ]);
    }

    public function create(Request $request)
    {
        $branding = $this->resolveBranding();
        $packageTable = $this->resolvePackageTable();
        [$operators, $operatorsMap] = $this->loadOperatorsWithStats($packageTable);

        $preselectedOpId = (int) ($request->query('operator_id') ?? $request->route('operatorId') ?? 0);
        $lockedOperator = $preselectedOpId > 0 ? ($operatorsMap[$preselectedOpId] ?? null) : null;

        return view($this->resolveView('create'), [
            'siteName'              => $branding['siteName'],
            'siteLogo'              => $branding['siteLogo'],
            'operators'             => $operators,
            'lockedOperator'        => $lockedOperator,
            'preselectedOperatorId' => $preselectedOpId,
            'categories'            => self::ALLOWED_CATEGORIES,
            'validities'            => self::VALIDITIES,
            'offerType'             => 'regular',
        ]);
    }

    public function store(Request $request)
    {
        $packageTable = $this->resolvePackageTable();
        if (!$packageTable) {
            return back()->withInput()->with('error', 'ডাটাবেজে Regular Offer টেবিল পাওয়া যায়নি।');
        }

        $opId = (int) ($request->input('operator_id') ?? $request->route('operatorId') ?? 0);
        $request->merge(['operator_id' => $opId]);

        $validated = $request->validate([
            'operator_id'    => ['required', 'integer', 'min:1'],
            'title'          => ['required', 'string', 'min:2', 'max:180'],
            'service_type'   => ['nullable', 'string', 'max:40'],
            'categories'     => ['required', 'array', 'min:1'],
            'categories.*'   => ['string', 'in:All,Internet,Minute,Bundle,all,internet,minute,bundle'],
            'category'       => ['nullable', 'string', 'max:120'],
            'regular_price'  => ['required', 'numeric', 'min:0'],
            'cost_price'     => ['nullable', 'numeric', 'min:0'],
            'commission'     => ['nullable', 'numeric', 'min:0'],
            'offer_price'    => ['nullable', 'numeric', 'min:0'],
            'validity'       => ['required', 'integer', 'in:3,7,15,30'],
            'status'         => ['required', 'in:active,inactive'],
            'sort_order'     => ['nullable', 'integer'],
            'is_featured'    => ['nullable'],
            'api_package_id' => ['nullable', 'string', 'max:100'],
            'api_code'       => ['nullable', 'string', 'max:100'],
            'description'    => ['nullable', 'string', 'max:2000'],
            'banner'         => ['nullable', 'file', 'image', 'mimes:jpg,jpeg,png,webp,gif', 'max:3072'],
        ], [
            'operator_id.required'   => 'অপারেটর ID আবশ্যক।',
            'title.required'         => 'অফারের নাম লিখুন।',
            'categories.required'    => 'অন্তত একটি ক্যাটাগরি (All, Internet, Minute, Bundle) সিলেক্ট করুন।',
            'regular_price.required' => 'রেগুলার মূল্য দিন।',
            'validity.required'      => 'মেয়াদ (৩, ৭, ১৫ বা ৩০ দিন) নির্বাচন করুন।',
            'validity.in'            => 'মেয়াদ অবশ্যই ৩, ৭, ১৫ অথবা ৩০ দিন হতে হবে।',
        ]);

        $cats = $this->normalizeCategories($validated['categories'] ?? ($validated['category'] ?? []));
        if (empty($cats)) {
            return back()->withInput()->withErrors(['categories' => 'অন্তত একটি ক্যাটাগরি সিলেক্ট করুন।']);
        }
        $catString = implode(', ', $cats);

        $validityDays = $this->normalizeValidity($validated['validity']);
        $validityLabel = $validityDays . ' Days';
        $pricing = $this->computePricing($validated);

        $isFeatured  = !empty($validated['is_featured']) ? 1 : 0;
        $statusStr   = (string) $validated['status'];
        $isActiveInt = $statusStr === 'active' ? 1 : 0;
        $opName      = $this->resolveOperatorNameById($opId);
        $bannerPath  = null;

        try {
            $bannerPath = $this->storeBanner($request, $opId);

            $insert = [
                'created_at' => now(),
                'updated_at' => now(),
            ];

            if (Schema::hasColumn($packageTable, 'operator_id')) $insert['operator_id'] = $opId;
            if (Schema::hasColumn($packageTable, 'operator')) $insert['operator'] = $opId;
            if (Schema::hasColumn($packageTable, 'title')) $insert['title'] = trim((string) $validated['title']);
            if (Schema::hasColumn($packageTable, 'name')) $insert['name'] = trim((string) $validated['title']);
            if (Schema::hasColumn($packageTable, 'offer_name')) $insert['offer_name'] = trim((string) $validated['title']);
            if (Schema::hasColumn($packageTable, 'service_type')) $insert['service_type'] = strtoupper(trim((string) ($validated['service_type'] ?? 'API')));
            if (Schema::hasColumn($packageTable, 'category')) $insert['category'] = $catString;
            if (Schema::hasColumn($packageTable, 'categories')) $insert['categories'] = json_encode($cats);

            if (Schema::hasColumn($packageTable, 'regular_price')) $insert['regular_price'] = $pricing['regular_price'];
            if (Schema::hasColumn($packageTable, 'cost_price')) $insert['cost_price'] = $pricing['cost_price'];
            if (Schema::hasColumn($packageTable, 'commission')) $insert['commission'] = $pricing['commission'];
            if (Schema::hasColumn($packageTable, 'discount')) $insert['discount'] = $pricing['discount'];
            if (Schema::hasColumn($packageTable, 'offer_price')) $insert['offer_price'] = $pricing['offer_price'];
            if (Schema::hasColumn($packageTable, 'price')) $insert['price'] = $pricing['offer_price'];
            if (Schema::hasColumn($packageTable, 'amount')) $insert['amount'] = $pricing['offer_price'];

            if (Schema::hasColumn($packageTable, 'validity')) $insert['validity'] = $validityLabel;
            if (Schema::hasColumn($packageTable, 'validity_days')) $insert['validity_days'] = $validityDays;
            if (Schema::hasColumn($packageTable, 'duration')) $insert['duration'] = $validityLabel;

            if ($bannerPath !== null) {
                foreach (['banner_path', 'banner', 'banner_url', 'banner_image', 'offer_banner', 'thumbnail'] as $bCol) {
                    if (Schema::hasColumn($packageTable, $bCol)) {
                        $insert[$bCol] = $bannerPath;
                    }
                }
            }

            if (Schema::hasColumn($packageTable, 'status')) $insert['status'] = $statusStr;
            if (Schema::hasColumn($packageTable, 'is_active')) $insert['is_active'] = $isActiveInt;
            if (Schema::hasColumn($packageTable, 'sort_order')) $insert['sort_order'] = (int) ($validated['sort_order'] ?? 0);
            if (Schema::hasColumn($packageTable, 'is_featured')) $insert['is_featured'] = $isFeatured;
            if (Schema::hasColumn($packageTable, 'featured')) $insert['featured'] = $isFeatured;
            if (Schema::hasColumn($packageTable, 'api_package_id')) $insert['api_package_id'] = trim((string) ($validated['api_package_id'] ?? ''));
            if (Schema::hasColumn($packageTable, 'api_code')) $insert['api_code'] = trim((string) ($validated['api_code'] ?? ''));
            if (Schema::hasColumn($packageTable, 'code')) $insert['code'] = trim((string) ($validated['api_code'] ?? 'REG' . strtoupper(Str::random(5))));
            if (Schema::hasColumn($packageTable, 'description')) $insert['description'] = trim((string) ($validated['description'] ?? ''));
            if (Schema::hasColumn($packageTable, 'details')) $insert['details'] = trim((string) ($validated['description'] ?? ''));

            $newId = DB::table($packageTable)->insertGetId($insert);
            $this->clearViewCacheQuietly();

            $this->sendOfferPushSafely('created', [
                'id'            => (int) $newId,
                'operator_id'   => $opId,
                'operator_name' => $opName,
                'title'         => trim((string) $validated['title']),
                'category'      => $catString,
                'categories'    => $cats,
                'regular_price' => $pricing['regular_price'],
                'cost_price'    => $pricing['cost_price'],
                'commission'    => $pricing['commission'],
                'offer_price'   => $pricing['offer_price'],
                'validity'      => $validityLabel,
                'validity_days' => $validityDays,
                'banner_url'    => $this->resolveAssetUrl($bannerPath),
                'description'   => trim((string) ($validated['description'] ?? '')),
                'status'        => $statusStr,
            ]);

            return redirect()
                ->route('admin.regular.operator', ['operatorId' => $opId])
                ->with('success', 'নতুন Regular Offer (' . $validated['title'] . ') যুক্ত হয়েছে এবং পুশ নোটিফিকেশন পাঠানো হয়েছে।');
        } catch (\Throwable $e) {
            if ($bannerPath) {
                $this->removeStoredFile($bannerPath, self::BANNER_DIRECTORY);
            }
            Log::error('RegularPackageController@store error: ' . $e->getMessage());
            return back()->withInput()->with('error', 'Regular Offer সংরক্ষণ করা যায়নি: ' . $e->getMessage());
        }
    }

    public function show(int $id)
    {
        $packageTable = $this->resolvePackageTable();
        if (!$packageTable) {
            return redirect()->route('admin.regular.index')->with('error', 'Regular Offer টেবিল পাওয়া যায়নি।');
        }

        $row = DB::table($packageTable)->where('id', $id)->first();
        if (!$row) {
            return redirect()->route('admin.regular.index')->with('error', 'নির্বাচিত Regular Offer পাওয়া যায়নি।');
        }

        $branding = $this->resolveBranding();
        [, $operatorsMap] = $this->loadOperatorsWithStats($packageTable);
        $offer = $this->normalizeOfferRow($row, $operatorsMap);

        return view($this->resolveView('show'), [
            'siteName'  => $branding['siteName'],
            'siteLogo'  => $branding['siteLogo'],
            'offer'     => $offer,
            'offerType' => 'regular',
        ]);
    }

    public function edit(int $id)
    {
        $packageTable = $this->resolvePackageTable();
        if (!$packageTable) {
            return redirect()->route('admin.regular.index')->with('error', 'Regular Offer টেবিল পাওয়া যায়নি।');
        }

        $row = DB::table($packageTable)->where('id', $id)->first();
        if (!$row) {
            return redirect()->route('admin.regular.index')->with('error', 'নির্বাচিত Regular Offer পাওয়া যায়নি।');
        }

        $branding = $this->resolveBranding();
        [$operators, $operatorsMap] = $this->loadOperatorsWithStats($packageTable);
        $offer = $this->normalizeOfferRow($row, $operatorsMap);
        $lockedOperator = $operatorsMap[(int) $offer->operator_id] ?? null;

        return view($this->resolveView('edit'), [
            'siteName'       => $branding['siteName'],
            'siteLogo'       => $branding['siteLogo'],
            'offer'          => $offer,
            'operators'      => $operators,
            'lockedOperator' => $lockedOperator,
            'categories'     => self::ALLOWED_CATEGORIES,
            'validities'     => self::VALIDITIES,
            'offerType'      => 'regular',
        ]);
    }

    public function update(Request $request, int $id)
    {
        $packageTable = $this->resolvePackageTable();
        if (!$packageTable) {
            return back()->with('error', 'Regular Offer টেবিল পাওয়া যায়নি।');
        }

        $existing = DB::table($packageTable)->where('id', $id)->first();
        if (!$existing) {
            return back()->with('error', 'নির্বাচিত Regular Offer পাওয়া যায়নি।');
        }

        $existingOpId = (int) ($existing->operator_id ?? $existing->operator ?? $request->input('operator_id') ?? 0);
        $request->merge(['operator_id' => $existingOpId]);

        $validated = $request->validate([
            'operator_id'    => ['required', 'integer', 'min:1'],
            'title'          => ['required', 'string', 'min:2', 'max:180'],
            'service_type'   => ['nullable', 'string', 'max:40'],
            'categories'     => ['required', 'array', 'min:1'],
            'categories.*'   => ['string', 'in:All,Internet,Minute,Bundle,all,internet,minute,bundle'],
            'category'       => ['nullable', 'string', 'max:120'],
            'regular_price'  => ['required', 'numeric', 'min:0'],
            'cost_price'     => ['nullable', 'numeric', 'min:0'],
            'commission'     => ['nullable', 'numeric', 'min:0'],
            'offer_price'    => ['nullable', 'numeric', 'min:0'],
            'validity'       => ['required', 'integer', 'in:3,7,15,30'],
            'status'         => ['required', 'in:active,inactive'],
            'sort_order'     => ['nullable', 'integer'],
            'is_featured'    => ['nullable'],
            'api_package_id' => ['nullable', 'string', 'max:100'],
            'api_code'       => ['nullable', 'string', 'max:100'],
            'description'    => ['nullable', 'string', 'max:2000'],
            'banner'         => ['nullable', 'file', 'image', 'mimes:jpg,jpeg,png,webp,gif', 'max:3072'],
        ]);

        $cats = $this->normalizeCategories($validated['categories'] ?? ($validated['category'] ?? []));
        if (empty($cats)) {
            return back()->withInput()->withErrors(['categories' => 'অন্তত একটি ক্যাটাগরি সিলেক্ট করুন।']);
        }
        $catString = implode(', ', $cats);

        $validityDays = $this->normalizeValidity($validated['validity']);
        $validityLabel = $validityDays . ' Days';
        $pricing = $this->computePricing($validated);

        $isFeatured  = !empty($validated['is_featured']) ? 1 : 0;
        $statusStr   = (string) $validated['status'];
        $isActiveInt = $statusStr === 'active' ? 1 : 0;

        $oldBanner = $this->extractRawBanner($existing);
        $newBanner = null;

        try {
            $newBanner = $this->storeBanner($request, $existingOpId);
            $finalBanner = $newBanner ?: $oldBanner;

            $update = ['updated_at' => now()];

            if (Schema::hasColumn($packageTable, 'operator_id')) $update['operator_id'] = $existingOpId;
            if (Schema::hasColumn($packageTable, 'operator')) $update['operator'] = $existingOpId;
            if (Schema::hasColumn($packageTable, 'title')) $update['title'] = trim((string) $validated['title']);
            if (Schema::hasColumn($packageTable, 'name')) $update['name'] = trim((string) $validated['title']);
            if (Schema::hasColumn($packageTable, 'offer_name')) $update['offer_name'] = trim((string) $validated['title']);
            if (Schema::hasColumn($packageTable, 'service_type')) $update['service_type'] = strtoupper(trim((string) ($validated['service_type'] ?? 'API')));
            if (Schema::hasColumn($packageTable, 'category')) $update['category'] = $catString;
            if (Schema::hasColumn($packageTable, 'categories')) $update['categories'] = json_encode($cats);

            if (Schema::hasColumn($packageTable, 'regular_price')) $update['regular_price'] = $pricing['regular_price'];
            if (Schema::hasColumn($packageTable, 'cost_price')) $update['cost_price'] = $pricing['cost_price'];
            if (Schema::hasColumn($packageTable, 'commission')) $update['commission'] = $pricing['commission'];
            if (Schema::hasColumn($packageTable, 'discount')) $update['discount'] = $pricing['discount'];
            if (Schema::hasColumn($packageTable, 'offer_price')) $update['offer_price'] = $pricing['offer_price'];
            if (Schema::hasColumn($packageTable, 'price')) $update['price'] = $pricing['offer_price'];
            if (Schema::hasColumn($packageTable, 'amount')) $update['amount'] = $pricing['offer_price'];

            if (Schema::hasColumn($packageTable, 'validity')) $update['validity'] = $validityLabel;
            if (Schema::hasColumn($packageTable, 'validity_days')) $update['validity_days'] = $validityDays;
            if (Schema::hasColumn($packageTable, 'duration')) $update['duration'] = $validityLabel;

            if ($finalBanner !== null) {
                foreach (['banner_path', 'banner', 'banner_url', 'banner_image', 'offer_banner', 'thumbnail'] as $bCol) {
                    if (Schema::hasColumn($packageTable, $bCol)) {
                        $update[$bCol] = $finalBanner;
                    }
                }
            }

            if (Schema::hasColumn($packageTable, 'status')) $update['status'] = $statusStr;
            if (Schema::hasColumn($packageTable, 'is_active')) $update['is_active'] = $isActiveInt;
            if (Schema::hasColumn($packageTable, 'sort_order')) $update['sort_order'] = (int) ($validated['sort_order'] ?? 0);
            if (Schema::hasColumn($packageTable, 'is_featured')) $update['is_featured'] = $isFeatured;
            if (Schema::hasColumn($packageTable, 'featured')) $update['featured'] = $isFeatured;
            if (Schema::hasColumn($packageTable, 'api_package_id')) $update['api_package_id'] = trim((string) ($validated['api_package_id'] ?? ''));
            if (Schema::hasColumn($packageTable, 'api_code')) $update['api_code'] = trim((string) ($validated['api_code'] ?? ''));
            if (Schema::hasColumn($packageTable, 'description')) $update['description'] = trim((string) ($validated['description'] ?? ''));
            if (Schema::hasColumn($packageTable, 'details')) $update['details'] = trim((string) ($validated['description'] ?? ''));

            DB::table($packageTable)->where('id', $id)->update($update);

            if ($newBanner && $oldBanner && $oldBanner !== $newBanner) {
                $this->removeStoredFile($oldBanner, self::BANNER_DIRECTORY);
            }

            $this->clearViewCacheQuietly();

            return redirect()
                ->route('admin.regular.operator', ['operatorId' => $existingOpId])
                ->with('success', 'Regular Offer (' . $validated['title'] . ') সফলভাবে আপডেট হয়েছে।');
        } catch (\Throwable $e) {
            if ($newBanner) {
                $this->removeStoredFile($newBanner, self::BANNER_DIRECTORY);
            }
            Log::error('RegularPackageController@update error: ' . $e->getMessage());
            return back()->withInput()->with('error', 'Regular Offer আপডেট করা যায়নি: ' . $e->getMessage());
        }
    }

    public function bulkAction(Request $request)
    {
        $packageTable = $this->resolvePackageTable();
        if (!$packageTable) {
            return back()->with('error', 'Regular Offer টেবিল পাওয়া যায়নি।');
        }

        $ids = array_values(array_unique(array_filter(array_map('intval', (array) $request->input('ids', [])))));
        $action = strtolower(trim((string) $request->input('action', '')));

        if (empty($ids)) {
            return back()->with('error', 'প্রথমে অন্তত একটি Regular Offer নির্বাচন করুন।');
        }

        if (!in_array($action, ['activate', 'deactivate', 'active', 'inactive', 'delete'], true)) {
            return back()->with('error', 'সঠিক Bulk Action নির্বাচন করুন।');
        }

        try {
            if ($action === 'delete') {
                $rows = DB::table($packageTable)->whereIn('id', $ids)->get();
                DB::table($packageTable)->whereIn('id', $ids)->delete();

                foreach ($rows as $row) {
                    $this->removeStoredFile($this->extractRawBanner($row), self::BANNER_DIRECTORY);
                }

                $this->clearViewCacheQuietly();
                return back()->with('success', count($ids) . 'টি Regular Offer ডিলিট করা হয়েছে।');
            }

            $isActive = in_array($action, ['activate', 'active'], true);
            $update = ['updated_at' => now()];

            if (Schema::hasColumn($packageTable, 'status')) {
                $update['status'] = $isActive ? 'active' : 'inactive';
            }
            if (Schema::hasColumn($packageTable, 'is_active')) {
                $update['is_active'] = $isActive ? 1 : 0;
            }

            DB::table($packageTable)->whereIn('id', $ids)->update($update);
            $this->clearViewCacheQuietly();

            $label = $isActive ? 'Activated' : 'Deactivated';
            return back()->with('success', count($ids) . "টি Regular Offer সফলভাবে {$label} করা হয়েছে।");
        } catch (\Throwable $e) {
            Log::error('RegularPackageController@bulkAction error: ' . $e->getMessage());
            return back()->with('error', 'Bulk Action সম্পন্ন করা যায়নি: ' . $e->getMessage());
        }
    }

    public function destroy(int $id)
    {
        $packageTable = $this->resolvePackageTable();
        if (!$packageTable) {
            return back()->with('error', 'Regular Offer টেবিল পাওয়া যায়নি।');
        }

        try {
            $row = DB::table($packageTable)->where('id', $id)->first();
            if (!$row) {
                return back()->with('error', 'নির্বাচিত Regular Offer পাওয়া যায়নি।');
            }

            $banner = $this->extractRawBanner($row);
            DB::table($packageTable)->where('id', $id)->delete();
            $this->removeStoredFile($banner, self::BANNER_DIRECTORY);
            $this->clearViewCacheQuietly();

            return back()->with('success', 'Regular Offer সফলভাবে ডিলিট করা হয়েছে।');
        } catch (\Throwable $e) {
            Log::error('RegularPackageController@destroy error: ' . $e->getMessage());
            return back()->with('error', 'Regular Offer ডিলিট করা যায়নি: ' . $e->getMessage());
        }
    }
}
