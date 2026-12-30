@php
    use Illuminate\Support\Facades\Route;
    use Illuminate\Support\Facades\DB;
    use Illuminate\Support\Facades\Schema;

    $adminUser = auth('admin')->user() ?? auth()->user();
    $adminName = $adminUser?->name ?? $adminUser?->username ?? 'Administrator';
    $adminRoleRaw = $adminUser?->role ?? 'Admin';
    $adminRoleLabel = ucwords(str_replace(['_', '-'], ' ', (string) $adminRoleRaw));
    $adminInitial = strtoupper(mb_substr((string) $adminName, 0, 1) ?: 'A');

    /*
    |--------------------------------------------------------------------------
    | SITE NAME & LOGO RESOLUTION (DB + Branding + Config + public/ Fallback)
    |--------------------------------------------------------------------------
    */
    $resolvedSiteName = $siteName ?? ($globalBranding['name'] ?? ($globalBranding['site_name'] ?? null));
    $resolvedRawLogo = $siteLogoUrl ?? ($globalBranding['logo_url'] ?? ($globalBranding['site_logo'] ?? ($siteLogo ?? null)));

    // Also accept common branding variable names used by admin layouts.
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
        } catch (\Throwable $e) {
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

    /*
    |--------------------------------------------------------------------------
    | CENTRAL MENU CONFIGURATION (FLAT URL STRUCTURE PRESERVED)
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
                    'badge'     => (int) ($pendingRequestsCount ?? 0),
                    'badgeType' => 'danger',
                    'children'  => [
                        ['label' => 'All Pending Requests',   'route' => 'admin.pending.all',           'url' => '/admin/pending/all'],
                        ['label' => 'Drive Offer Requests',   'route' => 'admin.pending.drive',         'url' => '/admin/pending/drive',         'badge' => (int) ($pendingDriveOfferCount ?? 0)],
                        ['label' => 'Flexiload Requests',     'route' => 'admin.pending.flexiload',     'url' => '/admin/pending/flexiload',     'badge' => (int) ($pendingRechargeCount ?? 0)],
                        ['label' => 'Internet Pack Requests', 'route' => 'admin.pending.internet',      'url' => '/admin/pending/internet'],
                        ['label' => 'Voice Pack Requests',    'route' => 'admin.pending.voice',         'url' => '/admin/pending/voice'],
                        ['label' => 'SMS Pack Requests',      'route' => 'admin.pending.sms',           'url' => '/admin/pending/sms'],
                        ['label' => 'Bill Payment Requests',  'route' => 'admin.pending.paybill',       'url' => '/admin/pending/paybill'],
                        ['label' => 'Registration Requests',  'route' => 'admin.pending.registrations', 'url' => '/admin/pending/registrations'],
                    ],
                ],
                [
                    'label'    => 'Recharge History',
                    'icon'     => '↺',
                    'theme'    => 'sky',
                    'children' => [
                        ['label' => 'All Recharge History',  'route' => 'admin.history.all',        'url' => '/admin/history/all'],
                        ['label' => 'Flexiload History',     'route' => 'admin.history.flexiload',  'url' => '/admin/history/flexiload'],
                        ['label' => 'Drive Offer History',   'route' => 'admin.history.drive',      'url' => '/admin/history/drive'],
                        ['label' => 'Internet Pack History', 'route' => 'admin.history.internet',   'url' => '/admin/history/internet'],
                        ['label' => 'Voice Pack History',    'route' => 'admin.history.voice',      'url' => '/admin/history/voice'],
                        ['label' => 'SMS Pack History',      'route' => 'admin.history.sms',        'url' => '/admin/history/sms'],
                        ['label' => 'Successful History',    'route' => 'admin.history.successful', 'url' => '/admin/history/successful'],
                        ['label' => 'Pending History',       'route' => 'admin.history.pending',    'url' => '/admin/history/pending'],
                        ['label' => 'Cancelled History',     'route' => 'admin.history.cancelled',  'url' => '/admin/history/cancelled'],
                    ],
                ],
                [
                    'label'    => 'Telecom Management',
                    'icon'     => '◇',
                    'theme'    => 'violet',
                    'children' => [
                        ['label' => 'Mobile Operators',      'routes' => ['admin.operators.index', 'operators.index'],   'url' => '/admin/operators',         'match' => 'admin/operators*'],
                        ['label' => 'Drive Offers',          'routes' => ['admin.drive.index', 'admin.offers.drive'],    'url' => '/admin/drive',             'match' => 'admin/drive*'],
                        ['label' => 'Regular Offers',        'routes' => ['admin.regular.index', 'admin.offers.regular'],'url' => '/admin/regular',           'match' => 'admin/regular*'],
                        ['label' => 'Internet Packages',     'routes' => ['admin.internet.index', 'internet.index'],     'url' => '/admin/internet-packages', 'match' => 'admin/internet-packages*'],
                        ['label' => 'Minute & Bundle Packs', 'routes' => ['admin.voice.index', 'voice.index'],           'url' => '/admin/voice-packages',    'match' => 'admin/voice-packages*'],
                        ['label' => 'SMS Packages',          'routes' => ['admin.sms.index', 'sms.index'],               'url' => '/admin/sms-packages',      'match' => 'admin/sms-packages*'],
                        ['label' => 'Offer Categories',      'routes' => ['admin.categories.index', 'categories.index'], 'url' => '/admin/offer-categories',  'match' => 'admin/offer-categories*'],
                    ],
                ],
                [
                    'label'    => 'Banking & Billpay',
                    'icon'     => '▤',
                    'theme'    => 'teal',
                    'children' => [
                        ['label' => 'Auto Add Money',        'route' => 'admin.auto-add-money.index', 'url' => '/admin/auto-add-money'],
                        ['label' => 'Payment Gateways',      'route' => 'admin.gateway.all',          'url' => '/admin/gateway/all'],
                        ['label' => 'Bill Payment Requests', 'route' => 'admin.pending.paybill',      'url' => '/admin/pending/paybill'],
                    ],
                ],
                [
                    'label'     => 'Balance & Payments',
                    'icon'      => '▣',
                    'theme'     => 'indigo',
                    'badge'     => (int) ($pendingAddMoneyCount ?? 0),
                    'badgeType' => 'danger',
                    'children'  => [
                        ['label' => 'Pending Add Money', 'route' => 'admin.add-money.pending',     'url' => '/admin/add-money/pending', 'badge' => (int) ($pendingAddMoneyCount ?? 0)],
                        ['label' => 'All Add Money',     'route' => 'admin.add-money.all',         'url' => '/admin/add-money/all'],
                        ['label' => 'Payment History',   'route' => 'admin.payment-history.index', 'url' => '/admin/payment-history'],
                        ['label' => 'Gateway Setup',     'route' => 'admin.gateway.all',           'url' => '/admin/gateway/all'],
                    ],
                ],
                [
                    'label'    => 'Users & Resellers',
                    'icon'     => '♙',
                    'theme'    => 'cyan',
                    'children' => [
                        ['label' => 'All Resellers',   'route' => 'admin.resellers.all',         'url' => '/admin/resellers/all'],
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
                        ['label' => 'SMS Inbox',         'route' => 'admin.messages.all',       'url' => '/admin/messages/all'],
                        ['label' => 'Flexiload SMS',     'route' => 'admin.messages.flexiload', 'url' => '/admin/messages/flexiload'],
                        ['label' => 'Internet Pack SMS', 'route' => 'admin.messages.internet',  'url' => '/admin/messages/internet'],
                        ['label' => 'Voice Pack SMS',    'route' => 'admin.messages.voice',     'url' => '/admin/messages/voice'],
                        ['label' => 'SMS Pack SMS',      'route' => 'admin.messages.sms',       'url' => '/admin/messages/sms'],
                        ['label' => 'Duplicate SMS',     'route' => 'admin.messages.duplicate', 'url' => '/admin/messages/duplicate'],
                    ],
                ],
                [
                    'label'    => 'Reports',
                    'icon'     => '▥',
                    'theme'    => 'rose',
                    'children' => [
                        ['label' => 'Daily Sales',      'route' => 'admin.reports.daily',            'url' => '/admin/reports/daily'],
                        ['label' => 'Monthly Sales',    'route' => 'admin.reports.monthly',          'url' => '/admin/reports/monthly'],
                        ['label' => 'Operator Wise',    'route' => 'admin.reports.operator',         'url' => '/admin/reports/operator'],
                        ['label' => 'Reseller Wise',    'route' => 'admin.reports.reseller',         'url' => '/admin/reports/reseller'],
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
                          ['label' => 'Dashboard Icons',    'route' => 'admin.dashboard-icons.index',
                              'url'   => '/admin/dashboard-icons', ],
                          [
                           'label' => 'Icon Categories',
                           'route' => 'admin.dashboard-icons.categories',
                           'url'   => '/admin/dashboard-icons/categories',
                           ],
                          [
                           'label' => 'Dashboard Banners',
                           'route' => 'admin.dashboard-icons.banners',
                           'url'   => '/admin/dashboard-icons/banners',
                            ],
                          [
                           'label' => 'Display Settings',
                           'route' => 'admin.dashboard-icons.settings',
                            'url'   => '/admin/dashboard-icons/settings',
                              ],
                        ],
                    ],
                
                
                [
              
                     'label'    => 'Tools',
                     'icon'     => '✣',
                     'theme'    => 'fuchsia',
                     'children' => [
                        ['label' => 'Branding',    'route' => 'admin.tools.branding','url'   => '/admin/tools/branding',],
                        ['label' => 'Reseller Notice','route' => 'admin.reseller-notice','url'   => '/admin/reseller-notice',],
                        ['label' => 'Login Notice','route' => 'admin.login-notice','url'   => '/admin/login-notice',],
                        ['label' => 'App Banners','route' => 'admin.tools.banners','url'   => '/admin/tools/banners',],
                        ['label' => 'Device Logs','route' => 'admin.tools.device-logs','url'   => '/admin/tools/device-logs',],
                   ],
                ],

                [
                    'label'    => 'Global Settings',
                    'icon'     => '◎',
                    'theme'    => 'teal',
                    'children' => [
                        ['label' => 'General Settings',  'route' => 'admin.settings.general',        'url' => '/admin/settings/general'],
                        ['label' => 'Website & Social',  'route' => 'admin.settings.website',        'url' => '/admin/settings/website'],
                        ['label' => 'Service Control',   'route' => 'admin.global.service-control',  'url' => '/admin/global/service-control'],
                        ['label' => 'App Version',       'route' => 'admin.global.app-version',      'url' => '/admin/global/app-version'],
                        ['label' => 'Maintenance Mode',  'route' => 'admin.global.maintenance',      'url' => '/admin/global/maintenance'],
                        ['label' => 'SMS Gateway',       'route' => 'admin.settings.sms-gateway',    'url' => '/admin/settings/sms-gateway'],
                        ['label' => 'Notifications',     'route' => 'admin.settings.notifications',  'url' => '/admin/settings/notifications'],
                        ['label' => 'Security Settings', 'route' => 'admin.settings.security',       'url' => '/admin/settings/security'],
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
                if (!empty($r)) $names[] = $r;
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
                } catch (\Throwable $e) {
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
    <!-- Site Logo & Site Name Banner -->
    <div class="side-brand-card">
        <div class="side-brand-logo-box">
            @if(!empty($sidebarLogoSrc))
                <img
                    src="{{ $sidebarLogoSrc }}"
                    alt="{{ $siteTitle }} Logo"
                    onerror="this.style.display='none';this.nextElementSibling.style.display='grid';"
                >
                <span class="side-brand-fallback" style="display:none;">{{ strtoupper(mb_substr($siteTitle, 0, 1) ?: 'T') }}</span>
            @else
                <span class="side-brand-fallback">{{ strtoupper(mb_substr($siteTitle, 0, 1) ?: 'T') }}</span>
            @endif
        </div>
        <div class="side-brand-meta">
            <div class="side-brand-title" title="{{ $siteTitle }}">{{ $siteTitle }}</div>
            <div class="side-brand-sub">ADMIN CONTROL PANEL</div>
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

    <!-- Live Menu Search -->
    <div class="side-search side-search--pro">
        <div class="side-search-wrap">
            <span class="side-search-icon" aria-hidden="true">&#128269;</span>
            <input
                type="search"
                id="sidebarSearch"
                placeholder="মেনু খুঁজুন (যেমন: Operator, Drive)..."
                autocomplete="off"
                aria-label="Search sidebar menu"
            >
            <button type="button" id="sidebarSearchClear" class="side-search-clear" title="Clear" aria-label="Clear search">&times;</button>
        </div>
    </div>

    <!-- Menu Groups -->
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
                           role="button"
                           aria-expanded="{{ $parentActive ? 'true' : 'false' }}">
                            <span class="nav-label">
                                <span class="nav-icon-box">{{ $item['icon'] ?? '•' }}</span>
                                <span class="nav-text">{{ $item['label'] }}</span>
                            </span>
                            <span class="nav-meta">
                                @if($groupBadge > 0)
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
                                @endphp
                                <li data-nav-subitem>
                                    <a class="submenu-link {{ $childActive ? 'active' : '' }}" href="{{ $childHref }}">
                                        <span class="submenu-dot" aria-hidden="true"></span>
                                        <span class="submenu-text">{{ $child['label'] }}</span>
                                        @if($childBadge > 0)
                                            <span class="nav-badge nav-badge--danger">{{ $childBadge > 99 ? '99+' : $childBadge }}</span>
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

        <li class="nav-caption">ACCOUNT</li>
        <li class="nav-item theme-rose" data-nav-group>
            @if(Route::has('admin.logout'))
                <form method="POST" action="{{ route('admin.logout') }}" class="logout-form">
                    @csrf
                    <button type="submit" class="logout-btn">
                        <span class="nav-label">
                            <span class="nav-icon-box logout-icon">&#10162;</span>
                            <span class="nav-text">Logout</span>
                        </span>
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
                    </button>
                </form>
            @else
                <a class="logout-btn" href="{{ url('/admin/logout') }}">
                    <span class="nav-label">
                        <span class="nav-icon-box logout-icon">&#10162;</span>
                        <span class="nav-text">Logout</span>
                    </span>
                </a>
            @endif
        </li>
    </ul>

    <div class="side-empty-msg" id="sidebarEmptyMsg" style="display:none;">
        কোনো মেনু পাওয়া যায়নি
    </div>
</aside>

<style>
    .admin-sidebar.admin-sidebar--pro {
        width: 278px;
        background: linear-gradient(180deg, #0b0f1c 0%, #13182b 52%, #0a0e1a 100%);
        color: #dbe2f0;
        border-right: 1px solid rgba(255, 255, 255, 0.08);
        box-shadow: 8px 0 32px rgba(5, 8, 20, 0.42);
        scrollbar-width: thin;
        scrollbar-color: rgba(255, 255, 255, 0.18) transparent;
    }
    .admin-sidebar.admin-sidebar--pro::-webkit-scrollbar { width: 5px; }
    .admin-sidebar.admin-sidebar--pro::-webkit-scrollbar-thumb {
        background: rgba(255, 255, 255, 0.18);
        border-radius: 999px;
    }

    /* Per-Menu Distinct Professional Color Tokens */
    .nav-item.theme-emerald { --m-accent: #10b981; --m-soft: rgba(16, 185, 129, 0.18); --m-grad: linear-gradient(135deg, rgba(16,185,129,0.28), rgba(5,150,105,0.16)); --m-text: #6ee7b7; }
    .nav-item.theme-amber   { --m-accent: #f59e0b; --m-soft: rgba(245, 158, 11, 0.18); --m-grad: linear-gradient(135deg, rgba(245,158,11,0.28), rgba(217,119,6,0.16));  --m-text: #fcd34d; }
    .nav-item.theme-sky     { --m-accent: #0ea5e9; --m-soft: rgba(14, 165, 233, 0.18); --m-grad: linear-gradient(135deg, rgba(14,165,233,0.28), rgba(2,132,199,0.16));  --m-text: #7dd3fc; }
    .nav-item.theme-violet  { --m-accent: #8b5cf6; --m-soft: rgba(139, 92, 246, 0.20); --m-grad: linear-gradient(135deg, rgba(139,92,246,0.30), rgba(109,40,217,0.18)); --m-text: #c4b5fd; }
    .nav-item.theme-teal    { --m-accent: #14b8a6; --m-soft: rgba(20, 184, 166, 0.18); --m-grad: linear-gradient(135deg, rgba(20,184,166,0.28), rgba(13,148,136,0.16)); --m-text: #5eead4; }
    .nav-item.theme-indigo  { --m-accent: #6366f1; --m-soft: rgba(99, 102, 241, 0.20); --m-grad: linear-gradient(135deg, rgba(99,102,241,0.30), rgba(79,70,229,0.18));  --m-text: #a5b4fc; }
    .nav-item.theme-cyan    { --m-accent: #06b6d4; --m-soft: rgba(6, 182, 212, 0.18);  --m-grad: linear-gradient(135deg, rgba(6,182,212,0.28), rgba(8,145,178,0.16));   --m-text: #67e8f9; }
    .nav-item.theme-blue    { --m-accent: #3b82f6; --m-soft: rgba(59, 130, 246, 0.20); --m-grad: linear-gradient(135deg, rgba(59,130,246,0.30), rgba(37,99,235,0.18));  --m-text: #93c5fd; }
    .nav-item.theme-rose    { --m-accent: #f43f5e; --m-soft: rgba(244, 63, 94, 0.18);  --m-grad: linear-gradient(135deg, rgba(244,63,94,0.28), rgba(225,29,72,0.16));   --m-text: #fda4af; }
    .nav-item.theme-orange  { --m-accent: #f97316; --m-soft: rgba(249, 115, 22, 0.18); --m-grad: linear-gradient(135deg, rgba(249,115,22,0.28), rgba(234,88,12,0.16));  --m-text: #fdba74; }
    .nav-item.theme-fuchsia { --m-accent: #d946ef; --m-soft: rgba(217, 70, 239, 0.18); --m-grad: linear-gradient(135deg, rgba(217,70,239,0.28), rgba(192,38,211,0.16)); --m-text: #f0abfc; }

    /* Brand Card */
    .side-brand-card {
        min-height: 82px;
        padding: 14px 13px;
        display: flex;
        align-items: center;
        gap: 11px;
        border-bottom: 1px solid rgba(255, 255, 255, 0.08);
        background: linear-gradient(135deg, rgba(16, 185, 129, 0.16) 0%, rgba(11, 15, 28, 0.5) 100%);
    }
    /* One consistent logo slot: no duplicate/fake logo is rendered beside the image. */
    .side-brand-logo-box {
        width: 48px;
        height: 48px;
        border-radius: 13px;
        background: #ffffff;
        padding: 4px;
        display: grid;
        place-items: center;
        flex: 0 0 48px;
        box-shadow: 0 5px 14px rgba(0, 0, 0, 0.25);
        border: 2px solid rgba(16, 185, 129, 0.5);
        overflow: hidden;
    }
    .side-brand-logo-box img { width: 100%; height: 100%; object-fit: contain; display: block; }
    .side-brand-fallback {
        width: 100%; height: 100%; border-radius: 10px;
        background: linear-gradient(135deg, #078b58, #10b981);
        color: #ffffff; font-size: 21px; font-weight: 900; display: grid; place-items: center;
    }
    .side-brand-meta { min-width: 0; flex: 1 1 auto; }
    .side-brand-title { font-size: 14px; font-weight: 850; color: #ffffff; line-height: 1.3; letter-spacing: 0.15px; white-space: normal; overflow-wrap: anywhere; display: -webkit-box; -webkit-line-clamp: 2; -webkit-box-orient: vertical; overflow: hidden; }
    .side-brand-sub { font-size: 9px; font-weight: 750; letter-spacing: 0.75px; color: #34d399; margin-top: 4px; white-space: nowrap; }
    .side-close-mobile {
        display: none;
        width: 30px;
        height: 30px;
        border-radius: 8px;
        border: 1px solid rgba(255, 255, 255, 0.15);
        background: rgba(255, 255, 255, 0.08);
        color: #e2e8f0;
        font-size: 19px;
        line-height: 1;
        cursor: pointer;
        flex-shrink: 0;
    }
    @media (max-width: 900px) {
        .side-close-mobile { display: inline-grid; place-items: center; }
    }

    /* Admin Profile Card */
    .admin-profile.admin-profile--pro {
        padding: 14px 16px;
        border-bottom: 1px solid rgba(255, 255, 255, 0.08);
        background: rgba(255, 255, 255, 0.025);
        display: flex;
        align-items: center;
        gap: 12px;
    }
    .avatar.avatar--pro {
        width: 46px; height: 46px; border-radius: 13px;
        background: linear-gradient(135deg, #078b58 0%, #10b981 100%);
        color: #ffffff; font-weight: 900; font-size: 18px; display: grid; place-items: center; flex-shrink: 0;
        box-shadow: 0 5px 14px rgba(16, 185, 129, 0.32);
        border: 2px solid rgba(255, 255, 255, 0.2);
    }
    .profile-info { min-width: 0; flex: 1; }
    .profile-name { font-weight: 800; font-size: 14.5px; color: #ffffff; line-height: 1.3; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
    .profile-role { display: inline-flex; align-items: center; gap: 6px; font-size: 11.5px; font-weight: 700; color: #34d399; margin-top: 3px; }
    .status-dot { width: 8px; height: 8px; border-radius: 50%; background: #10b981; box-shadow: 0 0 0 3px rgba(16, 185, 129, 0.22); }

    /* Live Search Input */
    .side-search.side-search--pro { padding: 12px 14px 6px; }
    .side-search-wrap { position: relative; display: flex; align-items: center; }
    .side-search-icon { position: absolute; left: 11px; font-size: 13px; color: #94a3b8; pointer-events: none; }
    .side-search.side-search--pro input {
        width: 100%; padding: 9.5px 30px 9.5px 32px; border-radius: 10px;
        border: 1px solid rgba(255, 255, 255, 0.13); background: rgba(255, 255, 255, 0.06);
        color: #f8fafc; font-size: 13px; outline: none;
        transition: border-color 0.15s ease, background 0.15s ease;
    }
    .side-search.side-search--pro input::placeholder { color: #8c96ab; }
    .side-search.side-search--pro input:focus { border-color: #10b981; background: rgba(255, 255, 255, 0.11); }
    .side-search-clear { display: none; position: absolute; right: 9px; border: 0; background: transparent; color: #94a3b8; font-size: 17px; line-height: 1; cursor: pointer; padding: 0 4px; }
    .side-search-clear:hover { color: #fff; }

    /* Menu Items */
    .side-nav.side-nav--pro { list-style: none; margin: 0; padding: 4px 11px 36px; }
    .side-nav.side-nav--pro .nav-caption { padding: 16px 12px 7px; color: #828ca6; font-size: 10.5px; font-weight: 800; letter-spacing: 1.1px; text-transform: uppercase; }
    .side-nav.side-nav--pro .nav-item { margin: 4px 0; border-radius: 11px; transition: background 0.18s ease; }

    .side-nav.side-nav--pro .nav-parent,
    .side-nav.side-nav--pro .nav-single {
        display: flex; align-items: center; justify-content: space-between; gap: 9px;
        padding: 11px 12px; border-radius: 11px; color: #e2e8f0; font-size: 14px; font-weight: 600;
        border-left: 3.5px solid transparent; cursor: pointer; transition: all 0.16s ease;
    }
    .side-nav.side-nav--pro .nav-parent:hover,
    .side-nav.side-nav--pro .nav-single:hover { background: var(--m-soft, rgba(255, 255, 255, 0.08)); color: #ffffff; }

    .nav-item.open > .nav-parent,
    .nav-item.is-selected-group > .nav-parent,
    .side-nav.side-nav--pro .nav-single.active,
    .side-nav.side-nav--pro .nav-parent.is-parent-active {
        background: var(--m-grad, rgba(16, 185, 129, 0.22));
        color: #ffffff; font-weight: 800; border-left-color: var(--m-accent, #10b981);
        box-shadow: 0 4px 14px rgba(0, 0, 0, 0.25);
    }

    .nav-label { display: flex; align-items: center; gap: 11px; min-width: 0; }
    .nav-icon-box {
        width: 32px; height: 32px; border-radius: 9px;
        background: var(--m-soft, rgba(255, 255, 255, 0.08)); color: var(--m-text, #cbd5e1);
        border: 1px solid rgba(255, 255, 255, 0.08); font-size: 16px; font-weight: 700;
        display: inline-grid; place-items: center; flex-shrink: 0; transition: all 0.16s ease;
    }
    .nav-item.open > .nav-parent .nav-icon-box,
    .nav-item.is-selected-group > .nav-parent .nav-icon-box,
    .side-nav.side-nav--pro .nav-single.active .nav-icon-box,
    .side-nav.side-nav--pro .nav-parent:hover .nav-icon-box,
    .side-nav.side-nav--pro .nav-single:hover .nav-icon-box {
        background: var(--m-accent, #10b981); color: #ffffff; border-color: transparent;
        box-shadow: 0 3px 10px rgba(0, 0, 0, 0.28);
    }
    .nav-text { white-space: nowrap; overflow: hidden; text-overflow: ellipsis; letter-spacing: 0.1px; }
    .nav-meta { display: inline-flex; align-items: center; gap: 6px; flex-shrink: 0; }
    .nav-badge { min-width: 20px; height: 19px; padding: 0 6px; border-radius: 999px; font-size: 11px; font-weight: 800; display: inline-flex; align-items: center; justify-content: center; }
    .nav-badge--danger { background: #ef4444; color: #ffffff; }
    .nav-badge--ok { background: #10b981; color: #052e16; }

    .chevron { font-size: 15px; font-weight: 800; color: #94a3b8; transition: transform 0.2s ease, color 0.15s ease; }
    .has-submenu.open > .nav-parent .chevron { transform: rotate(-90deg); color: var(--m-text, #34d399); }

    /* Submenu opens strictly BELOW parent item */
    .side-nav.side-nav--pro .has-submenu > .submenu.submenu--below {
        position: static !important;
        top: auto !important;
        left: auto !important;
        right: auto !important;
        float: none !important;
        width: auto !important;
        display: none;
        list-style: none;
        margin: 4px 0 8px 22px;
        padding: 4px 4px 4px 14px;
        border-left: 2px solid var(--m-accent, rgba(255, 255, 255, 0.22));
        background: transparent;
        box-shadow: none;
    }
    .side-nav.side-nav--pro .has-submenu.open > .submenu.submenu--below {
        display: block !important;
    }

    .submenu-link {
        display: flex; align-items: center; justify-content: space-between; gap: 9px;
        padding: 8.5px 11px; margin: 2px 0; border-radius: 8px; font-size: 13.2px; font-weight: 500;
        color: #c2cadc; transition: all 0.14s ease;
    }
    .submenu-link:hover { background: var(--m-soft, rgba(255, 255, 255, 0.08)); color: #ffffff; padding-left: 14px; }
    .submenu-link.active { background: var(--m-accent, #10b981); color: #ffffff; font-weight: 800; box-shadow: 0 3px 10px rgba(0, 0, 0, 0.25); }
    .submenu-dot { width: 6px; height: 6px; border-radius: 50%; background: var(--m-accent, #94a3b8); flex-shrink: 0; }
    .submenu-link.active .submenu-dot { background: #ffffff; }
    .submenu-text { flex: 1; min-width: 0; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }

    /* Logout Button */
    .logout-form { margin: 0; }
    .logout-btn {
        width: 100%; border: 1px solid rgba(248, 113, 113, 0.28); background: rgba(239, 68, 68, 0.1);
        color: #fca5a5; padding: 11px 12px; border-radius: 11px; font-size: 14px; font-weight: 700;
        display: flex; align-items: center; justify-content: space-between; cursor: pointer; text-align: left;
        transition: all 0.15s ease;
    }
    .logout-btn:hover { background: #ef4444; color: #ffffff; border-color: #ef4444; }
    .logout-icon { background: rgba(239, 68, 68, 0.22); color: #fca5a5; }
    .logout-btn:hover .logout-icon { background: rgba(255, 255, 255, 0.2); color: #ffffff; }

    .side-empty-msg { padding: 18px 16px; text-align: center; font-size: 13px; color: #94a3b8; }
</style>

<script>
    (function () {
        const sidebar = document.getElementById('adminSidebar');
        if (!sidebar) return;

        // Close button inside mobile drawer
        sidebar.querySelectorAll('[data-sidebar-close]').forEach(function (closeBtn) {
            closeBtn.addEventListener('click', function () {
                sidebar.classList.remove('is-open', 'open');
                const backdrop = document.getElementById('adminSidebarBackdrop') || document.getElementById('offerSidebarBackdrop');
                if (backdrop) backdrop.classList.remove('show');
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

        // Live sidebar search
        const searchInput = document.getElementById('sidebarSearch');
        const clearBtn = document.getElementById('sidebarSearchClear');
        const emptyMsg = document.getElementById('sidebarEmptyMsg');

        if (searchInput) {
            const filterMenu = function () {
                const query = searchInput.value.trim().toLowerCase();
                if (clearBtn) {
                    clearBtn.style.display = query ? 'block' : 'none';
                }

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
        }
    })();
</script>
