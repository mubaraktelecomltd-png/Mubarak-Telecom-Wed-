@php
    $user = auth()->user();

    // Helper: Safe hex color validator (prevents broken CSS / injection from DB values)
    $safeHexColor = function (?string $raw, string $fallback): string {
        $val = trim((string) ($raw ?? ''));
        if (preg_match('/^#([0-9a-fA-F]{3}|[0-9a-fA-F]{6}|[0-9a-fA-F]{8})$/', $val)) {
            return $val;
        }
        return $fallback;
    };

    // Helper: Convert hex color to soft rgba glow
    $hexToGlow = function (string $hex, float $alpha = 0.28): string {
        $clean = ltrim($hex, '#');
        if (strlen($clean) === 3) {
            $clean = $clean[0].$clean[0].$clean[1].$clean[1].$clean[2].$clean[2];
        }
        if (strlen($clean) < 6 || !ctype_xdigit(substr($clean, 0, 6))) {
            return 'rgba(29, 78, 216, ' . $alpha . ')';
        }
        $r = hexdec(substr($clean, 0, 2));
        $g = hexdec(substr($clean, 2, 2));
        $b = hexdec(substr($clean, 4, 2));
        return sprintf('rgba(%d, %d, %d, %.2f)', $r, $g, $b, $alpha);
    };

    // Helper: Normalize Font Awesome class (allows "fa-solid fa-wallet", "fa-wallet", etc.)
    $normalizeFaClass = function (?string $raw, string $fallback = 'fa-solid fa-cube'): string {
        $val = preg_replace('/[^a-zA-Z0-9\-\s]/', '', trim((string) ($raw ?? '')));
        if ($val === '') {
            return $fallback;
        }
        if (preg_match('/\b(fa-solid|fa-regular|fa-brands|fas|far|fab)\b/', $val)) {
            return $val;
        }
        if (str_starts_with($val, 'fa-')) {
            return 'fa-solid ' . $val;
        }
        return 'fa-solid fa-' . $val;
    };

    // Helper: Normalize image path from DB (storage/..., public/..., uploads/..., or full URL)
    $normalizeStorageUrl = function (?string $raw): ?string {
        $val = trim((string) ($raw ?? ''));
        if ($val === '' || preg_match('/^\s*(javascript|vbscript|file):/i', $val)) {
            return null;
        }
        if (\Illuminate\Support\Str::startsWith($val, ['https://', 'http://', 'data:image/'])) {
            return $val;
        }
        if (\Illuminate\Support\Str::startsWith($val, '//')) {
            return null;
        }
        $clean = ltrim(str_replace('\\', '/', $val), '/');
        if (str_contains($clean, '..')) {
            return null;
        }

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

    // Helper: Safe external/internal URL normalizer for site_settings
    $normalizeSiteSocialUrl = function (?string $raw, string $type = 'url'): ?string {
        if (function_exists('demo5NormalizeSocialUrl')) {
            return demo5NormalizeSocialUrl($raw, $type);
        }
        $val = trim((string) ($raw ?? ''));
        if ($val === '' || preg_match('/^\s*(javascript|data|vbscript|file):/i', $val) || str_starts_with($val, '//')) {
            return null;
        }
        if ($type === 'url' && str_starts_with($val, '/')) {
            return url($val);
        }
        if ($type === 'whatsapp') {
            $candidate = preg_match('#^https?://#i', $val) ? $val : 'https://' . ltrim($val, '/');
            if (preg_match('#^https?://(www\.)?wa\.me/\+?([0-9][0-9\-\s]{8,18})(\?.*)?$#i', $candidate, $m)) {
                $digits = preg_replace('/\D+/', '', $m[2]);
                if (strlen($digits) === 11 && str_starts_with($digits, '01')) {
                    $digits = '88' . $digits;
                }
                if (strlen($digits) >= 10 && strlen($digits) <= 15) {
                    return 'https://wa.me/' . $digits . ($m[3] ?? '');
                }
            }
            if (preg_match('#^https?://#i', $val)) {
                return filter_var($val, FILTER_VALIDATE_URL) ? $val : null;
            }
            if (preg_match('#^(wa\.me|api\.whatsapp\.com|chat\.whatsapp\.com|whatsapp\.com)/#i', $val)) {
                return filter_var($candidate, FILTER_VALIDATE_URL) ? $candidate : null;
            }
            $digits = preg_replace('/\D+/', '', $val);
            if ($digits !== '') {
                if (strlen($digits) === 11 && str_starts_with($digits, '01')) {
                    $digits = '88' . $digits;
                }
                if (strlen($digits) >= 10 && strlen($digits) <= 15) {
                    return 'https://wa.me/' . $digits;
                }
            }
            return null;
        }
        if ($type === 'telegram') {
            if (preg_match('#^https?://#i', $val)) {
                return filter_var($val, FILTER_VALIDATE_URL) ? $val : null;
            }
            if (preg_match('#^(t\.me|telegram\.me)/#i', $val)) {
                $candidate = 'https://' . ltrim($val, '/');
                return filter_var($candidate, FILTER_VALIDATE_URL) ? $candidate : null;
            }
            $handle = ltrim($val, '@');
            return preg_match('/^[A-Za-z0-9_]{3,64}$/', $handle) ? 'https://t.me/' . $handle : null;
        }
        if ($type === 'youtube') {
            if (preg_match('#^https?://#i', $val)) {
                return filter_var($val, FILTER_VALIDATE_URL) ? $val : null;
            }
            if (preg_match('#^(www\.)?(youtube\.com|youtu\.be)/#i', $val)) {
                $candidate = 'https://' . ltrim($val, '/');
                return filter_var($candidate, FILTER_VALIDATE_URL) ? $candidate : null;
            }
            return preg_match('/^@[A-Za-z0-9_.\-]{2,64}$/', $val) ? 'https://www.youtube.com/' . $val : null;
        }
        if (preg_match('#^https?://#i', $val)) {
            return filter_var($val, FILTER_VALIDATE_URL) ? $val : null;
        }
        if (str_contains($val, '.') && !str_contains($val, ' ')) {
            $candidate = 'https://' . ltrim($val, '/');
            return filter_var($candidate, FILTER_VALIDATE_URL) ? $candidate : null;
        }
        return null;
    };

    $resolveFolderViewOrRoute = function (string $routeName, string $folderName, string $fallbackPath) {
        if (\Illuminate\Support\Facades\Route::has($routeName)) {
            return route($routeName);
        }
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
        return url($fallbackPath);
    };

    // Load live site_settings directly (zero stale cache)
    $siteSettings = \Illuminate\Support\Facades\Schema::hasTable('site_settings')
        ? \Illuminate\Support\Facades\DB::table('site_settings')->pluck('setting_value', 'setting_key')
        : collect();

    $resolveSiteSettingLink = function (array $keys, string $type = 'url', ?string $slot = null) use (&$siteSettings, $normalizeSiteSocialUrl, &$liveSiteLinks): ?string {
        if ($slot !== null && isset($liveSiteLinks) && is_array($liveSiteLinks) && !empty($liveSiteLinks[$slot])) {
            return (string) $liveSiteLinks[$slot];
        }
        foreach ($keys as $k) {
            if (isset($siteSettings[$k]) && trim((string) $siteSettings[$k]) !== '') {
                $normalized = $normalizeSiteSocialUrl((string) $siteSettings[$k], $type);
                if ($normalized !== null) {
                    return $normalized;
                }
            }
        }
        return null;
    };

    $siteName = trim((string) (
        $siteSettings['site_name']
        ?? $siteSettings['company_name']
        ?? $siteSettings['app_name']
        ?? 'Mubarak Telecom'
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

    // Prefer authenticated user.avatar.file route (works even when cPanel storage symlink is missing)
    $rawUserAvatar = trim((string) (
        $user->avatar
        ?? $user->profile_photo_path
        ?? $user->profile_photo
        ?? $user->photo
        ?? $user->image
        ?? ''
    ));
    $resolvedAuthAvatar = isset($authAvatarUrl) && is_string($authAvatarUrl) && trim($authAvatarUrl) !== ''
        ? trim($authAvatarUrl)
        : (isset($avatarUrl) && is_string($avatarUrl) && trim($avatarUrl) !== '' ? trim($avatarUrl) : null);
    $userAvatarUrl = $resolvedAuthAvatar ?: $normalizeStorageUrl($rawUserAvatar);

    // Always read latest balances directly from MySQL users table
    $hasBankBalanceCol = \Illuminate\Support\Facades\Schema::hasTable('users')
        && \Illuminate\Support\Facades\Schema::hasColumn('users', 'bank_balance');

    $freshBalanceRow = ($user && \Illuminate\Support\Facades\Schema::hasTable('users'))
        ? \Illuminate\Support\Facades\DB::table('users')
            ->where('id', $user->id)
            ->select($hasBankBalanceCol ? ['balance', 'drive_balance', 'bank_balance', 'reseller_level_id'] : ['balance', 'drive_balance', 'reseller_level_id'])
            ->first()
        : null;

    $mainBalance  = (float) ($freshBalanceRow->balance ?? $user->balance ?? 0);
    $driveBalance = (float) ($freshBalanceRow->drive_balance ?? $user->drive_balance ?? 0);
    $bankBalance  = $hasBankBalanceCol ? (float) ($freshBalanceRow->bank_balance ?? 0) : 0.0;

    $allLevels = \Illuminate\Support\Facades\Schema::hasTable('reseller_levels')
        ? \Illuminate\Support\Facades\DB::table('reseller_levels')
            ->orderBy('registration_fee', 'asc')
            ->orderBy('id', 'asc')
            ->get()
        : collect();

    $currentLevelId  = $freshBalanceRow->reseller_level_id ?? $user->reseller_level_id ?? ($allLevels->first()->id ?? null);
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

    // =====================================================================
    // Admin-Controlled Dashboard Icons Engine (dashboard_icons table)
    // Supports: title, icon_class, uploaded image, gradient colors, shape,
    // sort_order, active/hidden toggle, route/url, and brand-new extra icons
    // =====================================================================
    $appBaseHost = strtolower((string) parse_url(url('/'), PHP_URL_HOST));
    $isExternalTarget = function (?string $href) use ($appBaseHost): bool {
        if (!$href || !preg_match('#^https?://#i', $href)) {
            return false;
        }
        $targetHost = strtolower((string) parse_url($href, PHP_URL_HOST));
        return $targetHost !== '' && $targetHost !== $appBaseHost;
    };

    $knownKeysMap = [
        'add-balance'  => ['add balance', 'add money', 'add-balance', 'add-money', 'user.add-money', 'user.add-money.submit', 'অ্যাড ব্যালেন্স', 'ব্যালেন্স যোগ'],
        'send-money'   => ['send money', 'send-money', 'user.send-money', 'user.modules.send-money', 'সেন্ড মানি'],
        'add-user'     => ['add user', 'add-user', 'user.add-user', 'user.modules.add-user', 'অ্যাড ইউজার'],
        'my-users'     => ['my users', 'my-users', 'users', 'user.users', 'user.my-users', 'user.modules.my-users', 'আমার ইউজার'],
        'flexiload'    => ['flexiload', 'recharge', 'user.flexiload', 'user.flexiload.index', 'user.modules.flexiload', 'ফ্লেক্সিলোড', 'রিচার্জ'],
        'drive-pack'   => ['drive pack', 'drive-pack', 'drive', 'user.drive-pack', 'user.modules.drive-pack', 'ড্রাইভ প্যাক'],
        'history'      => ['history', 'user.history', 'user.modules.history', 'হিস্ট্রি'],
        'regular-pack' => ['regular pack', 'regular-pack', 'regular', 'user.regular-pack', 'user.modules.regular-pack', 'রেগুলার প্যাক'],
        'bkash'        => ['bkash', 'b-kash', 'user.bkash', 'user.bkash.index', 'user.modules.bkash', 'বিকাশ'],
        'nagad'        => ['nagad', 'user.nagad', 'user.nagad.index', 'user.modules.nagad', 'নগদ'],
        'rocket'       => ['rocket', 'user.rocket', 'user.rocket.index', 'user.modules.rocket', 'রকেট'],
        'pay-bill'     => ['pay bill', 'pay-bill', 'paybill', 'user.pay-bill', 'user.modules.pay-bill', 'পে বিল'],
        'whatsapp'     => ['whatsapp', 'contact_whatsapp', 'social_whatsapp', 'user.whatsapp', 'user.modules.whatsapp', 'হোয়াটসঅ্যাপ'],
        'telegram'     => ['telegram', 'contact_telegram', 'social_telegram', 'social_telegram_channel', 'user.telegram', 'user.modules.telegram', 'টেলিগ্রাম'],
        'youtube'      => ['youtube', 'social_youtube', 'user.youtube', 'user.modules.youtube', 'ইউটিউব'],
        'shopping'     => ['shopping', 'shop', 'social_shopping', 'user.shop', 'user.shopping', 'user.modules.shopping', 'শপিং'],
        'password'     => ['password', 'user.password', 'user.security.password', 'user.modules.password', 'পাসওয়ার্ড'],
        'pin'          => ['pin', 'user.pin', 'user.security.pin', 'user.modules.pin', 'পিন'],
        'device-lock'  => ['device lock', 'device-lock', 'device', 'user.device-lock', 'user.security.device', 'user.modules.device-lock', 'ডিভাইস লক'],
        'two-step'     => ['two-step', 'two step', '2fa', 'user.two-step', 'user.security.two-step', 'user.modules.two-step'],
        'support'      => ['support', 'user.support', 'user.modules.support', 'সাপোর্ট'],
        'profile'      => ['profile', 'user.profile', 'user.modules.profile', 'প্রোফাইল'],
        'notice'       => ['notice', 'notices', 'user.notice', 'user.modules.notice', 'নোটিশ'],
        'logout'       => ['logout', 'user.logout', 'লগআউট'],
    ];

    $matchAdminSlot = function (object $iconObj) use ($knownKeysMap): ?string {
        $candidates = array_filter([
            strtolower(trim((string) ($iconObj->slug ?? ''))),
            strtolower(trim((string) ($iconObj->key ?? ''))),
            strtolower(trim((string) ($iconObj->route_name ?? ''))),
            strtolower(trim((string) ($iconObj->title ?? ''))),
            strtolower(trim((string) ($iconObj->name ?? ''))),
        ]);
        foreach ($knownKeysMap as $slotKey => $aliases) {
            foreach ($candidates as $cand) {
                if ($cand !== '' && in_array($cand, $aliases, true)) {
                    return $slotKey;
                }
            }
        }
        return null;
    };

    $adminOverridesByKey = [];
    $adminDisabledSlots = [];
    $extraAdminIcons = collect();
    $allAdminServiceIcons = collect();

    if (\Illuminate\Support\Facades\Schema::hasTable('dashboard_icons')) {
        $hasCategoriesTable = \Illuminate\Support\Facades\Schema::hasTable('dashboard_icon_categories');
        $hasIsActiveCol = \Illuminate\Support\Facades\Schema::hasColumn('dashboard_icons', 'is_active');
        $hasShowOnDashCol = \Illuminate\Support\Facades\Schema::hasColumn('dashboard_icons', 'show_on_dashboard');
        $hasSortOrderCol = \Illuminate\Support\Facades\Schema::hasColumn('dashboard_icons', 'sort_order');

        $query = \Illuminate\Support\Facades\DB::table('dashboard_icons');
        if ($hasCategoriesTable) {
            $query->leftJoin('dashboard_icon_categories', 'dashboard_icon_categories.id', '=', 'dashboard_icons.category_id')
                  ->select('dashboard_icons.*', 'dashboard_icon_categories.name as category_name', 'dashboard_icon_categories.sort_order as cat_sort');
            $query->orderBy('cat_sort', 'asc');
        } else {
            $query->select('dashboard_icons.*', \Illuminate\Support\Facades\DB::raw("'' as category_name"), \Illuminate\Support\Facades\DB::raw("0 as cat_sort"));
        }

        if ($hasSortOrderCol) {
            $query->orderBy('dashboard_icons.sort_order', 'asc');
        }
        $query->orderBy('dashboard_icons.id', 'asc');

        $rawAdminIcons = $query->get()->map(function ($item) use ($normalizeStorageUrl, $safeHexColor, $hexToGlow, $normalizeFaClass, $isExternalTarget) {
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

            $rawImg = trim((string) ($item->image_path ?? $item->image ?? $item->icon_image ?? $item->icon_url ?? ''));
            $imgUrl = $normalizeStorageUrl($rawImg);

            $title = trim((string) ($item->title ?? $item->name ?? 'Service'));
            $from = $safeHexColor($item->gradient_start ?? $item->background_color ?? $item->bg_color ?? null, '#1d4ed8');
            $to = $safeHexColor($item->gradient_end ?? $item->icon_color ?? $item->secondary_color ?? null, '#38bdf8');
            $rawShape = strtolower(trim((string) ($item->icon_shape ?? $item->shape ?? '')));
            $shapeClass = in_array($rawShape, ['circle', 'round', 'rounded-full'], true)
                ? 'circle'
                : (in_array($rawShape, ['square', 'rounded', 'squircle', 'rounded-sq'], true) ? 'rounded-sq' : '');

            $item->title = $title;
            $item->resolved_href = $href;
            $item->resolved_image_url = $imgUrl;
            $item->normalized_icon_class = $normalizeFaClass($item->icon_class ?? null, 'fa-solid fa-cube');
            $item->is_image_icon = !empty($imgUrl) && ((($item->icon_type ?? '') === 'image') || empty($item->icon_class));
            $item->open_new_tab = (bool) ($item->open_in_new_tab ?? false)
                || (($item->target_type ?? 'internal') === 'external')
                || $isExternalTarget($href);
            $item->from_color = $from;
            $item->to_color = $to;
            $item->glow_color = $hexToGlow($from, 0.28);
            $item->shape_override = $shapeClass;
            $item->sort_num = (int) ($item->sort_order ?? 999);
            return $item;
        });

        foreach ($rawAdminIcons as $iconObj) {
            $isActive = !$hasIsActiveCol || ((int) ($iconObj->is_active ?? 1) === 1);
            $showOnDash = !$hasShowOnDashCol || ((int) ($iconObj->show_on_dashboard ?? 1) === 1);
            $matchedSlot = $matchAdminSlot($iconObj);

            if (!$isActive) {
                if ($matchedSlot !== null && $matchedSlot !== 'logout') {
                    $adminDisabledSlots[$matchedSlot] = true;
                }
                continue;
            }

            $allAdminServiceIcons->push([
                'title'      => $iconObj->title,
                'category'   => trim((string) ($iconObj->category_name ?? '')) !== '' ? trim((string) $iconObj->category_name) : 'All Services',
                'icon_class' => $iconObj->normalized_icon_class,
                'image_url'  => $iconObj->is_image_icon ? $iconObj->resolved_image_url : null,
                'href'       => $iconObj->resolved_href ?: '#',
                'external'   => (bool) $iconObj->open_new_tab,
                'from'       => $iconObj->from_color,
                'to'         => $iconObj->to_color,
                'glow'       => $iconObj->glow_color,
            ]);

            if (!$showOnDash) {
                if ($matchedSlot !== null && $matchedSlot !== 'logout') {
                    $adminDisabledSlots[$matchedSlot] = true;
                }
                continue;
            }

            if ($matchedSlot !== null) {
                $adminOverridesByKey[$matchedSlot] = $iconObj;
            } else {
                $extraAdminIcons->push($iconObj);
            }
        }
    }

    // Apply Admin Panel customization to any built-in tile.
    // $preserveHref = true ensures live site_settings links (WhatsApp/Telegram/YouTube/Shopping)
    // are never shadowed by stale dashboard_icons.target_url values while still letting Admin
    // customize icon image, Font Awesome class, colors, title, shape & visibility.
    $applyIconOverride = function (array $defaultTile, string $slotKey, bool $preserveHref = false) use ($adminOverridesByKey, $adminDisabledSlots, $hexToGlow): ?array {
        if (!empty($adminDisabledSlots[$slotKey])) {
            return null;
        }
        $defaultTile['sort'] = $defaultTile['sort'] ?? 999;
        $ov = $adminOverridesByKey[$slotKey] ?? null;
        if (!$ov) {
            return $defaultTile;
        }
        if (trim((string) ($ov->title ?? '')) !== '') {
            $defaultTile['label'] = $ov->title;
        }
        if (!empty($ov->icon_class)) {
            $defaultTile['icon'] = $ov->normalized_icon_class;
        }
        if (!empty($ov->gradient_start) || !empty($ov->background_color) || !empty($ov->bg_color)) {
            $defaultTile['from'] = $ov->from_color;
            $defaultTile['glow'] = $hexToGlow($ov->from_color, 0.28);
        }
        if (!empty($ov->gradient_end) || !empty($ov->icon_color) || !empty($ov->secondary_color)) {
            $defaultTile['to'] = $ov->to_color;
        }
        if (!$preserveHref && !empty($ov->resolved_href)) {
            $defaultTile['href'] = $ov->resolved_href;
        }
        if ($ov->is_image_icon && !empty($ov->resolved_image_url)) {
            $defaultTile['image_url'] = $ov->resolved_image_url;
        } elseif (!empty($ov->icon_class) && ($ov->icon_type ?? '') === 'fontawesome') {
            $defaultTile['image_url'] = null;
        }
        if (!empty($ov->shape_override)) {
            $defaultTile['shape'] = $ov->shape_override;
        }
        if (!$preserveHref && !empty($ov->open_new_tab)) {
            $defaultTile['external'] = true;
        }
        $defaultTile['sort'] = $ov->sort_num;
        return $defaultTile;
    };

    $filterAndSortTiles = function (array $tiles): array {
        $clean = array_values(array_filter($tiles, fn ($t) => is_array($t)));
        usort($clean, fn ($a, $b) => ((int) ($a['sort'] ?? 999)) <=> ((int) ($b['sort'] ?? 999)));
        return $clean;
    };

    $sendMoneyUrl = \Illuminate\Support\Facades\Route::has('user.send-money') ? route('user.send-money') : url('/user/send-money');
    $historyUrl   = \Illuminate\Support\Facades\Route::has('user.history') ? route('user.history') : url('/user/history');
    $profileUrl   = $resolveFolderViewOrRoute('user.profile', 'Profile', '/user/profile');
    $logoutUrl    = \Illuminate\Support\Facades\Route::has('user.logout') ? route('user.logout') : url('/user/logout');
    $loginRedirectUrl = \Illuminate\Support\Facades\Route::has('user.login')
        ? route('user.login')
        : (\Illuminate\Support\Facades\Route::has('login') ? route('login') : url('/user/login'));

    $pushTokenEndpoint = \Illuminate\Support\Facades\Route::has('user.fcm-token.store')
        ? route('user.fcm-token.store')
        : (\Illuminate\Support\Facades\Route::has('user.push-token.store')
            ? route('user.push-token.store')
            : url('/user/fcm-token'));

    $liveBalanceEndpoint = \Illuminate\Support\Facades\Route::has('user.live-balance')
        ? route('user.live-balance')
        : url('/user/live-balance');

    $quickTiles = $filterAndSortTiles([
        $applyIconOverride(['sort' => 10, 'action' => 'add_money', 'label' => 'Add Balance', 'icon' => 'fa-solid fa-sack-dollar', 'from' => '#047857', 'to' => '#10b981', 'glow' => 'rgba(16,185,129,0.28)', 'href' => null], 'add-balance'),
        $applyIconOverride(['sort' => 20, 'label' => 'Send Money', 'icon' => 'fa-solid fa-paper-plane', 'from' => '#3730a3', 'to' => '#6366f1', 'glow' => 'rgba(99,102,241,0.28)', 'href' => $sendMoneyUrl], 'send-money'),
        $applyIconOverride(['sort' => 30, 'label' => 'Add User', 'icon' => 'fa-solid fa-user-plus', 'from' => '#0284c7', 'to' => '#38bdf8', 'glow' => 'rgba(14,165,233,0.28)', 'href' => $resolveFolderViewOrRoute('user.add-user', 'Add-user', '/user/add-user')], 'add-user'),
        $applyIconOverride(['sort' => 40, 'label' => 'My Users', 'icon' => 'fa-solid fa-users', 'from' => '#6d28d9', 'to' => '#a78bfa', 'glow' => 'rgba(124,58,237,0.28)', 'href' => $resolveFolderViewOrRoute('user.users', 'My-users', '/user/users')], 'my-users'),
    ]);

    $recharge = $filterAndSortTiles([
        $applyIconOverride(['sort' => 10, 'slot' => 'flexiload',    'label' => 'Flexiload',    'icon' => 'fa-solid fa-mobile-screen-button', 'from' => '#0284c7', 'to' => '#38bdf8', 'glow' => 'rgba(14,165,233,0.28)', 'href' => $resolveFolderViewOrRoute('user.flexiload.index', 'Flexiload', '/user/flexiload')], 'flexiload'),
        $applyIconOverride(['sort' => 20, 'slot' => 'drive-pack',   'label' => 'Drive Pack',   'icon' => 'fa-solid fa-layer-group',          'from' => '#1d4ed8', 'to' => '#60a5fa', 'glow' => 'rgba(37,99,235,0.28)',  'href' => $resolveFolderViewOrRoute('user.drive-pack', 'Drive-pack', '/user/drive-pack')], 'drive-pack'),
        $applyIconOverride(['sort' => 30, 'slot' => 'history',      'label' => 'History',      'icon' => 'fa-solid fa-clock-rotate-left',    'from' => '#be123c', 'to' => '#fb7185', 'glow' => 'rgba(225,29,72,0.28)',  'href' => $historyUrl], 'history'),
        $applyIconOverride(['sort' => 40, 'slot' => 'regular-pack', 'label' => 'Regular Pack', 'icon' => 'fa-solid fa-sim-card',             'from' => '#b45309', 'to' => '#fbbf24', 'glow' => 'rgba(217,119,6,0.28)',  'href' => $resolveFolderViewOrRoute('user.regular-pack', 'Regular-pack', '/user/regular-pack')], 'regular-pack'),
        $applyIconOverride(['sort' => 50, 'slot' => 'bkash',        'label' => 'bKash',        'icon' => 'fa-solid fa-dove',                 'from' => '#9d174d', 'to' => '#f472b6', 'glow' => 'rgba(219,39,119,0.28)', 'href' => $resolveFolderViewOrRoute('user.bkash', 'Bkash', '/user/bkash')], 'bkash'),
        $applyIconOverride(['sort' => 60, 'slot' => 'nagad',        'label' => 'Nagad',        'icon' => 'fa-solid fa-bolt-lightning',       'from' => '#c2410c', 'to' => '#fb923c', 'glow' => 'rgba(234,88,12,0.28)',  'href' => $resolveFolderViewOrRoute('user.nagad', 'Nagad', '/user/nagad')], 'nagad'),
        $applyIconOverride(['sort' => 70, 'slot' => 'rocket',       'label' => 'Rocket',       'icon' => 'fa-solid fa-rocket',               'from' => '#6d28d9', 'to' => '#a78bfa', 'glow' => 'rgba(124,58,237,0.28)', 'href' => $resolveFolderViewOrRoute('user.rocket', 'Rocket', '/user/rocket')], 'rocket'),
        $applyIconOverride(['sort' => 80, 'slot' => 'pay-bill',     'label' => 'Pay Bill',     'icon' => 'fa-solid fa-file-invoice-dollar',  'from' => '#047857', 'to' => '#10b981', 'glow' => 'rgba(16,185,129,0.28)', 'href' => $resolveFolderViewOrRoute('user.pay-bill', 'Pay-bill', '/user/pay-bill')], 'pay-bill'),
    ]);

    // Real mubkbdto_demo4.site_settings keys (with smart WhatsApp 88 auto-fix!)
    $whatsappResolved = $resolveSiteSettingLink(['contact_whatsapp', 'social_whatsapp', 'whatsapp_url', 'whatsapp_link', 'whatsapp_channel', 'whatsapp_number', 'whatsapp'], 'whatsapp', 'whatsapp');
    $telegramResolved = $resolveSiteSettingLink(['social_telegram_channel', 'contact_telegram', 'social_telegram', 'telegram_url', 'telegram_link', 'telegram_channel', 'telegram_username', 'telegram'], 'telegram', 'telegram');
    $youtubeResolved  = $resolveSiteSettingLink(['social_youtube', 'contact_youtube', 'youtube_url', 'youtube_link', 'youtube_channel', 'youtube'], 'youtube', 'youtube');
    $shoppingResolved = $resolveSiteSettingLink(['social_shopping', 'contact_shopping', 'shopping_url', 'shop_url', 'shopping_link', 'shop_link', 'shopping_site', 'ecommerce_url', 'shop_website'], 'url', 'shopping');

    $whatsappHref = $whatsappResolved ?: (\Illuminate\Support\Facades\Route::has('user.whatsapp') ? route('user.whatsapp') : url('/user/whatsapp'));
    $telegramHref = $telegramResolved ?: (\Illuminate\Support\Facades\Route::has('user.telegram') ? route('user.telegram') : url('/user/telegram'));
    $youtubeHref  = $youtubeResolved  ?: (\Illuminate\Support\Facades\Route::has('user.youtube') ? route('user.youtube') : url('/user/youtube'));
    $shoppingHref = $shoppingResolved ?: (\Illuminate\Support\Facades\Route::has('user.shopping') ? route('user.shopping') : url('/user/shopping'));

    $linksAndServices = $filterAndSortTiles([
        $applyIconOverride(['sort' => 10, 'label' => 'WhatsApp', 'icon' => 'fa-brands fa-whatsapp',      'from' => '#15803d', 'to' => '#22c55e', 'glow' => 'rgba(34,197,94,0.28)',  'href' => $whatsappHref, 'external' => $isExternalTarget($whatsappHref), 'configured' => $whatsappResolved !== null], 'whatsapp', $whatsappResolved !== null),
        $applyIconOverride(['sort' => 20, 'label' => 'Telegram', 'icon' => 'fa-brands fa-telegram',      'from' => '#0284c7', 'to' => '#38bdf8', 'glow' => 'rgba(14,165,233,0.28)', 'href' => $telegramHref, 'external' => $isExternalTarget($telegramHref), 'configured' => $telegramResolved !== null], 'telegram', $telegramResolved !== null),
        $applyIconOverride(['sort' => 30, 'label' => 'YouTube',  'icon' => 'fa-brands fa-youtube',       'from' => '#b91c1c', 'to' => '#f87171', 'glow' => 'rgba(239,68,68,0.28)',  'href' => $youtubeHref,  'external' => $isExternalTarget($youtubeHref),  'configured' => $youtubeResolved !== null],  'youtube',  $youtubeResolved !== null),
        $applyIconOverride(['sort' => 40, 'label' => 'Shopping', 'icon' => 'fa-solid fa-basket-shopping','from' => '#1e293b', 'to' => '#475569', 'glow' => 'rgba(51,65,85,0.28)',  'href' => $shoppingHref, 'external' => $isExternalTarget($shoppingHref), 'configured' => $shoppingResolved !== null], 'shopping', $shoppingResolved !== null),
    ]);

    // Optional compact extra social bar (from mubkbdto_demo4.site_settings when enabled & filled)
    $socialBarEnabled = !isset($siteSettings['social_bar_enabled'])
        || in_array(strtolower(trim((string) $siteSettings['social_bar_enabled'])), ['1', 'true', 'yes', 'on'], true);

    $extraSocialBar = [];
    if ($socialBarEnabled) {
        $extraSocialDefs = [
            ['slot' => 'facebook',  'label' => 'Facebook',  'icon' => 'fa-brands fa-facebook-f', 'color' => '#1877f2', 'keys' => ['social_facebook', 'contact_facebook', 'facebook_url', 'facebook_link', 'facebook']],
            ['slot' => 'instagram', 'label' => 'Instagram', 'icon' => 'fa-brands fa-instagram',  'color' => '#e1306c', 'keys' => ['social_instagram', 'contact_instagram', 'instagram_url', 'instagram_link', 'instagram']],
            ['slot' => 'linkedin',  'label' => 'LinkedIn',  'icon' => 'fa-brands fa-linkedin-in','color' => '#0a66c2', 'keys' => ['social_linkedin', 'contact_linkedin', 'linkedin_url', 'linkedin_link', 'linkedin']],
            ['slot' => 'tiktok',    'label' => 'TikTok',    'icon' => 'fa-brands fa-tiktok',     'color' => '#0f172a', 'keys' => ['social_tiktok', 'contact_tiktok', 'tiktok_url', 'tiktok_link', 'tiktok']],
            ['slot' => 'twitter',   'label' => 'Twitter/X', 'icon' => 'fa-brands fa-x-twitter',  'color' => '#111827', 'keys' => ['social_twitter', 'contact_twitter', 'twitter_url', 'twitter_link', 'twitter', 'x_url']],
        ];
        foreach ($extraSocialDefs as $def) {
            $url = $resolveSiteSettingLink($def['keys'], 'url', $def['slot']);
            if ($url !== null) {
                $extraSocialBar[] = ['label' => $def['label'], 'icon' => $def['icon'], 'color' => $def['color'], 'href' => $url];
            }
        }
    }

    $securityAndSettings = $filterAndSortTiles([
        $applyIconOverride(['sort' => 10, 'label' => 'Password',    'icon' => 'fa-solid fa-lock',          'from' => '#be123c', 'to' => '#fb7185', 'glow' => 'rgba(225,29,72,0.26)',  'href' => $resolveFolderViewOrRoute('user.password', 'Security/Password', '/user/profile#password')], 'password'),
        $applyIconOverride(['sort' => 20, 'label' => 'PIN',         'icon' => 'fa-solid fa-key',           'from' => '#4338ca', 'to' => '#818cf8', 'glow' => 'rgba(99,102,241,0.26)', 'href' => $resolveFolderViewOrRoute('user.pin', 'Security/Pin', '/user/profile#pin')], 'pin'),
        $applyIconOverride(['sort' => 30, 'label' => 'Device Lock', 'icon' => 'fa-solid fa-fingerprint',   'from' => '#0f766e', 'to' => '#2dd4bf', 'glow' => 'rgba(20,184,166,0.26)', 'href' => $resolveFolderViewOrRoute('user.device-lock', 'Security/Device', '/user/device-lock')], 'device-lock'),
        $applyIconOverride(['sort' => 40, 'label' => 'Two-Step',    'icon' => 'fa-solid fa-shield-halved', 'from' => '#1d4ed8', 'to' => '#60a5fa', 'glow' => 'rgba(37,99,235,0.26)',  'href' => $resolveFolderViewOrRoute('user.two-step', 'Security/Two-step', '/user/two-step')], 'two-step'),
        $applyIconOverride(['sort' => 50, 'label' => 'Support',     'icon' => 'fa-solid fa-headset',       'from' => '#0369a1', 'to' => '#38bdf8', 'glow' => 'rgba(14,165,233,0.26)', 'href' => $resolveFolderViewOrRoute('user.support', 'Support', '/user/support')], 'support'),
        $applyIconOverride(['sort' => 60, 'label' => 'Profile',     'icon' => 'fa-solid fa-id-badge',      'from' => '#7e22ce', 'to' => '#c084fc', 'glow' => 'rgba(147,51,234,0.26)', 'href' => $profileUrl], 'profile'),
    ]);

    $noticeTile = $applyIconOverride(['label' => 'Notice', 'icon' => 'fa-solid fa-envelope-open-text', 'from' => '#b45309', 'to' => '#fbbf24', 'glow' => 'rgba(217,119,6,0.26)'], 'notice');
    $logoutTile = $applyIconOverride(['label' => 'Logout', 'icon' => 'fa-solid fa-power-off', 'from' => '#be123c', 'to' => '#f43f5e', 'glow' => 'rgba(225,29,72,0.3)', 'href' => $logoutUrl], 'logout')
        ?? ['label' => 'Logout', 'icon' => 'fa-solid fa-power-off', 'from' => '#be123c', 'to' => '#f43f5e', 'glow' => 'rgba(225,29,72,0.3)', 'href' => $logoutUrl];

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
                    'from'       => $t['from'] ?? '#1d4ed8',
                    'to'         => $t['to'] ?? '#38bdf8',
                    'glow'       => $t['glow'] ?? 'rgba(29,78,216,0.26)',
                ]);
            }
        }
    }

    // Active Banners (never renders empty blank box if URLs missing)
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

    // Dynamic Active Notifications / Notices merged from ALL Admin tables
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
                $q->whereNull('user_id')->orWhere('user_id', $user?->id);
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

    $safeMetaAvatar = ($userAvatarUrl && \Illuminate\Support\Str::startsWith($userAvatarUrl, 'https://')) ? $userAvatarUrl : '';
@endphp
<!DOCTYPE html>
<html lang="bn">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no, viewport-fit=cover">
    <meta http-equiv="Cache-Control" content="private, no-store, no-cache, must-revalidate">
    <meta http-equiv="Pragma" content="no-cache">
    <meta http-equiv="Expires" content="0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="robots" content="noindex, nofollow">
    <meta name="theme-color" content="#071949">
    <meta name="user-name" content="{{ $displayAccountName }}">
    @if($safeMetaAvatar !== '')
        <meta name="user-avatar" content="{{ $safeMetaAvatar }}">
    @endif
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
    <title>Dashboard · {{ $siteName }}</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Hind+Siliguri:wght@400;500;600;700;800&family=Poppins:wght@500;600;700;800&display=swap">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">
    <style>
        :root {
            --navy: #071949;
            --navy-2: #0b2466;
            --blue: #1d4ed8;
            --blue-2: #2563eb;
            --sky: #0ea5e9;
            --emerald: #059669;
            --emerald-2: #10b981;
            --rose: #e11d48;
            --amber: #d97706;
            --text: #0f172a;
            --text-2: #334155;
            --muted: #64748b;
            --line: #e2e8f0;
            --surface: #ffffff;
            --page: #eef3fb;
            --r-xl: 22px;
            --r-lg: 18px;
            --r-md: 12px;
            --shadow-card: 0 6px 22px rgba(7, 25, 73, 0.06);
            --shadow-tile: 0 8px 18px -6px var(--glow, rgba(29, 78, 216, 0.30));
        }
        *, *::before, *::after { box-sizing: border-box; margin: 0; padding: 0; -webkit-tap-highlight-color: transparent; }
        html { scroll-behavior: smooth; -webkit-text-size-adjust: 100%; }
        body {
            font-family: 'Hind Siliguri', 'Poppins', system-ui, -apple-system, sans-serif;
            background:
                radial-gradient(circle at top right, rgba(37, 99, 235, 0.10), transparent 34%),
                radial-gradient(circle at top left, rgba(16, 185, 129, 0.07), transparent 28%),
                var(--page);
            color: var(--text);
            min-height: 100vh;
            line-height: 1.5;
            padding-top: calc(68px + env(safe-area-inset-top));
            padding-bottom: calc(96px + env(safe-area-inset-bottom));
            -webkit-font-smoothing: antialiased;
        }
        body.pin-locked .dashboard-shell { filter: blur(10px); pointer-events: none; user-select: none; }
        a { color: inherit; text-decoration: none; }
        button, input, select { font: inherit; color: inherit; }
        [hidden] { display: none !important; }

        /* ---------- PIN Gate ---------- */
        .pin-gate-overlay {
            position: fixed; inset: 0; z-index: 250000;
            background: rgba(7, 25, 73, 0.88);
            backdrop-filter: blur(10px); -webkit-backdrop-filter: blur(10px);
            display: flex; align-items: center; justify-content: center; padding: 18px;
        }
        .pin-gate-card {
            width: 100%; max-width: 400px; background: var(--surface);
            border-radius: 26px; padding: 28px 24px;
            box-shadow: 0 28px 65px rgba(0, 0, 0, 0.42); text-align: center;
        }
        .pin-gate-icon {
            width: 68px; height: 68px; margin: 0 auto 14px; border-radius: 20px;
            background: linear-gradient(145deg, var(--navy), var(--blue-2)); color: #fff;
            display: flex; align-items: center; justify-content: center; font-size: 30px;
            box-shadow: 0 12px 24px -8px rgba(29, 78, 216, 0.45);
        }
        .pin-gate-title { font-size: 19px; font-weight: 800; color: var(--navy); margin-bottom: 6px; }
        .pin-gate-sub { font-size: 13.5px; color: var(--muted); margin-bottom: 16px; }
        .pin-gate-err {
            background: #fef2f2; border: 1px solid #fecaca; color: #991b1b;
            padding: 10px 12px; border-radius: 10px; font-size: 13px; font-weight: 700;
            margin-bottom: 12px; display: none;
        }
        .pin-gate-err.show { display: block; }

        /* ---------- Modern Frosted Top Header ---------- */
        .app-header {
            position: fixed; top: 0; left: 0; right: 0; z-index: 1050;
            background: rgba(255, 255, 255, 0.94);
            backdrop-filter: blur(14px); -webkit-backdrop-filter: blur(14px);
            border-bottom: 1px solid rgba(226, 232, 240, 0.9);
            padding: calc(10px + env(safe-area-inset-top)) clamp(12px, 3vw, 24px) 10px;
            display: flex; align-items: center; justify-content: space-between; gap: 10px;
            box-shadow: 0 4px 18px rgba(7, 25, 73, 0.05);
        }
        .header-left { display: flex; align-items: center; gap: 10px; flex-shrink: 0; }
        .avatar-ring {
            width: 42px; height: 42px; border-radius: 50%;
            border: 2px solid var(--navy); background: #eff6ff;
            color: var(--navy); display: inline-flex; align-items: center; justify-content: center;
            overflow: hidden; flex-shrink: 0; font-size: 17px;
            box-shadow: 0 3px 10px rgba(7, 25, 73, 0.12);
        }
        .avatar-ring img { width: 100%; height: 100%; object-fit: cover; display: block; }
        .header-brand-center { flex: 1 1 auto; min-width: 0; text-align: center; }
        .header-brand {
            font-family: 'Poppins', 'Hind Siliguri', sans-serif;
            font-size: clamp(15px, 4.2vw, 19px);
            font-weight: 800;
            background: linear-gradient(135deg, var(--navy), var(--blue-2));
            -webkit-background-clip: text; background-clip: text; color: transparent;
            letter-spacing: 0.35px; text-transform: uppercase;
            white-space: nowrap; overflow: hidden; text-overflow: ellipsis;
            line-height: 1.2;
        }
        .header-right { display: flex; align-items: center; gap: 8px; flex-shrink: 0; }
        .pro-icon-btn {
            position: relative; width: 40px; height: 40px; border-radius: 50%;
            border: 1px solid #dbe4f2; background: #f8fafc;
            color: var(--navy-2); display: inline-flex; align-items: center; justify-content: center;
            cursor: pointer; font-size: 17px; transition: transform .14s ease, background .15s ease;
        }
        .pro-icon-btn:active { transform: scale(0.92); background: #e2e8f0; }
        .pro-notif-badge {
            position: absolute; top: -2px; right: -2px;
            min-width: 19px; height: 19px; padding: 0 5px; border-radius: 999px;
            background: var(--rose); color: #fff; font-size: 10px; font-weight: 800;
            display: inline-flex; align-items: center; justify-content: center;
            border: 2px solid #fff;
        }
        .pro-level-btn {
            width: 40px; height: 40px; border-radius: 50%;
            border: 2px solid var(--navy); background: linear-gradient(145deg, var(--navy), var(--navy-2));
            color: #fbbf24; display: inline-flex; align-items: center; justify-content: center;
            cursor: pointer; font-size: 15px; flex-shrink: 0; overflow: hidden;
            box-shadow: 0 4px 12px rgba(7, 25, 73, 0.22);
            transition: transform .14s ease;
        }
        .pro-level-btn:active { transform: scale(0.92); }

        /* ---------- Container & Modern Cards ---------- */
        .container { max-width: 520px; margin: 0 auto; padding: 14px 12px 0; }
        @media (min-width: 760px) { .container { max-width: 820px; padding: 20px 20px 0; } }
        .card {
            background: var(--surface);
            border: 1px solid rgba(226, 232, 240, 0.92);
            border-radius: var(--r-xl);
            box-shadow: var(--shadow-card);
            padding: 16px 14px 18px;
            margin-bottom: 14px;
        }
        .hero-card {
            position: relative; overflow: hidden;
            background: linear-gradient(180deg, #ffffff 0%, #f8fbff 100%);
        }
        .hero-card::before {
            content: ''; position: absolute; top: 0; left: 0; right: 0; height: 4px;
            background: linear-gradient(90deg, var(--navy), var(--blue-2), var(--emerald-2));
        }

        /* ---------- Account & Balance Row ---------- */
        .acc-row {
            display: flex; align-items: center; justify-content: space-between; gap: 8px;
            padding: 4px 2px 15px; margin-bottom: 14px;
            border-bottom: 1px dashed #dbe4f2;
        }
        .acc-col { min-width: 0; flex: 1 1 0; }
        .acc-col.end { text-align: right; }
        .acc-label {
            font-size: 11px; font-weight: 700; color: var(--muted);
            text-transform: uppercase; letter-spacing: 0.35px; line-height: 1.2;
        }
        .acc-value {
            font-size: 13.5px; font-weight: 800; color: var(--navy);
            margin-top: 2px; white-space: nowrap; overflow: hidden; text-overflow: ellipsis;
        }
        .level-chip {
            display: inline-flex; align-items: center; gap: 4px;
            margin-top: 3px; padding: 3px 9px; border-radius: 999px;
            border: 1px solid #bfdbfe; background: #eff6ff; color: var(--blue);
            font-size: 10.5px; font-weight: 800; letter-spacing: 0.25px;
            cursor: pointer; max-width: 100%; white-space: nowrap; overflow: hidden; text-overflow: ellipsis;
        }
        .balance-btn {
            display: inline-flex; align-items: center; gap: 7px; cursor: pointer; flex-shrink: 0;
            background: linear-gradient(135deg, var(--navy), var(--blue-2)); color: #ffffff;
            border: none; border-radius: 999px;
            padding: 6px 15px 6px 6px; font-size: 13px; font-weight: 700;
            min-height: 40px;
            box-shadow: 0 8px 18px -6px rgba(29, 78, 216, 0.50);
            transition: transform .15s ease, box-shadow .15s ease;
        }
        .balance-btn:active { transform: scale(0.95); }
        .taka {
            width: 28px; height: 28px; border-radius: 50%;
            background: rgba(255, 255, 255, 0.2); border: 1px solid rgba(255, 255, 255, 0.35);
            color: #ffffff; display: inline-flex; align-items: center; justify-content: center;
            font-size: 14px; font-weight: 800;
        }

        /* ---------- 4-Column Admin-Customizable Icon Grid ---------- */
        .grid-4 {
            display: grid;
            grid-template-columns: repeat(4, minmax(0, 1fr));
            gap: 14px 6px;
        }
        .tile {
            width: 100%; display: flex; flex-direction: column; align-items: center; gap: 7px;
            text-align: center; min-width: 0; padding: 6px 2px;
            background: transparent; border: none; cursor: pointer;
            border-radius: 16px; color: var(--text-2);
            transition: transform .14s ease, background-color .15s ease;
        }
        .tile:hover { background: #f8fafc; }
        .tile:active { transform: scale(0.93); background: #eff6ff; }
        .tile-icon {
            position: relative;
            width: clamp(50px, 13vw, 60px);
            height: clamp(50px, 13vw, 60px);
            border-radius: 50%;
            display: flex; align-items: center; justify-content: center;
            font-size: clamp(21px, 5.2vw, 25px); color: #ffffff;
            background: linear-gradient(145deg, var(--from), var(--to));
            box-shadow: var(--shadow-tile);
            overflow: hidden;
            isolation: isolate;
        }
        .tile-icon::after {
            content: ''; position: absolute; inset: 0; border-radius: inherit;
            background: linear-gradient(160deg, rgba(255, 255, 255, 0.28) 0%, rgba(255, 255, 255, 0) 52%);
            pointer-events: none; z-index: 1;
        }
        .tile-icon i { position: relative; z-index: 2; }
        .tile-icon.rounded-sq { border-radius: 17px; }
        .tile-custom-img { width: 100%; height: 100%; object-fit: cover; display: block; position: relative; z-index: 2; }
        .tile-label {
            font-size: 11.5px; font-weight: 700; color: #334155;
            line-height: 1.25; overflow-wrap: anywhere;
        }
        .tile-label.danger { color: #be123c; }
        .tile-unconfigured { opacity: 0.72; }
        .tile-dot-live {
            position: absolute; bottom: 3px; right: 3px; z-index: 4;
            width: 9px; height: 9px; border-radius: 50%;
            background: #22c55e; border: 1.5px solid #fff;
        }
        .badge-count {
            position: absolute; top: -2px; right: -2px; z-index: 5;
            min-width: 20px; height: 20px; padding: 0 5px;
            border-radius: 999px; background: var(--rose); color: #fff;
            border: 2px solid #fff; font-size: 10px; font-weight: 800;
            display: inline-flex; align-items: center; justify-content: center;
        }

        /* ---------- Extra Social Strip (only shown when Admin enables & fills) ---------- */
        .social-mini-bar {
            display: flex; flex-wrap: wrap; align-items: center; justify-content: center; gap: 8px;
            margin-top: 14px; padding-top: 12px; border-top: 1px dashed #e2e8f0;
        }
        .social-mini-pill {
            display: inline-flex; align-items: center; gap: 6px;
            min-height: 36px; padding: 6px 12px; border-radius: 999px;
            background: #f8fafc; border: 1px solid #e2e8f0;
            font-size: 12px; font-weight: 700; color: var(--text-2);
            transition: transform .14s ease, border-color .14s ease;
        }
        .social-mini-pill:active { transform: scale(0.95); }
        .social-mini-pill i { font-size: 14px; }

        /* ---------- Section Head ---------- */
        .sec-head {
            display: flex; align-items: center; justify-content: space-between;
            gap: 10px; margin-bottom: 14px; padding: 0 2px;
        }
        .sec-title-wrap { display: inline-flex; align-items: center; gap: 8px; min-width: 0; }
        .sec-accent {
            width: 4px; height: 18px; border-radius: 999px;
            background: linear-gradient(180deg, var(--blue-2), var(--emerald-2));
            flex-shrink: 0;
        }
        .sec-head h2 { font-size: 15.5px; font-weight: 800; color: var(--navy); line-height: 1.3; }
        .sec-link-pill {
            font-size: 12px; font-weight: 700; color: var(--blue);
            background: #eff6ff; border: 1px solid #dbeafe;
            padding: 5px 11px; border-radius: 999px;
            display: inline-flex; align-items: center; gap: 4px;
            flex-shrink: 0;
        }

        /* ---------- Banner Slider (Auto-hides if empty or broken) ---------- */
        .promo-wrap { margin-bottom: 14px; }
        .promo {
            position: relative; border-radius: 18px; overflow: hidden;
            background: #e2e8f0; border: 1px solid #e2e8f0;
            box-shadow: 0 6px 20px rgba(7, 25, 73, 0.08);
            aspect-ratio: 16 / 6.6;
            min-height: 132px; max-height: 220px;
        }
        .promo-slide {
            position: absolute; inset: 0; width: 100%; height: 100%;
            opacity: 0; visibility: hidden; transform: translateX(20px);
            transition: opacity .45s ease, transform .5s ease, visibility .45s ease;
        }
        .promo-slide.active { opacity: 1; visibility: visible; transform: translateX(0); z-index: 2; }
        .promo-slide a, .promo-slide > div { display: block; width: 100%; height: 100%; }
        .promo-slide img { width: 100%; height: 100%; object-fit: cover; display: block; }
        .promo-dots { display: flex; align-items: center; justify-content: center; gap: 7px; margin-top: 9px; }
        .promo-dot { width: 8px; height: 8px; border-radius: 999px; border: none; padding: 0; cursor: pointer; background: #cbd5e1; transition: all .2s ease; }
        .promo-dot.active { width: 22px; background: var(--blue-2); }

        /* ---------- Flash Messages ---------- */
        .flash { display: flex; gap: 10px; align-items: flex-start; padding: 11px 14px; border-radius: 14px; font-size: 13.5px; font-weight: 700; margin-bottom: 12px; }
        .flash-ok { background: #ecfdf5; border: 1px solid #a7f3d0; color: #065f46; }
        .flash-err { background: #fef2f2; border: 1px solid #fecaca; color: #991b1b; }
        .flash-info { background: #eff6ff; border: 1px solid #bfdbfe; color: #1e40af; }

        /* ---------- Modals ---------- */
        .modal-backdrop {
            display: none; position: fixed; inset: 0; z-index: 200000;
            background: rgba(7, 25, 73, 0.62);
            backdrop-filter: blur(4px); -webkit-backdrop-filter: blur(4px);
            align-items: center; justify-content: center; padding: 18px;
        }
        .modal-backdrop.open { display: flex; }
        .modal-card {
            width: 100%; max-width: 420px; max-height: 90dvh; overflow-y: auto;
            background: #ffffff; border-radius: 22px; padding: 22px 20px;
            box-shadow: 0 24px 60px rgba(0, 0, 0, 0.3); position: relative;
        }
        .modal-close {
            position: absolute; top: 14px; right: 14px; width: 38px; height: 38px;
            border-radius: 50%; background: #f1f5f9; border: 1px solid #e2e8f0;
            color: #475569; font-size: 22px; line-height: 1; cursor: pointer;
            display: inline-flex; align-items: center; justify-content: center;
        }
        .modal-title { font-size: 17px; font-weight: 800; color: var(--navy); margin-bottom: 14px; padding-right: 40px; display: flex; align-items: center; gap: 8px; }
        .modal-note { font-size: 13px; color: var(--muted); margin-bottom: 14px; }
        .level-list { display: flex; flex-direction: column; gap: 8px; margin-bottom: 14px; }
        .level-item { display: flex; align-items: center; justify-content: space-between; gap: 10px; padding: 11px 13px; border-radius: 14px; border: 1.5px solid var(--line); background: #f8fafc; font-size: 13px; font-weight: 700; }
        .level-item.active-lvl { border-color: #10b981; background: #ecfdf5; color: #065f46; }
        .lvl-pill-active { background: #059669; color: #fff; font-size: 11px; font-weight: 700; padding: 4px 10px; border-radius: 999px; }
        .lvl-fee-tag { font-size: 12px; font-weight: 700; color: var(--blue); }
        .result-box { display: none; margin-bottom: 14px; padding: 13px; text-align: center; background: #ecfdf5; border: 1px solid #a7f3d0; border-radius: 12px; color: #065f46; font-size: 15px; font-weight: 800; }
        .result-box.show { display: block; }
        .btn-primary { width: 100%; height: 48px; border: none; border-radius: 12px; cursor: pointer; background: linear-gradient(135deg, var(--navy), var(--blue-2)); color: #fff; font-size: 15px; font-weight: 700; }
        .btn-primary.emerald { background: linear-gradient(135deg, var(--emerald-2), var(--emerald)); }
        .btn-primary:disabled { opacity: .7; cursor: progress; }
        .m-field { margin-bottom: 12px; }
        .m-field label { display: block; font-size: 13px; font-weight: 700; color: var(--text-2); margin-bottom: 5px; }
        .m-input { width: 100%; height: 46px; padding: 0 12px; border: 1.5px solid #cbd5e1; border-radius: 12px; background: #fff; color: var(--text); font-size: 14px; outline: none; }
        .m-input:focus { border-color: var(--blue-2); box-shadow: 0 0 0 3px rgba(37, 99, 235, 0.14); }
        .personal-box { display: none; margin-bottom: 12px; padding: 12px; background: #f8fafc; border: 1px solid #cbd5e1; border-radius: 12px; }
        .personal-bar { display: flex; justify-content: space-between; align-items: center; gap: 8px; padding: 8px 10px; margin-bottom: 10px; border-radius: 8px; background: #fffbeb; color: #92400e; font-size: 12.5px; font-weight: 700; }
        .btn-copy { flex-shrink: 0; border: none; border-radius: 8px; padding: 7px 12px; cursor: pointer; background: var(--navy); color: #fff; font-size: 12px; font-weight: 700; }

        /* ---------- Select Balance Type Modal ---------- */
        #balanceModal .modal-card {
            max-width: 390px;
            padding: 24px 20px 22px;
            border: 2px solid #bfdbfe;
            border-radius: 22px;
        }
        #balanceModal .modal-title { color: var(--navy); font-size: 17px; font-weight: 800; margin-bottom: 18px; }
        #balanceModal .radio-row {
            display: grid; grid-template-columns: repeat(3, 1fr);
            gap: 8px; margin-bottom: 18px;
        }
        #balanceModal .radio-opt {
            display: flex; align-items: center; justify-content: center; gap: 6px;
            min-height: 46px; padding: 6px 8px; border-radius: 12px;
            border: 1.5px solid #dbe4f2; background: #f8fafc;
            font-size: 14px; font-weight: 700; color: var(--navy);
            cursor: pointer; transition: all .15s ease;
        }
        #balanceModal .radio-opt:has(input:checked) {
            border-color: var(--blue-2); background: #eff6ff; color: var(--blue);
        }
        #balanceModal .radio-opt input[type="radio"] {
            width: 18px; height: 18px; accent-color: var(--blue-2); cursor: pointer; margin: 0;
        }
        #balanceModal .btn-primary {
            letter-spacing: 0.6px; text-transform: uppercase; font-weight: 800;
        }

        /* ---------- Services Hub & Notifications Drawers ---------- */
        .services-hub-backdrop, .notif-sheet-backdrop {
            display: none; position: fixed; inset: 0; height: 100dvh; z-index: 210000;
            background: rgba(7, 25, 73, 0.66); backdrop-filter: blur(5px); -webkit-backdrop-filter: blur(5px);
            align-items: flex-end; justify-content: center;
        }
        @media (min-width: 640px) { .services-hub-backdrop, .notif-sheet-backdrop { align-items: center; padding: 20px; } }
        .services-hub-backdrop.open, .notif-sheet-backdrop.open { display: flex; }
        .services-hub-card, .notif-sheet-card {
            width: 100%; max-width: 540px; max-height: 82dvh; overflow-y: auto;
            background: #ffffff; border-radius: 24px 24px 0 0; padding: 14px 18px 24px;
            box-shadow: 0 -10px 40px rgba(0, 0, 0, 0.25);
        }
        @media (min-width: 640px) { .services-hub-card, .notif-sheet-card { border-radius: 24px; } }
        .sheet-handle { width: 42px; height: 4px; border-radius: 999px; background: #cbd5e1; margin: 0 auto 12px; }
        @media (min-width: 640px) { .sheet-handle { display: none; } }
        .hub-top-bar, .notif-header { display: flex; align-items: center; justify-content: space-between; gap: 10px; margin-bottom: 12px; padding-bottom: 10px; border-bottom: 1px solid #e2e8f0; }
        .hub-title-wrap, .notif-header-left { display: flex; align-items: center; gap: 10px; }
        .hub-badge-icon, .notif-header-icon { width: 40px; height: 40px; border-radius: 12px; background: linear-gradient(135deg, var(--navy), var(--blue-2)); color: #fff; display: flex; align-items: center; justify-content: center; font-size: 17px; }
        .hub-title, .notif-header-title { font-size: 16px; font-weight: 800; color: var(--navy); }
        .hub-sub, .notif-header-sub { font-size: 12px; color: var(--muted); font-weight: 600; }
        .hub-search-box { position: relative; margin-bottom: 14px; }
        .hub-search-box i { position: absolute; left: 13px; top: 50%; transform: translateY(-50%); color: var(--muted); font-size: 14px; }
        .hub-search-input { width: 100%; height: 44px; padding: 0 12px 0 38px; border: 1.5px solid #cbd5e1; border-radius: 12px; background: #f8fafc; font-size: 13.5px; outline: none; }
        .hub-search-input:focus { border-color: var(--blue-2); background: #fff; }
        .hub-cat-label { font-size: 12px; font-weight: 800; color: var(--navy); text-transform: uppercase; letter-spacing: 0.3px; margin: 12px 0 8px; }
        .notif-mark-all { border: 1px solid #bfdbfe; background: #eff6ff; color: var(--blue); border-radius: 999px; padding: 6px 11px; font-size: 11px; font-weight: 700; cursor: pointer; }
        .notif-close-btn { width: 36px; height: 36px; border-radius: 50%; border: 1px solid #e2e8f0; background: #f1f5f9; color: #334155; font-size: 20px; cursor: pointer; display: inline-flex; align-items: center; justify-content: center; }
        .notif-item { width: 100%; display: flex; align-items: flex-start; gap: 11px; padding: 12px 6px; background: #fff; border: 0; border-bottom: 1px solid #f1f5f9; text-align: left; cursor: pointer; }
        .notif-item.unread { background: #f0f6ff; border-radius: 12px; padding: 12px 10px; margin-bottom: 4px; }
        .notif-item-avatar { width: 42px; height: 42px; border-radius: 12px; background: #dbeafe; color: var(--blue); display: flex; align-items: center; justify-content: center; font-size: 17px; overflow: hidden; flex-shrink: 0; }
        .notif-item-avatar img { width: 100%; height: 100%; object-fit: cover; }
        .notif-item-content { flex: 1; min-width: 0; }
        .notif-item-top { display: flex; align-items: center; justify-content: space-between; gap: 6px; }
        .notif-item-title { font-size: 13.5px; font-weight: 800; color: var(--navy); white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
        .notif-unread-dot { width: 8px; height: 8px; border-radius: 50%; background: var(--blue-2); flex-shrink: 0; }
        .notif-item-msg { font-size: 12px; color: var(--muted); margin-top: 2px; display: -webkit-box; -webkit-line-clamp: 2; -webkit-box-orient: vertical; overflow: hidden; }
        .notif-item-time { font-size: 11px; color: #94a3b8; margin-top: 4px; }
        .notif-empty { padding: 36px 16px; text-align: center; color: var(--muted); font-size: 13.5px; }
        .notif-empty i { font-size: 32px; color: #cbd5e1; display: block; margin-bottom: 8px; }
        .notif-back-btn { display: inline-flex; align-items: center; gap: 6px; border: 0; background: #eff6ff; color: var(--blue); padding: 7px 13px; border-radius: 999px; font-size: 12px; font-weight: 700; cursor: pointer; margin-bottom: 12px; }
        .notif-img-wrap { border-radius: 14px; overflow: hidden; margin-bottom: 10px; }
        .notif-img-wrap img { width: 100%; max-height: 220px; object-fit: cover; display: block; }
        .notif-detail-title { font-size: 16px; font-weight: 800; color: var(--navy); }
        .notif-detail-time { font-size: 11.5px; color: var(--muted); margin: 3px 0 10px; }
        .notif-body-box { background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 12px; padding: 12px; font-size: 13.5px; white-space: pre-line; margin-bottom: 12px; }
        .notif-action-link { display: flex; align-items: center; justify-content: center; gap: 6px; width: 100%; height: 46px; border-radius: 12px; background: var(--blue); color: #fff; font-size: 14px; font-weight: 700; }

        /* ---------- Floating Bottom Navigation ---------- */
        .user-bottom-nav {
            position: fixed; left: 50%; bottom: max(10px, env(safe-area-inset-bottom));
            transform: translateX(-50%); width: min(calc(100% - 16px), 520px);
            height: 64px; padding: 6px;
            display: grid; grid-template-columns: repeat(5, minmax(0, 1fr)); align-items: center; gap: 3px;
            background: rgba(7, 25, 73, 0.96);
            backdrop-filter: blur(12px); -webkit-backdrop-filter: blur(12px);
            border: 1px solid rgba(255, 255, 255, 0.12);
            border-radius: 24px;
            box-shadow: 0 14px 32px rgba(7, 25, 73, 0.36);
            z-index: 1100;
        }
        .user-bottom-nav a, .user-bottom-nav button.nav-btn-item {
            width: 100%; height: 50px; border: none; background: transparent; border-radius: 18px;
            display: flex; flex-direction: column; align-items: center; justify-content: center; gap: 2px;
            color: #94a3b8; font-size: 10.5px; font-weight: 700; cursor: pointer;
            transition: all .16s ease;
        }
        .user-bottom-nav a i, .user-bottom-nav button.nav-btn-item i { font-size: 18px; }
        .user-bottom-nav a.active, .user-bottom-nav button.nav-btn-item.active {
            color: #ffffff;
            background: linear-gradient(135deg, var(--blue), var(--blue-2));
            box-shadow: 0 6px 14px -4px rgba(37, 99, 235, 0.65);
        }

        /* ---------- Toast ---------- */
        .toast {
            position: fixed; left: 50%; bottom: 88px; z-index: 220000; transform: translate(-50%, 14px);
            background: var(--navy); color: #fff; padding: 11px 16px; border-radius: 12px;
            font-size: 13.5px; font-weight: 600; opacity: 0; pointer-events: none;
            transition: opacity .2s ease, transform .2s ease; max-width: calc(100vw - 28px); text-align: center;
            box-shadow: 0 10px 26px rgba(7, 25, 73, 0.35);
        }
        .toast.show { opacity: 1; transform: translate(-50%, 0); }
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
            <a href="{{ $logoutUrl }}" onclick="handleInstantLogout(event)" class="btn-copy" style="display:block; width:100%; padding:11px; margin-top:10px; text-align:center;">Logout</a>
        </div>
    </div>
    @endif

    <!-- Notification Center Drawer -->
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
                <div style="display:flex; align-items:center; gap:6px;">
                    @if($adminNotifications->isNotEmpty())
                        <button type="button" class="notif-mark-all" onclick="markAllNoticesRead()">সব পড়া হয়েছে</button>
                    @endif
                    <button type="button" class="notif-close-btn" onclick="closeNotifModal()" aria-label="Close">&times;</button>
                </div>
            </div>

            <div id="notifListView"></div>

            <div id="notifDetailView" hidden>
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
                        <div class="hub-sub">সকল সার্ভিস ও শর্টকাট</div>
                    </div>
                </div>
                <button type="button" class="notif-close-btn" onclick="closeServicesHub()" aria-label="Close">&times;</button>
            </div>
            <div class="hub-search-box">
                <i class="fa-solid fa-magnifying-glass" aria-hidden="true"></i>
                <input type="search" id="hubSearchInput" class="hub-search-input" placeholder="সার্ভিস খুঁজুন..." oninput="filterHubServices()">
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
                                            <img src="{{ $svc['image_url'] }}" alt="{{ $svc['title'] }}" class="tile-custom-img" loading="lazy" onerror="this.style.display='none'; if(this.nextElementSibling) this.nextElementSibling.style.display='inline-flex';">
                                            <i class="{{ $svc['icon_class'] }}" aria-hidden="true" style="display:none;"></i>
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

    <!-- Frosted Top Header -->
    <header class="app-header" id="persistentAppHeader">
        <div class="header-left">
            <a href="{{ $profileUrl }}" class="avatar-ring" title="Profile">
                @if($userAvatarUrl)
                    <img src="{{ $userAvatarUrl }}" alt="{{ $displayAccountName }}" onerror="this.style.display='none'; if(this.nextElementSibling) this.nextElementSibling.style.display='inline-flex';">
                    <i class="fa-solid fa-user" aria-hidden="true" style="display:none;"></i>
                @else
                    <i class="fa-solid fa-user" aria-hidden="true"></i>
                @endif
            </a>
        </div>
        <div class="header-brand-center">
            <div class="header-brand">{{ $siteName }}</div>
        </div>
        <div class="header-right">
            <button type="button" class="pro-icon-btn" onclick="openNotifModal()" aria-label="Notifications">
                <i class="fa-regular fa-comment-dots" aria-hidden="true"></i>
                @if($unreadNotices > 0)
                    <span class="pro-notif-badge">{{ $unreadNotices }}</span>
                @endif
            </button>
            <button type="button" class="pro-level-btn" onclick="openLevelsModal()" title="Level: {{ $levelName }}" aria-label="Level Upgrade">
                @if($siteLogoUrl)
                    <img src="{{ $siteLogoUrl }}" alt="{{ $siteName }}" style="width:100%;height:100%;object-fit:cover;border-radius:50%;" onerror="this.style.display='none'; if(this.nextElementSibling) this.nextElementSibling.style.display='inline-flex';">
                    <i class="fa-solid fa-crown" aria-hidden="true" style="display:none;"></i>
                @else
                    <i class="fa-solid fa-crown" aria-hidden="true"></i>
                @endif
            </button>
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
            @if(session('info'))
                <div class="flash flash-info" role="status"><i class="fa-solid fa-circle-info" aria-hidden="true"></i><span>{{ session('info') }}</span></div>
            @endif
            @if($errors->any())
                <div class="flash flash-err" role="alert"><i class="fa-solid fa-circle-exclamation" aria-hidden="true"></i><span>{{ $errors->first() }}</span></div>
            @endif

            <!-- Card 1: Account Summary & Quick Actions -->
            @if(!empty($quickTiles))
            <section class="card hero-card" aria-label="Account and quick actions">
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
                        <button type="button" class="level-chip" onclick="openLevelsModal()">
                            <i class="fa-solid fa-crown" aria-hidden="true"></i> {{ $levelName }}
                        </button>
                    </div>
                </div>
                <div class="grid-4">
                    @foreach($quickTiles as $qt)
                        @php $qtShape = ($qt['shape'] ?? 'circle') === 'rounded-sq' ? 'rounded-sq' : ''; @endphp
                        @if(($qt['action'] ?? null) === 'add_money' && empty($qt['href']))
                            <button type="button" class="tile" onclick="openAddMoneyModal()" style="--from:{{ $qt['from'] }};--to:{{ $qt['to'] }};--glow:{{ $qt['glow'] }};">
                                <span class="tile-icon {{ $qtShape }}">
                                    @if(!empty($qt['image_url']))
                                        <img src="{{ $qt['image_url'] }}" alt="{{ $qt['label'] }}" class="tile-custom-img" loading="lazy" onerror="this.style.display='none'; if(this.nextElementSibling) this.nextElementSibling.style.display='inline-flex';">
                                        <i class="{{ $qt['icon'] }}" aria-hidden="true" style="display:none;"></i>
                                    @else
                                        <i class="{{ $qt['icon'] }}" aria-hidden="true"></i>
                                    @endif
                                </span>
                                <span class="tile-label">{{ $qt['label'] }}</span>
                            </button>
                        @else
                            <a href="{{ $qt['href'] }}" @if(!empty($qt['external'])) target="_blank" rel="noopener noreferrer" @endif class="tile" style="--from:{{ $qt['from'] }};--to:{{ $qt['to'] }};--glow:{{ $qt['glow'] }};">
                                <span class="tile-icon {{ $qtShape }}">
                                    @if(!empty($qt['image_url']))
                                        <img src="{{ $qt['image_url'] }}" alt="{{ $qt['label'] }}" class="tile-custom-img" loading="lazy" onerror="this.style.display='none'; if(this.nextElementSibling) this.nextElementSibling.style.display='inline-flex';">
                                        <i class="{{ $qt['icon'] }}" aria-hidden="true" style="display:none;"></i>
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
            @endif

            <!-- Card 2: Recharge & Bill Payments -->
            @if(!empty($recharge))
            <section class="card" aria-labelledby="rechargeHead">
                <div class="sec-head">
                    <div class="sec-title-wrap"><span class="sec-accent"></span><h2 id="rechargeHead">Recharge &amp; Bill Payments</h2></div>
                    <a href="{{ $historyUrl }}" class="sec-link-pill" data-nav-key="history">History <i class="fa-solid fa-chevron-right" style="font-size:10px;" aria-hidden="true"></i></a>
                </div>
                <div class="grid-4">
                    @foreach($recharge as $item)
                        @php $rcShape = ($item['shape'] ?? 'rounded-sq') === 'circle' ? '' : 'rounded-sq'; @endphp
                        <a href="{{ $item['href'] }}" @if(!empty($item['external'])) target="_blank" rel="noopener noreferrer" @endif class="tile" style="--from:{{ $item['from'] }};--to:{{ $item['to'] }};--glow:{{ $item['glow'] }};">
                            <span class="tile-icon {{ $rcShape }}">
                                @if(!empty($item['image_url']))
                                    <img src="{{ $item['image_url'] }}" alt="{{ $item['label'] }}" class="tile-custom-img" loading="lazy" onerror="this.style.display='none'; if(this.nextElementSibling) this.nextElementSibling.style.display='inline-flex';">
                                    <i class="{{ $item['icon'] }}" aria-hidden="true" style="display:none;"></i>
                                @else
                                    <i class="{{ $item['icon'] }}" aria-hidden="true"></i>
                                @endif
                            </span>
                            <span class="tile-label">{{ $item['label'] }}</span>
                        </a>
                    @endforeach
                </div>
            </section>
            @endif

            <!-- Dynamic Extra Categories Added From Admin Panel -->
            @if($extraAdminIcons->isNotEmpty())
                @foreach($extraAdminIcons->groupBy(function ($item) { return trim((string) ($item->category_name ?? '')) !== '' ? $item->category_name : 'Other Services'; }) as $dynamicCategory => $dynamicIcons)
                    <section class="card" aria-label="{{ $dynamicCategory }}">
                        <div class="sec-head">
                            <div class="sec-title-wrap"><span class="sec-accent"></span><h2>{{ $dynamicCategory }}</h2></div>
                        </div>
                        <div class="grid-4">
                            @foreach($dynamicIcons as $dynamicIcon)
                                @php $dynShape = ($dynamicIcon->shape_override ?? '') === 'circle' ? '' : 'rounded-sq'; @endphp
                                <a href="{{ $dynamicIcon->resolved_href ?: '#' }}" class="tile" @if($dynamicIcon->open_new_tab) target="_blank" rel="noopener noreferrer" @endif style="--from:{{ $dynamicIcon->from_color }};--to:{{ $dynamicIcon->to_color }};--glow:{{ $dynamicIcon->glow_color }};">
                                    <span class="tile-icon {{ $dynShape }}">
                                        @if($dynamicIcon->is_image_icon && !empty($dynamicIcon->resolved_image_url))
                                            <img src="{{ $dynamicIcon->resolved_image_url }}" alt="{{ $dynamicIcon->title }}" class="tile-custom-img" loading="lazy" onerror="this.style.display='none'; if(this.nextElementSibling) this.nextElementSibling.style.display='inline-flex';">
                                            <i class="{{ $dynamicIcon->normalized_icon_class }}" aria-hidden="true" style="display:none;"></i>
                                        @else
                                            <i class="{{ $dynamicIcon->normalized_icon_class }}" aria-hidden="true"></i>
                                        @endif
                                    </span>
                                    <span class="tile-label">{{ $dynamicIcon->title }}</span>
                                </a>
                            @endforeach
                        </div>
                    </section>
                @endforeach
            @endif

            <!-- Banner Carousel (Auto-hides cleanly if empty or all images fail) -->
            @if($adminBanners->isNotEmpty())
                <div class="promo-wrap" id="promoWrap">
                    <div class="promo" id="promo" aria-roledescription="carousel" aria-label="Banners">
                        @foreach($adminBanners as $idx => $bnr)
                            <div class="promo-slide {{ $idx === 0 ? 'active' : '' }}" role="group" aria-label="{{ $idx + 1 }} of {{ $adminBanners->count() }}">
                                @if($bnr['link'] !== '')
                                    <a href="{{ $bnr['link'] }}"><img src="{{ $bnr['image_url'] }}" alt="Banner {{ $idx + 1 }}" loading="lazy" onerror="handleBannerError(this)"></a>
                                @else
                                    <div><img src="{{ $bnr['image_url'] }}" alt="Banner {{ $idx + 1 }}" loading="lazy" onerror="handleBannerError(this)"></div>
                                @endif
                            </div>
                        @endforeach
                    </div>
                    @if($adminBanners->count() > 1)
                        <div class="promo-dots" id="promoDots" role="group" aria-label="Choose banner">
                            @for($d = 0; $d < $adminBanners->count(); $d++)
                                <button type="button" class="promo-dot {{ $d === 0 ? 'active' : '' }}" data-slide="{{ $d }}" aria-label="Slide {{ $d + 1 }}"></button>
                            @endfor
                        </div>
                    @endif
                </div>
            @endif

            <!-- Card 3: Link & Service (Live from site_settings + Admin customizable icons) -->
            @if(!empty($linksAndServices))
            <section class="card" aria-labelledby="linksHead">
                <div class="sec-head">
                    <div class="sec-title-wrap"><span class="sec-accent"></span><h2 id="linksHead">Link &amp; Service</h2></div>
                </div>
                <div class="grid-4">
                    @foreach($linksAndServices as $lnk)
                        @php $lnkShape = ($lnk['shape'] ?? 'circle') === 'rounded-sq' ? 'rounded-sq' : ''; @endphp
                        <a href="{{ $lnk['href'] }}"
                           @if(!empty($lnk['external'])) target="_blank" rel="noopener noreferrer" @endif
                           class="tile {{ empty($lnk['configured']) ? 'tile-unconfigured' : '' }}"
                           style="--from:{{ $lnk['from'] }};--to:{{ $lnk['to'] }};--glow:{{ $lnk['glow'] }};">
                            <span class="tile-icon {{ $lnkShape }}">
                                @if(!empty($lnk['image_url']))
                                    <img src="{{ $lnk['image_url'] }}" alt="{{ $lnk['label'] }}" class="tile-custom-img" loading="lazy" onerror="this.style.display='none'; if(this.nextElementSibling) this.nextElementSibling.style.display='inline-flex';">
                                    <i class="{{ $lnk['icon'] }}" aria-hidden="true" style="display:none;"></i>
                                @else
                                    <i class="{{ $lnk['icon'] }}" aria-hidden="true"></i>
                                @endif
                                @if(!empty($lnk['configured']))
                                    <span class="tile-dot-live" aria-hidden="true"></span>
                                @endif
                            </span>
                            <span class="tile-label">{{ $lnk['label'] }}</span>
                        </a>
                    @endforeach
                </div>

                @if(!empty($extraSocialBar))
                    <div class="social-mini-bar" aria-label="Social channels">
                        @foreach($extraSocialBar as $soc)
                            <a href="{{ $soc['href'] }}" target="_blank" rel="noopener noreferrer" class="social-mini-pill">
                                <i class="{{ $soc['icon'] }}" style="color:{{ $soc['color'] }};" aria-hidden="true"></i>
                                <span>{{ $soc['label'] }}</span>
                            </a>
                        @endforeach
                    </div>
                @endif
            </section>
            @endif

            <!-- Card 4: Security & Settings -->
            <section class="card" aria-labelledby="securityHead">
                <div class="sec-head">
                    <div class="sec-title-wrap"><span class="sec-accent"></span><h2 id="securityHead">Security &amp; Settings</h2></div>
                </div>
                <div class="grid-4">
                    @foreach($securityAndSettings as $sec)
                        @php $secShape = ($sec['shape'] ?? 'rounded-sq') === 'circle' ? '' : 'rounded-sq'; @endphp
                        <a href="{{ $sec['href'] }}" @if(!empty($sec['external'])) target="_blank" rel="noopener noreferrer" @endif class="tile" style="--from:{{ $sec['from'] }};--to:{{ $sec['to'] }};--glow:{{ $sec['glow'] }};">
                            <span class="tile-icon {{ $secShape }}">
                                @if(!empty($sec['image_url']))
                                    <img src="{{ $sec['image_url'] }}" alt="{{ $sec['label'] }}" class="tile-custom-img" loading="lazy" onerror="this.style.display='none'; if(this.nextElementSibling) this.nextElementSibling.style.display='inline-flex';">
                                    <i class="{{ $sec['icon'] }}" aria-hidden="true" style="display:none;"></i>
                                @else
                                    <i class="{{ $sec['icon'] }}" aria-hidden="true"></i>
                                @endif
                            </span>
                            <span class="tile-label">{{ $sec['label'] }}</span>
                        </a>
                    @endforeach
                    @if($noticeTile)
                        @php $ntShape = ($noticeTile['shape'] ?? 'rounded-sq') === 'circle' ? '' : 'rounded-sq'; @endphp
                        <button type="button" class="tile" onclick="openNotifModal()" style="--from:{{ $noticeTile['from'] }};--to:{{ $noticeTile['to'] }};--glow:{{ $noticeTile['glow'] }};">
                            <span class="tile-icon {{ $ntShape }}">
                                @if(!empty($noticeTile['image_url']))
                                    <img src="{{ $noticeTile['image_url'] }}" alt="{{ $noticeTile['label'] }}" class="tile-custom-img" loading="lazy" onerror="this.style.display='none'; if(this.nextElementSibling) this.nextElementSibling.style.display='inline-flex';">
                                    <i class="{{ $noticeTile['icon'] }}" aria-hidden="true" style="display:none;"></i>
                                @else
                                    <i class="{{ $noticeTile['icon'] }}" aria-hidden="true"></i>
                                @endif
                                @if($unreadNotices > 0)<span class="badge-count">{{ $unreadNotices }}</span>@endif
                            </span>
                            <span class="tile-label">{{ $noticeTile['label'] }}</span>
                        </button>
                    @endif
                    @php $lgShape = ($logoutTile['shape'] ?? 'rounded-sq') === 'circle' ? '' : 'rounded-sq'; @endphp
                    <a href="{{ $logoutTile['href'] ?? $logoutUrl }}" onclick="handleInstantLogout(event)" class="tile" style="--from:{{ $logoutTile['from'] }};--to:{{ $logoutTile['to'] }};--glow:{{ $logoutTile['glow'] }};" title="{{ $logoutTile['label'] }}">
                        <span class="tile-icon {{ $lgShape }}">
                            @if(!empty($logoutTile['image_url']))
                                <img src="{{ $logoutTile['image_url'] }}" alt="{{ $logoutTile['label'] }}" class="tile-custom-img" loading="lazy" onerror="this.style.display='none'; if(this.nextElementSibling) this.nextElementSibling.style.display='inline-flex';">
                                <i class="{{ $logoutTile['icon'] }}" aria-hidden="true" style="display:none;"></i>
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

    @php
        $bottomNavItems = [
            ['type' => 'link',   'key' => 'home',     'label' => 'Home',     'icon' => 'fa-solid fa-house',             'url' => url('/user/dashboard'), 'active' => request()->is('user/dashboard')],
            ['type' => 'link',   'key' => 'tally',    'label' => 'টালিখাতা', 'icon' => 'fa-solid fa-book-open',         'url' => url('/user/tally-khata'), 'active' => request()->is('user/tally-khata*')],
            ['type' => 'button', 'key' => 'services', 'label' => 'Services', 'icon' => 'fa-solid fa-grip',              'url' => '#', 'active' => false],
            ['type' => 'link',   'key' => 'history',  'label' => 'History',  'icon' => 'fa-solid fa-clock-rotate-left', 'url' => $historyUrl, 'active' => request()->is('user/history*')],
            ['type' => 'link',   'key' => 'profile',  'label' => 'Profile',  'icon' => 'fa-solid fa-user',              'url' => $profileUrl, 'active' => request()->is('user/profile*')],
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
                <button type="submit" class="btn-primary emerald" id="upgradeLevelSubmit">Confirm Level &amp; Pay Charge</button>
            </form>
        </div>
    </div>

    <!-- Select Balance Type Modal -->
    <div class="modal-backdrop" id="balanceModal" role="dialog" aria-modal="true" aria-labelledby="balanceTitle">
        <div class="modal-card">
            <button type="button" class="modal-close" onclick="closeModal('balanceModal')" aria-label="Close">&times;</button>
            <h2 class="modal-title" id="balanceTitle"><i class="fa-solid fa-wallet" style="color:var(--blue);" aria-hidden="true"></i> Select Balance type</h2>
            <div class="radio-row">
                <label class="radio-opt"><input type="radio" name="balType" value="main" checked onchange="hideBalResult()"><span>Main</span></label>
                <label class="radio-opt"><input type="radio" name="balType" value="bank" onchange="hideBalResult()"><span>Bank</span></label>
                <label class="radio-opt"><input type="radio" name="balType" value="drive" onchange="hideBalResult()"><span>Drive</span></label>
            </div>
            <div class="result-box" id="balanceResultBox" role="status" aria-live="polite"></div>
            <button type="button" class="btn-primary" id="balanceCheckBtn" onclick="checkSelectedBalance()">CHECK</button>
        </div>
    </div>

    <!-- Add Money Modal -->
    <div class="modal-backdrop" id="addMoneyModal" role="dialog" aria-modal="true" aria-labelledby="addMoneyTitle">
        <div class="modal-card">
            <button type="button" class="modal-close" onclick="closeModal('addMoneyModal')" aria-label="Close">&times;</button>
            <h2 class="modal-title" id="addMoneyTitle"><i class="fa-solid fa-wallet" style="color:var(--emerald);" aria-hidden="true"></i> Add balance</h2>
            <div style="margin-bottom:10px; display:flex; justify-content:space-between; align-items:center; font-size:12.5px;">
                <span style="color:var(--muted); font-weight:700;">Level: {{ $levelName }}</span>
                <a href="{{ \Illuminate\Support\Facades\Route::has('user.add-money') ? route('user.add-money') : url('/user/add-money') }}" style="color:var(--blue); font-weight:800;">Full Add Money Page &rsaquo;</a>
            </div>
            <form method="POST" action="{{ route('user.add-money.submit') }}" id="addMoneyForm" autocomplete="off">
                @csrf
                <input type="hidden" name="add_method" id="modalAddMethod" value="gateway">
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
                            @php
                                $gwRaw = strtolower((string) (($gw->code ?? '') . ' ' . ($gw->name ?? '')));
                                $gwProvider = str_contains($gwRaw, 'nagad') ? 'nagad' : (str_contains($gwRaw, 'rocket') ? 'rocket' : 'bkash');
                            @endphp
                            <option value="{{ $gw->code }}" data-method="gateway" data-provider="{{ $gwProvider }}" data-num="" data-inst="">{{ $gw->name }} (Auto gateway)</option>
                        @endforeach
                        @foreach($personalNumbers as $num)
                            <option value="personal:{{ $num->provider }}" data-method="personal" data-provider="{{ $num->provider }}" data-num="{{ $num->phone_number }}" data-inst="{{ $num->instruction_bn ?? 'Send Money করে TrxID দিন।' }}">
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
        const liveBalanceEndpoint = @json($liveBalanceEndpoint);
        const currentUserId = @json($user->id ?? null);
        const currentLevelId = @json($currentLevelId);
        const READ_STORE_KEY = 'mubk_read_notices_' + (currentUserId || 'guest');

        let toastTimer = null;

        function handleBannerError(imgEl) {
            const slide = imgEl.closest('.promo-slide');
            if (slide) slide.remove();
            const wrap = document.getElementById('promoWrap');
            const promo = document.getElementById('promo');
            if (!promo || !wrap) return;
            const remaining = promo.querySelectorAll('.promo-slide');
            if (remaining.length === 0) {
                wrap.remove();
                return;
            }
            if (!promo.querySelector('.promo-slide.active')) {
                remaining[0].classList.add('active');
            }
            const dotsWrap = document.getElementById('promoDots');
            if (dotsWrap && remaining.length < 2) {
                dotsWrap.remove();
            }
        }

        async function refreshLiveBalance() {
            try {
                const res = await fetch(liveBalanceEndpoint, {
                    method: 'GET',
                    cache: 'no-store',
                    credentials: 'same-origin',
                    headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }
                });
                if (!res.ok) return false;
                const data = await res.json();
                if (data && data.ok !== false) {
                    if (data.main)  walletBalances.main  = data.main;
                    if (data.bank)  walletBalances.bank  = data.bank;
                    if (data.drive) walletBalances.drive = data.drive;
                    return true;
                }
            } catch (err) {}
            return false;
        }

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
            const tileBadge = document.querySelector('.badge-count');
            const sub = document.getElementById('notifHeaderSub');
            if (badge) { badge.textContent = unread; badge.style.display = unread > 0 ? '' : 'none'; }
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
            const rawLink = typeof n.link === 'string' ? n.link.trim() : '';
            const isSafeLink = rawLink !== '' && (rawLink.startsWith('https://') || rawLink.startsWith('http://') || (rawLink.startsWith('/') && !rawLink.startsWith('//')));
            linkEl.hidden = !isSafeLink;
            if (isSafeLink) linkEl.href = rawLink; else linkEl.removeAttribute('href');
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

        window.collectAndSyncPushToken = async function () {
            try {
                if (window.MubkApp && typeof window.MubkApp.isNativeApp === 'function' && window.MubkApp.isNativeApp()) {
                    const nativeToken = typeof window.MubkApp.getFcmToken === 'function' ? (window.MubkApp.getFcmToken() || '').trim() : '';
                    if (!nativeToken) return;
                    window.__USER_PUSH_TOKEN__ = nativeToken;
                    const syncKey = 'mubk_fcm_synced_' + (currentUserId || 'guest') + '_' + nativeToken.slice(-16);
                    try {
                        if (sessionStorage.getItem(syncKey) === '1') return;
                    } catch (e) {}
                    const res = await fetch(pushTokenEndpoint, {
                        method: 'POST',
                        credentials: 'same-origin',
                        headers: {
                            'Content-Type': 'application/json',
                            'X-CSRF-TOKEN': csrfToken,
                            'Accept': 'application/json',
                            'X-Requested-With': 'XMLHttpRequest'
                        },
                        body: JSON.stringify({ fcm_token: nativeToken, token: nativeToken, platform: 'android' })
                    });
                    if (res.ok) {
                        try { sessionStorage.setItem(syncKey, '1'); } catch (e) {}
                    }
                }
            } catch (err) {}
        };

        window.addEventListener('DOMContentLoaded', function () {
            updateUnreadBadges();
            if (isDashboardUnlocked) {
                window.collectAndSyncPushToken();
                refreshLiveBalance();
            }
        });

        window.addEventListener('pageshow', function (event) {
            const submitBtn = document.getElementById('addMoneySubmit');
            if (submitBtn) {
                submitBtn.disabled = false;
                submitBtn.textContent = 'Verify PIN & proceed';
            }
            const lvlBtn = document.getElementById('upgradeLevelSubmit');
            if (lvlBtn) {
                lvlBtn.disabled = false;
                lvlBtn.textContent = 'Confirm Level & Pay Charge';
            }
            if (event.persisted || isDashboardUnlocked) {
                refreshLiveBalance();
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
                    headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrfToken, 'Accept': 'application/json' },
                    body: JSON.stringify({ pin: pin })
                });
                const data = await res.json().catch(function () { return {}; });
                if (res.ok && data.verified) {
                    document.body.classList.remove('pin-locked');
                    document.getElementById('dashboardPinGate')?.remove();
                    window.collectAndSyncPushToken();
                    refreshLiveBalance();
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
        document.getElementById('upgradeLevelForm')?.addEventListener('submit', function (e) {
            const sel = document.getElementById('upgradeLevelSelect');
            if (sel && String(sel.value) === String(currentLevelId)) {
                e.preventDefault();
                showToast('আপনি ইতিমধ্যেই এই লেভেলে Active আছেন।');
                return;
            }
            const btn = document.getElementById('upgradeLevelSubmit');
            if (btn) { btn.disabled = true; btn.textContent = 'প্রসেস হচ্ছে...'; }
        });

        function openBalanceModal() {
            hideBalResult();
            openModal('balanceModal');
            refreshLiveBalance();
        }
        function hideBalResult() {
            const b = document.getElementById('balanceResultBox');
            b.classList.remove('show');
            b.textContent = '';
        }
        async function checkSelectedBalance() {
            const type = document.querySelector('input[name="balType"]:checked')?.value || 'main';
            const labels = { main: 'Main balance', bank: 'Bank balance', drive: 'Drive balance' };
            const box = document.getElementById('balanceResultBox');
            const btn = document.getElementById('balanceCheckBtn');

            box.textContent = labels[type] + ': লোড হচ্ছে...';
            box.classList.add('show');
            if (btn) { btn.disabled = true; btn.textContent = 'CHECKING...'; }

            await refreshLiveBalance();

            box.textContent = labels[type] + ': ' + (walletBalances[type] || '৳ 0.00');
            if (btn) { btn.disabled = false; btn.textContent = 'CHECK'; }
        }

        function openAddMoneyModal() { toggleModalPersonal(); openModal('addMoneyModal'); }
        function toggleModalPersonal() {
            const pm = document.getElementById('modalPayMethod');
            const box = document.getElementById('modalPersonalBox');
            const provInput = document.getElementById('modalProvider');
            const methodInput = document.getElementById('modalAddMethod');
            const senderInput = document.getElementById('modalSender');
            const trxInput = document.getElementById('modalTrx');
            if (!pm) return;
            const opt = pm.options[pm.selectedIndex];
            const isPersonal = pm.value.indexOf('personal:') === 0 || (opt && opt.getAttribute('data-method') === 'personal');
            if (provInput && opt) provInput.value = opt.getAttribute('data-provider') || 'bkash';
            if (methodInput) methodInput.value = isPersonal ? 'personal' : 'gateway';
            box.style.display = isPersonal ? 'block' : 'none';
            if (senderInput) senderInput.required = isPersonal;
            if (trxInput) trxInput.required = isPersonal;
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
        document.getElementById('addMoneyForm')?.addEventListener('submit', function () {
            const btn = document.getElementById('addMoneySubmit');
            if (btn) { btn.disabled = true; btn.textContent = 'প্রসেস হচ্ছে...'; }
        });

        (function () {
            const promo = document.getElementById('promo');
            if (!promo) return;
            let current = 0, timer = null;
            function getSlides() { return Array.from(promo.querySelectorAll('.promo-slide')); }
            function getDots() { return Array.from(document.querySelectorAll('.promo-dot')); }
            function setSlide(idx) {
                const slides = getSlides();
                const dots = getDots();
                const total = slides.length;
                if (!total) return;
                const nextIdx = ((idx % total) + total) % total;
                slides.forEach(function (s, i) { s.classList.toggle('active', i === nextIdx); });
                dots.forEach(function (d, i) { d.classList.toggle('active', i === nextIdx); });
                current = nextIdx;
            }
            function stop() { if (timer) { clearInterval(timer); timer = null; } }
            function start() { if (getSlides().length < 2) return; stop(); timer = setInterval(function () { if (!document.hidden) setSlide(current + 1); }, 3500); }
            getDots().forEach(function (d) { d.addEventListener('click', function () { const t = parseInt(d.getAttribute('data-slide'), 10); if (!isNaN(t)) { setSlide(t); start(); } }); });
            let sx = 0;
            promo.addEventListener('touchstart', function (e) { if (e.touches && e.touches.length) sx = e.touches[0].clientX; }, { passive: true });
            promo.addEventListener('touchend', function (e) {
                if (!e.changedTouches || !e.changedTouches.length || getSlides().length < 2) return;
                const dx = e.changedTouches[0].clientX - sx;
                if (Math.abs(dx) > 35) { setSlide(dx < 0 ? current + 1 : current - 1); start(); }
            }, { passive: true });
            document.addEventListener('visibilitychange', function () { if (document.hidden) stop(); else start(); });
            setSlide(0); start();
        })();
    </script>
</body>
</html>