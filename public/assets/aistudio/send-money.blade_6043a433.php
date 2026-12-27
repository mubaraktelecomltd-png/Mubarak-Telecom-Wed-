<!DOCTYPE html>
<html lang="bn">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>Send Money - {{ $siteName ?? 'TELECOM MY' }}</title>
    <style>
        * {
            box-sizing: border-box;
            margin: 0;
            padding: 0;
            font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, "Helvetica Neue", Arial, sans-serif;
        }

        body {
            min-height: 100vh;
            width: 100%;
            background:
                radial-gradient(circle at 12% 8%, rgba(219, 234, 254, 0.85), transparent 42%),
                radial-gradient(circle at 88% 92%, rgba(224, 231, 255, 0.8), transparent 45%),
                linear-gradient(180deg, #f8fafc 0%, #eef2f6 100%);
            color: #0f172a;
            padding-bottom: 56px;
        }

        /* Clean Sticky Topbar (Only site logo & name) */
        .sm-topbar {
            width: 100%;
            background: rgba(255, 255, 255, 0.98);
            backdrop-filter: blur(12px);
            border-bottom: 1px solid #e2e8f0;
            padding: 13px 16px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            position: sticky;
            top: 0;
            z-index: 30;
            box-shadow: 0 2px 14px rgba(15, 23, 42, 0.04);
        }

        .sm-brand {
            display: flex;
            align-items: center;
            gap: 11px;
            min-width: 0;
            text-decoration: none;
        }

        .sm-brand-logo {
            width: 40px;
            height: 40px;
            border-radius: 12px;
            object-fit: cover;
            border: 1px solid #cbd5e1;
            background: #ffffff;
            flex-shrink: 0;
        }

        .sm-brand-fallback {
            width: 40px;
            height: 40px;
            border-radius: 12px;
            background: linear-gradient(135deg, #2563eb, #1d4ed8);
            color: #ffffff;
            font-weight: 800;
            display: grid;
            place-items: center;
            font-size: 17px;
            flex-shrink: 0;
            box-shadow: 0 4px 12px rgba(37, 99, 235, 0.25);
        }

        .sm-brand-name {
            font-weight: 800;
            font-size: 16px;
            color: #0f172a;
            letter-spacing: 0.3px;
            text-transform: uppercase;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
        }

        .sm-container {
            width: 100%;
            max-width: 740px;
            margin: 18px auto 0;
            padding: 0 14px;
        }

        /* Alerts */
        .sm-alert {
            padding: 13px 16px;
            border-radius: 15px;
            font-size: 13px;
            font-weight: 700;
            margin-bottom: 14px;
            line-height: 1.45;
        }

        .sm-alert.error {
            background: #fef2f2;
            color: #b91c1c;
            border: 1px solid #fecaca;
        }

        .sm-alert.success {
            background: #ecfdf5;
            color: #047857;
            border: 1px solid #a7f3d0;
        }

        /* Main Transfer Card */
        .sm-card {
            background: #ffffff;
            border: 1px solid #e2e8f0;
            border-radius: 26px;
            padding: 22px 18px 26px;
            box-shadow: 0 16px 38px rgba(15, 23, 42, 0.06);
        }

        .sm-card-header {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
            padding-bottom: 16px;
            margin-bottom: 18px;
            border-bottom: 1px solid #f1f5f9;
        }

        .sm-title-wrap {
            display: flex;
            align-items: center;
            gap: 12px;
        }

        .sm-header-icon {
            width: 46px;
            height: 46px;
            border-radius: 14px;
            background: linear-gradient(135deg, #eff6ff, #dbeafe);
            color: #1d4ed8;
            display: grid;
            place-items: center;
            border: 1px solid #bfdbfe;
            flex-shrink: 0;
        }

        .sm-card-title {
            font-size: 20px;
            font-weight: 800;
            color: #0f172a;
            letter-spacing: -0.2px;
        }

        .sm-card-subtitle {
            font-size: 12px;
            color: #64748b;
            margin-top: 2px;
            font-weight: 500;
        }

        .sm-auto-badge {
            background: #ecfdf5;
            color: #047857;
            border: 1px solid #a7f3d0;
            padding: 5px 11px;
            border-radius: 999px;
            font-size: 11px;
            font-weight: 800;
            letter-spacing: 0.3px;
            white-space: nowrap;
        }

        /* Wallet Selector Blocks + Live Direction Bridge */
        .sm-route-wrapper {
            position: relative;
            margin-bottom: 16px;
        }

        .sm-selector-block {
            background: #f8fafc;
            border: 1.5px solid #e2e8f0;
            border-radius: 18px;
            padding: 14px;
        }

        .sm-selector-block.top {
            margin-bottom: 10px;
        }

        .sm-selector-head {
            display: flex;
            align-items: center;
            justify-content: space-between;
            margin-bottom: 10px;
            gap: 8px;
        }

        .sm-selector-label {
            font-size: 12px;
            font-weight: 800;
            color: #334155;
        }

        .sm-step-tag {
            font-size: 10px;
            font-weight: 800;
            text-transform: uppercase;
            letter-spacing: 0.4px;
            padding: 3px 8px;
            border-radius: 999px;
            background: #e2e8f0;
            color: #475569;
            white-space: nowrap;
        }

        .sm-pill-row {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 10px;
        }

        .sm-pill-item {
            border: 1.5px solid #cbd5e1;
            background: #ffffff;
            border-radius: 14px;
            padding: 12px;
            display: flex;
            align-items: center;
            gap: 10px;
            cursor: pointer;
            transition: border-color 0.15s ease, background-color 0.15s ease, box-shadow 0.15s ease;
        }

        .sm-pill-item.active-from {
            border-color: #2563eb;
            background: #eff6ff;
            box-shadow: 0 4px 12px rgba(37, 99, 235, 0.10);
        }

        .sm-pill-item.active-to {
            border-color: #059669;
            background: #ecfdf5;
            box-shadow: 0 4px 12px rgba(5, 150, 105, 0.10);
        }

        .sm-pill-item input {
            accent-color: #1d4ed8;
            width: 17px;
            height: 17px;
            flex-shrink: 0;
        }

        .sm-pill-item.to-item input {
            accent-color: #059669;
        }

        .sm-pill-meta strong {
            display: block;
            font-size: 13.5px;
            font-weight: 800;
            color: #0f172a;
        }

        .sm-pill-meta small {
            display: block;
            font-size: 12px;
            font-weight: 800;
            color: #1d4ed8;
            margin-top: 2px;
        }

        .sm-pill-item.to-item .sm-pill-meta small {
            color: #047857;
            font-weight: 700;
            font-size: 11px;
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
        }

        /* Form Fields */
        .sm-field {
            margin-bottom: 15px;
        }

        .sm-field-header {
            display: flex;
            align-items: center;
            justify-content: space-between;
            margin-bottom: 6px;
        }

        .sm-field-label {
            font-size: 12.5px;
            font-weight: 800;
            color: #334155;
        }

        .sm-input-wrap {
            position: relative;
            display: flex;
            align-items: center;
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
            color: #0f172a;
            background: #ffffff;
            transition: border-color 0.15s ease, box-shadow 0.15s ease;
        }

        .sm-input:focus {
            outline: none;
            border-color: #2563eb;
            box-shadow: 0 0 0 3.5px rgba(37, 99, 235, 0.12);
        }

        .sm-pin-toggle {
            position: absolute;
            right: 12px;
            border: none;
            background: #f1f5f9;
            color: #475569;
            font-size: 11px;
            font-weight: 800;
            padding: 5px 9px;
            border-radius: 8px;
            cursor: pointer;
        }

        /* Quick Amount Chips */
        .sm-quick-chips {
            display: grid;
            grid-template-columns: repeat(5, 1fr);
            gap: 7px;
            margin-top: 8px;
        }

        .sm-chip {
            border: 1.5px solid #e2e8f0;
            background: #f8fafc;
            color: #1e293b;
            border-radius: 10px;
            padding: 8px 4px;
            font-size: 12px;
            font-weight: 800;
            cursor: pointer;
            transition: all 0.12s ease;
        }

        .sm-chip:hover,
        .sm-chip.active-chip {
            border-color: #2563eb;
            background: #eff6ff;
            color: #1d4ed8;
        }

        /* Live User Verification Box */
        .sm-verify-box {
            margin-top: 8px;
            padding: 10px 13px;
            border-radius: 12px;
            font-size: 13px;
            font-weight: 700;
            display: none;
            align-items: center;
            gap: 8px;
        }

        .sm-verify-box.valid {
            display: flex;
            background: #ecfdf5;
            color: #065f46;
            border: 1px solid #6ee7b7;
        }

        .sm-verify-box.invalid {
            display: flex;
            background: #fef2f2;
            color: #b91c1c;
            border: 1px solid #fecaca;
        }

        .sm-verify-box.checking {
            display: flex;
            background: #eff6ff;
            color: #1d4ed8;
            border: 1px solid #bfdbfe;
        }

        /* Calculation Summary Panel */
        .sm-calc-panel {
            background: #f8fafc;
            border: 1.5px dashed #cbd5e1;
            border-radius: 16px;
            padding: 14px 16px;
            margin-bottom: 16px;
            font-size: 13px;
        }

        .sm-calc-line {
            display: flex;
            justify-content: space-between;
            margin-bottom: 8px;
            color: #475569;
            font-weight: 600;
        }

        .sm-calc-line.total {
            border-top: 1px solid #e2e8f0;
            padding-top: 10px;
            margin-bottom: 0;
            font-size: 15.5px;
            font-weight: 800;
            color: #1d4ed8;
        }

        .sm-calc-line.remain {
            margin-top: 7px;
            margin-bottom: 0;
            padding-top: 7px;
            border-top: 1px dotted #e2e8f0;
            font-size: 12px;
            color: #047857;
            font-weight: 700;
        }

        .sm-calc-line.remain.insufficient {
            color: #dc2626;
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
            letter-spacing: 0.5px;
            cursor: pointer;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 9px;
            box-shadow: 0 12px 24px rgba(37, 99, 235, 0.26);
            transition: opacity 0.15s ease, transform 0.1s ease;
        }

        .sm-submit-btn:active {
            transform: scale(0.99);
        }

        .sm-submit-btn:disabled {
            opacity: 0.58;
            cursor: not-allowed;
        }

        /* Confirmation Modal */
        .sm-modal-backdrop {
            position: fixed;
            inset: 0;
            background: rgba(15, 23, 42, 0.58);
            backdrop-filter: blur(4px);
            display: none;
            align-items: center;
            justify-content: center;
            padding: 16px;
            z-index: 60;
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
            box-shadow: 0 24px 48px rgba(15, 23, 42, 0.26);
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
        }

        .sm-modal-head h3 {
            font-size: 16px;
            font-weight: 800;
        }

        .sm-modal-body {
            padding: 18px;
        }

        .sm-confirm-row {
            display: flex;
            justify-content: space-between;
            padding: 8px 0;
            border-bottom: 1px solid #f1f5f9;
            font-size: 13px;
        }

        .sm-confirm-row span { color: #64748b; font-weight: 600; }
        .sm-confirm-row strong { color: #0f172a; font-weight: 800; }

        .sm-modal-actions {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 10px;
            margin-top: 16px;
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
    </style>
</head>
<body>
@php
    $displaySiteName = $siteName ?? config('app.name', 'TELECOM MY');
    if (strtoupper((string) $displaySiteName) === 'TELECOM SERVER PRO') {
        $displaySiteName = 'TELECOM MY';
    }
    $displayLogoUrl = $logoUrl ?? null;
    $mainBal = round((float) ($user->balance ?? 0), 2);
    $driveBal = round((float) ($user->drive_balance ?? 0), 2);
    $ratePer1000 = round((float) ($chargePer1000 ?? 0), 2);
@endphp

<header class="sm-topbar">
    <a href="{{ route('user.dashboard') }}" class="sm-brand">
        @if($displayLogoUrl)
            <img src="{{ $displayLogoUrl }}" alt="{{ $displaySiteName }}" class="sm-brand-logo">
        @else
            <div class="sm-brand-fallback">{{ strtoupper(substr($displaySiteName, 0, 1)) }}</div>
        @endif
        <span class="sm-brand-name">{{ $displaySiteName }}</span>
    </a>
</header>

<div class="sm-container">
    @if(session('error'))
        <div class="sm-alert error" id="serverErrorAlert">{{ session('error') }}</div>
    @endif

    @if(session('success'))
        <div class="sm-alert success" id="serverSuccessAlert">{{ session('success') }}</div>
    @endif

    @if($errors->any())
        <div class="sm-alert error" id="serverValidationAlert">{{ $errors->first() }}</div>
    @endif

    <div class="sm-alert error" id="clientInlineError" style="display: none;"></div>

    <div class="sm-card">
        <div class="sm-card-header">
            <div class="sm-title-wrap">
                <div class="sm-header-icon">
                    <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.3" stroke-linecap="round" stroke-linejoin="round">
                        <path d="M22 2L11 13"/>
                        <path d="M22 2L15 22l-4-9-9-4 20-7z"/>
                    </svg>
                </div>
                <div>
                    <h1 class="sm-card-title">Send Money</h1>
                    <p class="sm-card-subtitle">Instant Wallet-to-Wallet Auto Transfer</p>
                </div>
            </div>
            <span class="sm-auto-badge">INSTANT AUTO</span>
        </div>

        <form action="{{ route('user.send-money.store') }}" method="POST" id="sendMoneyForm" autocomplete="off">
            @csrf

            <div class="sm-route-wrapper">
                <!-- Step 1: Sender Wallet -->
                <div class="sm-selector-block top">
                    <div class="sm-selector-head">
                        <span class="sm-selector-label">আপনার কোন ব্যালেন্স থেকে কাটবে (From Wallet):</span>
                        <span class="sm-step-tag">Step 1 • Sender</span>
                    </div>
                    <div class="sm-pill-row">
                        <label class="sm-pill-item" id="fromPillMain">
                            <input type="radio" name="from_wallet" value="main" {{ old('from_wallet', 'main') === 'main' ? 'checked' : '' }} onchange="smSyncAll()">
                            <div class="sm-pill-meta">
                                <strong>Main Balance</strong>
                                <small>৳{{ number_format($mainBal, 2) }}</small>
                            </div>
                        </label>

                        <label class="sm-pill-item" id="fromPillDrive">
                            <input type="radio" name="from_wallet" value="drive" {{ old('from_wallet') === 'drive' ? 'checked' : '' }} onchange="smSyncAll()">
                            <div class="sm-pill-meta">
                                <strong>Drive Balance</strong>
                                <small>৳{{ number_format($driveBal, 2) }}</small>
                            </div>
                        </label>
                    </div>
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
                    <label for="recipientUsername" class="sm-field-label">Recipient Username</label>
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
                        oninput="smScheduleVerify()"
                        onblur="smRunVerifyNow()"
                        required
                    >
                </div>
                <div id="userVerifyBox" class="sm-verify-box"></div>
            </div>

            <!-- Transfer Amount + Quick Chips -->
            <div class="sm-field">
                <div class="sm-field-header">
                    <label for="transferAmount" class="sm-field-label">Transfer Amount (৳)</label>
                </div>
                <div class="sm-input-wrap">
                    <span class="sm-input-icon" style="font-weight:800;font-size:16px;">৳</span>
                    <input
                        type="number"
                        name="amount"
                        id="transferAmount"
                        class="sm-input"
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
                        placeholder="নোট বা রেফারেন্স লিখুন"
                        value="{{ old('note') }}"
                    >
                </div>
            </div>

            <!-- Security PIN -->
            <div class="sm-field">
                <div class="sm-field-header">
                    <label for="securityPin" class="sm-field-label">Security PIN</label>
                </div>
                <div class="sm-input-wrap">
                    <span class="sm-input-icon">
                        <svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="11" width="18" height="11" rx="2" ry="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/></svg>
                    </span>
                    <input
                        type="password"
                        name="pin"
                        id="securityPin"
                        class="sm-input"
                        inputmode="numeric"
                        minlength="4"
                        maxlength="6"
                        placeholder="••••"
                        oninput="smClearError()"
                        required
                    >
                    <button type="button" class="sm-pin-toggle" id="togglePinBtn" onclick="smTogglePin()">SHOW</button>
                </div>
            </div>

            <button type="submit" id="openConfirmBtn" class="sm-submit-btn">
                <svg width="19" height="19" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><path d="M22 2L11 13"/><path d="M22 2L15 22l-4-9-9-4 20-7z"/></svg>
                <span>SEND MONEY NOW</span>
            </button>
        </form>
    </div>
</div>

<!-- Confirmation Modal -->
<div class="sm-modal-backdrop" id="confirmTransferModal" onclick="if(event.target===this) smCloseConfirmModal()">
    <div class="sm-modal-card">
        <div class="sm-modal-head">
            <h3>Confirm Balance Transfer</h3>
        </div>
        <div class="sm-modal-body">
            <div class="sm-confirm-row">
                <span>Recipient</span>
                <strong id="cfRecipient">-</strong>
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
                <strong id="cfTotal" style="color:#1d4ed8;font-size:15px;">৳0.00</strong>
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
        main: Number({{ json_encode($mainBal) }}) || 0,
        drive: Number({{ json_encode($driveBal) }}) || 0
    };
    const SM_RATE_PER_1000 = Number({{ json_encode($ratePer1000) }}) || 0;
    const SM_CHECK_URL = {{ json_encode(route('user.check-username')) }};

    let smVerifiedUsername = '';
    let smVerifyTimer = null;
    let smConfirmedOnce = false;

    function fmtBdt(num) {
        const n = Number(num) || 0;
        return '৳' + n.toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    }

    function getFromWallet() {
        const el = document.querySelector('input[name="from_wallet"]:checked');
        return el && el.value === 'drive' ? 'drive' : 'main';
    }

    function getToWallet() {
        const el = document.querySelector('input[name="to_wallet"]:checked');
        return el && el.value === 'main' ? 'main' : 'drive';
    }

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
        errEl.style.display = 'block';
        errEl.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
    }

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
            bannerEl.innerHTML = 'My ' + fromLabel + ' Balance &rarr; Receiver ' + toLabel + ' Balance';
        }

        const amtInput = document.getElementById('transferAmount');
        const rawVal = amtInput ? parseFloat(amtInput.value) : 0;
        const amt = (!isNaN(rawVal) && rawVal > 0) ? Math.round(rawVal * 100) / 100 : 0;
        const charge = Math.round(((amt / 1000) * SM_RATE_PER_1000) * 100) / 100;
        const total = Math.round((amt + charge) * 100) / 100;

        const currentBal = SM_WALLETS[fromW] || 0;
        const remain = Math.round((currentBal - total) * 100) / 100;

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
            amtInput.value = String(val);
            amtInput.dispatchEvent(new Event('input', { bubbles: true }));
        }
        window.smSyncAll();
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

    function runUsernameCheck() {
        const userInput = document.getElementById('recipientUsername');
        const box = document.getElementById('userVerifyBox');
        if (!userInput || !box) return Promise.resolve(false);

        const clean = userInput.value.trim().replace(/^@+/, '');
        smVerifiedUsername = '';

        if (!clean) {
            box.className = 'sm-verify-box';
            box.textContent = '';
            return Promise.resolve(false);
        }

        box.className = 'sm-verify-box checking';
        box.textContent = 'ইউজার যাচাই করা হচ্ছে...';

        const url = SM_CHECK_URL + (SM_CHECK_URL.indexOf('?') === -1 ? '?' : '&') + 'username=' + encodeURIComponent(clean);

        return fetch(url, {
            method: 'GET',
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
            if (data && data.valid) {
                smVerifiedUsername = data.username || clean;
                box.className = 'sm-verify-box valid';
                box.innerHTML = '&#10003; ' + (data.message || ('Verified Registered User: ' + smVerifiedUsername));
                return true;
            }
            box.className = 'sm-verify-box invalid';
            box.innerHTML = '&#10005; ' + ((data && data.message) || 'রেজিস্টার্ড ইউজার পাওয়া যায়নি!');
            return false;
        })
        .catch(function () {
            box.className = 'sm-verify-box invalid';
            box.innerHTML = '&#10005; ইউজার যাচাই করতে সমস্যা হয়েছে।';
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

    window.smCloseConfirmModal = function () {
        const modal = document.getElementById('confirmTransferModal');
        if (modal) modal.classList.remove('open');
    };

    window.smFinalSubmit = function () {
        if (smConfirmedOnce) return;
        smConfirmedOnce = true;

        const form = document.getElementById('sendMoneyForm');
        const confirmBtn = document.getElementById('confirmSubmitBtn');
        const mainBtn = document.getElementById('openConfirmBtn');

        if (confirmBtn) {
            confirmBtn.disabled = true;
            confirmBtn.textContent = 'Sending...';
        }
        if (mainBtn) {
            mainBtn.disabled = true;
        }

        window.smCloseConfirmModal();
        if (form) {
            HTMLFormElement.prototype.submit.call(form);
        }
    };

    document.addEventListener('DOMContentLoaded', function () {
        window.smSyncAll();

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
                if (pinVal.length < 4 || pinVal.length > 6) {
                    smShowError('সঠিক 4 থেকে 6 সংখ্যার Security PIN দিন।');
                    if (pInput) pInput.focus();
                    return;
                }

                const fromW = getFromWallet();
                const toW = getToWallet();
                const fromLabel = fromW === 'drive' ? 'Drive' : 'Main';
                const toLabel = toW === 'drive' ? 'Drive' : 'Main';

                const cleanAmt = Math.round(amt * 100) / 100;
                const charge = Math.round(((cleanAmt / 1000) * SM_RATE_PER_1000) * 100) / 100;
                const total = Math.round((cleanAmt + charge) * 100) / 100;
                const currentBal = SM_WALLETS[fromW] || 0;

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
                document.getElementById('cfRoute').textContent = fromLabel + ' → ' + toLabel;
                document.getElementById('cfAmount').textContent = fmtBdt(cleanAmt);
                document.getElementById('cfCharge').textContent = fmtBdt(charge);
                document.getElementById('cfTotal').textContent = fmtBdt(total);

                const modal = document.getElementById('confirmTransferModal');
                if (modal) modal.classList.add('open');
            });
        }
    });
})();
</script>
</body>
</html>
