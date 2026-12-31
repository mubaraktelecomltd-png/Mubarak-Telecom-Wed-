
@php
    $currentPath = trim((string) request()->path(), '/');

    $navItems = [
        [
            'key'   => 'home',
            'label' => 'Home',
            'icon'  => 'fa-solid fa-house',
            'url'   => \Illuminate\Support\Facades\Route::has('user.dashboard')
                ? route('user.dashboard')
                : url('/user/dashboard'),
            'match' => 'user/dashboard',
        ],
        [
            'key'   => 'tally',
            'label' => 'টালিখাতা',
            'icon'  => 'fa-solid fa-book-open',
            'url'   => \Illuminate\Support\Facades\Route::has('user.tally-khata')
                ? route('user.tally-khata')
                : url('/user/tally-khata'),
            'match' => 'user/tally-khata',
        ],
        [
            'key'   => 'services',
            'label' => 'Services',
            'icon'  => 'fa-solid fa-grip',
            'url'   => \Illuminate\Support\Facades\Route::has('user.services')
                ? route('user.services')
                : url('/user/services'),
            'match' => 'user/services',
        ],
        [
            'key'   => 'history',
            'label' => 'History',
            'icon'  => 'fa-solid fa-clock-rotate-left',
            'url'   => \Illuminate\Support\Facades\Route::has('user.history')
                ? route('user.history')
                : url('/user/history'),
            'match' => 'user/history',
        ],
        [
            'key'   => 'profile',
            'label' => 'Profile',
            'icon'  => 'fa-solid fa-user',
            'url'   => \Illuminate\Support\Facades\Route::has('user.profile')
                ? route('user.profile')
                : url('/user/profile'),
            'match' => 'user/profile',
        ],
    ];
@endphp

<style>
    /* =========================================
       PROFESSIONAL MOBILE BOTTOM NAVIGATION
    ========================================= */

    .pro-bottom-nav,
    nav.bottom-nav {
        position: fixed !important;
        left: 50% !important;
        right: auto !important;
        bottom: max(10px, env(safe-area-inset-bottom)) !important;

        transform: translateX(-50%) !important;

        width: min(740px, calc(100% - 20px));
        min-height: 70px;
        box-sizing: border-box;

        padding: 7px 8px;
        margin: 0 !important;

        display: grid !important;
        grid-template-columns: repeat(5, minmax(0, 1fr));
        align-items: center;
        justify-content: stretch;
        gap: 5px;

        background:
            linear-gradient(
                145deg,
                rgba(9, 13, 30, 0.98) 0%,
                rgba(17, 24, 94, 0.98) 60%,
                rgba(23, 37, 84, 0.98) 100%
            );

        border: 1px solid rgba(125, 211, 252, 0.28) !important;
        border-radius: 23px;

        box-shadow:
            0 16px 42px rgba(15, 23, 42, 0.38),
            0 5px 16px rgba(14, 165, 233, 0.16);

        backdrop-filter: saturate(180%) blur(20px);
        -webkit-backdrop-filter: saturate(180%) blur(20px);

        z-index: 1100 !important;

        visibility: visible !important;
        opacity: 1 !important;
        pointer-events: auto !important;

        isolation: isolate;
    }

    /* Navigation item */

    .pro-bottom-nav a.nav-item,
    nav.bottom-nav a.nav-item {
        position: relative !important;
        top: 0 !important;

        width: 100%;
        min-width: 0;
        min-height: 54px;

        margin: 0 !important;
        padding: 6px 2px;

        box-sizing: border-box;

        display: flex !important;
        flex-direction: column;
        align-items: center;
        justify-content: center;

        gap: 4px;

        color: #a5b4cc;
        background: transparent;

        border: 0 !important;
        border-radius: 16px;

        text-decoration: none !important;
        text-align: center;

        font-size: 10.5px;
        line-height: 1.2;
        font-weight: 700;

        white-space: nowrap;

        cursor: pointer;
        -webkit-tap-highlight-color: transparent;

        visibility: visible !important;
        opacity: 1 !important;

        /* No movement on tap, hover or active */
        transform: none !important;
        transition: color .18s ease, background-color .18s ease,
                    box-shadow .18s ease !important;
    }

    /* Icons */

    .pro-bottom-nav a.nav-item i,
    nav.bottom-nav a.nav-item i {
        display: block;
        margin: 0;
        padding: 0;

        font-size: 19px;
        line-height: 1;

        transform: none !important;
        transition: none !important;
    }

    /* Active navigation */

    .pro-bottom-nav a.nav-item.active,
    nav.bottom-nav a.nav-item.active {
        color: #ffffff !important;

        background: linear-gradient(
            145deg,
            #2563eb 0%,
            #0284c7 100%
        ) !important;

        box-shadow:
            0 7px 18px rgba(2, 132, 199, 0.35),
            inset 0 1px 1px rgba(255, 255, 255, 0.30);

        transform: none !important;
    }

    .pro-bottom-nav a.nav-item.active i,
    nav.bottom-nav a.nav-item.active i {
        transform: none !important;
    }

    /* Hover effect without movement */

    @media (hover: hover) {
        .pro-bottom-nav a.nav-item:not(.active):hover,
        nav.bottom-nav a.nav-item:not(.active):hover {
            color: #ffffff;
            background: rgba(255, 255, 255, 0.09);
            transform: none !important;
        }
    }

    /* Tap effect: absolutely no jumping */

    .pro-bottom-nav a.nav-item:active,
    nav.bottom-nav a.nav-item:active,
    .pro-bottom-nav a.nav-item:focus,
    nav.bottom-nav a.nav-item:focus {
        transform: none !important;
        top: 0 !important;
        outline: none;
    }

    .pro-bottom-nav a.nav-item:focus-visible,
    nav.bottom-nav a.nav-item:focus-visible {
        outline: 2px solid #7dd3fc;
        outline-offset: -2px;
    }

    /* Small mobile screens */

    @media (max-width: 380px) {
        .pro-bottom-nav,
        nav.bottom-nav {
            width: calc(100% - 14px);
            min-height: 66px;
            padding: 5px;
            gap: 2px;
            border-radius: 20px;
        }

        .pro-bottom-nav a.nav-item,
        nav.bottom-nav a.nav-item {
            min-height: 52px;
            font-size: 9.5px;
            gap: 3px;
            border-radius: 14px;
        }

        .pro-bottom-nav a.nav-item i,
        nav.bottom-nav a.nav-item i {
            font-size: 17px;
        }
    }

    /* Larger screens */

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

    /* Respect reduced motion */

    @media (prefers-reduced-motion: reduce) {
        .pro-bottom-nav *,
        nav.bottom-nav * {
            transition: none !important;
            animation: none !important;
        }
    }
</style>

<nav
    class="pro-bottom-nav bottom-nav"
    id="sharedProBottomNav"
    aria-label="Main navigation"
>
    @foreach($navItems as $item)
        @php
            $matchPath = trim((string) $item['match'], '/');

            // Exact path or child path matching.
            // Prevents incorrect active menu selection.
            $isActive = $currentPath === $matchPath
                || str_starts_with($currentPath, $matchPath . '/');
        @endphp

        <a
            href="{{ $item['url'] }}"
            data-nav-key="{{ $item['key'] }}"
            class="nav-item {{ $isActive ? 'active' : '' }}"
            @if($isActive)
                aria-current="page"
            @endif
        >
            <i
                class="{{ $item['icon'] }}"
                aria-hidden="true"
            ></i>

            <span>{{ $item['label'] }}</span>
        </a>
    @endforeach
</nav>

<script>
(function () {
    'use strict';

    function keepBottomNavVisible() {
        const nav = document.getElementById('sharedProBottomNav');

        if (!nav) {
            return;
        }

        nav.style.setProperty('display', 'grid', 'important');
        nav.style.setProperty('visibility', 'visible', 'important');
        nav.style.setProperty('opacity', '1', 'important');
        nav.style.setProperty('pointer-events', 'auto', 'important');

        // Keep the navigation fixed without changing its position.
        nav.style.setProperty(
            'transform',
            'translateX(-50%)',
            'important'
        );
    }

    if (document.readyState === 'loading') {
        document.addEventListener(
            'DOMContentLoaded',
            keepBottomNavVisible,
            { once: true }
        );
    } else {
        keepBottomNavVisible();
    }

    window.addEventListener('pageshow', keepBottomNavVisible);
    window.addEventListener('resize', keepBottomNavVisible);
})();
</script>
