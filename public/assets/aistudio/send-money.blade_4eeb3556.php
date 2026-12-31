<!DOCTYPE html>
<html lang="bn">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>Send Money - {{ $siteName ?? 'TELECOM MY' }}</title>
    <style>
        :root {
            --sm-primary: #2563eb;
            --sm-primary-dark: #1d4ed8;
            --sm-accent: #059669;
            --sm-accent-soft: #ecfdf5;
            --sm-danger: #dc2626;
            --sm-danger-soft: #fef2f2;
            --sm-bg: #f1f5f9;
            --sm-card: #ffffff;
            --sm-border: #e2e8f0;
            --sm-text: #0f172a;
            --sm-muted: #64748b;
        }

        * {
            box-sizing: border-box;
            margin: 0;
            padding: 0;
            font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, "Helvetica Neue", Arial, sans-serif;
            -webkit-tap-highlight-color: transparent;
        }

        html, body {
            width: 100%;
            max-width: 100%;
            overflow-x: hidden;
        }

        body {
            min-height: 100vh;
            background:
                radial-gradient(circle at 12% 8%, rgba(219, 234, 254, 0.85), transparent 42%),
                radial-gradient(circle at 88% 92%, rgba(224, 231, 255, 0.78), transparent 45%),
                linear-gradient(180deg, #f8fafc 0%, #eef2f6 100%);
            color: var(--sm-text);
            padding-top: calc(64px + env(safe-area-inset-top));
            padding-bottom: calc(56px + env(safe-area-inset-bottom));
        }

        /* Exact Dashboard Header (Auto-hidden inside v3.8+ Android app persistent header) */
        .app-header {
            position: fixed;
            top: 0;
            left: 0;
            right: 0;
            z-index: 1050;
            background: #ffffff;
            border-bottom: 1px solid #e5eaf2;
            padding: calc(10px + env(safe-area-inset-top)) clamp(12px, 3vw, 24px) 10px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 10px;
            box-shadow: 0 2px 12px rgba(15, 23, 42, 0.05);
        }

        .header-left {
            display: flex;
            align-items: center;
            gap: 10px;
            flex-shrink: 0;
        }

        .avatar-ring {
            width: 40px;
            height: 40px;
            border-radius: 50%;
            border: 2px solid #0f2b5b;
            background: #f1f5f9;
            color: #0f172a;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            overflow: hidden;
            flex-shrink: 0;
            text-decoration: none;
        }

        .avatar-ring img {
            width: 100%;
            height: 100%;
            object-fit: cover;
            display: block;
        }

        .header-brand-center {
            flex: 1 1 auto;
            min-width: 0;
            text-align: center;
            text-decoration: none;
        }

        .header-brand {
            font-size: clamp(15px, 4.2vw, 19px);
            font-weight: 800;
            color: #1d4ed8;
            letter-spacing: 0.4px;
            text-transform: uppercase;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
            line-height: 1.2;
        }

        .header-right {
            display: flex;
            align-items: center;
            gap: 8px;
            flex-shrink: 0;
        }

        .pro-icon-btn {
            position: relative;
            width: 38px;
            height: 38px;
            border-radius: 50%;
            border: 1px solid #e2e8f0;
            background: #f8fafc;
            color: #334155;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            text-decoration: none;
            cursor: pointer;
            transition: background-color 0.15s ease;
        }

        .pro-icon-btn:active {
            background: #e2e8f0;
        }

        .pro-notif-badge {
            position: absolute;
            top: -3px;
            right: -3px;
            min-width: 18px;
            height: 18px;
            padding: 0 4px;
            border-radius: 999px;
            background: #e11d48;
            color: #ffffff;
            font-size: 10px;
            font-weight: 800;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            border: 2px solid #ffffff;
        }

        .pro-level-btn {
            width: 38px;
            height: 38px;
            border-radius: 50%;
            border: 2px solid #1e293b;
            background: #0f172a;
            color: #fbbf24;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            overflow: hidden;
            flex-shrink: 0;
            text-decoration: none;
        }

        .pro-level-btn img {
            width: 100%;
            height: 100%;
            object-fit: cover;
            border-radius: 50%;
            display: block;
        }

        .sm-container {
            width: 100%;
            max-width: 680px;
            margin: 12px auto 0;
            padding: 0 12px;
            overflow-x: hidden;
        }

        /* Alerts */
        .sm-alert {
            padding: 13px 15px;
            border-radius: 15px;
            font-size: 13px;
            font-weight: 700;
            margin-bottom: 12px;
            line-height: 1.48;
            display: flex;
            align-items: flex-start;
            gap: 9px;
            word-break: break-word;
        }

        .sm-alert.error {
            background: var(--sm-danger-soft);
            color: #b91c1c;
            border: 1px solid #fecaca;
        }

        .sm-alert.success {
            background: var(--sm-accent-soft);
            color: #047857;
            border: 1px solid #a7f3d0;
        }

        /* Main Transfer Card */
        .sm-card {
            width: 100%;
            background: var(--sm-card);
            border: 1px solid var(--sm-border);
            border-radius: 24px;
            padding: 18px 14px 22px;
            box-shadow: 0 16px 38px rgba(15, 23, 42, 0.06);
            overflow: hidden;
        }

        .sm-card-header {
            display: flex;
            align-items: center;
            justify-content: space-between;
            flex-wrap: wrap;
            gap: 10px;
            padding-bottom: 15px;
            margin-bottom: 16px;
            border-bottom: 1px solid #f1f5f9;
        }

        .sm-title-wrap {
            display: flex;
            align-items: center;
            gap: 11px;
            min-width: 0;
            flex: 1 1 190px;
        }

        .sm-header-icon {
            width: 44px;
            height: 44px;
            border-radius: 14px;
            background: linear-gradient(135deg, #eff6ff, #dbeafe);
            color: var(--sm-primary-dark);
            display: grid;
            place-items: center;
            border: 1px solid #bfdbfe;
            flex-shrink: 0;
        }

        .sm-card-title {
            font-size: 18.5px;
            font-weight: 800;
            color: var(--sm-text);
            letter-spacing: -0.2px;
            line-height: 1.2;
        }

        .sm-card-subtitle {
            font-size: 12px;
            color: var(--sm-muted);
            margin-top: 2px;
            font-weight: 600;
            line-height: 1.3;
        }

        .sm-auto-badge {
            background: var(--sm-accent-soft);
            color: #047857;
            border: 1px solid #a7f3d0;
            padding: 5px 10px;
            border-radius: 999px;
            font-size: 10px;
            font-weight: 800;
            letter-spacing: 0.35px;
            white-space: nowrap;
            display: inline-flex;
            align-items: center;
            gap: 5px;
            flex-shrink: 0;
        }

        .sm-live-dot {
            width: 7px;
            height: 7px;
            border-radius: 50%;
            background: #10b981;
            box-shadow: 0 0 0 3px rgba(16, 185, 129, 0.22);
            flex-shrink: 0;
        }

        /* Wallet Selector Blocks + Live Direction Banner */
        .sm-route-wrapper {
            margin-bottom: 16px;
            min-width: 0;
        }

        .sm-selector-block {
            width: 100%;
            min-width: 0;
            background: #f8fafc;
            border: 1.5px solid var(--sm-border);
            border-radius: 18px;
            padding: 12px;
            overflow: hidden;
        }

        .sm-selector-block.top {
            margin-bottom: 10px;
        }

        .sm-selector-head {
            display: flex;
            align-items: center;
            justify-content: space-between;
            flex-wrap: wrap;
            gap: 6px 8px;
            margin-bottom: 10px;
            min-width: 0;
        }

        .sm-selector-label {
            font-size: 12px;
            font-weight: 800;
            color: #334155;
            line-height: 1.35;
            flex: 1 1 160px;
            min-width: 0;
        }

        .sm-head-right {
            display: flex;
            align-items: center;
            gap: 6px;
            flex-shrink: 0;
        }

        .sm-step-tag {
            font-size: 9.5px;
            font-weight: 800;
            text-transform: uppercase;
            letter-spacing: 0.35px;
            padding: 3.5px 8px;
            border-radius: 999px;
            background: #e2e8f0;
            color: #475569;
            white-space: nowrap;
        }

        .sm-refresh-bal-btn {
            width: 30px;
            height: 30px;
            border-radius: 999px;
            border: 1px solid #cbd5e1;
            background: #ffffff;
            color: var(--sm-primary-dark);
            display: grid;
            place-items: center;
            cursor: pointer;
            flex-shrink: 0;
            transition: background-color 0.15s ease, border-color 0.15s ease;
        }

        .sm-refresh-bal-btn:hover,
        .sm-refresh-bal-btn:active {
            background: #eff6ff;
            border-color: #93c5fd;
        }

        .sm-refresh-bal-btn.spinning svg {
            animation: smSpin 0.7s linear infinite;
        }

        @keyframes smSpin {
            from { transform: rotate(0deg); }
            to { transform: rotate(360deg); }
        }

        .sm-pill-row {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 8px;
            width: 100%;
            min-width: 0;
        }

        .sm-pill-item {
            position: relative;
            min-width: 0;
            max-width: 100%;
            overflow: hidden;
            border: 1.5px solid #cbd5e1;
            background: #ffffff;
            border-radius: 14px;
            padding: 11px 10px;
            display: flex;
            align-items: center;
            gap: 8px;
            cursor: pointer;
            transition: border-color 0.15s ease, background-color 0.15s ease, box-shadow 0.15s ease;
        }

        .sm-pill-item.active-from {
            border-color: var(--sm-primary);
            background: #eff6ff;
            box-shadow: 0 5px 14px rgba(37, 99, 235, 0.11);
        }

        .sm-pill-item.active-to {
            border-color: var(--sm-accent);
            background: var(--sm-accent-soft);
            box-shadow: 0 5px 14px rgba(5, 150, 105, 0.11);
        }

        .sm-pill-item input {
            accent-color: var(--sm-primary-dark);
            width: 16px;
            height: 16px;
            flex-shrink: 0;
        }

        .sm-pill-item.to-item input {
            accent-color: var(--sm-accent);
        }

        .sm-pill-meta {
            min-width: 0;
            flex: 1 1 auto;
            overflow: hidden;
        }

        .sm-pill-meta strong {
            display: block;
            font-size: 12.5px;
            font-weight: 800;
            color: var(--sm-text);
            line-height: 1.22;
            white-space: normal;
            word-break: break-word;
        }

        .sm-pill-meta small {
            display: block;
            font-size: 12.5px;
            font-weight: 800;
            color: var(--sm-primary-dark);
            margin-top: 2px;
            font-variant-numeric: tabular-nums;
            overflow: hidden;
            text-overflow: ellipsis;
            white-space: nowrap;
        }

        .sm-pill-item.to-item .sm-pill-meta small {
            color: #047857;
            font-weight: 700;
            font-size: 11px;
            white-space: normal;
            line-height: 1.25;
        }

        .sm-route-banner {
            margin-top: 10px;
            background: linear-gradient(135deg, #eff6ff, #ecfdf5);
            border: 1px solid #bfdbfe;
            border-radius: 12px;
            padding: 9px 12px;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
            font-size: 12px;
            font-weight: 800;
            color: #1e3a8a;
            text-align: center;
            word-break: break-word;
        }

        .sm-sync-note {
            margin-top: 6px;
            padding-right: 2px;
            font-size: 11px;
            font-weight: 600;
            color: var(--sm-muted);
            text-align: right;
            min-height: 14px;
            word-break: break-word;
        }

        /* Form Fields */
        .sm-field {
            margin-bottom: 14px;
            min-width: 0;
        }

        .sm-field-header {
            display: flex;
            align-items: center;
            justify-content: space-between;
            margin-bottom: 6px;
            gap: 8px;
        }

        .sm-field-label {
            font-size: 12.5px;
            font-weight: 800;
            color: #334155;
        }

        .sm-field-hint {
            font-size: 11px;
            font-weight: 700;
            color: var(--sm-muted);
            flex-shrink: 0;
        }

        .sm-max-btn {
            border: 1px solid #bfdbfe;
            background: #eff6ff;
            color: var(--sm-primary-dark);
            font-size: 11px;
            font-weight: 800;
            padding: 4px 10px;
            border-radius: 999px;
            cursor: pointer;
            flex-shrink: 0;
        }

        .sm-max-btn:hover,
        .sm-max-btn:active {
            background: #dbeafe;
        }

        .sm-input-wrap {
            position: relative;
            display: flex;
            align-items: center;
            width: 100%;
        }

        .sm-input-icon {
            position: absolute;
            left: 14px;
            color: #64748b;
            display: grid;
            place-items: center;
            pointer-events: none;
        }

        .sm-input {
            width: 100%;
            height: 52px;
            border: 1.5px solid #cbd5e1;
            border-radius: 14px;
            padding: 0 14px 0 42px;
            font-size: 15px;
            font-weight: 700;
            color: var(--sm-text);
            background: #ffffff;
            transition: border-color 0.15s ease, box-shadow 0.15s ease;
        }

        .sm-input.has-right-btn {
            padding-right: 74px;
        }

        .sm-input:focus {
            outline: none;
            border-color: var(--sm-primary);
            box-shadow: 0 0 0 3.5px rgba(37, 99, 235, 0.12);
        }

        .sm-pin-toggle {
            position: absolute;
            right: 9px;
            border: 1px solid #e2e8f0;
            background: #f1f5f9;
            color: #334155;
            font-size: 11px;
            font-weight: 800;
            padding: 7px 11px;
            border-radius: 9px;
            cursor: pointer;
        }

        /* Quick Amount Chips */
        .sm-quick-chips {
            display: grid;
            grid-template-columns: repeat(5, minmax(0, 1fr));
            gap: 6px;
            margin-top: 8px;
        }

        .sm-chip {
            border: 1.5px solid var(--sm-border);
            background: #f8fafc;
            color: #1e293b;
            border-radius: 10px;
            padding: 9px 2px;
            font-size: 12px;
            font-weight: 800;
            cursor: pointer;
            transition: all 0.12s ease;
            overflow: hidden;
            text-overflow: ellipsis;
            white-space: nowrap;
        }

        .sm-chip:hover,
        .sm-chip.active-chip {
            border-color: var(--sm-primary);
            background: #eff6ff;
            color: var(--sm-primary-dark);
        }

        /* Live User Verification Card */
        .sm-verify-box {
            margin-top: 8px;
            padding: 10px 12px;
            border-radius: 12px;
            font-size: 12.5px;
            font-weight: 700;
            display: none;
            align-items: center;
            gap: 10px;
            line-height: 1.35;
            word-break: break-word;
        }

        .sm-verify-box.valid {
            display: flex;
            background: var(--sm-accent-soft);
            color: #065f46;
            border: 1px solid #6ee7b7;
        }

        .sm-verify-box.invalid {
            display: flex;
            background: var(--sm-danger-soft);
            color: #b91c1c;
            border: 1px solid #fecaca;
        }

        .sm-verify-box.checking {
            display: flex;
            background: #eff6ff;
            color: var(--sm-primary-dark);
            border: 1px solid #bfdbfe;
        }

        .sm-verify-avatar {
            width: 30px;
            height: 30px;
            border-radius: 999px;
            background: #059669;
            color: #ffffff;
            display: grid;
            place-items: center;
            font-weight: 800;
            font-size: 13px;
            flex-shrink: 0;
        }

        .sm-verify-text {
            min-width: 0;
            flex: 1 1 auto;
        }

        .sm-verify-text strong {
            display: block;
            font-size: 13px;
            color: #064e3b;
            word-break: break-word;
        }

        .sm-verify-text small {
            display: block;
            font-size: 11.5px;
            color: #047857;
            font-weight: 700;
        }

        /* Calculation Summary Panel */
        .sm-calc-panel {
            background: #f8fafc;
            border: 1.5px dashed #cbd5e1;
            border-radius: 16px;
            padding: 13px 14px;
            margin-bottom: 15px;
            font-size: 13px;
            font-variant-numeric: tabular-nums;
            overflow: hidden;
        }

        .sm-calc-line {
            display: flex;
            justify-content: space-between;
            align-items: baseline;
            gap: 10px;
            margin-bottom: 7px;
            color: #475569;
            font-weight: 600;
        }

        .sm-calc-line strong {
            text-align: right;
            white-space: nowrap;
        }

        .sm-calc-line.total {
            border-top: 1px solid var(--sm-border);
            padding-top: 9px;
            margin-bottom: 0;
            font-size: 14.5px;
            font-weight: 800;
            color: var(--sm-primary-dark);
        }

        .sm-calc-line.remain {
            margin-top: 7px;
            margin-bottom: 0;
            padding-top: 7px;
            border-top: 1px dotted #cbd5e1;
            font-size: 12px;
            color: #047857;
            font-weight: 700;
        }

        .sm-calc-line.remain.insufficient {
            color: var(--sm-danger);
        }

        /* Submit Button */
        .sm-submit-btn {
            width: 100%;
            height: 54px;
            border: none;
            border-radius: 15px;
            background: linear-gradient(135deg, #2563eb, #0011ff);
            color: #ffffff;
            font-size: 15px;
            font-weight: 800;
            letter-spacing: 0.45px;
            cursor: pointer;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 9px;
            box-shadow: 0 12px 24px rgba(37, 99, 235, 0.25);
            transition: opacity 0.15s ease, transform 0.1s ease;
        }

        .sm-submit-btn:active {
            transform: scale(0.99);
        }

        .sm-submit-btn:disabled {
            opacity: 0.62;
            cursor: not-allowed;
        }

        .sm-btn-spinner {
            width: 17px;
            height: 17px;
            border: 2.5px solid rgba(255, 255, 255, 0.35);
            border-top-color: #ffffff;
            border-radius: 50%;
            animation: smSpin 0.65s linear infinite;
            display: none;
        }

        .sm-submit-btn.loading .sm-btn-spinner {
            display: inline-block;
        }

        .sm-submit-btn.loading .sm-btn-icon {
            display: none;
        }

        .sm-security-note {
            margin-top: 12px;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 6px;
            font-size: 11.5px;
            font-weight: 600;
            color: var(--sm-muted);
            text-align: center;
            line-height: 1.35;
        }

        /* Confirmation Modal (above fixed header z-index: 1050) */
        .sm-modal-backdrop {
            position: fixed;
            inset: 0;
            background: rgba(15, 23, 42, 0.62);
            backdrop-filter: blur(4px);
            display: none;
            align-items: center;
            justify-content: center;
            padding: 16px;
            z-index: 1200;
        }

        .sm-modal-backdrop.open {
            display: flex;
        }

        .sm-modal-card {
            width: 100%;
            max-width: 420px;
            background: #ffffff;
            border-radius: 22px;
            overflow: hidden;
            box-shadow: 0 24px 48px rgba(15, 23, 42, 0.30);
            animation: smPop 0.16s ease-out;
        }

        @keyframes smPop {
            from { opacity: 0; transform: scale(0.96); }
            to { opacity: 1; transform: scale(1); }
        }

        .sm-modal-head {
            background: linear-gradient(135deg, #2563eb, #1d4ed8);
            color: #ffffff;
            padding: 16px 18px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 10px;
        }

        .sm-modal-head h3 {
            font-size: 16px;
            font-weight: 800;
        }

        .sm-modal-close {
            border: none;
            background: rgba(255, 255, 255, 0.20);
            color: #ffffff;
            width: 34px;
            height: 34px;
            border-radius: 999px;
            font-size: 18px;
            font-weight: 800;
            cursor: pointer;
            flex-shrink: 0;
            display: grid;
            place-items: center;
        }

        .sm-modal-body {
            padding: 16px 18px 18px;
        }

        .sm-confirm-row {
            display: flex;
            justify-content: space-between;
            gap: 12px;
            padding: 9px 0;
            border-bottom: 1px solid #f1f5f9;
            font-size: 13px;
            font-variant-numeric: tabular-nums;
        }

        .sm-confirm-row span {
            color: var(--sm-muted);
            font-weight: 600;
        }

        .sm-confirm-row strong {
            color: var(--sm-text);
            font-weight: 800;
            text-align: right;
            word-break: break-word;
        }

        .sm-notify-hint {
            margin-top: 12px;
            padding: 9px 11px;
            background: #eff6ff;
            border: 1px solid #bfdbfe;
            border-radius: 11px;
            font-size: 11.5px;
            font-weight: 700;
            color: #1e40af;
            line-height: 1.4;
        }

        .sm-modal-actions {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 10px;
            margin-top: 15px;
        }

        .sm-btn-cancel {
            height: 46px;
            border: 1.5px solid #cbd5e1;
            background: #ffffff;
            color: #334155;
            border-radius: 12px;
            font-size: 14px;
            font-weight: 800;
            cursor: pointer;
        }

        .sm-btn-confirm {
            height: 46px;
            border: none;
            background: linear-gradient(135deg, #2563eb, #0011ff);
            color: #ffffff;
            border-radius: 12px;
            font-size: 14px;
            font-weight: 800;
            cursor: pointer;
        }

        .sm-btn-confirm:disabled {
            opacity: 0.65;
            cursor: not-allowed;
        }

        @media (max-width: 390px) {
            .sm-card {
                padding: 16px 12px 20px;
                border-radius: 20px;
            }
            .sm-selector-block {
                padding: 10px;
            }
            .sm-pill-row {
                gap: 6px;
            }
            .sm-pill-item {
                padding: 9px 7px;
                gap: 6px;
            }
            .sm-pill-meta strong {
                font-size: 11.5px;
            }
            .sm-pill-meta small {
                font-size: 11.5px;
            }
            .sm-quick-chips {
                gap: 4px;
            }
            .sm-chip {
                font-size: 11px;
                padding: 8px 1px;
            }
        }
    </style>
</head>
<body>
@php
    $hdrUser = $user ?? auth()->user();

    $displaySiteName = $siteName ?? config('app.name', 'TELECOM MY');
    if (strtoupper((string) $displaySiteName) === 'TELECOM SERVER PRO') {
        $displaySiteName = 'TELECOM MY';
    }

    $displayLogoUrl = $logoUrl ?? null;
    if (!$displayLogoUrl) {
        foreach (['site_settings', 'general_settings', 'settings', 'app_settings'] as $stTable) {
            if (!\Illuminate\Support\Facades\Schema::hasTable($stTable)) {
                continue;
            }
            $rawLogo = '';
            if (
                \Illuminate\Support\Facades\Schema::hasColumn($stTable, 'setting_key')
                && \Illuminate\Support\Facades\Schema::hasColumn($stTable, 'setting_value')
            ) {
                $rawLogo = trim((string) (
                    \Illuminate\Support\Facades\DB::table($stTable)
                        ->whereIn('setting_key', ['site_logo', 'logo', 'app_logo', 'brand_logo'])
                        ->value('setting_value') ?? ''
                ));
            } else {
                $row = \Illuminate\Support\Facades\DB::table($stTable)->orderBy('id', 'asc')->first();
                if ($row) {
                    foreach (['site_logo', 'logo', 'app_logo', 'brand_logo', 'header_logo'] as $logoCol) {
                        if (property_exists($row, $logoCol) && !empty($row->{$logoCol})) {
                            $rawLogo = trim((string) $row->{$logoCol});
                            break;
                        }
                    }
                }
            }
            if ($rawLogo !== '') {
                $displayLogoUrl = preg_match('#^https?://#i', $rawLogo)
                    ? $rawLogo
                    : asset(ltrim(preg_replace('#^public/#', '', $rawLogo), '/'));
                break;
            }
        }
    }

    $rawUserRow = null;
    if ($hdrUser && !empty($hdrUser->id)) {
        try {
            $rawUserRow = \Illuminate\Support\Facades\DB::table('users')
                ->where('id', $hdrUser->id)
                ->first();
        } catch (\Throwable $e) {
            $rawUserRow = null;
        }
    }

    $hdrAvatarUrl = null;
    $avatarSource = $rawUserRow ?? $hdrUser;
    if ($avatarSource) {
        foreach (['avatar', 'photo', 'image', 'profile_photo', 'profile_image', 'picture'] as $col) {
            $rawAvatar = '';
            if (is_object($avatarSource) && (property_exists($avatarSource, $col) || isset($avatarSource->{$col}))) {
                $rawAvatar = trim((string) ($avatarSource->{$col} ?? ''));
            }
            if ($rawAvatar !== '') {
                $hdrAvatarUrl = preg_match('#^https?://#i', $rawAvatar)
                    ? $rawAvatar
                    : asset(ltrim(preg_replace('#^public/#', '', $rawAvatar), '/'));
                break;
            }
        }
    }

    $hdrUnread = 0;
    if ($hdrUser && \Illuminate\Support\Facades\Schema::hasTable('notifications')) {
        $nq = \Illuminate\Support\Facades\DB::table('notifications');
        if (\Illuminate\Support\Facades\Schema::hasColumn('notifications', 'user_id')) {
            $nq->where('user_id', $hdrUser->id);
        } elseif (\Illuminate\Support\Facades\Schema::hasColumn('notifications', 'notifiable_id')) {
            $nq->where('notifiable_id', $hdrUser->id);
        }
        if (\Illuminate\Support\Facades\Schema::hasColumn('notifications', 'is_read')) {
            $nq->where('is_read', 0);
        } elseif (\Illuminate\Support\Facades\Schema::hasColumn('notifications', 'read_at')) {
            $nq->whereNull('read_at');
        }
        $hdrUnread = (int) $nq->count();
    }

    $hdrDashboardUrl = \Illuminate\Support\Facades\Route::has('user.dashboard')
        ? route('user.dashboard')
        : url('/user/dashboard');
    $hdrProfileUrl = \Illuminate\Support\Facades\Route::has('user.profile')
        ? route('user.profile')
        : url('/user/profile');
    $hdrNotifUrl = \Illuminate\Support\Facades\Route::has('user.notifications.index')
        ? route('user.notifications.index')
        : $hdrDashboardUrl;

    // Read raw DB columns directly (bypasses Eloquent accessors / Schema::hasColumn quirks)
    $rawMainVal = null;
    $rawDriveVal = null;
    if ($rawUserRow) {
        foreach (['balance', 'main_balance', 'wallet_balance'] as $mCol) {
            if (property_exists($rawUserRow, $mCol) && $rawUserRow->{$mCol} !== null) {
                $rawMainVal = (float) $rawUserRow->{$mCol};
                break;
            }
        }
        foreach (['drive_balance', 'drive', 'drive_wallet'] as $dCol) {
            if (property_exists($rawUserRow, $dCol) && $rawUserRow->{$dCol} !== null) {
                $rawDriveVal = (float) $rawUserRow->{$dCol};
                break;
            }
        }
    }

    $mainBal = round((float) ($rawMainVal ?? $mainBalance ?? ($hdrUser->balance ?? 0)), 2);
    $driveBal = round((float) ($rawDriveVal ?? $driveBalance ?? ($hdrUser->drive_balance ?? 0)), 2);
    $ratePer1000 = round((float) ($chargePer1000 ?? 0), 2);

    $liveBalanceUrl = \Illuminate\Support\Facades\Route::has('user.live-balance')
        ? route('user.live-balance')
        : url('/user/live-balance');
@endphp

<!-- Exact Dashboard Header -->
<header class="app-header" id="persistentAppHeader">
    <div class="header-left">
        <a href="{{ $hdrProfileUrl }}" class="avatar-ring" title="Profile" aria-label="Profile">
            @if($hdrAvatarUrl)
                <img src="{{ $hdrAvatarUrl }}" alt="Profile" onerror="this.style.display='none'; if(this.nextElementSibling) this.nextElementSibling.style.display='block';">
                <svg width="21" height="21" viewBox="0 0 24 24" fill="currentColor" style="display:none;"><path d="M12 12a4.5 4.5 0 1 0-4.5-4.5A4.5 4.5 0 0 0 12 12Zm0 2c-4.4 0-8 2.2-8 5v1h16v-1c0-2.8-3.6-5-8-5Z"/></svg>
            @else
                <svg width="21" height="21" viewBox="0 0 24 24" fill="currentColor"><path d="M12 12a4.5 4.5 0 1 0-4.5-4.5A4.5 4.5 0 0 0 12 12Zm0 2c-4.4 0-8 2.2-8 5v1h16v-1c0-2.8-3.6-5-8-5Z"/></svg>
            @endif
        </a>
    </div>

    <a href="{{ $hdrDashboardUrl }}" class="header-brand-center">
        <div class="header-brand">{{ $displaySiteName }}</div>
    </a>

    <div class="header-right">
        <a href="{{ $hdrNotifUrl }}" class="pro-icon-btn" title="Notifications" aria-label="Notifications">
            <svg width="19" height="19" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 11.5a8.38 8.38 0 0 1-.9 3.8 8.5 8.5 0 0 1-7.6 4.7 8.38 8.38 0 0 1-3.8-.9L3 21l1.9-5.7a8.38 8.38 0 0 1-.9-3.8 8.5 8.5 0 0 1 4.7-7.6 8.38 8.38 0 0 1 3.8-.9h.5a8.48 8.48 0 0 1 8 8v.5z"/></svg>
            @if($hdrUnread > 0)
                <span class="pro-notif-badge">{{ $hdrUnread > 99 ? '99+' : $hdrUnread }}</span>
            @endif
        </a>

        <a href="{{ $hdrDashboardUrl }}" class="pro-level-btn" title="{{ $displaySiteName }}" aria-label="{{ $displaySiteName }}">
            @if($displayLogoUrl)
                <img src="{{ $displayLogoUrl }}" alt="{{ $displaySiteName }}" onerror="this.style.display='none'; if(this.nextElementSibling) this.nextElementSibling.style.display='block';">
                <svg width="17" height="17" viewBox="0 0 24 24" fill="currentColor" style="display:none;"><path d="M5 16L3 5l5.5 5L12 4l3.5 6L21 5l-2 11H5zm14 3c0 .6-.4 1-1 1H6c-.6 0-1-.4-1-1v-1h14v1z"/></svg>
            @else
                <svg width="17" height="17" viewBox="0 0 24 24" fill="currentColor"><path d="M5 16L3 5l5.5 5L12 4l3.5 6L21 5l-2 11H5zm14 3c0 .6-.4 1-1 1H6c-.6 0-1-.4-1-1v-1h14v1z"/></svg>
            @endif
        </a>
    </div>
</header>

<div class="sm-container">
    @if(session('error'))
        <div class="sm-alert error" id="serverErrorAlert" role="alert">{{ session('error') }}</div>
    @endif

    @if(session('success'))
        <div class="sm-alert success" id="serverSuccessAlert" role="status">{{ session('success') }}</div>
    @endif

    @if($errors->any())
        <div class="sm-alert error" id="serverValidationAlert" role="alert">{{ $errors->first() }}</div>
    @endif

    <div class="sm-alert error" id="clientInlineError" role="alert" aria-live="polite" style="display: none;"></div>

    <div class="sm-card">
        <div class="sm-card-header">
            <div class="sm-title-wrap">
                <div class="sm-header-icon">
                    <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.3" stroke-linecap="round" stroke-linejoin="round">
                        <path d="M22 2L11 13"/>
                        <path d="M22 2L15 22l-4-9-9-4 20-7z"/>
                    </svg>
                </div>
                <div style="min-width:0;">
                    <h1 class="sm-card-title">Send Money</h1>
                    <p class="sm-card-subtitle">Instant Wallet-to-Wallet Auto Transfer</p>
                </div>
            </div>
            <span class="sm-auto-badge"><span class="sm-live-dot"></span>INSTANT AUTO</span>
        </div>

        <form action="{{ route('user.send-money.store') }}" method="POST" id="sendMoneyForm" autocomplete="off" novalidate>
            @csrf

            <div class="sm-route-wrapper">
                <!-- Step 1: Sender Wallet -->
                <div class="sm-selector-block top">
                    <div class="sm-selector-head">
                        <span class="sm-selector-label">আপনার কোন ব্যালেন্স থেকে কাটবে (From Wallet):</span>
                        <div class="sm-head-right">
                            <button type="button" class="sm-refresh-bal-btn" id="refreshBalanceBtn" onclick="smRefreshLiveBalance(true)" title="লাইভ ব্যালেন্স রিফ্রেশ করুন" aria-label="Refresh Live Balance">
                                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round">
                                    <path d="M21 12a9 9 0 1 1-2.64-6.36"/>
                                    <polyline points="21 3 21 9 15 9"/>
                                </svg>
                            </button>
                            <span class="sm-step-tag">Step 1 • Sender</span>
                        </div>
                    </div>
                    <div class="sm-pill-row">
                        <label class="sm-pill-item" id="fromPillMain">
                            <input type="radio" name="from_wallet" value="main" {{ old('from_wallet', 'main') === 'main' ? 'checked' : '' }} onchange="smSyncAll()">
                            <div class="sm-pill-meta">
                                <strong>Main Balance</strong>
                                <small id="fromMainBalText">৳{{ number_format($mainBal, 2) }}</small>
                            </div>
                        </label>

                        <label class="sm-pill-item" id="fromPillDrive">
                            <input type="radio" name="from_wallet" value="drive" {{ old('from_wallet') === 'drive' ? 'checked' : '' }} onchange="smSyncAll()">
                            <div class="sm-pill-meta">
                                <strong>Drive Balance</strong>
                                <small id="fromDriveBalText">৳{{ number_format($driveBal, 2) }}</small>
                            </div>
                        </label>
                    </div>
                    <div class="sm-sync-note" id="liveBalanceStatus"></div>
                </div>

                <!-- Step 2: Receiver Wallet -->
                <div class="sm-selector-block">
                    <div class="sm-selector-head">
                        <span class="sm-selector-label">প্রাপকের কোন ব্যালেন্সে জমা হবে (To Wallet):</span>
                        <span class="sm-step-tag">Step 2 • Receiver</span>
                    </div>
                    <div class="sm-pill-row">
                        <label class="sm-pill-item to-item" id="toPillDrive">
                            <input type="radio" name="to_wallet" value="drive" {{ old('to_wallet', 'drive') === 'drive' ? 'checked' : '' }} onchange="smSyncAll()">
                            <div class="sm-pill-meta">
                                <strong>Drive Balance</strong>
                                <small>Receiver Drive Wallet</small>
                            </div>
                        </label>

                        <label class="sm-pill-item to-item" id="toPillMain">
                            <input type="radio" name="to_wallet" value="main" {{ old('to_wallet') === 'main' ? 'checked' : '' }} onchange="smSyncAll()">
                            <div class="sm-pill-meta">
                                <strong>Main Balance</strong>
                                <small>Receiver Main Wallet</small>
                            </div>
                        </label>
                    </div>
                </div>

                <div class="sm-route-banner" id="routeBannerText">
                    My Main Balance &rarr; Receiver Drive Balance
                </div>
            </div>

            <!-- Recipient Username / Phone -->
            <div class="sm-field">
                <div class="sm-field-header">
                    <label for="recipientUsername" class="sm-field-label">Recipient Username / Number</label>
                    <span class="sm-field-hint">Active Registered User</span>
                </div>
                <div class="sm-input-wrap">
                    <span class="sm-input-icon">
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/></svg>
                    </span>
                    <input
                        type="text"
                        name="recipient_username"
                        id="recipientUsername"
                        class="sm-input"
                        placeholder="রেজিস্টার্ড ইউজারনেম বা নম্বর লিখুন"
                        value="{{ old('recipient_username') }}"
                        maxlength="100"
                        autocapitalize="none"
                        spellcheck="false"
                        oninput="smScheduleVerify()"
                        onblur="smRunVerifyNow()"
                        required
                    >
                </div>
                <div id="userVerifyBox" class="sm-verify-box" aria-live="polite"></div>
            </div>

            <!-- Transfer Amount + Quick Chips -->
            <div class="sm-field">
                <div class="sm-field-header">
                    <label for="transferAmount" class="sm-field-label">Transfer Amount (৳)</label>
                    <button type="button" class="sm-max-btn" onclick="smPickMaxAmount()">MAX</button>
                </div>
                <div class="sm-input-wrap">
                    <span class="sm-input-icon" style="font-weight:800;font-size:16px;">৳</span>
                    <input
                        type="number"
                        name="amount"
                        id="transferAmount"
                        class="sm-input"
                        inputmode="decimal"
                        step="0.01"
                        min="1"
                        placeholder="0.00"
                        value="{{ old('amount') }}"
                        oninput="smSyncAll()"
                        required
                    >
                </div>
                <div class="sm-quick-chips">
                    <button type="button" class="sm-chip" data-amt="100" onclick="smPickAmount(100)">৳100</button>
                    <button type="button" class="sm-chip" data-amt="200" onclick="smPickAmount(200)">৳200</button>
                    <button type="button" class="sm-chip" data-amt="500" onclick="smPickAmount(500)">৳500</button>
                    <button type="button" class="sm-chip" data-amt="1000" onclick="smPickAmount(1000)">৳1,000</button>
                    <button type="button" class="sm-chip" data-amt="2000" onclick="smPickAmount(2000)">৳2,000</button>
                </div>
            </div>

            <!-- Live Calculation Panel -->
            <div class="sm-calc-panel">
                <div class="sm-calc-line">
                    <span>Transfer Amount</span>
                    <strong id="calcSendAmount">৳0.00</strong>
                </div>
                <div class="sm-calc-line">
                    <span>Service Charge ({{ $ratePer1000 > 0 ? '৳' . number_format($ratePer1000, 2) . ' / 1000' : 'Free' }})</span>
                    <strong id="calcChargeAmount">৳0.00</strong>
                </div>
                <div class="sm-calc-line total">
                    <span id="calcTotalLabel">Total Deduct (From Main)</span>
                    <strong id="calcTotalDeduct">৳0.00</strong>
                </div>
                <div class="sm-calc-line remain" id="calcRemainRow">
                    <span id="calcRemainLabel">Remaining Main Balance</span>
                    <strong id="calcRemainVal">৳{{ number_format($mainBal, 2) }}</strong>
                </div>
            </div>

            <!-- Note -->
            <div class="sm-field">
                <div class="sm-field-header">
                    <label for="transferNote" class="sm-field-label">Note / Reference (Optional)</label>
                    <span class="sm-field-hint" id="noteCountText">0/255</span>
                </div>
                <div class="sm-input-wrap">
                    <span class="sm-input-icon">
                        <svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 20h9"/><path d="M16.5 3.5a2.121 2.121 0 0 1 3 3L7 19l-4 1 1-4L16.5 3.5z"/></svg>
                    </span>
                    <input
                        type="text"
                        name="note"
                        id="transferNote"
                        class="sm-input"
                        maxlength="255"
                        placeholder="নোট বা রেফারেন্স লিখুন"
                        value="{{ old('note') }}"
                        oninput="smUpdateNoteCount()"
                    >
                </div>
            </div>

            <!-- Security PIN -->
            <div class="sm-field">
                <div class="sm-field-header">
                    <label for="securityPin" class="sm-field-label">Security PIN</label>
                    <span class="sm-field-hint">4–6 digits</span>
                </div>
                <div class="sm-input-wrap">
                    <span class="sm-input-icon">
                        <svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="11" width="18" height="11" rx="2" ry="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/></svg>
                    </span>
                    <input
                        type="password"
                        name="pin"
                        id="securityPin"
                        class="sm-input has-right-btn"
                        inputmode="numeric"
                        pattern="[0-9]{4,6}"
                        minlength="4"
                        maxlength="6"
                        placeholder="••••"
                        oninput="this.value=this.value.replace(/\D+/g,'').slice(0,6); smClearError();"
                        required
                    >
                    <button type="button" class="sm-pin-toggle" id="togglePinBtn" onclick="smTogglePin()">SHOW</button>
                </div>
            </div>

            <button type="submit" id="openConfirmBtn" class="sm-submit-btn">
                <span class="sm-btn-spinner" aria-hidden="true"></span>
                <svg class="sm-btn-icon" width="19" height="19" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><path d="M22 2L11 13"/><path d="M22 2L15 22l-4-9-9-4 20-7z"/></svg>
                <span id="openConfirmBtnText">SEND MONEY NOW</span>
            </button>

            <div class="sm-security-note">
                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/></svg>
                <span>PIN-সুরক্ষিত ও ইনস্ট্যান্ট অটো ট্রান্সফার (উভয় ইউজারে পুশ অ্যালার্ট)</span>
            </div>
        </form>
    </div>
</div>

<!-- Confirmation Modal -->
<div class="sm-modal-backdrop" id="confirmTransferModal" role="dialog" aria-modal="true" aria-labelledby="confirmModalTitle" onclick="if(event.target===this) smCloseConfirmModal()">
    <div class="sm-modal-card">
        <div class="sm-modal-head">
            <h3 id="confirmModalTitle">Confirm Balance Transfer</h3>
            <button type="button" class="sm-modal-close" onclick="smCloseConfirmModal()" aria-label="Close">&times;</button>
        </div>
        <div class="sm-modal-body">
            <div class="sm-confirm-row">
                <span>Recipient</span>
                <strong id="cfRecipient">-</strong>
            </div>
            <div class="sm-confirm-row" id="cfNameRow" style="display: none;">
                <span>Account Name</span>
                <strong id="cfRecipientName">-</strong>
            </div>
            <div class="sm-confirm-row">
                <span>Transfer Route</span>
                <strong id="cfRoute">-</strong>
            </div>
            <div class="sm-confirm-row">
                <span>Send Amount</span>
                <strong id="cfAmount">৳0.00</strong>
            </div>
            <div class="sm-confirm-row">
                <span>Service Charge</span>
                <strong id="cfCharge">৳0.00</strong>
            </div>
            <div class="sm-confirm-row" style="border-bottom:none;">
                <span>Total Deduct</span>
                <strong id="cfTotal" style="color:#1d4ed8;font-size:15.5px;">৳0.00</strong>
            </div>

            <div class="sm-notify-hint">
                সফল হলে আপনার এবং প্রাপকের উভয়ের অ্যাকাউন্টে সাথে সাথে পুশ নোটিফিকেশন পাঠানো হবে।
            </div>

            <div class="sm-modal-actions">
                <button type="button" class="sm-btn-cancel" onclick="smCloseConfirmModal()">Cancel</button>
                <button type="button" class="sm-btn-confirm" id="confirmSubmitBtn" onclick="smFinalSubmit()">Confirm &amp; Send</button>
            </div>
        </div>
    </div>
</div>

<script>
(function () {
    const SM_WALLETS = {
        main: Number(@json($mainBal)) || 0,
        drive: Number(@json($driveBal)) || 0
    };
    const SM_RATE_PER_1000 = Number(@json($ratePer1000)) || 0;
    const SM_CHECK_URL = @json(route('user.check-username'));
    const SM_LIVE_BAL_URL = @json($liveBalanceUrl);

    let smVerifiedUsername = '';
    let smVerifiedName = '';
    let smVerifyTimer = null;
    let smVerifySeq = 0;
    let smConfirmedOnce = false;
    let smBalanceFetching = false;

    function round2(val) {
        return Math.round((Number(val) || 0) * 100) / 100;
    }

    function parseBal(value) {
        if (value === null || value === undefined) return null;
        if (typeof value === 'number') {
            return isFinite(value) ? round2(value) : null;
        }
        const bnDigits = '০১২৩৪৫৬৭৮৯';
        let str = String(value).replace(/[০-৯]/g, function (d) {
            return String(bnDigits.indexOf(d));
        });
        str = str.replace(/[^0-9.-]/g, '');
        if (str === '' || str === '-' || str === '.') return null;
        const num = parseFloat(str);
        return isFinite(num) ? round2(num) : null;
    }

    function fmtBdt(num) {
        const n = round2(num);
        return '৳' + n.toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    }

    function calcCharge(amt) {
        return round2((amt / 1000) * SM_RATE_PER_1000);
    }

    function getFromWallet() {
        const el = document.querySelector('input[name="from_wallet"]:checked');
        return el && el.value === 'drive' ? 'drive' : 'main';
    }

    function getToWallet() {
        const el = document.querySelector('input[name="to_wallet"]:checked');
        return el && el.value === 'main' ? 'main' : 'drive';
    }

    function resetSubmitState() {
        smConfirmedOnce = false;
        const confirmBtn = document.getElementById('confirmSubmitBtn');
        const mainBtn = document.getElementById('openConfirmBtn');
        const mainBtnText = document.getElementById('openConfirmBtnText');
        if (confirmBtn) {
            confirmBtn.disabled = false;
            confirmBtn.textContent = 'Confirm & Send';
        }
        if (mainBtn) {
            mainBtn.disabled = false;
            mainBtn.classList.remove('loading');
        }
        if (mainBtnText) {
            mainBtnText.textContent = 'SEND MONEY NOW';
        }
    }

    function paintWalletBalances() {
        const mainEl = document.getElementById('fromMainBalText');
        const driveEl = document.getElementById('fromDriveBalText');
        if (mainEl) mainEl.textContent = fmtBdt(SM_WALLETS.main);
        if (driveEl) driveEl.textContent = fmtBdt(SM_WALLETS.drive);
    }

    window.smRefreshLiveBalance = function (showFeedback) {
        if (smBalanceFetching || !SM_LIVE_BAL_URL) return Promise.resolve();
        smBalanceFetching = true;

        const btn = document.getElementById('refreshBalanceBtn');
        const statusEl = document.getElementById('liveBalanceStatus');
        if (btn) btn.classList.add('spinning');
        if (showFeedback && statusEl) {
            statusEl.textContent = 'লাইভ ব্যালেন্স আপডেট হচ্ছে...';
        }

        const sep = SM_LIVE_BAL_URL.indexOf('?') === -1 ? '?' : '&';
        return fetch(SM_LIVE_BAL_URL + sep + '_t=' + Date.now(), {
            method: 'GET',
            cache: 'no-store',
            credentials: 'same-origin',
            headers: {
                'Accept': 'application/json',
                'X-Requested-With': 'XMLHttpRequest'
            }
        })
        .then(function (resp) {
            if (!resp.ok) throw new Error('http_' + resp.status);
            return resp.json();
        })
        .then(function (data) {
            if (!data || typeof data !== 'object') return;
            const b = data.balances && typeof data.balances === 'object' ? data.balances : data;

            // Prioritize pure numeric raw fields from /user/live-balance before formatted strings ("৳ 35.00")
            const parsedMain =
                parseBal(b.main_raw) ??
                parseBal(data.main_raw) ??
                parseBal(b.balance) ??
                parseBal(data.balance) ??
                parseBal(b.main) ??
                parseBal(data.main);

            const parsedDrive =
                parseBal(b.drive_raw) ??
                parseBal(data.drive_raw) ??
                parseBal(b.drive_balance) ??
                parseBal(data.drive_balance) ??
                parseBal(b.drive) ??
                parseBal(data.drive);

            if (parsedMain !== null) {
                SM_WALLETS.main = parsedMain;
            }
            if (parsedDrive !== null) {
                SM_WALLETS.drive = parsedDrive;
            }

            paintWalletBalances();
            window.smSyncAll();

            if (statusEl) {
                const now = new Date();
                const hh = String(now.getHours()).padStart(2, '0');
                const mm = String(now.getMinutes()).padStart(2, '0');
                const ss = String(now.getSeconds()).padStart(2, '0');
                statusEl.textContent = 'লাইভ আপডেট: ' + hh + ':' + mm + ':' + ss;
            }
        })
        .catch(function () {
            if (showFeedback && statusEl) {
                statusEl.textContent = 'ব্যালেন্স রিফ্রেশ করা যায়নি, আবার চেষ্টা করুন।';
            }
        })
        .finally(function () {
            smBalanceFetching = false;
            if (btn) btn.classList.remove('spinning');
        });
    };

    window.smClearError = function () {
        const errEl = document.getElementById('clientInlineError');
        if (errEl) {
            errEl.textContent = '';
            errEl.style.display = 'none';
        }
    };

    function smShowError(msg) {
        const errEl = document.getElementById('clientInlineError');
        if (!errEl) {
            alert(msg);
            return;
        }
        errEl.textContent = msg;
        errEl.style.display = 'flex';
        errEl.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
    }

    window.smUpdateNoteCount = function () {
        const noteEl = document.getElementById('transferNote');
        const countEl = document.getElementById('noteCountText');
        if (!noteEl || !countEl) return;
        countEl.textContent = noteEl.value.length + '/255';
    };

    window.smSyncAll = function () {
        smClearError();

        const fromW = getFromWallet();
        const toW = getToWallet();
        const fromLabel = fromW === 'drive' ? 'Drive' : 'Main';
        const toLabel = toW === 'drive' ? 'Drive' : 'Main';

        const fromMainPill = document.getElementById('fromPillMain');
        const fromDrivePill = document.getElementById('fromPillDrive');
        if (fromMainPill && fromDrivePill) {
            fromMainPill.classList.toggle('active-from', fromW === 'main');
            fromDrivePill.classList.toggle('active-from', fromW === 'drive');
        }

        const toDrivePill = document.getElementById('toPillDrive');
        const toMainPill = document.getElementById('toPillMain');
        if (toDrivePill && toMainPill) {
            toDrivePill.classList.toggle('active-to', toW === 'drive');
            toMainPill.classList.toggle('active-to', toW === 'main');
        }

        const bannerEl = document.getElementById('routeBannerText');
        if (bannerEl) {
            bannerEl.textContent = 'My ' + fromLabel + ' Balance → Receiver ' + toLabel + ' Balance';
        }

        const amtInput = document.getElementById('transferAmount');
        const rawVal = amtInput ? parseFloat(amtInput.value) : 0;
        const amt = (!isNaN(rawVal) && rawVal > 0) ? round2(rawVal) : 0;
        const charge = calcCharge(amt);
        const total = round2(amt + charge);

        const currentBal = round2(SM_WALLETS[fromW] || 0);
        const remain = round2(currentBal - total);

        const sendEl = document.getElementById('calcSendAmount');
        const chargeEl = document.getElementById('calcChargeAmount');
        const totalLblEl = document.getElementById('calcTotalLabel');
        const totalValEl = document.getElementById('calcTotalDeduct');
        const remainRowEl = document.getElementById('calcRemainRow');
        const remainLblEl = document.getElementById('calcRemainLabel');
        const remainValEl = document.getElementById('calcRemainVal');

        if (sendEl) sendEl.textContent = fmtBdt(amt);
        if (chargeEl) chargeEl.textContent = fmtBdt(charge);
        if (totalLblEl) totalLblEl.textContent = 'Total Deduct (From ' + fromLabel + ')';
        if (totalValEl) totalValEl.textContent = fmtBdt(total);
        if (remainLblEl) remainLblEl.textContent = 'Remaining ' + fromLabel + ' Balance';

        if (remainRowEl && remainValEl) {
            if (remain < 0) {
                remainRowEl.classList.add('insufficient');
                remainValEl.textContent = 'Insufficient (' + fmtBdt(currentBal) + ')';
            } else {
                remainRowEl.classList.remove('insufficient');
                remainValEl.textContent = fmtBdt(remain);
            }
        }

        document.querySelectorAll('.sm-chip').forEach(function (chip) {
            const chipAmt = Number(chip.getAttribute('data-amt')) || 0;
            chip.classList.toggle('active-chip', amt > 0 && amt === chipAmt);
        });
    };

    window.smPickAmount = function (val) {
        const amtInput = document.getElementById('transferAmount');
        if (amtInput) {
            amtInput.value = String(round2(val));
        }
        window.smSyncAll();
    };

    window.smPickMaxAmount = function () {
        const fromW = getFromWallet();
        const bal = round2(SM_WALLETS[fromW] || 0);
        if (bal < 1) {
            smShowError('আপনার নির্বাচিত ওয়ালেটে পর্যাপ্ত ব্যালেন্স নেই।');
            return;
        }
        const divisor = 1 + (SM_RATE_PER_1000 / 1000);
        let maxAmt = Math.floor((bal / divisor) * 100) / 100;
        let guard = 0;
        while (maxAmt > 0 && round2(maxAmt + calcCharge(maxAmt)) > bal && guard < 10) {
            maxAmt = round2(maxAmt - 0.01);
            guard++;
        }
        if (maxAmt < 1) {
            smShowError('চার্জ বাদে সর্বনিম্ন ৳1.00 পাঠানোর মতো ব্যালেন্স নেই।');
            return;
        }
        window.smPickAmount(maxAmt);
    };

    window.smTogglePin = function () {
        const pinInput = document.getElementById('securityPin');
        const btn = document.getElementById('togglePinBtn');
        if (!pinInput || !btn) return;
        if (pinInput.type === 'password') {
            pinInput.type = 'text';
            btn.textContent = 'HIDE';
        } else {
            pinInput.type = 'password';
            btn.textContent = 'SHOW';
        }
    };

    function renderVerifyBox(box, state, primaryText, secondaryText, avatarChar) {
        while (box.firstChild) {
            box.removeChild(box.firstChild);
        }
        box.className = 'sm-verify-box' + (state ? (' ' + state) : '');
        if (!state) return;

        if (state === 'valid' && avatarChar) {
            const avatar = document.createElement('div');
            avatar.className = 'sm-verify-avatar';
            avatar.textContent = avatarChar;
            box.appendChild(avatar);

            const wrap = document.createElement('div');
            wrap.className = 'sm-verify-text';

            const strong = document.createElement('strong');
            strong.textContent = primaryText;
            wrap.appendChild(strong);

            if (secondaryText) {
                const small = document.createElement('small');
                small.textContent = secondaryText;
                wrap.appendChild(small);
            }
            box.appendChild(wrap);
            return;
        }

        const span = document.createElement('span');
        span.textContent = primaryText;
        box.appendChild(span);
    }

    function runUsernameCheck() {
        const userInput = document.getElementById('recipientUsername');
        const box = document.getElementById('userVerifyBox');
        if (!userInput || !box) return Promise.resolve(false);

        const clean = userInput.value.trim().replace(/^@+/, '');
        smVerifiedUsername = '';
        smVerifiedName = '';

        const seq = ++smVerifySeq;

        if (!clean) {
            renderVerifyBox(box, '', '');
            return Promise.resolve(false);
        }

        renderVerifyBox(box, 'checking', 'ইউজার যাচাই করা হচ্ছে...');

        const url = SM_CHECK_URL + (SM_CHECK_URL.indexOf('?') === -1 ? '?' : '&') + 'username=' + encodeURIComponent(clean);

        return fetch(url, {
            method: 'GET',
            cache: 'no-store',
            credentials: 'same-origin',
            headers: {
                'Accept': 'application/json',
                'X-Requested-With': 'XMLHttpRequest'
            }
        })
        .then(function (resp) {
            return resp.json();
        })
        .then(function (data) {
            if (seq !== smVerifySeq) return false;
            if (data && data.valid) {
                smVerifiedUsername = String(data.username || clean);
                smVerifiedName = String(data.name || '');
                const initial = (smVerifiedName || smVerifiedUsername).trim().charAt(0).toUpperCase() || 'U';
                const title = smVerifiedName && smVerifiedName !== smVerifiedUsername
                    ? smVerifiedName + ' (@' + smVerifiedUsername + ')'
                    : '@' + smVerifiedUsername;
                renderVerifyBox(box, 'valid', title, 'Verified Registered User (Active)', initial);
                return true;
            }
            renderVerifyBox(box, 'invalid', '✕ ' + ((data && data.message) || 'রেজিস্টার্ড ইউজার পাওয়া যায়নি!'));
            return false;
        })
        .catch(function () {
            if (seq !== smVerifySeq) return false;
            renderVerifyBox(box, 'invalid', '✕ ইউজার যাচাই করতে সমস্যা হয়েছে।');
            return false;
        });
    }

    window.smScheduleVerify = function () {
        smClearError();
        clearTimeout(smVerifyTimer);
        smVerifyTimer = setTimeout(runUsernameCheck, 280);
    };

    window.smRunVerifyNow = function () {
        clearTimeout(smVerifyTimer);
        runUsernameCheck();
    };

    window.smOpenConfirmModal = function () {
        const modal = document.getElementById('confirmTransferModal');
        if (modal) {
            modal.classList.add('open');
            document.body.style.overflow = 'hidden';
        }
    };

    window.smCloseConfirmModal = function () {
        const modal = document.getElementById('confirmTransferModal');
        if (modal) {
            modal.classList.remove('open');
            document.body.style.overflow = '';
        }
    };

    window.smFinalSubmit = function () {
        if (smConfirmedOnce) return;
        smConfirmedOnce = true;

        const form = document.getElementById('sendMoneyForm');
        const confirmBtn = document.getElementById('confirmSubmitBtn');
        const mainBtn = document.getElementById('openConfirmBtn');
        const mainBtnText = document.getElementById('openConfirmBtnText');

        if (confirmBtn) {
            confirmBtn.disabled = true;
            confirmBtn.textContent = 'Sending...';
        }
        if (mainBtn) {
            mainBtn.disabled = true;
            mainBtn.classList.add('loading');
        }
        if (mainBtnText) {
            mainBtnText.textContent = 'PROCESSING...';
        }

        window.smCloseConfirmModal();
        if (form) {
            HTMLFormElement.prototype.submit.call(form);
        }
    };

    window.addEventListener('pageshow', function () {
        resetSubmitState();
        window.smCloseConfirmModal();
        window.smRefreshLiveBalance(false);
    });

    document.addEventListener('visibilitychange', function () {
        if (document.visibilityState === 'visible') {
            window.smRefreshLiveBalance(false);
        }
    });

    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape') {
            window.smCloseConfirmModal();
        }
    });

    document.addEventListener('DOMContentLoaded', function () {
        paintWalletBalances();
        window.smSyncAll();
        window.smUpdateNoteCount();
        window.smRefreshLiveBalance(false);

        const userInput = document.getElementById('recipientUsername');
        if (userInput && userInput.value.trim() !== '') {
            runUsernameCheck();
        }

        const form = document.getElementById('sendMoneyForm');
        if (form) {
            form.addEventListener('submit', async function (e) {
                e.preventDefault();
                if (smConfirmedOnce) return;

                smClearError();
                window.smSyncAll();

                const uInput = document.getElementById('recipientUsername');
                const aInput = document.getElementById('transferAmount');
                const pInput = document.getElementById('securityPin');

                const rawUser = uInput ? uInput.value.trim().replace(/^@+/, '') : '';
                if (!rawUser) {
                    smShowError('প্রাপকের রেজিস্টার্ড ইউজারনেম বা নম্বর লিখুন।');
                    if (uInput) uInput.focus();
                    return;
                }

                const amt = aInput ? (parseFloat(aInput.value) || 0) : 0;
                if (amt < 1) {
                    smShowError('সর্বনিম্ন ৳1.00 ট্রান্সফার অ্যামাউন্ট লিখুন।');
                    if (aInput) aInput.focus();
                    return;
                }

                const pinVal = pInput ? pInput.value.trim() : '';
                if (!/^\d{4,6}$/.test(pinVal)) {
                    smShowError('সঠিক 4 থেকে 6 সংখ্যার Security PIN দিন।');
                    if (pInput) pInput.focus();
                    return;
                }

                const fromW = getFromWallet();
                const toW = getToWallet();
                const fromLabel = fromW === 'drive' ? 'Drive' : 'Main';
                const toLabel = toW === 'drive' ? 'Drive' : 'Main';

                const cleanAmt = round2(amt);
                const charge = calcCharge(cleanAmt);
                const total = round2(cleanAmt + charge);
                const currentBal = round2(SM_WALLETS[fromW] || 0);

                if (total > currentBal) {
                    smShowError('পর্যাপ্ত ' + fromLabel + ' ব্যালেন্স নেই! প্রয়োজন: ' + fmtBdt(total) + ' (বর্তমান ব্যালেন্স: ' + fmtBdt(currentBal) + ')');
                    return;
                }

                const validUser = await runUsernameCheck();
                if (!validUser) {
                    smShowError('প্রাপক ইউজার বা নম্বরটি রেজিস্ট্রেশন করা বা Active নেই!');
                    if (uInput) uInput.focus();
                    return;
                }

                document.getElementById('cfRecipient').textContent = '@' + (smVerifiedUsername || rawUser);

                const nameRow = document.getElementById('cfNameRow');
                const nameVal = document.getElementById('cfRecipientName');
                if (nameRow && nameVal) {
                    if (smVerifiedName && smVerifiedName !== smVerifiedUsername) {
                        nameVal.textContent = smVerifiedName;
                        nameRow.style.display = 'flex';
                    } else {
                        nameRow.style.display = 'none';
                    }
                }

                document.getElementById('cfRoute').textContent = fromLabel + ' → ' + toLabel;
                document.getElementById('cfAmount').textContent = fmtBdt(cleanAmt);
                document.getElementById('cfCharge').textContent = fmtBdt(charge);
                document.getElementById('cfTotal').textContent = fmtBdt(total);

                window.smOpenConfirmModal();
            });
        }
    });
})();
</script>
</body>
</html>