@php
    $user = auth()->user();

    // Helper: Normalize image path from DB (storage/..., public/..., uploads/..., or full URL)
    $normalizeStorageUrl = function (?string $raw): ?string {
        $val = trim((string) ($raw ?? ''));
        if ($val === '') {
            return null;
        }
        if (\Illuminate\Support\Str::startsWith($val, ['https://', 'http://', 'data:image/'])) {
            return $val;
        }
        $clean = ltrim($val, '/');

        if (\Illuminate\Support\Str::startsWith($clean, ['public/', 'uploads/', 'images/', 'assets/'])) {
            $withoutPublic = preg_replace('#^public/#', '', $clean);
            if (\Illuminate\Support\Facades\File::exists(public_path($withoutPublic))) {
                return asset($withoutPublic);
            }
        }

        $cleanStorage = preg_replace('#^(public/|storage/)#', '', $clean);
        if (\Illuminate\Support\Facades\File::exists(public_path('storage/' . $cleanStorage))) {
            return asset('storage/' . $cleanStorage);
        }
        if (\Illuminate\Support\Facades\File::exists(public_path($cleanStorage))) {
            return asset($cleanStorage);
        }
        return url('storage/' . $cleanStorage);
    };

    // Helper: Resolve URL from route name, target URL, or folder/view fallback
    $resolveFolderViewOrRoute = function (string $routeName, string $folderName, string $fallbackPath) {
        $bladeCandidates = [
            'user.' . $folderName . '.index',
            'user.' . \Illuminate\Support\Str::kebab($folderName) . '.index',
            'user.' . strtolower($folderName) . '.index',
        ];
        foreach ($bladeCandidates as $viewName) {
            if (\Illuminate\Support\Facades\View::exists($viewName)) {
                return url($fallbackPath);
            }
        }
        return \Illuminate\Support\Facades\Route::has($routeName)
            ? route($routeName)
            : url($fallbackPath);
    };

    $resolveSiteSettingLink = function (array $keys, string $fallbackUrl) use (&$siteSettings): string {
        foreach ($keys as $k) {
            if (!empty($siteSettings[$k]) && trim((string) $siteSettings[$k]) !== '') {
                return trim((string) $siteSettings[$k]);
            }
        }
        return $fallbackUrl;
    };

    // Site settings (Company Logo & Company Name shown on LEFT side of header)
    $siteSettings = \Illuminate\Support\Facades\Schema::hasTable('site_settings')
        ? \Illuminate\Support\Facades\DB::table('site_settings')->pluck('setting_value', 'setting_key')
        : collect();

    $siteName = trim((string) (
        $siteSettings['site_name']
        ?? $siteSettings['company_name']
        ?? $siteSettings['app_name']
        ?? 'Telecom Server Pro'
    ));

    $rawLogo = trim((string) (
        $siteSettings['site_logo']
        ?? $siteSettings['logo']
        ?? $siteSettings['company_logo']
        ?? $siteSettings['app_logo']
        ?? $siteSettings['header_logo']
        ?? ''
    ));
    $siteLogoUrl = $normalizeStorageUrl($rawLogo);

    if (!$siteLogoUrl && \Illuminate\Support\Facades\File::isDirectory(public_path('storage'))) {
        foreach (['storage/logos', 'storage/logo', 'storage/settings', 'images', 'uploads'] as $dir) {
            if (\Illuminate\Support\Facades\File::isDirectory(public_path($dir))) {
                $files = \Illuminate\Support\Facades\File::files(public_path($dir));
                foreach ($files as $f) {
                    $fname = strtolower($f->getFilename());
                    if (str_contains($fname, 'logo') || str_contains($fname, 'site') || str_contains($fname, 'brand')) {
                        $siteLogoUrl = asset($dir . '/' . $f->getFilename());
                        break 2;
                    }
                }
            }
        }
    }

    // User profile photo (shown on RIGHT side of header; fallback to clean default user icon when not set)
    $rawUserAvatar = trim((string) (
        $user->avatar
        ?? $user->profile_photo_path
        ?? $user->profile_photo
        ?? $user->photo
        ?? $user->image
        ?? ''
    ));
    $userAvatarUrl = $normalizeStorageUrl($rawUserAvatar);

    // Balances & Reseller Level
    $mainBalance  = (float) ($user->balance ?? 0);
    $driveBalance = (float) ($user->drive_balance ?? 0);
    $bankBalance  = (float) ($user->bank_balance ?? 0);

    $allLevels = \Illuminate\Support\Facades\Schema::hasTable('reseller_levels')
        ? \Illuminate\Support\Facades\DB::table('reseller_levels')
            ->orderBy('registration_fee', 'asc')
            ->orderBy('id', 'asc')
            ->get()
        : collect();

    $currentLevelId  = $user->reseller_level_id ?? ($allLevels->first()->id ?? null);
    $currentLevelObj = $allLevels->firstWhere('id', $currentLevelId) ?? $allLevels->first();
    $levelName       = strtoupper((string) ($currentLevelObj->name ?? 'RESELLER'));
    $currentLevelFee = (float) ($currentLevelObj->registration_fee ?? 0);

    $displayAccountName = trim((string) ($user->username ?? '')) !== ''
        ? (string) $user->username
        : (trim((string) ($user->name ?? '')) !== '' ? (string) $user->name : (string) ($user->phone ?? 'User'));

    $gateways = \Illuminate\Support\Facades\Schema::hasTable('payment_gateways')
        ? \Illuminate\Support\Facades\DB::table('payment_gateways')->where('status', 1)->orderBy('id', 'asc')->get()
        : collect();

    $personalNumbers = \Illuminate\Support\Facades\Schema::hasTable('personal_payment_numbers')
        ? \Illuminate\Support\Facades\DB::table('personal_payment_numbers')->where('status', 1)->orderBy('id', 'asc')->get()
        : collect();

    // Load Admin-managed Dashboard Icons (overrides for built-in tiles + custom/extra icons)
    $adminOverridesByKey = [];
    $extraAdminIcons = collect();
    $allAdminServiceIcons = collect();

    if (\Illuminate\Support\Facades\Schema::hasTable('dashboard_icons')) {
        $hasCategoriesTable = \Illuminate\Support\Facades\Schema::hasTable('dashboard_icon_categories');
        $query = \Illuminate\Support\Facades\DB::table('dashboard_icons');
        if ($hasCategoriesTable) {
            $query->leftJoin('dashboard_icon_categories', 'dashboard_icon_categories.id', '=', 'dashboard_icons.category_id')
                  ->select('dashboard_icons.*', 'dashboard_icon_categories.name as category_name', 'dashboard_icon_categories.sort_order as cat_sort');
        } else {
            $query->select('dashboard_icons.*', \Illuminate\Support\Facades\DB::raw("'' as category_name"), \Illuminate\Support\Facades\DB::raw("0 as cat_sort"));
        }

        if (\Illuminate\Support\Facades\Schema::hasColumn('dashboard_icons', 'is_active')) {
            $query->where('dashboard_icons.is_active', 1);
        }

        $query->orderBy('cat_sort', 'asc')
              ->orderBy('dashboard_icons.sort_order', 'asc')
              ->orderBy('dashboard_icons.id', 'asc');

        $rawAdminIcons = $query->get()->map(function ($item) use ($normalizeStorageUrl) {
            $href = null;
            $routeName = trim((string) ($item->route_name ?? ''));
            $targetUrl = trim((string) ($item->target_url ?? ''));

            if ($routeName !== '' && \Illuminate\Support\Facades\Route::has($routeName)) {
                $href = route($routeName);
            } elseif ($targetUrl !== '') {
                if (
                    \Illuminate\Support\Str::startsWith($targetUrl, ['https://', 'http://', '/'])
                    && !\Illuminate\Support\Str::startsWith($targetUrl, ['//'])
                ) {
                    $href = $targetUrl;
                }
            }

            $rawImg = trim((string) ($item->image_path ?? $item->image ?? $item->icon_image ?? ''));
            $imgUrl = $normalizeStorageUrl($rawImg);

            $title = trim((string) ($item->title ?? $item->name ?? 'Service'));
            $from = trim((string) ($item->gradient_start ?? $item->background_color ?? '')) ?: '#2563eb';
            $to = trim((string) ($item->gradient_end ?? $item->icon_color ?? '')) ?: '#38bdf8';

            $item->title = $title;
            $item->resolved_href = $href;
            $item->resolved_image_url = $imgUrl;
            $item->is_image_icon = (($item->icon_type ?? 'fontawesome') === 'image' && !empty($imgUrl)) || (!empty($imgUrl) && empty($item->icon_class));
            $item->open_new_tab = (bool) ($item->open_in_new_tab ?? false) || (($item->target_type ?? 'internal') === 'external');
            $item->matched_builtin = false;
            $item->from_color = $from;
            $item->to_color = $to;
            $item->glow_color = 'rgba(37, 99, 235, 0.38)';
            return $item;
        });

        $knownKeysMap = [
            'add-balance' => ['add balance', 'add money', 'add-balance', 'add-money', 'user.add-money'],
            'send-money'  => ['send money', 'send-money', 'user.send-money'],
            'add-user'    => ['add user', 'add-user', 'user.add-user'],
            'my-users'    => ['my users', 'my-users', 'users', 'user.users'],
            'flexiload'   => ['flexiload', 'recharge', 'user.flexiload'],
            'drive-pack'  => ['drive pack', 'drive-pack', 'drive', 'user.drive-pack'],
            'history'     => ['history', 'user.history'],
            'regular-pack'=> ['regular pack', 'regular-pack', 'regular', 'user.regular-pack'],
            'bkash'       => ['bkash', 'bKash', 'user.bkash'],
            'nagad'       => ['nagad', 'user.nagad'],
            'rocket'      => ['rocket', 'user.rocket'],
            'pay-bill'    => ['pay bill', 'pay-bill', 'user.pay-bill'],
            'whatsapp'    => ['whatsapp'],
            'telegram'    => ['telegram'],
            'youtube'     => ['youtube'],
            'shopping'    => ['shopping', 'shop', 'user.shop'],
            'password'    => ['password', 'user.security.password'],
            'pin'         => ['pin', 'user.security.pin'],
            'device-lock' => ['device lock', 'device-lock', 'device', 'user.security.device'],
            'two-step'    => ['two-step', 'two step', '2fa', 'user.security.two-step'],
            'support'     => ['support', 'user.support'],
            'profile'     => ['profile', 'user.profile'],
            'notice'      => ['notice', 'notices'],
            'logout'      => ['logout', 'user.logout'],
        ];

        $showOnDashCol = \Illuminate\Support\Facades\Schema::hasColumn('dashboard_icons', 'show_on_dashboard');

        foreach ($rawAdminIcons as $iconObj) {
            $allAdminServiceIcons->push([
                'title'      => $iconObj->title,
                'category'   => trim((string) ($iconObj->category_name ?? '')) !== '' ? trim((string) $iconObj->category_name) : 'All Services',
                'icon_class' => $iconObj->icon_class ?: 'fa-solid fa-cube',
                'image_url'  => $iconObj->is_image_icon ? $iconObj->resolved_image_url : null,
                'href'       => $iconObj->resolved_href ?: '#',
                'external'   => (bool) $iconObj->open_new_tab,
                'from'       => $iconObj->from_color,
                'to'         => $iconObj->to_color,
                'glow'       => $iconObj->glow_color,
            ]);

            $showOnDash = !$showOnDashCol || ((int) ($iconObj->show_on_dashboard ?? 1) === 1);
            if (!$showOnDash) {
                continue;
            }

            $candidates = array_filter([
                strtolower(trim((string) ($iconObj->slug ?? ''))),
                strtolower(trim((string) ($iconObj->key ?? ''))),
                strtolower(trim((string) ($iconObj->route_name ?? ''))),
                strtolower(trim((string) ($iconObj->title ?? ''))),
                strtolower(trim((string) ($iconObj->name ?? ''))),
            ]);

            $matchedSlot = null;
            foreach ($knownKeysMap as $slotKey => $aliases) {
                foreach ($candidates as $cand) {
                    if ($cand !== '' && in_array($cand, $aliases, true)) {
                        $matchedSlot = $slotKey;
                        break 2;
                    }
                }
            }

            if ($matchedSlot !== null) {
                $adminOverridesByKey[$matchedSlot] = $iconObj;
                $iconObj->matched_builtin = true;
            } else {
                $extraAdminIcons->push($iconObj);
            }
        }
    }

    $applyIconOverride = function (array $defaultTile, string $slotKey) use ($adminOverridesByKey): array {
        $ov = $adminOverridesByKey[$slotKey] ?? null;
        if (!$ov) {
            return $defaultTile;
        }
        $title = trim((string) ($ov->title ?? $ov->name ?? ''));
        $iconClass = trim((string) ($ov->icon_class ?? ''));
        $from = trim((string) ($ov->gradient_start ?? $ov->background_color ?? ''));
        $to = trim((string) ($ov->gradient_end ?? $ov->icon_color ?? ''));

        if ($title !== '') {
            $defaultTile['label'] = $title;
        }
        if ($iconClass !== '') {
            $defaultTile['icon'] = $iconClass;
        }
        if ($from !== '') {
            $defaultTile['from'] = $from;
        }
        if ($to !== '') {
            $defaultTile['to'] = $to;
        }
        if (!empty($ov->resolved_href)) {
            $defaultTile['href'] = $ov->resolved_href;
        }
        if ($ov->is_image_icon && !empty($ov->resolved_image_url)) {
            $defaultTile['image_url'] = $ov->resolved_image_url;
        }
        if (!empty($ov->open_new_tab)) {
            $defaultTile['external'] = true;
        }
        return $defaultTile;
    };

    $sendMoneyUrl = \Illuminate\Support\Facades\Route::has('user.send-money')
        ? route('user.send-money')
        : url('/user/send-money');

    $historyUrl = \Illuminate\Support\Facades\Route::has('user.history')
        ? route('user.history')
        : url('/user/history');

    $logoutUrl = \Illuminate\Support\Facades\Route::has('user.logout')
        ? route('user.logout')
        : url('/user/logout');

    $loginRedirectUrl = \Illuminate\Support\Facades\Route::has('login')
        ? route('login')
        : url('/login');

    $pushTokenEndpoint = \Illuminate\Support\Facades\Route::has('user.push-token.store')
        ? route('user.push-token.store')
        : (\Illuminate\Support\Facades\Route::has('user.device-token.store')
            ? route('user.device-token.store')
            : url('/user/push-token'));

    $quickTiles = [
        $applyIconOverride([
            'action' => 'add_money',
            'label'  => 'Add Balance',
            'icon'   => 'fa-solid fa-sack-dollar',
            'from'   => '#065f46',
            'to'     => '#10b981',
            'glow'   => 'rgba(16,185,129,0.45)',
            'href'   => null,
        ], 'add-balance'),
        $applyIconOverride([
            'label' => 'Send Money',
            'icon'  => 'fa-solid fa-paper-plane',
            'from'  => '#3730a3',
            'to'    => '#6366f1',
            'glow'  => 'rgba(99,102,241,0.45)',
            'href'  => $sendMoneyUrl,
        ], 'send-money'),
        $applyIconOverride([
            'label' => 'Add User',
            'icon'  => 'fa-solid fa-user-plus',
            'from'  => '#0284c7',
            'to'    => '#38bdf8',
            'glow'  => 'rgba(14,165,233,0.45)',
            'href'  => $resolveFolderViewOrRoute('user.add-user', 'Add-user', '/user/add-user'),
        ], 'add-user'),
        $applyIconOverride([
            'label' => 'My users',
            'icon'  => 'fa-solid fa-users',
            'from'  => '#6d28d9',
            'to'    => '#a78bfa',
            'glow'  => 'rgba(124,58,237,0.45)',
            'href'  => $resolveFolderViewOrRoute('user.users', 'My-users', '/user/users'),
        ], 'my-users'),
    ];

    $recharge = [
        $applyIconOverride(['slot' => 'flexiload',    'label' => 'Flexiload',    'icon' => 'fa-solid fa-mobile-screen-button', 'from' => '#0284c7', 'to' => '#38bdf8', 'glow' => 'rgba(14,165,233,0.45)', 'href' => $resolveFolderViewOrRoute('user.flexiload', 'Flexiload', '/user/flexiload')], 'flexiload'),
        $applyIconOverride(['slot' => 'drive-pack',   'label' => 'Drive pack',   'icon' => 'fa-solid fa-layer-group',          'from' => '#1d4ed8', 'to' => '#60a5fa', 'glow' => 'rgba(37,99,235,0.45)',  'href' => $resolveFolderViewOrRoute('user.drive-pack', 'Drive-pack', '/user/drive-pack')], 'drive-pack'),
        $applyIconOverride(['slot' => 'history',      'label' => 'History',      'icon' => 'fa-solid fa-clock-rotate-left',    'from' => '#be123c', 'to' => '#fb7185', 'glow' => 'rgba(225,29,72,0.45)',  'href' => $historyUrl], 'history'),
        $applyIconOverride(['slot' => 'regular-pack', 'label' => 'Regular pack', 'icon' => 'fa-solid fa-sim-card',             'from' => '#b45309', 'to' => '#fbbf24', 'glow' => 'rgba(217,119,6,0.45)',  'href' => $resolveFolderViewOrRoute('user.regular-pack', 'Regular-pack', '/user/regular-pack')], 'regular-pack'),
        $applyIconOverride(['slot' => 'bkash',        'label' => 'bKash',        'icon' => 'fa-solid fa-dove',                 'from' => '#9d174d', 'to' => '#f472b6', 'glow' => 'rgba(219,39,119,0.45)', 'href' => $resolveFolderViewOrRoute('user.bkash', 'Bkash', '/user/bkash')], 'bkash'),
        $applyIconOverride(['slot' => 'nagad',        'label' => 'Nagad',        'icon' => 'fa-solid fa-bolt-lightning',       'from' => '#c2410c', 'to' => '#fb923c', 'glow' => 'rgba(234,88,12,0.45)',  'href' => $resolveFolderViewOrRoute('user.nagad', 'Nagad', '/user/nagad')], 'nagad'),
        $applyIconOverride(['slot' => 'rocket',       'label' => 'Rocket',       'icon' => 'fa-solid fa-rocket',               'from' => '#6d28d9', 'to' => '#a78bfa', 'glow' => 'rgba(124,58,237,0.45)', 'href' => $resolveFolderViewOrRoute('user.rocket', 'Rocket', '/user/rocket')], 'rocket'),
        $applyIconOverride(['slot' => 'pay-bill',     'label' => 'Pay Bill',     'icon' => 'fa-solid fa-file-invoice-dollar',  'from' => '#0f766e', 'to' => '#2dd4bf', 'glow' => 'rgba(13,148,136,0.45)', 'href' => $resolveFolderViewOrRoute('user.pay-bill', 'Pay-bill', '/user/pay-bill')], 'pay-bill'),
    ];

    $shoppingTarget = $resolveSiteSettingLink(
        ['shopping_url', 'shop_url', 'shopping_link', 'shop_link'],
        $resolveFolderViewOrRoute('user.shop', 'Shop', '/user/shop')
    );
    $isShoppingExternal = \Illuminate\Support\Str::startsWith($shoppingTarget, ['http://', 'https://']);

    $linksAndServices = [
        $applyIconOverride([
            'label'    => 'WhatsApp',
            'icon'     => 'fa-brands fa-whatsapp',
            'from'     => '#15803d',
            'to'       => '#22c55e',
            'glow'     => 'rgba(34,197,94,0.45)',
            'href'     => $resolveSiteSettingLink(['whatsapp_url', 'whatsapp_link', 'whatsapp'], 'https://whatsapp.com'),
            'external' => true,
        ], 'whatsapp'),
        $applyIconOverride([
            'label'    => 'Telegram',
            'icon'     => 'fa-brands fa-telegram',
            'from'     => '#0284c7',
            'to'       => '#38bdf8',
            'glow'     => 'rgba(14,165,233,0.45)',
            'href'     => $resolveSiteSettingLink(['telegram_url', 'telegram_link', 'telegram'], 'https://t.me'),
            'external' => true,
        ], 'telegram'),
        $applyIconOverride([
            'label'    => 'YouTube',
            'icon'     => 'fa-brands fa-youtube',
            'from'     => '#b91c1c',
            'to'       => '#f87171',
            'glow'     => 'rgba(239,68,68,0.45)',
            'href'     => $resolveSiteSettingLink(['youtube_url', 'youtube_link', 'youtube'], 'https://youtube.com'),
            'external' => true,
        ], 'youtube'),
        $applyIconOverride([
            'label'    => 'Shopping',
            'icon'     => 'fa-solid fa-basket-shopping',
            'from'     => '#1e293b',
            'to'       => '#475569',
            'glow'     => 'rgba(51,65,85,0.45)',
            'href'     => $shoppingTarget,
            'external' => $isShoppingExternal,
        ], 'shopping'),
    ];

    $securityAndSettings = [
        $applyIconOverride(['label' => 'Password',    'icon' => 'fa-solid fa-lock',          'from' => '#be123c', 'to' => '#fb7185', 'glow' => 'rgba(225,29,72,0.42)',  'href' => $resolveFolderViewOrRoute('user.security.password', 'Security/Password', '/user/security/password')], 'password'),
        $applyIconOverride(['label' => 'PIN',         'icon' => 'fa-solid fa-key',           'from' => '#4338ca', 'to' => '#818cf8', 'glow' => 'rgba(99,102,241,0.42)', 'href' => $resolveFolderViewOrRoute('user.security.pin', 'Security/Pin', '/user/security/pin')], 'pin'),
        $applyIconOverride(['label' => 'Device lock', 'icon' => 'fa-solid fa-fingerprint',   'from' => '#0f766e', 'to' => '#2dd4bf', 'glow' => 'rgba(20,184,166,0.42)', 'href' => $resolveFolderViewOrRoute('user.security.device', 'Security/Device', '/user/security/device')], 'device-lock'),
        $applyIconOverride(['label' => 'Two-step',    'icon' => 'fa-solid fa-shield-halved', 'from' => '#1d4ed8', 'to' => '#60a5fa', 'glow' => 'rgba(37,99,235,0.42)',  'href' => $resolveFolderViewOrRoute('user.security.two-step', 'Security/Two-step', '/user/security/two-step')], 'two-step'),
        $applyIconOverride(['label' => 'Support',     'icon' => 'fa-solid fa-headset',       'from' => '#0369a1', 'to' => '#38bdf8', 'glow' => 'rgba(14,165,233,0.42)', 'href' => $resolveFolderViewOrRoute('user.support', 'Support', '/user/support')], 'support'),
        $applyIconOverride(['label' => 'Profile',     'icon' => 'fa-solid fa-id-badge',      'from' => '#7e22ce', 'to' => '#c084fc', 'glow' => 'rgba(147,51,234,0.42)', 'href' => $resolveFolderViewOrRoute('user.profile', 'Profile', '/user/profile')], 'profile'),
    ];

    $noticeTile = $applyIconOverride([
        'label' => 'Notice',
        'icon'  => 'fa-solid fa-envelope-open-text',
        'from'  => '#b45309',
        'to'    => '#fbbf24',
        'glow'  => 'rgba(217,119,6,0.42)',
    ], 'notice');

    $logoutTile = $applyIconOverride([
        'label' => 'Logout',
        'icon'  => 'fa-solid fa-power-off',
        'from'  => '#be123c',
        'to'    => '#f43f5e',
        'glow'  => 'rgba(225,29,72,0.48)',
        'href'  => $logoutUrl,
    ], 'logout');

    // Build complete Services hub list (All admin-added dashboard_icons + core dashboard services)
    $servicesHubItems = collect($allAdminServiceIcons);
    if ($servicesHubItems->isEmpty()) {
        foreach (array_merge($quickTiles, $recharge, $linksAndServices, $securityAndSettings) as $t) {
            if (!empty($t['href'])) {
                $servicesHubItems->push([
                    'title'      => $t['label'],
                    'category'   => 'Core Services',
                    'icon_class' => $t['icon'] ?? 'fa-solid fa-cube',
                    'image_url'  => $t['image_url'] ?? null,
                    'href'       => $t['href'],
                    'external'   => !empty($t['external']),
                    'from'       => $t['from'] ?? '#2563eb',
                    'to'         => $t['to'] ?? '#38bdf8',
                    'glow'       => $t['glow'] ?? 'rgba(37,99,235,0.38)',
                ]);
            }
        }
    }

    // Dynamic Banners from Admin Panel (`dashboard_banners` first with `is_active`, `image_path`, `target_url`, `sort_order`, plus fallback to `banner` / `banners`)
    $adminBanners = collect();
    $nowTs = \Illuminate\Support\Carbon::now();

    if (\Illuminate\Support\Facades\Schema::hasTable('dashboard_banners')) {
        $query = \Illuminate\Support\Facades\DB::table('dashboard_banners');
        if (\Illuminate\Support\Facades\Schema::hasColumn('dashboard_banners', 'is_active')) {
            $query->where('is_active', 1);
        } elseif (\Illuminate\Support\Facades\Schema::hasColumn('dashboard_banners', 'status')) {
            $query->where('status', 1);
        }

        if (\Illuminate\Support\Facades\Schema::hasColumn('dashboard_banners', 'starts_at')) {
            $query->where(function ($q) use ($nowTs) {
                $q->whereNull('starts_at')->orWhere('starts_at', '<=', $nowTs);
            });
        }
        if (\Illuminate\Support\Facades\Schema::hasColumn('dashboard_banners', 'ends_at')) {
            $query->where(function ($q) use ($nowTs) {
                $q->whereNull('ends_at')->orWhere('ends_at', '>=', $nowTs);
            });
        }

        if (\Illuminate\Support\Facades\Schema::hasColumn('dashboard_banners', 'sort_order')) {
            $query->orderBy('sort_order', 'asc');
        }
        $rows = $query->orderBy('id', 'desc')->get();

        foreach ($rows as $r) {
            $imgRaw = trim((string) ($r->image_path ?? $r->image ?? $r->banner ?? ''));
            $imgUrl = $normalizeStorageUrl($imgRaw);
            $linkUrl = trim((string) ($r->target_url ?? $r->link ?? $r->url ?? ''));
            $isSafeLink = $linkUrl !== '' && (
                \Illuminate\Support\Str::startsWith($linkUrl, ['https://', 'http://', '/'])
                && !\Illuminate\Support\Str::startsWith($linkUrl, ['//'])
            );

            if ($imgUrl) {
                $adminBanners->push([
                    'image_url' => $imgUrl,
                    'link'      => $isSafeLink ? $linkUrl : '',
                ]);
            }
        }
    }

    if ($adminBanners->isEmpty()) {
        foreach (['banner', 'banners'] as $bTable) {
            if (\Illuminate\Support\Facades\Schema::hasTable($bTable)) {
                $query = \Illuminate\Support\Facades\DB::table($bTable);
                if (\Illuminate\Support\Facades\Schema::hasColumn($bTable, 'is_active')) {
                    $query->where('is_active', 1);
                } elseif (\Illuminate\Support\Facades\Schema::hasColumn($bTable, 'status')) {
                    $query->where('status', 1);
                }
                if (\Illuminate\Support\Facades\Schema::hasColumn($bTable, 'sort_order')) {
                    $query->orderBy('sort_order', 'asc');
                }
                $rows = $query->orderBy('id', 'desc')->get();
                foreach ($rows as $r) {
                    $imgRaw = trim((string) ($r->image_path ?? $r->image ?? $r->banner ?? $r->banner_image ?? $r->photo ?? ''));
                    $imgUrl = $normalizeStorageUrl($imgRaw);
                    $linkUrl = trim((string) ($r->target_url ?? $r->link ?? $r->url ?? ''));
                    $isSafeLink = $linkUrl !== '' && (
                        \Illuminate\Support\Str::startsWith($linkUrl, ['https://', 'http://', '/'])
                        && !\Illuminate\Support\Str::startsWith($linkUrl, ['//'])
                    );

                    if ($imgUrl) {
                        $adminBanners->push([
                            'image_url' => $imgUrl,
                            'link'      => $isSafeLink ? $linkUrl : '',
                        ]);
                    }
                }
                if ($adminBanners->isNotEmpty()) {
                    break;
                }
            }
        }
    }

    // Dynamic Active Notifications / Notices from Admin Panel (filtered out welcome messages)
    $adminNotifications = collect();
    $unreadNotices = 0;
    foreach (['notifications', 'notices', 'admin_notifications', 'announcements'] as $nTable) {
        if (\Illuminate\Support\Facades\Schema::hasTable($nTable)) {
            $query = \Illuminate\Support\Facades\DB::table($nTable);
            if (\Illuminate\Support\Facades\Schema::hasColumn($nTable, 'status')) {
                $query->where('status', 1);
            } elseif (\Illuminate\Support\Facades\Schema::hasColumn($nTable, 'is_active')) {
                $query->where('is_active', 1);
            } elseif (\Illuminate\Support\Facades\Schema::hasColumn($nTable, 'active')) {
                $query->where('active', 1);
            }
            if (\Illuminate\Support\Facades\Schema::hasColumn($nTable, 'user_id')) {
                $query->where(function ($q) use ($user) {
                    $q->whereNull('user_id')->orWhere('user_id', $user->id);
                });
            }
            $rows = $query->orderBy('id', 'desc')->limit(20)->get();
            foreach ($rows as $n) {
                $nTitle  = trim((string) ($n->title ?? $n->subject ?? $n->heading ?? 'নোটিফিকেশন'));
                $nBody   = trim((string) ($n->message ?? $n->body ?? $n->description ?? $n->content ?? ''));
                $nImgRaw = trim((string) ($n->image ?? $n->banner ?? $n->photo ?? $n->image_path ?? ''));
                $nLink   = trim((string) ($n->link ?? $n->url ?? $n->action_url ?? ''));
                $nImgUrl = $normalizeStorageUrl($nImgRaw);
                $nDate   = !empty($n->created_at) ? \Illuminate\Support\Carbon::parse($n->created_at)->format('d-m-Y h:i A') : '';

                $combinedLower = strtolower($nTitle . ' ' . $nBody);
                $isWelcomeNotice = str_contains($combinedLower, 'welcome')
                    || str_contains($nTitle . ' ' . $nBody, 'স্বাগতম');

                if (!$isWelcomeNotice && ($nTitle !== '' || $nBody !== '' || $nImgUrl !== null)) {
                    $adminNotifications->push([
                        'id'         => $n->id ?? uniqid('n_'),
                        'title'      => $nTitle,
                        'message'    => $nBody,
                        'image_url'  => $nImgUrl,
                        'link'       => $nLink,
                        'created_at' => $nDate,
                    ]);
                }
            }
            $unreadNotices = $adminNotifications->count();
            if ($adminNotifications->isNotEmpty()) {
                break;
            }
        }
    }

    $dashboardPinVerified = (bool) session('dashboard_pin_verified', false);

    // Filter out any welcome flash/success message so welcome message is never shown
    $rawSuccess = session('success');
    $cleanSuccess = null;
    if (!empty($rawSuccess)) {
        $sLower = strtolower((string) $rawSuccess);
        $isWelcomeFlash = str_contains($sLower, 'welcome') || str_contains((string) $rawSuccess, 'স্বাগতম');
        if (!$isWelcomeFlash) {
            $cleanSuccess = (string) $rawSuccess;
        }
    }

    // Filter out welcome items from session push notifications as well
    $rawPushQueue = session()->pull('push_notifications', []);
    $sessionPushQueue = [];
    if (is_array($rawPushQueue)) {
        foreach ($rawPushQueue as $pqItem) {
            $pqTitle = (string) ($pqItem['title'] ?? '');
            $pqBody  = (string) ($pqItem['body'] ?? $pqItem['message'] ?? '');
            $pqAll   = strtolower($pqTitle . ' ' . $pqBody);
            if (!str_contains($pqAll, 'welcome') && !str_contains($pqTitle . ' ' . $pqBody, 'স্বাগতম')) {
                $sessionPushQueue[] = $pqItem;
            }
        }
    }
@endphp
<!DOCTYPE html>
<html lang="bn">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no, viewport-fit=cover">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="robots" content="noindex, nofollow">
    <meta name="theme-color" content="#0f172a">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
    <title>Dashboard · {{ $siteName }}</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Hind+Siliguri:wght@400;500;600;700;800&display=swap">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">
    <style>
        :root {
            --navy: #0f172a;
            --navy-2: #1e3a8a;
            --blue: #2563eb;
            --sky: #0ea5e9;
            --emerald: #059669;
            --emerald-2: #10b981;
            --rose: #e11d48;
            --amber: #d97706;
            --text: #0f172a;
            --text-2: #1e293b;
            --muted: #64748b;
            --line: #e2e8f0;
            --surface: #ffffff;
            --surface-tint: #f8fafc;
            --page: #eef3fc;
            --r-xl: 28px;
            --r-lg: 22px;
            --r-md: 15px;
            --shadow-card:
                0 18px 40px -12px rgba(15, 23, 42, 0.08),
                0 4px 12px -2px rgba(37, 99, 235, 0.05),
                inset 0 1px 0 rgba(255, 255, 255, 0.9);
            --shadow-md: 0 20px 44px rgba(15, 23, 42, 0.16);
            --focus: 0 0 0 3px rgba(37, 99, 235, 0.36);
        }
        @media (prefers-color-scheme: dark) {
            :root:not([data-theme="light"]) {
                --navy: #e0e7ff; --text: #f1f5f9; --text-2: #e2e8f0; --muted: #94a3b8;
                --line: #1e293b; --surface: #0f172a; --surface-tint: #1e293b; --page: #020617;
            }
        }
        :root[data-theme="dark"] {
            --navy: #e0e7ff; --text: #f1f5f9; --text-2: #e2e8f0; --muted: #94a3b8;
            --line: #1e293b; --surface: #0f172a; --surface-tint: #1e293b; --page: #020617;
        }

        *, *::before, *::after { box-sizing: border-box; margin: 0; padding: 0; -webkit-tap-highlight-color: transparent; }
        html { -webkit-text-size-adjust: 100%; }
        body {
            font-family: 'Hind Siliguri', 'Segoe UI', system-ui, -apple-system, sans-serif;
            background:
                radial-gradient(1100px 520px at 95% -10%, rgba(14, 165, 233, 0.18), transparent 62%),
                radial-gradient(820px 420px at 5% 6%, rgba(37, 99, 235, 0.12), transparent 58%),
                linear-gradient(180deg, #e8effd 0%, var(--page) 46%);
            color: var(--text);
            min-height: 100vh;
            line-height: 1.5;
            padding-top: 82px;
            padding-bottom: calc(108px + env(safe-area-inset-bottom));
            -webkit-font-smoothing: antialiased;
        }
        body.pin-locked .dashboard-shell {
            filter: blur(11px);
            pointer-events: none;
            user-select: none;
        }
        a { color: inherit; text-decoration: none; }
        button, input, select { font: inherit; color: inherit; }
        :focus-visible { outline: none; box-shadow: var(--focus); border-radius: 12px; }
        [hidden] { display: none !important; }

        /* ---------- PIN Gate ---------- */
        .pin-gate-overlay {
            position: fixed;
            inset: 0;
            z-index: 1500;
            background: linear-gradient(160deg, rgba(15, 23, 42, 0.92), rgba(17, 24, 94, 0.96));
            backdrop-filter: blur(10px);
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 18px;
        }
        .pin-gate-card {
            width: 100%;
            max-width: 410px;
            background: var(--surface);
            border-radius: var(--r-xl);
            padding: 28px 24px;
            box-shadow: 0 32px 70px rgba(0, 0, 0, 0.48);
            text-align: center;
            border: 1px solid rgba(255, 255, 255, 0.16);
        }
        .pin-gate-icon {
            width: 72px; height: 72px; margin: 0 auto 14px; border-radius: 22px;
            background: linear-gradient(145deg, var(--blue), var(--sky)); color: #fff;
            display: flex; align-items: center; justify-content: center; font-size: 32px;
            box-shadow: 0 14px 26px -6px rgba(29, 78, 216, 0.45), inset 0 1px 1px rgba(255,255,255,0.35);
        }
        .pin-gate-title { font-size: 20px; font-weight: 800; color: var(--navy); margin-bottom: 6px; }
        .pin-gate-sub { font-size: 13.5px; color: var(--muted); margin-bottom: 16px; }
        .pin-gate-err {
            background: #fef2f2; border: 1px solid #fecaca; color: #991b1b;
            padding: 10px 12px; border-radius: 11px; font-size: 13px; font-weight: 700;
            margin-bottom: 12px; display: none;
        }
        .pin-gate-err.show { display: block; }

        /* ---------- Always-Locked Fixed Pro WebView Header ---------- */
        .app-header {
            position: fixed;
            top: 0;
            left: 0;
            right: 0;
            width: 100%;
            z-index: 1050;
            background: linear-gradient(135deg, rgba(9, 13, 30, 0.97) 0%, rgba(17, 24, 94, 0.96) 55%, rgba(29, 78, 216, 0.92) 100%);
            backdrop-filter: saturate(190%) blur(20px);
            -webkit-backdrop-filter: saturate(190%) blur(20px);
            border-bottom: 1px solid rgba(147, 197, 253, 0.2);
            padding: calc(10px + env(safe-area-inset-top)) clamp(14px, 3vw, 32px) 10px;
            display: flex; align-items: center; justify-content: space-between; gap: 12px;
            box-shadow: 0 12px 32px -6px rgba(15, 23, 42, 0.36);
            color: #ffffff;
            transform: none !important;
        }

        /* Left side: Company Logo + Company Name */
        .header-left {
            display: flex;
            align-items: center;
            gap: 10px;
            min-width: 0;
            flex: 1 1 auto;
        }
        .company-logo-box {
            width: clamp(38px, 3.6vw, 46px);
            height: clamp(38px, 3.6vw, 46px);
            border-radius: 13px;
            border: 1.5px solid rgba(255, 255, 255, 0.24);
            background: #ffffff;
            color: var(--navy);
            display: inline-flex;
            align-items: center;
            justify-content: center;
            overflow: hidden;
            flex-shrink: 0;
            box-shadow: 0 6px 16px rgba(0, 0, 0, 0.25);
            font-size: 17px;
        }
        .company-logo-box img {
            width: 100%;
            height: 100%;
            object-fit: contain;
            display: block;
            padding: 2px;
        }
        .header-brand-wrap {
            min-width: 0;
        }
        .header-brand {
            font-size: clamp(14.5px, 1.55vw, 19.5px);
            font-weight: 800;
            color: #ffffff;
            letter-spacing: .015em;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
            line-height: 1.2;
        }
        .header-app-tag {
            display: inline-flex;
            align-items: center;
            gap: 4px;
            font-size: 10px;
            font-weight: 700;
            color: #93c5fd;
            letter-spacing: .04em;
            text-transform: uppercase;
            line-height: 1.1;
        }

        /* Right side: Notification Bell + Level Crown + User Profile Photo */
        .header-right {
            display: flex;
            align-items: center;
            justify-content: flex-end;
            gap: 7px;
            flex-shrink: 0;
        }

        .pro-notif-btn {
            position: relative;
            height: 38px;
            padding: 0 10px;
            border-radius: 999px;
            border: 1px solid rgba(147, 197, 253, 0.35);
            background: rgba(255, 255, 255, 0.12);
            color: #ffffff;
            display: inline-flex;
            align-items: center;
            gap: 5px;
            cursor: pointer;
            flex-shrink: 0;
            transition: transform .15s ease, background-color .15s ease;
        }
        .pro-notif-btn:hover {
            transform: translateY(-1px);
            background: rgba(255, 255, 255, 0.2);
        }
        .pro-notif-btn i { font-size: 15.5px; color: #60a5fa; }
        .pro-notif-badge {
            min-width: 18px;
            height: 18px;
            padding: 0 5px;
            border-radius: 999px;
            background: linear-gradient(135deg, #f43f5e, #e11d48);
            color: #ffffff;
            font-size: 10px;
            font-weight: 800;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            box-shadow: 0 3px 8px rgba(225, 29, 72, 0.45);
        }
        .pro-pulse-dot {
            position: absolute;
            top: 5px;
            left: 19px;
            width: 7px;
            height: 7px;
            border-radius: 50%;
            background: #fb7185;
            box-shadow: 0 0 0 0 rgba(251, 113, 133, 0.7);
            animation: pulseRing 2s infinite;
        }
        @keyframes pulseRing {
            0% { box-shadow: 0 0 0 0 rgba(251, 113, 133, 0.7); }
            70% { box-shadow: 0 0 0 7px rgba(251, 113, 133, 0); }
            100% { box-shadow: 0 0 0 0 rgba(251, 113, 133, 0); }
        }

        .pro-level-btn {
            height: 38px;
            padding: 0 10px 0 4px;
            border-radius: 999px;
            border: 1px solid rgba(253, 230, 138, 0.45);
            background: linear-gradient(135deg, rgba(245, 158, 11, 0.22), rgba(217, 119, 6, 0.14));
            color: #fde68a;
            display: inline-flex;
            align-items: center;
            gap: 5px;
            cursor: pointer;
            flex-shrink: 0;
            transition: transform .15s ease, box-shadow .15s ease;
        }
        .pro-level-btn:hover {
            transform: translateY(-1px);
            box-shadow: 0 6px 16px rgba(217, 119, 6, 0.3);
        }
        .vip-crown-circle {
            width: 28px;
            height: 28px;
            border-radius: 50%;
            background: linear-gradient(145deg, #fcd34d, #f59e0b 55%, #b45309);
            color: #fff;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            font-size: 13px;
            box-shadow: 0 4px 10px rgba(180, 83, 9, 0.4), inset 0 1px 1px rgba(255,255,255,0.55);
        }
        .pro-level-text {
            font-size: 10.5px;
            font-weight: 800;
            letter-spacing: .02em;
            max-width: 78px;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
        }

        .avatar-ring {
            width: clamp(38px, 3.6vw, 44px);
            height: clamp(38px, 3.6vw, 44px);
            border-radius: 50%;
            border: 2px solid #38bdf8;
            background: linear-gradient(145deg, #1e293b, #0f172a);
            color: #ffffff;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            overflow: hidden;
            flex-shrink: 0;
            box-shadow: 0 4px 12px rgba(14, 165, 233, 0.32);
            font-size: 16px;
        }
        .avatar-ring img { width: 100%; height: 100%; object-fit: cover; display: block; }

        @media (max-width: 520px) {
            .pro-level-text { display: none; }
            .pro-level-btn { padding: 0; border-radius: 50%; width: 36px; height: 36px; justify-content: center; }
            .pro-notif-btn { padding: 0 8px; height: 36px; }
            .header-brand { font-size: 13.5px; max-width: 112px; }
            .company-logo-box { width: 34px; height: 34px; border-radius: 10px; }
            .avatar-ring { width: 36px; height: 36px; }
        }

        /* ---------- Container & Cards ---------- */
        .container { max-width: 720px; margin: 0 auto; padding: 18px 14px 0; }
        @media (min-width: 760px) { .container { max-width: 1060px; padding: 26px 28px 0; } }
        @media (min-width: 1200px) { .container { max-width: 1200px; } }

        .card {
            position: relative;
            background: linear-gradient(180deg, var(--surface) 0%, rgba(255, 255, 255, 0.97) 100%);
            border: 1px solid rgba(203, 213, 225, 0.72);
            border-radius: var(--r-xl);
            box-shadow: var(--shadow-card);
            padding: clamp(18px, 2.6vw, 30px);
            margin-bottom: 18px;
            transition: box-shadow .22s ease, transform .22s ease;
        }

        /* ---------- Pro Services Hub Drawer / Modal ---------- */
        .services-hub-backdrop {
            display: none;
            position: fixed;
            inset: 0;
            z-index: 1220;
            background: rgba(15, 23, 42, 0.72);
            backdrop-filter: blur(8px);
            align-items: flex-end;
            justify-content: center;
        }
        @media (min-width: 640px) {
            .services-hub-backdrop { align-items: center; padding: 22px; }
        }
        .services-hub-backdrop.open { display: flex; }
        .services-hub-card {
            width: 100%;
            max-width: 760px;
            max-height: 88vh;
            overflow-y: auto;
            background: var(--surface);
            border-radius: 28px 28px 0 0;
            padding: 18px 20px 26px;
            box-shadow: 0 30px 75px rgba(15, 23, 42, 0.5);
            animation: slideUpSheet .24s ease-out;
            border: 1px solid var(--line);
        }
        @media (min-width: 640px) {
            .services-hub-card { border-radius: 28px; padding: 24px 26px 28px; }
        }
        .hub-top-bar {
            display: flex; align-items: center; justify-content: space-between; gap: 12px;
            margin-bottom: 14px;
        }
        .hub-title-wrap { display: flex; align-items: center; gap: 11px; }
        .hub-badge-icon {
            width: 46px; height: 46px; border-radius: 15px;
            background: linear-gradient(135deg, #2563eb, #0ea5e9); color: #fff;
            display: flex; align-items: center; justify-content: center; font-size: 20px;
            box-shadow: 0 10px 20px -6px rgba(37, 99, 235, 0.45);
        }
        .hub-title { font-size: 19px; font-weight: 800; color: var(--navy); line-height: 1.25; }
        .hub-sub { font-size: 12.5px; color: var(--muted); font-weight: 600; }
        .hub-search-box {
            position: relative;
            margin-bottom: 16px;
        }
        .hub-search-box i {
            position: absolute; left: 14px; top: 50%; transform: translateY(-50%);
            color: var(--muted); font-size: 14px;
        }
        .hub-search-input {
            width: 100%; height: 44px; padding: 0 14px 0 38px;
            border: 1.5px solid #cbd5e1; border-radius: 14px;
            background: #f8fafc; color: var(--text); font-size: 14px; font-weight: 600;
            outline: none;
        }
        .hub-search-input:focus {
            border-color: var(--blue); background: #fff;
            box-shadow: 0 0 0 3px rgba(29, 78, 216, 0.14);
        }
        .hub-cat-label {
            font-size: 12.5px; font-weight: 800; color: var(--navy);
            text-transform: uppercase; letter-spacing: .04em;
            margin: 14px 0 10px; padding-left: 4px;
        }

        /* ---------- Pro Notice Board Modal ---------- */
        .notif-sheet-backdrop {
            display: none;
            position: fixed;
            inset: 0;
            z-index: 1200;
            background: rgba(15, 23, 42, 0.68);
            backdrop-filter: blur(7px);
            align-items: flex-end;
            justify-content: center;
        }
        @media (min-width: 640px) {
            .notif-sheet-backdrop { align-items: center; padding: 20px; }
        }
        .notif-sheet-backdrop.open { display: flex; }
        .notif-sheet-card {
            width: 100%;
            max-width: 560px;
            max-height: 90vh;
            overflow-y: auto;
            background: var(--surface);
            border-radius: 26px 26px 0 0;
            padding: 16px 20px 24px;
            box-shadow: 0 28px 68px rgba(15, 23, 42, 0.45);
            animation: slideUpSheet .24s ease-out;
            border: 1px solid var(--line);
        }
        @media (min-width: 640px) {
            .notif-sheet-card { border-radius: 26px; padding: 22px 24px 24px; }
        }
        @keyframes slideUpSheet {
            from { transform: translateY(30px); opacity: 0; }
            to { transform: translateY(0); opacity: 1; }
        }
        .sheet-handle {
            width: 42px; height: 4px; border-radius: 999px;
            background: #cbd5e1; margin: 0 auto 14px;
        }
        @media (min-width: 640px) { .sheet-handle { display: none; } }
        .notif-board-tag {
            display: inline-flex; align-items: center; gap: 6px;
            font-size: 11px; font-weight: 800; letter-spacing: .06em; text-transform: uppercase;
            color: var(--blue); background: #eff6ff; border: 1px solid #bfdbfe;
            padding: 3px 10px; border-radius: 999px; margin-bottom: 6px;
        }
        .notif-sheet-top {
            display: flex; align-items: flex-start; justify-content: space-between; gap: 12px;
            margin-bottom: 14px;
        }
        .notif-sheet-head { display: flex; align-items: center; gap: 12px; min-width: 0; }
        .notif-bell-badge {
            width: 48px; height: 48px; border-radius: 16px;
            background: linear-gradient(135deg, #1d4ed8, #0ea5e9); color: #fff;
            display: flex; align-items: center; justify-content: center; font-size: 20px; flex-shrink: 0;
            box-shadow: 0 10px 20px -6px rgba(29, 78, 216, 0.45);
        }
        .notif-sheet-title { font-size: 18px; font-weight: 800; color: var(--navy); line-height: 1.3; }
        .notif-sheet-time { font-size: 12px; color: var(--muted); font-weight: 600; margin-top: 3px; }
        .notif-pager {
            display: flex; align-items: center; justify-content: space-between; gap: 8px;
            margin-bottom: 12px; padding: 8px 12px; border-radius: 12px;
            background: #f1f5f9; font-size: 12.5px; font-weight: 700; color: var(--text-2);
        }
        .notif-pager-btns { display: flex; gap: 6px; }
        .notif-pager-btn {
            border: 1px solid #cbd5e1; background: #fff; color: var(--navy);
            border-radius: 8px; padding: 4px 10px; font-size: 12px; font-weight: 800; cursor: pointer;
        }
        .notif-pager-btn:disabled { opacity: .45; cursor: not-allowed; }
        .notif-img-wrap {
            border-radius: 16px; overflow: hidden; border: 1px solid var(--line);
            margin-bottom: 14px; background: #0f172a;
        }
        .notif-img-wrap img { width: 100%; max-height: 270px; object-fit: cover; display: block; }
        .notif-body-box {
            background: #f8fafc; border: 1.5px solid var(--line); border-radius: 16px;
            padding: 15px; margin-bottom: 14px; font-size: 14.5px; color: var(--text-2); line-height: 1.65;
            white-space: pre-line;
        }
        .notif-action-link {
            display: flex; align-items: center; justify-content: center; gap: 8px;
            width: 100%; height: 46px; border-radius: 13px; margin-bottom: 10px;
            background: #eff6ff; border: 1.5px solid #bfdbfe; color: var(--blue);
            font-size: 14px; font-weight: 800;
        }
        .btn-understood {
            width: 100%; height: 50px; border: none; border-radius: 14px; cursor: pointer;
            background: linear-gradient(135deg, #0038ff, var(--blue)); color: #fff;
            font-size: 15.5px; font-weight: 800;
            box-shadow: 0 10px 22px -8px rgba(0, 56, 255, 0.5);
        }

        /* ---------- Account & Balance Header Strip ---------- */
        .acc-row {
            display: flex; align-items: center; justify-content: space-between; gap: 10px;
            padding: clamp(12px, 1.8vw, 16px) clamp(14px, 2vw, 20px);
            margin-bottom: clamp(18px, 2.4vw, 26px);
            background: linear-gradient(135deg, #f8faff 0%, #eff6ff 55%, #f0f9ff 100%);
            border: 1px solid rgba(191, 219, 254, 0.85);
            border-radius: 22px;
            box-shadow: inset 0 1px 0 rgba(255, 255, 255, 0.9), 0 6px 18px -8px rgba(37, 99, 235, 0.16);
        }
        .acc-col { min-width: 0; }
        .acc-col.end { text-align: right; }
        .acc-label {
            font-size: 10.5px; font-weight: 800; color: var(--muted);
            text-transform: uppercase; letter-spacing: .07em;
        }
        .acc-value {
            font-size: clamp(14.5px, 1.55vw, 18.5px); font-weight: 800; color: var(--navy); margin-top: 2px;
            white-space: nowrap; overflow: hidden; text-overflow: ellipsis;
        }
        .acc-value.level {
            color: var(--blue);
            background: #ffffff;
            border: 1px solid #bfdbfe;
            padding: 2px 10px;
            border-radius: 999px;
            font-size: clamp(11.5px, 1.25vw, 14px);
            display: inline-block;
            box-shadow: 0 2px 6px rgba(37, 99, 235, 0.08);
        }

        .balance-btn {
            display: inline-flex; align-items: center; gap: 9px; cursor: pointer; flex-shrink: 0;
            background: linear-gradient(135deg, #0f172a 0%, #1e3a8a 100%);
            color: #ffffff; border: 1.5px solid rgba(125, 211, 252, 0.55); border-radius: 999px;
            padding: 9px 18px; font-size: clamp(13.5px, 1.4vw, 16px); font-weight: 800;
            box-shadow: 0 10px 22px -6px rgba(29, 78, 216, 0.48), inset 0 1px 1px rgba(255, 255, 255, 0.25);
            transition: transform .16s ease, box-shadow .18s ease, filter .16s ease;
        }
        .balance-btn:hover { transform: translateY(-2px); box-shadow: 0 14px 26px -6px rgba(14, 165, 233, 0.55); filter: brightness(1.04); }
        .balance-btn:active { transform: scale(.96); }
        .taka {
            width: 26px; height: 26px; border-radius: 50%;
            background: linear-gradient(145deg, #38bdf8, #0284c7); color: #ffffff;
            display: inline-flex; align-items: center; justify-content: center; font-size: 13.5px; font-weight: 900;
            box-shadow: 0 3px 8px rgba(2, 132, 199, 0.45), inset 0 1px 1px rgba(255,255,255,0.5);
        }

        /* ---------- Extra-Large Pro 3D Glossy 4-Column Tile Grid ---------- */
        .grid-4 {
            display: grid;
            grid-template-columns: repeat(4, minmax(0, 1fr));
            gap: clamp(18px, 2.4vw, 28px) clamp(8px, 1.4vw, 18px);
        }
        .tile {
            width: 100%;
            display: flex; flex-direction: column; align-items: center; gap: 11px;
            text-align: center; min-width: 0; padding: clamp(8px, 1.2vw, 12px) 4px;
            background: transparent; border: none; cursor: pointer; border-radius: var(--r-lg);
            color: var(--text-2);
            transition: background-color .16s ease, transform .14s ease;
        }
        .tile:hover { background: rgba(239, 246, 255, 0.92); }
        .tile:hover .tile-icon {
            transform: translateY(-5px) scale(1.06);
            box-shadow:
                0 20px 34px -6px var(--glow, rgba(15, 23, 42, 0.45)),
                inset 0 2.5px 2.5px rgba(255, 255, 255, 0.6),
                inset 0 -4px 7px rgba(0, 0, 0, 0.2);
        }
        .tile:active { transform: scale(.96); }

        .tile-icon {
            position: relative;
            width: clamp(78px, 9vw, 112px);
            height: clamp(78px, 9vw, 112px);
            border-radius: clamp(24px, 2.8vw, 32px);
            display: flex; align-items: center; justify-content: center;
            font-size: clamp(34px, 3.8vw, 46px);
            color: #ffffff;
            background: linear-gradient(145deg, var(--from), var(--to));
            border: 1px solid rgba(255, 255, 255, 0.36);
            box-shadow:
                0 16px 30px -8px var(--glow, rgba(15, 23, 42, 0.38)),
                0 4px 10px rgba(15, 23, 42, 0.08),
                inset 0 2px 2px rgba(255, 255, 255, 0.52),
                inset 0 -4px 8px rgba(0, 0, 0, 0.18);
            transition: transform .22s cubic-bezier(0.22, 1, 0.36, 1), box-shadow .22s cubic-bezier(0.22, 1, 0.36, 1);
            overflow: hidden;
        }
        .tile-icon::before {
            content: "";
            position: absolute;
            top: 4px; left: 10%; right: 10%; height: 42%;
            border-radius: 999px;
            background: linear-gradient(180deg, rgba(255,255,255,0.40) 0%, rgba(255,255,255,0.02) 100%);
            pointer-events: none;
            z-index: 2;
        }
        .tile-custom-img {
            width: 100%;
            height: 100%;
            object-fit: cover;
            display: block;
            position: relative;
            z-index: 1;
        }
        .tile-label {
            font-size: clamp(13.5px, 1.45vw, 17.5px);
            font-weight: 700;
            color: var(--text-2);
            line-height: 1.28;
            overflow-wrap: anywhere;
        }
        .tile-label.danger {
            color: #be123c;
            font-weight: 800;
        }
        .badge-count {
            position: absolute; top: -5px; right: -5px; z-index: 3;
            min-width: 24px; height: 24px; padding: 0 6px;
            border-radius: 999px; background: var(--rose); color: #fff; border: 2.5px solid #fff;
            font-size: 11px; font-weight: 800; display: inline-flex; align-items: center; justify-content: center;
            box-shadow: 0 4px 10px rgba(225, 29, 72, 0.42);
        }

        /* ---------- Section Heads ---------- */
        .sec-head {
            display: flex; align-items: center; justify-content: space-between; gap: 10px;
            margin-bottom: 16px; padding: 0 4px;
        }
        .sec-head h2 {
            font-size: clamp(16px, 1.6vw, 19.5px);
            font-weight: 800;
            color: var(--navy);
            letter-spacing: -0.01em;
            display: flex; align-items: center; gap: 10px;
        }
        .sec-head h2::before {
            content: ""; width: 5px; height: 20px; border-radius: 99px;
            background: linear-gradient(180deg, var(--blue), var(--sky));
            box-shadow: 0 3px 8px rgba(37, 99, 235, 0.35);
            display: inline-block;
        }
        .sec-head a {
            font-size: 13px; font-weight: 800; color: var(--blue);
            background: linear-gradient(180deg, #eff6ff 0%, #dbeafe 100%);
            border: 1px solid #bfdbfe;
            padding: 6px 14px; border-radius: 999px;
            box-shadow: 0 2px 6px rgba(37, 99, 235, 0.08);
            transition: transform .15s ease, background-color .15s ease;
        }
        .sec-head a:hover { transform: translateY(-1px); background: #dbeafe; }
        .sec-head a:hover { background: #dbeafe; }

        /* ---------- Pro Image-Only Banner Slider (Pure Image, Smooth Auto-Transition) ---------- */
        .promo {
            position: relative;
            border-radius: 22px;
            overflow: hidden;
            background: var(--surface);
            border: 1px solid rgba(226, 232, 240, 0.92);
            box-shadow:
                0 18px 38px -10px rgba(15, 23, 42, 0.16),
                0 4px 12px rgba(15, 23, 42, 0.05);
            margin-bottom: 10px;
            aspect-ratio: 16 / 6.2;
            min-height: 138px;
            max-height: 250px;
        }
        @media (min-width: 760px) {
            .promo {
                border-radius: 26px;
                aspect-ratio: 16 / 4.8;
                max-height: 280px;
            }
        }
        .promo-slide {
            position: absolute;
            inset: 0;
            width: 100%;
            height: 100%;
            opacity: 0;
            visibility: hidden;
            transform: translateX(28px) scale(1.015);
            transition:
                opacity 0.55s cubic-bezier(0.22, 1, 0.36, 1),
                transform 0.65s cubic-bezier(0.22, 1, 0.36, 1),
                visibility 0.55s ease;
            pointer-events: none;
        }
        .promo-slide.active {
            opacity: 1;
            visibility: visible;
            transform: translateX(0) scale(1);
            pointer-events: auto;
            z-index: 2;
        }
        .promo-slide.prev-slide {
            opacity: 0;
            visibility: visible;
            transform: translateX(-28px) scale(0.99);
            pointer-events: none;
            z-index: 1;
        }
        .promo-slide a,
        .promo-slide > div {
            display: block;
            width: 100%;
            height: 100%;
        }
        .promo-slide img {
            width: 100%;
            height: 100%;
            object-fit: cover;
            object-position: center;
            display: block;
            user-select: none;
            -webkit-user-drag: none;
        }
        .promo-dots {
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
            margin: 10px 0 20px;
        }
        .promo-dot {
            position: relative;
            width: 9px;
            height: 9px;
            border-radius: 999px;
            border: none;
            padding: 0;
            cursor: pointer;
            background: #cbd5e1;
            overflow: hidden;
            transition: width 0.32s cubic-bezier(0.22, 1, 0.36, 1), background-color 0.25s ease, transform 0.2s ease;
        }
        .promo-dot:hover {
            background: #94a3b8;
            transform: scale(1.12);
        }
        .promo-dot.active {
            width: 28px;
            background: linear-gradient(90deg, var(--blue), var(--sky));
            box-shadow: 0 3px 10px rgba(14, 165, 233, 0.45);
        }

        /* ---------- Flash Messages ---------- */
        .flash {
            display: flex; gap: 10px; align-items: flex-start;
            padding: 12px 15px; border-radius: var(--r-md); font-size: 14px; font-weight: 600; line-height: 1.5;
            margin-bottom: 14px;
        }
        .flash i { margin-top: 3px; font-size: 16px; }
        .flash-ok  { background: #ecfdf5; border: 1px solid #a7f3d0; color: #065f46; }
        .flash-err { background: #fef2f2; border: 1px solid #fecaca; color: #991b1b; }

        /* ---------- Modals ---------- */
        .modal-backdrop {
            display: none; position: fixed; inset: 0; z-index: 1150;
            background: rgba(15, 23, 42, 0.58); backdrop-filter: blur(4px); -webkit-backdrop-filter: blur(4px);
            align-items: center; justify-content: center; padding: 16px;
        }
        .modal-backdrop.open { display: flex; }
        .modal-card {
            width: 100%; max-width: 440px; max-height: calc(100vh - 32px); overflow: auto;
            background: var(--surface); border-radius: var(--r-xl); padding: clamp(20px, 2.5vw, 28px);
            box-shadow: 0 28px 60px rgba(0, 0, 0, 0.36);
            position: relative; animation: popIn .18s ease-out;
        }
        @keyframes popIn { from { transform: scale(.96); opacity: 0; } to { transform: none; opacity: 1; } }
        .modal-close {
            position: absolute; top: 14px; right: 14px; width: 36px; height: 36px; border-radius: 10px;
            background: #f8fafc; border: 1px solid var(--line); color: var(--muted); font-size: 22px; line-height: 1; cursor: pointer;
        }
        .modal-close:hover { background: #f1f5f9; color: var(--text); }
        .modal-title {
            display: flex; align-items: center; gap: 10px;
            font-size: 18px; font-weight: 800; color: var(--navy); margin-bottom: 14px; padding-right: 36px;
        }
        .modal-title i { color: var(--emerald); }
        .modal-note { font-size: 13.5px; color: var(--muted); margin-bottom: 14px; }

        .level-list { display: flex; flex-direction: column; gap: 9px; margin-bottom: 14px; }
        .level-item {
            display: flex; align-items: center; justify-content: space-between; gap: 10px;
            padding: 11px 13px; border-radius: 12px; border: 1.5px solid var(--line);
            background: #f8fafc; font-size: 13.5px; font-weight: 700;
        }
        .level-item.active-lvl { border-color: #10b981; background: #ecfdf5; color: #065f46; }
        .lvl-pill-active { background: #059669; color: #fff; font-size: 11px; font-weight: 800; padding: 3px 9px; border-radius: 999px; }
        .lvl-fee-tag { font-size: 12px; font-weight: 800; color: var(--blue); }

        .radio-row { display: flex; justify-content: space-between; gap: 10px; margin-bottom: 16px; flex-wrap: wrap; }
        .radio-opt {
            flex: 1 1 0; display: flex; align-items: center; justify-content: center; gap: 8px;
            padding: 12px 10px; border: 1.5px solid var(--line); border-radius: var(--r-md);
            font-size: 14.5px; font-weight: 700; cursor: pointer; transition: border-color .15s ease, background-color .15s ease;
        }
        .radio-opt:has(input:checked) { border-color: var(--sky); background: #f0f9ff; color: var(--navy); }
        .radio-opt input { accent-color: var(--rose); width: 17px; height: 17px; }

        .result-box {
            display: none; margin-bottom: 14px; padding: 13px 14px; text-align: center;
            background: #f0fdf4; border: 1px solid #bbf7d0; border-radius: var(--r-md);
            color: #065f46; font-size: 15.5px; font-weight: 800;
        }
        .result-box.show { display: block; }

        .btn-primary {
            width: 100%; height: 50px; border: none; border-radius: var(--r-md); cursor: pointer;
            background: linear-gradient(135deg, var(--blue), var(--navy-2)); color: #fff;
            font-size: 15px; font-weight: 800; letter-spacing: .02em;
            box-shadow: 0 10px 20px -10px rgba(30, 42, 138, .7);
        }
        .btn-primary.emerald { background: linear-gradient(135deg, var(--emerald-2), var(--emerald)); box-shadow: 0 10px 20px -10px rgba(5, 150, 105, .7); }
        .btn-primary:disabled { opacity: .7; cursor: progress; }

        .m-field { margin-bottom: 12px; }
        .m-field label { display: block; font-size: 13px; font-weight: 700; color: var(--text-2); margin-bottom: 5px; }
        .m-input {
            width: 100%; height: 48px; padding: 0 13px;
            border: 1.5px solid #cbd5e1; border-radius: var(--r-md); background: var(--surface); color: var(--text);
            font-size: 14.5px; outline: none; transition: border-color .15s ease, box-shadow .15s ease;
        }
        .m-input:focus { border-color: var(--blue); box-shadow: 0 0 0 3px rgba(29, 78, 216, 0.15); }

        .personal-box {
            display: none; margin-bottom: 12px; padding: 12px;
            background: #f8fafc; border: 1px solid #cbd5e1; border-radius: var(--r-md);
        }
        .personal-bar {
            display: flex; justify-content: space-between; align-items: center; gap: 8px;
            padding: 9px 11px; margin-bottom: 10px; border-radius: 8px;
            background: #fffbeb; color: #92400e; font-size: 13px; font-weight: 700;
        }
        .personal-bar span { min-width: 0; overflow-wrap: anywhere; }
        .btn-copy {
            flex-shrink: 0; border: none; border-radius: 7px; padding: 6px 11px; cursor: pointer;
            background: #0f172a; color: #fff; font-size: 12px; font-weight: 700;
        }

        .toast {
            position: fixed; left: 50%; bottom: 100px; z-index: 1200; transform: translate(-50%, 16px);
            background: #0f172a; color: #fff; padding: 12px 18px; border-radius: 13px;
            font-size: 14px; font-weight: 600; box-shadow: var(--shadow-md);
            opacity: 0; pointer-events: none; transition: opacity .2s ease, transform .2s ease;
            max-width: calc(100vw - 32px); text-align: center;
        }
        .toast.show { opacity: 1; transform: translate(-50%, 0); }

        @media (prefers-reduced-motion: reduce) {
            *, *::before, *::after { animation: none !important; transition: none !important; }
        }

        /* ---------- Always-Visible Floating Pro WebView Bottom Navigation Bar ---------- */
        .user-bottom-nav {
            position: fixed !important;
            left: 50% !important;
            bottom: max(10px, env(safe-area-inset-bottom)) !important;
            transform: translateX(-50%) !important;
            width: min(calc(100% - 18px), 740px);
            min-height: 68px;
            padding: 6px 8px;
            display: grid !important;
            grid-template-columns: repeat(5, minmax(0, 1fr));
            align-items: center;
            gap: 4px;
            background: linear-gradient(145deg, rgba(15, 23, 42, 0.98), rgba(23, 37, 84, 0.98));
            border: 1px solid rgba(147, 197, 253, 0.22);
            border-radius: 25px;
            box-shadow: 0 18px 42px rgba(15, 23, 42, 0.42), 0 4px 14px rgba(14, 165, 233, 0.16);
            backdrop-filter: saturate(180%) blur(22px);
            -webkit-backdrop-filter: saturate(180%) blur(22px);
            z-index: 1100 !important;
            visibility: visible !important;
            opacity: 1 !important;
            pointer-events: auto !important;
        }
        .user-bottom-nav a,
        .user-bottom-nav button.nav-btn-item {
            position: relative;
            width: 100%;
            min-width: 0;
            min-height: 54px;
            border: none;
            background: transparent;
            border-radius: 18px;
            display: flex !important;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            gap: 3px;
            color: #94a3b8;
            text-decoration: none;
            font-size: 10.5px;
            line-height: 1.15;
            font-weight: 700;
            cursor: pointer;
            visibility: visible !important;
            opacity: 1 !important;
            transition: color .2s ease, background-color .2s ease, transform .16s ease, box-shadow .2s ease;
        }
        .user-bottom-nav a i,
        .user-bottom-nav button.nav-btn-item i {
            font-size: 18.5px;
            transition: transform .2s ease;
        }
        .user-bottom-nav {
            border-color: rgba(125, 211, 252, 0.3) !important;
            box-shadow: 0 20px 46px rgba(15, 23, 42, 0.48), 0 6px 18px rgba(14, 165, 233, 0.2) !important;
        }
        .user-bottom-nav a.active,
        .user-bottom-nav button.nav-btn-item.active {
            color: #ffffff;
            background: linear-gradient(145deg, #2563eb 0%, #0284c7 100%);
            box-shadow: 0 10px 24px -4px rgba(2, 132, 199, 0.72), inset 0 1px 1px rgba(255,255,255,0.45);
        }
        .user-bottom-nav a.active i,
        .user-bottom-nav button.nav-btn-item.active i {
            transform: translateY(-1px) scale(1.08);
        }
        .user-bottom-nav a:not(.active):hover,
        .user-bottom-nav button.nav-btn-item:not(.active):hover {
            color: #f8fafc;
            background: rgba(255, 255, 255, 0.08);
        }
        .user-bottom-nav a:active,
        .user-bottom-nav button.nav-btn-item:active {
            transform: scale(.93);
        }
    </style>
</head>
<body class="{{ $dashboardPinVerified ? '' : 'pin-locked' }}">
    @if(!$dashboardPinVerified)
    <div class="pin-gate-overlay" id="dashboardPinGate" role="dialog" aria-modal="true" aria-labelledby="gateTitle">
        <div class="pin-gate-card">
            <div class="pin-gate-icon"><i class="fa-solid fa-shield-halved" aria-hidden="true"></i></div>
            <h2 class="pin-gate-title" id="gateTitle">Dashboard PIN Verification</h2>
            <p class="pin-gate-sub">ড্যাশবোর্ডে প্রবেশ করতে আপনার Security PIN যাচাই করুন।</p>

            <div class="pin-gate-err" id="gateErrBox"></div>

            <form id="dashboardPinGateForm" onsubmit="submitDashboardPinGate(event)">
                <div class="m-field">
                    <label for="gatePinInput">Security PIN *</label>
                    <input type="password" id="gatePinInput" class="m-input" placeholder="4-6 digit PIN" inputmode="numeric" required autofocus>
                </div>
                <button type="submit" class="btn-primary emerald" id="gatePinBtn">Unlock Dashboard</button>
            </form>

            <a href="{{ $logoutUrl }}" onclick="handleInstantLogout(event)" class="btn-copy" style="display:block; width:100%; padding:10px; margin-top:10px; text-align:center;">Logout</a>
        </div>
    </div>
    @endif

    <!-- Active Admin Notice Board Modal (Auto-shows immediately upon user login; welcome messages excluded) -->
    @if($adminNotifications->isNotEmpty())
        @php $firstNotif = $adminNotifications->first(); @endphp
        <div class="notif-sheet-backdrop" id="adminNotifModal" role="dialog" aria-modal="true" aria-labelledby="adminNotifTitle">
            <div class="notif-sheet-card">
                <div class="sheet-handle"></div>
                <div class="notif-board-tag"><i class="fa-solid fa-bullhorn" aria-hidden="true"></i> Notice Board</div>
                <div class="notif-sheet-top">
                    <div class="notif-sheet-head">
                        <div class="notif-bell-badge"><i class="fa-solid fa-bell" aria-hidden="true"></i></div>
                        <div>
                            <h2 class="notif-sheet-title" id="adminNotifTitle">{{ $firstNotif['title'] }}</h2>
                            <div class="notif-sheet-time" id="adminNotifTime">
                                @if($firstNotif['created_at'] !== '')
                                    <i class="fa-regular fa-clock"></i> {{ $firstNotif['created_at'] }}
                                @endif
                            </div>
                        </div>
                    </div>
                    <button type="button" class="modal-close" style="position:static;" onclick="closeNotifModal()" aria-label="Close">&times;</button>
                </div>

                @if($adminNotifications->count() > 1)
                    <div class="notif-pager">
                        <span id="notifPagerLabel">নোটিশ ১ / {{ $adminNotifications->count() }}</span>
                        <div class="notif-pager-btns">
                            <button type="button" class="notif-pager-btn" id="notifPrevBtn" onclick="stepNotice(-1)" disabled>&lsaquo; পূর্বের</button>
                            <button type="button" class="notif-pager-btn" id="notifNextBtn" onclick="stepNotice(1)">পরের &rsaquo;</button>
                        </div>
                    </div>
                @endif

                <div class="notif-img-wrap" id="adminNotifImgWrap" style="{{ $firstNotif['image_url'] ? '' : 'display:none;' }}">
                    <img id="adminNotifImg" src="{{ $firstNotif['image_url'] ?? '' }}" alt="{{ $firstNotif['title'] }}">
                </div>

                <div class="notif-body-box" id="adminNotifBody" style="{{ $firstNotif['message'] !== '' ? '' : 'display:none;' }}">{{ $firstNotif['message'] }}</div>

                <a href="{{ $firstNotif['link'] ?: '#' }}" id="adminNotifLink" class="notif-action-link" style="{{ $firstNotif['link'] !== '' ? '' : 'display:none;' }}">
                    <i class="fa-solid fa-arrow-up-right-from-square"></i> বিস্তারিত দেখুন
                </a>

                <button type="button" class="btn-understood" onclick="closeNotifModal()">
                    <i class="fa-solid fa-check"></i> বুঝেছি
                </button>
            </div>
        </div>
    @endif

    <!-- Pro Services Hub Modal: Shows all admin-added dashboard icons & services immediately when Services nav is tapped -->
    <div class="services-hub-backdrop" id="servicesHubModal" role="dialog" aria-modal="true" aria-labelledby="servicesHubTitle">
        <div class="services-hub-card">
            <div class="sheet-handle"></div>
            <div class="hub-top-bar">
                <div class="hub-title-wrap">
                    <div class="hub-badge-icon"><i class="fa-solid fa-grip" aria-hidden="true"></i></div>
                    <div>
                        <h2 class="hub-title" id="servicesHubTitle">All Services &amp; Icons</h2>
                        <div class="hub-sub">অ্যাডমিন প্যানেল থেকে যুক্ত সব আইকন ও সার্ভিস এখানে পাওয়া যাবে</div>
                    </div>
                </div>
                <button type="button" class="modal-close" style="position:static;" onclick="closeServicesHub()" aria-label="Close">&times;</button>
            </div>

            <div class="hub-search-box">
                <i class="fa-solid fa-magnifying-glass" aria-hidden="true"></i>
                <input type="search" id="hubSearchInput" class="hub-search-input" placeholder="সার্ভিস বা আইকনের নাম লিখে খুঁজুন..." oninput="filterHubServices()">
            </div>

            <div id="servicesHubBody">
                @foreach($servicesHubItems->groupBy('category') as $catName => $catItems)
                    <div class="hub-cat-block" data-category="{{ strtolower($catName) }}">
                        <div class="hub-cat-label">{{ $catName }} ({{ $catItems->count() }})</div>
                        <div class="grid-4">
                            @foreach($catItems as $svc)
                                <a href="{{ $svc['href'] }}"
                                   @if(!empty($svc['external'])) target="_blank" rel="noopener noreferrer" @endif
                                   class="tile hub-service-tile"
                                   data-title="{{ strtolower($svc['title']) }}"
                                   style="--from:{{ $svc['from'] }};--to:{{ $svc['to'] }};--glow:{{ $svc['glow'] }};">
                                    <span class="tile-icon">
                                        @if(!empty($svc['image_url']))
                                            <img src="{{ $svc['image_url'] }}" alt="{{ $svc['title'] }}" class="tile-custom-img" loading="lazy">
                                        @else
                                            <i class="{{ $svc['icon_class'] }}" aria-hidden="true"></i>
                                        @endif
                                    </span>
                                    <span class="tile-label">{{ $svc['title'] }}</span>
                                </a>
                            @endforeach
                        </div>
                    </div>
                @endforeach
            </div>
        </div>
    </div>

    <!-- Always-Fixed Pro WebView Header: Left = Company Logo + Company Name; Right = Notification Bell + Level Crown + User Profile Photo -->
    <header class="app-header" id="persistentAppHeader">
        <div class="header-left">
            <div class="company-logo-box" title="{{ $siteName }}">
                @if($siteLogoUrl)
                    <img src="{{ $siteLogoUrl }}" alt="{{ $siteName }}" onerror="this.style.display='none'; if(this.nextElementSibling) this.nextElementSibling.style.display='inline-flex';">
                    <i class="fa-solid fa-tower-broadcast" aria-hidden="true" style="display:none;"></i>
                @else
                    <i class="fa-solid fa-tower-broadcast" aria-hidden="true"></i>
                @endif
            </div>
            <div class="header-brand-wrap">
                <div class="header-brand">{{ $siteName }}</div>
                <div class="header-app-tag"><i class="fa-solid fa-shield-check" aria-hidden="true"></i> Pro WebView</div>
            </div>
        </div>

        <div class="header-right">
            <button type="button" class="pro-notif-btn" onclick="openNotifModal()" aria-label="Notice Board">
                <i class="fa-solid fa-bell" aria-hidden="true"></i>
                @if($unreadNotices > 0)
                    <span class="pro-pulse-dot" aria-hidden="true"></span>
                    <span class="pro-notif-badge">{{ $unreadNotices }}</span>
                @endif
            </button>

            <button type="button" class="pro-level-btn" onclick="openLevelsModal()" title="Level Upgrade &amp; All Levels" aria-label="Level Upgrade">
                <span class="vip-crown-circle"><i class="fa-solid fa-crown" aria-hidden="true"></i></span>
                <span class="pro-level-text">{{ $levelName }}</span>
            </button>

            <a href="{{ $resolveFolderViewOrRoute('user.profile', 'Profile', '/user/profile') }}" class="avatar-ring" title="User Profile">
                @if($userAvatarUrl)
                    <img src="{{ $userAvatarUrl }}" alt="{{ $displayAccountName }}" onerror="this.style.display='none'; if(this.nextElementSibling) this.nextElementSibling.style.display='inline-flex';">
                    <i class="fa-solid fa-user" aria-hidden="true" style="display:none;"></i>
                @else
                    <i class="fa-solid fa-user" aria-hidden="true"></i>
                @endif
            </a>
        </div>
    </header>

    <div class="dashboard-shell">
        <main class="container">
            @if($cleanSuccess)
                <div class="flash flash-ok" role="status"><i class="fa-solid fa-circle-check" aria-hidden="true"></i><span>{{ $cleanSuccess }}</span></div>
            @endif
            @if(session('error'))
                <div class="flash flash-err" role="alert"><i class="fa-solid fa-circle-exclamation" aria-hidden="true"></i><span>{{ session('error') }}</span></div>
            @endif
            @if($errors->any())
                <div class="flash flash-err" role="alert"><i class="fa-solid fa-circle-exclamation" aria-hidden="true"></i><span>{{ $errors->first() }}</span></div>
            @endif

            <!-- Account & Quick Actions -->
            <section class="card" aria-label="Account and quick actions">
                <div class="acc-row">
                    <div class="acc-col">
                        <div class="acc-label">My account</div>
                        <div class="acc-value">{{ $displayAccountName }}</div>
                    </div>

                    <button type="button" class="balance-btn" onclick="openBalanceModal()">
                        <span class="taka" aria-hidden="true">৳</span>
                        <span>My Balance</span>
                    </button>

                    <div class="acc-col end">
                        <div class="acc-label">My Level</div>
                        <div class="acc-value level">{{ $levelName }}</div>
                    </div>
                </div>

                <div class="grid-4">
                    @foreach($quickTiles as $qt)
                        @if(($qt['action'] ?? null) === 'add_money' && empty($qt['href']))
                            <button type="button" class="tile" onclick="openAddMoneyModal()" style="--from:{{ $qt['from'] }};--to:{{ $qt['to'] }};--glow:{{ $qt['glow'] }};">
                                <span class="tile-icon">
                                    @if(!empty($qt['image_url']))
                                        <img src="{{ $qt['image_url'] }}" alt="{{ $qt['label'] }}" class="tile-custom-img" loading="lazy">
                                    @else
                                        <i class="{{ $qt['icon'] }}" aria-hidden="true"></i>
                                    @endif
                                </span>
                                <span class="tile-label">{{ $qt['label'] }}</span>
                            </button>
                        @else
                            <a href="{{ $qt['href'] }}"
                               @if(!empty($qt['external'])) target="_blank" rel="noopener noreferrer" @endif
                               class="tile"
                               style="--from:{{ $qt['from'] }};--to:{{ $qt['to'] }};--glow:{{ $qt['glow'] }};">
                                <span class="tile-icon">
                                    @if(!empty($qt['image_url']))
                                        <img src="{{ $qt['image_url'] }}" alt="{{ $qt['label'] }}" class="tile-custom-img" loading="lazy">
                                    @else
                                        <i class="{{ $qt['icon'] }}" aria-hidden="true"></i>
                                    @endif
                                </span>
                                <span class="tile-label">{{ $qt['label'] }}</span>
                            </a>
                        @endif
                    @endforeach
                </div>
            </section>

            <!-- Recharge & Bill Payments -->
            <section class="card" aria-labelledby="rechargeHead">
                <div class="sec-head">
                    <h2 id="rechargeHead">Recharge &amp; Bill Payments</h2>
                    <a href="{{ $historyUrl }}" data-nav-key="history">History &rsaquo;</a>
                </div>

                <div class="grid-4">
                    @foreach($recharge as $item)
                        <a href="{{ $item['href'] }}"
                           @if(!empty($item['external'])) target="_blank" rel="noopener noreferrer" @endif
                           class="tile"
                           style="--from:{{ $item['from'] }};--to:{{ $item['to'] }};--glow:{{ $item['glow'] }};">
                            <span class="tile-icon">
                                @if(!empty($item['image_url']))
                                    <img src="{{ $item['image_url'] }}" alt="{{ $item['label'] }}" class="tile-custom-img" loading="lazy">
                                @else
                                    <i class="{{ $item['icon'] }}" aria-hidden="true"></i>
                                @endif
                            </span>
                            <span class="tile-label">{{ $item['label'] }}</span>
                        </a>
                    @endforeach
                </div>
            </section>

            <!-- Additional Admin-Added Dashboard Icons (Not mapped to built-in slots) -->
            @if($extraAdminIcons->isNotEmpty())
                @foreach($extraAdminIcons->groupBy(function ($item) { return trim((string) ($item->category_name ?? '')) !== '' ? $item->category_name : 'Other Services'; }) as $dynamicCategory => $dynamicIcons)
                    <section class="card" aria-label="{{ $dynamicCategory }}">
                        <div class="sec-head">
                            <h2>{{ $dynamicCategory }}</h2>
                        </div>
                        <div class="grid-4">
                            @foreach($dynamicIcons as $dynamicIcon)
                                <a href="{{ $dynamicIcon->resolved_href ?: '#' }}"
                                   class="tile"
                                   @if($dynamicIcon->open_new_tab) target="_blank" rel="noopener noreferrer" @endif
                                   style="--from:{{ $dynamicIcon->from_color }};--to:{{ $dynamicIcon->to_color }};--glow:{{ $dynamicIcon->glow_color }};">
                                    <span class="tile-icon">
                                        @if($dynamicIcon->is_image_icon && !empty($dynamicIcon->resolved_image_url))
                                            <img src="{{ $dynamicIcon->resolved_image_url }}"
                                                 alt="{{ $dynamicIcon->title }}"
                                                 class="tile-custom-img"
                                                 loading="lazy">
                                        @else
                                            <i class="{{ $dynamicIcon->icon_class ?: 'fa-solid fa-cube' }}" aria-hidden="true"></i>
                                        @endif
                                    </span>
                                    <span class="tile-label">{{ $dynamicIcon->title }}</span>
                                </a>
                            @endforeach
                        </div>
                    </section>
                @endforeach
            @endif

            <!-- Banner Image Only Carousel -->
            @if($adminBanners->isNotEmpty())
                <div class="promo" id="promo" aria-roledescription="carousel" aria-label="Banners">
                    @foreach($adminBanners as $idx => $bnr)
                        <div class="promo-slide {{ $idx === 0 ? 'active' : '' }}" role="group" aria-label="{{ $idx + 1 }} of {{ $adminBanners->count() }}">
                            @if($bnr['link'] !== '')
                                <a href="{{ $bnr['link'] }}">
                                    <img src="{{ $bnr['image_url'] }}" alt="Banner {{ $idx + 1 }}" loading="lazy">
                                </a>
                            @else
                                <div>
                                    <img src="{{ $bnr['image_url'] }}" alt="Banner {{ $idx + 1 }}" loading="lazy">
                                </div>
                            @endif
                        </div>
                    @endforeach
                </div>
                @if($adminBanners->count() > 1)
                    <div class="promo-dots" role="group" aria-label="Choose banner">
                        @for($d = 0; $d < $adminBanners->count(); $d++)
                            <button type="button" class="promo-dot {{ $d === 0 ? 'active' : '' }}" data-slide="{{ $d }}" aria-label="Slide {{ $d + 1 }}"></button>
                        @endfor
                    </div>
                @endif
            @endif

            <!-- Links & Services (WhatsApp, Telegram, YouTube, Shopping) -->
            <section class="card" aria-labelledby="linksHead">
                <div class="sec-head">
                    <h2 id="linksHead">Link &amp; Service</h2>
                </div>
                <div class="grid-4">
                    @foreach($linksAndServices as $lnk)
                        <a href="{{ $lnk['href'] }}"
                           @if(!empty($lnk['external'])) target="_blank" rel="noopener noreferrer" @endif
                           class="tile"
                           style="--from:{{ $lnk['from'] }};--to:{{ $lnk['to'] }};--glow:{{ $lnk['glow'] }};">
                            <span class="tile-icon">
                                @if(!empty($lnk['image_url']))
                                    <img src="{{ $lnk['image_url'] }}" alt="{{ $lnk['label'] }}" class="tile-custom-img" loading="lazy">
                                @else
                                    <i class="{{ $lnk['icon'] }}" aria-hidden="true"></i>
                                @endif
                            </span>
                            <span class="tile-label">{{ $lnk['label'] }}</span>
                        </a>
                    @endforeach
                </div>
            </section>

            <!-- Security & Settings -->
            <section class="card" aria-labelledby="securityHead">
                <div class="sec-head">
                    <h2 id="securityHead">Security &amp; Settings</h2>
                </div>
                <div class="grid-4">
                    @foreach($securityAndSettings as $sec)
                        <a href="{{ $sec['href'] }}"
                           @if(!empty($sec['external'])) target="_blank" rel="noopener noreferrer" @endif
                           class="tile"
                           style="--from:{{ $sec['from'] }};--to:{{ $sec['to'] }};--glow:{{ $sec['glow'] }};">
                            <span class="tile-icon">
                                @if(!empty($sec['image_url']))
                                    <img src="{{ $sec['image_url'] }}" alt="{{ $sec['label'] }}" class="tile-custom-img" loading="lazy">
                                @else
                                    <i class="{{ $sec['icon'] }}" aria-hidden="true"></i>
                                @endif
                            </span>
                            <span class="tile-label">{{ $sec['label'] }}</span>
                        </a>
                    @endforeach

                    <button type="button" class="tile" onclick="openNotifModal()" style="--from:{{ $noticeTile['from'] }};--to:{{ $noticeTile['to'] }};--glow:{{ $noticeTile['glow'] }};">
                        <span class="tile-icon">
                            @if(!empty($noticeTile['image_url']))
                                <img src="{{ $noticeTile['image_url'] }}" alt="{{ $noticeTile['label'] }}" class="tile-custom-img" loading="lazy">
                            @else
                                <i class="{{ $noticeTile['icon'] }}" aria-hidden="true"></i>
                            @endif
                            @if($unreadNotices > 0)
                                <span class="badge-count">{{ $unreadNotices }}</span>
                            @endif
                        </span>
                        <span class="tile-label">{{ $noticeTile['label'] }}</span>
                    </button>

                    <a href="{{ $logoutTile['href'] ?? $logoutUrl }}" onclick="handleInstantLogout(event)" class="tile" style="--from:{{ $logoutTile['from'] }};--to:{{ $logoutTile['to'] }};--glow:{{ $logoutTile['glow'] }};" title="{{ $logoutTile['label'] }}">
                        <span class="tile-icon">
                            @if(!empty($logoutTile['image_url']))
                                <img src="{{ $logoutTile['image_url'] }}" alt="{{ $logoutTile['label'] }}" class="tile-custom-img" loading="lazy">
                            @else
                                <i class="{{ $logoutTile['icon'] }}" aria-hidden="true"></i>
                            @endif
                        </span>
                        <span class="tile-label danger">{{ $logoutTile['label'] }}</span>
                    </a>
                </div>
            </section>
        </main>
    </div>

    <!-- Always-Visible Pro Bottom Nav (Outside .dashboard-shell so blur/transforms never hide or move it) -->
    @php
        $bottomNavItems = [
            ['type' => 'link',   'key' => 'home',     'label' => 'Home',     'icon' => 'fa-solid fa-house',             'url' => url('/user/dashboard'), 'active' => request()->is('user/dashboard')],
            ['type' => 'link',   'key' => 'tally',    'label' => 'টালিখাতা', 'icon' => 'fa-solid fa-book-open',         'url' => url('/user/tally-khata'), 'active' => request()->is('user/tally-khata*')],
            ['type' => 'button', 'key' => 'services', 'label' => 'Services', 'icon' => 'fa-solid fa-grip',              'url' => '#', 'active' => false],
            ['type' => 'link',   'key' => 'history',  'label' => 'History',  'icon' => 'fa-solid fa-clock-rotate-left', 'url' => $historyUrl, 'active' => request()->is('user/history*')],
            ['type' => 'link',   'key' => 'profile',  'label' => 'Profile',  'icon' => 'fa-solid fa-user',              'url' => $resolveFolderViewOrRoute('user.profile', 'Profile', '/user/profile'), 'active' => request()->is('user/profile*')],
        ];
    @endphp
    <nav class="user-bottom-nav" id="persistentBottomNav" aria-label="User main navigation">
        @foreach($bottomNavItems as $navItem)
            @if(($navItem['type'] ?? 'link') === 'button' && $navItem['key'] === 'services')
                <button type="button"
                        data-nav-key="services"
                        class="nav-btn-item {{ $navItem['active'] ? 'active' : '' }}"
                        onclick="markActiveNav('services'); openServicesHub();">
                    <i class="{{ $navItem['icon'] }}" aria-hidden="true"></i>
                    <span>{{ $navItem['label'] }}</span>
                </button>
            @else
                <a href="{{ $navItem['url'] }}"
                   data-nav-key="{{ $navItem['key'] }}"
                   class="{{ $navItem['active'] ? 'active' : '' }}"
                   onclick="markActiveNav('{{ $navItem['key'] }}')">
                    <i class="{{ $navItem['icon'] }}" aria-hidden="true"></i>
                    <span>{{ $navItem['label'] }}</span>
                </a>
            @endif
        @endforeach
    </nav>

    <!-- Modal: All Levels & Level Upgrade with Registration Charge -->
    <div class="modal-backdrop" id="levelsModal" role="dialog" aria-modal="true" aria-labelledby="levelsTitle">
        <div class="modal-card">
            <button type="button" class="modal-close" onclick="closeModal('levelsModal')" aria-label="Close">&times;</button>
            <h2 class="modal-title" id="levelsTitle"><i class="fa-solid fa-crown" style="color:#d97706;"></i> Reseller Levels</h2>
            <p class="modal-note">আপনার বর্তমান সক্রিয় লেভেল: <strong>{{ $levelName }}</strong>। অন্য লেভেলে আপডেট করতে চাইলে রেজিস্ট্রেশন চার্জসহ নির্বাচন করুন।</p>

            <div class="level-list">
                @foreach($allLevels as $lvl)
                    @php
                        $isCurrent = ($lvl->id == $currentLevelId);
                        $lvlFee = (float) ($lvl->registration_fee ?? 0);
                    @endphp
                    <div class="level-item {{ $isCurrent ? 'active-lvl' : '' }}">
                        <div>
                            <div>{{ strtoupper($lvl->name) }}</div>
                            <div class="lvl-fee-tag">Registration Charge: {{ $lvlFee > 0 ? '৳ ' . number_format($lvlFee, 2) : 'FREE (৳ 0.00)' }}</div>
                        </div>
                        @if($isCurrent)
                            <span class="lvl-pill-active"><i class="fa-solid fa-check"></i> Active</span>
                        @else
                            <button type="button" class="btn-copy" onclick="selectLevelForUpgrade({{ $lvl->id }}, '{{ addslashes($lvl->name) }}', {{ $lvlFee }})">
                                Upgrade
                            </button>
                        @endif
                    </div>
                @endforeach
            </div>

            <form method="POST" action="{{ route('user.level.upgrade') }}" id="upgradeLevelForm" autocomplete="off">
                @csrf
                <div class="m-field">
                    <label for="upgradeLevelSelect">Select Target Level *</label>
                    <select name="reseller_level_id" id="upgradeLevelSelect" class="m-input" onchange="syncUpgradeCharge()">
                        @foreach($allLevels as $lvl)
                            @php $lvlFee = (float) ($lvl->registration_fee ?? 0); @endphp
                            <option value="{{ $lvl->id }}" data-fee="{{ $lvlFee }}" {{ $lvl->id == $currentLevelId ? 'selected' : '' }}>
                                {{ strtoupper($lvl->name) }} — {{ $lvlFee > 0 ? 'Charge: ৳' . number_format($lvlFee, 2) : 'FREE' }}
                            </option>
                        @endforeach
                    </select>
                </div>

                <div class="result-box show" id="upgradeChargeBox" style="margin-bottom:12px;">
                    Selected Registration Charge: ৳ {{ number_format($currentLevelFee, 2) }}
                </div>

                <div class="m-field">
                    <label for="upgradePin">Security PIN *</label>
                    <input type="password" name="pin" id="upgradePin" class="m-input" placeholder="আপনার Transaction PIN দিন" inputmode="numeric" required>
                </div>

                <button type="submit" class="btn-primary emerald">Confirm Level &amp; Pay Charge</button>
            </form>
        </div>
    </div>

    <!-- Modal: Balance type -->
    <div class="modal-backdrop" id="balanceModal" role="dialog" aria-modal="true" aria-labelledby="balanceTitle">
        <div class="modal-card">
            <button type="button" class="modal-close" onclick="closeModal('balanceModal')" aria-label="Close">&times;</button>
            <h2 class="modal-title" id="balanceTitle">Select balance type</h2>

            <div class="radio-row">
                <label class="radio-opt"><input type="radio" name="balType" value="main" checked onchange="hideBalResult()"><span>Main</span></label>
                <label class="radio-opt"><input type="radio" name="balType" value="bank" onchange="hideBalResult()"><span>Bank</span></label>
                <label class="radio-opt"><input type="radio" name="balType" value="drive" onchange="hideBalResult()"><span>Drive</span></label>
            </div>

            <div class="result-box" id="balanceResultBox" role="status" aria-live="polite"></div>

            <button type="button" class="btn-primary" onclick="checkSelectedBalance()">Check balance</button>
        </div>
    </div>

    <!-- Modal: Add balance -->
    <div class="modal-backdrop" id="addMoneyModal" role="dialog" aria-modal="true" aria-labelledby="addMoneyTitle">
        <div class="modal-card">
            <button type="button" class="modal-close" onclick="closeModal('addMoneyModal')" aria-label="Close">&times;</button>
            <h2 class="modal-title" id="addMoneyTitle"><i class="fa-solid fa-wallet" aria-hidden="true"></i> Add balance</h2>

            <div style="margin-bottom:10px; display:flex; justify-content:space-between; align-items:center; font-size:12.5px;">
                <span style="color:var(--muted); font-weight:700;">Level: {{ $levelName }}</span>
                <a href="{{ \Illuminate\Support\Facades\Route::has('user.add-money') ? route('user.add-money') : url('/user/add-money') }}" style="color:var(--blue); font-weight:800;">
                    Full Add Money Page &rsaquo;
                </a>
            </div>

            <form method="POST" action="{{ route('user.add-money.submit') }}" id="addMoneyForm" autocomplete="off">
                @csrf
                <input type="hidden" name="provider" id="modalProvider" value="bkash">
                <div class="m-field">
                    <label for="modalAmount">Amount (৳) *</label>
                    <input type="number" id="modalAmount" step="0.01" min="1" name="amount" class="m-input"
                           value="{{ old('amount') }}" placeholder="যেমন: 100" inputmode="decimal" required>
                </div>

                <div class="m-field">
                    <label for="modalWallet">Target wallet *</label>
                    <select name="wallet_type" id="modalWallet" class="m-input">
                        <option value="main">Main balance</option>
                        <option value="drive">Drive balance</option>
                    </select>
                </div>

                <div class="m-field">
                    <label for="modalPayMethod">Payment method *</label>
                    <select name="payment_method" id="modalPayMethod" class="m-input" onchange="toggleModalPersonal()">
                        @foreach($gateways as $gw)
                            <option value="{{ $gw->code }}" data-provider="bkash" data-num="" data-inst="">{{ $gw->name }} (Auto gateway)</option>
                        @endforeach
                        @foreach($personalNumbers as $num)
                            <option value="personal:{{ $num->provider }}"
                                    data-provider="{{ $num->provider }}"
                                    data-num="{{ $num->phone_number }}"
                                    data-inst="{{ $num->instruction_bn ?? 'Send Money করে TrxID দিন।' }}">
                                Personal {{ strtoupper($num->provider) }} — {{ $num->phone_number }}
                            </option>
                        @endforeach
                    </select>
                </div>

                <div class="personal-box" id="modalPersonalBox">
                    <div class="personal-bar">
                        <span id="modalPersonalInst">Send Money করে TrxID দিন।</span>
                        <button type="button" class="btn-copy" onclick="copyModalNum()">Copy</button>
                    </div>
                    <div class="m-field">
                        <label for="modalSender">Sender number *</label>
                        <input type="text" id="modalSender" name="sender_number" class="m-input" value="{{ old('sender_number') }}" placeholder="01XXXXXXXXX" inputmode="tel">
                    </div>
                    <div class="m-field" style="margin-bottom:0;">
                        <label for="modalTrx">Transaction ID (TrxID) *</label>
                        <input type="text" id="modalTrx" name="trx_id" class="m-input" value="{{ old('trx_id') }}" placeholder="যেমন: TRX12345">
                    </div>
                </div>

                <div class="m-field">
                    <label for="modalPin">Security PIN *</label>
                    <input type="password" id="modalPin" name="pin" class="m-input" placeholder="আপনার Transaction PIN দিন" inputmode="numeric" required>
                </div>

                <button type="submit" class="btn-primary emerald" id="addMoneySubmit">Verify PIN &amp; proceed</button>
            </form>
        </div>
    </div>

    <div class="toast" id="toast" role="status" aria-live="polite"></div>

    <script>
        const walletBalances = {
            main:  "৳ {{ number_format($mainBalance, 2) }}",
            bank:  "৳ {{ number_format($bankBalance, 2) }}",
            drive: "৳ {{ number_format($driveBalance, 2) }}"
        };
        const csrfToken = document.querySelector('meta[name="csrf-token"]').getAttribute('content');
        const isDashboardUnlocked = {{ $dashboardPinVerified ? 'true' : 'false' }};
        const adminNoticesList = @json($adminNotifications->values());
        const logoutEndpoint = @json($logoutUrl);
        const loginRedirectTarget = @json($loginRedirectUrl);
        const pushTokenEndpoint = @json($pushTokenEndpoint);
        const currentUserId = @json($user->id ?? null);

        let currentNoticeIdx = 0;
        let toastTimer = null;

        function markActiveNav(key) {
            try { sessionStorage.setItem('active_bottom_nav_key', key); } catch (e) {}
            const links = document.querySelectorAll('#persistentBottomNav a, #persistentBottomNav button');
            links.forEach(function (el) {
                el.classList.toggle('active', el.getAttribute('data-nav-key') === key);
            });
        }

        function openServicesHub() {
            const hub = document.getElementById('servicesHubModal');
            if (hub) {
                hub.classList.add('open');
                document.body.style.overflow = 'hidden';
                const inp = document.getElementById('hubSearchInput');
                if (inp) {
                    inp.value = '';
                    filterHubServices();
                    setTimeout(function () { inp.focus(); }, 60);
                }
            }
        }

        function closeServicesHub() {
            const hub = document.getElementById('servicesHubModal');
            if (hub) {
                hub.classList.remove('open');
                if (!document.querySelector('.modal-backdrop.open') && !document.querySelector('.notif-sheet-backdrop.open')) {
                    document.body.style.overflow = '';
                }
            }
        }

        function filterHubServices() {
            const q = (document.getElementById('hubSearchInput')?.value || '').trim().toLowerCase();
            const blocks = document.querySelectorAll('#servicesHubBody .hub-cat-block');
            blocks.forEach(function (blk) {
                let anyVisible = false;
                blk.querySelectorAll('.hub-service-tile').forEach(function (tile) {
                    const title = (tile.getAttribute('data-title') || '').toLowerCase();
                    const cat = (blk.getAttribute('data-category') || '').toLowerCase();
                    const match = !q || title.indexOf(q) !== -1 || cat.indexOf(q) !== -1;
                    tile.style.display = match ? '' : 'none';
                    if (match) anyVisible = true;
                });
                blk.style.display = anyVisible ? '' : 'none';
            });
        }

        function ensurePersistentBarsVisible() {
            const hdr = document.getElementById('persistentAppHeader');
            const nav = document.getElementById('persistentBottomNav');
            if (hdr) {
                hdr.style.display = 'flex';
                hdr.style.visibility = 'visible';
                hdr.style.opacity = '1';
                hdr.style.transform = 'none';
            }
            if (nav) {
                nav.style.display = 'grid';
                nav.style.visibility = 'visible';
                nav.style.opacity = '1';
                nav.style.transform = 'translateX(-50%)';
            }
            try {
                const savedKey = sessionStorage.getItem('active_bottom_nav_key');
                if (savedKey) {
                    document.querySelectorAll('#persistentBottomNav a, #persistentBottomNav button').forEach(function (el) {
                        el.classList.toggle('active', el.getAttribute('data-nav-key') === savedKey);
                    });
                }
            } catch (e) {}
        }

        window.addEventListener('pageshow', ensurePersistentBarsVisible);
        window.addEventListener('scroll', ensurePersistentBarsVisible, { passive: true });

        function isWelcomeText(txt) {
            if (!txt) return false;
            const s = String(txt);
            return s.indexOf('স্বাগতম') !== -1 || s.toLowerCase().indexOf('welcome') !== -1;
        }

        function showToast(message) {
            if (!message || isWelcomeText(message)) return;
            const el = document.getElementById('toast');
            el.textContent = message;
            el.classList.add('show');
            clearTimeout(toastTimer);
            toastTimer = setTimeout(function () { el.classList.remove('show'); }, 2600);
        }

        function handleInstantLogout(e) {
            if (e) e.preventDefault();
            fetch(logoutEndpoint, {
                method: 'POST',
                credentials: 'same-origin',
                headers: {
                    'X-CSRF-TOKEN': csrfToken,
                    'Accept': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest'
                }
            }).finally(function () {
                try {
                    sessionStorage.removeItem('dashboard_notice_board_seen');
                    sessionStorage.removeItem('active_bottom_nav_key');
                } catch (err) {}
                window.location.replace(loginRedirectTarget);
            });
        }

        function openModal(id) {
            document.getElementById(id).classList.add('open');
            document.body.style.overflow = 'hidden';
            const first = document.querySelector('#' + id + ' input:not([type=radio]), #' + id + ' select, #' + id + ' button.btn-primary');
            if (first) setTimeout(function () { first.focus(); }, 60);
        }
        function closeModal(id) {
            document.getElementById(id).classList.remove('open');
            if (!document.querySelector('.modal-backdrop.open') && !document.querySelector('.services-hub-backdrop.open')) {
                document.body.style.overflow = '';
            }
        }
        document.querySelectorAll('.modal-backdrop').forEach(function (bd) {
            bd.addEventListener('click', function (e) { if (e.target === bd) closeModal(bd.id); });
        });
        const hubBackdrop = document.getElementById('servicesHubModal');
        if (hubBackdrop) {
            hubBackdrop.addEventListener('click', function (e) { if (e.target === hubBackdrop) closeServicesHub(); });
        }
        document.addEventListener('keydown', function (e) {
            if (e.key === 'Escape') {
                document.querySelectorAll('.modal-backdrop.open').forEach(function (bd) { closeModal(bd.id); });
                closeNotifModal();
                closeServicesHub();
            }
        });

        /* ---------- Active Notice Board Modal & Pager (No Welcome Messages) ---------- */
        function renderNoticeAt(index) {
            if (!Array.isArray(adminNoticesList) || adminNoticesList.length === 0) return;
            const total = adminNoticesList.length;
            currentNoticeIdx = Math.max(0, Math.min(index, total - 1));
            const n = adminNoticesList[currentNoticeIdx];

            const titleEl = document.getElementById('adminNotifTitle');
            const timeEl = document.getElementById('adminNotifTime');
            const imgWrap = document.getElementById('adminNotifImgWrap');
            const imgEl = document.getElementById('adminNotifImg');
            const bodyEl = document.getElementById('adminNotifBody');
            const linkEl = document.getElementById('adminNotifLink');
            const pagerLabel = document.getElementById('notifPagerLabel');
            const prevBtn = document.getElementById('notifPrevBtn');
            const nextBtn = document.getElementById('notifNextBtn');

            if (titleEl) titleEl.textContent = n.title || 'নোটিফিকেশন';
            if (timeEl) {
                timeEl.innerHTML = n.created_at ? ('<i class="fa-regular fa-clock"></i> ' + n.created_at) : '';
            }
            if (imgWrap && imgEl) {
                if (n.image_url) {
                    imgEl.src = n.image_url;
                    imgEl.alt = n.title || 'Notice';
                    imgWrap.style.display = '';
                } else {
                    imgWrap.style.display = 'none';
                    imgEl.removeAttribute('src');
                }
            }
            if (bodyEl) {
                if (n.message) {
                    bodyEl.textContent = n.message;
                    bodyEl.style.display = '';
                } else {
                    bodyEl.style.display = 'none';
                }
            }
            if (linkEl) {
                if (n.link) {
                    linkEl.href = n.link;
                    linkEl.style.display = '';
                } else {
                    linkEl.style.display = 'none';
                }
            }
            if (pagerLabel) {
                pagerLabel.textContent = 'নোটিশ ' + (currentNoticeIdx + 1) + ' / ' + total;
            }
            if (prevBtn) prevBtn.disabled = currentNoticeIdx <= 0;
            if (nextBtn) nextBtn.disabled = currentNoticeIdx >= total - 1;
        }

        function stepNotice(delta) {
            renderNoticeAt(currentNoticeIdx + delta);
        }

        function openNotifModal(idx) {
            if (!Array.isArray(adminNoticesList) || adminNoticesList.length === 0) {
                showToast('বর্তমানে নোটিশ বোর্ডে কোনো সক্রিয় নোটিশ নেই।');
                return;
            }
            renderNoticeAt(typeof idx === 'number' ? idx : 0);
            const sheet = document.getElementById('adminNotifModal');
            if (sheet) {
                sheet.classList.add('open');
                document.body.style.overflow = 'hidden';
            }
        }

        function closeNotifModal() {
            const sheet = document.getElementById('adminNotifModal');
            if (sheet) {
                sheet.classList.remove('open');
                if (!document.querySelector('.modal-backdrop.open') && !document.querySelector('.services-hub-backdrop.open')) {
                    document.body.style.overflow = '';
                }
            }
        }

        /* ---------- Automatic Push Token Collection on Login / Dashboard Load (WebView + Browser) ---------- */
        window.collectAndSyncPushToken = async function (forcePrompt) {
            try {
                let tokenValue = '';
                let platform = 'web';

                if (window.AndroidBridge && typeof window.AndroidBridge.getPushToken === 'function') {
                    tokenValue = String(window.AndroidBridge.getPushToken() || '');
                    platform = 'android-webview';
                } else if (window.NativePush && typeof window.NativePush.getToken === 'function') {
                    tokenValue = String(window.NativePush.getToken() || '');
                    platform = 'webview';
                } else if (window.FlutterChannel && typeof window.FlutterChannel.postMessage === 'function') {
                    try { window.FlutterChannel.postMessage(JSON.stringify({ event: 'request_push_token', user_id: currentUserId })); } catch (e) {}
                }

                if (!tokenValue && 'serviceWorker' in navigator && 'PushManager' in window) {
                    const reg = await navigator.serviceWorker.ready.catch(function () { return null; });
                    if (reg && reg.pushManager) {
                        if ('Notification' in window && Notification.permission === 'default' && forcePrompt) {
                            await Notification.requestPermission().catch(function () {});
                        }
                        if (!('Notification' in window) || Notification.permission === 'granted') {
                            let sub = await reg.pushManager.getSubscription().catch(function () { return null; });
                            if (!sub && window.VAPID_PUBLIC_KEY) {
                                sub = await reg.pushManager.subscribe({
                                    userVisibleOnly: true,
                                    applicationServerKey: window.VAPID_PUBLIC_KEY
                                }).catch(function () { return null; });
                            }
                            if (sub) {
                                tokenValue = JSON.stringify(sub.toJSON ? sub.toJSON() : sub);
                                platform = 'webpush';
                            }
                        }
                    }
                }

                if (!tokenValue) {
                    const storageKey = 'pro_push_token_' + (currentUserId || 'guest');
                    tokenValue = localStorage.getItem(storageKey) || '';
                    if (!tokenValue) {
                        const rawSig = [
                            currentUserId || 'u',
                            navigator.userAgent || '',
                            screen.width + 'x' + screen.height,
                            Intl.DateTimeFormat().resolvedOptions().timeZone || 'Asia/Dhaka',
                            Math.random().toString(36).slice(2, 12)
                        ].join('|');
                        let hash = 0;
                        for (let i = 0; i < rawSig.length; i++) {
                            hash = ((hash << 5) - hash) + rawSig.charCodeAt(i);
                            hash |= 0;
                        }
                        tokenValue = 'tok_' + Math.abs(hash).toString(36) + '_' + Date.now().toString(36);
                        localStorage.setItem(storageKey, tokenValue);
                    }
                    platform = /wv|webview|android/i.test(navigator.userAgent) ? 'webview' : 'browser';
                }

                window.__USER_PUSH_TOKEN__ = tokenValue;
                try { sessionStorage.setItem('user_push_token', tokenValue); } catch (e) {}

                if (pushTokenEndpoint && tokenValue) {
                    fetch(pushTokenEndpoint, {
                        method: 'POST',
                        credentials: 'same-origin',
                        headers: {
                            'Content-Type': 'application/json',
                            'X-CSRF-TOKEN': csrfToken,
                            'Accept': 'application/json',
                            'X-Requested-With': 'XMLHttpRequest'
                        },
                        body: JSON.stringify({
                            token: tokenValue,
                            fcm_token: tokenValue,
                            device_token: tokenValue,
                            platform: platform,
                            user_id: currentUserId
                        })
                    }).catch(function () {});
                }
            } catch (err) {}
        };

        window.addEventListener('DOMContentLoaded', function () {
            ensurePersistentBarsVisible();
            if (isDashboardUnlocked) {
                window.collectAndSyncPushToken(false);
                if (Array.isArray(adminNoticesList) && adminNoticesList.length > 0) {
                    let alreadyShownThisSession = false;
                    try {
                        alreadyShownThisSession = sessionStorage.getItem('dashboard_notice_board_seen') === '1';
                    } catch (e) {}

                    if (!alreadyShownThisSession) {
                        try { sessionStorage.setItem('dashboard_notice_board_seen', '1'); } catch (e) {}
                        setTimeout(function () { openNotifModal(0); }, 120);
                    }
                }
            }
        });

        async function submitDashboardPinGate(e) {
            e.preventDefault();
            const pinInput = document.getElementById('gatePinInput');
            const errBox = document.getElementById('gateErrBox');
            const btn = document.getElementById('gatePinBtn');
            const pin = pinInput.value.trim();

            if (!pin) return;
            errBox.classList.remove('show');
            btn.disabled = true;
            btn.textContent = 'যাচাই হচ্ছে...';

            try {
                const res = await fetch("{{ route('user.dashboard.pin.verify') }}", {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': csrfToken,
                        'Accept': 'application/json'
                    },
                    body: JSON.stringify({ pin: pin })
                });
                const data = await res.json().catch(function () { return {}; });

                if (res.ok && data.verified) {
                    document.body.classList.remove('pin-locked');
                    const gate = document.getElementById('dashboardPinGate');
                    if (gate) gate.remove();
                    ensurePersistentBarsVisible();
                    window.collectAndSyncPushToken(true);
                    if (Array.isArray(adminNoticesList) && adminNoticesList.length > 0) {
                        try { sessionStorage.setItem('dashboard_notice_board_seen', '1'); } catch (err2) {}
                        setTimeout(function () { openNotifModal(0); }, 120);
                    }
                } else {
                    errBox.textContent = data.message || 'ভুল PIN দিয়েছেন! সঠিক Security PIN দিন।';
                    errBox.classList.add('show');
                    pinInput.value = '';
                    pinInput.focus();
                }
            } catch (err) {
                errBox.textContent = 'সার্ভারের সাথে সংযোগ করা যায়নি। আবার চেষ্টা করুন।';
                errBox.classList.add('show');
            } finally {
                btn.disabled = false;
                btn.textContent = 'Unlock Dashboard';
            }
        }

        function openLevelsModal() {
            syncUpgradeCharge();
            openModal('levelsModal');
        }
        function selectLevelForUpgrade(levelId, levelName, fee) {
            const sel = document.getElementById('upgradeLevelSelect');
            if (sel) sel.value = String(levelId);
            syncUpgradeCharge();
            document.getElementById('upgradePin').focus();
        }
        function syncUpgradeCharge() {
            const sel = document.getElementById('upgradeLevelSelect');
            const box = document.getElementById('upgradeChargeBox');
            if (!sel || !box) return;
            const opt = sel.options[sel.selectedIndex];
            const fee = opt ? parseFloat(opt.getAttribute('data-fee') || 0) : 0;
            box.textContent = 'Selected Registration Charge: ' + (fee > 0 ? '৳ ' + fee.toFixed(2) : 'FREE (৳ 0.00)');
        }

        function openBalanceModal() {
            hideBalResult();
            openModal('balanceModal');
        }
        function hideBalResult() {
            const box = document.getElementById('balanceResultBox');
            box.classList.remove('show');
            box.textContent = '';
        }
        function checkSelectedBalance() {
            const checked = document.querySelector('input[name="balType"]:checked');
            const type = checked ? checked.value : 'main';
            const labels = { main: 'Main balance', bank: 'Bank balance', drive: 'Drive balance' };
            const box = document.getElementById('balanceResultBox');
            box.textContent = labels[type] + ': ' + (walletBalances[type] || '৳ 0.00');
            box.classList.add('show');
        }

        function openAddMoneyModal() {
            toggleModalPersonal();
            openModal('addMoneyModal');
        }
        function toggleModalPersonal() {
            const pm = document.getElementById('modalPayMethod');
            const box = document.getElementById('modalPersonalBox');
            const provInput = document.getElementById('modalProvider');
            if (!pm) return;
            const opt = pm.options[pm.selectedIndex];
            if (provInput && opt) {
                provInput.value = opt.getAttribute('data-provider') || 'bkash';
            }
            const isPersonal = pm.value.indexOf('personal:') === 0;
            box.style.display = isPersonal ? 'block' : 'none';
            if (isPersonal && opt) {
                const num = opt.getAttribute('data-num') || '';
                const inst = opt.getAttribute('data-inst') || '';
                document.getElementById('modalPersonalInst').textContent = (num ? num + ' — ' : '') + inst;
            }
        }
        function copyModalNum() {
            const pm = document.getElementById('modalPayMethod');
            const num = pm && pm.options[pm.selectedIndex] ? pm.options[pm.selectedIndex].getAttribute('data-num') : '';
            if (!num) return;
            const done = function () { showToast('নম্বর কপি হয়েছে: ' + num); };
            if (navigator.clipboard && navigator.clipboard.writeText) {
                navigator.clipboard.writeText(num).then(done, done);
            } else {
                const ta = document.createElement('textarea');
                ta.value = num;
                document.body.appendChild(ta);
                ta.select();
                try { document.execCommand('copy'); } catch (err) {}
                document.body.removeChild(ta);
                done();
            }
        }
        document.getElementById('addMoneyForm').addEventListener('submit', function () {
            const btn = document.getElementById('addMoneySubmit');
            btn.disabled = true;
            btn.textContent = 'প্রসেস হচ্ছে...';
        });

        (function () {
            const promo = document.getElementById('promo');
            if (!promo) return;
            const slides = Array.from(promo.querySelectorAll('.promo-slide'));
            const dots = Array.from(document.querySelectorAll('.promo-dot'));
            if (!slides.length) return;
            let current = 0;
            let timer = null;
            const autoSlideIntervalMs = 3200;

            function setSlide(idx) {
                const total = slides.length;
                const nextIdx = ((idx % total) + total) % total;
                const prevIdx = current;

                slides.forEach(function (s, i) {
                    s.classList.remove('active', 'prev-slide');
                    if (i === nextIdx) {
                        s.classList.add('active');
                    } else if (i === prevIdx && prevIdx !== nextIdx && total > 1) {
                        s.classList.add('prev-slide');
                    }
                });
                dots.forEach(function (d, i) {
                    d.classList.toggle('active', i === nextIdx);
                });
                current = nextIdx;
            }

            function stop() {
                if (timer) {
                    clearInterval(timer);
                    timer = null;
                }
            }

            function start() {
                if (slides.length < 2) return;
                stop();
                timer = setInterval(function () {
                    if (!document.hidden) {
                        setSlide(current + 1);
                    }
                }, autoSlideIntervalMs);
            }

            dots.forEach(function (d) {
                d.addEventListener('click', function () {
                    const targetSlide = parseInt(d.getAttribute('data-slide'), 10);
                    if (!isNaN(targetSlide)) {
                        setSlide(targetSlide);
                        start();
                    }
                });
            });

            let touchStartX = 0;
            promo.addEventListener('touchstart', function (e) {
                if (e.touches && e.touches.length) {
                    touchStartX = e.touches[0].clientX;
                }
            }, { passive: true });
            promo.addEventListener('touchend', function (e) {
                if (!e.changedTouches || !e.changedTouches.length || slides.length < 2) return;
                const diffX = e.changedTouches[0].clientX - touchStartX;
                if (Math.abs(diffX) > 35) {
                    if (diffX < 0) setSlide(current + 1);
                    else setSlide(current - 1);
                    start();
                }
            }, { passive: true });

            document.addEventListener('visibilitychange', function () {
                if (document.hidden) stop();
                else start();
            });
            window.addEventListener('pageshow', start);
            setSlide(0);
            start();
        })();

        /* ---------- Instant Push Notification for Add Money & Account Alerts (No Welcome) ---------- */
        (function () {
            const pushQueue = @json($sessionPushQueue);
            const flashSuccess = @json($cleanSuccess);

            function showBrowserNotification(title, body, url, tag) {
                if (!('Notification' in window)) return;
                if (isWelcomeText(title) || isWelcomeText(body)) return;

                const dispatch = function () {
                    try {
                        if (navigator.serviceWorker && navigator.serviceWorker.ready) {
                            navigator.serviceWorker.ready.then(function (reg) {
                                reg.showNotification(title, {
                                    body: body,
                                    data: { url: url || window.location.href },
                                    tag: tag || ('notif-' + Date.now()),
                                    renotify: true
                                });
                            }).catch(function () {
                                new Notification(title, { body: body });
                            });
                        } else {
                            new Notification(title, { body: body });
                        }
                    } catch (e) {}
                };

                if (Notification.permission === 'granted') {
                    dispatch();
                } else if (Notification.permission !== 'denied') {
                    Notification.requestPermission().then(function (perm) {
                        if (perm === 'granted') dispatch();
                    }).catch(function () {});
                }
            }

            if (Array.isArray(pushQueue) && pushQueue.length > 0) {
                pushQueue.forEach(function (item) {
                    const t = item.title || 'Add Money সফল হয়েছে!';
                    const b = item.body || item.message || '';
                    if (!isWelcomeText(t) && !isWelcomeText(b)) {
                        showBrowserNotification(t, b, item.url, 'add-money-' + (item.reference || Date.now()));
                        if (b) showToast(b);
                    }
                });
            } else if (flashSuccess && !isWelcomeText(flashSuccess) && String(flashSuccess).indexOf('সফল') !== -1) {
                showBrowserNotification('{{ $siteName }}', String(flashSuccess), window.location.href, 'flash-success');
            }

            if ('Notification' in window && Notification.permission === 'default') {
                const askOnce = function () {
                    Notification.requestPermission().then(function () {
                        if (window.collectAndSyncPushToken) window.collectAndSyncPushToken(false);
                    }).catch(function () {});
                    document.removeEventListener('click', askOnce);
                };
                document.addEventListener('click', askOnce, { once: true });
            }
        })();
    </script>
</body>
</html>
