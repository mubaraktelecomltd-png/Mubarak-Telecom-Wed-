@php
    use Illuminate\Support\Facades\Route;
    use Illuminate\Support\Facades\DB;
    use Illuminate\Support\Facades\Schema;
    use App\Http\Controllers\Admin\AdminLiveStatsController;

    $adminUser = auth('admin')->user() ?? auth()->user();
    $adminName = $adminUser?->name ?? $adminUser?->username ?? 'Administrator';
    $adminRoleRaw = $adminUser?->role ?? 'Admin';
    $adminRoleLabel = ucwords(str_replace(['_', '-'], ' ', (string) $adminRoleRaw));
    $adminInitial = mb_strtoupper(mb_substr((string) $adminName, 0, 1) ?: 'A');

    /*
    |--------------------------------------------------------------------------
    | LIVE PENDING COUNTS (SSR SAFE — NEVER STUCK AT 0 ON RELOAD)
    |--------------------------------------------------------------------------
    */
    $liveCounts = is_array($adminPendingCounts ?? null) ? $adminPendingCounts : [];
    $sharedSum = !empty($liveCounts) ? array_sum(array_map('intval', $liveCounts)) : 0;

    if ((empty($liveCounts) || $sharedSum === 0) && class_exists(AdminLiveStatsController::class)) {
        try {
            $summaryFallback = AdminLiveStatsController::buildSummary();
            $fetchedCounts = is_array($summaryFallback['counts'] ?? null) ? $summaryFallback['counts'] : [];
            if (!empty($fetchedCounts)) {
                $liveCounts = $fetchedCounts;
            }
        } catch (\Throwable) {
            // Keep existing array safely if summary controller cannot run.
        }
    }

    $cnt = static function (string $key, int $fallback = 0) use ($liveCounts): int {
        return array_key_exists($key, $liveCounts) ? max(0, (int) $liveCounts[$key]) : max(0, $fallback);
    };

    $cntDrive        = $cnt('drive', (int) ($pendingDriveOfferCount ?? 0));
    $cntRecharge     = $cnt('recharge', $cnt('flexiload', (int) ($pendingRechargeCount ?? 0)));
    $cntRegular      = $cnt('regular');
    $cntInternet     = $cnt('internet');
    $cntVoice        = $cnt('voice');
    $cntSms          = $cnt('sms');
    $cntBill         = $cnt('bill', $cnt('paybill', 0));
    $cntMfs          = $cnt('mfs', $cnt('mobile_banking', 0));
    $cntAddMoney     = $cnt('add_money', $cnt('addmoney', (int) ($pendingAddMoneyCount ?? 0)));
    $cntRegistration = $cnt('registration', $cnt('registrations', 0));

    $computedSum = $cntDrive + $cntRecharge + $cntRegular + $cntInternet + $cntVoice
        + $cntSms + $cntBill + $cntMfs + $cntAddMoney + $cntRegistration;

    $cntAll = max(
        $cnt('all', $cnt('total', (int) ($adminPendingTotal ?? ($pendingRequestsCount ?? 0)))),
        $computedSum
    );

    /*
    |--------------------------------------------------------------------------
    | SITE NAME & LOGO RESOLUTION (DB + Branding + Config + public/ Fallback)
    |--------------------------------------------------------------------------
    */
    $resolvedSiteName = $siteName ?? ($globalBranding['name'] ?? ($globalBranding['site_name'] ?? null));
    $resolvedRawLogo = $siteLogoUrl ?? ($globalBranding['logo_url'] ?? ($globalBranding['site_logo'] ?? ($siteLogo ?? null)));

    $resolvedSiteName = $resolvedSiteName ?: ($appName ?? config('app.name'));
    $resolvedRawLogo = $resolvedRawLogo ?: ($logoUrl ?? ($logo ?? null));

    if (empty($resolvedSiteName) || empty($resolvedRawLogo)) {
        try {
            if (Schema::hasTable('site_settings')) {
                $cols = Schema::getColumnListing('site_settings');
                if (in_array('setting_key', $cols, true) && in_array('setting_value', $cols, true)) {
                    $settingsMap = DB::table('site_settings')
                        ->whereIn('setting_key', ['site_name', 'app_name', 'brand_name', 'company_name', 'site_logo', 'logo', 'logo_path', 'brand_logo', 'logo_url'])
                        ->pluck('setting_value', 'setting_key');

                    if (empty($resolvedSiteName)) {
                        $resolvedSiteName = $settingsMap['site_name']
                            ?? $settingsMap['brand_name']
                            ?? $settingsMap['company_name']
                            ?? $settingsMap['app_name']
                            ?? null;
                    }
                    if (empty($resolvedRawLogo)) {
                        $resolvedRawLogo = $settingsMap['site_logo']
                            ?? $settingsMap['logo_path']
                            ?? $settingsMap['brand_logo']
                            ?? $settingsMap['logo_url']
                            ?? $settingsMap['logo']
                            ?? null;
                    }
                } else {
                    $firstSetting = DB::table('site_settings')->first();
                    if ($firstSetting) {
                        if (empty($resolvedSiteName)) {
                            $resolvedSiteName = $firstSetting->site_name
                                ?? $firstSetting->brand_name
                                ?? $firstSetting->company_name
                                ?? $firstSetting->name
                                ?? null;
                        }
                        if (empty($resolvedRawLogo)) {
                            $resolvedRawLogo = $firstSetting->site_logo
                                ?? $firstSetting->logo_path
                                ?? $firstSetting->logo_url
                                ?? $firstSetting->logo
                                ?? null;
                        }
                    }
                }
            }
        } catch (\Throwable) {
            // ignore DB fallback errors inside view
        }
    }

    $siteTitle = trim((string) ($resolvedSiteName ?: (config('app.name') ?: 'Telecom Server Pro')));

    $sidebarLogoSrc = null;
    if (!empty($resolvedRawLogo)) {
        $rawLogoStr = trim((string) $resolvedRawLogo);
        if (preg_match('#^https?://#i', $rawLogoStr)) {
            $parsedPath = parse_url($rawLogoStr, PHP_URL_PATH);
            if (is_string($parsedPath) && $parsedPath !== '') {
                $relFromUrl = ltrim(preg_replace('#^(public/|storage/)#', '', ltrim($parsedPath, '/')), '/');
                $localCandidate = public_path($relFromUrl);
                $sidebarLogoSrc = is_file($localCandidate)
                    ? (url($relFromUrl) . '?v=' . @filemtime($localCandidate))
                    : $rawLogoStr;
            } else {
                $sidebarLogoSrc = $rawLogoStr;
            }
        } else {
            $cleanLogo = ltrim(preg_replace('#^(public/|storage/)#', '', $rawLogoStr), '/');
            $fullLogo = public_path($cleanLogo);
            $storageLogo = public_path('storage/' . $cleanLogo);
            $brandingLogo = public_path('branding/' . basename($cleanLogo));
            $imagesLogo = public_path('images/' . basename($cleanLogo));

            if (is_file($fullLogo)) {
                $sidebarLogoSrc = url($cleanLogo) . '?v=' . @filemtime($fullLogo);
            } elseif (is_file($storageLogo)) {
                $sidebarLogoSrc = url('storage/' . $cleanLogo) . '?v=' . @filemtime($storageLogo);
            } elseif (is_file($brandingLogo)) {
                $sidebarLogoSrc = url('branding/' . basename($cleanLogo)) . '?v=' . @filemtime($brandingLogo);
            } elseif (is_file($imagesLogo)) {
                $sidebarLogoSrc = url('images/' . basename($cleanLogo)) . '?v=' . @filemtime($imagesLogo);
            } else {
                $sidebarLogoSrc = url($cleanLogo);
            }
        }
    }

    if (empty($sidebarLogoSrc)) {
        foreach (['images/logo.png', 'images/logo.jpg', 'images/logo.webp', 'branding/logo.png', 'logo.png'] as $defaultRel) {
            $defaultFull = public_path($defaultRel);
            if (is_file($defaultFull)) {
                $sidebarLogoSrc = url($defaultRel) . '?v=' . @filemtime($defaultFull);
                break;
            }
        }
    }

    $quickAllUrl   = Route::has('admin.pending.all')       ? route('admin.pending.all')       : url('/admin/pending-requests');
    $quickDriveUrl = Route::has('admin.pending.drive')     ? route('admin.pending.drive')     : url('/admin/pending-requests/drive-offer');
    $quickFlexiUrl = Route::has('admin.pending.flexiload') ? route('admin.pending.flexiload') : url('/admin/pending-requests/flexiload');

    /*
    |--------------------------------------------------------------------------
    | CENTRAL MENU CONFIGURATION (WITH LIVE PENDING BADGE KEYS)
    |--------------------------------------------------------------------------
    */
    $menuGroups = [
        [
            'caption' => 'MAIN NAVIGATION',
            'items' => [
                [
                    'label' => 'Dashboard',
                    'icon'  => '▦',
                    'theme' => 'emerald',
                    'route' => 'admin.dashboard',
                    'url'   => '/admin/dashboard',
                ],
                [
                    'label'     => 'Pending Request',
                    'icon'      => '◷',
                    'theme'     => 'amber',
                    'badge'     => $cntAll,
                    'badgeKey'  => 'all',
                    'badgeType' => 'danger',
                    'children'  => [
                        ['label' => 'All Pending',     'route' => 'admin.pending.all',           'url' => '/admin/pending-requests',                'badge' => $cntAll,          'badgeKey' => 'all'],
                        ['label' => 'Drive Offer',     'route' => 'admin.pending.drive',         'url' => '/admin/pending-requests/drive-offer',    'badge' => $cntDrive,        'badgeKey' => 'drive'],
                        ['label' => 'Flexiload',       'route' => 'admin.pending.flexiload',     'url' => '/admin/pending-requests/flexiload',      'badge' => $cntRecharge,     'badgeKey' => 'recharge'],
                        ['label' => 'Regular Pack',    'route' => 'admin.pending.regular',       'url' => '/admin/pending-requests/regular-pack',   'badge' => $cntRegular,      'badgeKey' => 'regular'],
                        ['label' => 'Internet Pack',   'route' => 'admin.pending.internet',      'url' => '/admin/pending-requests/internet-pack',  'badge' => $cntInternet,     'badgeKey' => 'internet'],
                        ['label' => 'Voice Pack',      'route' => 'admin.pending.voice',         'url' => '/admin/pending-requests/voice-pack',     'badge' => $cntVoice,        'badgeKey' => 'voice'],
                        ['label' => 'SMS Pack',        'route' => 'admin.pending.sms',           'url' => '/admin/pending-requests/sms-pack',       'badge' => $cntSms,          'badgeKey' => 'sms'],
                        ['label' => 'Bill Payment',    'route' => 'admin.pending.paybill',       'url' => '/admin/pending-requests/pay-bill',       'badge' => $cntBill,         'badgeKey' => 'bill'],
                        ['label' => 'Mobile Banking',  'route' => 'admin.pending.mfs',           'url' => '/admin/pending-requests/mobile-banking', 'badge' => $cntMfs,          'badgeKey' => 'mfs'],
                        ['label' => 'Add Money',       'route' => 'admin.pending.add-money',     'url' => '/admin/pending-requests/add-money',      'badge' => $cntAddMoney,     'badgeKey' => 'add_money'],
                        ['label' => 'Registration',    'route' => 'admin.pending.registrations', 'url' => '/admin/pending-requests/registrations',  'badge' => $cntRegistration, 'badgeKey' => 'registration'],
                    ],
                ],
                [
                    'label'    => 'Recharge History',
                    'icon'     => '↺',
                    'theme'    => 'sky',
                    'children' => [
                        ['label' => 'All Recharge History',  'route' => 'admin.history.all',        'url' => '/admin/recharge-history'],
                        ['label' => 'Flexiload History',     'route' => 'admin.history.flexiload',  'url' => '/admin/recharge-history/flexiload'],
                        ['label' => 'Drive Offer History',   'route' => 'admin.history.drive',      'url' => '/admin/recharge-history/drive-offer'],
                        ['label' => 'Internet Pack History', 'route' => 'admin.history.internet',   'url' => '/admin/recharge-history/internet-pack'],
                        ['label' => 'Voice Pack History',    'route' => 'admin.history.voice',      'url' => '/admin/recharge-history/voice-pack'],
                        ['label' => 'SMS Pack History',      'route' => 'admin.history.sms',        'url' => '/admin/recharge-history/sms-pack'],
                        ['label' => 'Successful History',    'route' => 'admin.history.successful', 'url' => '/admin/recharge-history/successful'],
                        ['label' => 'Pending History',       'route' => 'admin.history.pending',    'url' => '/admin/recharge-history/pending'],
                        ['label' => 'Cancelled History',     'route' => 'admin.history.cancelled',  'url' => '/admin/recharge-history/cancelled'],
                    ],
                ],
                [
                    'label'    => 'Telecom Management',
                    'icon'     => '◇',
                    'theme'    => 'violet',
                    'children' => [
                        ['label' => 'Mobile Operators',      'routes' => ['admin.operators.index', 'operators.index'],    'url' => '/admin/operators',         'match' => 'admin/operators*'],
                        ['label' => 'Drive Offers',          'routes' => ['admin.drive.index', 'admin.offers.drive'],     'url' => '/admin/drive',             'match' => 'admin/drive*'],
                        ['label' => 'Regular Offers',        'routes' => ['admin.regular.index', 'admin.offers.regular'], 'url' => '/admin/regular',           'match' => 'admin/regular*'],
                        ['label' => 'Internet Packages',     'routes' => ['admin.internet.index', 'internet.index'],      'url' => '/admin/internet-packages', 'match' => 'admin/internet-packages*'],
                        ['label' => 'Minute & Bundle Packs', 'routes' => ['admin.voice.index', 'voice.index'],            'url' => '/admin/voice-packages',    'match' => 'admin/voice-packages*'],
                        ['label' => 'SMS Packages',          'routes' => ['admin.sms.index', 'sms.index'],                'url' => '/admin/sms-packages',      'match' => 'admin/sms-packages*'],
                        ['label' => 'Offer Categories',      'routes' => ['admin.categories.index', 'categories.index'],  'url' => '/admin/offer-categories',  'match' => 'admin/offer-categories*'],
                    ],
                ],
                [
                    'label'    => 'Banking & Billpay',
                    'icon'     => '▤',
                    'theme'    => 'teal',
                    'children' => [
                        ['label' => 'Auto Add Money',        'route' => 'admin.auto-add-money.index', 'url' => '/admin/auto-add-money'],
                        ['label' => 'Payment Gateways',      'route' => 'admin.gateway.all',          'url' => '/admin/payment-gateway/all'],
                        ['label' => 'Bill Payment Requests', 'route' => 'admin.pending.paybill',      'url' => '/admin/pending-requests/pay-bill', 'badge' => $cntBill, 'badgeKey' => 'bill'],
                    ],
                ],
                [
                    'label'     => 'Balance & Payments',
                    'icon'      => '▣',
                    'theme'     => 'indigo',
                    'badge'     => $cntAddMoney,
                    'badgeKey'  => 'add_money',
                    'badgeType' => 'danger',
                    'children'  => [
                        ['label' => 'Pending Add Money', 'route' => 'admin.add-money.pending',     'url' => '/admin/add-money/pending', 'badge' => $cntAddMoney, 'badgeKey' => 'add_money'],
                        ['label' => 'All Add Money',     'route' => 'admin.add-money.all',         'url' => '/admin/add-money/all'],
                        ['label' => 'Payment History',   'route' => 'admin.payment-history.index', 'url' => '/admin/payment-history'],
                        ['label' => 'Gateway Setup',     'route' => 'admin.gateway.all',           'url' => '/admin/payment-gateway/all'],
                    ],
                ],
                [
                    'label'    => 'Users & Resellers',
                    'icon'     => '♙',
                    'theme'    => 'cyan',
                    'children' => [
                        ['label' => 'All Resellers',   'route' => 'admin.resellers.all',         'url' => '/admin/resellers'],
                        ['label' => 'Sub Admin',       'route' => 'admin.resellers.sub-admin',   'url' => '/admin/resellers/sub-admin'],
                        ['label' => 'House',           'route' => 'admin.resellers.house',       'url' => '/admin/resellers/house'],
                        ['label' => 'DGM',             'route' => 'admin.resellers.dgm',         'url' => '/admin/resellers/dgm'],
                        ['label' => 'Dealer',          'route' => 'admin.resellers.dealer',      'url' => '/admin/resellers/dealer'],
                        ['label' => 'Seller',          'route' => 'admin.resellers.seller',      'url' => '/admin/resellers/seller'],
                        ['label' => 'Retailer',        'route' => 'admin.resellers.retailer',    'url' => '/admin/resellers/retailer'],
                        ['label' => 'Reseller Levels', 'route' => 'admin.reseller-levels.index', 'url' => '/admin/reseller-levels'],
                    ],
                ],
                [
                    'label'    => 'Message & SMS',
                    'icon'     => '✉',
                    'theme'    => 'blue',
                    'children' => [
                        ['label' => 'SMS Inbox',         'route' => 'admin.messages.all',       'url' => '/admin/messages'],
                        ['label' => 'Flexiload SMS',     'route' => 'admin.messages.flexiload', 'url' => '/admin/messages/flexiload'],
                        ['label' => 'Internet Pack SMS', 'route' => 'admin.messages.internet',  'url' => '/admin/messages/internet-pack'],
                        ['label' => 'Voice Pack SMS',    'route' => 'admin.messages.voice',     'url' => '/admin/messages/voice-pack'],
                        ['label' => 'SMS Pack SMS',      'route' => 'admin.messages.sms',       'url' => '/admin/messages/sms-pack'],
                        ['label' => 'Duplicate SMS',     'route' => 'admin.messages.duplicate', 'url' => '/admin/messages/duplicate'],
                    ],
                ],
                [
                    'label'    => 'Reports',
                    'icon'     => '▥',
                    'theme'    => 'rose',
                    'children' => [
                        ['label' => 'Daily Sales',      'route' => 'admin.reports.daily',            'url' => '/admin/reports/daily-sales'],
                        ['label' => 'Monthly Sales',    'route' => 'admin.reports.monthly',          'url' => '/admin/reports/monthly'],
                        ['label' => 'Operator Wise',    'route' => 'admin.reports.operator',         'url' => '/admin/reports/operator-wise'],
                        ['label' => 'Reseller Wise',    'route' => 'admin.reports.reseller',         'url' => '/admin/reports/reseller-wise'],
                        ['label' => 'Balance Transfer', 'route' => 'admin.reports.balance-transfer', 'url' => '/admin/reports/balance-transfer'],
                        ['label' => 'Profit & Loss',    'route' => 'admin.reports.profit-loss',      'url' => '/admin/reports/profit-loss'],
                        ['label' => 'Commission',       'route' => 'admin.reports.commission',       'url' => '/admin/reports/commission'],
                    ],
                ],
            ],
        ],
        [
            'caption' => 'SYSTEM & SETTINGS',
            'items' => [
                [
                    'label'    => 'Administration',
                    'icon'     => '⚙',
                    'theme'    => 'orange',
                    'children' => [
                        ['label' => 'API Settings',     'route' => 'admin.administration.api-settings',   'url' => '/admin/administration/api-settings'],
                        ['label' => 'Modem / SIM List', 'route' => 'admin.administration.modem-list',     'url' => '/admin/administration/modem-list'],
                        ['label' => 'Modem Devices',    'route' => 'admin.administration.modem-device',   'url' => '/admin/administration/modem-device'],
                        ['label' => 'Service Module',   'route' => 'admin.administration.service-module', 'url' => '/admin/administration/service-module'],
                        ['label' => 'Rate Module',      'route' => 'admin.administration.rate-module',    'url' => '/admin/administration/rate-module'],
                        ['label' => 'Database Backup',  'route' => 'admin.backup.index',                  'url' => '/admin/backup'],
                    ],
                ],
                [
                    'label'    => 'Dashboard Management',
                    'icon'     => '▦',
                    'theme'    => 'blue',
                    'children' => [
                        ['label' => 'Dashboard Icons',   'route' => 'admin.dashboard-icons.index',      'url' => '/admin/dashboard-icons'],
                        ['label' => 'Icon Categories',   'route' => 'admin.dashboard-icons.categories', 'url' => '/admin/dashboard-icons/categories'],
                        ['label' => 'Dashboard Banners', 'route' => 'admin.dashboard-icons.banners',    'url' => '/admin/dashboard-icons/banners'],
                        ['label' => 'Display Settings',  'route' => 'admin.dashboard-icons.settings',   'url' => '/admin/dashboard-icons/settings'],
                    ],
                ],
                [
                    'label'    => 'Tools',
                    'icon'     => '✣',
                    'theme'    => 'fuchsia',
                    'children' => [
                        ['label' => 'Branding',        'route' => 'admin.tools.branding',     'url' => '/admin/tools/branding'],
                        ['label' => 'Reseller Notice', 'route' => 'admin.reseller-notice',    'url' => '/admin/reseller-notice'],
                        ['label' => 'Login Notice',    'route' => 'admin.login-notice.index', 'url' => '/admin/login-notice'],
                        ['label' => 'App Banners',     'route' => 'admin.tools.banners',      'url' => '/admin/tools/banners'],
                        ['label' => 'Device Logs',     'route' => 'admin.tools.device-logs',  'url' => '/admin/tools/device-logs'],
                    ],
                ],
                [
                    'label'    => 'Global Settings',
                    'icon'     => '◎',
                    'theme'    => 'teal',
                    'children' => [
                        ['label' => 'General Settings',  'route' => 'admin.settings.general',       'url' => '/admin/settings/general'],
                        ['label' => 'Website & Social',  'route' => 'admin.settings.website',       'url' => '/admin/settings/website'],
                        ['label' => 'Service Control',   'route' => 'admin.global.service-control', 'url' => '/admin/global/service-control'],
                        ['label' => 'App Version',       'route' => 'admin.global.app-version',     'url' => '/admin/global/app-version'],
                        ['label' => 'Maintenance Mode',  'route' => 'admin.global.maintenance',     'url' => '/admin/global/maintenance'],
                        ['label' => 'SMS Gateway',       'route' => 'admin.settings.sms-gateway',   'url' => '/admin/settings/sms-gateway'],
                        ['label' => 'Notifications',     'route' => 'admin.settings.notifications', 'url' => '/admin/settings/notifications'],
                        ['label' => 'Security Settings', 'route' => 'admin.settings.security',      'url' => '/admin/settings/security'],
                    ],
                ],
                [
                    'label'     => 'Admin & Security',
                    'icon'      => '♜',
                    'theme'     => 'emerald',
                    'badge'     => (int) ($onlineUsersCount ?? 0),
                    'badgeType' => 'ok',
                    'children'  => [
                        ['label' => 'My Profile',      'route' => 'admin.account.profile',         'url' => '/admin/account/profile'],
                        ['label' => 'Manage Admins',   'route' => 'admin.account.manage-admins',   'url' => '/admin/account/manage-admins'],
                        ['label' => 'Change Password', 'route' => 'admin.account.change-password', 'url' => '/admin/account/change-password'],
                        ['label' => 'Change PIN',      'route' => 'admin.account.change-pin',      'url' => '/admin/account/change-pin'],
                        ['label' => 'Online Users',    'route' => 'admin.others.online-users',     'url' => '/admin/others/online-users'],
                        ['label' => 'Login Logs',      'route' => 'admin.others.login-logs',       'url' => '/admin/others/login-logs'],
                        ['label' => 'Activity Logs',   'route' => 'admin.others.activity-logs',    'url' => '/admin/others/activity-logs'],
                    ],
                ],
                [
                    'label'    => 'Store',
                    'icon'     => '▣',
                    'theme'    => 'amber',
                    'children' => [
                        ['label' => 'Products',    'route' => 'admin.store.products',        'url' => '/admin/store/products'],
                        ['label' => 'Add Product', 'route' => 'admin.store.products.create', 'url' => '/admin/store/products/create'],
                        ['label' => 'Categories',  'route' => 'admin.store.categories',      'url' => '/admin/store/categories'],
                        ['label' => 'Orders',      'route' => 'admin.store.orders',          'url' => '/admin/store/orders'],
                    ],
                ],
                [
                    'label'    => 'E-Commerce',
                    'icon'     => '🛒',
                    'theme'    => 'violet',
                    'children' => [
                        ['label' => 'Dashboard', 'route' => 'admin.ecommerce.dashboard', 'url' => '/admin/ecommerce/dashboard'],
                        ['label' => 'Products',  'route' => 'admin.ecommerce.products',  'url' => '/admin/ecommerce/products'],
                        ['label' => 'Orders',    'route' => 'admin.ecommerce.orders',    'url' => '/admin/ecommerce/orders'],
                        ['label' => 'Customers', 'route' => 'admin.ecommerce.customers', 'url' => '/admin/ecommerce/customers'],
                        ['label' => 'Coupons',   'route' => 'admin.ecommerce.coupons',   'url' => '/admin/ecommerce/coupons'],
                        ['label' => 'Shipping',  'route' => 'admin.ecommerce.shipping',  'url' => '/admin/ecommerce/shipping'],
                    ],
                ],
                [
                    'label'    => 'Support & Complain',
                    'icon'     => '☏',
                    'theme'    => 'rose',
                    'children' => [
                        ['label' => 'Complain Tickets', 'route' => 'admin.complain.index', 'url' => '/admin/complain'],
                        ['label' => 'Support Center',   'route' => 'admin.support.index',  'url' => '/admin/support'],
                    ],
                ],
            ],
        ],
    ];

    $collectRouteNames = static function (array $entry): array {
        $names = [];
        if (!empty($entry['routes']) && is_array($entry['routes'])) {
            foreach ($entry['routes'] as $r) {
                if (!empty($r)) {
                    $names[] = $r;
                }
            }
        }
        $single = $entry['route'] ?? ($entry[1] ?? null);
        if (!empty($single)) {
            $names[] = $single;
        }
        return array_values(array_unique($names));
    };

    $resolveHref = static function (array $entry) use ($collectRouteNames): string {
        $fallbackUrl = $entry['url'] ?? ($entry[2] ?? '#');

        foreach ($collectRouteNames($entry) as $routeName) {
            if (Route::has($routeName)) {
                try {
                    return route($routeName);
                } catch (\Throwable) {
                    // Parameter-required routes safely fall back to the configured URL.
                }
            }
        }

        return $fallbackUrl !== '#' ? url($fallbackUrl) : '#';
    };

    $isEntryActive = static function (array $entry) use ($collectRouteNames): bool {
        $matchPattern = $entry['match'] ?? null;
        $fallbackUrl = $entry['url'] ?? ($entry[2] ?? null);

        foreach ($collectRouteNames($entry) as $routeName) {
            if (Route::has($routeName) && request()->routeIs($routeName)) {
                return true;
            }
        }
        if (!empty($matchPattern) && request()->is(ltrim($matchPattern, '/'))) {
            return true;
        }
        if (!empty($fallbackUrl) && $fallbackUrl !== '#' && request()->is(ltrim($fallbackUrl, '/'))) {
            return true;
        }

        return false;
    };
@endphp

<aside class="admin-sidebar admin-sidebar--pro" id="adminSidebar" aria-label="Admin Navigation">
    <!-- Top Pinned Header -->
    <div class="side-top-pinned">
        <!-- Site Logo & Name -->
        <div class="side-brand-card">
            <div class="side-brand-logo-box">
                @if(!empty($sidebarLogoSrc))
                    <img
                        src="{{ $sidebarLogoSrc }}"
                        alt="{{ $siteTitle }} Logo"
                        onerror="this.style.display='none';this.nextElementSibling.style.display='grid';"
                    >
                    <span class="side-brand-fallback" style="display:none;">{{ mb_strtoupper(mb_substr($siteTitle, 0, 1) ?: 'T') }}</span>
                @else
                    <span class="side-brand-fallback">{{ mb_strtoupper(mb_substr($siteTitle, 0, 1) ?: 'T') }}</span>
                @endif
            </div>
            <div class="side-brand-meta">
                <div class="side-brand-title" title="{{ $siteTitle }}">{{ $siteTitle }}</div>
                <div class="side-brand-sub">
                    <span class="side-live-dot" aria-hidden="true"></span>
                    <span>ADMIN CONTROL PANEL</span>
                </div>
            </div>
            <button type="button" class="side-close-mobile" data-sidebar-close aria-label="Close sidebar" title="Close">&times;</button>
        </div>

        <!-- Admin Profile Card -->
        <div class="admin-profile admin-profile--pro">
            <div class="avatar avatar--pro">{{ $adminInitial }}</div>
            <div class="profile-info">
                <div class="profile-name" title="{{ $adminName }}">{{ $adminName }}</div>
                <div class="profile-role">
                    <span class="status-dot" aria-hidden="true"></span>
                    <span>{{ $adminRoleLabel }}</span>
                </div>
            </div>
        </div>

        <!-- Quick Live Pending Strip -->
        <div class="side-kpi-strip" aria-label="Live pending summary">
            <a href="{{ $quickAllUrl }}" class="side-kpi-pill is-total" data-adm-badge-key="all" title="সকল পেন্ডিং রিকোয়েস্ট">
                <span class="side-kpi-num {{ $cntAll > 0 ? 'has-count' : '' }}" data-pending-badge="all">{{ $cntAll > 99 ? '99+' : $cntAll }}</span>
                <span class="side-kpi-lbl">Total</span>
            </a>
            <a href="{{ $quickDriveUrl }}" class="side-kpi-pill is-drive" data-adm-badge-key="drive" title="পেন্ডিং ড্রাইভ অফার">
                <span class="side-kpi-num {{ $cntDrive > 0 ? 'has-count' : '' }}" data-pending-badge="drive">{{ $cntDrive > 99 ? '99+' : $cntDrive }}</span>
                <span class="side-kpi-lbl">Drive</span>
            </a>
            <a href="{{ $quickFlexiUrl }}" class="side-kpi-pill is-flexi" data-adm-badge-key="recharge" title="পেন্ডিং ফ্লেক্সিলোড">
                <span class="side-kpi-num {{ $cntRecharge > 0 ? 'has-count' : '' }}" data-pending-badge="recharge">{{ $cntRecharge > 99 ? '99+' : $cntRecharge }}</span>
                <span class="side-kpi-lbl">Flexi</span>
            </a>
        </div>

        <!-- Live Menu Search -->
        <div class="side-search side-search--pro">
            <div class="side-search-wrap">
                <svg class="side-search-icon" viewBox="0 0 24 24" width="15" height="15" fill="none" aria-hidden="true">
                    <circle cx="11" cy="11" r="7" stroke="currentColor" stroke-width="2"/>
                    <path d="m20 20-3.5-3.5" stroke="currentColor" stroke-width="2" stroke-linecap="round"/>
                </svg>
                <input
                    type="search"
                    id="sidebarSearch"
                    placeholder="মেনু খুঁজুন (Operator, Drive)..."
                    autocomplete="off"
                    aria-label="Search sidebar menu"
                >
                <span class="side-search-kbd" aria-hidden="true">⌘K</span>
                <button type="button" id="sidebarSearchClear" class="side-search-clear" title="Clear" aria-label="Clear search">&times;</button>
            </div>
        </div>
    </div>

    <!-- Scrollable Menu Groups -->
    <div class="side-scroll-area" id="adminSideScrollArea">
        <ul class="side-nav side-nav--pro" id="adminSideNavList">
            @foreach($menuGroups as $group)
                <li class="nav-caption">{{ $group['caption'] }}</li>

                @foreach($group['items'] as $item)
                    @php
                        $rawChildren = $item['children'] ?? [];
                        $normalizedChildren = collect($rawChildren)->map(function ($child) {
                            if (is_array($child) && isset($child['label'])) {
                                return $child;
                            }
                            return [
                                'label' => $child[0] ?? 'Link',
                                'route' => $child[1] ?? null,
                                'url'   => $child[2] ?? '#',
                                'badge' => $child[3] ?? 0,
                            ];
                        });

                        $hasChildren = $normalizedChildren->isNotEmpty();
                        $parentActive = $hasChildren && $normalizedChildren->contains(fn ($c) => $isEntryActive($c));
                        $singleActive = !$hasChildren && $isEntryActive($item);
                        $groupBadge = (int) ($item['badge'] ?? 0);
                        $groupBadgeKey = $item['badgeKey'] ?? null;
                        $badgeType = $item['badgeType'] ?? 'danger';
                        $theme = $item['theme'] ?? 'emerald';
                    @endphp

                    <li class="nav-item theme-{{ $theme }} {{ $hasChildren ? 'has-submenu' . ($parentActive ? ' open is-selected-group' : '') : ($singleActive ? 'is-selected-group' : '') }}"
                        data-nav-group
                        data-theme="{{ $theme }}">
                        @if($hasChildren)
                            <a href="#submenu-{{ md5($item['label']) }}"
                               class="nav-parent {{ $parentActive ? 'is-parent-active' : '' }}"
                               data-submenu-toggle
                               @if($groupBadgeKey) data-adm-badge-key="{{ $groupBadgeKey }}" @endif
                               role="button"
                               aria-expanded="{{ $parentActive ? 'true' : 'false' }}">
                                <span class="nav-label">
                                    <span class="nav-icon-box">{{ $item['icon'] ?? '•' }}</span>
                                    <span class="nav-text">{{ $item['label'] }}</span>
                                </span>
                                <span class="nav-meta">
                                    @if($groupBadgeKey)
                                        <span
                                            class="nav-badge nav-badge--live {{ $groupBadge > 0 ? 'has-count' : '' }}"
                                            data-pending-badge="{{ $groupBadgeKey }}"
                                        >{{ $groupBadge > 99 ? '99+' : $groupBadge }}</span>
                                    @elseif($groupBadge > 0)
                                        <span class="nav-badge nav-badge--{{ $badgeType }}">{{ $groupBadge > 99 ? '99+' : $groupBadge }}</span>
                                    @endif
                                    <span class="chevron" aria-hidden="true">&#8249;</span>
                                </span>
                            </a>

                            <ul class="submenu submenu--below" id="submenu-{{ md5($item['label']) }}">
                                @foreach($normalizedChildren as $child)
                                    @php
                                        $childActive = $isEntryActive($child);
                                        $childHref = $resolveHref($child);
                                        $childBadge = (int) ($child['badge'] ?? 0);
                                        $childBadgeKey = $child['badgeKey'] ?? null;
                                    @endphp
                                    <li data-nav-subitem>
                                        <a
                                            class="submenu-link {{ $childActive ? 'active' : '' }}"
                                            href="{{ $childHref }}"
                                            @if($childBadgeKey) data-adm-badge-key="{{ $childBadgeKey }}" @endif
                                        >
                                            <span class="submenu-dot" aria-hidden="true"></span>
                                            <span class="submenu-text">{{ $child['label'] }}</span>
                                            @if($childBadgeKey)
                                                <span
                                                    class="nav-badge nav-badge--live {{ $childBadge > 0 ? 'has-count' : '' }}"
                                                    data-pending-badge="{{ $childBadgeKey }}"
                                                >{{ $childBadge > 99 ? '99+' : $childBadge }}</span>
                                            @elseif($childBadge > 0)
                                                <span class="nav-badge nav-badge--danger has-count">{{ $childBadge > 99 ? '99+' : $childBadge }}</span>
                                            @endif
                                        </a>
                                    </li>
                                @endforeach
                            </ul>
                        @else
                            <a class="nav-single {{ $singleActive ? 'active' : '' }}" href="{{ $resolveHref($item) }}">
                                <span class="nav-label">
                                    <span class="nav-icon-box">{{ $item['icon'] ?? '•' }}</span>
                                    <span class="nav-text">{{ $item['label'] }}</span>
                                </span>
                                @if($groupBadge > 0)
                                    <span class="nav-badge nav-badge--{{ $badgeType }}">{{ $groupBadge > 99 ? '99+' : $groupBadge }}</span>
                                @endif
                            </a>
                        @endif
                    </li>
                @endforeach
            @endforeach
        </ul>

        <div class="side-empty-msg" id="sidebarEmptyMsg" style="display:none;">
            কোনো মেনু পাওয়া যায়নি
        </div>
    </div>

    <!-- Pinned Bottom Account Footer -->
    <div class="side-bottom-pinned">
        @if(Route::has('admin.logout'))
            <form method="POST" action="{{ route('admin.logout') }}" class="logout-form">
                @csrf
                <button type="submit" class="logout-btn">
                    <span class="nav-label">
                        <span class="nav-icon-box logout-icon">&#10162;</span>
                        <span class="nav-text">Logout</span>
                    </span>
                    <span class="logout-hint">Exit</span>
                </button>
            </form>
        @elseif(Route::has('logout'))
            <form method="POST" action="{{ route('logout') }}" class="logout-form">
                @csrf
                <button type="submit" class="logout-btn">
                    <span class="nav-label">
                        <span class="nav-icon-box logout-icon">&#10162;</span>
                        <span class="nav-text">Logout</span>
                    </span>
                    <span class="logout-hint">Exit</span>
                </button>
            </form>
        @else
            <a class="logout-btn" href="{{ url('/admin/logout') }}">
                <span class="nav-label">
                    <span class="nav-icon-box logout-icon">&#10162;</span>
                    <span class="nav-text">Logout</span>
                </span>
                <span class="logout-hint">Exit</span>
            </a>
        @endif
    </div>
</aside>

<style>
    .admin-sidebar.admin-sidebar--pro,
    .admin-sidebar.admin-sidebar--pro * {
        box-sizing: border-box;
    }

    .admin-sidebar.admin-sidebar--pro {
        width: 280px;
        max-width: 88vw;
        display: flex;
        flex-direction: column;
        overflow: hidden;
        background:
            radial-gradient(circle at 12% 0%, rgba(16, 185, 129, 0.16), transparent 34%),
            radial-gradient(circle at 90% 100%, rgba(99, 102, 241, 0.10), transparent 36%),
            linear-gradient(180deg, #090e1a 0%, #0f172a 54%, #080c16 100%);
        color: #dbe2f0;
        border-right: 1px solid rgba(255, 255, 255, 0.08);
        box-shadow: 10px 0 36px rgba(2, 6, 23, 0.48);
    }

    @media (max-width: 900px) {
        .admin-sidebar.admin-sidebar--pro {
            width: min(296px, 86vw);
        }
    }

    /* Per-Menu Distinct Accent Tokens */
    .nav-item.theme-emerald { --m-accent: #10b981; --m-soft: rgba(16, 185, 129, 0.16); --m-grad: linear-gradient(135deg, rgba(16,185,129,0.26), rgba(5,150,105,0.12)); --m-text: #6ee7b7; }
    .nav-item.theme-amber   { --m-accent: #f59e0b; --m-soft: rgba(245, 158, 11, 0.16); --m-grad: linear-gradient(135deg, rgba(245,158,11,0.26), rgba(217,119,6,0.12));  --m-text: #fcd34d; }
    .nav-item.theme-sky     { --m-accent: #0ea5e9; --m-soft: rgba(14, 165, 233, 0.16); --m-grad: linear-gradient(135deg, rgba(14,165,233,0.26), rgba(2,132,199,0.12));  --m-text: #7dd3fc; }
    .nav-item.theme-violet  { --m-accent: #8b5cf6; --m-soft: rgba(139, 92, 246, 0.18); --m-grad: linear-gradient(135deg, rgba(139,92,246,0.28), rgba(109,40,217,0.14)); --m-text: #c4b5fd; }
    .nav-item.theme-teal    { --m-accent: #14b8a6; --m-soft: rgba(20, 184, 166, 0.16); --m-grad: linear-gradient(135deg, rgba(20,184,166,0.26), rgba(13,148,136,0.12)); --m-text: #5eead4; }
    .nav-item.theme-indigo  { --m-accent: #6366f1; --m-soft: rgba(99, 102, 241, 0.18); --m-grad: linear-gradient(135deg, rgba(99,102,241,0.28), rgba(79,70,229,0.14));  --m-text: #a5b4fc; }
    .nav-item.theme-cyan    { --m-accent: #06b6d4; --m-soft: rgba(6, 182, 212, 0.16);  --m-grad: linear-gradient(135deg, rgba(6,182,212,0.26), rgba(8,145,178,0.12));   --m-text: #67e8f9; }
    .nav-item.theme-blue    { --m-accent: #3b82f6; --m-soft: rgba(59, 130, 246, 0.18); --m-grad: linear-gradient(135deg, rgba(59,130,246,0.28), rgba(37,99,235,0.14));  --m-text: #93c5fd; }
    .nav-item.theme-rose    { --m-accent: #f43f5e; --m-soft: rgba(244, 63, 94, 0.16);  --m-grad: linear-gradient(135deg, rgba(244,63,94,0.26), rgba(225,29,72,0.12));   --m-text: #fda4af; }
    .nav-item.theme-orange  { --m-accent: #f97316; --m-soft: rgba(249, 115, 22, 0.16); --m-grad: linear-gradient(135deg, rgba(249,115,22,0.26), rgba(234,88,12,0.12));  --m-text: #fdba74; }
    .nav-item.theme-fuchsia { --m-accent: #d946ef; --m-soft: rgba(217, 70, 239, 0.16); --m-grad: linear-gradient(135deg, rgba(217,70,239,0.26), rgba(192,38,211,0.12)); --m-text: #f0abfc; }

    /* Pinned Top & Bottom Containers */
    .side-top-pinned {
        flex: 0 0 auto;
        border-bottom: 1px solid rgba(255, 255, 255, 0.07);
        background: rgba(9, 14, 26, 0.55);
        backdrop-filter: blur(8px);
    }

    .side-scroll-area {
        flex: 1 1 auto;
        min-height: 0;
        overflow-y: auto;
        overflow-x: hidden;
        padding: 4px 10px 18px;
        scrollbar-width: thin;
        scrollbar-color: rgba(255, 255, 255, 0.16) transparent;
        -webkit-overflow-scrolling: touch;
    }
    .side-scroll-area::-webkit-scrollbar { width: 4px; }
    .side-scroll-area::-webkit-scrollbar-thumb {
        background: rgba(255, 255, 255, 0.16);
        border-radius: 999px;
    }

    .side-bottom-pinned {
        flex: 0 0 auto;
        padding: 10px 11px 12px;
        border-top: 1px solid rgba(255, 255, 255, 0.07);
        background: rgba(8, 12, 22, 0.92);
    }

    /* Brand Card */
    .side-brand-card {
        min-height: 70px;
        padding: 12px 12px 10px;
        display: flex;
        align-items: center;
        gap: 10px;
    }
    .side-brand-logo-box {
        width: 42px;
        height: 42px;
        border-radius: 12px;
        background: #ffffff;
        padding: 3px;
        display: grid;
        place-items: center;
        flex: 0 0 42px;
        box-shadow: 0 6px 16px rgba(0, 0, 0, 0.3);
        border: 1.5px solid rgba(16, 185, 129, 0.55);
        overflow: hidden;
    }
    .side-brand-logo-box img { width: 100%; height: 100%; object-fit: contain; display: block; }
    .side-brand-fallback {
        width: 100%; height: 100%; border-radius: 9px;
        background: linear-gradient(135deg, #078b58, #10b981);
        color: #ffffff; font-size: 19px; font-weight: 900; display: grid; place-items: center;
    }
    .side-brand-meta { min-width: 0; flex: 1 1 auto; overflow: hidden; }
    .side-brand-title {
        font-size: 13.5px; font-weight: 800; color: #f8fafc; line-height: 1.25;
        white-space: nowrap; overflow: hidden; text-overflow: ellipsis;
    }
    .side-brand-sub {
        display: inline-flex; align-items: center; gap: 5px;
        font-size: 9px; font-weight: 700; letter-spacing: 0.7px; color: #34d399; margin-top: 3px;
        white-space: nowrap;
    }
    .side-live-dot {
        width: 6px; height: 6px; border-radius: 50%; background: #10b981;
        box-shadow: 0 0 0 3px rgba(16, 185, 129, 0.25);
    }
    .side-close-mobile {
        display: none;
        width: 34px; height: 34px;
        border-radius: 9px;
        border: 1px solid rgba(255, 255, 255, 0.14);
        background: rgba(255, 255, 255, 0.08);
        color: #e2e8f0; font-size: 20px; line-height: 1;
        cursor: pointer; flex: 0 0 34px;
        transition: background 0.15s ease;
    }
    .side-close-mobile:hover { background: rgba(239, 68, 68, 0.24); color: #fff; }
    @media (max-width: 900px) {
        .side-close-mobile { display: inline-grid; place-items: center; }
    }

    /* Profile Card */
    .admin-profile.admin-profile--pro {
        margin: 0 10px 8px;
        padding: 9px 10px;
        border-radius: 12px;
        border: 1px solid rgba(255, 255, 255, 0.08);
        background: rgba(255, 255, 255, 0.04);
        display: flex;
        align-items: center;
        gap: 10px;
    }
    .avatar.avatar--pro {
        width: 36px; height: 36px; border-radius: 10px;
        background: linear-gradient(135deg, #059669, #10b981);
        color: #ffffff; font-weight: 800; font-size: 15px;
        display: grid; place-items: center; flex: 0 0 36px;
        box-shadow: 0 4px 12px rgba(16, 185, 129, 0.28);
    }
    .profile-info { min-width: 0; flex: 1 1 auto; overflow: hidden; }
    .profile-name {
        font-weight: 700; font-size: 13px; color: #f8fafc; line-height: 1.25;
        white-space: nowrap; overflow: hidden; text-overflow: ellipsis;
    }
    .profile-role {
        display: inline-flex; align-items: center; gap: 5px;
        font-size: 10.5px; font-weight: 600; color: #6ee7b7; margin-top: 2px;
    }
    .status-dot {
        width: 6px; height: 6px; border-radius: 50%; background: #10b981;
        box-shadow: 0 0 0 2.5px rgba(16, 185, 129, 0.22);
    }

    /* Quick Live Pending Strip */
    .side-kpi-strip {
        display: grid;
        grid-template-columns: repeat(3, minmax(0, 1fr));
        gap: 6px;
        margin: 0 10px 8px;
    }
    .side-kpi-pill {
        display: flex;
        flex-direction: column;
        align-items: center;
        justify-content: center;
        padding: 6px 4px;
        border-radius: 10px;
        border: 1px solid rgba(255, 255, 255, 0.08);
        background: rgba(255, 255, 255, 0.035);
        text-decoration: none;
        min-width: 0;
        transition: all 0.16s ease;
    }
    .side-kpi-pill:hover {
        background: rgba(255, 255, 255, 0.09);
        transform: translateY(-1px);
    }
    .side-kpi-num {
        font-family: "Plus Jakarta Sans", sans-serif;
        font-size: 14px;
        font-weight: 800;
        line-height: 1.1;
        color: #94a3b8;
        font-variant-numeric: tabular-nums;
    }
    .side-kpi-pill.is-total .side-kpi-num.has-count { color: #fb7185; }
    .side-kpi-pill.is-drive .side-kpi-num.has-count { color: #34d399; }
    .side-kpi-pill.is-flexi .side-kpi-num.has-count { color: #38bdf8; }
    .side-kpi-lbl {
        font-size: 9.5px;
        font-weight: 700;
        letter-spacing: 0.3px;
        color: #94a3b8;
        margin-top: 2px;
        text-transform: uppercase;
    }

    /* Search Input */
    .side-search.side-search--pro { padding: 0 10px 10px; }
    .side-search-wrap { position: relative; display: flex; align-items: center; }
    .side-search-icon {
        position: absolute; left: 10px; color: #64748b; pointer-events: none;
    }
    .side-search.side-search--pro input {
        width: 100%;
        padding: 8.5px 42px 8.5px 31px;
        border-radius: 10px;
        border: 1px solid rgba(255, 255, 255, 0.11);
        background: rgba(15, 23, 42, 0.72);
        color: #f8fafc;
        font-size: 12.5px;
        outline: none;
        transition: border-color 0.16s ease, background 0.16s ease, box-shadow 0.16s ease;
    }
    .side-search.side-search--pro input::placeholder { color: #64748b; }
    .side-search.side-search--pro input:focus {
        border-color: rgba(16, 185, 129, 0.7);
        background: rgba(15, 23, 42, 0.96);
        box-shadow: 0 0 0 3px rgba(16, 185, 129, 0.16);
    }
    .side-search-kbd {
        position: absolute; right: 8px;
        font-family: "Plus Jakarta Sans", sans-serif;
        font-size: 10px; font-weight: 700;
        color: #64748b;
        border: 1px solid rgba(255, 255, 255, 0.12);
        background: rgba(255, 255, 255, 0.04);
        padding: 1px 5px; border-radius: 5px;
        pointer-events: none;
    }
    @media (max-width: 900px) {
        .side-search-kbd { display: none; }
    }
    .side-search-clear {
        display: none; position: absolute; right: 7px;
        border: 0; background: rgba(255, 255, 255, 0.12);
        color: #e2e8f0; width: 20px; height: 20px;
        border-radius: 50%; font-size: 14px; line-height: 1;
        cursor: pointer; align-items: center; justify-content: center; padding: 0;
    }
    .side-search-clear:hover { background: rgba(239, 68, 68, 0.6); color: #fff; }

    /* Menu Items (STRICT NO-CLIPPING FLEX LAYOUT) */
    .side-nav.side-nav--pro { list-style: none; margin: 0; padding: 0; }
    .side-nav.side-nav--pro .nav-caption {
        padding: 12px 10px 5px;
        color: #64748b;
        font-size: 10px;
        font-weight: 800;
        letter-spacing: 1px;
        text-transform: uppercase;
    }
    .side-nav.side-nav--pro .nav-item { margin: 3px 0; border-radius: 11px; }

    .side-nav.side-nav--pro .nav-parent,
    .side-nav.side-nav--pro .nav-single {
        width: 100%;
        min-width: 0;
        overflow: hidden;
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 8px;
        padding: 9px 10px;
        border-radius: 11px;
        color: #cbd5e1;
        font-size: 13.5px;
        font-weight: 600;
        border-left: 3px solid transparent;
        cursor: pointer;
        transition: background 0.16s ease, color 0.16s ease, border-color 0.16s ease;
    }
    .side-nav.side-nav--pro .nav-parent:hover,
    .side-nav.side-nav--pro .nav-single:hover {
        background: var(--m-soft, rgba(255, 255, 255, 0.08));
        color: #ffffff;
    }

    .nav-item.open > .nav-parent,
    .nav-item.is-selected-group > .nav-parent,
    .side-nav.side-nav--pro .nav-single.active,
    .side-nav.side-nav--pro .nav-parent.is-parent-active {
        background: var(--m-grad, rgba(16, 185, 129, 0.22));
        color: #ffffff;
        font-weight: 700;
        border-left-color: var(--m-accent, #10b981);
        box-shadow: inset 0 1px 0 rgba(255, 255, 255, 0.08), 0 4px 14px rgba(0, 0, 0, 0.22);
    }

    .nav-label {
        display: flex;
        align-items: center;
        gap: 9px;
        flex: 1 1 auto;
        min-width: 0;
        overflow: hidden;
    }
    .nav-icon-box {
        width: 30px; height: 30px;
        border-radius: 8px;
        background: var(--m-soft, rgba(255, 255, 255, 0.07));
        color: var(--m-text, #cbd5e1);
        border: 1px solid rgba(255, 255, 255, 0.07);
        font-size: 14.5px; font-weight: 700;
        display: inline-grid; place-items: center;
        flex: 0 0 30px;
        transition: all 0.16s ease;
    }
    .nav-item.open > .nav-parent .nav-icon-box,
    .nav-item.is-selected-group > .nav-parent .nav-icon-box,
    .side-nav.side-nav--pro .nav-single.active .nav-icon-box,
    .side-nav.side-nav--pro .nav-parent:hover .nav-icon-box,
    .side-nav.side-nav--pro .nav-single:hover .nav-icon-box {
        background: var(--m-accent, #10b981);
        color: #ffffff;
        border-color: transparent;
        box-shadow: 0 3px 10px rgba(0, 0, 0, 0.3);
    }
    .nav-text {
        flex: 1 1 auto;
        min-width: 0;
        white-space: nowrap;
        overflow: hidden;
        text-overflow: ellipsis;
    }
    .nav-meta {
        display: inline-flex;
        align-items: center;
        gap: 6px;
        flex: 0 0 auto;
    }

    /* Live Counter Badges (Never Clipped) */
    .nav-badge {
        min-width: 22px;
        height: 20px;
        padding: 0 6px;
        border-radius: 999px;
        font-family: "Plus Jakarta Sans", sans-serif;
        font-size: 10.5px;
        font-weight: 800;
        line-height: 1;
        font-variant-numeric: tabular-nums;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        flex: 0 0 auto;
        transition: transform 0.18s ease, background 0.18s ease, color 0.18s ease;
    }
    .nav-badge--live {
        background: rgba(148, 163, 184, 0.14);
        color: #94a3b8;
        border: 1px solid rgba(148, 163, 184, 0.14);
    }
    .nav-badge--live.has-count,
    .nav-badge--danger {
        background: linear-gradient(135deg, #ef4444, #dc2626);
        color: #ffffff;
        border-color: rgba(255, 255, 255, 0.18);
        box-shadow: 0 2px 10px rgba(239, 68, 68, 0.45);
    }
    .nav-badge--ok {
        background: linear-gradient(135deg, #10b981, #059669);
        color: #ffffff;
        border-color: rgba(255, 255, 255, 0.16);
    }
    .nav-badge.pulse { animation: sideBadgePop 0.36s ease; }
    @keyframes sideBadgePop {
        0%   { transform: scale(1); }
        45%  { transform: scale(1.22); }
        100% { transform: scale(1); }
    }

    .chevron {
        font-size: 15px; font-weight: 800; color: #64748b;
        width: 14px; text-align: center;
        transition: transform 0.2s ease, color 0.15s ease;
    }
    .has-submenu.open > .nav-parent .chevron {
        transform: rotate(-90deg);
        color: var(--m-text, #34d399);
    }

    /* Submenu (Compact Indent — Fits Every Badge Cleanly) */
    .side-nav.side-nav--pro .has-submenu > .submenu.submenu--below {
        position: static !important;
        width: auto !important;
        display: none;
        list-style: none;
        margin: 4px 0 6px 14px;
        padding: 3px 2px 3px 10px;
        border-left: 1.5px solid var(--m-accent, rgba(255, 255, 255, 0.2));
        background: transparent;
        box-shadow: none;
    }
    .side-nav.side-nav--pro .has-submenu.open > .submenu.submenu--below {
        display: block !important;
    }

    .submenu-link {
        width: 100%;
        min-width: 0;
        overflow: hidden;
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 8px;
        padding: 7.5px 9px;
        margin: 2px 0;
        border-radius: 9px;
        font-size: 12.8px;
        font-weight: 500;
        color: #b8c2d8;
        transition: background 0.14s ease, color 0.14s ease;
    }
    .submenu-link:hover {
        background: var(--m-soft, rgba(255, 255, 255, 0.08));
        color: #ffffff;
    }
    .submenu-link.active {
        background: var(--m-accent, #10b981);
        color: #ffffff;
        font-weight: 700;
        box-shadow: 0 3px 10px rgba(0, 0, 0, 0.26);
    }
    .submenu-link.active .nav-badge--live {
        background: rgba(15, 23, 42, 0.36);
        color: #ffffff;
        border-color: rgba(255, 255, 255, 0.24);
        box-shadow: none;
    }
    .submenu-dot {
        width: 5px; height: 5px; border-radius: 50%;
        background: var(--m-accent, #94a3b8); flex: 0 0 5px;
    }
    .submenu-link.active .submenu-dot { background: #ffffff; }
    .submenu-text {
        flex: 1 1 auto;
        min-width: 0;
        white-space: nowrap;
        overflow: hidden;
        text-overflow: ellipsis;
    }

    /* Pinned Logout Button */
    .logout-form { margin: 0; }
    .logout-btn {
        width: 100%;
        border: 1px solid rgba(248, 113, 113, 0.26);
        background: rgba(239, 68, 68, 0.1);
        color: #fca5a5;
        padding: 9px 11px;
        border-radius: 11px;
        font-size: 13.5px;
        font-weight: 700;
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 8px;
        cursor: pointer;
        text-align: left;
        transition: all 0.15s ease;
    }
    .logout-btn:hover { background: #ef4444; color: #ffffff; border-color: #ef4444; }
    .logout-icon { background: rgba(239, 68, 68, 0.22); color: #fca5a5; }
    .logout-btn:hover .logout-icon { background: rgba(255, 255, 255, 0.2); color: #ffffff; }
    .logout-hint {
        font-size: 10px; font-weight: 700; letter-spacing: 0.4px;
        text-transform: uppercase; opacity: 0.72; flex: 0 0 auto;
    }

    .side-empty-msg { padding: 18px 14px; text-align: center; font-size: 12.5px; color: #94a3b8; }
</style>

<script>
    (function () {
        const sidebar = document.getElementById('adminSidebar');
        if (!sidebar || sidebar.dataset.sidebarProInit === '1') return;
        sidebar.dataset.sidebarProInit = '1';

        const scrollArea = document.getElementById('adminSideScrollArea');
        const SCROLL_KEY = 'admin_sidebar_scroll_v2';

        // Restore scroll position cleanly
        if (scrollArea) {
            try {
                const savedY = Number(sessionStorage.getItem(SCROLL_KEY) || 0);
                if (savedY > 0) scrollArea.scrollTop = savedY;
            } catch (_) {}
            scrollArea.addEventListener('scroll', () => {
                try { sessionStorage.setItem(SCROLL_KEY, String(scrollArea.scrollTop)); } catch (_) {}
            }, { passive: true });
        }

        // Close button inside mobile drawer (clears all backdrop IDs + scroll lock)
        sidebar.querySelectorAll('[data-sidebar-close]').forEach(function (closeBtn) {
            closeBtn.addEventListener('click', function () {
                sidebar.classList.remove('is-open', 'open');
                document.body.classList.remove('sidebar-open-mobile');
                ['sidebarBackdrop', 'adminSidebarBackdrop', 'offerSidebarBackdrop'].forEach(function (id) {
                    const bd = document.getElementById(id);
                    if (bd) bd.classList.remove('show', 'is-visible');
                });
            });
        });

        // Submenu accordion toggle (opens strictly below parent item)
        sidebar.addEventListener('click', function (e) {
            const toggleLink = e.target.closest('[data-submenu-toggle]');
            if (!toggleLink || !sidebar.contains(toggleLink)) return;

            e.preventDefault();
            e.stopPropagation();

            const parentLi = toggleLink.closest('.has-submenu');
            if (!parentLi) return;

            const willOpen = !parentLi.classList.contains('open');

            sidebar.querySelectorAll('.has-submenu.open').forEach(function (otherLi) {
                if (otherLi !== parentLi && !otherLi.querySelector('.submenu-link.active')) {
                    otherLi.classList.remove('open', 'is-selected-group');
                    const otherToggle = otherLi.querySelector('[data-submenu-toggle]');
                    if (otherToggle) otherToggle.setAttribute('aria-expanded', 'false');
                }
            });

            parentLi.classList.toggle('open', willOpen);
            parentLi.classList.toggle('is-selected-group', willOpen);
            toggleLink.setAttribute('aria-expanded', willOpen ? 'true' : 'false');
        }, true);

        // Live sidebar search + Ctrl/Cmd+K shortcut
        const searchInput = document.getElementById('sidebarSearch');
        const clearBtn = document.getElementById('sidebarSearchClear');
        const kbdHint = sidebar.querySelector('.side-search-kbd');
        const emptyMsg = document.getElementById('sidebarEmptyMsg');

        if (searchInput) {
            const filterMenu = function () {
                const query = searchInput.value.trim().toLowerCase();
                if (clearBtn) clearBtn.style.display = query ? 'inline-flex' : 'none';
                if (kbdHint) kbdHint.style.display = query ? 'none' : '';

                let visibleGroups = 0;

                sidebar.querySelectorAll('[data-nav-group]').forEach(function (groupLi) {
                    const subItems = groupLi.querySelectorAll('[data-nav-subitem]');

                    if (subItems.length === 0) {
                        const match = !query || (groupLi.textContent || '').toLowerCase().includes(query);
                        groupLi.style.display = match ? '' : 'none';
                        if (match) visibleGroups++;
                        return;
                    }

                    const parentText = (groupLi.querySelector('.nav-parent')?.textContent || '').toLowerCase();
                    const parentMatches = query !== '' && parentText.includes(query);
                    let anyChildVisible = false;

                    subItems.forEach(function (subLi) {
                        const subMatch = !query || parentMatches || (subLi.textContent || '').toLowerCase().includes(query);
                        subLi.style.display = subMatch ? '' : 'none';
                        if (subMatch) anyChildVisible = true;
                    });

                    const showGroup = !query || anyChildVisible;
                    groupLi.style.display = showGroup ? '' : 'none';

                    if (showGroup) {
                        visibleGroups++;
                        if (query) {
                            groupLi.classList.add('open');
                        } else if (!groupLi.querySelector('.submenu-link.active')) {
                            groupLi.classList.remove('open', 'is-selected-group');
                            const t = groupLi.querySelector('[data-submenu-toggle]');
                            if (t) t.setAttribute('aria-expanded', 'false');
                        }
                    }
                });

                if (emptyMsg) {
                    emptyMsg.style.display = (query && visibleGroups === 0) ? 'block' : 'none';
                }
            };

            searchInput.addEventListener('input', filterMenu);

            if (clearBtn) {
                clearBtn.addEventListener('click', function () {
                    searchInput.value = '';
                    filterMenu();
                    searchInput.focus();
                });
            }

            document.addEventListener('keydown', function (e) {
                if ((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === 'k') {
                    e.preventDefault();
                    searchInput.focus();
                    searchInput.select();
                }
            });
        }
    })();
</script>