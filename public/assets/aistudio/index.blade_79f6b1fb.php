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

    $rawUserAvatar = trim((string) (
        $user->avatar
        ?? $user->profile_photo_path
        ?? $user->profile_photo
        ?? $user->photo
        ?? $user->image
        ?? ''
    ));
    $userAvatarUrl = $normalizeStorageUrl($rawUserAvatar);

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

        if ($title !== '') $defaultTile['label'] = $title;
        if ($iconClass !== '') $defaultTile['icon'] = $iconClass;
        if ($from !== '') $defaultTile['from'] = $from;
        if ($to !== '') $defaultTile['to'] = $to;
        if (!empty($ov->resolved_href)) $defaultTile['href'] = $ov->resolved_href;
        if ($ov->is_image_icon && !empty($ov->resolved_image_url)) $defaultTile['image_url'] = $ov->resolved_image_url;
        if (!empty($ov->open_new_tab)) $defaultTile['external'] = true;
        return $defaultTile;
    };

    $sendMoneyUrl = \Illuminate\Support\Facades\Route::has('user.send-money') ? route('user.send-money') : url('/user/send-money');
    $historyUrl   = \Illuminate\Support\Facades\Route::has('user.history') ? route('user.history') : url('/user/history');
    $logoutUrl    = \Illuminate\Support\Facades\Route::has('user.logout') ? route('user.logout') : url('/user/logout');
    $loginRedirectUrl = \Illuminate\Support\Facades\Route::has('user.login')
        ? route('user.login')
        : (\Illuminate\Support\Facades\Route::has('login') ? route('login') : url('/user/login'));

    $pushTokenEndpoint = \Illuminate\Support\Facades\Route::has('user.fcm-token.store')
        ? route('user.fcm-token.store')
        : (\Illuminate\Support\Facades\Route::has('user.push-token.store')
            ? route('user.push-token.store')
            : url('/user/fcm-token'));

    $quickTiles = [
        $applyIconOverride(['action' => 'add_money', 'label' => 'Add Balance', 'icon' => 'fa-solid fa-sack-dollar', 'from' => '#065f46', 'to' => '#10b981', 'glow' => 'rgba(16,185,129,0.45)', 'href' => null], 'add-balance'),
        $applyIconOverride(['label' => 'Send Money', 'icon' => 'fa-solid fa-paper-plane', 'from' => '#3730a3', 'to' => '#6366f1', 'glow' => 'rgba(99,102,241,0.45)', 'href' => $sendMoneyUrl], 'send-money'),
        $applyIconOverride(['label' => 'Add User', 'icon' => 'fa-solid fa-user-plus', 'from' => '#0284c7', 'to' => '#38bdf8', 'glow' => 'rgba(14,165,233,0.45)', 'href' => $resolveFolderViewOrRoute('user.add-user', 'Add-user', '/user/add-user')], 'add-user'),
        $applyIconOverride(['label' => 'My users', 'icon' => 'fa-solid fa-users', 'from' => '#6d28d9', 'to' => '#a78bfa', 'glow' => 'rgba(124,58,237,0.45)', 'href' => $resolveFolderViewOrRoute('user.users', 'My-users', '/user/users')], 'my-users'),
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
        $applyIconOverride(['label' => 'WhatsApp', 'icon' => 'fa-brands fa-whatsapp', 'from' => '#15803d', 'to' => '#22c55e', 'glow' => 'rgba(34,197,94,0.45)', 'href' => $resolveSiteSettingLink(['whatsapp_url', 'whatsapp_link', 'whatsapp'], 'https://whatsapp.com'), 'external' => true], 'whatsapp'),
        $applyIconOverride(['label' => 'Telegram', 'icon' => 'fa-brands fa-telegram', 'from' => '#0284c7', 'to' => '#38bdf8', 'glow' => 'rgba(14,165,233,0.45)', 'href' => $resolveSiteSettingLink(['telegram_url', 'telegram_link', 'telegram'], 'https://t.me'), 'external' => true], 'telegram'),
        $applyIconOverride(['label' => 'YouTube', 'icon' => 'fa-brands fa-youtube', 'from' => '#b91c1c', 'to' => '#f87171', 'glow' => 'rgba(239,68,68,0.45)', 'href' => $resolveSiteSettingLink(['youtube_url', 'youtube_link', 'youtube'], 'https://youtube.com'), 'external' => true], 'youtube'),
        $applyIconOverride(['label' => 'Shopping', 'icon' => 'fa-solid fa-basket-shopping', 'from' => '#1e293b', 'to' => '#475569', 'glow' => 'rgba(51,65,85,0.45)', 'href' => $shoppingTarget, 'external' => $isShoppingExternal], 'shopping'),
    ];

    $securityAndSettings = [
        $applyIconOverride(['label' => 'Password',    'icon' => 'fa-solid fa-lock',          'from' => '#be123c', 'to' => '#fb7185', 'glow' => 'rgba(225,29,72,0.42)',  'href' => $resolveFolderViewOrRoute('user.security.password', 'Security/Password', '/user/security/password')], 'password'),
        $applyIconOverride(['label' => 'PIN',         'icon' => 'fa-solid fa-key',           'from' => '#4338ca', 'to' => '#818cf8', 'glow' => 'rgba(99,102,241,0.42)', 'href' => $resolveFolderViewOrRoute('user.security.pin', 'Security/Pin', '/user/security/pin')], 'pin'),
        $applyIconOverride(['label' => 'Device lock', 'icon' => 'fa-solid fa-fingerprint',   'from' => '#0f766e', 'to' => '#2dd4bf', 'glow' => 'rgba(20,184,166,0.42)', 'href' => $resolveFolderViewOrRoute('user.security.device', 'Security/Device', '/user/security/device')], 'device-lock'),
        $applyIconOverride(['label' => 'Two-step',    'icon' => 'fa-solid fa-shield-halved', 'from' => '#1d4ed8', 'to' => '#60a5fa', 'glow' => 'rgba(37,99,235,0.42)',  'href' => $resolveFolderViewOrRoute('user.security.two-step', 'Security/Two-step', '/user/security/two-step')], 'two-step'),
        $applyIconOverride(['label' => 'Support',     'icon' => 'fa-solid fa-headset',       'from' => '#0369a1', 'to' => '#38bdf8', 'glow' => 'rgba(14,165,233,0.42)', 'href' => $resolveFolderViewOrRoute('user.support', 'Support', '/user/support')], 'support'),
        $applyIconOverride(['label' => 'Profile',     'icon' => 'fa-solid fa-id-badge',      'from' => '#7e22ce', 'to' => '#c084fc', 'glow' => 'rgba(147,51,234,0.42)', 'href' => $resolveFolderViewOrRoute('user.profile', 'Profile', '/user/profile')], 'profile'),
    ];

    $noticeTile = $applyIconOverride(['label' => 'Notice', 'icon' => 'fa-solid fa-envelope-open-text', 'from' => '#b45309', 'to' => '#fbbf24', 'glow' => 'rgba(217,119,6,0.42)'], 'notice');
    $logoutTile = $applyIconOverride(['label' => 'Logout', 'icon' => 'fa-solid fa-power-off', 'from' => '#be123c', 'to' => '#f43f5e', 'glow' => 'rgba(225,29,72,0.48)', 'href' => $logoutUrl], 'logout');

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
            $query->where(function ($q) use ($nowTs) { $q->whereNull('starts_at')->orWhere('starts_at', '<=', $nowTs); });
        }
        if (\Illuminate\Support\Facades\Schema::hasColumn('dashboard_banners', 'ends_at')) {
            $query->where(function ($q) use ($nowTs) { $q->whereNull('ends_at')->orWhere('ends_at', '>=', $nowTs); });
        }
        if (\Illuminate\Support\Facades\Schema::hasColumn('dashboard_banners', 'sort_order')) {
            $query->orderBy('sort_order', 'asc');
        }
        foreach ($query->orderBy('id', 'desc')->get() as $r) {
            $imgUrl = $normalizeStorageUrl(trim((string) ($r->image_path ?? $r->image ?? $r->banner ?? '')));
            $linkUrl = trim((string) ($r->target_url ?? $r->link ?? $r->url ?? ''));
            $isSafeLink = $linkUrl !== '' && \Illuminate\Support\Str::startsWith($linkUrl, ['https://', 'http://', '/']) && !\Illuminate\Support\Str::startsWith($linkUrl, ['//']);
            if ($imgUrl) {
                $adminBanners->push(['image_url' => $imgUrl, 'link' => $isSafeLink ? $linkUrl : '']);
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
                foreach ($query->orderBy('id', 'desc')->get() as $r) {
                    $imgUrl = $normalizeStorageUrl(trim((string) ($r->image_path ?? $r->image ?? $r->banner ?? $r->banner_image ?? $r->photo ?? '')));
                    $linkUrl = trim((string) ($r->target_url ?? $r->link ?? $r->url ?? ''));
                    $isSafeLink = $linkUrl !== '' && \Illuminate\Support\Str::startsWith($linkUrl, ['https://', 'http://', '/']) && !\Illuminate\Support\Str::startsWith($linkUrl, ['//']);
                    if ($imgUrl) {
                        $adminBanners->push(['image_url' => $imgUrl, 'link' => $isSafeLink ? $linkUrl : '']);
                    }
                }
                if ($adminBanners->isNotEmpty()) break;
            }
        }
    }

    // Dynamic Active Notifications / Notices merged from ALL Admin tables (newest first, welcome excluded)
    $adminNotifications = collect();
    $seenNotifKeys = [];
    foreach (['notifications', 'notices', 'admin_notifications', 'announcements'] as $nTable) {
        if (!\Illuminate\Support\Facades\Schema::hasTable($nTable)) {
            continue;
        }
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
        foreach ($query->orderBy('id', 'desc')->limit(25)->get() as $n) {
            $nTitle  = trim((string) ($n->title ?? $n->subject ?? $n->heading ?? 'নোটিফিকেশন'));
            $nBody   = trim((string) ($n->message ?? $n->body ?? $n->description ?? $n->content ?? ''));
            $nImgRaw = trim((string) ($n->image ?? $n->banner ?? $n->photo ?? $n->image_path ?? ''));
            $rawLink = trim((string) ($n->link ?? $n->url ?? $n->action_url ?? ''));
            $safeLink = ($rawLink !== '' && \Illuminate\Support\Str::startsWith($rawLink, ['https://', 'http://', '/']) && !\Illuminate\Support\Str::startsWith($rawLink, ['//']))
                ? $rawLink
                : '';
            $nImgUrl = $normalizeStorageUrl($nImgRaw);
            $ts = !empty($n->created_at) ? \Illuminate\Support\Carbon::parse($n->created_at)->timestamp : 0;
            $nDate = $ts > 0 ? \Illuminate\Support\Carbon::createFromTimestamp($ts)->format('d M Y, h:i A') : '';

            $combinedLower = strtolower($nTitle . ' ' . $nBody);
            $isWelcomeNotice = str_contains($combinedLower, 'welcome') || str_contains($nTitle . ' ' . $nBody, 'স্বাগতম');
            $dedupeKey = $nTitle . '|' . $nBody;

            if (!$isWelcomeNotice && ($nTitle !== '' || $nBody !== '' || $nImgUrl !== null) && !isset($seenNotifKeys[$dedupeKey])) {
                $seenNotifKeys[$dedupeKey] = true;
                $adminNotifications->push([
                    'id'         => $nTable . '_' . ($n->id ?? uniqid('n_')),
                    'title'      => $nTitle,
                    'message'    => $nBody,
                    'image_url'  => $nImgUrl,
                    'link'       => $safeLink,
                    'created_at' => $nDate,
                    'timestamp'  => $ts,
                ]);
            }
        }
    }
    $adminNotifications = $adminNotifications->sortByDesc('timestamp')->take(30)->values();
    $unreadNotices = $adminNotifications->count();

    $dashboardPinVerified = (bool) session('dashboard_pin_verified', false);

    $rawSuccess = session('success');
    $cleanSuccess = null;
    if (!empty($rawSuccess)) {
        $sLower = strtolower((string) $rawSuccess);
        if (!str_contains($sLower, 'welcome') && !str_contains((string) $rawSuccess, 'স্বাগতম')) {
            $cleanSuccess = (string) $rawSuccess;
        }
    }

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
            --navy: #0f172a; --navy-2: #1e3a8a; --blue: #2563eb; --sky: #0ea5e9;
            --emerald: #059669; --emerald-2: #10b981; --rose: #e11d48; --amber: #d97706;
            --text: #0f172a; --text-2: #1e293b; --muted: #64748b; --line: #e2e8f0;
            --surface: #ffffff; --surface-tint: #f8fafc; --page: #eef3fc;
            --r-xl: 28px; --r-lg: 22px; --r-md: 15px;
            --shadow-card: 0 18px 40px -12px rgba(15, 23, 42, 0.08), 0 4px 12px -2px rgba(37, 99, 235, 0.05), inset 0 1px 0 rgba(255, 255, 255, 0.9);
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
            color: var(--text); min-height: 100vh; line-height: 1.5;
            padding-top: 82px; padding-bottom: calc(108px + env(safe-area-inset-bottom));
            -webkit-font-smoothing: antialiased;
        }
        body.pin-locked .dashboard-shell { filter: blur(11px); pointer-events: none; user-select: none; }
        a { color: inherit; text-decoration: none; }
        button, input, select { font: inherit; color: inherit; }
        :focus-visible { outline: none; box-shadow: var(--focus); border-radius: 12px; }
        [hidden] { display: none !important; }

        /* ---------- PIN Gate ---------- */
        .pin-gate-overlay {
            position: fixed; inset: 0; z-index: 1500;
            background: linear-gradient(160deg, rgba(15, 23, 42, 0.92), rgba(17, 24, 94, 0.96));
            backdrop-filter: blur(10px); display: flex; align-items: center; justify-content: center; padding: 18px;
        }
        .pin-gate-card {
            width: 100%; max-width: 410px; background: var(--surface); border-radius: var(--r-xl);
            padding: 28px 24px; box-shadow: 0 32px 70px rgba(0, 0, 0, 0.48); text-align: center;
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

        /* ---------- Fixed Header ---------- */
        .app-header {
            position: fixed; top: 0; left: 0; right: 0; width: 100%; z-index: 1050;
            background: linear-gradient(135deg, rgba(9, 13, 30, 0.97) 0%, rgba(17, 24, 94, 0.96) 55%, rgba(29, 78, 216, 0.92) 100%);
            backdrop-filter: saturate(190%) blur(20px); -webkit-backdrop-filter: saturate(190%) blur(20px);
            border-bottom: 1px solid rgba(147, 197, 253, 0.2);
            padding: calc(10px + env(safe-area-inset-top)) clamp(14px, 3vw, 32px) 10px;
            display: flex; align-items: center; justify-content: space-between; gap: 12px;
            box-shadow: 0 12px 32px -6px rgba(15, 23, 42, 0.36); color: #ffffff; transform: none !important;
        }
        .header-left { display: flex; align-items: center; gap: 10px; min-width: 0; flex: 1 1 auto; }
        .company-logo-box {
            width: clamp(38px, 3.6vw, 46px); height: clamp(38px, 3.6vw, 46px); border-radius: 13px;
            border: 1.5px solid rgba(255, 255, 255, 0.24); background: #ffffff; color: var(--navy);
            display: inline-flex; align-items: center; justify-content: center; overflow: hidden; flex-shrink: 0;
            box-shadow: 0 6px 16px rgba(0, 0, 0, 0.25); font-size: 17px;
        }
        .company-logo-box img { width: 100%; height: 100%; object-fit: contain; display: block; padding: 2px; }
        .header-brand-wrap { min-width: 0; }
        .header-brand {
            font-size: clamp(14.5px, 1.55vw, 19.5px); font-weight: 800; color: #ffffff;
            letter-spacing: .015em; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; line-height: 1.2;
        }
        .header-app-tag {
            display: inline-flex; align-items: center; gap: 4px; font-size: 10px; font-weight: 700;
            color: #93c5fd; letter-spacing: .04em; text-transform: uppercase; line-height: 1.1;
        }
        .header-right { display: flex; align-items: center; justify-content: flex-end; gap: 7px; flex-shrink: 0; }
        .pro-notif-btn {
            position: relative; height: 38px; padding: 0 10px; border-radius: 999px;
            border: 1px solid rgba(147, 197, 253, 0.35); background: rgba(255, 255, 255, 0.12);
            color: #ffffff; display: inline-flex; align-items: center; gap: 5px; cursor: pointer; flex-shrink: 0;
            transition: transform .15s ease, background-color .15s ease;
        }
        .pro-notif-btn:hover { transform: translateY(-1px); background: rgba(255, 255, 255, 0.2); }
        .pro-notif-btn i { font-size: 15.5px; color: #60a5fa; }
        .pro-notif-badge {
            min-width: 18px; height: 18px; padding: 0 5px; border-radius: 999px;
            background: linear-gradient(135deg, #f43f5e, #e11d48); color: #ffffff;
            font-size: 10px; font-weight: 800; display: inline-flex; align-items: center; justify-content: center;
            box-shadow: 0 3px 8px rgba(225, 29, 72, 0.45);
        }
        .pro-pulse-dot {
            position: absolute; top: 5px; left: 19px; width: 7px; height: 7px; border-radius: 50%;
            background: #fb7185; box-shadow: 0 0 0 0 rgba(251, 113, 133, 0.7); animation: pulseRing 2s infinite;
        }
        @keyframes pulseRing {
            0% { box-shadow: 0 0 0 0 rgba(251, 113, 133, 0.7); }
            70% { box-shadow: 0 0 0 7px rgba(251, 113, 133, 0); }
            100% { box-shadow: 0 0 0 0 rgba(251, 113, 133, 0); }
        }
        .pro-level-btn {
            height: 38px; padding: 0 10px 0 4px; border-radius: 999px;
            border: 1px solid rgba(253, 230, 138, 0.45);
            background: linear-gradient(135deg, rgba(245, 158, 11, 0.22), rgba(217, 119, 6, 0.14));
            color: #fde68a; display: inline-flex; align-items: center; gap: 5px; cursor: pointer; flex-shrink: 0;
        }
        .vip-crown-circle {
            width: 28px; height: 28px; border-radius: 50%;
            background: linear-gradient(145deg, #fcd34d, #f59e0b 55%, #b45309); color: #fff;
            display: inline-flex; align-items: center; justify-content: center; font-size: 13px;
        }
        .pro-level-text { font-size: 10.5px; font-weight: 800; max-width: 78px; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
        .avatar-ring {
            width: clamp(38px, 3.6vw, 44px); height: clamp(38px, 3.6vw, 44px); border-radius: 50%;
            border: 2px solid #38bdf8; background: linear-gradient(145deg, #1e293b, #0f172a);
            color: #ffffff; display: inline-flex; align-items: center; justify-content: center;
            overflow: hidden; flex-shrink: 0; font-size: 16px;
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
            border: 1px solid rgba(203, 213, 225, 0.72); border-radius: var(--r-xl);
            box-shadow: var(--shadow-card); padding: clamp(18px, 2.6vw, 30px); margin-bottom: 18px;
        }

        /* ---------- Services Hub Drawer ---------- */
        .services-hub-backdrop {
            display: none; position: fixed; inset: 0; height: 100dvh; z-index: 1550;
            background: rgba(15, 23, 42, 0.72); backdrop-filter: blur(8px);
            align-items: flex-end; justify-content: center;
        }
        @media (min-width: 640px) { .services-hub-backdrop { align-items: center; padding: 22px; } }
        .services-hub-backdrop.open { display: flex; }
        .services-hub-card {
            width: 100%; max-width: 760px; max-height: 86dvh; overflow-y: auto;
            background: var(--surface); border-radius: 28px 28px 0 0; padding: 14px 20px 26px;
            box-shadow: 0 30px 75px rgba(15, 23, 42, 0.5); animation: slideUpSheet .24s ease-out;
            border: 1px solid var(--line);
        }
        @media (min-width: 640px) { .services-hub-card { border-radius: 28px; padding: 24px 26px 28px; } }
        .hub-top-bar { display: flex; align-items: center; justify-content: space-between; gap: 12px; margin-bottom: 14px; }
        .hub-title-wrap { display: flex; align-items: center; gap: 11px; }
        .hub-badge-icon {
            width: 46px; height: 46px; border-radius: 15px;
            background: linear-gradient(135deg, #2563eb, #0ea5e9); color: #fff;
            display: flex; align-items: center; justify-content: center; font-size: 20px;
        }
        .hub-title { font-size: 19px; font-weight: 800; color: var(--navy); line-height: 1.25; }
        .hub-sub { font-size: 12.5px; color: var(--muted); font-weight: 600; }
        .hub-search-box { position: relative; margin-bottom: 16px; }
        .hub-search-box i { position: absolute; left: 14px; top: 50%; transform: translateY(-50%); color: var(--muted); font-size: 14px; }
        .hub-search-input {
            width: 100%; height: 44px; padding: 0 14px 0 38px; border: 1.5px solid #cbd5e1;
            border-radius: 14px; background: #f8fafc; color: var(--text); font-size: 14px; font-weight: 600; outline: none;
        }
        .hub-cat-label { font-size: 12.5px; font-weight: 800; color: var(--navy); text-transform: uppercase; letter-spacing: .04em; margin: 14px 0 10px; padding-left: 4px; }

        /* ---------- bKash-Style Notification Center Drawer ---------- */
        .notif-sheet-backdrop {
            display: none;
            position: fixed !important;
            top: 0; left: 0; right: 0; bottom: 0;
            width: 100%; height: 100vh; height: 100dvh;
            z-index: 1600 !important;
            background: rgba(6, 20, 46, 0.64);
            backdrop-filter: blur(5px); -webkit-backdrop-filter: blur(5px);
            align-items: flex-end; justify-content: center;
        }
        @media (min-width: 640px) { .notif-sheet-backdrop { align-items: center; padding: 20px; } }
        .notif-sheet-backdrop.open { display: flex !important; }
        .notif-sheet-card {
            width: 100%; max-width: 500px; max-height: 82vh; max-height: 82dvh;
            display: flex; flex-direction: column; overflow: hidden;
            background: var(--surface); border-radius: 24px 24px 0 0;
            box-shadow: 0 -10px 40px rgba(6, 20, 46, 0.35);
            animation: slideUpSheet .22s ease-out;
        }
        @media (min-width: 640px) { .notif-sheet-card { border-radius: 24px; max-height: 78dvh; } }
        @keyframes slideUpSheet { from { transform: translateY(28px); opacity: 0; } to { transform: translateY(0); opacity: 1; } }
        .sheet-handle { width: 40px; height: 4px; border-radius: 999px; background: #cbd5e1; margin: 10px auto 4px; flex-shrink: 0; }
        @media (min-width: 640px) { .sheet-handle { display: none; } }
        .notif-header {
            display: flex; align-items: center; justify-content: space-between; gap: 10px;
            padding: 10px 16px 12px; border-bottom: 1px solid var(--line); flex-shrink: 0;
        }
        .notif-header-left { display: flex; align-items: center; gap: 10px; min-width: 0; }
        .notif-header-icon {
            width: 38px; height: 38px; border-radius: 12px;
            background: linear-gradient(135deg, #0047ab, #0077ff); color: #fff;
            display: flex; align-items: center; justify-content: center; font-size: 16px; flex-shrink: 0;
        }
        .notif-header-title { font-size: 16.5px; font-weight: 800; color: var(--navy); line-height: 1.2; }
        .notif-header-sub { font-size: 11.5px; color: var(--muted); font-weight: 600; }
        .notif-header-actions { display: flex; align-items: center; gap: 8px; flex-shrink: 0; }
        .notif-mark-all {
            border: 1px solid #bfdbfe; background: #eff6ff; color: #0047ab;
            border-radius: 999px; padding: 5px 10px; font-size: 11px; font-weight: 800; cursor: pointer;
        }
        .notif-close-btn {
            width: 34px; height: 34px; border-radius: 50%; border: 1px solid var(--line);
            background: #f1f5f9; color: #334155; font-size: 20px; line-height: 1;
            display: flex; align-items: center; justify-content: center; cursor: pointer;
        }
        .notif-list-scroll {
            flex: 1 1 auto; overflow-y: auto; -webkit-overflow-scrolling: touch;
            padding-bottom: max(14px, env(safe-area-inset-bottom));
        }
        .notif-item {
            width: 100%; display: flex; align-items: flex-start; gap: 12px; padding: 14px 16px;
            background: var(--surface); border: 0; border-bottom: 1px solid #edf2f7;
            text-align: left; cursor: pointer; transition: background-color .14s ease;
        }
        .notif-item:active, .notif-item:hover { background: #f4f8ff; }
        .notif-item.unread { background: #f0f6ff; }
        .notif-item-avatar {
            width: 46px; height: 46px; border-radius: 14px; flex-shrink: 0;
            background: linear-gradient(145deg, #e0edff, #bfdbfe); color: #0047ab;
            display: flex; align-items: center; justify-content: center; font-size: 19px; overflow: hidden;
        }
        .notif-item-avatar img { width: 100%; height: 100%; object-fit: cover; display: block; }
        .notif-item-content { flex: 1; min-width: 0; }
        .notif-item-top { display: flex; align-items: center; justify-content: space-between; gap: 8px; }
        .notif-item-title {
            font-size: 14px; font-weight: 800; color: var(--navy); line-height: 1.3;
            overflow: hidden; text-overflow: ellipsis; white-space: nowrap;
        }
        .notif-unread-dot { width: 8px; height: 8px; border-radius: 50%; background: #0077ff; flex-shrink: 0; }
        .notif-item-msg {
            font-size: 12.5px; color: var(--muted); line-height: 1.45; margin-top: 3px;
            display: -webkit-box; -webkit-line-clamp: 2; -webkit-box-orient: vertical; overflow: hidden;
        }
        .notif-item-time { font-size: 11px; color: #94a3b8; font-weight: 600; margin-top: 5px; }
        .notif-empty { padding: 44px 20px; text-align: center; color: var(--muted); font-size: 14px; font-weight: 600; }
        .notif-empty i { font-size: 36px; color: #cbd5e1; margin-bottom: 10px; display: block; }
        .notif-detail-pane { padding: 16px; }
        .notif-back-btn {
            display: inline-flex; align-items: center; gap: 6px; border: 0;
            background: #eff6ff; color: #0047ab; padding: 6px 12px; border-radius: 999px;
            font-size: 12px; font-weight: 800; cursor: pointer; margin-bottom: 14px;
        }
        .notif-img-wrap { border-radius: 14px; overflow: hidden; border: 1px solid var(--line); margin-bottom: 12px; background: #0f172a; }
        .notif-img-wrap img { width: 100%; max-height: 240px; object-fit: cover; display: block; }
        .notif-detail-title { font-size: 17px; font-weight: 800; color: var(--navy); line-height: 1.35; }
        .notif-detail-time { font-size: 11.5px; color: var(--muted); font-weight: 600; margin: 4px 0 12px; }
        .notif-body-box {
            background: #f8fafc; border: 1px solid var(--line); border-radius: 14px;
            padding: 14px; margin-bottom: 14px; font-size: 14px; color: var(--text-2);
            line-height: 1.65; white-space: pre-line;
        }
        .notif-action-link {
            display: flex; align-items: center; justify-content: center; gap: 8px;
            width: 100%; height: 46px; border-radius: 13px;
            background: linear-gradient(135deg, #0047ab, #0077ff); color: #fff; font-size: 14px; font-weight: 800;
        }

        /* ---------- Account & Balance Strip ---------- */
        .acc-row {
            display: flex; align-items: center; justify-content: space-between; gap: 10px;
            padding: clamp(12px, 1.8vw, 16px) clamp(14px, 2vw, 20px); margin-bottom: clamp(18px, 2.4vw, 26px);
            background: linear-gradient(135deg, #f8faff 0%, #eff6ff 55%, #f0f9ff 100%);
            border: 1px solid rgba(191, 219, 254, 0.85); border-radius: 22px;
        }
        .acc-col { min-width: 0; }
        .acc-col.end { text-align: right; }
        .acc-label { font-size: 10.5px; font-weight: 800; color: var(--muted); text-transform: uppercase; letter-spacing: .07em; }
        .acc-value { font-size: clamp(14.5px, 1.55vw, 18.5px); font-weight: 800; color: var(--navy); margin-top: 2px; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
        .acc-value.level {
            color: var(--blue); background: #ffffff; border: 1px solid #bfdbfe;
            padding: 2px 10px; border-radius: 999px; font-size: clamp(11.5px, 1.25vw, 14px); display: inline-block;
        }
        .balance-btn {
            display: inline-flex; align-items: center; gap: 9px; cursor: pointer; flex-shrink: 0;
            background: linear-gradient(135deg, #0f172a 0%, #1e3a8a 100%); color: #ffffff;
            border: 1.5px solid rgba(125, 211, 252, 0.55); border-radius: 999px;
            padding: 9px 18px; font-size: clamp(13.5px, 1.4vw, 16px); font-weight: 800;
            box-shadow: 0 10px 22px -6px rgba(29, 78, 216, 0.48);
        }
        .taka {
            width: 26px; height: 26px; border-radius: 50%;
            background: linear-gradient(145deg, #38bdf8, #0284c7); color: #ffffff;
            display: inline-flex; align-items: center; justify-content: center; font-size: 13.5px; font-weight: 900;
        }

        /* ---------- 4-Column Tile Grid ---------- */
        .grid-4 { display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)); gap: clamp(18px, 2.4vw, 28px) clamp(8px, 1.4vw, 18px); }
        .tile {
            width: 100%; display: flex; flex-direction: column; align-items: center; gap: 11px;
            text-align: center; min-width: 0; padding: clamp(8px, 1.2vw, 12px) 4px;
            background: transparent; border: none; cursor: pointer; border-radius: var(--r-lg); color: var(--text-2);
            transition: background-color .16s ease, transform .14s ease;
        }
        .tile:hover { background: rgba(239, 246, 255, 0.92); }
        .tile:active { transform: scale(.96); }
        .tile-icon {
            position: relative; width: clamp(78px, 9vw, 112px); height: clamp(78px, 9vw, 112px);
            border-radius: clamp(24px, 2.8vw, 32px); display: flex; align-items: center; justify-content: center;
            font-size: clamp(34px, 3.8vw, 46px); color: #ffffff;
            background: linear-gradient(145deg, var(--from), var(--to));
            border: 1px solid rgba(255, 255, 255, 0.36);
            box-shadow: 0 16px 30px -8px var(--glow, rgba(15, 23, 42, 0.38)), inset 0 2px 2px rgba(255, 255, 255, 0.52), inset 0 -4px 8px rgba(0, 0, 0, 0.18);
            overflow: hidden;
        }
        .tile-icon::before {
            content: ""; position: absolute; top: 4px; left: 10%; right: 10%; height: 42%;
            border-radius: 999px; background: linear-gradient(180deg, rgba(255,255,255,0.40) 0%, rgba(255,255,255,0.02) 100%);
            pointer-events: none; z-index: 2;
        }
        .tile-custom-img { width: 100%; height: 100%; object-fit: cover; display: block; position: relative; z-index: 1; }
        .tile-label { font-size: clamp(13.5px, 1.45vw, 17.5px); font-weight: 700; color: var(--text-2); line-height: 1.28; overflow-wrap: anywhere; }
        .tile-label.danger { color: #be123c; font-weight: 800; }
        .badge-count {
            position: absolute; top: -5px; right: -5px; z-index: 3; min-width: 24px; height: 24px; padding: 0 6px;
            border-radius: 999px; background: var(--rose); color: #fff; border: 2.5px solid #fff;
            font-size: 11px; font-weight: 800; display: inline-flex; align-items: center; justify-content: center;
        }

        /* ---------- Section Heads ---------- */
        .sec-head { display: flex; align-items: center; justify-content: space-between; gap: 10px; margin-bottom: 16px; padding: 0 4px; }
        .sec-head h2 { font-size: clamp(16px, 1.6vw, 19.5px); font-weight: 800; color: var(--navy); display: flex; align-items: center; gap: 10px; }
        .sec-head h2::before { content: ""; width: 5px; height: 20px; border-radius: 99px; background: linear-gradient(180deg, var(--blue), var(--sky)); display: inline-block; }
        .sec-head a {
            font-size: 13px; font-weight: 800; color: var(--blue);
            background: linear-gradient(180deg, #eff6ff 0%, #dbeafe 100%);
            border: 1px solid #bfdbfe; padding: 6px 14px; border-radius: 999px;
        }
        .sec-head a:hover { background: #dbeafe; }

        /* ---------- Banner Slider ---------- */
        .promo {
            position: relative; border-radius: 22px; overflow: hidden; background: var(--surface);
            border: 1px solid rgba(226, 232, 240, 0.92);
            box-shadow: 0 18px 38px -10px rgba(15, 23, 42, 0.16);
            margin-bottom: 10px; aspect-ratio: 16 / 6.2; min-height: 138px; max-height: 250px;
        }
        @media (min-width: 760px) { .promo { border-radius: 26px; aspect-ratio: 16 / 4.8; max-height: 280px; } }
        .promo-slide {
            position: absolute; inset: 0; width: 100%; height: 100%;
            opacity: 0; visibility: hidden; transform: translateX(28px) scale(1.015);
            transition: opacity 0.55s ease, transform 0.65s ease, visibility 0.55s ease; pointer-events: none;
        }
        .promo-slide.active { opacity: 1; visibility: visible; transform: translateX(0) scale(1); pointer-events: auto; z-index: 2; }
        .promo-slide.prev-slide { opacity: 0; visibility: visible; transform: translateX(-28px) scale(0.99); z-index: 1; }
        .promo-slide a, .promo-slide > div { display: block; width: 100%; height: 100%; }
        .promo-slide img { width: 100%; height: 100%; object-fit: cover; display: block; }
        .promo-dots { display: flex; align-items: center; justify-content: center; gap: 8px; margin: 10px 0 20px; }
        .promo-dot { width: 9px; height: 9px; border-radius: 999px; border: none; padding: 0; cursor: pointer; background: #cbd5e1; transition: width 0.3s ease; }
        .promo-dot.active { width: 28px; background: linear-gradient(90deg, var(--blue), var(--sky)); }

        /* ---------- Flash & Modals ---------- */
        .flash { display: flex; gap: 10px; align-items: flex-start; padding: 12px 15px; border-radius: var(--r-md); font-size: 14px; font-weight: 600; margin-bottom: 14px; }
        .flash-ok { background: #ecfdf5; border: 1px solid #a7f3d0; color: #065f46; }
        .flash-err { background: #fef2f2; border: 1px solid #fecaca; color: #991b1b; }
        .modal-backdrop {
            display: none; position: fixed; inset: 0; z-index: 1550;
            background: rgba(15, 23, 42, 0.58); backdrop-filter: blur(4px);
            align-items: center; justify-content: center; padding: 16px;
        }
        .modal-backdrop.open { display: flex; }
        .modal-card {
            width: 100%; max-width: 440px; max-height: calc(100vh - 32px); overflow: auto;
            background: var(--surface); border-radius: var(--r-xl); padding: clamp(20px, 2.5vw, 28px);
            box-shadow: 0 28px 60px rgba(0, 0, 0, 0.36); position: relative;
        }
        .modal-close {
            position: absolute; top: 14px; right: 14px; width: 36px; height: 36px; border-radius: 10px;
            background: #f8fafc; border: 1px solid var(--line); color: var(--muted); font-size: 22px; line-height: 1; cursor: pointer;
        }
        .modal-title { display: flex; align-items: center; gap: 10px; font-size: 18px; font-weight: 800; color: var(--navy); margin-bottom: 14px; padding-right: 36px; }
        .modal-note { font-size: 13.5px; color: var(--muted); margin-bottom: 14px; }
        .level-list { display: flex; flex-direction: column; gap: 9px; margin-bottom: 14px; }
        .level-item { display: flex; align-items: center; justify-content: space-between; gap: 10px; padding: 11px 13px; border-radius: 12px; border: 1.5px solid var(--line); background: #f8fafc; font-size: 13.5px; font-weight: 700; }
        .level-item.active-lvl { border-color: #10b981; background: #ecfdf5; color: #065f46; }
        .lvl-pill-active { background: #059669; color: #fff; font-size: 11px; font-weight: 800; padding: 3px 9px; border-radius: 999px; }
        .lvl-fee-tag { font-size: 12px; font-weight: 800; color: var(--blue); }
        .radio-row { display: flex; justify-content: space-between; gap: 10px; margin-bottom: 16px; flex-wrap: wrap; }
        .radio-opt { flex: 1 1 0; display: flex; align-items: center; justify-content: center; gap: 8px; padding: 12px 10px; border: 1.5px solid var(--line); border-radius: var(--r-md); font-size: 14.5px; font-weight: 700; cursor: pointer; }
        .radio-opt:has(input:checked) { border-color: var(--sky); background: #f0f9ff; color: var(--navy); }
        .result-box { display: none; margin-bottom: 14px; padding: 13px 14px; text-align: center; background: #f0fdf4; border: 1px solid #bbf7d0; border-radius: var(--r-md); color: #065f46; font-size: 15.5px; font-weight: 800; }
        .result-box.show { display: block; }
        .btn-primary { width: 100%; height: 50px; border: none; border-radius: var(--r-md); cursor: pointer; background: linear-gradient(135deg, var(--blue), var(--navy-2)); color: #fff; font-size: 15px; font-weight: 800; }
        .btn-primary.emerald { background: linear-gradient(135deg, var(--emerald-2), var(--emerald)); }
        .btn-primary:disabled { opacity: .7; cursor: progress; }
        .m-field { margin-bottom: 12px; }
        .m-field label { display: block; font-size: 13px; font-weight: 700; color: var(--text-2); margin-bottom: 5px; }
        .m-input { width: 100%; height: 48px; padding: 0 13px; border: 1.5px solid #cbd5e1; border-radius: var(--r-md); background: var(--surface); color: var(--text); font-size: 14.5px; outline: none; }
        .personal-box { display: none; margin-bottom: 12px; padding: 12px; background: #f8fafc; border: 1px solid #cbd5e1; border-radius: var(--r-md); }
        .personal-bar { display: flex; justify-content: space-between; align-items: center; gap: 8px; padding: 9px 11px; margin-bottom: 10px; border-radius: 8px; background: #fffbeb; color: #92400e; font-size: 13px; font-weight: 700; }
        .btn-copy { flex-shrink: 0; border: none; border-radius: 7px; padding: 6px 11px; cursor: pointer; background: #0f172a; color: #fff; font-size: 12px; font-weight: 700; }
        .toast {
            position: fixed; left: 50%; bottom: 100px; z-index: 1700; transform: translate(-50%, 16px);
            background: #0f172a; color: #fff; padding: 12px 18px; border-radius: 13px;
            font-size: 14px; font-weight: 600; box-shadow: var(--shadow-md);
            opacity: 0; pointer-events: none; transition: opacity .2s ease, transform .2s ease;
            max-width: calc(100vw - 32px); text-align: center;
        }
        .toast.show { opacity: 1; transform: translate(-50%, 0); }

        /* ---------- Bottom Navigation Bar ---------- */
        .user-bottom-nav {
            position: fixed !important; left: 50% !important; bottom: max(10px, env(safe-area-inset-bottom)) !important;
            transform: translateX(-50%) !important; width: min(calc(100% - 18px), 740px); min-height: 68px; padding: 6px 8px;
            display: grid !important; grid-template-columns: repeat(5, minmax(0, 1fr)); align-items: center; gap: 4px;
            background: linear-gradient(145deg, rgba(15, 23, 42, 0.98), rgba(23, 37, 84, 0.98));
            border: 1px solid rgba(125, 211, 252, 0.3) !important; border-radius: 25px;
            box-shadow: 0 20px 46px rgba(15, 23, 42, 0.48), 0 6px 18px rgba(14, 165, 233, 0.2) !important;
            backdrop-filter: saturate(180%) blur(22px); -webkit-backdrop-filter: saturate(180%) blur(22px);
            z-index: 1100 !important;
        }
        .user-bottom-nav a, .user-bottom-nav button.nav-btn-item {
            width: 100%; min-width: 0; min-height: 54px; border: none; background: transparent; border-radius: 18px;
            display: flex !important; flex-direction: column; align-items: center; justify-content: center; gap: 3px;
            color: #94a3b8; font-size: 10.5px; line-height: 1.15; font-weight: 700; cursor: pointer;
        }
        .user-bottom-nav a i, .user-bottom-nav button.nav-btn-item i { font-size: 18.5px; }
        .user-bottom-nav a.active, .user-bottom-nav button.nav-btn-item.active {
            color: #ffffff; background: linear-gradient(145deg, #2563eb 0%, #0284c7 100%);
            box-shadow: 0 10px 24px -4px rgba(2, 132, 199, 0.72);
        }
    

        /* =========================================================
           MUBARAK TELECOM — PROFESSIONAL DASHBOARD UI REFRESH
           Visual-only overrides. Existing Blade/PHP/JS workflows
           and route bindings are intentionally preserved.
        ========================================================= */
        :root {
            --navy: #102a56;
            --blue: #155eef;
            --sky: #38bdf8;
            --surface: #ffffff;
            --line: #e5eaf2;
            --text: #172b4d;
            --text-2: #344563;
            --muted: #718096;
            --r-xl: 22px;
            --r-lg: 18px;
            --r-md: 14px;
            --shadow-card: 0 8px 28px rgba(16, 42, 86, .065);
        }
        html { scroll-behavior: smooth; }
        body {
            background:
                radial-gradient(ellipse at 8% 0%, rgba(56,189,248,.10), transparent 32%),
                linear-gradient(180deg, #f5f8fd 0%, #f7f9fc 48%, #f2f6fb 100%);
            color: var(--text);
            -webkit-font-smoothing: antialiased;
        }
        button, a, input, select, textarea { -webkit-tap-highlight-color: transparent; }
        a { text-decoration: none; }
        .container { max-width: 760px; padding: 18px 15px 30px; }
        @media (min-width: 760px) {
            .container { max-width: 1160px; padding: 28px 30px 40px; }
        }
        @media (min-width: 1280px) { .container { max-width: 1240px; } }

        /* App header */
        .pro-header, header, .app-header {
            box-shadow: 0 8px 24px rgba(7, 25, 58, .13);
        }
        .company-logo-box {
            border-radius: 13px !important;
            background: rgba(255,255,255,.13) !important;
            border: 1px solid rgba(255,255,255,.22);
        }
        .header-brand { letter-spacing: -.02em; }
        .header-app-tag { opacity: .9; }
        .pro-notif-btn {
            min-width: 38px;
            justify-content: center;
            border-radius: 13px !important;
            background: rgba(255,255,255,.12) !important;
            border-color: rgba(255,255,255,.2) !important;
        }
        .pro-level-btn {
            border-radius: 13px !important;
            background: rgba(255,255,255,.12) !important;
            border-color: rgba(255,255,255,.2) !important;
        }
        .avatar-ring {
            border: 2px solid rgba(255,255,255,.85) !important;
            box-shadow: 0 3px 12px rgba(0,0,0,.18);
        }

        /* Main panels and account overview */
        .card {
            border: 1px solid rgba(226,232,240,.9) !important;
            border-radius: 22px !important;
            background: rgba(255,255,255,.96) !important;
            box-shadow: 0 8px 26px rgba(16,42,86,.055) !important;
            padding: clamp(17px, 2.4vw, 27px);
        }
        .acc-row {
            position: relative;
            overflow: hidden;
            border-radius: 20px !important;
            padding: 16px 17px !important;
            background: linear-gradient(120deg, #ffffff 0%, #eff6ff 58%, #eaf7ff 100%) !important;
            border: 1px solid #d9e8fb !important;
            box-shadow: 0 8px 22px rgba(37,99,235,.055);
        }
        .acc-row::after {
            content: "";
            position: absolute;
            width: 130px; height: 130px;
            right: -48px; top: -72px;
            border-radius: 50%;
            background: rgba(56,189,248,.10);
            pointer-events: none;
        }
        .acc-label { letter-spacing: .08em; font-size: 10px; }
        .acc-value { letter-spacing: -.025em; }
        .acc-value.level {
            background: #eaf2ff !important;
            border-color: #c9dcff !important;
            color: #155eef !important;
        }
        .balance-btn {
            border: 0 !important;
            border-radius: 13px !important;
            padding: 10px 15px !important;
            background: linear-gradient(135deg, #102a56, #155eef) !important;
            box-shadow: 0 7px 16px rgba(21,94,239,.22) !important;
        }

        /* Section hierarchy */
        .sec-head { margin: 4px 0 15px; padding: 0 2px; }
        .sec-head h2 {
            font-size: clamp(16px, 1.65vw, 19px) !important;
            letter-spacing: -.025em;
            color: #102a56 !important;
        }
        .sec-head h2::before {
            width: 4px !important; height: 19px !important;
            border-radius: 8px !important;
        }
        .sec-head a {
            border-radius: 10px !important;
            padding: 7px 12px !important;
            background: #edf4ff !important;
            border-color: #d9e7ff !important;
        }

        /* Quick action tiles — refined, consistent sizing */
        .grid-4 {
            gap: 16px 10px !important;
            grid-template-columns: repeat(4, minmax(0, 1fr));
        }
        .tile {
            gap: 9px !important;
            padding: 9px 3px 11px !important;
            border-radius: 17px !important;
            transition: transform .18s ease, background .18s ease, box-shadow .18s ease;
        }
        .tile:hover {
            background: #f2f7ff !important;
            box-shadow: 0 5px 15px rgba(21,94,239,.06);
        }
        .tile-icon {
            width: clamp(56px, 7.2vw, 78px) !important;
            height: clamp(56px, 7.2vw, 78px) !important;
            border-radius: 19px !important;
            font-size: clamp(23px, 3vw, 31px) !important;
            box-shadow: 0 8px 16px -7px var(--glow, rgba(15,23,42,.22)),
                        inset 0 1px 1px rgba(255,255,255,.48) !important;
        }
        .tile-icon::before { opacity: .55; }
        .tile-label {
            font-size: clamp(11px, 1.15vw, 13px) !important;
            line-height: 1.3 !important;
            font-weight: 750 !important;
            color: #344563 !important;
            max-width: 100%;
        }
        .tile-label.danger { color: #c6284b !important; }
        @media (max-width: 380px) {
            .grid-4 { gap: 12px 5px !important; }
            .tile-icon {
                width: 53px !important; height: 53px !important;
                border-radius: 16px !important; font-size: 22px !important;
            }
            .tile-label { font-size: 10.5px !important; }
        }
        @media (min-width: 760px) {
            .grid-4 { grid-template-columns: repeat(4, minmax(0, 1fr)); gap: 20px 18px !important; }
            .tile-icon { width: 76px !important; height: 76px !important; }
            .tile-label { font-size: 13px !important; }
        }

        /* Promotional banner */
        .promo {
            border-radius: 20px !important;
            border: 1px solid #e2eaf5 !important;
            box-shadow: 0 10px 25px rgba(16,42,86,.08) !important;
        }
        .promo-dots { margin: 10px 0 18px !important; }
        .promo-dot { height: 7px !important; width: 7px !important; }
        .promo-dot.active { width: 23px !important; }

        /* Inputs, actions and modals */
        input, select, textarea {
            border-radius: 12px;
        }
        button { font-family: inherit; }
        .services-hub-card, .notif-sheet-card {
            border: 1px solid rgba(226,232,240,.9);
            box-shadow: 0 24px 70px rgba(10,30,65,.24);
        }
        .services-hub-card { border-radius: 24px 24px 0 0; }
        .notif-sheet-card { border-radius: 22px 22px 0 0; }
        @media (min-width: 640px) {
            .services-hub-card, .notif-sheet-card { border-radius: 22px; }
        }
        .notif-item { padding: 15px 17px; }
        .notif-item.unread { background: #f3f7ff; }
        .notif-item-avatar { border-radius: 13px; }
        .notif-action-link {
            border-radius: 12px;
            background: linear-gradient(135deg, #102a56, #155eef);
        }

        /* Safe-area spacing for installed Android web apps */
        body { padding-bottom: env(safe-area-inset-bottom); }
        :focus-visible {
            outline: 3px solid rgba(21,94,239,.28);
            outline-offset: 2px;
        }
        @media (prefers-reduced-motion: reduce) {
            *, *::before, *::after {
                scroll-behavior: auto !important;
                animation-duration: .01ms !important;
                animation-iteration-count: 1 !important;
                transition-duration: .01ms !important;
            }
        }

    

        /* =========================================================
           MODAL VISIBILITY + MOBILE WEBVIEW FIX
           Prevent modal content from collapsing/clipping on Android.
        ========================================================= */
        .modal-backdrop {
            position: fixed !important;
            inset: 0 !important;
            z-index: 99990 !important;
            display: none;
            align-items: center !important;
            justify-content: center !important;
            overflow-y: auto !important;
            -webkit-overflow-scrolling: touch;
            padding: 18px 14px !important;
            background: rgba(10, 20, 40, .62) !important;
            backdrop-filter: blur(5px);
            -webkit-backdrop-filter: blur(5px);
        }
        .modal-backdrop.open {
            display: flex !important;
            visibility: visible !important;
            opacity: 1 !important;
            pointer-events: auto !important;
        }
        .modal-backdrop .modal-card {
            display: block !important;
            position: relative !important;
            flex: 0 1 440px !important;
            width: min(100%, 440px) !important;
            min-width: 0 !important;
            min-height: 190px !important;
            height: auto !important;
            max-height: calc(100dvh - 36px) !important;
            overflow-x: hidden !important;
            overflow-y: auto !important;
            margin: auto !important;
            padding: 24px 20px 22px !important;
            border: 1px solid #e4eaf3 !important;
            border-radius: 22px !important;
            background: #ffffff !important;
            color: #172b4d !important;
            box-shadow: 0 24px 70px rgba(0, 0, 0, .30) !important;
            transform: none !important;
            opacity: 1 !important;
            visibility: visible !important;
        }
        .modal-backdrop .modal-title {
            display: flex !important;
            min-height: 30px !important;
            align-items: center !important;
            margin: 0 44px 18px 0 !important;
            padding: 0 !important;
            background: transparent !important;
            color: #102a56 !important;
            font-size: 18px !important;
            line-height: 1.35 !important;
            white-space: normal !important;
        }
        .modal-backdrop .modal-close {
            z-index: 2 !important;
            display: inline-flex !important;
            align-items: center !important;
            justify-content: center !important;
            width: 38px !important;
            height: 38px !important;
            color: #475569 !important;
            background: #f1f5f9 !important;
            border: 1px solid #e2e8f0 !important;
            border-radius: 12px !important;
            cursor: pointer !important;
        }
        .modal-backdrop .radio-row {
            display: flex !important;
            visibility: visible !important;
            opacity: 1 !important;
            gap: 9px !important;
            margin: 0 0 16px !important;
        }
        .modal-backdrop .radio-opt {
            display: flex !important;
            flex: 1 1 0 !important;
            min-height: 48px !important;
            align-items: center !important;
            justify-content: center !important;
            color: #243b5a !important;
            background: #f8fbff !important;
            border: 1px solid #dce6f3 !important;
            border-radius: 13px !important;
        }
        .modal-backdrop .radio-opt input {
            display: inline-block !important;
            width: 16px !important;
            height: 16px !important;
            margin: 0 6px 0 0 !important;
            accent-color: #155eef;
        }
        .modal-backdrop .result-box.show {
            display: block !important;
            margin: 0 0 14px !important;
            padding: 13px !important;
            border-radius: 13px !important;
        }
        .modal-backdrop .btn-primary {
            display: flex !important;
            width: 100% !important;
            min-height: 48px !important;
            align-items: center !important;
            justify-content: center !important;
            margin-top: 8px !important;
        }
        @media (max-width: 480px) {
            .modal-backdrop { align-items: center !important; }
            .modal-backdrop .modal-card {
                width: 100% !important;
                max-width: 440px !important;
                padding: 22px 17px 19px !important;
                border-radius: 20px !important;
            }
        }

    

        /* Balance selector: match the full, centered dialog layout */
        #balanceModal.modal-backdrop {
            position: fixed !important;
            inset: 0 !important;
            display: none;
            align-items: center !important;
            justify-content: center !important;
            padding: 20px 14px !important;
            overflow-y: auto !important;
            z-index: 200000 !important;
            background: rgba(18, 24, 38, .62) !important;
            backdrop-filter: blur(4px) !important;
            -webkit-backdrop-filter: blur(4px) !important;
        }
        #balanceModal.modal-backdrop.open { display: flex !important; }
        #balanceModal .modal-card {
            box-sizing: border-box !important;
            display: block !important;
            position: relative !important;
            width: min(100%, 575px) !important;
            min-width: 0 !important;
            min-height: 360px !important;
            height: auto !important;
            max-height: calc(100dvh - 40px) !important;
            overflow: visible !important;
            margin: auto !important;
            padding: 70px 28px 30px !important;
            border: 2px solid #e3e8ec !important;
            border-radius: 42px !important;
            background: #fff !important;
            box-shadow: 0 18px 48px rgba(0,0,0,.22) !important;
            transform: none !important;
        }
        #balanceModal .modal-card::before {
            content: "";
            position: absolute;
            inset: 14px;
            border: 1.5px solid #e3e8ec;
            border-radius: 32px;
            pointer-events: none;
        }
        #balanceModal .modal-title {
            position: relative !important;
            z-index: 1 !important;
            display: block !important;
            margin: 0 54px 38px 14px !important;
            padding: 0 !important;
            color: #263f68 !important;
            font-size: clamp(18px, 4.5vw, 24px) !important;
            font-weight: 800 !important;
            line-height: 1.35 !important;
            white-space: normal !important;
        }
        #balanceModal .modal-close {
            position: absolute !important;
            z-index: 3 !important;
            top: 28px !important;
            right: 26px !important;
            width: 54px !important;
            height: 54px !important;
            display: flex !important;
            align-items: center !important;
            justify-content: center !important;
            border: 3px solid #31527f !important;
            border-radius: 50% !important;
            background: #fff !important;
            color: #16a6d2 !important;
            font-size: 38px !important;
            font-weight: 500 !important;
            line-height: 1 !important;
        }
        #balanceModal .radio-row {
            position: relative !important;
            z-index: 1 !important;
            display: flex !important;
            flex-wrap: nowrap !important;
            align-items: center !important;
            justify-content: space-around !important;
            gap: 10px !important;
            margin: 0 0 38px !important;
        }
        #balanceModal .radio-opt {
            display: inline-flex !important;
            flex: 0 1 auto !important;
            align-items: center !important;
            justify-content: center !important;
            gap: 7px !important;
            padding: 6px 2px !important;
            border: 0 !important;
            background: transparent !important;
            color: #202b3b !important;
            font-size: clamp(15px, 3.8vw, 21px) !important;
            font-weight: 500 !important;
            white-space: nowrap !important;
        }
        #balanceModal .radio-opt input {
            display: inline-block !important;
            flex: 0 0 auto !important;
            width: 25px !important;
            height: 25px !important;
            margin: 0 !important;
            accent-color: #111 !important;
        }
        #balanceModal #balanceResultBox {
            position: relative !important;
            z-index: 1 !important;
            margin: -20px 8px 16px !important;
        }
        #balanceModal .btn-primary {
            position: relative !important;
            z-index: 1 !important;
            display: flex !important;
            width: min(100%, 330px) !important;
            min-height: 72px !important;
            margin: 0 0 0 auto !important;
            align-items: center !important;
            justify-content: center !important;
            border: 0 !important;
            border-radius: 44px !important;
            background: #4052bb !important;
            color: #fff !important;
            font-size: 20px !important;
            font-weight: 800 !important;
            letter-spacing: .06em !important;
            box-shadow: 0 5px 12px rgba(55,75,180,.2) !important;
        }
        @media (max-width: 420px) {
            #balanceModal .modal-card {
                min-height: 330px !important;
                padding: 64px 18px 24px !important;
                border-radius: 34px !important;
            }
            #balanceModal .modal-card::before { inset: 10px; border-radius: 26px; }
            #balanceModal .modal-close {
                top: 22px !important; right: 20px !important;
                width: 46px !important; height: 46px !important; font-size: 32px !important;
            }
            #balanceModal .modal-title { margin: 0 50px 30px 10px !important; }
            #balanceModal .radio-row { gap: 5px !important; margin-bottom: 32px !important; }
            #balanceModal .radio-opt { font-size: 15px !important; }
            #balanceModal .radio-opt input { width: 21px !important; height: 21px !important; }
            #balanceModal .btn-primary { min-height: 60px !important; width: min(100%, 270px) !important; font-size: 17px !important; }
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

    <!-- bKash-Style Notification Center Drawer -->
    <div class="notif-sheet-backdrop" id="adminNotifModal" role="dialog" aria-modal="true" aria-labelledby="notifHeaderTitle" onclick="if(event.target===this)closeNotifModal()">
        <div class="notif-sheet-card">
            <div class="sheet-handle"></div>
            <div class="notif-header">
                <div class="notif-header-left">
                    <div class="notif-header-icon"><i class="fa-solid fa-bell" aria-hidden="true"></i></div>
                    <div>
                        <div class="notif-header-title" id="notifHeaderTitle">নোটিফিকেশন ও নোটিশ</div>
                        <div class="notif-header-sub" id="notifHeaderSub">মোট {{ $unreadNotices }} টি নোটিশ</div>
                    </div>
                </div>
                <div class="notif-header-actions">
                    @if($adminNotifications->isNotEmpty())
                        <button type="button" class="notif-mark-all" onclick="markAllNoticesRead()">সব পড়া হয়েছে</button>
                    @endif
                    <button type="button" class="notif-close-btn" onclick="closeNotifModal()" aria-label="Close">&times;</button>
                </div>
            </div>

            <div class="notif-list-scroll" id="notifListView"></div>

            <div class="notif-list-scroll notif-detail-pane" id="notifDetailView" hidden>
                <button type="button" class="notif-back-btn" onclick="showNotifListView()">
                    <i class="fa-solid fa-arrow-left" aria-hidden="true"></i> সব নোটিফিকেশন
                </button>
                <div class="notif-img-wrap" id="adminNotifImgWrap" hidden>
                    <img id="adminNotifImg" src="" alt="Notice">
                </div>
                <h2 class="notif-detail-title" id="adminNotifTitle"></h2>
                <div class="notif-detail-time" id="adminNotifTime"></div>
                <div class="notif-body-box" id="adminNotifBody" hidden></div>
                <a href="#" id="adminNotifLink" class="notif-action-link" hidden>
                    <i class="fa-solid fa-arrow-up-right-from-square" aria-hidden="true"></i> বিস্তারিত দেখুন
                </a>
            </div>
        </div>
    </div>

    <!-- Services Hub Drawer -->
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
                                   class="tile hub-service-tile" data-title="{{ strtolower($svc['title']) }}"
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

    <!-- Header -->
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
            <button type="button" class="pro-notif-btn" onclick="openNotifModal()" aria-label="Notifications">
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

            <section class="card" aria-label="Account and quick actions">
                <div class="acc-row">
                    <div class="acc-col">
                        <div class="acc-label">My account</div>
                        <div class="acc-value">{{ $displayAccountName }}</div>
                    </div>
                    <button type="button" class="balance-btn" onclick="openBalanceModal()">
                        <span class="taka" aria-hidden="true">৳</span><span>My Balance</span>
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
                                    @if(!empty($qt['image_url']))<img src="{{ $qt['image_url'] }}" alt="{{ $qt['label'] }}" class="tile-custom-img" loading="lazy">@else<i class="{{ $qt['icon'] }}" aria-hidden="true"></i>@endif
                                </span>
                                <span class="tile-label">{{ $qt['label'] }}</span>
                            </button>
                        @else
                            <a href="{{ $qt['href'] }}" @if(!empty($qt['external'])) target="_blank" rel="noopener noreferrer" @endif class="tile" style="--from:{{ $qt['from'] }};--to:{{ $qt['to'] }};--glow:{{ $qt['glow'] }};">
                                <span class="tile-icon">
                                    @if(!empty($qt['image_url']))<img src="{{ $qt['image_url'] }}" alt="{{ $qt['label'] }}" class="tile-custom-img" loading="lazy">@else<i class="{{ $qt['icon'] }}" aria-hidden="true"></i>@endif
                                </span>
                                <span class="tile-label">{{ $qt['label'] }}</span>
                            </a>
                        @endif
                    @endforeach
                </div>
            </section>

            <section class="card" aria-labelledby="rechargeHead">
                <div class="sec-head">
                    <h2 id="rechargeHead">Recharge &amp; Bill Payments</h2>
                    <a href="{{ $historyUrl }}" data-nav-key="history">History &rsaquo;</a>
                </div>
                <div class="grid-4">
                    @foreach($recharge as $item)
                        <a href="{{ $item['href'] }}" @if(!empty($item['external'])) target="_blank" rel="noopener noreferrer" @endif class="tile" style="--from:{{ $item['from'] }};--to:{{ $item['to'] }};--glow:{{ $item['glow'] }};">
                            <span class="tile-icon">
                                @if(!empty($item['image_url']))<img src="{{ $item['image_url'] }}" alt="{{ $item['label'] }}" class="tile-custom-img" loading="lazy">@else<i class="{{ $item['icon'] }}" aria-hidden="true"></i>@endif
                            </span>
                            <span class="tile-label">{{ $item['label'] }}</span>
                        </a>
                    @endforeach
                </div>
            </section>

            @if($extraAdminIcons->isNotEmpty())
                @foreach($extraAdminIcons->groupBy(function ($item) { return trim((string) ($item->category_name ?? '')) !== '' ? $item->category_name : 'Other Services'; }) as $dynamicCategory => $dynamicIcons)
                    <section class="card" aria-label="{{ $dynamicCategory }}">
                        <div class="sec-head"><h2>{{ $dynamicCategory }}</h2></div>
                        <div class="grid-4">
                            @foreach($dynamicIcons as $dynamicIcon)
                                <a href="{{ $dynamicIcon->resolved_href ?: '#' }}" class="tile" @if($dynamicIcon->open_new_tab) target="_blank" rel="noopener noreferrer" @endif style="--from:{{ $dynamicIcon->from_color }};--to:{{ $dynamicIcon->to_color }};--glow:{{ $dynamicIcon->glow_color }};">
                                    <span class="tile-icon">
                                        @if($dynamicIcon->is_image_icon && !empty($dynamicIcon->resolved_image_url))<img src="{{ $dynamicIcon->resolved_image_url }}" alt="{{ $dynamicIcon->title }}" class="tile-custom-img" loading="lazy">@else<i class="{{ $dynamicIcon->icon_class ?: 'fa-solid fa-cube' }}" aria-hidden="true"></i>@endif
                                    </span>
                                    <span class="tile-label">{{ $dynamicIcon->title }}</span>
                                </a>
                            @endforeach
                        </div>
                    </section>
                @endforeach
            @endif

            @if($adminBanners->isNotEmpty())
                <div class="promo" id="promo" aria-roledescription="carousel" aria-label="Banners">
                    @foreach($adminBanners as $idx => $bnr)
                        <div class="promo-slide {{ $idx === 0 ? 'active' : '' }}" role="group" aria-label="{{ $idx + 1 }} of {{ $adminBanners->count() }}">
                            @if($bnr['link'] !== '')
                                <a href="{{ $bnr['link'] }}"><img src="{{ $bnr['image_url'] }}" alt="Banner {{ $idx + 1 }}" loading="lazy"></a>
                            @else
                                <div><img src="{{ $bnr['image_url'] }}" alt="Banner {{ $idx + 1 }}" loading="lazy"></div>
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

            <section class="card" aria-labelledby="linksHead">
                <div class="sec-head"><h2 id="linksHead">Link &amp; Service</h2></div>
                <div class="grid-4">
                    @foreach($linksAndServices as $lnk)
                        <a href="{{ $lnk['href'] }}" @if(!empty($lnk['external'])) target="_blank" rel="noopener noreferrer" @endif class="tile" style="--from:{{ $lnk['from'] }};--to:{{ $lnk['to'] }};--glow:{{ $lnk['glow'] }};">
                            <span class="tile-icon">
                                @if(!empty($lnk['image_url']))<img src="{{ $lnk['image_url'] }}" alt="{{ $lnk['label'] }}" class="tile-custom-img" loading="lazy">@else<i class="{{ $lnk['icon'] }}" aria-hidden="true"></i>@endif
                            </span>
                            <span class="tile-label">{{ $lnk['label'] }}</span>
                        </a>
                    @endforeach
                </div>
            </section>

            <section class="card" aria-labelledby="securityHead">
                <div class="sec-head"><h2 id="securityHead">Security &amp; Settings</h2></div>
                <div class="grid-4">
                    @foreach($securityAndSettings as $sec)
                        <a href="{{ $sec['href'] }}" @if(!empty($sec['external'])) target="_blank" rel="noopener noreferrer" @endif class="tile" style="--from:{{ $sec['from'] }};--to:{{ $sec['to'] }};--glow:{{ $sec['glow'] }};">
                            <span class="tile-icon">
                                @if(!empty($sec['image_url']))<img src="{{ $sec['image_url'] }}" alt="{{ $sec['label'] }}" class="tile-custom-img" loading="lazy">@else<i class="{{ $sec['icon'] }}" aria-hidden="true"></i>@endif
                            </span>
                            <span class="tile-label">{{ $sec['label'] }}</span>
                        </a>
                    @endforeach
                    <button type="button" class="tile" onclick="openNotifModal()" style="--from:{{ $noticeTile['from'] }};--to:{{ $noticeTile['to'] }};--glow:{{ $noticeTile['glow'] }};">
                        <span class="tile-icon">
                            @if(!empty($noticeTile['image_url']))<img src="{{ $noticeTile['image_url'] }}" alt="{{ $noticeTile['label'] }}" class="tile-custom-img" loading="lazy">@else<i class="{{ $noticeTile['icon'] }}" aria-hidden="true"></i>@endif
                            @if($unreadNotices > 0)<span class="badge-count">{{ $unreadNotices }}</span>@endif
                        </span>
                        <span class="tile-label">{{ $noticeTile['label'] }}</span>
                    </button>
                    <a href="{{ $logoutTile['href'] ?? $logoutUrl }}" onclick="handleInstantLogout(event)" class="tile" style="--from:{{ $logoutTile['from'] }};--to:{{ $logoutTile['to'] }};--glow:{{ $logoutTile['glow'] }};" title="{{ $logoutTile['label'] }}">
                        <span class="tile-icon">
                            @if(!empty($logoutTile['image_url']))<img src="{{ $logoutTile['image_url'] }}" alt="{{ $logoutTile['label'] }}" class="tile-custom-img" loading="lazy">@else<i class="{{ $logoutTile['icon'] }}" aria-hidden="true"></i>@endif
                        </span>
                        <span class="tile-label danger">{{ $logoutTile['label'] }}</span>
                    </a>
                </div>
            </section>
        </main>
    </div>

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
                <button type="button" data-nav-key="services" class="nav-btn-item {{ $navItem['active'] ? 'active' : '' }}" onclick="markActiveNav('services'); openServicesHub();">
                    <i class="{{ $navItem['icon'] }}" aria-hidden="true"></i><span>{{ $navItem['label'] }}</span>
                </button>
            @else
                <a href="{{ $navItem['url'] }}" data-nav-key="{{ $navItem['key'] }}" class="{{ $navItem['active'] ? 'active' : '' }}" onclick="markActiveNav('{{ $navItem['key'] }}')">
                    <i class="{{ $navItem['icon'] }}" aria-hidden="true"></i><span>{{ $navItem['label'] }}</span>
                </a>
            @endif
        @endforeach
    </nav>

    <!-- Levels Modal -->
    <div class="modal-backdrop" id="levelsModal" role="dialog" aria-modal="true" aria-labelledby="levelsTitle">
        <div class="modal-card">
            <button type="button" class="modal-close" onclick="closeModal('levelsModal')" aria-label="Close">&times;</button>
            <h2 class="modal-title" id="levelsTitle"><i class="fa-solid fa-crown" style="color:#d97706;"></i> Reseller Levels</h2>
            <p class="modal-note">আপনার বর্তমান সক্রিয় লেভেল: <strong>{{ $levelName }}</strong>।</p>
            <div class="level-list">
                @foreach($allLevels as $lvl)
                    @php $isCurrent = ($lvl->id == $currentLevelId); $lvlFee = (float) ($lvl->registration_fee ?? 0); @endphp
                    <div class="level-item {{ $isCurrent ? 'active-lvl' : '' }}">
                        <div>
                            <div>{{ strtoupper($lvl->name) }}</div>
                            <div class="lvl-fee-tag">Charge: {{ $lvlFee > 0 ? '৳ ' . number_format($lvlFee, 2) : 'FREE' }}</div>
                        </div>
                        @if($isCurrent)
                            <span class="lvl-pill-active"><i class="fa-solid fa-check"></i> Active</span>
                        @else
                            <button type="button" class="btn-copy" onclick="selectLevelForUpgrade({{ $lvl->id }})">Upgrade</button>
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
                <div class="result-box show" id="upgradeChargeBox" style="margin-bottom:12px;">Selected Registration Charge: ৳ {{ number_format($currentLevelFee, 2) }}</div>
                <div class="m-field">
                    <label for="upgradePin">Security PIN *</label>
                    <input type="password" name="pin" id="upgradePin" class="m-input" placeholder="আপনার Transaction PIN দিন" inputmode="numeric" required>
                </div>
                <button type="submit" class="btn-primary emerald">Confirm Level &amp; Pay Charge</button>
            </form>
        </div>
    </div>

    <!-- Balance Modal -->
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

    <!-- Add Money Modal -->
    <div class="modal-backdrop" id="addMoneyModal" role="dialog" aria-modal="true" aria-labelledby="addMoneyTitle">
        <div class="modal-card">
            <button type="button" class="modal-close" onclick="closeModal('addMoneyModal')" aria-label="Close">&times;</button>
            <h2 class="modal-title" id="addMoneyTitle"><i class="fa-solid fa-wallet" aria-hidden="true"></i> Add balance</h2>
            <div style="margin-bottom:10px; display:flex; justify-content:space-between; align-items:center; font-size:12.5px;">
                <span style="color:var(--muted); font-weight:700;">Level: {{ $levelName }}</span>
                <a href="{{ \Illuminate\Support\Facades\Route::has('user.add-money') ? route('user.add-money') : url('/user/add-money') }}" style="color:var(--blue); font-weight:800;">Full Add Money Page &rsaquo;</a>
            </div>
            <form method="POST" action="{{ route('user.add-money.submit') }}" id="addMoneyForm" autocomplete="off">
                @csrf
                <input type="hidden" name="provider" id="modalProvider" value="bkash">
                <div class="m-field">
                    <label for="modalAmount">Amount (৳) *</label>
                    <input type="number" id="modalAmount" step="0.01" min="1" name="amount" class="m-input" value="{{ old('amount') }}" placeholder="যেমন: 100" inputmode="decimal" required>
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
                            <option value="personal:{{ $num->provider }}" data-provider="{{ $num->provider }}" data-num="{{ $num->phone_number }}" data-inst="{{ $num->instruction_bn ?? 'Send Money করে TrxID দিন।' }}">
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
        const READ_STORE_KEY = 'mubk_read_notices_' + (currentUserId || 'guest');

        let toastTimer = null;

        function markActiveNav(key) {
            try { sessionStorage.setItem('active_bottom_nav_key', key); } catch (e) {}
            document.querySelectorAll('#persistentBottomNav a, #persistentBottomNav button').forEach(function (el) {
                el.classList.toggle('active', el.getAttribute('data-nav-key') === key);
            });
        }

        function openServicesHub() {
            const hub = document.getElementById('servicesHubModal');
            if (!hub) return;
            hub.classList.add('open');
            document.body.style.overflow = 'hidden';
            const inp = document.getElementById('hubSearchInput');
            if (inp) { inp.value = ''; filterHubServices(); setTimeout(function () { inp.focus(); }, 60); }
        }

        function closeServicesHub() {
            const hub = document.getElementById('servicesHubModal');
            if (!hub) return;
            hub.classList.remove('open');
            if (!document.querySelector('.modal-backdrop.open') && !document.querySelector('.notif-sheet-backdrop.open')) {
                document.body.style.overflow = '';
            }
        }

        function filterHubServices() {
            const q = (document.getElementById('hubSearchInput')?.value || '').trim().toLowerCase();
            document.querySelectorAll('#servicesHubBody .hub-cat-block').forEach(function (blk) {
                let anyVisible = false;
                blk.querySelectorAll('.hub-service-tile').forEach(function (tile) {
                    const match = !q || (tile.getAttribute('data-title') || '').indexOf(q) !== -1 || (blk.getAttribute('data-category') || '').indexOf(q) !== -1;
                    tile.style.display = match ? '' : 'none';
                    if (match) anyVisible = true;
                });
                blk.style.display = anyVisible ? '' : 'none';
            });
        }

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
            let fcmToken = '';
            try {
                if (window.MubkApp && typeof window.MubkApp.getFcmToken === 'function') {
                    fcmToken = window.MubkApp.getFcmToken() || '';
                }
            } catch (err) {}

            fetch(logoutEndpoint, {
                method: 'POST',
                credentials: 'same-origin',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': csrfToken,
                    'Accept': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest'
                },
                body: JSON.stringify({ fcm_token: fcmToken })
            }).finally(function () {
                try { sessionStorage.removeItem('active_bottom_nav_key'); } catch (err) {}
                window.location.replace(loginRedirectTarget);
            });
        }

        function openModal(id) {
            document.getElementById(id).classList.add('open');
            document.body.style.overflow = 'hidden';
        }
        function closeModal(id) {
            document.getElementById(id).classList.remove('open');
            if (!document.querySelector('.modal-backdrop.open') && !document.querySelector('.services-hub-backdrop.open') && !document.querySelector('.notif-sheet-backdrop.open')) {
                document.body.style.overflow = '';
            }
        }
        document.querySelectorAll('.modal-backdrop').forEach(function (bd) {
            bd.addEventListener('click', function (e) { if (e.target === bd) closeModal(bd.id); });
        });
        document.getElementById('servicesHubModal')?.addEventListener('click', function (e) { if (e.target === this) closeServicesHub(); });
        document.addEventListener('keydown', function (e) {
            if (e.key === 'Escape') {
                document.querySelectorAll('.modal-backdrop.open').forEach(function (bd) { closeModal(bd.id); });
                closeNotifModal();
                closeServicesHub();
            }
        });

        /* ---------- bKash-Style Notification Center ---------- */
        function getReadNoticeIds() {
            try {
                const parsed = JSON.parse(localStorage.getItem(READ_STORE_KEY) || '[]');
                return Array.isArray(parsed) ? parsed : [];
            } catch (e) { return []; }
        }
        function saveReadNoticeIds(ids) {
            try { localStorage.setItem(READ_STORE_KEY, JSON.stringify(ids.slice(-200))); } catch (e) {}
        }
        function updateUnreadBadges() {
            const readIds = getReadNoticeIds();
            const total = Array.isArray(adminNoticesList) ? adminNoticesList.length : 0;
            const unread = total > 0
                ? adminNoticesList.filter(function (n) { return readIds.indexOf(String(n.id)) === -1; }).length
                : 0;
            const badge = document.querySelector('.pro-notif-badge');
            const dot = document.querySelector('.pro-pulse-dot');
            const tileBadge = document.querySelector('.badge-count');
            const sub = document.getElementById('notifHeaderSub');
            if (badge) { badge.textContent = unread; badge.style.display = unread > 0 ? '' : 'none'; }
            if (dot) { dot.style.display = unread > 0 ? '' : 'none'; }
            if (tileBadge) { tileBadge.textContent = unread; tileBadge.style.display = unread > 0 ? '' : 'none'; }
            if (sub) sub.textContent = unread > 0 ? (unread + ' টি অপঠিত · মোট ' + total + ' টি') : ('মোট ' + total + ' টি নোটিশ');
        }
        function markAllNoticesRead() {
            if (!Array.isArray(adminNoticesList)) return;
            saveReadNoticeIds(adminNoticesList.map(function (n) { return String(n.id); }));
            renderNotificationList();
            updateUnreadBadges();
        }
        function renderNotificationList() {
            const listEl = document.getElementById('notifListView');
            if (!listEl) return;
            listEl.textContent = '';

            if (!Array.isArray(adminNoticesList) || adminNoticesList.length === 0) {
                const empty = document.createElement('div');
                empty.className = 'notif-empty';
                const icon = document.createElement('i');
                icon.className = 'fa-regular fa-bell-slash';
                const txt = document.createElement('div');
                txt.textContent = 'বর্তমানে কোনো নতুন নোটিফিকেশন নেই।';
                empty.appendChild(icon);
                empty.appendChild(txt);
                listEl.appendChild(empty);
                return;
            }

            const readIds = getReadNoticeIds();
            adminNoticesList.forEach(function (n, idx) {
                const isUnread = readIds.indexOf(String(n.id)) === -1;
                const btn = document.createElement('button');
                btn.type = 'button';
                btn.className = 'notif-item' + (isUnread ? ' unread' : '');
                btn.addEventListener('click', function () { openNoticeDetail(idx); });

                const avatar = document.createElement('div');
                avatar.className = 'notif-item-avatar';
                if (n.image_url) {
                    const img = document.createElement('img');
                    img.src = n.image_url;
                    img.alt = '';
                    avatar.appendChild(img);
                } else {
                    const ic = document.createElement('i');
                    ic.className = 'fa-solid fa-bullhorn';
                    avatar.appendChild(ic);
                }

                const content = document.createElement('div');
                content.className = 'notif-item-content';

                const top = document.createElement('div');
                top.className = 'notif-item-top';
                const title = document.createElement('div');
                title.className = 'notif-item-title';
                title.textContent = n.title || 'নোটিফিকেশন';
                top.appendChild(title);
                if (isUnread) {
                    const dot = document.createElement('span');
                    dot.className = 'notif-unread-dot';
                    top.appendChild(dot);
                }

                const msg = document.createElement('div');
                msg.className = 'notif-item-msg';
                msg.textContent = n.message || '';

                const time = document.createElement('div');
                time.className = 'notif-item-time';
                time.textContent = n.created_at || '';

                content.appendChild(top);
                if (n.message) content.appendChild(msg);
                if (n.created_at) content.appendChild(time);
                btn.appendChild(avatar);
                btn.appendChild(content);
                listEl.appendChild(btn);
            });
        }
        function showNotifListView() {
            document.getElementById('notifListView').hidden = false;
            document.getElementById('notifDetailView').hidden = true;
            renderNotificationList();
            updateUnreadBadges();
        }
        function openNoticeDetail(index) {
            if (!Array.isArray(adminNoticesList) || !adminNoticesList[index]) return;
            const n = adminNoticesList[index];
            const readIds = getReadNoticeIds();
            if (readIds.indexOf(String(n.id)) === -1) {
                readIds.push(String(n.id));
                saveReadNoticeIds(readIds);
                updateUnreadBadges();
            }
            document.getElementById('adminNotifTitle').textContent = n.title || 'নোটিফিকেশন';
            document.getElementById('adminNotifTime').textContent = n.created_at || '';
            const imgWrap = document.getElementById('adminNotifImgWrap');
            const imgEl = document.getElementById('adminNotifImg');
            imgWrap.hidden = !n.image_url;
            if (n.image_url) imgEl.src = n.image_url; else imgEl.removeAttribute('src');
            const bodyEl = document.getElementById('adminNotifBody');
            bodyEl.hidden = !n.message;
            bodyEl.textContent = n.message || '';
            const linkEl = document.getElementById('adminNotifLink');
            linkEl.hidden = !n.link;
            if (n.link) linkEl.href = n.link;
            document.getElementById('notifListView').hidden = true;
            document.getElementById('notifDetailView').hidden = false;
        }
        function openNotifModal() {
            const sheet = document.getElementById('adminNotifModal');
            if (!sheet) return;
            showNotifListView();
            sheet.classList.add('open');
            document.body.style.overflow = 'hidden';
        }
        function closeNotifModal() {
            const sheet = document.getElementById('adminNotifModal');
            if (!sheet) return;
            sheet.classList.remove('open');
            if (!document.querySelector('.modal-backdrop.open') && !document.querySelector('.services-hub-backdrop.open')) {
                document.body.style.overflow = '';
            }
        }

        /* ---------- Native Android FCM Token Sync (no fake tokens inside App) ---------- */
        window.collectAndSyncPushToken = async function () {
            try {
                // Inside Mubarak Telecom Android App, native code syncs real FCM token automatically
                if (window.MubkApp && typeof window.MubkApp.isNativeApp === 'function' && window.MubkApp.isNativeApp()) {
                    const nativeToken = typeof window.MubkApp.getFcmToken === 'function' ? window.MubkApp.getFcmToken() : '';
                    if (nativeToken) {
                        window.__USER_PUSH_TOKEN__ = nativeToken;
                    }
                    return;
                }
            } catch (err) {}
        };

        window.addEventListener('DOMContentLoaded', function () {
            updateUnreadBadges();
            if (isDashboardUnlocked) window.collectAndSyncPushToken();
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
                    headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrfToken, 'Accept': 'application/json' },
                    body: JSON.stringify({ pin: pin })
                });
                const data = await res.json().catch(function () { return {}; });
                if (res.ok && data.verified) {
                    document.body.classList.remove('pin-locked');
                    document.getElementById('dashboardPinGate')?.remove();
                    window.collectAndSyncPushToken();
                } else {
                    errBox.textContent = data.message || 'ভুল PIN দিয়েছেন!';
                    errBox.classList.add('show');
                    pinInput.value = '';
                    pinInput.focus();
                }
            } catch (err) {
                errBox.textContent = 'সার্ভারের সাথে সংযোগ করা যায়নি।';
                errBox.classList.add('show');
            } finally {
                btn.disabled = false;
                btn.textContent = 'Unlock Dashboard';
            }
        }

        function openLevelsModal() { syncUpgradeCharge(); openModal('levelsModal'); }
        function selectLevelForUpgrade(levelId) {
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
        function openBalanceModal() { hideBalResult(); openModal('balanceModal'); }
        function hideBalResult() { const b = document.getElementById('balanceResultBox'); b.classList.remove('show'); b.textContent = ''; }
        function checkSelectedBalance() {
            const type = document.querySelector('input[name="balType"]:checked')?.value || 'main';
            const labels = { main: 'Main balance', bank: 'Bank balance', drive: 'Drive balance' };
            const box = document.getElementById('balanceResultBox');
            box.textContent = labels[type] + ': ' + (walletBalances[type] || '৳ 0.00');
            box.classList.add('show');
        }
        function openAddMoneyModal() { toggleModalPersonal(); openModal('addMoneyModal'); }
        function toggleModalPersonal() {
            const pm = document.getElementById('modalPayMethod');
            const box = document.getElementById('modalPersonalBox');
            const provInput = document.getElementById('modalProvider');
            if (!pm) return;
            const opt = pm.options[pm.selectedIndex];
            if (provInput && opt) provInput.value = opt.getAttribute('data-provider') || 'bkash';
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
            if (navigator.clipboard && navigator.clipboard.writeText) navigator.clipboard.writeText(num).then(done, done);
            else {
                const ta = document.createElement('textarea'); ta.value = num; document.body.appendChild(ta);
                ta.select(); try { document.execCommand('copy'); } catch (err) {} document.body.removeChild(ta); done();
            }
        }
        document.getElementById('addMoneyForm').addEventListener('submit', function () {
            const btn = document.getElementById('addMoneySubmit');
            btn.disabled = true; btn.textContent = 'প্রসেস হচ্ছে...';
        });

        (function () {
            const promo = document.getElementById('promo');
            if (!promo) return;
            const slides = Array.from(promo.querySelectorAll('.promo-slide'));
            const dots = Array.from(document.querySelectorAll('.promo-dot'));
            if (!slides.length) return;
            let current = 0, timer = null;
            function setSlide(idx) {
                const total = slides.length;
                const nextIdx = ((idx % total) + total) % total;
                slides.forEach(function (s, i) {
                    s.classList.remove('active', 'prev-slide');
                    if (i === nextIdx) s.classList.add('active');
                    else if (i === current && current !== nextIdx && total > 1) s.classList.add('prev-slide');
                });
                dots.forEach(function (d, i) { d.classList.toggle('active', i === nextIdx); });
                current = nextIdx;
            }
            function stop() { if (timer) { clearInterval(timer); timer = null; } }
            function start() { if (slides.length < 2) return; stop(); timer = setInterval(function () { if (!document.hidden) setSlide(current + 1); }, 3200); }
            dots.forEach(function (d) { d.addEventListener('click', function () { const t = parseInt(d.getAttribute('data-slide'), 10); if (!isNaN(t)) { setSlide(t); start(); } }); });
            let sx = 0;
            promo.addEventListener('touchstart', function (e) { if (e.touches && e.touches.length) sx = e.touches[0].clientX; }, { passive: true });
            promo.addEventListener('touchend', function (e) {
                if (!e.changedTouches || !e.changedTouches.length || slides.length < 2) return;
                const dx = e.changedTouches[0].clientX - sx;
                if (Math.abs(dx) > 35) { setSlide(dx < 0 ? current + 1 : current - 1); start(); }
            }, { passive: true });
            document.addEventListener('visibilitychange', function () { if (document.hidden) stop(); else start(); });
            setSlide(0); start();
        })();
    </script>
</body>
</html>