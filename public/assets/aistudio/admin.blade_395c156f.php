@php
    $admLiveEndpoint = \Illuminate\Support\Facades\Route::has('admin.pending.live-summary')
        ? route('admin.pending.live-summary')
        : url('/admin/pending-requests/live-summary');

    $admAllPendingUrl = \Illuminate\Support\Facades\Route::has('admin.pending.all')
        ? route('admin.pending.all')
        : url('/admin/pending-requests');

    $admLivePayload = is_array($adminLiveSummary ?? null) ? $adminLiveSummary : [];
    $admPayloadTotal = (int) ($admLivePayload['total'] ?? ($admLivePayload['counts']['all'] ?? 0));

    if ((empty($admLivePayload) || $admPayloadTotal === 0)
        && class_exists(\App\Http\Controllers\Admin\AdminLiveStatsController::class)) {
        try {
            $admFetched = \App\Http\Controllers\Admin\AdminLiveStatsController::buildSummary();
            if (is_array($admFetched) && !empty($admFetched)) {
                $admLivePayload = $admFetched;
            }
        } catch (\Throwable) {
            // Keep safe fallback if summary controller cannot execute
        }
    }

    if (empty($admLivePayload)) {
        $admLivePayload = [
            'counts'     => [],
            'total'      => 0,
            'latest_key' => '',
            'latest'     => [],
        ];
    }

    $admInitialCounts = is_array($admLivePayload['counts'] ?? null) ? $admLivePayload['counts'] : [];
    $admInitialTotal  = max(
        (int) ($admLivePayload['total'] ?? 0),
        (int) ($admInitialCounts['all'] ?? ($admInitialCounts['total'] ?? 0))
    );
    $admLivePayload['total'] = $admInitialTotal;

    $admDbUnread = (int) ($unreadNotificationCount ?? $unreadNotificationsCount ?? 0);
    $admInitialTitlePrefix = $admInitialTotal > 0 ? '(' . $admInitialTotal . ') ' : '';
@endphp
<!DOCTYPE html>
<html lang="bn">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="theme-color" content="#065f46">
    <meta name="fcm-register-url" content="{{ Route::has('admin.fcm-tokens.store') ? route('admin.fcm-tokens.store') : url('/admin/fcm-tokens') }}">
    <meta name="fcm-delete-url" content="{{ Route::has('admin.fcm-tokens.destroy') ? route('admin.fcm-tokens.destroy') : url('/admin/fcm-tokens') }}">
    <meta name="fcm-owner-scope" content="admin">
    <title>{{ $admInitialTitlePrefix }}@yield('title', 'Admin Dashboard') | {{ config('app.name', 'Telecom Server Pro') }}</title>

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Hind+Siliguri:wght@400;500;600;700&family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">

    <style>
        :root {
            color-scheme: light;
            --nav: #0b1120;
            --nav-soft: #111827;
            --nav-hover: #1e293b;
            --green: #047857;
            --green-dark: #065f46;
            --green-glow: rgba(4, 120, 87, 0.16);
            --green-light: #ecfdf5;
            --page: #f1f5f9;
            --surface: #ffffff;
            --text: #0f172a;
            --muted: #64748b;
            --line: #e2e8f0;
            --danger: #ef4444;
            --success: #059669;
            --info: #2563eb;
            --shadow: 0 12px 32px rgba(15, 23, 42, 0.06);
            --shadow-sm: 0 4px 14px rgba(15, 23, 42, 0.05);
            --header-height: 68px;
            --sidebar-width: 280px;
            --radius: 16px;
        }

        @media (max-width: 768px) {
            :root {
                --header-height: 62px;
            }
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
                radial-gradient(circle at top right, rgba(16, 185, 129, 0.06), transparent 34%),
                radial-gradient(circle at bottom left, rgba(37, 99, 235, 0.04), transparent 36%),
                var(--page);
            color: var(--text);
            font-family: "Hind Siliguri", "Plus Jakarta Sans", system-ui, -apple-system, BlinkMacSystemFont, "Segoe UI", sans-serif;
            font-size: 14.5px;
            line-height: 1.6;
            -webkit-font-smoothing: antialiased;
            -moz-osx-font-smoothing: grayscale;
        }

        body.sidebar-open-mobile {
            overflow: hidden;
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

        /* Header compatibility */
        .admin-header.admin-header--pro,
        .admin-header:not(.admin-header--pro) {
            position: fixed;
            inset: 0 0 auto 0;
            height: var(--header-height);
            z-index: 1100;
        }

        .admin-header:not(.admin-header--pro) {
            background: linear-gradient(135deg, var(--green) 0%, var(--green-dark) 100%);
            color: #fff;
            display: flex;
            align-items: center;
            gap: 14px;
            padding: 0 20px;
            box-shadow: 0 6px 22px rgba(6, 95, 70, 0.22);
        }

        .header-spacer { flex: 1 1 auto; }

        /* Fallback live badge styles (for any un-upgraded sidebar link) */
        .adm-live-badge {
            margin-left: auto;
            min-width: 22px;
            height: 20px;
            padding: 0 6px;
            border-radius: 999px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            font-family: "Plus Jakarta Sans", sans-serif;
            font-size: 10.5px;
            font-weight: 800;
            line-height: 1;
            font-variant-numeric: tabular-nums;
            background: rgba(148, 163, 184, 0.16);
            color: #94a3b8;
            flex: 0 0 auto;
            transition: background 0.18s ease, color 0.18s ease, transform 0.18s ease;
        }

        .adm-live-badge.has-count {
            background: linear-gradient(135deg, #ef4444, #dc2626);
            color: #ffffff;
            box-shadow: 0 2px 10px rgba(239, 68, 68, 0.45);
        }

        .adm-live-badge.pulse {
            animation: admBadgePop 0.36s ease;
        }

        @keyframes admBadgePop {
            0%   { transform: scale(1); }
            45%  { transform: scale(1.22); }
            100% { transform: scale(1); }
        }

        /* Sidebar positioning */
        .admin-sidebar {
            position: fixed;
            top: var(--header-height);
            bottom: 0;
            left: 0;
            width: var(--sidebar-width);
            z-index: 1000;
            transition: transform 0.25s cubic-bezier(0.22, 1, 0.36, 1);
        }

        .admin-sidebar:not(.admin-sidebar--pro) {
            background: linear-gradient(180deg, var(--nav) 0%, #090e1a 100%);
            color: #d8d6e6;
            border-right: 1px solid rgba(255, 255, 255, 0.06);
            overflow-x: hidden;
            overflow-y: auto;
        }

        /* Main content */
        .admin-main {
            flex: 1 0 auto;
            margin-left: var(--sidebar-width);
            padding: calc(var(--header-height) + 22px) 24px 30px;
            transition: margin 0.25s cubic-bezier(0.22, 1, 0.36, 1);
            min-width: 0;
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

        /* Modern Single Flash Alerts */
        .alert {
            padding: 12px 14px 12px 15px;
            border: 1px solid transparent;
            border-radius: 14px;
            margin-bottom: 16px;
            font-weight: 600;
            font-size: 13.5px;
            box-shadow: var(--shadow-sm);
            display: flex;
            align-items: center;
            gap: 10px;
            animation: admAlertIn 0.22s ease;
            transition: opacity 0.25s ease, transform 0.25s ease;
        }

        @keyframes admAlertIn {
            from { opacity: 0; transform: translateY(-6px); }
            to   { opacity: 1; transform: translateY(0); }
        }

        .alert.is-dismissing {
            opacity: 0;
            transform: translateY(-6px);
        }

        .alert-icon {
            width: 19px;
            height: 19px;
            flex-shrink: 0;
        }

        .alert-text {
            flex: 1 1 auto;
            min-width: 0;
        }

        .alert-close {
            width: 28px;
            height: 28px;
            border: 0;
            border-radius: 8px;
            background: rgba(15, 23, 42, 0.06);
            color: currentColor;
            font-size: 17px;
            line-height: 1;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            flex-shrink: 0;
        }

        .alert-close:hover { background: rgba(15, 23, 42, 0.12); }

        .alert-success {
            background: #ecfdf5;
            border-color: #a7f3d0;
            color: #065f46;
        }

        .alert-danger {
            background: #fef2f2;
            border-color: #fecaca;
            color: #991b1b;
        }

        .alert-info {
            background: #eff6ff;
            border-color: #bfdbfe;
            color: #1e40af;
        }

        /* Live Notification Toast */
        .adm-toast-wrap {
            position: fixed;
            top: calc(var(--header-height) + 12px);
            right: 14px;
            z-index: 9999;
            display: flex;
            flex-direction: column;
            gap: 10px;
            width: min(355px, calc(100vw - 24px));
            pointer-events: none;
        }

        .adm-toast {
            pointer-events: auto;
            position: relative;
            overflow: hidden;
            display: flex;
            align-items: flex-start;
            gap: 11px;
            padding: 13px 14px 15px;
            border-radius: 16px;
            background: linear-gradient(135deg, #0f172a 0%, #111f36 100%);
            color: #f8fafc;
            border: 1px solid rgba(52, 211, 153, 0.36);
            box-shadow: 0 20px 44px rgba(2, 6, 23, 0.38);
            animation: admSlideIn 0.25s cubic-bezier(0.22, 1, 0.36, 1);
        }

        .adm-toast::after {
            content: '';
            position: absolute;
            left: 0;
            right: 0;
            bottom: 0;
            height: 3px;
            background: linear-gradient(90deg, #10b981, #34d399);
            transform-origin: left center;
            animation: admToastTimer 9s linear forwards;
        }

        @keyframes admToastTimer {
            from { transform: scaleX(1); }
            to   { transform: scaleX(0); }
        }

        @keyframes admSlideIn {
            from { opacity: 0; transform: translateY(-12px) scale(0.96); }
            to   { opacity: 1; transform: translateY(0) scale(1); }
        }

        .adm-toast-ic {
            width: 36px;
            height: 36px;
            border-radius: 11px;
            background: rgba(16, 185, 129, 0.22);
            border: 1px solid rgba(52, 211, 153, 0.3);
            color: #34d399;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            flex-shrink: 0;
        }

        .adm-toast-body { flex: 1 1 auto; min-width: 0; }
        .adm-toast-title { font-size: 13.2px; font-weight: 800; color: #ffffff; }
        .adm-toast-sub { font-size: 12px; color: #cbd5e1; margin-top: 2px; line-height: 1.45; }
        .adm-toast-link {
            display: inline-flex;
            align-items: center;
            gap: 4px;
            margin-top: 7px;
            font-size: 12px;
            font-weight: 800;
            color: #34d399;
        }
        .adm-toast-link:hover { color: #6ee7b7; }
        .adm-toast-close {
            border: 0;
            background: rgba(255, 255, 255, 0.08);
            color: #cbd5e1;
            width: 24px;
            height: 24px;
            border-radius: 7px;
            font-size: 17px;
            line-height: 1;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            flex-shrink: 0;
        }
        .adm-toast-close:hover { background: rgba(239, 68, 68, 0.4); color: #fff; }

        /* Bell Notification Dropdown Panel */
        .adm-bell-panel {
            display: none;
            position: fixed;
            top: calc(var(--header-height) + 8px);
            right: 12px;
            width: min(370px, calc(100vw - 24px));
            max-height: min(460px, calc(100vh - var(--header-height) - 24px));
            background: #ffffff;
            color: #0f172a;
            border: 1px solid #e2e8f0;
            border-radius: 18px;
            box-shadow: 0 24px 60px rgba(15, 23, 42, 0.24);
            z-index: 9990;
            overflow: hidden;
            flex-direction: column;
            animation: admAlertIn 0.18s ease;
        }

        .adm-bell-panel.open { display: flex; }

        .adm-bell-head {
            display: flex;
            align-items: center;
            justify-content: space-between;
            padding: 13px 16px;
            background: linear-gradient(125deg, #0b1f3a 0%, #065f46 100%);
            color: #ffffff;
            font-size: 13.5px;
            font-weight: 800;
        }

        .adm-bell-pill {
            padding: 2px 9px;
            border-radius: 999px;
            font-size: 11px;
            font-weight: 800;
            background: #fbbf24;
            color: #451a03;
            font-variant-numeric: tabular-nums;
        }

        .adm-bell-list {
            overflow-y: auto;
            max-height: 340px;
        }

        .adm-bell-item {
            display: flex;
            justify-content: space-between;
            align-items: flex-start;
            gap: 10px;
            padding: 12px 15px;
            border-bottom: 1px solid #f1f5f9;
            transition: background 0.14s ease;
        }

        .adm-bell-item:hover { background: #f8fafc; }
        .adm-bell-item-title { font-size: 12.8px; font-weight: 800; color: #0f172a; }
        .adm-bell-item-sub { font-size: 11.5px; color: #64748b; margin-top: 2px; }
        .adm-bell-item-amt {
            font-family: "Plus Jakarta Sans", sans-serif;
            font-size: 12.5px;
            font-weight: 800;
            color: #047857;
            background: #ecfdf5;
            padding: 3px 8px;
            border-radius: 8px;
            white-space: nowrap;
        }

        .adm-bell-empty {
            padding: 32px 16px;
            text-align: center;
            color: #64748b;
            font-size: 13px;
            font-weight: 600;
        }

        .adm-bell-foot {
            display: block;
            text-align: center;
            padding: 11px 14px;
            background: #f8fafc;
            border-top: 1px solid #e2e8f0;
            font-size: 12.5px;
            font-weight: 800;
            color: #047857;
        }
        .adm-bell-foot:hover { background: #ecfdf5; }

        /* Footer */
        .admin-footer {
            margin-left: var(--sidebar-width);
            padding: 14px 24px;
            color: var(--muted);
            border-top: 1px solid var(--line);
            font-size: 12.5px;
            background: rgba(255, 255, 255, 0.9);
            backdrop-filter: blur(6px);
            transition: margin 0.25s cubic-bezier(0.22, 1, 0.36, 1);
        }

        /* Sidebar backdrop */
        .sidebar-backdrop {
            display: none;
            position: fixed;
            inset: var(--header-height) 0 0;
            z-index: 950;
            background: rgba(2, 6, 23, 0.52);
            backdrop-filter: blur(2px);
        }

        .sidebar-backdrop.is-visible,
        .sidebar-backdrop.show {
            display: block;
        }

        @media (max-width: 900px) {
            .admin-sidebar {
                transform: translateX(-100%);
                box-shadow: 12px 0 36px rgba(2, 6, 23, 0.36);
            }

            .admin-sidebar.is-open,
            .admin-sidebar.open {
                transform: translateX(0);
            }

            .admin-main,
            .admin-footer {
                margin-left: 0;
            }

            .admin-main {
                padding: calc(var(--header-height) + 14px) 12px 24px;
            }

            .content-card {
                padding: 15px;
                border-radius: 13px;
            }

            .admin-footer {
                padding: 12px 14px;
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
                animation-duration: 0.01ms !important;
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
            <div class="alert alert-success" role="status" data-auto-dismiss="6500">
                <svg class="alert-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.3"><circle cx="12" cy="12" r="10"/><path d="m9 12 2 2 4-4"/></svg>
                <span class="alert-text">{{ session('success') }}</span>
                <button type="button" class="alert-close" aria-label="Close" onclick="this.closest('.alert')?.remove()">&times;</button>
            </div>
        @endif
        @if(session('error'))
            <div class="alert alert-danger" role="alert">
                <svg class="alert-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.3"><circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/></svg>
                <span class="alert-text">{{ session('error') }}</span>
                <button type="button" class="alert-close" aria-label="Close" onclick="this.closest('.alert')?.remove()">&times;</button>
            </div>
        @endif
        @if(session('info'))
            <div class="alert alert-info" role="status" data-auto-dismiss="6500">
                <svg class="alert-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.3"><circle cx="12" cy="12" r="10"/><line x1="12" y1="16" x2="12" y2="12"/><line x1="12" y1="8" x2="12.01" y2="8"/></svg>
                <span class="alert-text">{{ session('info') }}</span>
                <button type="button" class="alert-close" aria-label="Close" onclick="this.closest('.alert')?.remove()">&times;</button>
            </div>
        @endif
        @if(isset($errors) && $errors->any())
            <div class="alert alert-danger" role="alert">
                <svg class="alert-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.3"><path d="m21.73 18-8-14a2 2 0 0 0-3.48 0l-8 14A2 2 0 0 0 4 21h16a2 2 0 0 0 1.73-3Z"/><line x1="12" y1="9" x2="12" y2="13"/><line x1="12" y1="17" x2="12.01" y2="17"/></svg>
                <span class="alert-text">{{ $errors->first() }}</span>
                <button type="button" class="alert-close" aria-label="Close" onclick="this.closest('.alert')?.remove()">&times;</button>
            </div>
        @endif

        @yield('content')
    </main>

    @include('admin.partials.footer')
</div>

{{-- Live Toast & Bell Notification Panel (Zero DB notification table) --}}
<div id="admLiveToastWrap" class="adm-toast-wrap" aria-live="polite"></div>
<div id="admBellPanel" class="adm-bell-panel" role="dialog" aria-label="Live Pending Requests"></div>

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

<script>
(() => {
    // Auto-dismiss success/info alerts smoothly
    document.querySelectorAll('.alert[data-auto-dismiss]').forEach((el) => {
        const delay = Number(el.getAttribute('data-auto-dismiss')) || 6000;
        setTimeout(() => {
            el.classList.add('is-dismissing');
            setTimeout(() => el.remove(), 280);
        }, delay);
    });

    const endpoint = @json($admLiveEndpoint);
    const allPendingUrl = @json($admAllPendingUrl);
    const dbUnreadCount = Number(@json($admDbUnread) || 0);
    const baseTitle = document.title.replace(/^\(\d+\)\s*/, '');

    const SEEN_KEY = 'adm_live_last_seen_key_v2';
    let currentData = @json($admLivePayload);
    let lastTotal = Number(currentData.total || currentData.counts?.all || 0);
    let lastKey = String(currentData.latest_key || '');
    let seenKey = '';
    try { seenKey = sessionStorage.getItem(SEEN_KEY) || ''; } catch (_) {}
    if (lastKey && !seenKey) {
        seenKey = lastKey;
        try { sessionStorage.setItem(SEEN_KEY, seenKey); } catch (_) {}
    }

    let initialSynced = false;
    let audioUnlocked = false;

    const unlockAudio = () => { audioUnlocked = true; };
    document.addEventListener('click', unlockAudio, { once: true, passive: true });
    document.addEventListener('touchstart', unlockAudio, { once: true, passive: true });

    // Only attach fallback badges if sidebar doesn't already include [data-pending-badge]
    const linkMatchers = [
        { key: 'all', href: '/pending-requests', exactHref: true, test: (t) => t === 'all pending requests' || t === 'all pending' },
        { key: 'drive', href: '/pending-requests/drive-offer', test: (t) => t.includes('drive offer') || t === 'drive' },
        { key: 'recharge', href: '/pending-requests/flexiload', test: (t) => t.includes('flexiload') },
        { key: 'regular', href: '/pending-requests/regular-pack', test: (t) => t.includes('regular pack') },
        { key: 'internet', href: '/pending-requests/internet-pack', test: (t) => t.includes('internet pack') },
        { key: 'voice', href: '/pending-requests/voice-pack', test: (t) => t.includes('voice pack') || t.includes('minute pack') },
        { key: 'sms', href: '/pending-requests/sms-pack', test: (t) => t.includes('sms pack') },
        { key: 'bill', href: '/pending-requests/pay-bill', test: (t) => t.includes('bill payment') || t.includes('pay bill') },
        { key: 'mfs', href: '/pending-requests/mobile-banking', test: (t) => t.includes('mobile banking') },
        { key: 'add_money', href: '/pending-requests/add-money', test: (t) => t.includes('add money') },
        { key: 'registration', href: '/pending-requests/registrations', test: (t) => t.includes('registration') },
    ];

    function normalizePath(hrefAttr) {
        try {
            return new URL(hrefAttr, window.location.origin).pathname.replace(/\/+$/, '').toLowerCase();
        } catch (_) {
            return '';
        }
    }

    function makeBadge(key) {
        const badge = document.createElement('span');
        badge.className = 'adm-live-badge';
        badge.dataset.pendingBadge = key;
        badge.dataset.rawCount = '0';
        badge.textContent = '0';
        return badge;
    }

    function attachSidebarBadges() {
        const sidebar = document.querySelector('.admin-sidebar, aside');
        if (!sidebar) return;

        sidebar.querySelectorAll('.nav-parent').forEach((btn) => {
            if (btn.dataset.admBadgeKey || btn.querySelector('[data-pending-badge]')) return;
            const txt = (btn.textContent || '').replace(/\s+/g, ' ').trim().toLowerCase();
            if (txt.includes('pending request')) {
                btn.dataset.admBadgeKey = 'all';
                const badge = makeBadge('all');
                const meta = btn.querySelector('.nav-meta');
                const chevron = btn.querySelector('.chevron');
                if (meta && chevron) {
                    meta.insertBefore(badge, chevron);
                } else if (chevron) {
                    btn.insertBefore(badge, chevron);
                } else {
                    btn.appendChild(badge);
                }
            }
        });

        sidebar.querySelectorAll('.submenu a, .side-nav a').forEach((link) => {
            if (link.dataset.admBadgeKey || link.querySelector('[data-pending-badge]')) return;
            const path = normalizePath(link.getAttribute('href') || '');
            const label = (link.textContent || '').replace(/\s+/g, ' ').trim().toLowerCase();
            if (!label) return;

            let matched = linkMatchers.find((m) => {
                if (!path) return false;
                return m.exactHref ? path.endsWith(m.href) : path.includes(m.href);
            });

            if (!matched && link.closest('.submenu')) {
                matched = linkMatchers.find((m) => m.test(label));
            }
            if (!matched) return;

            link.dataset.admBadgeKey = matched.key;
            link.appendChild(makeBadge(matched.key));
        });
    }

    function formatBadge(n) {
        return n > 99 ? '99+' : String(n);
    }

    function getCountValue(counts, key, total) {
        if (key === 'all') return total;
        if (key === 'recharge') return Math.max(0, Number(counts.recharge ?? counts.flexiload ?? 0));
        if (key === 'add_money') return Math.max(0, Number(counts.add_money ?? counts.addmoney ?? 0));
        if (key === 'mfs') return Math.max(0, Number(counts.mfs ?? counts.mobile_banking ?? 0));
        if (key === 'bill') return Math.max(0, Number(counts.bill ?? counts.paybill ?? 0));
        if (key === 'registration') return Math.max(0, Number(counts.registration ?? counts.registrations ?? 0));
        return Math.max(0, Number(counts[key] ?? 0));
    }

    function bindBellDropdown() {
        const bellTrigger = document.querySelector('.hdr-system-notification');
        if (bellTrigger && !bellTrigger.dataset.admBellBound) {
            bellTrigger.dataset.admBellBound = '1';
            bellTrigger.addEventListener('click', (e) => {
                e.preventDefault();
                e.stopPropagation();
                toggleBellPanel();
            });
        }
    }

    function updateAllUI(data, pulseAll = false) {
        const counts = (data && typeof data.counts === 'object' && data.counts) ? data.counts : {};
        const sumParts =
            getCountValue(counts, 'drive', 0) +
            getCountValue(counts, 'recharge', 0) +
            getCountValue(counts, 'regular', 0) +
            getCountValue(counts, 'internet', 0) +
            getCountValue(counts, 'voice', 0) +
            getCountValue(counts, 'sms', 0) +
            getCountValue(counts, 'bill', 0) +
            getCountValue(counts, 'mfs', 0) +
            getCountValue(counts, 'add_money', 0) +
            getCountValue(counts, 'registration', 0);

        const total = Math.max(
            0,
            Number(data?.total ?? counts.all ?? counts.total ?? 0),
            sumParts
        );

        // Update all sidebar & header [data-pending-badge] elements
        document.querySelectorAll('[data-pending-badge]').forEach((el) => {
            const key = el.dataset.pendingBadge;
            const val = getCountValue(counts, key, total);
            const prev = Number(el.dataset.rawCount ?? (parseInt(el.textContent, 10) || 0));

            el.dataset.rawCount = String(val);
            el.textContent = formatBadge(val);
            el.classList.toggle('has-count', val > 0);
            el.classList.toggle('is-active', val > 0);
            el.classList.toggle('is-zero', val === 0);

            if ((pulseAll || val > prev) && val > 0 && initialSynced) {
                el.classList.remove('pulse');
                void el.offsetWidth;
                el.classList.add('pulse');
            }
        });

        // Update upgraded header badges cleanly
        if (typeof window.updateAdminHeaderBadges === 'function') {
            window.updateAdminHeaderBadges({ ...counts, all: total }, dbUnreadCount);
        } else {
            const clock = document.getElementById('hdrClockBadge');
            const wallet = document.getElementById('hdrWalletBadge');
            const bell = document.getElementById('hdrBellBadge');
            const deposit = getCountValue(counts, 'add_money', 0) + getCountValue(counts, 'mfs', 0);
            const bellVal = dbUnreadCount > 0 ? dbUnreadCount : total;
            [[clock, total], [wallet, deposit], [bell, bellVal]].forEach(([el, v]) => {
                if (!el) return;
                el.textContent = formatBadge(v);
                el.classList.toggle('is-active', v > 0);
                el.classList.toggle('is-zero', v === 0);
            });
        }

        bindBellDropdown();
        document.title = total > 0 ? `(${total}) ${baseTitle}` : baseTitle;

        const bellPanel = document.getElementById('admBellPanel');
        if (bellPanel && bellPanel.classList.contains('open')) {
            renderBellPanel({ ...data, total });
        }
    }

    function renderBellPanel(data) {
        const panel = document.getElementById('admBellPanel');
        if (!panel) return;
        panel.textContent = '';

        const total = Number(data.total || 0);
        const head = document.createElement('div');
        head.className = 'adm-bell-head';
        const headTitle = document.createElement('span');
        headTitle.textContent = 'পেন্ডিং রিকোয়েস্ট নোটিশ';
        const headPill = document.createElement('span');
        headPill.className = 'adm-bell-pill';
        headPill.textContent = total + ' টি';
        head.appendChild(headTitle);
        head.appendChild(headPill);
        panel.appendChild(head);

        const list = document.createElement('div');
        list.className = 'adm-bell-list';

        const items = Array.isArray(data.latest) ? data.latest : [];
        if (items.length === 0) {
            const empty = document.createElement('div');
            empty.className = 'adm-bell-empty';
            empty.textContent = 'কোনো পেন্ডিং রিকোয়েস্ট নেই';
            list.appendChild(empty);
        } else {
            items.forEach((item) => {
                const a = document.createElement('a');
                a.className = 'adm-bell-item';
                a.href = item.url || allPendingUrl;

                const left = document.createElement('div');
                left.style.minWidth = '0';
                const t = document.createElement('div');
                t.className = 'adm-bell-item-title';
                t.textContent = item.title || 'New Request';
                const s = document.createElement('div');
                s.className = 'adm-bell-item-sub';
                s.textContent = (item.subtitle || '-') + (item.time_ago ? ' • ' + item.time_ago : '');
                left.appendChild(t);
                left.appendChild(s);

                const amt = document.createElement('span');
                amt.className = 'adm-bell-item-amt';
                amt.textContent = '৳' + Number(item.amount || 0).toFixed(0);

                a.appendChild(left);
                a.appendChild(amt);
                list.appendChild(a);
            });
        }
        panel.appendChild(list);

        const foot = document.createElement('a');
        foot.className = 'adm-bell-foot';
        foot.href = allPendingUrl;
        foot.textContent = 'সব পেন্ডিং রিকোয়েস্ট দেখুন →';
        panel.appendChild(foot);
    }

    function toggleBellPanel() {
        const panel = document.getElementById('admBellPanel');
        if (!panel) return;
        const willOpen = !panel.classList.contains('open');
        if (willOpen) renderBellPanel(currentData);
        panel.classList.toggle('open', willOpen);
    }

    function playChime() {
        if (!audioUnlocked) return;
        try {
            const Ctx = window.AudioContext || window.webkitAudioContext;
            if (!Ctx) return;
            const ctx = new Ctx();
            const osc = ctx.createOscillator();
            const gain = ctx.createGain();
            osc.type = 'sine';
            osc.frequency.setValueAtTime(880, ctx.currentTime);
            osc.frequency.setValueAtTime(1175, ctx.currentTime + 0.13);
            gain.gain.setValueAtTime(0.08, ctx.currentTime);
            gain.gain.exponentialRampToValueAtTime(0.001, ctx.currentTime + 0.45);
            osc.connect(gain);
            gain.connect(ctx.destination);
            osc.start();
            osc.stop(ctx.currentTime + 0.45);
        } catch (_) {}
    }

    function showToast(item, total) {
        const wrap = document.getElementById('admLiveToastWrap');
        if (!wrap) return;

        const card = document.createElement('div');
        card.className = 'adm-toast';

        const ic = document.createElement('div');
        ic.className = 'adm-toast-ic';
        const svg = document.createElementNS('http://www.w3.org/2000/svg', 'svg');
        svg.setAttribute('width', '17');
        svg.setAttribute('height', '17');
        svg.setAttribute('viewBox', '0 0 24 24');
        svg.setAttribute('fill', 'none');
        svg.setAttribute('stroke', 'currentColor');
        svg.setAttribute('stroke-width', '2.2');
        const p1 = document.createElementNS('http://www.w3.org/2000/svg', 'path');
        p1.setAttribute('d', 'M6 8a6 6 0 0 1 12 0c0 7 3 9 3 9H3s3-2 3-9');
        const p2 = document.createElementNS('http://www.w3.org/2000/svg', 'path');
        p2.setAttribute('d', 'M10.3 21a1.94 1.94 0 0 0 3.4 0');
        svg.appendChild(p1);
        svg.appendChild(p2);
        ic.appendChild(svg);

        const body = document.createElement('div');
        body.className = 'adm-toast-body';
        const title = document.createElement('div');
        title.className = 'adm-toast-title';
        title.textContent = 'নতুন রিকোয়েস্ট এসেছে!';
        const sub = document.createElement('div');
        sub.className = 'adm-toast-sub';
        sub.textContent = (item?.title || 'New Request')
            + ' (' + (item?.subtitle || '-') + ') • ৳' + Number(item?.amount || 0).toFixed(0)
            + ' • মোট ' + total + ' টি পেন্ডিং';
        const link = document.createElement('a');
        link.className = 'adm-toast-link';
        link.href = item?.url || allPendingUrl;
        link.textContent = 'এখনই দেখুন →';
        body.appendChild(title);
        body.appendChild(sub);
        body.appendChild(link);

        const close = document.createElement('button');
        close.className = 'adm-toast-close';
        close.type = 'button';
        close.setAttribute('aria-label', 'Close');
        close.textContent = '×';
        close.addEventListener('click', () => card.remove());

        card.appendChild(ic);
        card.appendChild(body);
        card.appendChild(close);
        wrap.appendChild(card);

        setTimeout(() => card.remove(), 9000);
    }

    async function pollSummary(silent = false) {
        if (!silent && document.hidden) return;
        try {
            const res = await fetch(endpoint, {
                headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                credentials: 'same-origin',
                cache: 'no-store',
            });
            if (!res.ok) return;

            const data = await res.json();
            const newTotal = Number(data.total ?? data.counts?.all ?? 0);
            const newKey = String(data.latest_key || '');

            // Fire toast ONLY for genuinely new orders (never on reload for already-seen orders)
            const isBrandNewKey = newKey !== '' && newKey !== seenKey && newKey !== lastKey;
            const hasNew = !silent && initialSynced && newTotal > 0 && (isBrandNewKey || newTotal > lastTotal);

            currentData = data;
            lastTotal = newTotal;
            if (newKey) {
                lastKey = newKey;
                seenKey = newKey;
                try { sessionStorage.setItem(SEEN_KEY, newKey); } catch (_) {}
            }

            updateAllUI(data, hasNew);
            initialSynced = true;

            if (hasNew) {
                playChime();
                showToast((data.latest || [])[0] || null, newTotal);
            }
        } catch (_) {}
    }

    document.addEventListener('click', (e) => {
        const panel = document.getElementById('admBellPanel');
        if (panel && panel.classList.contains('open') && !panel.contains(e.target) && !e.target.closest('.admin-header')) {
            panel.classList.remove('open');
        }
    });

    document.addEventListener('visibilitychange', () => {
        if (!document.hidden) pollSummary(false);
    });

    function init() {
        attachSidebarBadges();
        updateAllUI(currentData, false);
        pollSummary(true);
        setInterval(() => pollSummary(false), 10000);
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }
})();
</script>

@stack('scripts')
</body>
</html>