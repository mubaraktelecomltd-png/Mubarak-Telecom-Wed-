@once
@php
    $__bnUrl = static function (array $routeNames, string $fallbackPath): string {
        foreach ($routeNames as $routeName) {
            if (\Illuminate\Support\Facades\Route::has($routeName)) {
                return route($routeName);
            }
        }
        return url($fallbackPath);
    };

    $__bnSafeHref = static function (string $href, string $fallback): string {
        $clean = trim($href);
        if ($clean === '') {
            return $fallback;
        }
        if (str_starts_with($clean, '/') && !str_starts_with($clean, '//')) {
            return $clean;
        }
        if (preg_match('#^https?://#i', $clean)) {
            return $clean;
        }
        return $fallback;
    };

    $__bnCurrentPath  = strtolower(trim((string) request()->path(), '/'));
    $__bnCurrentRoute = strtolower((string) (request()->route()?->getName() ?? ''));
    $__bnCurrentUrl   = url()->current();

    $__bnFixedItems = [
        'home' => [
            'label'  => 'Home',
            'icon'   => 'home',
            'url'    => $__bnUrl(['user.dashboard', 'dashboard'], '/user/dashboard'),
            'match'  => ['user/dashboard', 'dashboard', 'user'],
            'routes' => ['user.dashboard', 'dashboard'],
        ],
        'tally' => [
            'label'  => 'টালিখাতা',
            'icon'   => 'tally',
            'url'    => $__bnUrl(['user.tally-khata', 'user.tally.index', 'user.tallykhata'], '/user/tally-khata'),
            'match'  => ['user/tally-khata', 'user/tally'],
            'routes' => ['user.tally-khata', 'user.tally'],
        ],
        'history' => [
            'label'  => 'History',
            'icon'   => 'history',
            'url'    => $__bnUrl(['user.history', 'user.transactions', 'user.reports'], '/user/history'),
            'match'  => ['user/history', 'user/transaction-history', 'user/reports'],
            'routes' => ['user.history', 'user.transactions', 'user.reports'],
        ],
        'profile' => [
            'label'  => 'Profile',
            'icon'   => 'profile',
            'url'    => $__bnUrl(['user.profile', 'user.account', 'user.settings'], '/user/profile'),
            'match'  => ['user/profile', 'user/account', 'user/settings'],
            'routes' => ['user.profile', 'user.account', 'user.settings'],
        ],
    ];

    // Resolve active fixed tab
    $__bnActiveFixed = '';
    foreach ($__bnFixedItems as $__bnKey => $__bnItem) {
        $__matched = false;
        foreach ($__bnItem['match'] as $__bnPath) {
            if (
                $__bnCurrentPath === $__bnPath
                || ($__bnPath !== 'user' && str_starts_with($__bnCurrentPath, $__bnPath . '/'))
            ) {
                $__matched = true;
                break;
            }
        }
        if (!$__matched && $__bnCurrentRoute !== '') {
            foreach ($__bnItem['routes'] as $__bnRoutePrefix) {
                if (
                    $__bnCurrentRoute === $__bnRoutePrefix
                    || str_starts_with($__bnCurrentRoute, $__bnRoutePrefix . '.')
                ) {
                    $__matched = true;
                    break;
                }
            }
        }
        if ($__matched) {
            $__bnActiveFixed = $__bnKey;
            break;
        }
    }

    // Dynamic center service catalog (shown ONLY when that service is opened)
    $__bnCatalog = [
        'send-money' => [
            'label'  => 'Send Money',
            'icon'   => 'send',
            'theme'  => 'indigo',
            'routes' => ['user.send-money', 'user.send_money', 'user.transfer'],
            'paths'  => ['send-money', 'send_money', 'balance-transfer', 'transfer'],
        ],
        'add-money' => [
            'label'  => 'Add Money',
            'icon'   => 'wallet',
            'theme'  => 'blue',
            'routes' => ['user.add-money', 'user.add_money', 'user.deposit'],
            'paths'  => ['add-money', 'add_money', 'deposit', 'recharge-wallet'],
        ],
        'flexiload' => [
            'label'  => 'Flexiload',
            'icon'   => 'phone',
            'theme'  => 'emerald',
            'routes' => ['user.flexiload', 'user.recharge'],
            'paths'  => ['flexiload', 'mobile-recharge', 'recharge'],
        ],
        'drive' => [
            'label'  => 'Drive Pack',
            'icon'   => 'bolt',
            'theme'  => 'violet',
            'routes' => ['user.drive', 'user.drive-pack', 'user.drives'],
            'paths'  => ['drive-pack', 'drive-packs', 'drives', 'drive'],
        ],
        'regular' => [
            'label'  => 'Regular',
            'icon'   => 'sim',
            'theme'  => 'cyan',
            'routes' => ['user.regular', 'user.regular-pack', 'user.offers'],
            'paths'  => ['regular-pack', 'regular-packs', 'internet-pack', 'regular'],
        ],
        'bill-pay' => [
            'label'  => 'Pay Bill',
            'icon'   => 'bill',
            'theme'  => 'amber',
            'routes' => ['user.bill', 'user.bill-pay', 'user.pay-bill'],
            'paths'  => ['pay-bill', 'bill-pay', 'bill'],
        ],
        'cash-out' => [
            'label'  => 'Cash Out',
            'icon'   => 'cashout',
            'theme'  => 'rose',
            'routes' => ['user.cash-out', 'user.withdraw'],
            'paths'  => ['cash-out', 'cashout', 'withdraw'],
        ],
        'bank' => [
            'label'  => 'Bank',
            'icon'   => 'bank',
            'theme'  => 'slate',
            'routes' => ['user.bank', 'user.banking'],
            'paths'  => ['bank-transfer', 'banking', 'bank'],
        ],
        'services' => [
            'label'  => 'Services',
            'icon'   => 'grid',
            'theme'  => 'blue',
            'routes' => ['user.services'],
            'paths'  => ['user/services', 'services'],
        ],
        'referral' => [
            'label'  => 'Referral',
            'icon'   => 'users',
            'theme'  => 'teal',
            'routes' => ['user.referral', 'user.refer'],
            'paths'  => ['referral', 'refer', 'invite'],
        ],
        'commission' => [
            'label'  => 'Bonus',
            'icon'   => 'gift',
            'theme'  => 'emerald',
            'routes' => ['user.commission', 'user.bonus'],
            'paths'  => ['commission', 'bonus', 'cashback'],
        ],
        'notifications' => [
            'label'  => 'Alerts',
            'icon'   => 'bell',
            'theme'  => 'rose',
            'routes' => ['user.notifications', 'user.notice'],
            'paths'  => ['notifications', 'notification', 'notice', 'alerts'],
        ],
        'support' => [
            'label'  => 'Support',
            'icon'   => 'headset',
            'theme'  => 'blue',
            'routes' => ['user.support', 'user.help'],
            'paths'  => ['support', 'help', 'contact'],
        ],
        'pending' => [
            'label'  => 'Pending',
            'icon'   => 'clock',
            'theme'  => 'amber',
            'routes' => ['user.pending'],
            'paths'  => ['pending', 'requests'],
        ],
    ];

    // Resolve dynamic center slot:
    // 1. Explicit $centerNav passed by a view
    // 2. Auto-detect service by route name or URL path (when NOT on the 4 fixed tabs)
    // 3. Fallback title from /user/{slug} so future services still appear cleanly
    $__bnCenter = null;

    if (isset($centerNav) && is_array($centerNav) && !empty($centerNav['label'])) {
        $__bnCenter = [
            'key'   => (string) ($centerNav['key'] ?? 'active'),
            'label' => trim((string) $centerNav['label']),
            'icon'  => (string) ($centerNav['icon'] ?? 'grid'),
            'theme' => (string) ($centerNav['theme'] ?? 'blue'),
            'url'   => $__bnSafeHref((string) ($centerNav['url'] ?? ''), $__bnCurrentUrl),
        ];
    } elseif ($__bnActiveFixed === '') {
        foreach ($__bnCatalog as $__bnCatKey => $__bnMeta) {
            $__catMatched = false;
            foreach ($__bnMeta['routes'] as $__bnPrefix) {
                if (
                    $__bnCurrentRoute !== ''
                    && (
                        $__bnCurrentRoute === $__bnPrefix
                        || str_starts_with($__bnCurrentRoute, $__bnPrefix . '.')
                    )
                ) {
                    $__catMatched = true;
                    break;
                }
            }
            if (!$__catMatched) {
                foreach ($__bnMeta['paths'] as $__bnToken) {
                    if (str_contains($__bnCurrentPath, $__bnToken)) {
                        $__catMatched = true;
                        break;
                    }
                }
            }
            if ($__catMatched) {
                $__bnCenter = [
                    'key'   => $__bnCatKey,
                    'label' => $__bnMeta['label'],
                    'icon'  => $__bnMeta['icon'],
                    'theme' => $__bnMeta['theme'],
                    'url'   => $__bnCurrentUrl,
                ];
                break;
            }
        }

        // Smart fallback for any other /user/<feature> page
        if ($__bnCenter === null && preg_match('#^user/([a-z0-9][a-z0-9\-_]{1,30})#', $__bnCurrentPath, $__bnSlugMatch)) {
            $__bnPrettyLabel = ucwords(str_replace(['-', '_'], ' ', $__bnSlugMatch[1]));
            if (mb_strlen($__bnPrettyLabel) > 12) {
                $__bnPrettyLabel = explode(' ', $__bnPrettyLabel)[0];
            }
            $__bnCenter = [
                'key'   => $__bnSlugMatch[1],
                'label' => $__bnPrettyLabel,
                'icon'  => 'grid',
                'theme' => 'blue',
                'url'   => $__bnCurrentUrl,
            ];
        }
    }

    $__bnSvg = static function (string $name): string {
        return match ($name) {
            'home'    => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.1" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 10.5L12 3l9 7.5"/><path d="M5 9.5V19a1.5 1.5 0 0 0 1.5 1.5H10v-5a2 2 0 0 1 4 0v5h3.5A1.5 1.5 0 0 0 19 19V9.5"/></svg>',
            'tally'   => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.1" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M2 5.5A2.5 2.5 0 0 1 4.5 3H11v17H4.5A2.5 2.5 0 0 0 2 22V5.5z"/><path d="M22 5.5A2.5 2.5 0 0 0 19.5 3H13v17h6.5a2.5 2.5 0 0 1 2.5 2V5.5z"/></svg>',
            'history' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.1" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 12a9 9 0 1 0 3-6.7L3 8"/><path d="M3 3v5h5"/><path d="M12 7v5l3.5 2"/></svg>',
            'profile' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.1" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="8" r="4"/><path d="M4.5 20a7.5 7.5 0 0 1 15 0"/></svg>',
            'send'    => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M22 2L11 13"/><path d="M22 2l-7 20-4-9-9-4 20-7z"/></svg>',
            'wallet'  => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M19 7V5a2 2 0 0 0-2-2H5a2 2 0 0 0 0 4h14a2 2 0 0 1 2 2v8a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V5"/><circle cx="16.5" cy="13" r="1.2" fill="currentColor" stroke="none"/></svg>',
            'phone'   => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="6" y="2.5" width="12" height="19" rx="2.5"/><path d="M12 18h.01"/></svg>',
            'bolt'    => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polygon points="13 2 3 14 12 14 11 22 21 10 12 10 13 2"/></svg>',
            'sim'     => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.1" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M6 3h9l4 4v14a1 1 0 0 1-1 1H6a1 1 0 0 1-1-1V4a1 1 0 0 1 1-1z"/><rect x="8.5" y="11" width="7" height="7" rx="1"/></svg>',
            'bill'    => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.1" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M6 3h12v18l-3-2-3 2-3-2-3 2V3z"/><path d="M9 8h6M9 12h6M9 16h3"/></svg>',
            'cashout' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.1" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="2.5" y="6" width="19" height="12" rx="2.5"/><circle cx="12" cy="12" r="2.8"/></svg>',
            'bank'    => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.1" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 10l9-6 9 6"/><path d="M5 10v8M9.5 10v8M14.5 10v8M19 10v8"/><path d="M3 20h18"/></svg>',
            'users'   => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.1" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M16 20v-1.5a3.5 3.5 0 0 0-3.5-3.5h-5A3.5 3.5 0 0 0 4 18.5V20"/><circle cx="10" cy="8" r="3.5"/><path d="M17.5 8.5a2.8 2.8 0 0 1 0 5.5M20.5 20v-1.5a3.3 3.3 0 0 0-2.5-3.2"/></svg>',
            'gift'    => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.1" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="8" width="18" height="4" rx="1"/><path d="M12 8v13M5 12v8a1 1 0 0 0 1 1h12a1 1 0 0 0 1-1v-8"/></svg>',
            'bell'    => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.1" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M18 8a6 6 0 1 0-12 0c0 7-3 9-3 9h18s-3-2-3-9"/><path d="M13.73 21a2 2 0 0 1-3.46 0"/></svg>',
            'headset' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.1" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 13a8 8 0 0 1 16 0"/><rect x="3" y="12.5" width="3.5" height="6" rx="1.5"/><rect x="17.5" y="12.5" width="3.5" height="6" rx="1.5"/><path d="M19 18.5c0 1.8-2 2.5-5 2.5h-2"/></svg>',
            'clock'   => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.1" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M12 7.5V12l3 2"/></svg>',
            default   => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.1" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="4" y="4" width="6.5" height="6.5" rx="1.5"/><rect x="13.5" y="4" width="6.5" height="6.5" rx="1.5"/><rect x="4" y="13.5" width="6.5" height="6.5" rx="1.5"/><rect x="13.5" y="13.5" width="6.5" height="6.5" rx="1.5"/></svg>',
        };
    };

    $__bnThemes = [
        'blue'    => ['bg' => 'linear-gradient(145deg, #2563eb 0%, #0ea5e9 100%)', 'glow' => 'rgba(14, 165, 233, 0.55)'],
        'indigo'  => ['bg' => 'linear-gradient(145deg, #4f46e5 0%, #2563eb 100%)', 'glow' => 'rgba(79, 70, 229, 0.58)'],
        'emerald' => ['bg' => 'linear-gradient(145deg, #059669 0%, #10b981 100%)', 'glow' => 'rgba(16, 185, 129, 0.55)'],
        'violet'  => ['bg' => 'linear-gradient(145deg, #7c3aed 0%, #2563eb 100%)', 'glow' => 'rgba(124, 58, 237, 0.55)'],
        'cyan'    => ['bg' => 'linear-gradient(145deg, #0284c7 0%, #06b6d4 100%)', 'glow' => 'rgba(6, 182, 212, 0.55)'],
        'amber'   => ['bg' => 'linear-gradient(145deg, #d97706 0%, #f59e0b 100%)', 'glow' => 'rgba(245, 158, 11, 0.52)'],
        'rose'    => ['bg' => 'linear-gradient(145deg, #e11d48 0%, #ec4899 100%)', 'glow' => 'rgba(225, 29, 72, 0.52)'],
        'teal'    => ['bg' => 'linear-gradient(145deg, #0f766e 0%, #14b8a6 100%)', 'glow' => 'rgba(20, 184, 166, 0.52)'],
        'slate'   => ['bg' => 'linear-gradient(145deg, #334155 0%, #4f46e5 100%)', 'glow' => 'rgba(79, 70, 229, 0.50)'],
    ];

    $__bnCenterTheme = $__bnCenter
        ? ($__bnThemes[$__bnCenter['theme']] ?? $__bnThemes['blue'])
        : $__bnThemes['blue'];
@endphp

<style>
    /* ============================================================
       PROFESSIONAL DYNAMIC FLOATING BOTTOM NAVIGATION (ZERO-JUMP)
    ============================================================ */
    body {
        padding-bottom: calc(108px + env(safe-area-inset-bottom));
    }

    .pro-bottom-nav,
    nav.bottom-nav {
        position: fixed !important;
        left: 50% !important;
        right: auto !important;
        bottom: max(10px, env(safe-area-inset-bottom)) !important;
        transform: translateX(-50%) !important;

        width: min(560px, calc(100% - 16px));
        min-height: 68px;
        box-sizing: border-box;
        padding: 6px 6px;
        margin: 0 !important;

        display: grid !important;
        grid-template-columns: repeat(4, minmax(0, 1fr));
        align-items: center;
        gap: 2px;

        background: linear-gradient(
            150deg,
            rgba(9, 14, 34, 0.97) 0%,
            rgba(18, 29, 66, 0.96) 58%,
            rgba(13, 21, 46, 0.98) 100%
        );
        border: 1px solid rgba(147, 197, 253, 0.25) !important;
        border-radius: 26px;

        box-shadow:
            0 20px 44px -8px rgba(8, 15, 36, 0.52),
            0 6px 18px -4px rgba(37, 99, 235, 0.22),
            inset 0 1px 0 rgba(255, 255, 255, 0.14);

        backdrop-filter: saturate(190%) blur(22px);
        -webkit-backdrop-filter: saturate(190%) blur(22px);

        z-index: 1100 !important;
        visibility: visible !important;
        opacity: 1 !important;
        pointer-events: auto !important;
        isolation: isolate;
        overflow: visible;
    }

    /* Extra column room for Bengali "টালিখাতা" so it never clips */
    .pro-bottom-nav.has-center,
    nav.bottom-nav.has-center {
        grid-template-columns: minmax(0, 0.94fr) minmax(0, 1.18fr) minmax(0, 1.08fr) minmax(0, 0.94fr) minmax(0, 0.94fr);
    }

    /* Fixed Navigation Item (No jump on hover/tap/active) */
    .pro-bottom-nav a.nav-item,
    nav.bottom-nav a.nav-item {
        position: relative !important;
        top: 0 !important;
        width: 100%;
        min-width: 0;
        min-height: 54px;
        margin: 0 !important;
        padding: 6px 2px 7px;
        box-sizing: border-box;

        display: flex !important;
        flex-direction: column;
        align-items: center;
        justify-content: center;
        gap: 3px;

        color: #9fb0ca;
        background: transparent;
        border: 0 !important;
        border-radius: 17px;

        text-decoration: none !important;
        text-align: center;
        font-family: 'Hind Siliguri', -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif;
        font-size: 10.5px;
        line-height: 1.18;
        font-weight: 700;
        white-space: nowrap;

        cursor: pointer;
        -webkit-tap-highlight-color: transparent;
        visibility: visible !important;
        opacity: 1 !important;
        transform: none !important;
        transition: color .18s ease, background-color .18s ease, box-shadow .18s ease !important;
    }

    .pro-bottom-nav a.nav-item svg,
    nav.bottom-nav a.nav-item svg {
        display: block;
        width: 21px;
        height: 21px;
        flex-shrink: 0;
        transform: none !important;
    }

    .pro-bottom-nav a.nav-item span,
    nav.bottom-nav a.nav-item span {
        display: block;
        max-width: 100%;
        text-align: center;
        white-space: nowrap;
    }

    /* Active Fixed Tab */
    .pro-bottom-nav a.nav-item.active,
    nav.bottom-nav a.nav-item.active {
        color: #ffffff !important;
        background: linear-gradient(145deg, rgba(37, 99, 235, 0.36) 0%, rgba(14, 165, 233, 0.26) 100%) !important;
        box-shadow: inset 0 0 0 1px rgba(125, 211, 252, 0.42), 0 6px 16px -6px rgba(14, 165, 233, 0.45);
        transform: none !important;
    }

    .pro-bottom-nav a.nav-item.active svg,
    nav.bottom-nav a.nav-item.active svg {
        color: #7dd3fc;
        filter: drop-shadow(0 2px 6px rgba(56, 189, 248, 0.55));
    }

    .pro-bottom-nav a.nav-item.active::after,
    nav.bottom-nav a.nav-item.active::after {
        content: "";
        position: absolute;
        bottom: 3px;
        left: 50%;
        transform: translateX(-50%);
        width: 14px;
        height: 2.5px;
        border-radius: 999px;
        background: linear-gradient(90deg, #38bdf8, #60a5fa);
        box-shadow: 0 0 8px rgba(56, 189, 248, 0.85);
    }

    /* Dynamic Center Raised Slot (Visible ONLY when a service is active) */
    .pro-bottom-nav a.nav-center-active,
    nav.bottom-nav a.nav-center-active {
        position: relative !important;
        top: 0 !important;
        width: 100%;
        min-width: 0;
        min-height: 54px;
        margin: 0 !important;
        padding: 0 2px 4px;
        box-sizing: border-box;

        display: flex !important;
        flex-direction: column;
        align-items: center;
        justify-content: flex-end;

        text-decoration: none !important;
        text-align: center;
        color: #ffffff !important;
        font-family: 'Hind Siliguri', -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif;
        font-size: 10px;
        font-weight: 800;
        line-height: 1.12;
        white-space: nowrap;

        cursor: pointer;
        -webkit-tap-highlight-color: transparent;
        transform: none !important;
        overflow: visible;
    }

    .pro-bottom-nav .nav-center-fab,
    nav.bottom-nav .nav-center-fab {
        width: 52px;
        height: 52px;
        margin-top: -28px;
        margin-bottom: 4px;
        border-radius: 19px;
        display: grid;
        place-items: center;
        color: #ffffff;
        background: var(--bn-center-bg, linear-gradient(145deg, #2563eb 0%, #0ea5e9 100%));
        border: 3px solid rgba(10, 16, 38, 0.97);
        box-shadow:
            0 12px 26px -4px var(--bn-center-glow, rgba(14, 165, 233, 0.55)),
            0 0 0 1px rgba(191, 219, 254, 0.45),
            inset 0 1px 1px rgba(255, 255, 255, 0.48);
        transform: none !important;
    }

    .pro-bottom-nav .nav-center-fab svg,
    nav.bottom-nav .nav-center-fab svg {
        width: 22px;
        height: 22px;
        filter: drop-shadow(0 2px 4px rgba(0, 0, 0, 0.25));
    }

    .pro-bottom-nav a.nav-center-active span,
    nav.bottom-nav a.nav-center-active span {
        display: block;
        max-width: 100%;
        text-align: center;
        overflow: hidden;
        text-overflow: ellipsis;
        color: #f8fafc;
        text-shadow: 0 1px 6px var(--bn-center-glow, rgba(14, 165, 233, 0.45));
    }

    @media (hover: hover) {
        .pro-bottom-nav a.nav-item:not(.active):hover,
        nav.bottom-nav a.nav-item:not(.active):hover {
            color: #ffffff;
            background: rgba(255, 255, 255, 0.08);
            transform: none !important;
        }
    }

    .pro-bottom-nav a.nav-item:active,
    nav.bottom-nav a.nav-item:active,
    .pro-bottom-nav a.nav-item:focus,
    nav.bottom-nav a.nav-item:focus,
    .pro-bottom-nav a.nav-center-active:active,
    nav.bottom-nav a.nav-center-active:active {
        transform: none !important;
        top: 0 !important;
        outline: none;
    }

    .pro-bottom-nav a.nav-item:focus-visible,
    nav.bottom-nav a.nav-item:focus-visible,
    .pro-bottom-nav a.nav-center-active:focus-visible,
    nav.bottom-nav a.nav-center-active:focus-visible {
        outline: 2px solid #7dd3fc;
        outline-offset: -2px;
    }

    /* Compact mobile screens */
    @media (max-width: 380px) {
        .pro-bottom-nav,
        nav.bottom-nav {
            width: calc(100% - 12px);
            min-height: 64px;
            padding: 5px 4px;
            gap: 1px;
            border-radius: 22px;
        }

        .pro-bottom-nav a.nav-item,
        nav.bottom-nav a.nav-item {
            min-height: 50px;
            font-size: 9.8px;
            gap: 2px;
            padding: 5px 1px 6px;
            border-radius: 14px;
        }

        .pro-bottom-nav a.nav-item svg,
        nav.bottom-nav a.nav-item svg {
            width: 19px;
            height: 19px;
        }

        .pro-bottom-nav .nav-center-fab,
        nav.bottom-nav .nav-center-fab {
            width: 48px;
            height: 48px;
            margin-top: -24px;
            border-radius: 17px;
        }

        .pro-bottom-nav a.nav-center-active,
        nav.bottom-nav a.nav-center-active {
            font-size: 9.4px;
        }
    }

    @media (min-width: 768px) {
        .pro-bottom-nav,
        nav.bottom-nav {
            bottom: 16px !important;
        }
        .pro-bottom-nav a.nav-item,
        nav.bottom-nav a.nav-item {
            font-size: 11px;
        }
    }

    @media (prefers-reduced-motion: reduce) {
        .pro-bottom-nav *,
        nav.bottom-nav * {
            transition: none !important;
            animation: none !important;
        }
    }
</style>

<nav
    class="pro-bottom-nav bottom-nav {{ $__bnCenter ? 'has-center' : '' }}"
    id="sharedProBottomNav"
    aria-label="Main navigation"
>
    {{-- Slot 1: Home (Fixed) --}}
    <a
        href="{{ $__bnFixedItems['home']['url'] }}"
        data-nav-key="home"
        class="nav-item {{ $__bnActiveFixed === 'home' ? 'active' : '' }}"
        @if($__bnActiveFixed === 'home') aria-current="page" @endif
        aria-label="Home"
    >
        {!! $__bnSvg('home') !!}
        <span>Home</span>
    </a>

    {{-- Slot 2: Tally Khata (Fixed) --}}
    <a
        href="{{ $__bnFixedItems['tally']['url'] }}"
        data-nav-key="tally"
        class="nav-item {{ $__bnActiveFixed === 'tally' ? 'active' : '' }}"
        @if($__bnActiveFixed === 'tally') aria-current="page" @endif
        aria-label="টালিখাতা"
    >
        {!! $__bnSvg('tally') !!}
        <span>টালিখাতা</span>
    </a>

    {{-- Slot 3: Dynamic Active Service (Shown ONLY when user opens that service) --}}
    @if($__bnCenter)
        <a
            href="{{ $__bnCenter['url'] }}"
            data-nav-key="{{ $__bnCenter['key'] }}"
            class="nav-center-active"
            style="--bn-center-bg: {{ $__bnCenterTheme['bg'] }}; --bn-center-glow: {{ $__bnCenterTheme['glow'] }};"
            aria-current="page"
            aria-label="{{ $__bnCenter['label'] }}"
        >
            <div class="nav-center-fab">
                {!! $__bnSvg($__bnCenter['icon']) !!}
            </div>
            <span>{{ $__bnCenter['label'] }}</span>
        </a>
    @endif

    {{-- Slot 4: History (Fixed) --}}
    <a
        href="{{ $__bnFixedItems['history']['url'] }}"
        data-nav-key="history"
        class="nav-item {{ $__bnActiveFixed === 'history' ? 'active' : '' }}"
        @if($__bnActiveFixed === 'history') aria-current="page" @endif
        aria-label="History"
    >
        {!! $__bnSvg('history') !!}
        <span>History</span>
    </a>

    {{-- Slot 5: Profile (Fixed) --}}
    <a
        href="{{ $__bnFixedItems['profile']['url'] }}"
        data-nav-key="profile"
        class="nav-item {{ $__bnActiveFixed === 'profile' ? 'active' : '' }}"
        @if($__bnActiveFixed === 'profile') aria-current="page" @endif
        aria-label="Profile"
    >
        {!! $__bnSvg('profile') !!}
        <span>Profile</span>
    </a>
</nav>

<script>
(function () {
    'use strict';

    function keepBottomNavVisible() {
        var nav = document.getElementById('sharedProBottomNav');
        if (!nav) return;

        nav.style.setProperty('display', 'grid', 'important');
        nav.style.setProperty('visibility', 'visible', 'important');
        nav.style.setProperty('opacity', '1', 'important');
        nav.style.setProperty('pointer-events', 'auto', 'important');
        nav.style.setProperty('transform', 'translateX(-50%)', 'important');
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', keepBottomNavVisible, { once: true });
    } else {
        keepBottomNavVisible();
    }

    window.addEventListener('pageshow', keepBottomNavVisible);
    window.addEventListener('resize', keepBottomNavVisible);
})();
</script>
@endonce