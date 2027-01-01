<?php

namespace App\Http\Controllers\User;

use App\Http\Controllers\Controller;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

class HistoryController extends Controller
{
    private const TZ = 'Asia/Dhaka';
    private const PER_TABLE_LIMIT = 500;

    /** @var array<string, bool> */
    private array $schemaCache = [];

    private function nowBd(): Carbon
    {
        return Carbon::now(self::TZ);
    }

    private function hasTableCached(string $table): bool
    {
        $key = 't:' . $table;
        if (!array_key_exists($key, $this->schemaCache)) {
            $this->schemaCache[$key] = Schema::hasTable($table);
        }

        return $this->schemaCache[$key];
    }

    private function hasColumnCached(string $table, string $column): bool
    {
        $key = 'c:' . $table . '.' . $column;
        if (!array_key_exists($key, $this->schemaCache)) {
            $this->schemaCache[$key] = $this->hasTableCached($table) && Schema::hasColumn($table, $column);
        }

        return $this->schemaCache[$key];
    }

    private function parseBdCarbon(mixed $value): ?Carbon
    {
        if (empty($value)) {
            return null;
        }
        try {
            return Carbon::parse((string) $value)->setTimezone(self::TZ);
        } catch (Throwable) {
            return null;
        }
    }

    private function normTrx(mixed $trx): string
    {
        return preg_replace('/\s+/', '', strtoupper(trim((string) $trx))) ?? '';
    }

    /**
     * Load site name and logo supporting both key-value site_settings (setting_key/setting_value)
     * and single-row settings tables.
     *
     * @return array{siteName: string, logoUrl: ?string}
     */
    private function resolveSiteBranding(): array
    {
        $siteName = null;
        $logoUrl = null;

        if ($this->hasTableCached('site_settings')
            && $this->hasColumnCached('site_settings', 'setting_key')
            && $this->hasColumnCached('site_settings', 'setting_value')) {
            try {
                $pairs = DB::table('site_settings')
                    ->whereIn('setting_key', [
                        'site_name', 'app_name', 'brand_name', 'company_name',
                        'site_logo', 'logo', 'app_logo', 'brand_logo', 'header_logo',
                    ])
                    ->pluck('setting_value', 'setting_key');

                foreach (['site_name', 'app_name', 'brand_name', 'company_name'] as $k) {
                    $v = trim((string) ($pairs[$k] ?? ''));
                    if ($v !== '') {
                        $siteName = $v;
                        break;
                    }
                }
                foreach (['site_logo', 'logo', 'app_logo', 'brand_logo', 'header_logo'] as $k) {
                    $v = trim((string) ($pairs[$k] ?? ''));
                    if ($v !== '') {
                        $logoUrl = $this->resolvePublicAssetUrl($v);
                        break;
                    }
                }
            } catch (Throwable) {
                // Continue fallback
            }
        }

        if (!$siteName || !$logoUrl) {
            foreach (['general_settings', 'settings', 'app_settings'] as $table) {
                if (!$this->hasTableCached($table)) {
                    continue;
                }
                try {
                    $row = DB::table($table)->orderBy('id', 'asc')->first();
                    if (!$row) {
                        continue;
                    }
                    if (!$siteName) {
                        foreach (['site_name', 'app_name', 'brand_name', 'company_name', 'title', 'name'] as $col) {
                            if (isset($row->{$col}) && trim((string) $row->{$col}) !== '') {
                                $siteName = trim((string) $row->{$col});
                                break;
                            }
                        }
                    }
                    if (!$logoUrl) {
                        foreach (['site_logo', 'logo', 'app_logo', 'brand_logo', 'header_logo', 'favicon'] as $logoCol) {
                            if (isset($row->{$logoCol}) && trim((string) $row->{$logoCol}) !== '') {
                                $logoUrl = $this->resolvePublicAssetUrl(trim((string) $row->{$logoCol}));
                                break;
                            }
                        }
                    }
                    if ($siteName && $logoUrl) {
                        break;
                    }
                } catch (Throwable) {
                    continue;
                }
            }
        }

        if (!$siteName) {
            $envName = trim((string) config('app.name', ''));
            $siteName = ($envName !== '' && strtolower($envName) !== 'laravel' && strtoupper($envName) !== 'TELECOM SERVER PRO')
                ? $envName
                : 'Mubarak Telecom';
        }

        if (!$logoUrl) {
            foreach (['images/logo.png', 'images/logo.jpg', 'assets/images/logo.png', 'uploads/logo.png', 'logo.png'] as $file) {
                if (is_file(public_path($file))) {
                    $logoUrl = secure_asset($file);
                    break;
                }
            }
        }

        return [
            'siteName' => $siteName,
            'logoUrl'  => $logoUrl,
        ];
    }

    private function resolvePublicAssetUrl(string $raw): string
    {
        if (preg_match('#^https?://#i', $raw)) {
            return preg_replace('#^http://#i', 'https://', $raw) ?? $raw;
        }
        $cleanPath = ltrim((string) preg_replace('#^(public/|storage/)#', '', $raw), '/');
        if (is_file(public_path($cleanPath))) {
            return secure_asset($cleanPath);
        }
        if (is_file(public_path('storage/' . $cleanPath))) {
            return secure_asset('storage/' . $cleanPath);
        }
        return secure_asset($cleanPath);
    }

    private function isRegistrationPayment(object $gtx): bool
    {
        $invoice = strtoupper(trim((string) ($gtx->invoice_id ?? '')));
        if ($invoice !== '' && (str_starts_with($invoice, 'REG-') || str_starts_with($invoice, 'REG_'))) {
            return true;
        }

        $meta = $this->decodeJsonArray($gtx->meta_data ?? null);
        $purpose = strtolower(trim((string) ($meta['purpose'] ?? $gtx->purpose ?? '')));
        if ($purpose !== '' && (str_contains($purpose, 'reg') || str_contains($purpose, 'signup') || str_contains($purpose, 'activation'))) {
            return true;
        }

        return false;
    }

    /** @return array<string, mixed> */
    private function decodeJsonArray(mixed $value): array
    {
        if (is_array($value)) {
            return $value;
        }
        if (!is_string($value) || trim($value) === '') {
            return [];
        }
        $decoded = json_decode($value, true);
        return is_array($decoded) ? $decoded : [];
    }

    /**
     * Convert raw database/gateway status strings into crisp user-facing labels and badge palettes.
     *
     * @return array{key: string, label: string, color: string, bg: string, border: string}
     */
    private function presentStatus(string $rawStatus, string $context = 'default'): array
    {
        $s = strtolower(trim($rawStatus));

        if ($s === 'unverified_gateway_response') {
            return ['key' => 'pending', 'label' => 'Verification Pending', 'color' => '#92400e', 'bg' => '#fffbeb', 'border' => '#fde68a'];
        }
        if (in_array($s, ['completed', 'complete', 'success', 'successful', 'paid'], true)) {
            return ['key' => 'completed', 'label' => 'Completed', 'color' => '#065f46', 'bg' => '#ecfdf5', 'border' => '#a7f3d0'];
        }
        if ($s === 'approved') {
            return ['key' => 'completed', 'label' => 'Approved', 'color' => '#065f46', 'bg' => '#ecfdf5', 'border' => '#a7f3d0'];
        }
        if ($s === 'credited') {
            return ['key' => 'completed', 'label' => 'Credited', 'color' => '#065f46', 'bg' => '#ecfdf5', 'border' => '#a7f3d0'];
        }
        if ($s === 'sent') {
            return ['key' => 'completed', 'label' => 'Sent', 'color' => '#1e40af', 'bg' => '#eff6ff', 'border' => '#bfdbfe'];
        }
        if ($s === 'received') {
            return ['key' => 'completed', 'label' => 'Received', 'color' => '#065f46', 'bg' => '#ecfdf5', 'border' => '#a7f3d0'];
        }
        if ($s === 'dispatched' || $s === 'processing') {
            return ['key' => 'pending', 'label' => 'Processing', 'color' => '#1e40af', 'bg' => '#eff6ff', 'border' => '#bfdbfe'];
        }
        if ($s === 'refunded') {
            return ['key' => 'refunded', 'label' => 'Refunded', 'color' => '#1e40af', 'bg' => '#eff6ff', 'border' => '#bfdbfe'];
        }
        if (in_array($s, ['cancelled', 'canceled'], true)) {
            return ['key' => 'failed', 'label' => 'Cancelled', 'color' => '#991b1b', 'bg' => '#fef2f2', 'border' => '#fecaca'];
        }
        if ($s === 'rejected') {
            return ['key' => 'failed', 'label' => 'Rejected', 'color' => '#991b1b', 'bg' => '#fef2f2', 'border' => '#fecaca'];
        }
        if (in_array($s, ['failed', 'expired', 'error'], true)) {
            return ['key' => 'failed', 'label' => 'Failed', 'color' => '#991b1b', 'bg' => '#fef2f2', 'border' => '#fecaca'];
        }

        $cleanLabel = ucwords(str_replace(['_', '-'], ' ', $s ?: 'pending'));
        return [
            'key'    => 'pending',
            'label'  => $context === 'transfer' ? $cleanLabel : ($cleanLabel ?: 'Pending'),
            'color'  => '#92400e',
            'bg'     => '#fffbeb',
            'border' => '#fde68a',
        ];
    }

    /** @return array<int, array<string, string>> */
    private function categories(): array
    {
        return [
            ['key' => 'all',          'label' => 'All History',    'icon' => 'history', 'bg' => 'linear-gradient(135deg,#f43f5e,#e11d48)'],
            ['key' => 'payment',      'label' => 'Add Money',      'icon' => 'send',    'bg' => 'linear-gradient(135deg,#6366f1,#4f46e5)'],
            ['key' => 'send_money',   'label' => 'Send Money',     'icon' => 'send',    'bg' => 'linear-gradient(135deg,#0ea5e9,#0369a1)'],
            ['key' => 'flexiload',    'label' => 'Flexiload',      'icon' => 'mobile',  'bg' => 'linear-gradient(135deg,#38bdf8,#0284c7)'],
            ['key' => 'drive_pack',   'label' => 'Drive Pack',     'icon' => 'layers',  'bg' => 'linear-gradient(135deg,#3b82f6,#1d4ed8)'],
            ['key' => 'regular_pack', 'label' => 'Regular Pack',   'icon' => 'layers',  'bg' => 'linear-gradient(135deg,#f59e0b,#d97706)'],
            ['key' => 'bkash',        'label' => 'bKash',          'icon' => 'bkash',   'bg' => 'linear-gradient(135deg,#ec4899,#db2777)'],
            ['key' => 'nagad',        'label' => 'Nagad',          'icon' => 'nagad',   'bg' => 'linear-gradient(135deg,#fb923c,#ea580c)'],
            ['key' => 'rocket',       'label' => 'Rocket',         'icon' => 'rocket',  'bg' => 'linear-gradient(135deg,#a855f7,#7e22ce)'],
            ['key' => 'pay_bill',     'label' => 'Pay Bill',       'icon' => 'bill',    'bg' => 'linear-gradient(135deg,#34d399,#059669)'],
            ['key' => 'referral',     'label' => 'Referral Bonus', 'icon' => 'gift',    'bg' => 'linear-gradient(135deg,#10b981,#047857)'],
        ];
    }

    public function index(Request $request)
    {
        /** @var User $user */
        $user = Auth::guard('web')->user();
        $category = $this->normalizeCategoryFilter((string) $request->query('category', ''));
        $statusFilter = $this->normalizeStatusFilter((string) $request->query('status', 'all'));
        $walletFilter = $this->normalizeWalletFilter((string) $request->query('wallet', 'all'));
        $search = trim((string) $request->query('q', ''));
        $yearParam = $request->query('year');
        $monthParam = $request->query('month');
        $selectedYear = ($yearParam !== null && $yearParam !== '' && $yearParam !== 'all')
            ? (int) $yearParam
            : null;
        $selectedMonth = ($monthParam !== null && $monthParam !== '' && $monthParam !== 'all')
            ? (int) $monthParam
            : null;

        if ($selectedYear !== null && ($selectedYear < 2020 || $selectedYear > 2100)) {
            $selectedYear = null;
        }
        if ($selectedMonth !== null && ($selectedMonth < 1 || $selectedMonth > 12)) {
            $selectedMonth = null;
        }

        $branding = $this->resolveSiteBranding();
        $categories = $this->categories();
        $allItems = $this->collectUserHistory($user);

        $availableYears = $this->extractAvailableYears($allItems);
        $showMenuGrid = ($category === '');

        $filteredItems = $showMenuGrid
            ? collect()
            : $this->applyFilters($allItems, $category, $statusFilter, $walletFilter, $search, $selectedYear, $selectedMonth);

        $summary = $this->buildSummary($showMenuGrid ? $allItems : $filteredItems);
        $activeCategoryObj = collect($categories)->firstWhere('key', $category);
        $activeCategoryName = match ($category) {
            'package' => 'Drive & Regular Packages',
            default   => $activeCategoryObj['label'] ?? 'All History',
        };

        $viewName = view()->exists('user.history') ? 'user.history' : 'user.history.index';

        return view($viewName, [
            'user'               => $user,
            'siteName'           => $branding['siteName'],
            'logoUrl'            => $branding['logoUrl'],
            'timezone'           => self::TZ,
            'categories'         => $categories,
            'showMenuGrid'       => $showMenuGrid,
            'activeCategory'     => $category,
            'activeCategoryName' => $activeCategoryName,
            'searchQuery'        => $search,
            'statusFilter'       => $statusFilter,
            'walletFilter'       => $walletFilter,
            'selectedYear'       => $selectedYear,
            'selectedMonth'      => $selectedMonth,
            'availableYears'     => $availableYears,
            'summary'            => $summary,
            'balances'           => [
                'main'  => round((float) ($user->balance ?? 0), 2),
                'drive' => round((float) ($user->drive_balance ?? 0), 2),
            ],
            'transactions'       => $filteredItems,
        ]);
    }

    public function stats(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = Auth::guard('web')->user();
        $category = $this->normalizeCategoryFilter((string) $request->query('category', 'all'));
        $statusFilter = $this->normalizeStatusFilter((string) $request->query('status', 'all'));
        $walletFilter = $this->normalizeWalletFilter((string) $request->query('wallet', 'all'));
        $yearParam = $request->query('year');
        $monthParam = $request->query('month');
        $selectedYear = ($yearParam !== null && $yearParam !== '' && $yearParam !== 'all') ? (int) $yearParam : null;
        $selectedMonth = ($monthParam !== null && $monthParam !== '' && $monthParam !== 'all') ? (int) $monthParam : null;

        $allItems = $this->collectUserHistory($user);
        $filtered = $this->applyFilters($allItems, $category, $statusFilter, $walletFilter, '', $selectedYear, $selectedMonth);

        return response()->json([
            'status'          => 'success',
            'timezone'        => self::TZ,
            'available_years' => $this->extractAvailableYears($allItems)->values()->all(),
            'balances'        => [
                'main'  => round((float) ($user->balance ?? 0), 2),
                'drive' => round((float) ($user->drive_balance ?? 0), 2),
            ],
            'summary'         => $this->buildSummary($filtered),
        ]);
    }

    public function data(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = Auth::guard('web')->user();
        $category = $this->normalizeCategoryFilter((string) $request->query('category', 'all'));
        $statusFilter = $this->normalizeStatusFilter((string) $request->query('status', 'all'));
        $walletFilter = $this->normalizeWalletFilter((string) $request->query('wallet', 'all'));
        $search = trim((string) $request->query('q', ''));
        $yearParam = $request->query('year');
        $monthParam = $request->query('month');
        $selectedYear = ($yearParam !== null && $yearParam !== '' && $yearParam !== 'all') ? (int) $yearParam : null;
        $selectedMonth = ($monthParam !== null && $monthParam !== '' && $monthParam !== 'all') ? (int) $monthParam : null;
        $limit = max(10, min(200, (int) $request->query('limit', 100)));

        $allItems = $this->collectUserHistory($user);
        $filtered = $this->applyFilters($allItems, $category, $statusFilter, $walletFilter, $search, $selectedYear, $selectedMonth);

        return response()->json([
            'status'   => 'success',
            'timezone' => self::TZ,
            'total'    => $filtered->count(),
            'summary'  => $this->buildSummary($filtered),
            'balances' => [
                'main'  => round((float) ($user->balance ?? 0), 2),
                'drive' => round((float) ($user->drive_balance ?? 0), 2),
            ],
            'items'    => $filtered->take($limit)->values()->all(),
        ]);
    }

    public function export(Request $request): StreamedResponse
    {
        /** @var User $user */
        $user = Auth::guard('web')->user();
        $category = $this->normalizeCategoryFilter((string) $request->query('category', 'all'));
        $statusFilter = $this->normalizeStatusFilter((string) $request->query('status', 'all'));
        $walletFilter = $this->normalizeWalletFilter((string) $request->query('wallet', 'all'));
        $search = trim((string) $request->query('q', ''));
        $yearParam = $request->query('year');
        $monthParam = $request->query('month');
        $selectedYear = ($yearParam !== null && $yearParam !== '' && $yearParam !== 'all') ? (int) $yearParam : null;
        $selectedMonth = ($monthParam !== null && $monthParam !== '' && $monthParam !== 'all') ? (int) $monthParam : null;

        $allItems = $this->collectUserHistory($user);
        $filtered = $this->applyFilters($allItems, $category, $statusFilter, $walletFilter, $search, $selectedYear, $selectedMonth);

        $fileName = 'history-' . ($category ?: 'all') . '-' . $this->nowBd()->format('Ymd-His') . '.csv';
        $safeCell = static function (mixed $v): string {
            $str = (string) ($v ?? '');
            // Protect against CSV formula injection in Excel/Sheets
            if ($str !== '' && in_array($str[0], ['=', '+', '-', '@', "\t", "\r"], true)) {
                return "'" . $str;
            }
            return $str;
        };

        return response()->streamDownload(function () use ($filtered, $safeCell): void {
            $out = fopen('php://output', 'w');
            if ($out === false) {
                return;
            }
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, ['Date (BST)', 'Category', 'Title', 'TrxID', 'Wallet', 'Type', 'Amount (BDT)', 'Before', 'After', 'Status', 'Note']);
            foreach ($filtered as $row) {
                fputcsv($out, [
                    $safeCell($row['date_text']),
                    $safeCell($row['category']),
                    $safeCell($row['title']),
                    $safeCell($row['trx_id']),
                    $safeCell(strtoupper((string) $row['wallet'])),
                    $row['is_credit'] ? 'CREDIT' : 'DEBIT',
                    number_format((float) $row['amount'], 2, '.', ''),
                    number_format((float) $row['before_balance'], 2, '.', ''),
                    number_format((float) $row['after_balance'], 2, '.', ''),
                    $safeCell($row['status_text']),
                    $safeCell($row['admin_note'] !== '' ? $row['admin_note'] : $row['note_text']),
                ]);
            }
            fclose($out);
        }, $fileName, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Cache-Control' => 'no-store, no-cache',
        ]);
    }

    public function show(Request $request, string $type, int $id)
    {
        return $this->renderSingleTransaction($type, $id, false);
    }

    public function receipt(Request $request, string $type, int $id)
    {
        return $this->renderSingleTransaction($type, $id, true);
    }

    private function renderSingleTransaction(string $type, int $id, bool $isReceipt)
    {
        /** @var User $user */
        $user = Auth::guard('web')->user();
        $cleanType = strtolower(trim($type));
        $targetKey = $cleanType . '_' . $id;

        $allItems = $this->collectUserHistory($user);
        $entry = $allItems->first(static fn (array $item): bool => $item['id'] === $targetKey
            || ($item['source_type'] === $cleanType && (int) $item['source_id'] === $id));

        if (!$entry) {
            abort(404, 'Transaction not found.');
        }

        $branding = $this->resolveSiteBranding();
        $viewName = $isReceipt && view()->exists('user.history.receipt')
            ? 'user.history.receipt'
            : (view()->exists('user.history.show') ? 'user.history.show' : (view()->exists('user.history') ? 'user.history' : 'user.history.index'));

        if ($viewName === 'user.history' || $viewName === 'user.history.index') {
            return view($viewName, [
                'user'               => $user,
                'siteName'           => $branding['siteName'],
                'logoUrl'            => $branding['logoUrl'],
                'timezone'           => self::TZ,
                'categories'         => $this->categories(),
                'showMenuGrid'       => false,
                'activeCategory'     => $entry['category'],
                'activeCategoryName' => $entry['title'],
                'searchQuery'        => $entry['trx_id'],
                'statusFilter'       => 'all',
                'walletFilter'       => 'all',
                'selectedYear'       => null,
                'selectedMonth'      => null,
                'availableYears'     => $this->extractAvailableYears($allItems),
                'summary'            => $this->buildSummary(collect([$entry])),
                'balances'           => [
                    'main'  => round((float) ($user->balance ?? 0), 2),
                    'drive' => round((float) ($user->drive_balance ?? 0), 2),
                ],
                'transactions'       => collect([$entry]),
            ]);
        }

        return view($viewName, [
            'user'        => $user,
            'siteName'    => $branding['siteName'],
            'logoUrl'     => $branding['logoUrl'],
            'timezone'    => self::TZ,
            'transaction' => $entry,
            'isReceipt'   => $isReceipt,
        ]);
    }

    // Category shortcut redirects wired in routes/web.php
    public function payBill(): RedirectResponse    { return redirect()->route('user.history', ['category' => 'pay_bill']); }
    public function flexiload(): RedirectResponse  { return redirect()->route('user.history', ['category' => 'flexiload']); }
    public function referral(): RedirectResponse   { return redirect()->route('user.history', ['category' => 'referral']); }
    public function drivePack(): RedirectResponse  { return redirect()->route('user.history', ['category' => 'drive_pack']); }
    public function addMoney(): RedirectResponse   { return redirect()->route('user.history', ['category' => 'payment']); }
    public function sendMoney(): RedirectResponse  { return redirect()->route('user.history', ['category' => 'send_money']); }

    private function normalizeCategoryFilter(string $raw): string
    {
        $c = strtolower(trim($raw));
        return match ($c) {
            'add_money', 'deposit', 'payments' => 'payment',
            'transfer', 'send'                 => 'send_money',
            'recharge'                         => 'flexiload',
            'drive', 'drive_offer'             => 'drive_pack',
            'regular', 'regular_offer'         => 'regular_pack',
            'b_banking', 'mfs_bkash'           => 'bkash',
            'mfs_nagad'                        => 'nagad',
            'mfs_rocket'                       => 'rocket',
            'bill', 'paybill', 'pay-bill'      => 'pay_bill',
            'ref', 'referral_bonus'            => 'referral',
            '', 'all', 'payment', 'send_money', 'flexiload',
            'drive_pack', 'regular_pack', 'package',
            'bkash', 'nagad', 'rocket', 'pay_bill', 'referral' => $c,
            default                            => 'all',
        };
    }

    private function normalizeStatusFilter(string $raw): string
    {
        $s = strtolower(trim($raw));
        return in_array($s, ['all', 'completed', 'pending', 'failed', 'refunded'], true) ? $s : 'all';
    }

    private function normalizeWalletFilter(string $raw): string
    {
        $w = strtolower(trim($raw));
        return in_array($w, ['all', 'main', 'drive'], true) ? $w : 'all';
    }

    /**
     * Collect, deduplicate, sort newest-first, and compute exact wallet-wise running balances
     * strictly for the authenticated user.
     *
     * @return Collection<int, array<string, mixed>>
     */
    private function collectUserHistory(User $user): Collection
    {
        $uid = (int) $user->id;
        $rawEvents = [];

        $seenAddMoneyReqIds = [];
        $seenAddMoneyInvoices = [];
        $seenAddMoneyTrxIds = [];
        $seenRechargeRecordIds = [];
        $seenRechargeTrxIds = [];

        // 1. Add Money Requests (authoritative status for manual/SMS/gateway deposits)
        if ($this->hasTableCached('add_money_requests') && $this->hasColumnCached('add_money_requests', 'user_id')) {
            $addReqs = DB::table('add_money_requests')
                ->where('user_id', $uid)
                ->orderByDesc('id')
                ->limit(self::PER_TABLE_LIMIT)
                ->get();

            foreach ($addReqs as $req) {
                $prov = strtolower(trim((string) ($req->provider ?? '')));
                $isMfs = in_array($prov, ['bkash', 'nagad', 'rocket'], true);
                $cat = $isMfs ? $prov : 'payment';
                $mode = strtolower(trim((string) ($req->mode ?? 'personal_auto')));
                $baseAmt = round((float) ($req->amount ?? 0), 2);
                $bonusAmt = round((float) ($req->bonus_amount ?? 0), 2);
                $creditAmt = round((float) ($req->total_credit ?? 0), 2);
                if ($creditAmt <= 0) {
                    $creditAmt = round($baseAmt + $bonusAmt, 2);
                }

                $stRaw = strtolower(trim((string) ($req->status ?? 'pending')));
                $isSettled = in_array($stRaw, ['completed', 'approved', 'success', 'paid'], true);
                $pres = $this->presentStatus($stRaw, 'add_money');

                $wallet = strtolower(trim((string) ($req->wallet_type ?? 'main')));
                if (!in_array($wallet, ['main', 'drive'], true)) {
                    $wallet = 'main';
                }

                $trxNorm = $this->normTrx($req->trx_id ?? '');
                $invNorm = $this->normTrx($req->invoice_id ?? '');
                $seenAddMoneyReqIds[(int) $req->id] = true;
                if ($trxNorm !== '') {
                    $seenAddMoneyTrxIds[$trxNorm] = true;
                }
                if ($invNorm !== '') {
                    $seenAddMoneyInvoices[$invNorm] = true;
                }

                $dt = $this->parseBdCarbon($req->credited_at ?? $req->created_at ?? null);
                $ts = $dt ? $dt->timestamp : 0;
                $modeLabel = str_contains($mode, 'gateway') ? 'Auto Gateway' : 'Auto SMS / Manual';
                $provLabel = $isMfs ? strtoupper($prov) : 'Add Money';
                $displayTrx = trim((string) ($req->trx_id ?: ($req->invoice_id ?: ('ADD-' . $req->id))));

                $rawEvents[] = $this->makeEvent([
                    'id'              => 'add_' . $req->id,
                    'source_type'     => 'add_money',
                    'source_id'       => (int) $req->id,
                    'category'        => $cat,
                    'extra_categories'=> ['payment'],
                    'icon_type'       => 'deposit',
                    'title'           => $provLabel . ' • Add Money',
                    'subtitle'        => $modeLabel . ' → ' . strtoupper($wallet) . ' Wallet' . ($bonusAmt > 0 ? ' (+Bonus ৳' . number_format($bonusAmt, 2) . ')' : ''),
                    'dt'              => $dt,
                    'trx_id'          => $displayTrx,
                    'account_number'  => (string) ($req->sender_number ?? ''),
                    'note_text'       => !empty($req->sender_number) ? ('Sender: ' . $req->sender_number) : 'Wallet Deposit',
                    'admin_note'      => trim((string) ($req->admin_note ?? '')),
                    'status_key'      => $pres['key'],
                    'status_text'     => $pres['label'],
                    'status_color'    => $pres['color'],
                    'status_bg'       => $pres['bg'],
                    'status_border'   => $pres['border'],
                    'is_credit'       => true,
                    'amount'          => $creditAmt,
                    'charge'          => 0.0,
                    'wallet'          => $wallet,
                    'delta'           => $isSettled ? $creditAmt : 0.0,
                    'affects_balance' => $isSettled,
                    'sort_ts'         => $ts,
                    'sort_tie'        => 200000 + (int) $req->id,
                ]);
            }
        }

        // 2. Gateway Transactions (deduplicated against add_money_requests & excluding REG- fees)
        if ($this->hasTableCached('gateway_transactions') && $this->hasColumnCached('gateway_transactions', 'user_id')) {
            $gwTxs = DB::table('gateway_transactions')
                ->where('user_id', $uid)
                ->orderByDesc('id')
                ->limit(self::PER_TABLE_LIMIT)
                ->get();

            foreach ($gwTxs as $gtx) {
                if ($this->isRegistrationPayment($gtx)) {
                    continue;
                }

                $meta = $this->decodeJsonArray($gtx->meta_data ?? null);
                $linkedReqId = (int) ($meta['add_money_request_id'] ?? 0);
                $invNorm = $this->normTrx($gtx->invoice_id ?? '');
                $trxNorm = $this->normTrx($gtx->trx_id ?? '');

                if (($linkedReqId > 0 && isset($seenAddMoneyReqIds[$linkedReqId]))
                    || ($invNorm !== '' && isset($seenAddMoneyInvoices[$invNorm]))
                    || ($trxNorm !== '' && isset($seenAddMoneyTrxIds[$trxNorm]))) {
                    continue;
                }

                $gwStatus = strtoupper(trim((string) ($gtx->gateway_status ?? 'PENDING')));
                $isSettled = ((int) ($gtx->is_credited ?? 0) === 1)
                    || in_array($gwStatus, ['COMPLETED', 'SUCCESS', 'PAID'], true);
                $pres = $this->presentStatus($gwStatus, 'gateway');

                $creditAmt = round((float) ($gtx->total_credit ?? 0), 2);
                if ($creditAmt <= 0) {
                    $creditAmt = round((float) ($gtx->amount ?? 0) + (float) ($gtx->bonus_amount ?? 0), 2);
                }

                $wallet = strtolower(trim((string) ($gtx->wallet_type ?? 'main')));
                if (!in_array($wallet, ['main', 'drive'], true)) {
                    $wallet = 'main';
                }

                $provider = strtolower(trim((string) ($meta['provider'] ?? '')));
                $isMfs = in_array($provider, ['bkash', 'nagad', 'rocket'], true);
                $dt = $this->parseBdCarbon($gtx->verified_at ?? $gtx->created_at ?? null);

                $rawEvents[] = $this->makeEvent([
                    'id'              => 'gw_' . $gtx->id,
                    'source_type'     => 'gateway',
                    'source_id'       => (int) $gtx->id,
                    'category'        => $isMfs ? $provider : 'payment',
                    'extra_categories'=> ['payment'],
                    'icon_type'       => 'deposit',
                    'title'           => ($isMfs ? strtoupper($provider) . ' • ' : '') . 'Auto Add Money (Gateway)',
                    'subtitle'        => 'Credit to ' . strtoupper($wallet) . ' Wallet',
                    'dt'              => $dt,
                    'trx_id'          => trim((string) ($gtx->trx_id ?: ($gtx->invoice_id ?: ('GW-' . $gtx->id)))),
                    'account_number'  => '',
                    'note_text'       => 'Online Gateway Deposit',
                    'admin_note'      => '',
                    'status_key'      => $pres['key'],
                    'status_text'     => $pres['label'],
                    'status_color'    => $pres['color'],
                    'status_bg'       => $pres['bg'],
                    'status_border'   => $pres['border'],
                    'is_credit'       => true,
                    'amount'          => $creditAmt,
                    'charge'          => 0.0,
                    'wallet'          => $wallet,
                    'delta'           => $isSettled ? $creditAmt : 0.0,
                    'affects_balance' => $isSettled,
                    'sort_ts'         => $dt ? $dt->timestamp : 0,
                    'sort_tie'        => 300000 + (int) $gtx->id,
                ]);
            }
        }

        // 3. Mobile Banking Requests (bKash, Nagad, Rocket) — real table: mobile_banking_requests
        if ($this->hasTableCached('mobile_banking_requests') && $this->hasColumnCached('mobile_banking_requests', 'user_id')) {
            $mfsRows = DB::table('mobile_banking_requests')
                ->where('user_id', $uid)
                ->orderByDesc('id')
                ->limit(self::PER_TABLE_LIMIT)
                ->get();

            foreach ($mfsRows as $row) {
                $service = strtolower(trim((string) ($row->service ?? 'bkash')));
                $cat = in_array($service, ['bkash', 'nagad', 'rocket'], true) ? $service : 'bkash';
                $serviceLabel = match ($cat) {
                    'nagad'  => 'Nagad',
                    'rocket' => 'Rocket',
                    default  => 'bKash',
                };
                $typeLabel = ucwords(str_replace(['_', '-'], ' ', (string) ($row->type ?? 'transfer')));

                $amt = round((float) ($row->amount ?? 0), 2);
                $charge = round((float) ($row->charge ?? 0), 2);
                $totalDebit = round((float) ($row->total ?? 0), 2);
                if ($totalDebit <= 0) {
                    $totalDebit = round($amt + $charge, 2);
                }

                $stRaw = strtolower(trim((string) ($row->status ?? 'pending')));
                $isReversed = in_array($stRaw, ['rejected', 'cancelled', 'canceled', 'failed', 'refunded'], true);
                $isSettled = !$isReversed;
                $pres = $this->presentStatus($stRaw, 'mfs');

                $dt = $this->parseBdCarbon($row->processed_at ?? $row->created_at ?? null);

                $rawEvents[] = $this->makeEvent([
                    'id'              => 'mfs_' . $row->id,
                    'source_type'     => 'mfs',
                    'source_id'       => (int) $row->id,
                    'category'        => $cat,
                    'extra_categories'=> ['payment'],
                    'icon_type'       => $cat,
                    'title'           => $serviceLabel . ' • ' . $typeLabel,
                    'subtitle'        => 'Number: ' . ($row->number ?? '—') . ($charge > 0 ? ' (Charge: ৳' . number_format($charge, 2) . ')' : ''),
                    'dt'              => $dt,
                    'trx_id'          => trim((string) ($row->trx_id ?: ('MFS-' . $row->id))),
                    'account_number'  => (string) ($row->number ?? ''),
                    'note_text'       => $serviceLabel . ' ' . $typeLabel,
                    'admin_note'      => trim((string) ($row->admin_note ?? '')),
                    'status_key'      => $pres['key'],
                    'status_text'     => $pres['label'],
                    'status_color'    => $pres['color'],
                    'status_bg'       => $pres['bg'],
                    'status_border'   => $pres['border'],
                    'is_credit'       => false,
                    'amount'          => $totalDebit,
                    'charge'          => $charge,
                    'wallet'          => 'main',
                    'delta'           => $isSettled ? -$totalDebit : 0.0,
                    'affects_balance' => $isSettled,
                    'sort_ts'         => $dt ? $dt->timestamp : 0,
                    'sort_tie'        => 400000 + (int) $row->id,
                ]);
            }
        }

        // 4. Mobile Recharge / Flexiload — real table: modem_recharge_queue
        if ($this->hasTableCached('modem_recharge_queue') && $this->hasColumnCached('modem_recharge_queue', 'user_id')) {
            $queueRows = DB::table('modem_recharge_queue')
                ->where('user_id', $uid)
                ->orderByDesc('id')
                ->limit(self::PER_TABLE_LIMIT)
                ->get();

            foreach ($queueRows as $row) {
                $amt = round((float) ($row->amount ?? 0), 2);
                $op = strtoupper(trim((string) ($row->operator ?: $row->channel_code ?: 'SIM')));
                $simType = ucfirst(strtolower(trim((string) ($row->sim_type ?? 'prepaid'))));
                $stRaw = strtolower(trim((string) ($row->status ?? 'pending')));
                $isReversed = in_array($stRaw, ['failed', 'cancelled', 'canceled', 'rejected', 'refunded'], true);
                $isSettled = !$isReversed;
                $pres = $this->presentStatus($stRaw, 'recharge');

                $trxNorm = $this->normTrx($row->trx_id ?? '');
                if ($trxNorm !== '') {
                    $seenRechargeTrxIds[$trxNorm] = true;
                }
                if (!empty($row->recharge_record_id)) {
                    $seenRechargeRecordIds[(int) $row->recharge_record_id] = true;
                }

                $dt = $this->parseBdCarbon($row->completed_at ?? $row->dispatched_at ?? $row->created_at ?? null);
                $provTrx = trim((string) ($row->provider_trx ?? ''));

                $rawEvents[] = $this->makeEvent([
                    'id'              => 'fl_' . $row->id,
                    'source_type'     => 'flexiload',
                    'source_id'       => (int) $row->id,
                    'category'        => 'flexiload',
                    'extra_categories'=> [],
                    'icon_type'       => 'mobile',
                    'title'           => ($row->phone ?? '—') . ' • Flexiload',
                    'subtitle'        => $op . ' (' . $simType . ') • MAIN' . ($provTrx !== '' ? ' • Ref: ' . $provTrx : ''),
                    'dt'              => $dt,
                    'trx_id'          => trim((string) ($row->trx_id ?: ('FL-' . $row->id))),
                    'account_number'  => (string) ($row->phone ?? ''),
                    'note_text'       => $op . ' ' . $simType . ' Recharge',
                    'admin_note'      => trim((string) ($row->failure_reason ?? '')),
                    'status_key'      => $pres['key'],
                    'status_text'     => $pres['label'],
                    'status_color'    => $pres['color'],
                    'status_bg'       => $pres['bg'],
                    'status_border'   => $pres['border'],
                    'is_credit'       => false,
                    'amount'          => $amt,
                    'charge'          => 0.0,
                    'wallet'          => 'main',
                    'delta'           => $isSettled ? -$amt : 0.0,
                    'affects_balance' => $isSettled,
                    'sort_ts'         => $dt ? $dt->timestamp : 0,
                    'sort_tie'        => 450000 + (int) $row->id,
                ]);
            }
        }

        // Legacy fallback: recharges table (deduplicated against modem_recharge_queue)
        if ($this->hasTableCached('recharges') && $this->hasColumnCached('recharges', 'user_id')) {
            $recRows = DB::table('recharges')
                ->where('user_id', $uid)
                ->orderByDesc('id')
                ->limit(self::PER_TABLE_LIMIT)
                ->get();

            foreach ($recRows as $row) {
                $trxNorm = $this->normTrx($row->trx_id ?? '');
                if (isset($seenRechargeRecordIds[(int) $row->id])
                    || ($trxNorm !== '' && isset($seenRechargeTrxIds[$trxNorm]))) {
                    continue;
                }

                $amt = round((float) ($row->total_amount ?? $row->amount ?? 0), 2);
                $stRaw = strtolower(trim((string) ($row->status ?? 'pending')));
                $isSettled = !in_array($stRaw, ['failed', 'cancelled', 'canceled', 'rejected', 'refunded'], true);
                $pres = $this->presentStatus($stRaw, 'recharge');
                $dt = $this->parseBdCarbon($row->created_at ?? null);
                $op = strtoupper(trim((string) ($row->operator ?? 'SIM')));

                $rawEvents[] = $this->makeEvent([
                    'id'              => 'rc_' . $row->id,
                    'source_type'     => 'flexiload',
                    'source_id'       => (int) $row->id,
                    'category'        => 'flexiload',
                    'extra_categories'=> [],
                    'icon_type'       => 'mobile',
                    'title'           => ($row->phone ?? $row->number ?? '—') . ' • Flexiload',
                    'subtitle'        => $op . ' • MAIN',
                    'dt'              => $dt,
                    'trx_id'          => trim((string) ($row->trx_id ?: ('RC-' . $row->id))),
                    'account_number'  => (string) ($row->phone ?? $row->number ?? ''),
                    'note_text'       => $op . ' Recharge',
                    'admin_note'      => trim((string) ($row->admin_note ?? $row->failure_reason ?? '')),
                    'status_key'      => $pres['key'],
                    'status_text'     => $pres['label'],
                    'status_color'    => $pres['color'],
                    'status_bg'       => $pres['bg'],
                    'status_border'   => $pres['border'],
                    'is_credit'       => false,
                    'amount'          => $amt,
                    'charge'          => 0.0,
                    'wallet'          => 'main',
                    'delta'           => $isSettled ? -$amt : 0.0,
                    'affects_balance' => $isSettled,
                    'sort_ts'         => $dt ? $dt->timestamp : 0,
                    'sort_tie'        => 460000 + (int) $row->id,
                ]);
            }
        }

        // 5. Drive Offer & Regular Offer — real table: offer_orders
        if ($this->hasTableCached('offer_orders') && $this->hasColumnCached('offer_orders', 'user_id')) {
            $offers = DB::table('offer_orders')
                ->where('user_id', $uid)
                ->orderByDesc('id')
                ->limit(self::PER_TABLE_LIMIT)
                ->get();

            foreach ($offers as $row) {
                $offerType = strtolower(trim((string) ($row->offer_type ?? 'drive')));
                $isRegular = $offerType === 'regular';
                $cat = $isRegular ? 'regular_pack' : 'drive_pack';
                $typeLabel = $isRegular ? 'Regular Pack' : 'Drive Pack';

                $wallet = strtolower(trim((string) ($row->wallet_type ?? ($isRegular ? 'main' : 'drive'))));
                if (!in_array($wallet, ['main', 'drive'], true)) {
                    $wallet = $isRegular ? 'main' : 'drive';
                }

                $amt = round((float) ($row->amount ?? 0), 2);
                $commission = round((float) ($row->commission ?? 0), 2);
                $stRaw = strtolower(trim((string) ($row->status ?? 'pending')));
                $isReversed = in_array($stRaw, ['failed', 'cancelled', 'canceled', 'rejected', 'refunded'], true);
                $isSettled = !$isReversed;
                $pres = $this->presentStatus($stRaw, 'offer');

                $noteParts = array_filter([
                    trim((string) ($row->admin_note ?? '')),
                    trim((string) ($row->admin_reason ?? '')),
                    trim((string) ($row->failure_reason ?? '')),
                ]);

                $dt = $this->parseBdCarbon($row->created_at ?? null);
                $op = trim((string) ($row->operator_name ?? ''));
                $pkg = trim((string) ($row->package_name ?? $typeLabel));
                $displayTrx = trim((string) ($row->order_number ?: ($row->reference_id ?: ('OFF-' . $row->id))));

                $rawEvents[] = $this->makeEvent([
                    'id'              => 'offer_' . $row->id,
                    'source_type'     => $cat,
                    'source_id'       => (int) $row->id,
                    'category'        => $cat,
                    'extra_categories'=> ['package'],
                    'icon_type'       => 'package',
                    'title'           => ($row->phone ?? '—') . ' • ' . $typeLabel,
                    'subtitle'        => trim(($op !== '' ? $op . ' • ' : '') . $pkg) . ' (' . strtoupper($wallet) . ')' . ($commission > 0 ? ' • Comm: ৳' . number_format($commission, 2) : ''),
                    'dt'              => $dt,
                    'trx_id'          => $displayTrx,
                    'account_number'  => (string) ($row->phone ?? ''),
                    'note_text'       => $pkg,
                    'admin_note'      => implode(' • ', array_unique($noteParts)),
                    'status_key'      => $pres['key'],
                    'status_text'     => $pres['label'],
                    'status_color'    => $pres['color'],
                    'status_bg'       => $pres['bg'],
                    'status_border'   => $pres['border'],
                    'is_credit'       => false,
                    'amount'          => $amt,
                    'charge'          => 0.0,
                    'wallet'          => $wallet,
                    'delta'           => $isSettled ? -$amt : 0.0,
                    'affects_balance' => $isSettled,
                    'sort_ts'         => $dt ? $dt->timestamp : 0,
                    'sort_tie'        => 520000 + (int) $row->id,
                ]);
            }
        }

        // 6. Pay Bill — real table: bill_payments
        if ($this->hasTableCached('bill_payments') && $this->hasColumnCached('bill_payments', 'user_id')) {
            $bills = DB::table('bill_payments')
                ->where('user_id', $uid)
                ->orderByDesc('id')
                ->limit(self::PER_TABLE_LIMIT)
                ->get();

            foreach ($bills as $row) {
                $amt = round((float) ($row->amount ?? 0), 2);
                $charge = round((float) ($row->service_charge ?? 0), 2);
                $total = round((float) ($row->total_amount ?? 0), 2);
                if ($total <= 0) {
                    $total = round($amt + $charge, 2);
                }

                $stRaw = strtolower(trim((string) ($row->status ?? 'pending')));
                $isReversed = in_array($stRaw, ['failed', 'cancelled', 'canceled', 'rejected', 'refunded'], true)
                    || !empty($row->refunded_at);
                $isSettled = !$isReversed;
                $pres = $this->presentStatus($stRaw, 'pay_bill');

                $prov = trim((string) ($row->provider_name ?? 'Pay Bill'));
                $acc = trim((string) ($row->account_number ?? '—'));
                $month = trim((string) ($row->bill_month ?? ''));
                $token = trim((string) ($row->prepaid_token ?? ''));
                $noteParts = array_filter([
                    $token !== '' ? ('Token: ' . $token) : '',
                    trim((string) ($row->admin_note ?? '')),
                ]);

                $dt = $this->parseBdCarbon($row->processed_at ?? $row->created_at ?? null);

                $rawEvents[] = $this->makeEvent([
                    'id'              => 'bill_' . $row->id,
                    'source_type'     => 'pay_bill',
                    'source_id'       => (int) $row->id,
                    'category'        => 'pay_bill',
                    'extra_categories'=> [],
                    'icon_type'       => 'bill',
                    'title'           => $prov . ' • Pay Bill',
                    'subtitle'        => 'A/C: ' . $acc . ($month !== '' ? ' • ' . $month : '') . ($charge > 0 ? ' (Fee: ৳' . number_format($charge, 2) . ')' : ''),
                    'dt'              => $dt,
                    'trx_id'          => trim((string) ($row->trx_id ?: ($row->provider_trx_id ?: ('BILL-' . $row->id)))),
                    'account_number'  => $acc,
                    'note_text'       => trim((string) ($row->user_note ?? $prov)),
                    'admin_note'      => implode(' • ', $noteParts),
                    'status_key'      => $pres['key'],
                    'status_text'     => $pres['label'],
                    'status_color'    => $pres['color'],
                    'status_bg'       => $pres['bg'],
                    'status_border'   => $pres['border'],
                    'is_credit'       => false,
                    'amount'          => $total,
                    'charge'          => $charge,
                    'wallet'          => 'main',
                    'delta'           => $isSettled ? -$total : 0.0,
                    'affects_balance' => $isSettled,
                    'sort_ts'         => $dt ? $dt->timestamp : 0,
                    'sort_tie'        => 600000 + (int) $row->id,
                ]);
            }
        }

        // 7. Send Money / Received Money — table: balance_transfers (if present)
        if ($this->hasTableCached('balance_transfers')) {
            $transfers = DB::table('balance_transfers')
                ->where(function ($q) use ($uid): void {
                    $q->where('sender_id', $uid)
                        ->orWhere('receiver_id', $uid);
                })
                ->orderByDesc('id')
                ->limit(self::PER_TABLE_LIMIT)
                ->get();

            $otherIds = $transfers
                ->map(static fn ($r) => (int) $r->sender_id === $uid ? (int) $r->receiver_id : (int) $r->sender_id)
                ->filter()
                ->unique()
                ->values();

            $otherUsers = $otherIds->isNotEmpty()
                ? User::whereIn('id', $otherIds)->get(['id', 'name', 'username', 'phone'])->keyBy('id')
                : collect();

            foreach ($transfers as $tr) {
                $isSender = (int) $tr->sender_id === $uid;
                $otherId = $isSender ? (int) $tr->receiver_id : (int) $tr->sender_id;
                $otherUser = $otherUsers->get($otherId);
                $partyTitle = $otherUser?->username
                    ?: ($otherUser?->phone ?: ($otherUser?->name ?: ('User #' . $otherId)));

                $amt = round((float) ($tr->amount ?? 0), 2);
                $charge = round((float) ($tr->charge ?? $tr->service_charge ?? $tr->fee ?? 0), 2);
                $totalDebit = round($amt + $charge, 2);

                $fromWallet = strtolower((string) ($tr->source ?? 'main'));
                $fromWallet = in_array($fromWallet, ['main', 'drive'], true) ? $fromWallet : 'main';
                $toWallet = strtolower((string) ($tr->to_wallet ?? $tr->target_wallet ?? $fromWallet));
                $toWallet = in_array($toWallet, ['main', 'drive'], true) ? $toWallet : 'main';

                $affectedWallet = $isSender ? $fromWallet : $toWallet;
                $stRaw = strtolower(trim((string) ($tr->status ?? 'completed')));
                $isSettled = in_array($stRaw, ['completed', 'approved', 'success', 'paid', 'sent', 'received'], true);
                $pres = $this->presentStatus($isSettled ? ($isSender ? 'sent' : 'received') : $stRaw, 'transfer');

                $dt = $this->parseBdCarbon($tr->created_at ?? null);

                $rawEvents[] = $this->makeEvent([
                    'id'              => 'tr_' . $tr->id,
                    'source_type'     => 'transfer',
                    'source_id'       => (int) $tr->id,
                    'category'        => 'send_money',
                    'extra_categories'=> ['payment'],
                    'icon_type'       => 'transfer',
                    'title'           => $partyTitle . ' • ' . ($isSender ? 'Send Money' : 'Received Money'),
                    'subtitle'        => $isSender
                        ? ('From ' . strtoupper($fromWallet) . ' → To ' . strtoupper($toWallet) . ($charge > 0 ? ' (Charge: ৳' . number_format($charge, 2) . ')' : ''))
                        : ('Received in ' . strtoupper($toWallet) . ' Wallet'),
                    'dt'              => $dt,
                    'trx_id'          => trim((string) ($tr->trx_id ?? $tr->reference ?? ('TRF-' . $tr->id))),
                    'account_number'  => (string) ($otherUser?->phone ?? ''),
                    'note_text'       => trim((string) ($tr->note ?? ($isSender ? 'Balance Transfer' : 'Incoming Transfer'))),
                    'admin_note'      => trim((string) ($tr->admin_note ?? $tr->reject_reason ?? $tr->cancel_reason ?? '')),
                    'status_key'      => $pres['key'],
                    'status_text'     => $pres['label'],
                    'status_color'    => $pres['color'],
                    'status_bg'       => $pres['bg'],
                    'status_border'   => $pres['border'],
                    'is_credit'       => !$isSender,
                    'amount'          => $isSender ? $totalDebit : $amt,
                    'charge'          => $isSender ? $charge : 0.0,
                    'wallet'          => $affectedWallet,
                    'delta'           => $isSettled ? ($isSender ? -$totalDebit : $amt) : 0.0,
                    'affects_balance' => $isSettled,
                    'sort_ts'         => $dt ? $dt->timestamp : 0,
                    'sort_tie'        => 100000 + (int) $tr->id,
                ]);
            }
        }

        // 8. Referral Bonuses — privacy-safe (zero referred-user PII exposed)
        if ($this->hasTableCached('referral_bonuses') && $this->hasColumnCached('referral_bonuses', 'referrer_id')) {
            $bonuses = DB::table('referral_bonuses')
                ->where('referrer_id', $uid)
                ->orderByDesc('id')
                ->limit(self::PER_TABLE_LIMIT)
                ->get();

            foreach ($bonuses as $b) {
                $amt = round((float) ($b->bonus_amount ?? 0), 2);
                $stRaw = strtolower(trim((string) ($b->status ?? 'credited')));
                $isSettled = in_array($stRaw, ['credited', 'completed', 'approved', 'success'], true);
                $pres = $this->presentStatus($stRaw, 'referral');
                $evType = ucwords(str_replace(['_', '-'], ' ', (string) ($b->event_type ?? 'bonus')));
                $dt = $this->parseBdCarbon($b->created_at ?? null);

                $rawEvents[] = $this->makeEvent([
                    'id'              => 'ref_' . $b->id,
                    'source_type'     => 'referral',
                    'source_id'       => (int) $b->id,
                    'category'        => 'referral',
                    'extra_categories'=> [],
                    'icon_type'       => 'gift',
                    'title'           => 'Referral Bonus • ' . $evType,
                    'subtitle'        => 'Credited to MAIN Wallet',
                    'dt'              => $dt,
                    'trx_id'          => trim((string) ($b->trx_id ?: ('REF-' . $b->id))),
                    'account_number'  => '',
                    'note_text'       => 'Automatic Referral Bonus',
                    'admin_note'      => '',
                    'status_key'      => $pres['key'],
                    'status_text'     => $pres['label'],
                    'status_color'    => $pres['color'],
                    'status_bg'       => $pres['bg'],
                    'status_border'   => $pres['border'],
                    'is_credit'       => true,
                    'amount'          => $amt,
                    'charge'          => 0.0,
                    'wallet'          => 'main',
                    'delta'           => $isSettled ? $amt : 0.0,
                    'affects_balance' => $isSettled,
                    'sort_ts'         => $dt ? $dt->timestamp : 0,
                    'sort_tie'        => 700000 + (int) $b->id,
                ]);
            }
        }

        // Sort newest-first and reconstruct exact step-by-step wallet balances from live user balances
        usort($rawEvents, static function (array $a, array $b): int {
            if ($a['sort_ts'] === $b['sort_ts']) {
                return $b['sort_tie'] <=> $a['sort_tie'];
            }
            return $b['sort_ts'] <=> $a['sort_ts'];
        });

        $runningBalances = [
            'main'  => round((float) ($user->balance ?? 0), 2),
            'drive' => round((float) ($user->drive_balance ?? 0), 2),
        ];

        $computed = [];
        foreach ($rawEvents as $ev) {
            $w = $ev['wallet'];
            if ($ev['affects_balance']) {
                $after = $runningBalances[$w];
                $before = round($after - $ev['delta'], 2);
                $runningBalances[$w] = $before;

                $opSign = $ev['is_credit'] ? '+' : '−';
                $ev['before_balance'] = $before;
                $ev['after_balance']  = $after;
                $ev['math_prefix']    = '৳' . number_format($before, 2) . ' ' . $opSign . ' ৳' . number_format($ev['amount'], 2) . ' = ';
                $ev['math_after']     = '৳' . number_format($after, 2);
                $ev['math_unchanged'] = false;
            } else {
                $currentW = $runningBalances[$w];
                $ev['before_balance'] = $currentW;
                $ev['after_balance']  = $currentW;
                $ev['math_prefix']    = strtoupper($w) . ' unchanged: ';
                $ev['math_after']     = '৳' . number_format($currentW, 2);
                $ev['math_unchanged'] = true;
            }

            $computed[] = $ev;
        }

        return collect($computed);
    }

    /**
     * @param array<string, mixed> $p
     * @return array<string, mixed>
     */
    private function makeEvent(array $p): array
    {
        /** @var ?Carbon $dt */
        $dt = $p['dt'] ?? null;
        $srcType = (string) ($p['source_type'] ?? 'other');
        $srcId = (int) ($p['source_id'] ?? 0);

        $receiptUrl = Route::has('user.history.receipt') && $srcId > 0
            ? route('user.history.receipt', ['type' => $srcType, 'id' => $srcId])
            : '';

        return [
            'id'               => (string) $p['id'],
            'source_type'      => $srcType,
            'source_id'        => $srcId,
            'category'         => (string) $p['category'],
            'extra_categories' => array_values((array) ($p['extra_categories'] ?? [])),
            'icon_type'        => (string) $p['icon_type'],
            'title'            => (string) $p['title'],
            'subtitle'         => (string) $p['subtitle'],
            'date_text'        => $dt ? $dt->format('d M Y, h:i A') : '',
            'year'             => $dt ? (int) $dt->year : (int) $this->nowBd()->year,
            'month'            => $dt ? (int) $dt->month : (int) $this->nowBd()->month,
            'trx_id'           => (string) $p['trx_id'],
            'account_number'   => (string) ($p['account_number'] ?? ''),
            'note_text'        => (string) ($p['note_text'] ?? ''),
            'admin_note'       => (string) ($p['admin_note'] ?? ''),
            'status_key'       => (string) $p['status_key'],
            'status_text'      => (string) $p['status_text'],
            'status_color'     => (string) $p['status_color'],
            'status_bg'        => (string) $p['status_bg'],
            'status_border'    => (string) $p['status_border'],
            'is_credit'        => (bool) $p['is_credit'],
            'amount'           => round((float) $p['amount'], 2),
            'charge'           => round((float) ($p['charge'] ?? 0), 2),
            'wallet'           => (string) $p['wallet'],
            'delta'            => round((float) $p['delta'], 2),
            'affects_balance'  => (bool) $p['affects_balance'],
            'receipt_url'      => $receiptUrl,
            'sort_ts'          => (int) $p['sort_ts'],
            'sort_tie'         => (int) $p['sort_tie'],
        ];
    }

    /**
     * @param Collection<int, array<string, mixed>> $items
     * @return Collection<int, array<string, mixed>>
     */
    private function applyFilters(
        Collection $items,
        string $category,
        string $statusFilter,
        string $walletFilter,
        string $search,
        ?int $year,
        ?int $month
    ): Collection {
        $result = $items;

        if ($category !== '' && $category !== 'all') {
            $result = $result->filter(static function (array $entry) use ($category): bool {
                return $entry['category'] === $category
                    || in_array($category, $entry['extra_categories'] ?? [], true);
            });
        }

        if ($statusFilter !== 'all') {
            $result = $result->filter(static fn (array $entry): bool => $entry['status_key'] === $statusFilter);
        }

        if ($walletFilter !== 'all') {
            $result = $result->filter(static fn (array $entry): bool => $entry['wallet'] === $walletFilter);
        }

        if ($year !== null) {
            $result = $result->filter(static fn (array $entry): bool => (int) $entry['year'] === $year);
        }

        if ($month !== null) {
            $result = $result->filter(static fn (array $entry): bool => (int) $entry['month'] === $month);
        }

        if ($search !== '') {
            $needle = mb_strtolower($search);
            $result = $result->filter(static function (array $entry) use ($needle): bool {
                return str_contains(mb_strtolower($entry['title']), $needle)
                    || str_contains(mb_strtolower($entry['subtitle']), $needle)
                    || str_contains(mb_strtolower($entry['trx_id']), $needle)
                    || str_contains(mb_strtolower($entry['account_number']), $needle)
                    || str_contains(mb_strtolower($entry['note_text']), $needle)
                    || str_contains(mb_strtolower($entry['admin_note']), $needle)
                    || str_contains(mb_strtolower($entry['status_text']), $needle)
                    || str_contains(mb_strtolower($entry['date_text']), $needle)
                    || str_contains(mb_strtolower($entry['wallet']), $needle)
                    || str_contains(mb_strtolower((string) $entry['amount']), $needle);
            });
        }

        return $result->values();
    }

    /**
     * @param Collection<int, array<string, mixed>> $items
     * @return Collection<int, int>
     */
    private function extractAvailableYears(Collection $items): Collection
    {
        $nowYear = (int) $this->nowBd()->year;
        $years = $items->pluck('year')
            ->map(static fn ($y) => (int) $y)
            ->filter(static fn (int $y) => $y >= 2020 && $y <= 2100)
            ->push($nowYear)
            ->unique()
            ->sortDesc()
            ->values();

        return $years;
    }

    /**
     * @param Collection<int, array<string, mixed>> $items
     * @return array<string, int|float>
     */
    private function buildSummary(Collection $items): array
    {
        return [
            'total_count'     => $items->count(),
            'completed_count' => $items->where('status_key', 'completed')->count(),
            'pending_count'   => $items->where('status_key', 'pending')->count(),
            'failed_count'    => $items->whereIn('status_key', ['failed', 'refunded'])->count(),
            'total_credit'    => round((float) $items->where('is_credit', true)->where('affects_balance', true)->sum('amount'), 2),
            'total_debit'     => round((float) $items->where('is_credit', false)->where('affects_balance', true)->sum('amount'), 2),
        ];
    }
}