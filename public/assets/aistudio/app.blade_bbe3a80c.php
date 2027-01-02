<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    @php
        $liveSiteName = '';
        try {
            if (\Illuminate\Support\Facades\Schema::hasTable('site_settings')) {
                if (
                    \Illuminate\Support\Facades\Schema::hasColumn('site_settings', 'setting_key')
                    && \Illuminate\Support\Facades\Schema::hasColumn('site_settings', 'setting_value')
                ) {
                    $liveSiteName = trim((string) \Illuminate\Support\Facades\DB::table('site_settings')
                        ->where('setting_key', 'site_name')
                        ->value('setting_value'));
                } elseif (\Illuminate\Support\Facades\Schema::hasColumn('site_settings', 'site_name')) {
                    $liveSiteName = trim((string) \Illuminate\Support\Facades\DB::table('site_settings')
                        ->orderBy('id', 'asc')
                        ->value('site_name'));
                }
            }
            if ($liveSiteName === '' && \Illuminate\Support\Facades\Schema::hasTable('general_settings')) {
                foreach (['site_name', 'app_name', 'brand_name', 'company_name'] as $col) {
                    if (\Illuminate\Support\Facades\Schema::hasColumn('general_settings', $col)) {
                        $val = trim((string) \Illuminate\Support\Facades\DB::table('general_settings')
                            ->orderBy('id', 'asc')
                            ->value($col));
                        if ($val !== '') {
                            $liveSiteName = $val;
                            break;
                        }
                    }
                }
            }
        } catch (\Throwable $e) {
            $liveSiteName = '';
        }

        if ($liveSiteName === '') {
            $liveSiteName = trim((string) config('app.name', 'Telecom'));
        }

        $userFcmRegisterUrl = \Illuminate\Support\Facades\Route::has('user.device.fcm-token.store')
            ? route('user.device.fcm-token.store')
            : (\Illuminate\Support\Facades\Route::has('user.fcm-token.store')
                ? route('user.fcm-token.store')
                : url('/user/fcm-token'));

        $userFcmDeleteUrl = \Illuminate\Support\Facades\Route::has('user.device.fcm-token.destroy')
            ? route('user.device.fcm-token.destroy')
            : (\Illuminate\Support\Facades\Route::has('user.fcm-token.destroy')
                ? route('user.fcm-token.destroy')
                : url('/user/fcm-token'));
    @endphp

    <meta charset="UTF-8">
    <meta http-equiv="X-UA-Compatible" content="IE=edge">

    <meta name="viewport"
          content="width=device-width, initial-scale=1, maximum-scale=5, viewport-fit=cover">

    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="theme-color" content="#ffffff">
    <meta name="color-scheme" content="light">

    <meta name="mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-status-bar-style" content="default">

    <meta name="application-name" content="{{ $liveSiteName }}">
    <meta property="og:site_name" content="{{ $liveSiteName }}">
    <meta name="description"
          content="@yield('meta_description', $liveSiteName . ' - Smart Telecom Management Platform')">

    <meta name="user-fcm-register-url" content="{{ $userFcmRegisterUrl }}">
    <meta name="user-fcm-delete-url" content="{{ $userFcmDeleteUrl }}">

    <title>@yield('title', 'Dashboard') · {{ $liveSiteName }}</title>

    <!-- Performance Optimization -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link rel="preconnect" href="https://cdnjs.cloudflare.com">
    <link rel="preconnect" href="https://www.gstatic.com" crossorigin>

    <!-- Fonts -->
    <link href="https://fonts.googleapis.com/css2?family=Hind+Siliguri:wght@400;500;600;700;800&family=Poppins:wght@500;600;700;800&display=swap"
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

    <!-- Master Design System (Clean Light Card-Based UI) -->
    <style>
        :root {
            --primary: #1d4ed8;
            --primary-dark: #0f2b5b;
            --primary-light: #eff6ff;
            --accent-pink: #db2777;
            --secondary: #64748b;

            --success: #059669;
            --success-light: #dcfce7;

            --danger: #dc2626;
            --danger-light: #fee2e2;

            --warning: #d97706;
            --warning-light: #fef3c7;

            --info: #0284c7;
            --info-light: #e0f2fe;

            --background: #f3f6fb;
            --surface: #ffffff;
            --border: #e5eaf2;

            --text: #1e293b;
            --text-muted: #64748b;

            --radius-sm: 8px;
            --radius-md: 12px;
            --radius-lg: 18px;
            --radius-xl: 22px;

            --shadow-sm: 0 4px 16px rgba(15, 23, 42, .05);
            --shadow-md: 0 10px 28px rgba(15, 23, 42, .08);

            --header-height: 62px;
            --bottom-nav-height: 68px;
        }

        *, *::before, *::after {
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
            font-family: 'Hind Siliguri', 'Poppins', sans-serif;
            font-size: 15px;
            line-height: 1.55;
            -webkit-font-smoothing: antialiased;
        }

        button, input, select, textarea { font: inherit; }
        button, a { -webkit-tap-highlight-color: transparent; }
        a { color: var(--primary); text-decoration: none; }
        img { max-width: 100%; height: auto; }

        .app-shell {
            min-height: 100dvh;
            display: flex;
            flex-direction: column;
            position: relative;
        }

        .app-main {
            width: 100%;
            max-width: 1200px;
            margin: 0 auto;
            padding: 18px clamp(12px, 2.5vw, 28px);
            flex: 1;
        }

        /* Cards */
        .card, .dashboard-card, .service-card {
            background: var(--surface);
            border: 1px solid var(--border);
            border-radius: var(--radius-xl);
            box-shadow: var(--shadow-sm);
        }
        .card, .dashboard-card { padding: 18px; }

        /* Buttons */
        .btn, button.btn {
            display: inline-flex;
            justify-content: center;
            align-items: center;
            gap: 8px;
            min-height: 44px;
            padding: 10px 18px;
            border: 1px solid transparent;
            border-radius: var(--radius-md);
            background: var(--primary);
            color: #fff;
            font-weight: 700;
            cursor: pointer;
            transition: background .2s ease, transform .15s ease;
        }
        .btn:hover { background: #1e40af; }
        .btn:active { transform: scale(.97); }
        .btn-outline { color: var(--primary); background: #fff; border-color: var(--border); }
        .btn-success { background: var(--success); }
        .btn-danger { background: var(--danger); }

        /* Form Controls (Radio/Checkbox safe) */
        input:not([type="radio"]):not([type="checkbox"]),
        select,
        textarea {
            width: 100%;
            min-height: 44px;
            padding: 10px 13px;
            color: var(--text);
            background: #fff;
            border: 1.5px solid #cbd5e1;
            border-radius: var(--radius-md);
            outline: none;
            max-width: 100%;
        }
        input:not([type="radio"]):not([type="checkbox"]):focus,
        select:focus,
        textarea:focus {
            border-color: var(--primary);
            box-shadow: 0 0 0 3px rgba(29, 78, 216, .12);
        }

        input[type="radio"],
        input[type="checkbox"] {
            width: 20px;
            min-width: 20px;
            height: 20px;
            min-height: 20px;
            padding: 0;
            margin: 0;
            accent-color: #ef4444;
            vertical-align: middle;
            flex: 0 0 20px;
        }
        input[type="radio"] { border-radius: 50%; }

        /* Tables */
        .table-responsive { width: 100%; overflow-x: auto; -webkit-overflow-scrolling: touch; }
        table { width: 100%; border-collapse: collapse; }
        th, td { padding: 12px 14px; text-align: left; border-bottom: 1px solid var(--border); }
        th { color: var(--text-muted); background: #f8fafc; font-weight: 700; white-space: nowrap; }

        /* Alerts */
        .alert { padding: 12px 16px; border-radius: var(--radius-md); margin-bottom: 14px; border: 1px solid var(--border); }
        .alert-success { background: var(--success-light); color: #166534; }
        .alert-danger { background: var(--danger-light); color: #991b1b; }
        .alert-warning { background: var(--warning-light); color: #92400e; }
        .alert-info { background: var(--info-light); color: #075985; }

        /* Loading Bar (শুধু ব্রাউজারে দেখাবে, Android অ্যাপের ভেতরে লুকানো থাকবে) */
        #appLoadingBar {
            position: fixed;
            top: 0; left: 0;
            z-index: 999999;
            width: 0; height: 3px; opacity: 1;
            background: linear-gradient(90deg, #1d4ed8, #38bdf8);
            transition: width .3s ease, opacity .3s ease;
            pointer-events: none;
        }
        .is-native-webview #appLoadingBar { display: none !important; }

        /* Responsive */
        @media (max-width: 768px) {
            .app-main {
                padding: 12px 12px calc(var(--bottom-nav-height) + 28px + env(safe-area-inset-bottom));
            }
            .card, .dashboard-card { padding: 15px; border-radius: 18px; }
            th, td { padding: 10px; font-size: 13px; }
        }
        @media (max-width: 480px) {
            body { font-size: 14px; }
        }
        :focus-visible { outline: 3px solid rgba(29, 78, 216, .24); outline-offset: 2px; }
        @media (prefers-reduced-motion: reduce) {
            *, *::before, *::after {
                scroll-behavior: auto !important;
                animation-duration: .01ms !important;
                transition-duration: .01ms !important;
            }
        }
    </style>

    @stack('styles')
</head>

<body data-site-name="{{ $liveSiteName }}">
    <script>
        (function () {
            try {
                if (window.MubkApp || /; wv\)/i.test(navigator.userAgent || '')) {
                    document.body.classList.add('is-native-webview');
                }
            } catch (_) {}
        })();
    </script>

    <div id="appLoadingBar" aria-hidden="true"></div>

    <div class="app-shell">
        @include('user.partials.header')

        <main class="app-main" id="appMainContent">
            @yield('content')
        </main>

        @include('user.partials.footer')
        @include('user.partials.bottom-nav')
    </div>

    <!-- Firebase Cloud Messaging SDK -->
    <script defer src="https://www.gstatic.com/firebasejs/10.13.2/firebase-app-compat.js"></script>
    <script defer src="https://www.gstatic.com/firebasejs/10.13.2/firebase-messaging-compat.js"></script>

    <!-- Browser Push Notification Manager -->
    <script defer src="{{ asset('js/firebase-notifications.js') }}?v=3.0.0"></script>

    <!-- User FCM Token Bridge -->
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
                if (csrfToken) headers['X-CSRF-TOKEN'] = csrfToken;
                if (includeBearer) {
                    const bearer = getBearerToken();
                    if (bearer) headers['Authorization'] = 'Bearer ' + bearer;
                }
                return headers;
            }

            function detectPlatform(metaPlatform) {
                if (metaPlatform) return String(metaPlatform).toLowerCase();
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
                return { token: String(tokenOrObj || '').trim(), meta: meta || {} };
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
                return await fetch(registerUrl, {
                    method: 'POST',
                    credentials: 'same-origin',
                    headers: buildHeaders(includeBearer),
                    body: JSON.stringify(payload),
                });
            }

            async function registerToken(tokenOrObj, meta = {}) {
                if (!registerUrl) return false;
                const normalized = normalizeBridgeInput(tokenOrObj, meta);
                const cleanToken = normalized.token;
                const finalMeta = normalized.meta;
                if (cleanToken.length < 20) return false;
                if (inflightPromise) return inflightPromise;

                inflightPromise = (async () => {
                    try {
                        let res = await postToken(cleanToken, finalMeta, false);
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
                    if (token) await registerToken(token, { platform: detectPlatform() });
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

            window.onNativeFcmToken = (token, meta = {}) => registerToken(token, meta);
            window.receiveFcmToken = (token, meta = {}) => registerToken(token, meta);
            window.setFcmToken = (token, meta = {}) => registerToken(token, meta);
            window.onFcmToken = (token, meta = {}) => registerToken(token, meta);

            window.addEventListener('load', () => {
                const saved = window.TelecomUserFCM.getStoredToken();
                const lastSync = Number(localStorage.getItem(LAST_SYNC_KEY) || 0);
                const needsSync = !lastSync || (Date.now() - lastSync) > 6 * 60 * 60 * 1000;
                if (saved && needsSync) registerToken(saved);
                setTimeout(tryWebSdkFallback, 1500);
            }, { once: true });
        })();
    </script>

    <!-- Global Loading Script -->
    <script>
        (function () {
            'use strict';
            if (document.body.classList.contains('is-native-webview')) return;
            const bar = document.getElementById('appLoadingBar');
            if (!bar) return;
            function finishLoading() {
                bar.style.width = '100%';
                requestAnimationFrame(function () {
                    bar.style.opacity = '0';
                    setTimeout(function () { bar.style.width = '0'; }, 350);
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

    @stack('scripts')
</body>
</html>