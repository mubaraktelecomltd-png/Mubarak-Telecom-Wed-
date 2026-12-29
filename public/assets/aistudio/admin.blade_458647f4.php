<!DOCTYPE html>
<html lang="bn">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="theme-color" content="#078b58">
    <meta name="fcm-register-url" content="{{ Route::has('admin.fcm-tokens.store') ? route('admin.fcm-tokens.store') : url('/admin/fcm-tokens') }}">
    <meta name="fcm-delete-url" content="{{ Route::has('admin.fcm-tokens.destroy') ? route('admin.fcm-tokens.destroy') : url('/admin/fcm-tokens') }}">
    <meta name="fcm-owner-scope" content="admin">
    <title>@yield('title', 'Admin Dashboard') | {{ config('app.name', 'Telecom Server Pro') }}</title>

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Hind+Siliguri:wght@400;500;600;700&family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">

    <style>
        :root {
            color-scheme: light;
            --nav: #141326;
            --nav-soft: #1d1b34;
            --nav-hover: #262342;
            --green: #078b58;
            --green-dark: #056b44;
            --green-glow: rgba(7, 139, 88, 0.16);
            --green-light: #e8f8f0;
            --page: #f2f5f9;
            --surface: #ffffff;
            --text: #1b2234;
            --muted: #6e778c;
            --line: #e4e8f0;
            --danger: #e5484d;
            --success: #078b58;
            --info: #1565c0;
            --shadow: 0 10px 30px rgba(20, 28, 48, 0.06);
            --shadow-sm: 0 4px 14px rgba(20, 28, 48, 0.04);
            --header-height: 68px;
            --sidebar-width: 262px;
            --radius: 14px;
        }

        *, *::before, *::after {
            box-sizing: border-box;
        }

        html {
            min-height: 100%;
            scroll-behavior: smooth;
        }

        body {
            margin: 0;
            min-height: 100vh;
            background:
                radial-gradient(circle at top right, rgba(7, 139, 88, 0.05), transparent 36%),
                var(--page);
            color: var(--text);
            font-family: "Hind Siliguri", "Plus Jakarta Sans", system-ui, -apple-system, BlinkMacSystemFont, "Segoe UI", sans-serif;
            font-size: 14.5px;
            line-height: 1.6;
            -webkit-font-smoothing: antialiased;
            -moz-osx-font-smoothing: grayscale;
        }

        a {
            color: inherit;
            text-decoration: none;
        }

        button, input, select, textarea {
            font-family: inherit;
        }

        button {
            cursor: pointer;
        }

        img {
            max-width: 100%;
        }

        .admin-shell {
            min-height: 100vh;
            display: flex;
            flex-direction: column;
        }

        /* Header compatibility & layout tokens */
        .admin-header:not(.admin-header--pro) {
            height: var(--header-height);
            background: linear-gradient(135deg, var(--green) 0%, var(--green-dark) 100%);
            color: #fff;
            display: flex;
            align-items: center;
            gap: 14px;
            padding: 0 20px;
            position: fixed;
            inset: 0 0 auto 0;
            z-index: 1100;
            box-shadow: 0 6px 22px rgba(5, 107, 68, 0.22);
        }

        .admin-header.admin-header--pro {
            position: fixed;
            inset: 0 0 auto 0;
            height: var(--header-height);
            z-index: 1100;
        }

        .header-spacer {
            flex: 1 1 auto;
        }

        .nav-badge {
            min-width: 18px;
            height: 18px;
            padding: 0 5px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            border-radius: 999px;
            background: var(--danger);
            color: #fff;
            font-size: 10.5px;
            line-height: 1;
            font-weight: 800;
            margin-left: auto;
            flex: 0 0 auto;
        }

        /* Sidebar */
        .admin-sidebar {
            position: fixed;
            top: var(--header-height);
            bottom: 0;
            left: 0;
            width: var(--sidebar-width);
            background: linear-gradient(180deg, var(--nav) 0%, #100f20 100%);
            color: #d8d6e6;
            border-right: 1px solid rgba(255, 255, 255, 0.06);
            overflow-x: hidden;
            overflow-y: auto;
            z-index: 1000;
            transition: transform 0.25s cubic-bezier(0.22, 1, 0.36, 1);
            scrollbar-width: thin;
            scrollbar-color: rgba(255, 255, 255, 0.16) transparent;
        }

        .admin-sidebar::-webkit-scrollbar {
            width: 5px;
        }

        .admin-sidebar::-webkit-scrollbar-thumb {
            background: rgba(255, 255, 255, 0.16);
            border-radius: 999px;
        }

        .admin-profile {
            min-height: 78px;
            padding: 16px 15px;
            border-bottom: 1px solid rgba(255, 255, 255, 0.08);
            background: rgba(255, 255, 255, 0.02);
            display: flex;
            gap: 12px;
            align-items: center;
        }

        .avatar {
            width: 40px;
            height: 40px;
            flex: 0 0 40px;
            border-radius: 12px;
            background: linear-gradient(135deg, #10b981, var(--green-dark));
            box-shadow: 0 6px 16px rgba(16, 185, 129, 0.28);
            display: grid;
            place-items: center;
            color: #fff;
            font-weight: 800;
        }

        .profile-name {
            font-weight: 700;
            color: #ffffff;
            font-size: 14px;
            line-height: 1.25;
        }

        .profile-role {
            font-size: 11.5px;
            color: #58d7a5;
            font-weight: 600;
            margin-top: 2px;
        }

        .side-search {
            padding: 12px 12px 8px;
        }

        .side-search input {
            width: 100%;
            border: 1px solid rgba(255, 255, 255, 0.12);
            background: rgba(255, 255, 255, 0.06);
            color: #fff;
            padding: 9.5px 12px;
            border-radius: 10px;
            outline: 0;
            font-size: 13px;
            transition: border-color 0.2s, box-shadow 0.2s, background 0.2s;
        }

        .side-search input:focus {
            background: rgba(255, 255, 255, 0.09);
            border-color: rgba(16, 185, 129, 0.85);
            box-shadow: 0 0 0 3px rgba(16, 185, 129, 0.15);
        }

        .side-search input::placeholder {
            color: #9895ad;
        }

        .nav-caption {
            padding: 15px 16px 6px;
            color: #87849d;
            font-size: 10.5px;
            font-weight: 800;
            letter-spacing: 0.9px;
            text-transform: uppercase;
        }

        .side-nav {
            list-style: none;
            margin: 0;
            padding: 2px 9px 20px;
        }

        .side-nav li {
            margin: 3px 0;
        }

        .side-nav a,
        .nav-parent {
            width: 100%;
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 8px;
            padding: 10px 12px;
            border: 0;
            border-radius: 10px;
            background: transparent;
            color: #d2cfe0;
            font-size: 13.5px;
            font-weight: 500;
            text-align: left;
            transition: background 0.18s ease, color 0.18s ease, transform 0.15s ease;
        }

        .side-nav a:hover,
        .side-nav a.active,
        .nav-parent:hover,
        .has-submenu.open > .nav-parent {
            background: var(--nav-hover);
            color: #ffffff;
        }

        .side-nav a.active {
            border-left: 3px solid #10b981;
            padding-left: 9px;
            background: linear-gradient(90deg, rgba(16, 185, 129, 0.18), rgba(16, 185, 129, 0.04));
            font-weight: 600;
        }

        .nav-label {
            min-width: 0;
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .nav-icon {
            width: 18px;
            flex: 0 0 18px;
            text-align: center;
            color: #aba7c0;
            transition: color 0.18s ease;
        }

        .side-nav a:hover .nav-icon,
        .side-nav a.active .nav-icon,
        .has-submenu.open > .nav-parent .nav-icon {
            color: #34d399;
        }

        .submenu {
            display: none;
            list-style: none;
            padding: 3px 0 6px 26px;
            margin: 0;
        }

        .has-submenu.open > .submenu {
            display: block;
        }

        .submenu a {
            font-size: 12.5px;
            padding: 8px 11px;
            color: #aeaabd;
            border-radius: 8px;
        }

        .submenu a:hover,
        .submenu a.active {
            color: #ffffff;
            background: rgba(255, 255, 255, 0.05);
        }

        .chevron {
            font-size: 11px;
            color: #9895ad;
            transition: transform 0.2s ease;
        }

        .has-submenu.open .chevron {
            transform: rotate(-90deg);
            color: #34d399;
        }

        /* Main content and page components */
        .admin-main {
            flex: 1 0 auto;
            margin-left: var(--sidebar-width);
            padding: calc(var(--header-height) + 22px) 24px 28px;
            transition: margin 0.25s cubic-bezier(0.22, 1, 0.36, 1);
        }

        .page-heading {
            display: flex;
            flex-wrap: wrap;
            justify-content: space-between;
            align-items: center;
            gap: 14px;
            margin-bottom: 20px;
        }

        .page-heading h1 {
            margin: 0 0 3px;
            color: var(--text);
            font-size: clamp(20px, 2vw, 24px);
            line-height: 1.25;
            font-weight: 800;
        }

        .breadcrumb {
            color: var(--muted);
            font-size: 12.5px;
        }

        .content-card {
            background: var(--surface);
            border: 1px solid var(--line);
            border-radius: var(--radius);
            padding: 20px;
            box-shadow: var(--shadow);
        }

        .placeholder-note {
            padding: 18px;
            border: 1px dashed #cbd5e1;
            border-radius: 12px;
            background: #f8fafc;
            color: #64748b;
        }

        .alert {
            padding: 12px 16px;
            border: 1px solid transparent;
            border-radius: 12px;
            margin-bottom: 16px;
            font-weight: 500;
            box-shadow: var(--shadow-sm);
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .alert-success {
            background: #eaf9f1;
            border-color: #bfead3;
            color: #066d42;
        }

        .alert-danger {
            background: #fff1f2;
            border-color: #fecdd3;
            color: #b42318;
        }

        .alert-info {
            background: #eff6ff;
            border-color: #bfdbfe;
            color: #1d4ed8;
        }

        .admin-footer {
            margin-left: var(--sidebar-width);
            padding: 15px 24px;
            color: var(--muted);
            border-top: 1px solid var(--line);
            font-size: 12.5px;
            background: rgba(255, 255, 255, 0.88);
            backdrop-filter: blur(6px);
            transition: margin 0.25s cubic-bezier(0.22, 1, 0.36, 1);
        }

        /* Sidebar backdrop */
        .sidebar-backdrop {
            display: none;
            position: fixed;
            inset: var(--header-height) 0 0;
            z-index: 950;
            background: rgba(15, 18, 32, 0.48);
            backdrop-filter: blur(2px);
        }

        .sidebar-backdrop.is-visible {
            display: block;
        }

        @media (max-width: 900px) {
            .admin-sidebar {
                transform: translateX(-100%);
                box-shadow: 10px 0 30px rgba(10, 12, 24, 0.28);
            }

            .admin-sidebar.is-open {
                transform: translateX(0);
            }

            .admin-main,
            .admin-footer {
                margin-left: 0;
            }

            .admin-main {
                padding: calc(var(--header-height) + 16px) 14px 22px;
            }

            .content-card {
                padding: 16px;
                border-radius: 12px;
            }

            .admin-footer {
                padding: 13px 14px;
                text-align: center;
            }
        }

        @media (min-width: 901px) {
            body.sidebar-collapsed .admin-sidebar {
                transform: translateX(-100%);
            }

            body.sidebar-collapsed .admin-main,
            body.sidebar-collapsed .admin-footer {
                margin-left: 0;
            }
        }

        @media (prefers-reduced-motion: reduce) {
            *, *::before, *::after {
                scroll-behavior: auto !important;
                transition-duration: 0.01ms !important;
            }
        }
    </style>
    @stack('styles')
</head>
<body>
<div class="admin-shell">
    @include('admin.partials.header')
    @include('admin.partials.sidebar')

    <div class="sidebar-backdrop" id="sidebarBackdrop" aria-hidden="true"></div>

    <main class="admin-main" id="adminMain">
        @if(session('success'))
            <div class="alert alert-success" role="status">{{ session('success') }}</div>
        @endif
        @if(session('error'))
            <div class="alert alert-danger" role="alert">{{ session('error') }}</div>
        @endif
        @if(session('info'))
            <div class="alert alert-info" role="status">{{ session('info') }}</div>
        @endif

        @yield('content')
    </main>

    @include('admin.partials.footer')
</div>

@include('admin.partials.scripts')

<script>
(() => {
    const registerUrl = document.querySelector('meta[name="fcm-register-url"]')?.content || '';
    const deleteUrl = document.querySelector('meta[name="fcm-delete-url"]')?.content || '';
    const csrfToken = document.querySelector('meta[name="csrf-token"]')?.content || '';
    const STORAGE_KEY = 'telecom_fcm_token_admin';
    const DEVICE_KEY = 'telecom_device_id';

    function getDeviceId() {
        let id = localStorage.getItem(DEVICE_KEY);
        if (!id) {
            id = (window.crypto && crypto.randomUUID)
                ? crypto.randomUUID()
                : `adm-${Date.now()}-${Math.random().toString(36).slice(2, 10)}`;
            localStorage.setItem(DEVICE_KEY, id);
        }
        return id;
    }

    function headers() {
        const h = {
            'Content-Type': 'application/json',
            'Accept': 'application/json',
            'X-Requested-With': 'XMLHttpRequest',
        };
        if (csrfToken) h['X-CSRF-TOKEN'] = csrfToken;
        return h;
    }

    async function registerToken(token, meta = {}) {
        if (!registerUrl || typeof token !== 'string') return false;
        const clean = token.trim();
        if (clean.length < 20) return false;

        const payload = {
            token: clean,
            platform: meta.platform || 'android',
            device_id: meta.device_id || getDeviceId(),
            device_name: meta.device_name || navigator.userAgent.slice(0, 100),
            app_version: meta.app_version || '1.0.0',
        };

        try {
            const res = await fetch(registerUrl, {
                method: 'POST',
                credentials: 'same-origin',
                headers: headers(),
                body: JSON.stringify(payload),
            });
            if (!res.ok) return false;
            localStorage.setItem(STORAGE_KEY, clean);
            return true;
        } catch (_) {
            return false;
        }
    }

    async function removeToken(token = null) {
        const target = token || localStorage.getItem(STORAGE_KEY);
        if (!deleteUrl || !target) return false;

        try {
            const res = await fetch(deleteUrl, {
                method: 'DELETE',
                credentials: 'same-origin',
                headers: headers(),
                body: JSON.stringify({ token: target, device_id: getDeviceId() }),
            });
            if (res.ok) localStorage.removeItem(STORAGE_KEY);
            return res.ok;
        } catch (_) {
            return false;
        }
    }

    window.TelecomFCM = {
        register: registerToken,
        remove: removeToken,
        getStoredToken: () => localStorage.getItem(STORAGE_KEY),
        getDeviceId,
    };
    window.onNativeFcmToken = (token, meta = {}) => registerToken(token, meta);

    document.addEventListener('DOMContentLoaded', () => {
        const saved = localStorage.getItem(STORAGE_KEY);
        if (saved) registerToken(saved);
    });
})();
</script>

@stack('scripts')
</body>
</html>
