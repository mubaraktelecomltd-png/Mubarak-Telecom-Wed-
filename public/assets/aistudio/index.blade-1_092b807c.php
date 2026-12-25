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

    $siteSettings = \Illuminate\Support\Facades\Schema::hasTable('site_settings')
        ? \Illuminate\Support\Facades\DB::table('site_settings')->pluck('setting_value', 'setting_key')
        : collect();

    $resolveSiteSettingLink = function (array $keys, string $fallbackUrl) use (&$siteSettings): string {
        foreach ($keys as $k) {
            if (!empty($siteSettings[$k]) && trim((string) $siteSettings[$k]) !== '') {
                return trim((string) $siteSettings[$k]);
            }
        }
        return $fallbackUrl;
    };

    $siteName = trim((string) (
        $siteSettings['site_name']
        ?? $siteSettings['company_name']
        ?? $siteSettings['app_name']
        ?? 'Telecom My'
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
                foreach (\Illuminate\Support\Facades\File::files(public_path($dir)) as $f) {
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
    $levelName       = strtoupper((string) ($currentLevelObj->name ?? 'SELLER'));

    $displayAccountName = trim((string) ($user->phone ?? '')) !== ''
        ? (string) $user->phone
        : (trim((string) ($user->username ?? '')) !== '' ? (string) $user->username : (string) ($user->name ?? 'User'));

    $gateways = \Illuminate\Support\Facades\Schema::hasTable('payment_gateways')
        ? \Illuminate\Support\Facades\DB::table('payment_gateways')->where('status', 1)->orderBy('id', 'asc')->get()
        : collect();

    $personalNumbers = \Illuminate\Support\Facades\Schema::hasTable('personal_payment_numbers')
        ? \Illuminate\Support\Facades\DB::table('personal_payment_numbers')->where('status', 1)->orderBy('id', 'asc')->get()
        : collect();

    // Admin-managed dashboard icons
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
            } elseif ($targetUrl !== '' && \Illuminate\Support\Str::startsWith($targetUrl, ['https://', 'http://', '/']) && !\Illuminate\Support\Str::startsWith($targetUrl, ['//'])) {
                $href = $targetUrl;
            }

            $imgUrl = $normalizeStorageUrl(trim((string) ($item->image_path ?? $item->image ?? $item->icon_image ?? '')));
            $item->title = trim((string) ($item->title ?? $item->name ?? 'Service'));
            $item->resolved_href = $href;
            $item->resolved_image_url = $imgUrl;
            $item->is_image_icon = (($item->icon_type ?? 'fontawesome') === 'image' && !empty($imgUrl)) || (!empty($imgUrl) && empty($item->icon_class));
            $item->open_new_tab = (bool) ($item->open_in_new_tab ?? false) || (($item->target_type ?? 'internal') === 'external');
            $item->from_color = trim((string) ($item->gradient_start ?? $item->background_color ?? '')) ?: '#2563eb';
            $item->to_color = trim((string) ($item->gradient_end ?? $item->icon_color ?? '')) ?: '#38bdf8';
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
            'bkash'       => ['bkash', 'user.bkash'],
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

            if ($showOnDashCol && (int) ($iconObj->show_on_dashboard ?? 1) !== 1) {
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
        if (trim((string) ($ov->title ?? '')) !== '') $defaultTile['label'] = trim((string) $ov->title);
        if (trim((string) ($ov->icon_class ?? '')) !== '') $defaultTile['icon'] = trim((string) $ov->icon_class);
        if (trim((string) ($ov->from_color ?? '')) !== '') $defaultTile['from'] = trim((string) $ov->from_color);
        if (trim((string) ($ov->to_color ?? '')) !== '') $defaultTile['to'] = trim((string) $ov->to_color);
        if (!empty($ov->resolved_href)) $defaultTile['href'] = $ov->resolved_href;
        if ($ov->is_image_icon && !empty($ov->resolved_image_url)) $defaultTile['image_url'] = $ov->resolved_image_url;
        if (!empty($ov->open_new_tab)) $defaultTile['external'] = true;
        return $defaultTile;
    };

    $sendMoneyUrl     = \Illuminate\Support\Facades\Route::has('user.send-money') ? route('user.send-money') : url('/user/send-money');
    $historyUrl       = \Illuminate\Support\Facades\Route::has('user.history') ? route('user.history') : url('/user/history');
    $profileUrl       = \Illuminate\Support\Facades\Route::has('user.profile') ? route('user.profile') : url('/user/profile');
    $talikhataUrl     = \Illuminate\Support\Facades\Route::has('user.talikhata') ? route('user.talikhata') : url('/user/talikhata');
    $logoutUrl        = \Illuminate\Support\Facades\Route::has('user.logout') ? route('user.logout') : url('/user/logout');
    $addMoneyRoute    = \Illuminate\Support\Facades\Route::has('user.add-money') ? route('user.add-money') : url('/user/add-money');

    // Authenticated Session FCM Endpoints
    $fcmRegisterUrl = \Illuminate\Support\Facades\Route::has('user.device.fcm-token.store')
        ? route('user.device.fcm-token.store')
        : url('/user/device/fcm-token');
    $fcmDeleteUrl = \Illuminate\Support\Facades\Route::has('user.device.fcm-token.destroy')
        ? route('user.device.fcm-token.destroy')
        : url('/user/device/fcm-token');

    $quickTiles = [
        $applyIconOverride(['action' => 'add_money', 'label' => 'Add Balance', 'icon' => 'fa-solid fa-sack-dollar', 'from' => '#059669', 'to' => '#10b981', 'glow' => 'rgba(16,185,129,0.42)', 'href' => null], 'add-balance'),
        $applyIconOverride(['label' => 'Send Money', 'icon' => 'fa-solid fa-paper-plane', 'from' => '#4338ca', 'to' => '#6366f1', 'glow' => 'rgba(99,102,241,0.42)', 'href' => $sendMoneyUrl], 'send-money'),
        $applyIconOverride(['label' => 'Add User', 'icon' => 'fa-solid fa-user-plus', 'from' => '#0284c7', 'to' => '#38bdf8', 'glow' => 'rgba(14,165,233,0.42)', 'href' => $resolveFolderViewOrRoute('user.add-user', 'Add-user', '/user/add-user')], 'add-user'),
        $applyIconOverride(['label' => 'My users', 'icon' => 'fa-solid fa-users', 'from' => '#7c3aed', 'to' => '#a78bfa', 'glow' => 'rgba(124,58,237,0.42)', 'href' => $resolveFolderViewOrRoute('user.users', 'My-users', '/user/users')], 'my-users'),
    ];

    $recharge = [
        $applyIconOverride(['label' => 'Flexiload', 'icon' => 'fa-solid fa-mobile-screen-button', 'from' => '#0284c7', 'to' => '#38bdf8', 'glow' => 'rgba(14,165,233,0.4)', 'href' => $resolveFolderViewOrRoute('user.flexiload.index', 'Flexiload', '/user/flexiload')], 'flexiload'),
        $applyIconOverride(['label' => 'Drive pack', 'icon' => 'fa-solid fa-layer-group', 'from' => '#2563eb', 'to' => '#60a5fa', 'glow' => 'rgba(37,99,235,0.4)', 'href' => $resolveFolderViewOrRoute('user.drive-pack', 'Drive-pack', '/user/drive-pack')], 'drive-pack'),
        $applyIconOverride(['label' => 'History', 'icon' => 'fa-solid fa-clock-rotate-left', 'from' => '#e11d48', 'to' => '#fb7185', 'glow' => 'rgba(225,29,72,0.4)', 'href' => $historyUrl], 'history'),
        $applyIconOverride(['label' => 'Regular pack', 'icon' => 'fa-solid fa-sim-card', 'from' => '#d97706', 'to' => '#fbbf24', 'glow' => 'rgba(217,119,6,0.4)', 'href' => $resolveFolderViewOrRoute('user.regular-pack', 'Regular-pack', '/user/regular-pack')], 'regular-pack'),
        $applyIconOverride(['label' => 'bKash', 'icon' => 'fa-solid fa-dove', 'from' => '#db2777', 'to' => '#f472b6', 'glow' => 'rgba(219,39,119,0.4)', 'href' => $resolveFolderViewOrRoute('user.bkash', 'Bkash', '/user/bkash')], 'bkash'),
        $applyIconOverride(['label' => 'Nagad', 'icon' => 'fa-solid fa-bolt-lightning', 'from' => '#ea580c', 'to' => '#fb923c', 'glow' => 'rgba(234,88,12,0.4)', 'href' => $resolveFolderViewOrRoute('user.nagad', 'Nagad', '/user/nagad')], 'nagad'),
        $applyIconOverride(['label' => 'Rocket', 'icon' => 'fa-solid fa-rocket', 'from' => '#7c3aed', 'to' => '#a78bfa', 'glow' => 'rgba(124,58,237,0.4)', 'href' => $resolveFolderViewOrRoute('user.rocket', 'Rocket', '/user/rocket')], 'rocket'),
        $applyIconOverride(['label' => 'Pay Bill', 'icon' => 'fa-solid fa-file-invoice-dollar', 'from' => '#0d9488', 'to' => '#2dd4bf', 'glow' => 'rgba(13,148,136,0.4)', 'href' => $resolveFolderViewOrRoute('user.pay-bill', 'Pay-bill', '/user/pay-bill')], 'pay-bill'),
    ];

    $shoppingTarget = $resolveSiteSettingLink(['shopping_url', 'shop_url', 'shopping_link', 'shop_link'], $resolveFolderViewOrRoute('user.shopping', 'Shop', '/user/shopping'));
    $isShoppingExternal = \Illuminate\Support\Str::startsWith($shoppingTarget, ['http://', 'https://']);

    $linksAndServices = [
        $applyIconOverride(['label' => 'WhatsApp', 'icon' => 'fa-brands fa-whatsapp', 'from' => '#16a34a', 'to' => '#22c55e', 'glow' => 'rgba(34,197,94,0.4)', 'href' => $resolveSiteSettingLink(['whatsapp_url', 'whatsapp_link', 'whatsapp'], 'https://whatsapp.com'), 'external' => true], 'whatsapp'),
        $applyIconOverride(['label' => 'Telegram', 'icon' => 'fa-brands fa-telegram', 'from' => '#0284c7', 'to' => '#38bdf8', 'glow' => 'rgba(14,165,233,0.4)', 'href' => $resolveSiteSettingLink(['telegram_url', 'telegram_link', 'telegram'], 'https://t.me'), 'external' => true], 'telegram'),
        $applyIconOverride(['label' => 'YouTube', 'icon' => 'fa-brands fa-youtube', 'from' => '#dc2626', 'to' => '#f87171', 'glow' => 'rgba(239,68,68,0.4)', 'href' => $resolveSiteSettingLink(['youtube_url', 'youtube_link', 'youtube'], 'https://youtube.com'), 'external' => true], 'youtube'),
        $applyIconOverride(['label' => 'Shopping', 'icon' => 'fa-solid fa-basket-shopping', 'from' => '#334155', 'to' => '#64748b', 'glow' => 'rgba(51,65,85,0.4)', 'href' => $shoppingTarget, 'external' => $isShoppingExternal], 'shopping'),
    ];

    $securityAndSettings = [
        $applyIconOverride(['label' => 'Password', 'icon' => 'fa-solid fa-lock', 'from' => '#e11d48', 'to' => '#fb7185', 'glow' => 'rgba(225,29,72,0.4)', 'href' => $resolveFolderViewOrRoute('user.password', 'Security/Password', '/user/password')], 'password'),
        $applyIconOverride(['label' => 'PIN', 'icon' => 'fa-solid fa-key', 'from' => '#4f46e5', 'to' => '#818cf8', 'glow' => 'rgba(99,102,241,0.4)', 'href' => $resolveFolderViewOrRoute('user.pin', 'Security/Pin', '/user/pin')], 'pin'),
        $applyIconOverride(['label' => 'Device lock', 'icon' => 'fa-solid fa-fingerprint', 'from' => '#0d9488', 'to' => '#2dd4bf', 'glow' => 'rgba(20,184,166,0.4)', 'href' => $resolveFolderViewOrRoute('user.device-lock', 'Security/Device', '/user/device-lock')], 'device-lock'),
        $applyIconOverride(['label' => 'Two-step', 'icon' => 'fa-solid fa-shield-halved', 'from' => '#2563eb', 'to' => '#60a5fa', 'glow' => 'rgba(37,99,235,0.4)', 'href' => $resolveFolderViewOrRoute('user.two-step', 'Security/Two-step', '/user/two-step')], 'two-step'),
        $applyIconOverride(['label' => 'Support', 'icon' => 'fa-solid fa-headset', 'from' => '#0284c7', 'to' => '#38bdf8', 'glow' => 'rgba(14,165,233,0.4)', 'href' => $resolveFolderViewOrRoute('user.support', 'Support', '/user/support')], 'support'),
        $applyIconOverride(['label' => 'Profile', 'icon' => 'fa-solid fa-id-badge', 'from' => '#9333ea', 'to' => '#c084fc', 'glow' => 'rgba(147,51,234,0.4)', 'href' => $profileUrl], 'profile'),
    ];

    $servicesHubItems = collect($allAdminServiceIcons);
    if ($servicesHubItems->isEmpty()) {
        foreach (array_merge($quickTiles, $recharge, $linksAndServices, $securityAndSettings) as $t) {
            if (!empty($t['href'])) {
                $servicesHubItems->push([
                    'title'      => $t['label'],
                    'category'   => 'All Services',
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
    if (\Illuminate\Support\Facades\Schema::hasTable('dashboard_banners')) {
        $query = \Illuminate\Support\Facades\DB::table('dashboard_banners');
        if (\Illuminate\Support\Facades\Schema::hasColumn('dashboard_banners', 'is_active')) $query->where('is_active', 1);
        elseif (\Illuminate\Support\Facades\Schema::hasColumn('dashboard_banners', 'status')) $query->where('status', 1);
        if (\Illuminate\Support\Facades\Schema::hasColumn('dashboard_banners', 'sort_order')) $query->orderBy('sort_order', 'asc');
        foreach ($query->orderBy('id', 'desc')->get() as $r) {
            $imgUrl = $normalizeStorageUrl(trim((string) ($r->image_path ?? $r->image ?? $r->banner ?? '')));
            $linkUrl = trim((string) ($r->target_url ?? $r->link ?? $r->url ?? ''));
            $isSafeLink = $linkUrl !== '' && \Illuminate\Support\Str::startsWith($linkUrl, ['https://', 'http://', '/']) && !\Illuminate\Support\Str::startsWith($linkUrl, ['//']);
            if ($imgUrl) $adminBanners->push(['image_url' => $imgUrl, 'link' => $isSafeLink ? $linkUrl : '']);
        }
    }

    $adminNotifications = collect();
    $unreadNotices = 0;
    foreach (['notifications', 'notices', 'admin_notifications', 'announcements'] as $nTable) {
        if (\Illuminate\Support\Facades\Schema::hasTable($nTable)) {
            $query = \Illuminate\Support\Facades\DB::table($nTable);
            if (\Illuminate\Support\Facades\Schema::hasColumn($nTable, 'status')) $query->where('status', 1);
            elseif (\Illuminate\Support\Facades\Schema::hasColumn($nTable, 'is_active')) $query->where('is_active', 1);
            foreach ($query->orderBy('id', 'desc')->limit(20)->get() as $n) {
                $nTitle = trim((string) ($n->title ?? $n->subject ?? $n->heading ?? 'নোটিফিকেশন'));
                $nBody  = trim((string) ($n->message ?? $n->body ?? $n->description ?? $n->content ?? ''));
                $nImg   = $normalizeStorageUrl(trim((string) ($n->image ?? $n->banner ?? $n->photo ?? $n->image_path ?? '')));
                $nLink  = trim((string) ($n->link ?? $n->url ?? $n->action_url ?? ''));
                $nDate  = !empty($n->created_at) ? \Illuminate\Support\Carbon::parse($n->created_at)->format('d-m-Y h:i A') : '';
                if (!str_contains(strtolower($nTitle . ' ' . $nBody), 'welcome') && !str_contains($nTitle . ' ' . $nBody, 'স্বাগতম')) {
                    $adminNotifications->push(['id' => $n->id ?? uniqid('n_'), 'title' => $nTitle, 'message' => $nBody, 'image_url' => $nImg, 'link' => $nLink, 'created_at' => $nDate]);
                }
            }
            $unreadNotices = $adminNotifications->count();
            if ($adminNotifications->isNotEmpty()) break;
        }
    }

    $rawSuccess = session('success');
    $cleanSuccess = (!empty($rawSuccess) && !str_contains(strtolower((string) $rawSuccess), 'welcome') && !str_contains((string) $rawSuccess, 'স্বাগতম')) ? (string) $rawSuccess : null;
@endphp
<!DOCTYPE html>
<html lang="bn">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no, viewport-fit=cover">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="user-fcm-register-url" content="{{ $fcmRegisterUrl }}">
    <meta name="user-fcm-delete-url" content="{{ $fcmDeleteUrl }}">
    <meta name="theme-color" content="#0f2557">
    <title>Dashboard · {{ $siteName }}</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Hind+Siliguri:wght@400;500;600;700&display=swap">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">
    <style>
        :root {
            --bg-page: #edf2ff;
            --card-bg: #ffffff;
            --navy-1: #0b1c40;
            --navy-2: #163b8a;
            --text-main: #0f172a;
            --text-muted: #64748b;
            --accent: #2563eb;
            --shadow-card: 0 10px 28px rgba(15, 23, 42, 0.08);
            --radius-card: 22px;
        }
        * { box-sizing: border-box; -webkit-tap-highlight-color: transparent; }
        html, body {
            margin: 0;
            padding: 0;
            font-family: 'Hind Siliguri', system-ui, -apple-system, sans-serif;
            background: linear-gradient(180deg, #e7eefc 0%, #f5f8ff 45%, #edf2ff 100%);
            color: var(--text-main);
            min-height: 100vh;
            overflow-x: hidden;
        }
        body { padding-bottom: calc(96px + env(safe-area-inset-bottom, 0px)); }
        a { text-decoration: none; color: inherit; }

        /* Top App Header */
        .app-header {
            position: sticky;
            top: 0;
            z-index: 40;
            background: linear-gradient(135deg, #0a1936 0%, #173a8a 60%, #1e4ed8 100%);
            padding: 12px 14px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            box-shadow: 0 6px 20px rgba(11, 28, 64, 0.25);
        }
        .brand-wrap { display: flex; align-items: center; gap: 10px; min-width: 0; }
        .brand-logo {
            width: 40px; height: 40px; min-width: 40px; max-width: 40px; max-height: 40px;
            border-radius: 11px; overflow: hidden; background: rgba(255,255,255,0.12);
            border: 1.5px solid rgba(255,255,255,0.28);
            display: flex; align-items: center; justify-content: center;
        }
        .brand-logo img { width: 100%; height: 100%; object-fit: cover; display: block; }
        .brand-logo i { color: #fde047; font-size: 18px; }
        .brand-text { min-width: 0; color: #fff; }
        .brand-title { font-size: 16px; font-weight: 700; line-height: 1.15; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
        .brand-sub { font-size: 10px; letter-spacing: .08em; opacity: .78; text-transform: uppercase; margin-top: 2px; }

        .header-actions { display: flex; align-items: center; gap: 8px; }
        .hdr-btn {
            position: relative;
            width: 36px; height: 36px; border-radius: 50%; border: none;
            background: rgba(255,255,255,0.16); color: #fff;
            display: flex; align-items: center; justify-content: center; cursor: pointer;
            font-size: 15px; transition: transform .15s;
        }
        .hdr-btn:active { transform: scale(.92); }
        .hdr-btn.gold { background: linear-gradient(135deg, #f59e0b, #fbbf24); color: #fff; box-shadow: 0 3px 10px rgba(245,158,11,.4); }
        .hdr-btn.avatar { padding: 0; overflow: hidden; background: #fff; color: #0f172a; border: 2px solid rgba(255,255,255,.7); }
        .hdr-btn.avatar img { width: 100%; height: 100%; object-fit: cover; display: block; }
        .hdr-badge {
            position: absolute; top: -3px; right: -3px;
            min-width: 17px; height: 17px; padding: 0 4px;
            border-radius: 99px; background: #ef4444; color: #fff;
            font-size: 10px; font-weight: 700; display: flex; align-items: center; justify-content: center;
            border: 1.5px solid #0f2557;
        }

        /* Main Container */
        .dash-container { max-width: 520px; margin: 0 auto; padding: 14px 12px 18px; display: flex; flex-direction: column; gap: 14px; }

        .flash { padding: 10px 14px; border-radius: 14px; font-size: 13px; font-weight: 600; }
        .flash-ok { background: #dcfce7; color: #166534; border: 1px solid #86efac; }
        .flash-err { background: #fee2e2; color: #991b1b; border: 1px solid #fca5a5; }

        /* Card Shell */
        .card {
            background: var(--card-bg);
            border-radius: var(--radius-card);
            padding: 15px 14px;
            box-shadow: var(--shadow-card);
            border: 1px solid rgba(226, 232, 240, 0.85);
        }

        /* Account & Balance Strip */
        .account-strip {
            display: flex; align-items: center; justify-content: space-between; gap: 8px;
            padding-bottom: 14px; margin-bottom: 14px;
            border-bottom: 1px solid #f1f5f9;
        }
        .acc-label { font-size: 10px; font-weight: 700; letter-spacing: .06em; color: #64748b; text-transform: uppercase; }
        .acc-value { font-size: 14px; font-weight: 700; color: #0f172a; max-width: 112px; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }

        .balance-pill {
            border: none; cursor: pointer;
            background: linear-gradient(135deg, #0b1c40 0%, #1e3a8a 100%);
            color: #fff; padding: 9px 15px; border-radius: 999px;
            display: flex; align-items: center; gap: 8px;
            box-shadow: 0 8px 20px rgba(15, 37, 87, 0.35);
            font-size: 13px; font-weight: 700; white-space: nowrap;
            transition: transform .15s ease;
        }
        .balance-pill:active { transform: scale(.96); }
        .tk-dot {
            width: 22px; height: 22px; border-radius: 50%;
            background: linear-gradient(135deg, #0ea5e9, #38bdf8);
            display: inline-flex; align-items: center; justify-content: center;
            font-size: 12px; font-weight: 800; color: #fff;
        }
        .level-wrap { text-align: right; }
        .level-badge {
            display: inline-block; margin-top: 3px;
            padding: 3px 9px; border-radius: 999px;
            background: #eff6ff; color: #1d4ed8;
            border: 1px solid #bfdbfe;
            font-size: 10px; font-weight: 800; letter-spacing: .04em;
        }

        /* Section Header */
        .sec-head { display: flex; align-items: center; justify-content: space-between; margin-bottom: 14px; }
        .sec-title { display: flex; align-items: center; gap: 8px; font-size: 15px; font-weight: 700; color: #0f172a; }
        .sec-bar { width: 4px; height: 18px; border-radius: 99px; background: linear-gradient(180deg, #0284c7, #38bdf8); }
        .sec-link {
            font-size: 12px; font-weight: 700; color: #1d4ed8;
            background: #eff6ff; border: 1px solid #dbeafe;
            padding: 4px 12px; border-radius: 999px;
        }

        /* 4-Column 3D Glossy Icon Grid */
        .icon-grid { display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)); gap: 14px 8px; }
        .tile {
            display: flex; flex-direction: column; align-items: center; gap: 7px;
            text-align: center; cursor: pointer; background: none; border: none; padding: 0; font-family: inherit;
        }
        .tile-box {
            width: 56px; height: 56px; border-radius: 17px; position: relative; overflow: hidden;
            display: flex; align-items: center; justify-content: center;
            color: #fff; font-size: 24px;
            background: linear-gradient(145deg, var(--c-from), var(--c-to));
            box-shadow: 0 8px 16px -4px var(--c-glow), inset 0 2px 3px rgba(255,255,255,.35), inset 0 -3px 6px rgba(0,0,0,.15);
            transition: transform .15s ease;
        }
        .tile-box::before {
            content: ''; position: absolute; top: 0; left: 0; right: 0; height: 48%;
            background: linear-gradient(180deg, rgba(255,255,255,.28) 0%, rgba(255,255,255,0) 100%);
            pointer-events: none;
        }
        .tile-box img { width: 100%; height: 100%; object-fit: cover; display: block; position: relative; z-index: 1; }
        .tile-box i { position: relative; z-index: 1; filter: drop-shadow(0 2px 3px rgba(0,0,0,.18)); }
        .tile:active .tile-box { transform: scale(.92); }
        .tile-label {
            font-size: 11.5px; font-weight: 700; color: #1e293b; line-height: 1.2;
            max-width: 100%; display: -webkit-box; -webkit-line-clamp: 2; -webkit-box-orient: vertical; overflow: hidden;
        }
        /* Logout form is a grid item; the button keeps the same tile design. */
        .logout-tile-form { margin: 0; min-width: 0; width: 100%; }
        .logout-tile-button { width: 100%; color: inherit; }
        .logout-tile-button:disabled { opacity: .72; cursor: wait; }

        /* Banner Slider (hides broken images automatically) */
        .banner-wrap { overflow: hidden; border-radius: 18px; position: relative; background: #e2e8f0; }
        .banner-track { display: flex; transition: transform .45s ease; }
        .banner-slide { min-width: 100%; display: block; }
        .banner-slide img { width: 100%; height: 145px; object-fit: cover; display: block; }

        /* Floating Bottom Navigation */
        .bottom-nav-wrap {
            position: fixed; left: 0; right: 0; bottom: calc(10px + env(safe-area-inset-bottom, 0px));
            z-index: 50; display: flex; justify-content: center; padding: 0 12px; pointer-events: none;
        }
        .bottom-nav {
            pointer-events: auto;
            width: 100%; max-width: 480px;
            background: linear-gradient(135deg, #0b1936 0%, #162e63 100%);
            border-radius: 26px; padding: 6px;
            display: grid; grid-template-columns: repeat(5, 1fr); gap: 4px;
            box-shadow: 0 14px 30px rgba(11, 25, 54, 0.42);
            border: 1px solid rgba(255,255,255,.12);
        }
        .nav-item {
            display: flex; flex-direction: column; align-items: center; justify-content: center; gap: 2px;
            padding: 7px 4px; border-radius: 20px; border: none; background: transparent;
            color: rgba(255,255,255,.72); font-size: 10.5px; font-weight: 600;
            cursor: pointer; font-family: inherit;
        }
        .nav-item i { font-size: 16px; }
        .nav-item.active {
            background: linear-gradient(135deg, #0284c7, #38bdf8);
            color: #fff; box-shadow: 0 6px 14px rgba(14,165,233,.4);
        }

        /* Modals */
        .modal-backdrop {
            position: fixed; inset: 0; z-index: 100;
            background: rgba(15, 23, 42, 0.58); backdrop-filter: blur(4px);
            display: none; align-items: flex-end; justify-content: center; padding: 14px;
        }
        .modal-backdrop.open { display: flex; }
        .modal-sheet {
            width: 100%; max-width: 480px; max-height: 82vh; overflow-y: auto;
            background: #fff; border-radius: 24px; padding: 18px 16px 20px;
            box-shadow: 0 20px 50px rgba(15, 23, 42, 0.35);
            animation: slideUp .22s ease;
        }
        @keyframes slideUp { from { transform: translateY(24px); opacity: 0; } to { transform: translateY(0); opacity: 1; } }
        .modal-head { display: flex; align-items: center; justify-content: space-between; margin-bottom: 14px; }
        .modal-title { font-size: 16px; font-weight: 700; color: #0f172a; }
        .modal-close {
            width: 32px; height: 32px; border-radius: 50%; border: none;
            background: #f1f5f9; color: #334155; font-size: 16px; cursor: pointer;
        }
        .wallet-row {
            display: flex; align-items: center; justify-content: space-between;
            padding: 12px 14px; border-radius: 14px; background: #f8fafc;
            border: 1px solid #e2e8f0; margin-bottom: 10px;
        }
        .wallet-amt { font-size: 16px; font-weight: 800; color: #0f2557; }
        .notice-item { padding: 12px; border-radius: 14px; background: #f8fafc; border: 1px solid #e2e8f0; margin-bottom: 10px; }
        .notice-item h4 { margin: 0 0 4px; font-size: 14px; color: #0f172a; }
        .notice-item p { margin: 0; font-size: 12.5px; color: #475569; }
        .notice-date { font-size: 11px; color: #94a3b8; margin-top: 6px; }
        .btn-primary {
            display: block; width: 100%; text-align: center; border: none; cursor: pointer;
            padding: 11px 14px; border-radius: 14px; font-weight: 700; font-size: 14px;
            background: linear-gradient(135deg, #0b1c40, #2563eb); color: #fff; font-family: inherit;
        }
    </style>
</head>
<body>
    <!-- Top Header -->
    <header class="app-header">
        <div class="brand-wrap">
            <div class="brand-logo">
                @if($siteLogoUrl)
                    <img src="{{ $siteLogoUrl }}" alt="{{ $siteName }}" onerror="this.style.display='none'; this.parentElement.innerHTML='<i class=\'fa-solid fa-crown\'></i>';">
                @else
                    <i class="fa-solid fa-crown"></i>
                @endif
            </div>
            <div class="brand-text">
                <div class="brand-title">{{ $siteName }}</div>
                <div class="brand-sub">PRO WEBVIEW</div>
            </div>
        </div>
        <div class="header-actions">
            <button type="button" class="hdr-btn" onclick="openModal('noticeModal')" aria-label="Notifications">
                <i class="fa-solid fa-bell"></i>
                @if($unreadNotices > 0)
                    <span class="hdr-badge">{{ $unreadNotices > 99 ? '99+' : $unreadNotices }}</span>
                @endif
            </button>
            <button type="button" class="hdr-btn gold" onclick="openModal('walletModal')" aria-label="Level & Balance">
                <i class="fa-solid fa-crown"></i>
            </button>
            <a href="{{ $profileUrl }}" class="hdr-btn avatar" aria-label="Profile">
                @if($userAvatarUrl)
                    <img src="{{ $userAvatarUrl }}" alt="User" onerror="this.style.display='none'; this.parentElement.innerHTML='<i class=\'fa-solid fa-user\'></i>';">
                @else
                    <i class="fa-solid fa-user"></i>
                @endif
            </a>
        </div>
    </header>

    <!-- Main Dashboard -->
    <main class="dash-container">
        @if($cleanSuccess)
            <div class="flash flash-ok" role="status">{{ $cleanSuccess }}</div>
        @endif
        @if(session('error'))
            <div class="flash flash-err" role="alert">{{ session('error') }}</div>
        @endif

        <!-- Card 1: Account / Balance / Quick Actions -->
        <section class="card">
            <div class="account-strip">
                <div>
                    <div class="acc-label">MY ACCOUNT</div>
                    <div class="acc-value">{{ $displayAccountName }}</div>
                </div>
                <button type="button" class="balance-pill" id="balanceToggleBtn" onclick="toggleBalancePill()">
                    <span class="tk-dot">৳</span>
                    <span id="balancePillText">My Balance</span>
                </button>
                <div class="level-wrap">
                    <div class="acc-label">MY LEVEL</div>
                    <span class="level-badge">{{ $levelName }}</span>
                </div>
            </div>

            <div class="icon-grid">
                @foreach($quickTiles as $t)
                    @if(($t['action'] ?? '') === 'add_money' && empty($t['href']))
                        <button type="button" class="tile" onclick="openModal('addMoneyModal')">
                            <span class="tile-box" style="--c-from: {{ $t['from'] }}; --c-to: {{ $t['to'] }}; --c-glow: {{ $t['glow'] }};">
                                @if(!empty($t['image_url']))
                                    <img src="{{ $t['image_url'] }}" alt="{{ $t['label'] }}">
                                @else
                                    <i class="{{ $t['icon'] }}"></i>
                                @endif
                            </span>
                            <span class="tile-label">{{ $t['label'] }}</span>
                        </button>
                    @else
                        <a href="{{ $t['href'] ?: '#' }}" class="tile" @if(!empty($t['external'])) target="_blank" rel="noopener" @endif>
                            <span class="tile-box" style="--c-from: {{ $t['from'] }}; --c-to: {{ $t['to'] }}; --c-glow: {{ $t['glow'] }};">
                                @if(!empty($t['image_url']))
                                    <img src="{{ $t['image_url'] }}" alt="{{ $t['label'] }}">
                                @else
                                    <i class="{{ $t['icon'] }}"></i>
                                @endif
                            </span>
                            <span class="tile-label">{{ $t['label'] }}</span>
                        </a>
                    @endif
                @endforeach
            </div>
        </section>

        <!-- Card 2: Recharge & Bill Payments -->
        <section class="card">
            <div class="sec-head">
                <div class="sec-title"><span class="sec-bar"></span> Recharge &amp; Bill Payments</div>
                <a href="{{ $historyUrl }}" class="sec-link">History &rsaquo;</a>
            </div>
            <div class="icon-grid">
                @foreach($recharge as $t)
                    <a href="{{ $t['href'] ?: '#' }}" class="tile" @if(!empty($t['external'])) target="_blank" rel="noopener" @endif>
                        <span class="tile-box" style="--c-from: {{ $t['from'] }}; --c-to: {{ $t['to'] }}; --c-glow: {{ $t['glow'] }};">
                            @if(!empty($t['image_url']))
                                <img src="{{ $t['image_url'] }}" alt="{{ $t['label'] }}">
                            @else
                                <i class="{{ $t['icon'] }}"></i>
                            @endif
                        </span>
                        <span class="tile-label">{{ $t['label'] }}</span>
                    </a>
                @endforeach
            </div>
        </section>

        <!-- Optional Admin Extra Icons (clean 4-column grid) -->
        @if($extraAdminIcons->isNotEmpty())
            <section class="card">
                <div class="sec-head">
                    <div class="sec-title"><span class="sec-bar"></span> More Services</div>
                </div>
                <div class="icon-grid">
                    @foreach($extraAdminIcons as $ex)
                        <a href="{{ $ex->resolved_href ?: '#' }}" class="tile" @if($ex->open_new_tab) target="_blank" rel="noopener" @endif>
                            <span class="tile-box" style="--c-from: {{ $ex->from_color }}; --c-to: {{ $ex->to_color }}; --c-glow: {{ $ex->glow_color }};">
                                @if($ex->is_image_icon && !empty($ex->resolved_image_url))
                                    <img src="{{ $ex->resolved_image_url }}" alt="{{ $ex->title }}">
                                @else
                                    <i class="{{ $ex->icon_class ?: 'fa-solid fa-cube' }}"></i>
                                @endif
                            </span>
                            <span class="tile-label">{{ $ex->title }}</span>
                        </a>
                    @endforeach
                </div>
            </section>
        @endif

        <!-- Optional Promo Banners (auto-hides if image fails to load) -->
        @if($adminBanners->isNotEmpty())
            <section class="card" style="padding: 8px;" id="bannerCard">
                <div class="banner-wrap">
                    <div class="banner-track" id="bannerTrack">
                        @foreach($adminBanners as $b)
                            <a href="{{ $b['link'] ?: 'javascript:void(0)' }}" class="banner-slide" @if(!empty($b['link'])) target="_blank" rel="noopener" @endif>
                                <img src="{{ $b['image_url'] }}" alt="Banner" onerror="this.closest('.banner-slide').remove(); if(!document.querySelector('#bannerTrack .banner-slide')) document.getElementById('bannerCard').style.display='none';">
                            </a>
                        @endforeach
                    </div>
                </div>
            </section>
        @endif

        <!-- Card 3: Link & Service -->
        <section class="card">
            <div class="sec-head">
                <div class="sec-title"><span class="sec-bar"></span> Link &amp; Service</div>
            </div>
            <div class="icon-grid">
                @foreach($linksAndServices as $t)
                    <a href="{{ $t['href'] ?: '#' }}" class="tile" @if(!empty($t['external'])) target="_blank" rel="noopener" @endif>
                        <span class="tile-box" style="--c-from: {{ $t['from'] }}; --c-to: {{ $t['to'] }}; --c-glow: {{ $t['glow'] }};">
                            @if(!empty($t['image_url']))
                                <img src="{{ $t['image_url'] }}" alt="{{ $t['label'] }}">
                            @else
                                <i class="{{ $t['icon'] }}"></i>
                            @endif
                        </span>
                        <span class="tile-label">{{ $t['label'] }}</span>
                    </a>
                @endforeach
            </div>
        </section>

        <!-- Card 4: Security & Settings -->
        <section class="card">
            <div class="sec-head">
                <div class="sec-title"><span class="sec-bar"></span> Security &amp; Settings</div>
            </div>
            <div class="icon-grid">
                @foreach($securityAndSettings as $t)
                    <a href="{{ $t['href'] ?: '#' }}" class="tile">
                        <span class="tile-box" style="--c-from: {{ $t['from'] }}; --c-to: {{ $t['to'] }}; --c-glow: {{ $t['glow'] }};">
                            @if(!empty($t['image_url']))
                                <img src="{{ $t['image_url'] }}" alt="{{ $t['label'] }}">
                            @else
                                <i class="{{ $t['icon'] }}"></i>
                            @endif
                        </span>
                        <span class="tile-label">{{ $t['label'] }}</span>
                    </a>
                @endforeach
                <button type="button" class="tile" onclick="openModal('noticeModal')">
                    <span class="tile-box" style="--c-from: #d97706; --c-to: #fbbf24; --c-glow: rgba(217,119,6,.4);">
                        <i class="fa-solid fa-envelope-open-text"></i>
                    </span>
                    <span class="tile-label">Notice</span>
                </button>
                <form id="telecomLogoutForm"
                      class="logout-tile-form"
                      action="{{ $logoutUrl }}"
                      method="POST">
                    @csrf
                    <button type="submit" class="tile logout-tile-button">
                        <span class="tile-box" style="--c-from: #e11d48; --c-to: #f43f5e; --c-glow: rgba(225,29,72,.45);">
                            <i class="fa-solid fa-power-off"></i>
                        </span>
                        <span class="tile-label">Logout</span>
                    </button>
                </form>
            </div>
        </section>
    </main>

    <!-- Floating Bottom Navigation Bar -->
    <div class="bottom-nav-wrap">
        <nav class="bottom-nav" aria-label="Primary Navigation">
            <a href="{{ url('/user/dashboard') }}" class="nav-item active">
                <i class="fa-solid fa-house"></i>
                <span>Home</span>
            </a>
            <a href="{{ $talikhataUrl }}" class="nav-item">
                <i class="fa-solid fa-book-open"></i>
                <span>টালিখাতা</span>
            </a>
            <button type="button" class="nav-item" onclick="openModal('servicesModal')">
                <i class="fa-solid fa-grip"></i>
                <span>Services</span>
            </button>
            <a href="{{ $historyUrl }}" class="nav-item">
                <i class="fa-solid fa-clock-rotate-left"></i>
                <span>History</span>
            </a>
            <a href="{{ $profileUrl }}" class="nav-item">
                <i class="fa-solid fa-user"></i>
                <span>Profile</span>
            </a>
        </nav>
    </div>

    <!-- Modal: Wallet / Balance Breakdown -->
    <div class="modal-backdrop" id="walletModal" onclick="backdropClose(event, 'walletModal')">
        <div class="modal-sheet">
            <div class="modal-head">
                <div class="modal-title">My Wallets</div>
                <button type="button" class="modal-close" onclick="closeModal('walletModal')">&times;</button>
            </div>
            <div class="wallet-row">
                <span>Main Balance</span>
                <span class="wallet-amt">৳ {{ number_format($mainBalance, 2) }}</span>
            </div>
            <div class="wallet-row">
                <span>Drive Balance</span>
                <span class="wallet-amt">৳ {{ number_format($driveBalance, 2) }}</span>
            </div>
            <div class="wallet-row">
                <span>Bank Balance</span>
                <span class="wallet-amt">৳ {{ number_format($bankBalance, 2) }}</span>
            </div>
            <a href="{{ $addMoneyRoute }}" class="btn-primary" style="margin-top: 8px;">Add Balance</a>
        </div>
    </div>

    <!-- Modal: Add Money -->
    <div class="modal-backdrop" id="addMoneyModal" onclick="backdropClose(event, 'addMoneyModal')">
        <div class="modal-sheet">
            <div class="modal-head">
                <div class="modal-title">Add Balance</div>
                <button type="button" class="modal-close" onclick="closeModal('addMoneyModal')">&times;</button>
            </div>
            <p style="font-size:13px;color:#475569;margin-top:0;">পেমেন্ট গেটওয়ে অথবা পার্সোনাল নম্বরে টাকা পাঠিয়ে ব্যালেন্স অ্যাড করুন।</p>
            @foreach($personalNumbers as $pn)
                <div class="wallet-row">
                    <span>{{ strtoupper((string) ($pn->method ?? $pn->operator ?? 'Number')) }}</span>
                    <strong>{{ $pn->number ?? '' }}</strong>
                </div>
            @endforeach
            <a href="{{ $addMoneyRoute }}" class="btn-primary">Continue to Add Balance</a>
        </div>
    </div>

    <!-- Modal: Notice / Notifications -->
    <div class="modal-backdrop" id="noticeModal" onclick="backdropClose(event, 'noticeModal')">
        <div class="modal-sheet">
            <div class="modal-head">
                <div class="modal-title">Notifications &amp; Notices</div>
                <button type="button" class="modal-close" onclick="closeModal('noticeModal')">&times;</button>
            </div>
            @forelse($adminNotifications as $n)
                <div class="notice-item">
                    <h4>{{ $n['title'] }}</h4>
                    <p>{{ $n['message'] }}</p>
                    @if(!empty($n['created_at']))
                        <div class="notice-date">{{ $n['created_at'] }}</div>
                    @endif
                </div>
            @empty
                <p style="text-align:center;color:#64748b;font-size:13px;padding:18px 0;">এই মুহূর্তে কোনো নতুন নোটিশ নেই।</p>
            @endforelse
        </div>
    </div>

    <!-- Modal: All Services Hub -->
    <div class="modal-backdrop" id="servicesModal" onclick="backdropClose(event, 'servicesModal')">
        <div class="modal-sheet">
            <div class="modal-head">
                <div class="modal-title">All Services</div>
                <button type="button" class="modal-close" onclick="closeModal('servicesModal')">&times;</button>
            </div>
            <div class="icon-grid">
                @foreach($servicesHubItems as $item)
                    <a href="{{ $item['href'] ?: '#' }}" class="tile" @if(!empty($item['external'])) target="_blank" rel="noopener" @endif>
                        <span class="tile-box" style="--c-from: {{ $item['from'] }}; --c-to: {{ $item['to'] }}; --c-glow: {{ $item['glow'] }};">
                            @if(!empty($item['image_url']))
                                <img src="{{ $item['image_url'] }}" alt="{{ $item['title'] }}">
                            @else
                                <i class="{{ $item['icon_class'] }}"></i>
                            @endif
                        </span>
                        <span class="tile-label">{{ $item['title'] }}</span>
                    </a>
                @endforeach
            </div>
        </div>
    </div>

    <!-- UI Scripts -->
    <script>
        let balanceShown = false;
        const mainBalFormatted = '৳ ' + @json(number_format($mainBalance, 2));
        function toggleBalancePill() {
            const el = document.getElementById('balancePillText');
            balanceShown = !balanceShown;
            el.textContent = balanceShown ? mainBalFormatted : 'My Balance';
            if (balanceShown) {
                setTimeout(() => {
                    balanceShown = false;
                    if (el) el.textContent = 'My Balance';
                }, 4000);
            }
        }
        function openModal(id) { document.getElementById(id)?.classList.add('open'); }
        function closeModal(id) { document.getElementById(id)?.classList.remove('open'); }
        function backdropClose(e, id) { if (e.target.id === id) closeModal(id); }

        // Auto banner slider
        (function () {
            const track = document.getElementById('bannerTrack');
            if (!track) return;
            let idx = 0;
            setInterval(() => {
                const count = track.children.length;
                if (count <= 1) return;
                idx = (idx + 1) % count;
                track.style.transform = 'translateX(-' + (idx * 100) + '%)';
            }, 3800);
        })();
    </script>

    <!-- FreeWebToApk Native FCM Token Manager: Android app only -->
    <script>
        (function () {
            'use strict';

            const CONFIG = {
                registerUrl: document.querySelector('meta[name="user-fcm-register-url"]')?.content || @json($fcmRegisterUrl),
                deleteUrl: document.querySelector('meta[name="user-fcm-delete-url"]')?.content || @json($fcmDeleteUrl),
                csrfToken: document.querySelector('meta[name="csrf-token"]')?.content || '',
                userId: @json((string) ($user->id ?? '')),
                tokenKey: 'telecom_user_fcm_token',
                deviceKey: 'telecom_user_device_id',
                appVersion: '1.0.0'
            };

            let syncPromise = null;

            function getDeviceId() {
                try {
                    let id = localStorage.getItem(CONFIG.deviceKey);
                    if (!id) {
                        id = (window.crypto && typeof window.crypto.randomUUID === 'function')
                            ? window.crypto.randomUUID()
                            : 'android-' + Date.now() + '-' + Math.random().toString(36).slice(2, 10);
                        localStorage.setItem(CONFIG.deviceKey, id);
                    }
                    return id;
                } catch (_) {
                    return 'android-device';
                }
            }

            function validToken(value) {
                // Firebase registration tokens are opaque strings. Do not
                // reject them based on a guessed prefix; validate their shape only.
                return typeof value === 'string' &&
                    value.trim().length >= 20 &&
                    value.trim().length <= 512;
            }

            async function registerToken(token) {
                if (!CONFIG.registerUrl || !validToken(token) || !CONFIG.userId) return false;

                const cleanToken = token.trim();
                const payload = {
                    fcm_token: cleanToken,
                    token: cleanToken,
                    platform: 'android',
                    device_id: getDeviceId(),
                    device_name: (navigator.userAgent || 'Android App').slice(0, 180),
                    app_version: CONFIG.appVersion
                };

                try {
                    const response = await fetch(CONFIG.registerUrl, {
                        method: 'POST',
                        credentials: 'same-origin',
                        headers: {
                            'Content-Type': 'application/json',
                            'Accept': 'application/json',
                            'X-Requested-With': 'XMLHttpRequest',
                            'X-CSRF-TOKEN': CONFIG.csrfToken
                        },
                        body: JSON.stringify(payload)
                    });

                    if (!response.ok) {
                        let detail = '';
                        try { detail = await response.text(); } catch (_) {}
                        console.warn('FCM token registration failed:', response.status, detail);
                        return false;
                    }

                    try {
                        localStorage.setItem(CONFIG.tokenKey, cleanToken);
                        window.__USER_PUSH_TOKEN__ = cleanToken;
                    } catch (_) {}
                    return true;
                } catch (error) {
                    console.warn('FCM token registration error:', error);
                    return false;
                }
            }

            async function unregisterToken() {
                let token = '';
                try { token = localStorage.getItem(CONFIG.tokenKey) || ''; } catch (_) {}
                if (!CONFIG.deleteUrl || !validToken(token)) return true;

                try {
                    const response = await fetch(CONFIG.deleteUrl, {
                        method: 'DELETE',
                        credentials: 'same-origin',
                        keepalive: true,
                        headers: {
                            'Content-Type': 'application/json',
                            'Accept': 'application/json',
                            'X-Requested-With': 'XMLHttpRequest',
                            'X-CSRF-TOKEN': CONFIG.csrfToken
                        },
                        body: JSON.stringify({ fcm_token: token, token: token })
                    });

                    if (response.ok) {
                        try { localStorage.removeItem(CONFIG.tokenKey); } catch (_) {}
                        return true;
                    }
                } catch (error) {
                    console.warn('FCM token deactivation error:', error);
                }
                return false;
            }

            function wait(ms) {
                return new Promise(function (resolve) { setTimeout(resolve, ms); });
            }

            async function collectAndSyncPushToken() {
                if (syncPromise) return syncPromise;

                // Register native Android tokens only; never collect browser tokens.
                if (!window.FreeApp || !window.FreeApp.push ||
                    typeof window.FreeApp.push.getId !== 'function') {
                    console.info('FCM: waiting for the FreeApp native bridge.');
                    return false;
                }

                syncPromise = (async function () {
                    try {
                        const push = window.FreeApp.push;

                        // Ask for notification permission once the native bridge exists.
                        if (typeof push.request === 'function') {
                            try { await push.request(); }
                            catch (error) { console.warn('FCM permission request:', error); }
                        }

                        // Associate the native installation with the logged-in Laravel user.
                        if (typeof push.login === 'function' && CONFIG.userId) {
                            try { await push.login(String(CONFIG.userId)); }
                            catch (error) { console.warn('FCM user association:', error); }
                        }

                        // getId() can legitimately return null while Firebase is creating
                        // the installation token. Retry instead of giving up after one call.
                        for (let attempt = 1; attempt <= 8; attempt++) {
                            const token = await push.getId();
                            if (validToken(token)) {
                                const saved = await registerToken(token);
                                if (saved) {
                                    console.info('FCM: native token registered with Laravel.');
                                    return true;
                                }
                                console.warn('FCM: token received, but Laravel registration failed.');
                                return false;
                            }

                            console.info('FCM: token not ready; retry', attempt, 'of 8.');
                            if (attempt < 8) await wait(1500);
                        }

                        console.warn('FCM: no valid native token was returned after retries.');
                        return false;
                    } catch (error) {
                        console.warn('Unable to obtain/register native FCM token:', error);
                        return false;
                    } finally {
                        syncPromise = null;
                    }
                })();

                return syncPromise;
            }

            window.collectAndSyncPushToken = collectAndSyncPushToken;
            window.TelecomUserFCM = {
                register: registerToken,
                unregister: unregisterToken,
                syncNow: collectAndSyncPushToken,
                getDeviceId: getDeviceId,
                getStoredToken: function () {
                    try { return localStorage.getItem(CONFIG.tokenKey) || ''; } catch (_) { return ''; }
                }
            };

            // FreeWebToApk fires this event when its native JavaScript bridge is ready.
            window.addEventListener('freeappready', collectAndSyncPushToken);
            if (window.FreeApp && window.FreeApp.push) {
                setTimeout(collectAndSyncPushToken, 500);
            }

            // Retry after the authenticated dashboard has finished loading.
            window.addEventListener('load', function () {
                setTimeout(collectAndSyncPushToken, 1500);
            }, { once: true });

            // Some WebView builders inject the native bridge after the page load
            // event. Poll briefly as a fallback in case freeappready was missed.
            (function waitForNativeBridge() {
                let attempts = 0;
                const bridgeTimer = setInterval(async function () {
                    attempts++;
                    if (window.FreeApp && window.FreeApp.push &&
                        typeof window.FreeApp.push.getId === 'function') {
                        clearInterval(bridgeTimer);
                        await collectAndSyncPushToken();
                        return;
                    }
                    if (attempts >= 15) clearInterval(bridgeTimer);
                }, 2000);
            })();

            // Submit the Laravel POST logout form only after attempting to
            // deactivate this device token. Logout must continue even if the
            // token endpoint is temporarily unavailable.
            document.addEventListener('submit', function (event) {
                const form = event.target;
                if (!form || form.id !== 'telecomLogoutForm') return;

                if (form.dataset.fcmLogoutPending === '1') return;

                // If the native FCM manager is unavailable, allow the normal
                // CSRF-protected POST form submission to proceed.
                if (!window.TelecomUserFCM ||
                    typeof window.TelecomUserFCM.unregister !== 'function') {
                    return;
                }

                event.preventDefault();
                form.dataset.fcmLogoutPending = '1';

                const submitButton = form.querySelector('button[type="submit"]');
                if (submitButton) {
                    submitButton.disabled = true;
                    submitButton.setAttribute('aria-busy', 'true');
                }

                Promise.resolve(window.TelecomUserFCM.unregister())
                    .catch(function (error) {
                        console.warn('FCM cleanup before logout failed:', error);
                    })
                    .finally(function () {
                        // Native submit bypasses this submit listener and sends
                        // the original POST request with its Laravel CSRF field.
                        HTMLFormElement.prototype.submit.call(form);
                    });
            });
        })();
    </script>
</body>
</html>
