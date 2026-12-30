@php
    use Illuminate\Support\Facades\Route;
    use Illuminate\Support\Facades\DB;
    use Illuminate\Support\Facades\Schema;
    use App\Http\Controllers\Admin\AdminLiveStatsController;

    /*
    |--------------------------------------------------------------------------
    | Dynamic site branding
    |--------------------------------------------------------------------------
    | Priority:
    | 1. site_settings database table
    | 2. Branding variables passed by the controller/layout
    | 3. Laravel app name / text fallback
    */
    $resolvedSiteName = null;
    $resolvedRawLogo = null;

    try {
        if (Schema::hasTable('site_settings')) {
            $settingColumns = Schema::getColumnListing('site_settings');

            if (
                in_array('setting_key', $settingColumns, true) &&
                in_array('setting_value', $settingColumns, true)
            ) {
                $settingsMap = DB::table('site_settings')
                    ->whereIn('setting_key', [
                        'site_name', 'app_name', 'brand_name', 'company_name',
                        'site_logo', 'logo', 'logo_path', 'brand_logo', 'logo_url'
                    ])
                    ->pluck('setting_value', 'setting_key');

                $resolvedSiteName = $settingsMap['site_name']
                    ?? $settingsMap['brand_name']
                    ?? $settingsMap['company_name']
                    ?? $settingsMap['app_name']
                    ?? null;

                $resolvedRawLogo = $settingsMap['site_logo']
                    ?? $settingsMap['logo_path']
                    ?? $settingsMap['brand_logo']
                    ?? $settingsMap['logo_url']
                    ?? $settingsMap['logo']
                    ?? null;
            } else {
                $row = DB::table('site_settings')->first();

                if ($row) {
                    foreach (['site_name', 'brand_name', 'company_name', 'name', 'app_name'] as $column) {
                        if (in_array($column, $settingColumns, true) && !empty($row->{$column})) {
                            $resolvedSiteName = $row->{$column};
                            break;
                        }
                    }

                    foreach (['site_logo', 'logo_path', 'logo_url', 'brand_logo', 'logo'] as $column) {
                        if (in_array($column, $settingColumns, true) && !empty($row->{$column})) {
                            $resolvedRawLogo = $row->{$column};
                            break;
                        }
                    }
                }
            }
        }
    } catch (\Throwable $e) {
        report($e);
    }

    $resolvedSiteName = $resolvedSiteName
        ?: ($siteName ?? ($globalBranding['name'] ?? ($globalBranding['site_name'] ?? null)));
    $resolvedRawLogo = $resolvedRawLogo
        ?: ($siteLogoUrl ?? ($globalBranding['logo_url'] ?? ($globalBranding['site_logo'] ?? ($siteLogo ?? null))));

    $resolvedSiteName = $resolvedSiteName ?: ($appName ?? config('app.name'));
    $resolvedRawLogo = $resolvedRawLogo ?: ($logoUrl ?? ($logo ?? null));

    $siteTitle = trim((string) ($resolvedSiteName ?: 'Telecom Server Pro'));
    $brandInitial = mb_strtoupper(mb_substr($siteTitle, 0, 1) ?: 'T');

    /*
    |--------------------------------------------------------------------------
    | Resolve logo URL/path
    |--------------------------------------------------------------------------
    */
    $logoSrc = null;

    if (!empty($resolvedRawLogo)) {
        $rawLogoStr = trim((string) $resolvedRawLogo);

        if (preg_match('#^https?://#i', $rawLogoStr)) {
            $parsedPath = parse_url($rawLogoStr, PHP_URL_PATH);

            if (is_string($parsedPath) && $parsedPath !== '') {
                $relativePath = ltrim(
                    preg_replace('#^(public/|storage/)#', '', ltrim($parsedPath, '/')),
                    '/'
                );

                $localPath = public_path($relativePath);

                $logoSrc = is_file($localPath)
                    ? url($relativePath) . '?v=' . @filemtime($localPath)
                    : $rawLogoStr;
            } else {
                $logoSrc = $rawLogoStr;
            }
        } else {
            $cleanLogo = ltrim(
                preg_replace('#^(public/|storage/)#', '', $rawLogoStr),
                '/'
            );

            $candidates = [
                [$cleanLogo, public_path($cleanLogo)],
                ['storage/' . $cleanLogo, public_path('storage/' . $cleanLogo)],
                ['branding/' . basename($cleanLogo), public_path('branding/' . basename($cleanLogo))],
                ['images/' . basename($cleanLogo), public_path('images/' . basename($cleanLogo))],
            ];

            foreach ($candidates as [$urlPath, $absolutePath]) {
                if (is_file($absolutePath)) {
                    $logoSrc = url($urlPath) . '?v=' . @filemtime($absolutePath);
                    break;
                }
            }

            if (!$logoSrc) {
                $logoSrc = url($cleanLogo);
            }
        }
    }

    $adminUser = auth('admin')->user() ?? auth()->user();
    $adminName = $adminUser?->name
        ?? $adminUser?->username
        ?? 'Administrator';

    $adminInitial = mb_strtoupper(mb_substr((string) $adminName, 0, 1) ?: 'A');

    /*
    |--------------------------------------------------------------------------
    | Live Pending Counters (from AppServiceProvider / AdminLiveStatsController)
    |--------------------------------------------------------------------------
    */
    $liveCounts = is_array($adminPendingCounts ?? null) ? $adminPendingCounts : [];
    if (empty($liveCounts) && class_exists(AdminLiveStatsController::class)) {
        try {
            $liveSummaryFallback = AdminLiveStatsController::buildSummary();
            $liveCounts = is_array($liveSummaryFallback['counts'] ?? null) ? $liveSummaryFallback['counts'] : [];
        } catch (\Throwable) {
            $liveCounts = [];
        }
    }

    $pendingAllCount      = (int) ($liveCounts['all'] ?? ($adminPendingTotal ?? 0));
    $pendingAddMoneyCount = (int) ($liveCounts['add_money'] ?? ($pendingAddMoneyCount ?? 0));
    $pendingMfsCount      = (int) ($liveCounts['mfs'] ?? 0);
    $depositBadgeCount    = $pendingAddMoneyCount + $pendingMfsCount;

    $dbUnreadCount = (int) ($unreadNotificationCount ?? $unreadNotificationsCount ?? 0);
    $bellBadgeCount = $dbUnreadCount > 0 ? $dbUnreadCount : $pendingAllCount;

    /*
    |--------------------------------------------------------------------------
    | Quick links (matched strictly to routes/admin.php)
    |--------------------------------------------------------------------------
    */
    $dashboardUrl = Route::has('admin.dashboard')
        ? route('admin.dashboard')
        : url('/admin/dashboard');

    $allPendingUrl = Route::has('admin.pending.all')
        ? route('admin.pending.all')
        : url('/admin/pending-requests');

    $addMoneyPendingUrl = Route::has('admin.pending.add-money')
        ? route('admin.pending.add-money')
        : url('/admin/pending-requests/add-money');

    $profileUrl = Route::has('admin.account.profile')
        ? route('admin.account.profile')
        : url('/admin/account/profile');

    $settingsUrl = Route::has('admin.settings.general')
        ? route('admin.settings.general')
        : url('/admin/settings/general');

    $notificationUrl = Route::has('admin.notifications.index')
        ? route('admin.notifications.index')
        : $allPendingUrl;
@endphp

<header class="admin-header admin-header--pro" data-pending-total="{{ $pendingAllCount }}">
    <div class="hdr-left-group">
        <a class="brand brand--pro" href="{{ $dashboardUrl }}" title="{{ $siteTitle }}" aria-label="{{ $siteTitle }} dashboard">
            @if(!empty($logoSrc))
                <img
                    class="brand-logo-img"
                    src="{{ $logoSrc }}"
                    alt="{{ $siteTitle }} logo"
                    loading="eager"
                    onerror="this.hidden=true; this.nextElementSibling.hidden=false;"
                >
                <span class="brand-logo brand-logo--fallback" hidden aria-hidden="true">{{ $brandInitial }}</span>
            @else
                <span class="brand-logo brand-logo--fallback" aria-hidden="true">{{ $brandInitial }}</span>
            @endif

            <span class="brand-name">{{ $siteTitle }}</span>
        </a>

        <button
            class="header-toggle header-toggle--pro"
            type="button"
            data-sidebar-toggle
            aria-label="Toggle sidebar"
            aria-expanded="false"
            title="মেনু খুলুন"
        >
            <svg viewBox="0 0 24 24" width="22" height="22" fill="none" aria-hidden="true">
                <path d="M4 6.5h16M4 12h16M4 17.5h16" stroke="currentColor" stroke-width="2.1" stroke-linecap="round"/>
            </svg>
        </button>

        <nav class="hdr-quick-strip" aria-label="Pending request counters">
            <a class="header-link hdr-pill-btn"
               href="{{ $allPendingUrl }}"
               title="All Pending Requests ({{ $pendingAllCount }})"
               aria-label="All pending requests">
                <svg viewBox="0 0 24 24" width="19" height="19" fill="none" aria-hidden="true">
                    <circle cx="12" cy="12" r="8.2" stroke="currentColor" stroke-width="1.8"/>
                    <path d="M12 7.6v4.6l3 1.8" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/>
                </svg>
                <span class="notification-badge {{ $pendingAllCount > 0 ? 'is-active' : 'is-zero' }}">
                    {{ $pendingAllCount > 99 ? '99+' : $pendingAllCount }}
                </span>
            </a>

            <a class="header-link hdr-pill-btn"
               href="{{ $addMoneyPendingUrl }}"
               title="Add Money &amp; Mobile Banking Pending ({{ $depositBadgeCount }})"
               aria-label="Add money and mobile banking pending requests">
                <svg viewBox="0 0 24 24" width="19" height="19" fill="none" aria-hidden="true">
                    <path d="M4.2 7.8A2.3 2.3 0 0 1 6.5 5.5h11a2.3 2.3 0 0 1 2.3 2.3v8.4a2.3 2.3 0 0 1-2.3 2.3h-11a2.3 2.3 0 0 1-2.3-2.3V7.8Z" stroke="currentColor" stroke-width="1.8"/>
                    <path d="M4.2 10h15.6M8 14.5h4" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"/>
                </svg>
                <span class="notification-badge {{ $depositBadgeCount > 0 ? 'is-active' : 'is-zero' }}">
                    {{ $depositBadgeCount > 99 ? '99+' : $depositBadgeCount }}
                </span>
            </a>

            <a class="header-link hdr-pill-btn hdr-system-notification"
               href="{{ $notificationUrl }}"
               title="লাইভ পেন্ডিং নোটিশ ({{ $bellBadgeCount }})"
               aria-label="Live pending notifications">
                <svg viewBox="0 0 24 24" width="19" height="19" fill="none" aria-hidden="true">
                    <path d="M18 9a6 6 0 0 0-12 0c0 7-3 7-3 9h18c0-2-3-2-3-9Z" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/>
                    <path d="M10 21h4" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"/>
                </svg>
                <span class="notification-badge {{ $bellBadgeCount > 0 ? 'is-active' : 'is-zero' }}">
                    {{ $bellBadgeCount > 99 ? '99+' : $bellBadgeCount }}
                </span>
            </a>
        </nav>
    </div>

    <div class="header-spacer"></div>

    <nav class="header-actions header-actions--pro" aria-label="Admin quick actions">
        <a class="header-link hdr-action-btn"
           href="{{ url('/') }}"
           target="_blank"
           rel="noopener noreferrer"
           title="ওয়েবসাইট দেখুন"
           aria-label="Visit website">
            <svg viewBox="0 0 24 24" width="19" height="19" fill="none" aria-hidden="true">
                <path d="m3.5 10 8.5-7 8.5 7v9.5a1 1 0 0 1-1 1h-5.2v-6.2h-5.6v6.2H4.5a1 1 0 0 1-1-1V10Z" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/>
            </svg>
        </a>

        <a class="header-link hdr-action-btn"
           href="{{ $settingsUrl }}"
           title="Global &amp; Admin Settings"
           aria-label="Admin settings">
            <svg viewBox="0 0 24 24" width="19" height="19" fill="none" aria-hidden="true">
                <path d="M12 8.9a3.1 3.1 0 1 0 0 6.2 3.1 3.1 0 0 0 0-6.2Z" stroke="currentColor" stroke-width="1.8"/>
                <path d="M19.4 13.5v-3l-2-.6a6.8 6.8 0 0 0-.6-1.4l1.1-1.7-2.1-2.1-1.7 1.1a6.8 6.8 0 0 0-1.4-.6L13 4.6h-3l-.6 2a6.8 6.8 0 0 0-1.4.6L6.9 6.1 4.8 8.2l1.1 1.7a6.8 6.8 0 0 0-.6 1.4l-2 .6v3l2 .6c.15.5.35.97.6 1.4l-1.1 1.7 2.1 2.1 1.7-1.1c.43.25.9.45 1.4.6l.6 2h3l.6-2c.5-.15.97-.35 1.4-.6l1.7 1.1 2.1-2.1-1.1-1.7c.25-.43.45-.9.6-1.4l2-.6Z" stroke="currentColor" stroke-width="1.5" stroke-linejoin="round"/>
            </svg>
        </a>

        <a class="header-link header-profile header-profile--pro"
           href="{{ $profileUrl }}"
           title="Admin Profile ({{ $adminName }})"
           aria-label="Admin profile">
            <span class="header-avatar">{{ $adminInitial }}</span>
            <span class="header-profile-name">{{ $adminName }}</span>
            <svg viewBox="0 0 16 16" width="13" height="13" fill="none" aria-hidden="true">
                <path d="m4 6 4 4 4-4" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"/>
            </svg>
        </a>
    </nav>
</header>

<style>
    .admin-header.admin-header--pro {
        min-height: 68px;
        height: 68px;
        width: 100%;
        padding: 0 18px;
        background: linear-gradient(135deg, #078b58 0%, #056b44 100%);
        border-bottom: 1px solid rgba(255,255,255,.16);
        box-shadow: 0 6px 22px rgba(5,107,68,.25);
        display: flex;
        align-items: center;
        gap: 12px;
        position: fixed;
        inset: 0 0 auto 0;
        z-index: 1100;
    }

    .hdr-left-group,
    .brand.brand--pro,
    .hdr-quick-strip,
    .header-actions.header-actions--pro {
        display: inline-flex;
        align-items: center;
    }

    .hdr-left-group { gap: 10px; min-width: 0; flex: 0 1 auto; }

    .brand.brand--pro {
        gap: 9px;
        min-width: 0;
        max-width: min(34vw, 300px);
        color: #fff;
        text-decoration: none;
        font-weight: 800;
        font-size: 15px;
        letter-spacing: .1px;
        flex: 0 1 auto;
    }

    .brand-logo-img,
    .brand-logo.brand-logo--fallback {
        width: 40px;
        height: 40px;
        border-radius: 11px;
        background: #fff;
        padding: 4px;
        object-fit: contain;
        box-shadow: 0 3px 10px rgba(0,0,0,.16);
        flex: 0 0 40px;
    }

    .brand-logo.brand-logo--fallback {
        color: #078b58;
        font-weight: 900;
        font-size: 16px;
        align-items: center;
        justify-content: center;
    }

    .brand-logo--fallback:not([hidden]) { display: inline-flex; }

    .brand-name {
        display: block;
        min-width: 0;
        max-width: 240px;
        overflow: hidden;
        text-overflow: ellipsis;
        white-space: nowrap;
        font-weight: 800;
        line-height: 1.2;
    }

    .header-toggle.header-toggle--pro {
        width: 40px;
        height: 40px;
        border-radius: 10px;
        border: 1px solid rgba(255,255,255,.24);
        background: rgba(255,255,255,.16);
        color: #fff;
        display: inline-grid;
        place-items: center;
        cursor: pointer;
        flex: 0 0 40px;
        transition: background .15s ease, transform .1s ease;
    }

    .header-toggle.header-toggle--pro:hover,
    .header-link.hdr-pill-btn:hover,
    .header-link.hdr-action-btn:hover {
        background: rgba(255,255,255,.27);
    }

    .header-toggle.header-toggle--pro:active { transform: scale(.97); }

    .hdr-quick-strip { gap: 8px; flex: 0 0 auto; }

    .header-link.hdr-pill-btn {
        position: relative;
        width: 38px;
        height: 36px;
        border-radius: 10px;
        background: rgba(255,255,255,.16);
        border: 1px solid rgba(255,255,255,.22);
        color: #fff;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        transition: background .15s ease, transform .12s ease;
    }

    .header-link.hdr-pill-btn:hover,
    .header-link.hdr-action-btn:hover { transform: translateY(-1px); }

    .notification-badge {
        position: absolute;
        top: -7px;
        right: -6px;
        min-width: 19px;
        height: 18px;
        padding: 0 5px;
        border-radius: 999px;
        background: linear-gradient(135deg, #ef4444, #dc2626);
        color: #fff;
        font-family: "Plus Jakarta Sans", sans-serif;
        font-size: 10px;
        font-weight: 800;
        font-variant-numeric: tabular-nums;
        line-height: 1;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        border: 1.5px solid #06734b;
        box-shadow: 0 2px 8px rgba(239,68,68,.5);
    }

    .notification-badge.is-zero {
        background: rgba(15,23,42,.45);
        box-shadow: none;
        opacity: .78;
    }

    .header-spacer { flex: 1 1 auto; min-width: 5px; }

    .header-actions.header-actions--pro { gap: 8px; flex: 0 0 auto; }

    .header-link.hdr-action-btn {
        width: 38px;
        height: 38px;
        border-radius: 10px;
        background: rgba(255,255,255,.15);
        border: 1px solid rgba(255,255,255,.2);
        color: #fff;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        transition: background .15s ease, transform .12s ease;
    }

    .header-link.header-profile.header-profile--pro {
        height: 38px;
        max-width: 190px;
        padding: 0 10px 0 6px;
        border-radius: 999px;
        background: rgba(255,255,255,.18);
        border: 1px solid rgba(255,255,255,.26);
        color: #fff;
        display: inline-flex;
        align-items: center;
        gap: 7px;
        font-size: 12px;
        font-weight: 700;
        text-decoration: none;
        white-space: nowrap;
    }

    .header-link.header-profile.header-profile--pro:hover { background: rgba(255,255,255,.28); }

    .header-avatar {
        width: 26px;
        height: 26px;
        border-radius: 50%;
        background: #fff;
        color: #06734b;
        font-size: 12px;
        font-weight: 900;
        display: inline-grid;
        place-items: center;
        flex: 0 0 26px;
    }

    .header-profile-name {
        overflow: hidden;
        text-overflow: ellipsis;
        max-width: 115px;
    }

    @media (max-width: 768px) {
        .admin-header.admin-header--pro {
            min-height: 64px;
            height: 64px;
            padding: 0 9px;
            gap: 7px;
        }

        .hdr-left-group { gap: 6px; }

        .brand.brand--pro {
            gap: 6px;
            max-width: 32vw;
            font-size: 13px;
        }

        .brand-logo-img,
        .brand-logo.brand-logo--fallback {
            width: 34px;
            height: 34px;
            flex-basis: 34px;
            border-radius: 9px;
            padding: 3px;
        }

        .brand-name {
            max-width: 100%;
            white-space: normal;
            display: -webkit-box;
            -webkit-box-orient: vertical;
            -webkit-line-clamp: 2;
            line-clamp: 2;
            overflow: hidden;
            font-size: 11.5px;
            line-height: 1.15;
        }

        .header-toggle.header-toggle--pro,
        .header-link.hdr-pill-btn {
            width: 33px;
            height: 33px;
            border-radius: 9px;
        }

        .header-toggle.header-toggle--pro { flex-basis: 33px; }
        .hdr-quick-strip { gap: 5px; }

        .header-link.hdr-pill-btn svg { width: 17px; height: 17px; }

        .header-actions.header-actions--pro { gap: 5px; }

        .header-link.hdr-action-btn {
            width: 32px;
            height: 32px;
            border-radius: 9px;
        }

        .header-profile-name,
        .header-link.header-profile.header-profile--pro > svg { display: none; }

        .header-link.header-profile.header-profile--pro {
            width: 33px;
            height: 33px;
            padding: 0;
            justify-content: center;
        }
    }

    @media (max-width: 390px) {
        .admin-header.admin-header--pro { padding: 0 6px; gap: 5px; }
        .brand.brand--pro { max-width: 29vw; }
        .brand-name { font-size: 10.5px; }
        .hdr-left-group { gap: 5px; }
        .hdr-quick-strip { gap: 4px; }
        .header-actions.header-actions--pro { gap: 4px; }
        .header-link.hdr-action-btn { width: 29px; height: 29px; }
        .header-toggle.header-toggle--pro,
        .header-link.hdr-pill-btn { width: 30px; height: 31px; }
        .header-toggle.header-toggle--pro { flex-basis: 30px; }
    }

    @media (prefers-reduced-motion: reduce) {
        .admin-header.admin-header--pro *,
        .admin-header.admin-header--pro *::before,
        .admin-header.admin-header--pro *::after {
            transition-duration: .01ms !important;
        }
    }
</style>