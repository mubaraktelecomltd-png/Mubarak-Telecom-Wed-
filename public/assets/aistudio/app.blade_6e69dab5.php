<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="UTF-8">
    <meta http-equiv="X-UA-Compatible" content="IE=edge">

    <meta name="viewport"
          content="width=device-width, initial-scale=1, maximum-scale=5, viewport-fit=cover">

    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="theme-color" content="#102d56">
    <meta name="color-scheme" content="light">

    <meta name="mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">

    <meta name="application-name"
          content="{{ config('app.name', 'Telecom Server Pro') }}">

    <meta name="description"
          content="@yield('meta_description', 'Telecom Server Pro - Smart Telecom Management Platform')">

    @php
        $userFcmRegisterUrl = \Illuminate\Support\Facades\Route::has('user.device.fcm-token.store')
            ? route('user.device.fcm-token.store')
            : url('/user/device/fcm-token');

        $userFcmDeleteUrl = \Illuminate\Support\Facades\Route::has('user.device.fcm-token.destroy')
            ? route('user.device.fcm-token.destroy')
            : url('/user/device/fcm-token');
    @endphp

    <meta name="user-fcm-register-url" content="{{ $userFcmRegisterUrl }}">
    <meta name="user-fcm-delete-url" content="{{ $userFcmDeleteUrl }}">

    <title>
        @yield('title', 'Dashboard') | {{ config('app.name', 'Telecom Server Pro') }}
    </title>

    <!-- Performance Optimization -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link rel="preconnect" href="https://cdnjs.cloudflare.com">
    <link rel="preconnect" href="https://www.gstatic.com" crossorigin>

    <!-- Fonts -->
    <link href="https://fonts.googleapis.com/css2?family=Hind+Siliguri:wght@400;500;600;700;800&family=Inter:wght@400;500;600;700;800&display=swap"
          rel="stylesheet">

    <!-- Font Awesome -->
    <link rel="stylesheet"
          href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">

    <!-- Firebase Public Web Configuration -->
    <script>
        window.TELECOM_FIREBASE_CONFIG = {
            apiKey: @json(config('services.firebase.web_api_key')),
            authDomain: @json(config('services.firebase.web_auth_domain')),
            projectId: @json(config('services.firebase.web_project_id')),
            storageBucket: @json(config('services.firebase.web_storage_bucket')),
            messagingSenderId: @json(config('services.firebase.web_messaging_sender_id')),
            appId: @json(config('services.firebase.web_app_id')),
            vapidKey: @json(config('services.firebase.web_vapid_key'))
        };
    </script>

    <!-- Master Design System -->
    <style>
        :root {
            --primary: #155eef;
            --primary-dark: #102d56;
            --primary-light: #eaf1ff;
            --secondary: #64748b;

            --success: #16a34a;
            --success-light: #dcfce7;

            --danger: #dc2626;
            --danger-light: #fee2e2;

            --warning: #d97706;
            --warning-light: #fef3c7;

            --info: #0284c7;
            --info-light: #e0f2fe;

            --background: #f5f7fb;
            --surface: #ffffff;
            --border: #e5eaf2;

            --text: #172033;
            --text-muted: #64748b;

            --radius-sm: 8px;
            --radius-md: 12px;
            --radius-lg: 18px;
            --radius-xl: 24px;

            --shadow-sm: 0 2px 8px rgba(15, 23, 42, .04);
            --shadow-md: 0 8px 24px rgba(15, 23, 42, .07);

            --header-height: 64px;
            --bottom-nav-height: 68px;
        }

        * {
            box-sizing: border-box;
        }

        html {
            scroll-behavior: smooth;
            -webkit-text-size-adjust: 100%;
        }

        body {
            margin: 0;
            min-height: 100vh;
            background: var(--background);
            color: var(--text);
            font-family: 'Hind Siliguri', 'Inter', sans-serif;
            font-size: 15px;
            line-height: 1.6;
            -webkit-font-smoothing: antialiased;
        }

        button,
        input,
        select,
        textarea {
            font: inherit;
        }

        button,
        a {
            -webkit-tap-highlight-color: transparent;
        }

        a {
            color: var(--primary);
            text-decoration: none;
        }

        img {
            max-width: 100%;
            height: auto;
        }

        /* Application Shell */
        .app-shell {
            min-height: 100vh;
            display: flex;
            flex-direction: column;
            position: relative;
        }

        .app-main {
            width: 100%;
            max-width: 1440px;
            margin: 0 auto;
            padding: 24px;
            flex: 1;
        }

        /* Cards */
        .card,
        .dashboard-card,
        .service-card {
            background: var(--surface);
            border: 1px solid var(--border);
            border-radius: var(--radius-lg);
            box-shadow: var(--shadow-sm);
        }

        .card,
        .dashboard-card {
            padding: 20px;
        }

        /* Buttons */
        .btn,
        button.btn {
            display: inline-flex;
            justify-content: center;
            align-items: center;
            gap: 8px;
            min-height: 42px;
            padding: 9px 18px;
            border: 1px solid transparent;
            border-radius: var(--radius-md);
            background: var(--primary);
            color: #fff;
            font-weight: 600;
            cursor: pointer;
            transition: background .2s ease, transform .2s ease;
        }

        .btn:hover {
            background: #0047d6;
        }

        .btn:active {
            transform: scale(.98);
        }

        .btn-outline {
            color: var(--primary);
            background: #fff;
            border-color: var(--border);
        }

        .btn-success {
            background: var(--success);
        }

        .btn-danger {
            background: var(--danger);
        }

        /* Form Controls */
        /* Standard form controls.
           Radio and checkbox inputs are deliberately excluded so they
           keep their compact native dimensions inside dashboard modals. */
        input:not([type="radio"]):not([type="checkbox"]),
        select,
        textarea {
            width: 100%;
            min-height: 44px;
            padding: 10px 13px;
            color: var(--text);
            background: #fff;
            border: 1px solid var(--border);
            border-radius: var(--radius-md);
            outline: none;
        }

        input:not([type="radio"]):not([type="checkbox"]):focus,
        select:focus,
        textarea:focus {
            border-color: var(--primary);
            box-shadow: 0 0 0 3px rgba(21, 94, 239, .10);
        }

        /* Consistent compact radio and checkbox controls */
        input[type="radio"],
        input[type="checkbox"] {
            width: 18px;
            min-width: 18px;
            height: 18px;
            min-height: 18px;
            padding: 0;
            margin: 0;
            border-radius: 4px;
            accent-color: var(--primary);
            vertical-align: middle;
            flex: 0 0 18px;
        }

        input[type="radio"] {
            border-radius: 50%;
        }

        /* Tables */
        .table-responsive {
            width: 100%;
            overflow-x: auto;
            -webkit-overflow-scrolling: touch;
        }

        table {
            width: 100%;
            border-collapse: collapse;
        }

        th,
        td {
            padding: 12px 14px;
            text-align: left;
            border-bottom: 1px solid var(--border);
        }

        th {
            color: var(--text-muted);
            background: #f8fafc;
            font-weight: 700;
            white-space: nowrap;
        }

        /* Alerts */
        .alert {
            padding: 13px 16px;
            border-radius: var(--radius-md);
            margin-bottom: 16px;
            border: 1px solid var(--border);
        }

        .alert-success {
            background: var(--success-light);
            color: #166534;
        }

        .alert-danger {
            background: var(--danger-light);
            color: #991b1b;
        }

        .alert-warning {
            background: var(--warning-light);
            color: #92400e;
        }

        .alert-info {
            background: var(--info-light);
            color: #075985;
        }

        /* Loading Indicator */
        #appLoadingBar {
            position: fixed;
            top: 0;
            left: 0;
            z-index: 99999;
            width: 0;
            height: 3px;
            opacity: 1;
            background: linear-gradient(90deg, #155eef, #38bdf8);
            transition: width .3s ease, opacity .3s ease;
            pointer-events: none;
        }

        /* Notification Buttons */
        #enableBrowserNotifications,
        #disableBrowserNotifications {
            cursor: pointer;
        }

        /* Responsive Layout */
        @media (max-width: 768px) {
            .app-main {
                padding: 14px;
                padding-bottom: calc(var(--bottom-nav-height) + 24px + env(safe-area-inset-bottom));
            }

            .card,
            .dashboard-card {
                padding: 15px;
                border-radius: var(--radius-md);
            }

            th,
            td {
                padding: 10px;
                font-size: 13px;
            }
        }

        @media (max-width: 480px) {
            body {
                font-size: 14px;
            }

            .app-main {
                padding-left: 12px;
                padding-right: 12px;
            }
        }

        @media (prefers-reduced-motion: reduce) {
            *,
            *::before,
            *::after {
                scroll-behavior: auto !important;
                animation-duration: .01ms !important;
                transition-duration: .01ms !important;
            }
        }
    

        /* Mubarak Telecom user panel shared shell polish */
        body { background: #f4f7fb; }
        .app-shell { min-height: 100dvh; }
        .app-main {
            width: 100%;
            max-width: 1240px;
            padding: 22px clamp(12px, 2.4vw, 28px);
        }
        input[type="radio"], input[type="checkbox"] {
            width: 18px;
            min-width: 18px;
            height: 18px;
            min-height: 18px;
            margin: 0;
            padding: 0;
            accent-color: #1559b7;
            vertical-align: middle;
        }
        input[type="radio"] { border-radius: 50%; }
        input:not([type="radio"]):not([type="checkbox"]),
        select, textarea { box-sizing: border-box; max-width: 100%; }
        :focus-visible { outline: 3px solid rgba(21,89,183,.22); outline-offset: 2px; }
        @media (max-width: 768px) {
            .app-main {
                padding: 12px 10px;
                padding-bottom: calc(var(--bottom-nav-height) + 30px + env(safe-area-inset-bottom));
            }
        }

    </style>

    <!-- Page Specific Styles -->
    @stack('styles')
</head>

<body>
    <!-- Global Loading Indicator -->
    <div id="appLoadingBar" aria-hidden="true"></div>

    <div class="app-shell">
        <!-- Shared User Header -->
        @include('user.partials.header')

        <!-- Main Content -->
        <main class="app-main" id="appMainContent">
            @yield('content')
        </main>

        <!-- Shared Footer -->
        @include('user.partials.footer')

        <!-- Mobile Bottom Navigation -->
        @include('user.partials.bottom-nav')
    </div>

    <!-- Firebase Cloud Messaging SDK -->
    <script defer src="https://www.gstatic.com/firebasejs/10.13.2/firebase-app-compat.js"></script>
    <script defer src="https://www.gstatic.com/firebasejs/10.13.2/firebase-messaging-compat.js"></script>

    <!-- Browser Push Notification Manager -->
    <script defer src="{{ asset('js/firebase-notifications.js') }}?v=3.0.0"></script>

    <!-- User FCM Token Bridge (Session-First: Website & Android WebView) -->
    <script>
        (function () {
            'use strict';

            const registerUrl = document.querySelector('meta[name="user-fcm-register-url"]')?.content || '';
            const deleteUrl = document.querySelector('meta[name="user-fcm-delete-url"]')?.content || '';
            const csrfToken = document.querySelector('meta[name="csrf-token"]')?.content || '';

            const TOKEN_KEY = 'telecom_user_fcm_token';
            const DEVICE_KEY = 'telecom_user_device_id';
            const LAST_SYNC_KEY = 'telecom_user_fcm_last_sync';

            let inflightPromise = null;

            function getDeviceId() {
                try {
                    let id = localStorage.getItem(DEVICE_KEY);
                    if (!id) {
                        id = (window.crypto && typeof crypto.randomUUID === 'function')
                            ? crypto.randomUUID()
                            : 'dev-' + Date.now() + '-' + Math.random().toString(36).slice(2, 10);
                        localStorage.setItem(DEVICE_KEY, id);
                    }
                    return id;
                } catch (_) {
                    return 'dev-fallback';
                }
            }

            function getBearerToken() {
                try {
                    return window.TELECOM_BEARER_TOKEN
                        || localStorage.getItem('api_access_token')
                        || localStorage.getItem('auth_token')
                        || localStorage.getItem('sanctum_token')
                        || '';
                } catch (_) {
                    return window.TELECOM_BEARER_TOKEN || '';
                }
            }

            function buildHeaders(includeBearer = false) {
                const headers = {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                };

                if (csrfToken) {
                    headers['X-CSRF-TOKEN'] = csrfToken;
                }

                if (includeBearer) {
                    const bearer = getBearerToken();
                    if (bearer) {
                        headers['Authorization'] = 'Bearer ' + bearer;
                    }
                }

                return headers;
            }

            function detectPlatform(metaPlatform) {
                if (metaPlatform) {
                    return String(metaPlatform).toLowerCase();
                }

                const ua = navigator.userAgent || '';
                if (/wv|Android.*Version\/[\d.]+/i.test(ua)) return 'android';
                if (/iPhone|iPad|iPod/i.test(ua)) return 'ios';
                return 'web';
            }

            function normalizeBridgeInput(tokenOrObj, meta = {}) {
                if (tokenOrObj && typeof tokenOrObj === 'object') {
                    return {
                        token: String(tokenOrObj.token || tokenOrObj.fcm_token || '').trim(),
                        meta: Object.assign({}, tokenOrObj, meta),
                    };
                }

                return {
                    token: String(tokenOrObj || '').trim(),
                    meta: meta || {},
                };
            }

            async function postToken(token, meta = {}, includeBearer = false) {
                const payload = {
                    token: token,
                    fcm_token: token,
                    platform: detectPlatform(meta.platform),
                    device_id: meta.device_id || getDeviceId(),
                    device_name: meta.device_name || (navigator.userAgent || '').slice(0, 120),
                    app_version: meta.app_version || '1.0.0',
                };

                const res = await fetch(registerUrl, {
                    method: 'POST',
                    credentials: 'same-origin',
                    headers: buildHeaders(includeBearer),
                    body: JSON.stringify(payload),
                });

                return res;
            }

            async function registerToken(tokenOrObj, meta = {}) {
                if (!registerUrl) return false;

                const normalized = normalizeBridgeInput(tokenOrObj, meta);
                const cleanToken = normalized.token;
                const finalMeta = normalized.meta;

                if (cleanToken.length < 20) return false;

                if (inflightPromise) {
                    return inflightPromise;
                }

                inflightPromise = (async () => {
                    try {
                        let res = await postToken(cleanToken, finalMeta, false);

                        // Fallback to Bearer only if session auth returns 401/419 and a token exists
                        if ((res.status === 401 || res.status === 419) && getBearerToken()) {
                            res = await postToken(cleanToken, finalMeta, true);
                        }

                        if (!res.ok) return false;

                        try {
                            localStorage.setItem(TOKEN_KEY, cleanToken);
                            localStorage.setItem(LAST_SYNC_KEY, String(Date.now()));
                        } catch (_) {}

                        return true;
                    } catch (_) {
                        return false;
                    } finally {
                        inflightPromise = null;
                    }
                })();

                return inflightPromise;
            }

            async function unregisterToken(token) {
                const cleanToken = (token || localStorage.getItem(TOKEN_KEY) || '').trim();
                if (!deleteUrl || cleanToken.length < 20) return false;

                try {
                    const res = await fetch(deleteUrl, {
                        method: 'DELETE',
                        credentials: 'same-origin',
                        headers: buildHeaders(false),
                        body: JSON.stringify({ token: cleanToken, fcm_token: cleanToken }),
                    });

                    if (res.ok) {
                        try {
                            localStorage.removeItem(TOKEN_KEY);
                            localStorage.removeItem(LAST_SYNC_KEY);
                        } catch (_) {}
                        return true;
                    }

                    return false;
                } catch (_) {
                    return false;
                }
            }

            async function tryWebSdkFallback() {
                const cfg = window.TELECOM_FIREBASE_CONFIG || {};
                if (!cfg.apiKey || !cfg.projectId || !cfg.messagingSenderId || !cfg.appId) return;
                if (typeof window.firebase === 'undefined' || !firebase.messaging) return;
                if (typeof Notification === 'undefined' || Notification.permission !== 'granted') return;

                try {
                    if (!firebase.apps.length) {
                        firebase.initializeApp({
                            apiKey: cfg.apiKey,
                            authDomain: cfg.authDomain,
                            projectId: cfg.projectId,
                            storageBucket: cfg.storageBucket,
                            messagingSenderId: cfg.messagingSenderId,
                            appId: cfg.appId,
                        });
                    }

                    const messaging = firebase.messaging();
                    const options = cfg.vapidKey ? { vapidKey: cfg.vapidKey } : undefined;
                    const token = await messaging.getToken(options);

                    if (token) {
                        await registerToken(token, { platform: detectPlatform() });
                    }
                } catch (_) {}
            }

            window.TelecomUserFCM = {
                register: registerToken,
                unregister: unregisterToken,
                getStoredToken: () => {
                    try { return localStorage.getItem(TOKEN_KEY) || ''; } catch (_) { return ''; }
                },
                getDeviceId,
                syncNow: tryWebSdkFallback,
            };

            // Android WebView native bridge callbacks
            window.onNativeFcmToken = (token, meta = {}) => registerToken(token, meta);
            window.receiveFcmToken = (token, meta = {}) => registerToken(token, meta);
            window.setFcmToken = (token, meta = {}) => registerToken(token, meta);
            window.onFcmToken = (token, meta = {}) => registerToken(token, meta);

            window.addEventListener('load', () => {
                const saved = window.TelecomUserFCM.getStoredToken();
                const lastSync = Number(localStorage.getItem(LAST_SYNC_KEY) || 0);
                const needsSync = !lastSync || (Date.now() - lastSync) > 6 * 60 * 60 * 1000;

                if (saved && needsSync) {
                    registerToken(saved);
                }

                setTimeout(tryWebSdkFallback, 1500);
            }, { once: true });
        })();
    </script>
 <!-- Global Loading Script -->
    <script>
        (function () {
            'use strict';

            const bar = document.getElementById('appLoadingBar');
            if (!bar) return;

            function finishLoading() {
                bar.style.width = '100%';

                requestAnimationFrame(function () {
                    bar.style.opacity = '0';

                    setTimeout(function () {
                        bar.style.width = '0';
                    }, 350);
                });
            }

            if (document.readyState === 'complete') {
                finishLoading();
            } else {
                bar.style.width = '65%';
                window.addEventListener('load', finishLoading, { once: true });
            }
        })();
    </script>

    <!-- Page Specific Scripts -->
    @stack('scripts')
</body>
</html>
    