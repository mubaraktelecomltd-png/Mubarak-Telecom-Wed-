
@php
    use Illuminate\Support\Facades\DB;
    use Illuminate\Support\Facades\Schema;
    use Illuminate\Support\Facades\Route;

    /*
    |--------------------------------------------------------------------------
    | Website Branding
    |--------------------------------------------------------------------------
    */

    $siteSettings = Schema::hasTable('site_settings')
        ? DB::table('site_settings')->pluck('setting_value', 'setting_key')
        : collect();

    $brandTitle = trim((string) (
        $siteSettings['site_name']
        ?? config('app.name', 'Telecom Server Pro')
    ));

    $brandLogo = trim((string) (
        $siteSettings['site_logo']
        ?? $siteSettings['logo']
        ?? ''
    ));

    $logoUrl = null;

    if ($brandLogo !== '') {
        $logoUrl = preg_match('/^https?:\/\//i', $brandLogo)
            ? $brandLogo
            : asset(ltrim($brandLogo, '/'));
    }

    /*
    |--------------------------------------------------------------------------
    | Navigation URLs
    |--------------------------------------------------------------------------
    */

    $dashboardUrl = Route::has('user.dashboard')
        ? route('user.dashboard')
        : url('/user/dashboard');

    $supportUrl = Route::has('user.support')
        ? route('user.support')
        : url('/user/support');

    $profileUrl = Route::has('user.profile')
        ? route('user.profile')
        : url('/user/profile');

    $notificationUrl = Route::has('user.notifications.index')
        ? route('user.notifications.index')
        : url('/user/notifications');

    /*
    |--------------------------------------------------------------------------
    | Authenticated User
    |--------------------------------------------------------------------------
    */

    $authUser = auth()->user();

    $userInitial = 'U';
    $unreadNotifications = 0;

    if ($authUser) {
        $rawName = trim((string) (
            $authUser->name
            ?? $authUser->username
            ?? $authUser->phone
            ?? 'U'
        ));

        $userInitial = mb_strtoupper(
            mb_substr($rawName, 0, 1, 'UTF-8'),
            'UTF-8'
        ) ?: 'U';

        /*
         * Count unread notifications safely.
         */
        if (
            Schema::hasTable('notifications')
            && Schema::hasColumn('notifications', 'user_id')
            && Schema::hasColumn('notifications', 'read_at')
        ) {
            $unreadNotifications = DB::table('notifications')
                ->where('user_id', $authUser->id)
                ->whereNull('read_at')
                ->count();
        }
    }
@endphp

<style>
    /* =====================================================
       PROFESSIONAL USER HEADER
    ===================================================== */

    .pro-topbar {
        position: fixed !important;
        top: 0 !important;
        left: 0 !important;
        right: 0 !important;
        width: 100% !important;
        z-index: 1050 !important;

        min-height: 66px;

        display: flex !important;
        align-items: center;
        justify-content: space-between;

        gap: 10px;

        padding:
            calc(10px + env(safe-area-inset-top))
            clamp(12px, 2.8vw, 28px)
            10px;

        color: #fff;

        background:
            linear-gradient(
                135deg,
                rgba(9, 13, 30, .98) 0%,
                rgba(17, 24, 94, .97) 55%,
                rgba(29, 78, 216, .96) 100%
            );

        backdrop-filter: saturate(190%) blur(20px);
        -webkit-backdrop-filter: saturate(190%) blur(20px);

        border-bottom: 1px solid rgba(147, 197, 253, .22);

        box-shadow:
            0 12px 32px -6px rgba(15, 23, 42, .36);

        visibility: visible !important;
        opacity: 1 !important;
        transform: none !important;
    }

    /* Brand */

    .pro-topbar .brand {
        display: inline-flex;
        align-items: center;
        gap: 10px;

        min-width: 0;

        color: #fff;
        text-decoration: none;

        font-size: clamp(14px, 1.65vw, 18px);
        font-weight: 800;
        letter-spacing: .01em;
    }

    .pro-topbar .brand-mark {
        width: 40px;
        height: 40px;

        flex-shrink: 0;

        display: inline-flex;
        align-items: center;
        justify-content: center;

        overflow: hidden;

        border-radius: 13px;

        background:
            linear-gradient(
                145deg,
                #38bdf8,
                #2563eb 60%,
                #1e3a8a
            );

        border: 1px solid rgba(255,255,255,.35);

        color: #fff;
        font-size: 17px;

        box-shadow:
            0 8px 18px -6px rgba(14,165,233,.6),
            inset 0 1px 1px rgba(255,255,255,.45);
    }

    .pro-topbar .brand-mark img {
        width: 100%;
        height: 100%;
        display: block;
        object-fit: cover;
    }

    .pro-topbar .brand-text {
        overflow: hidden;
        white-space: nowrap;
        text-overflow: ellipsis;
    }

    /* Header Actions */

    .pro-topbar .top-actions {
        display: inline-flex;
        align-items: center;
        justify-content: flex-end;
        gap: 8px;
        flex-shrink: 0;
    }

    /* Common Buttons */

    .pro-topbar .round-btn {
        position: relative;

        width: 40px;
        height: 40px;

        flex-shrink: 0;

        display: inline-flex;
        align-items: center;
        justify-content: center;

        border-radius: 13px;

        background: rgba(255,255,255,.11);
        border: 1px solid rgba(147,197,253,.28);

        color: #fff;
        font-size: 15px;

        cursor: pointer;

        transition:
            transform .16s ease,
            background .16s ease,
            box-shadow .16s ease;
    }

    .pro-topbar .round-btn:hover {
        background: rgba(255,255,255,.22);
        transform: translateY(-1px);

        box-shadow:
            0 6px 16px rgba(14,165,233,.25);
    }

    .pro-topbar .round-btn:active {
        transform: scale(.94);
    }

    /* Notification Badge */

    .pro-notification-badge {
        position: absolute;
        top: -5px;
        right: -5px;

        min-width: 19px;
        height: 19px;

        display: flex;
        align-items: center;
        justify-content: center;

        padding: 0 5px;

        border: 2px solid #101d50;
        border-radius: 20px;

        background: #ef4444;
        color: #fff;

        font-family: Inter, sans-serif;
        font-size: 9px;
        font-weight: 800;
        line-height: 1;
    }

    /* Notification Button */

    .pro-notification-btn {
        text-decoration: none;
    }

    /* Push Enable Button */

    .pro-push-btn {
        background: rgba(14,165,233,.22) !important;
        border-color: rgba(125,211,252,.48) !important;
    }

    .pro-push-btn i {
        color: #bae6fd;
    }

    /* Profile */

    .pro-topbar .profile-pill {
        width: auto;
        padding: 0 11px;
        gap: 7px;

        background:
            linear-gradient(
                135deg,
                rgba(37,99,235,.55),
                rgba(14,165,233,.35)
            );

        border-color: rgba(125,211,252,.45);

        font-size: 13px;
        font-weight: 800;
    }

    .pro-topbar .profile-pill .fa-crown {
        color: #fde68a;
    }

    /* Mobile */

    @media (max-width: 380px) {
        .pro-topbar {
            gap: 6px;
            padding-left: 9px;
            padding-right: 9px;
        }

        .pro-topbar .top-actions {
            gap: 5px;
        }

        .pro-topbar .round-btn {
            width: 35px;
            height: 35px;
            border-radius: 11px;
        }

        .pro-topbar .brand {
            gap: 7px;
            font-size: 13px;
        }

        .pro-topbar .brand-mark {
            width: 35px;
            height: 35px;
        }
    }
</style>

<header class="pro-topbar topbar" id="sharedProHeader">

    <!-- Website Branding -->
    <a href="{{ $dashboardUrl }}"
       class="brand"
       aria-label="{{ $brandTitle }} Dashboard">

        <span class="brand-mark">

            @if($logoUrl)
                <img
                    src="{{ $logoUrl }}"
                    alt="{{ $brandTitle }}"
                    loading="eager"
                >
            @else
                <i class="fa-solid fa-sim-card"
                   aria-hidden="true"></i>
            @endif

        </span>

        <span class="brand-text">
            {{ $brandTitle }}
        </span>

    </a>

    <!-- Header Actions -->
    <div class="top-actions">

        <!-- Notification Bell -->
        <a
            href="{{ $notificationUrl }}"
            class="round-btn pro-notification-btn"
            aria-label="Notifications"
            title="Notifications"
        >
            <i class="fa-regular fa-bell"
               aria-hidden="true"></i>

            @if($unreadNotifications > 0)
                <span class="pro-notification-badge">
                    {{ $unreadNotifications > 99 ? '99+' : $unreadNotifications }}
                </span>
            @endif
        </a>

        <!-- Enable Browser Push -->
        <button
            type="button"
            class="round-btn pro-push-btn"
            id="enableBrowserNotifications"
            aria-label="Enable Browser Notifications"
            title="Enable Notifications"
        >
            <i class="fa-solid fa-bell" aria-hidden="true"></i>
        </button>

        <!-- Support -->
        <a
            class="round-btn"
            href="{{ $supportUrl }}"
            aria-label="Support"
            title="Support"
        >
            <i class="fa-regular fa-comment-dots"
               aria-hidden="true"></i>
        </a>

        <!-- User Profile -->
        <a
            class="round-btn profile-pill"
            href="{{ $profileUrl }}"
            aria-label="Profile"
            title="Profile"
        >
            <i class="fa-solid fa-crown"
               aria-hidden="true"></i>

            <span>{{ $userInitial }}</span>
        </a>

    </div>

</header>

<script>
(function () {
    'use strict';

    function keepHeaderVisible() {
        const header = document.getElementById('sharedProHeader');

        if (!header) return;

        header.style.display = 'flex';
        header.style.visibility = 'visible';
        header.style.opacity = '1';
        header.style.transform = 'none';
    }

    if (document.readyState === 'loading') {
        document.addEventListener(
            'DOMContentLoaded',
            keepHeaderVisible,
            { once: true }
        );
    } else {
        keepHeaderVisible();
    }

    window.addEventListener('pageshow', keepHeaderVisible);

    window.addEventListener(
        'scroll',
        keepHeaderVisible,
        { passive: true }
    );

})();
</script>
