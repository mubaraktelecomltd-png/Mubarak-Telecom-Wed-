@php
    use Illuminate\Support\Facades\DB;
    use Illuminate\Support\Facades\File;
    use Illuminate\Support\Facades\Route;
    use Illuminate\Support\Facades\Schema;
    use Illuminate\Support\Str;

    /*
    |--------------------------------------------------------------------------
    | Helpers
    |--------------------------------------------------------------------------
    */
    $resolvePublicImage = function (?string $raw): ?string {
        $val = trim((string) ($raw ?? ''));
        if ($val === '') {
            return null;
        }
        if (Str::startsWith($val, ['https://', 'http://', 'data:image/'])) {
            return $val;
        }
        $clean = ltrim($val, '/');
        if (Str::startsWith($clean, ['public/', 'uploads/', 'images/', 'assets/'])) {
            $withoutPublic = preg_replace('#^public/#', '', $clean);
            if (File::exists(public_path($withoutPublic))) {
                return asset($withoutPublic);
            }
        }
        $cleanStorage = preg_replace('#^(public/|storage/)#', '', $clean);
        if (File::exists(public_path('storage/' . $cleanStorage))) {
            return asset('storage/' . $cleanStorage);
        }
        if (File::exists(public_path($cleanStorage))) {
            return asset($cleanStorage);
        }
        return url('storage/' . $cleanStorage);
    };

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
        ?? $siteSettings['company_name']
        ?? $siteSettings['app_name']
        ?? config('app.name', 'Mubarak Telecom')
    ));

    $brandTagline = trim((string) (
        $siteSettings['site_tagline']
        ?? $siteSettings['tagline']
        ?? $siteSettings['app_tagline']
        ?? 'Digital Telecom'
    ));

    $brandLogo = trim((string) (
        $siteSettings['site_logo']
        ?? $siteSettings['logo']
        ?? $siteSettings['company_logo']
        ?? $siteSettings['app_logo']
        ?? $siteSettings['header_logo']
        ?? ''
    ));

    $logoUrl = $resolvePublicImage($brandLogo);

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
    | Authenticated User & Safe Notification Count
    |--------------------------------------------------------------------------
    */
    $authUser = auth()->user();
    $userInitial = 'U';
    $userAvatarUrl = null;
    $userLevelLabel = '';
    $unreadNotifications = 0;

    if ($authUser) {
        $rawName = trim((string) (
            $authUser->name
            ?? $authUser->username
            ?? $authUser->phone
            ?? 'U'
        ));

        $userInitial = mb_strtoupper(mb_substr($rawName, 0, 1, 'UTF-8'), 'UTF-8') ?: 'U';

        $rawAvatar = trim((string) (
            $authUser->avatar
            ?? $authUser->profile_photo_path
            ?? $authUser->profile_photo
            ?? $authUser->photo
            ?? $authUser->image
            ?? ''
        ));
        $userAvatarUrl = $resolvePublicImage($rawAvatar);

        if (Schema::hasTable('reseller_levels') && !empty($authUser->reseller_level_id)) {
            try {
                $lvlName = DB::table('reseller_levels')
                    ->where('id', $authUser->reseller_level_id)
                    ->value('name');
                $userLevelLabel = strtoupper(trim((string) ($lvlName ?? '')));
            } catch (\Throwable $e) {}
        }

        // Safely count unread notifications across standard schemas
        try {
            if (Schema::hasTable('notifications')) {
                $q = DB::table('notifications');
                if (Schema::hasColumn('notifications', 'user_id')) {
                    $q->where(function ($sub) use ($authUser) {
                        $sub->where('user_id', $authUser->id)
                            ->orWhereNull('user_id')
                            ->orWhere('user_id', 0);
                    });
                    if (Schema::hasColumn('notifications', 'read_at')) {
                        $q->whereNull('read_at');
                    }
                    if (Schema::hasColumn('notifications', 'is_active')) {
                        $q->where('is_active', 1);
                    } elseif (Schema::hasColumn('notifications', 'status')) {
                        $q->where('status', 1);
                    }
                    $unreadNotifications = (int) $q->count();
                } elseif (Schema::hasColumn('notifications', 'notifiable_id')) {
                    $q->where('notifiable_id', $authUser->id);
                    if (Schema::hasColumn('notifications', 'read_at')) {
                        $q->whereNull('read_at');
                    }
                    $unreadNotifications = (int) $q->count();
                }
            }
        } catch (\Throwable $e) {
            $unreadNotifications = 0;
        }
    }
@endphp

<style>
    /* =====================================================
       PROFESSIONAL USER HEADER (Android WebView Safe)
    ===================================================== */
    :root {
        --pro-header-h: 66px;
    }

    .pro-topbar {
        color-scheme: light only;
        position: fixed !important;
        top: 0 !important;
        left: 0 !important;
        right: 0 !important;
        width: 100% !important;
        z-index: 1050 !important;
        min-height: var(--pro-header-h);
        display: flex !important;
        align-items: center;
        justify-content: space-between;
        gap: 10px;
        padding:
            calc(10px + env(safe-area-inset-top, 0px))
            clamp(12px, 2.8vw, 24px)
            10px;
        color: #ffffff;
        background: linear-gradient(135deg, #071636 0%, #0f2c6b 58%, #155eef 100%);
        border-bottom: 1px solid rgba(147, 197, 253, 0.22);
        box-shadow: 0 8px 24px -6px rgba(7, 22, 54, 0.36);
        box-sizing: border-box;
        font-family: 'Hind Siliguri', system-ui, -apple-system, 'Segoe UI', sans-serif;
    }

    /* Brand */
    .pro-topbar .brand {
        display: inline-flex;
        align-items: center;
        gap: 10px;
        min-width: 0;
        flex: 1 1 auto;
        color: #ffffff;
        text-decoration: none;
    }

    .pro-topbar .brand-mark {
        width: 40px;
        height: 40px;
        min-width: 40px;
        flex-shrink: 0;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        overflow: hidden;
        border-radius: 12px;
        background: rgba(255, 255, 255, 0.14);
        border: 1.5px solid rgba(255, 255, 255, 0.28);
        color: #fde047;
        font-size: 17px;
    }

    .pro-topbar .brand-mark img {
        width: 100%;
        height: 100%;
        display: block;
        object-fit: cover;
    }

    .pro-topbar .brand-meta {
        min-width: 0;
        display: flex;
        flex-direction: column;
    }

    .pro-topbar .brand-text {
        font-size: clamp(14.5px, 1.8vw, 18px);
        font-weight: 700;
        line-height: 1.18;
        letter-spacing: .01em;
        color: #ffffff;
        overflow: hidden;
        white-space: nowrap;
        text-overflow: ellipsis;
    }

    .pro-topbar .brand-sub {
        display: inline-flex;
        align-items: center;
        gap: 4px;
        margin-top: 2px;
        font-size: 10px;
        font-weight: 600;
        letter-spacing: .06em;
        text-transform: uppercase;
        color: #bfdbfe;
        line-height: 1.1;
        white-space: nowrap;
        overflow: hidden;
        text-overflow: ellipsis;
    }

    /* Header Actions */
    .pro-topbar .top-actions {
        display: inline-flex;
        align-items: center;
        justify-content: flex-end;
        gap: 7px;
        flex-shrink: 0;
    }

    .pro-topbar .round-btn {
        position: relative;
        width: 38px;
        height: 38px;
        min-width: 38px;
        flex-shrink: 0;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        border-radius: 50%;
        background: rgba(255, 255, 255, 0.14);
        border: 1px solid rgba(255, 255, 255, 0.24);
        color: #ffffff;
        font-size: 15px;
        text-decoration: none;
        cursor: pointer;
        padding: 0;
        transition: transform .14s ease, background .14s ease;
    }

    .pro-topbar .round-btn:active {
        transform: scale(.93);
        background: rgba(255, 255, 255, 0.26);
    }

    @media (hover: hover) {
        .pro-topbar .round-btn:hover {
            background: rgba(255, 255, 255, 0.24);
        }
    }

    /* Notification Badge */
    .pro-topbar .pro-notification-badge {
        position: absolute;
        top: -4px;
        right: -4px;
        min-width: 18px;
        height: 18px;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        padding: 0 4px;
        border: 1.5px solid #0a1f4d;
        border-radius: 999px;
        background: #e11d48;
        color: #ffffff;
        font-size: 10px;
        font-weight: 700;
        line-height: 1;
    }

    /* Push Enable Button (hidden automatically inside native Android app or once granted) */
    .pro-topbar .pro-push-btn {
        display: none;
        background: rgba(14, 165, 233, 0.26);
        border-color: rgba(125, 211, 252, 0.50);
        color: #e0f2fe;
    }
    .pro-topbar .pro-push-btn.show-push-prompt {
        display: inline-flex;
    }

    /* Profile Pill */
    .pro-topbar .profile-pill {
        width: auto;
        height: 38px;
        padding: 2px 10px 2px 3px;
        border-radius: 999px;
        gap: 6px;
        background: rgba(255, 255, 255, 0.16);
        border: 1px solid rgba(255, 255, 255, 0.30);
        font-size: 12.5px;
        font-weight: 700;
        color: #ffffff;
    }

    .pro-topbar .profile-avatar {
        width: 30px;
        height: 30px;
        min-width: 30px;
        border-radius: 50%;
        background: #ffffff;
        color: #0a1f4d;
        border: 1.5px solid rgba(255, 255, 255, 0.85);
        display: inline-flex;
        align-items: center;
        justify-content: center;
        overflow: hidden;
        font-size: 12px;
        font-weight: 800;
    }

    .pro-topbar .profile-avatar img {
        width: 100%;
        height: 100%;
        object-fit: cover;
        display: block;
    }

    .pro-topbar .profile-meta {
        display: inline-flex;
        align-items: center;
        gap: 4px;
        padding-right: 2px;
    }

    .pro-topbar .profile-meta .fa-crown {
        color: #fde047;
        font-size: 11px;
    }

    .pro-topbar .profile-level {
        font-size: 10.5px;
        font-weight: 700;
        max-width: 72px;
        white-space: nowrap;
        overflow: hidden;
        text-overflow: ellipsis;
    }

    /* Compact Mobile */
    @media (max-width: 480px) {
        .pro-topbar .profile-pill {
            width: 38px;
            padding: 0;
            border-radius: 50%;
            justify-content: center;
        }
        .pro-topbar .profile-avatar {
            width: 34px;
            height: 34px;
            min-width: 34px;
        }
        .pro-topbar .profile-meta {
            display: none;
        }
    }

    @media (max-width: 360px) {
        .pro-topbar {
            gap: 6px;
            padding-left: 10px;
            padding-right: 10px;
        }
        .pro-topbar .top-actions {
            gap: 5px;
        }
        .pro-topbar .round-btn {
            width: 34px;
            height: 34px;
            min-width: 34px;
            font-size: 14px;
        }
        .pro-topbar .brand-mark {
            width: 35px;
            height: 35px;
            min-width: 35px;
        }
        .pro-topbar .brand-text {
            font-size: 13.5px;
        }
        .pro-topbar .brand-sub {
            font-size: 9px;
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
                    onerror="this.style.display='none'; if(this.nextElementSibling) this.nextElementSibling.style.display='inline-flex';"
                >
                <i class="fa-solid fa-tower-broadcast" aria-hidden="true" style="display:none;"></i>
            @else
                <i class="fa-solid fa-tower-broadcast" aria-hidden="true"></i>
            @endif
        </span>

        <span class="brand-meta">
            <span class="brand-text">{{ $brandTitle }}</span>
            <span class="brand-sub">
                <i class="fa-solid fa-circle-check" aria-hidden="true"></i>
                {{ $brandTagline }}
            </span>
        </span>
    </a>

    <!-- Header Actions -->
    <div class="top-actions">
        <!-- Notification Bell -->
        <a
            href="{{ $notificationUrl }}"
            class="round-btn pro-notification-btn"
            id="sharedHeaderNotifBtn"
            aria-label="Notifications"
            title="Notifications"
        >
            <i class="fa-solid fa-bell" aria-hidden="true"></i>
            @if($unreadNotifications > 0)
                <span class="pro-notification-badge" id="sharedHeaderNotifBadge">
                    {{ $unreadNotifications > 99 ? '99+' : $unreadNotifications }}
                </span>
            @endif
        </a>

        <!-- Browser Push Prompt (Only shown in web browsers when permission is not yet decided) -->
        <button
            type="button"
            class="round-btn pro-push-btn"
            id="enableBrowserNotifications"
            aria-label="Enable Browser Notifications"
            title="Enable Browser Notifications"
        >
            <i class="fa-solid fa-bell-concierge" aria-hidden="true"></i>
        </button>

        <!-- Support -->
        <a
            class="round-btn"
            href="{{ $supportUrl }}"
            aria-label="Support"
            title="Support"
        >
            <i class="fa-solid fa-headset" aria-hidden="true"></i>
        </a>

        <!-- User Profile -->
        <a
            class="round-btn profile-pill"
            href="{{ $profileUrl }}"
            aria-label="Profile"
            title="Profile"
        >
            <span class="profile-avatar">
                @if($userAvatarUrl)
                    <img
                        src="{{ $userAvatarUrl }}"
                        alt="{{ $userInitial }}"
                        onerror="this.style.display='none'; if(this.nextElementSibling) this.nextElementSibling.style.display='inline';"
                    >
                    <span style="display:none;">{{ $userInitial }}</span>
                @else
                    <span>{{ $userInitial }}</span>
                @endif
            </span>
            <span class="profile-meta">
                <i class="fa-solid fa-crown" aria-hidden="true"></i>
                <span class="profile-level">{{ $userLevelLabel !== '' ? $userLevelLabel : $userInitial }}</span>
            </span>
        </a>
    </div>
</header>

<script>
(function () {
    'use strict';

    // Show browser push enable button ONLY on web browsers (never inside the native Android app)
    function updatePushButtonVisibility() {
        const pushBtn = document.getElementById('enableBrowserNotifications');
        if (!pushBtn) return;

        const isNativeApp = Boolean(
            window.MubkApp && typeof window.MubkApp.isNativeApp === 'function' && window.MubkApp.isNativeApp()
        );
        if (isNativeApp) {
            pushBtn.classList.remove('show-push-prompt');
            return;
        }

        if (typeof Notification !== 'undefined' && Notification.permission === 'default') {
            pushBtn.classList.add('show-push-prompt');
        } else {
            pushBtn.classList.remove('show-push-prompt');
        }
    }

    // If current page exposes a notification drawer (openNotifModal), open it smoothly
    const notifBtn = document.getElementById('sharedHeaderNotifBtn');
    if (notifBtn) {
        notifBtn.addEventListener('click', function (e) {
            if (typeof window.openNotifModal === 'function') {
                e.preventDefault();
                window.openNotifModal();
            }
        });
    }

    // Keep header cleanly accessible after bfcache restore
    function ensureHeaderReady() {
        const header = document.getElementById('sharedProHeader');
        if (header) {
            header.style.visibility = 'visible';
            header.style.opacity = '1';
        }
        updatePushButtonVisibility();
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', ensureHeaderReady, { once: true });
    } else {
        ensureHeaderReady();
    }

    window.addEventListener('pageshow', ensureHeaderReady);
})();
</script>