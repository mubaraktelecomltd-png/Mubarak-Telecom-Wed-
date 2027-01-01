<!DOCTYPE html>
<html lang="bn">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>History - {{ $siteName ?? 'TELECOM MY' }}</title>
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
                radial-gradient(circle at 12% 15%, rgba(219, 234, 254, 0.78), transparent 45%),
                radial-gradient(circle at 88% 85%, rgba(226, 232, 240, 0.74), transparent 45%),
                linear-gradient(180deg, #f8fafc 0%, #eef2f6 100%);
            color: #0f172a;
            padding-bottom: 48px;
        }

        /* Full-width Topbar with Site Logo & Name */
        .hist-topbar {
            width: 100%;
            background: rgba(255, 255, 255, 0.98);
            backdrop-filter: blur(10px);
            border-bottom: 1px solid #e2e8f0;
            padding: 13px 16px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            position: sticky;
            top: 0;
            z-index: 30;
            box-shadow: 0 2px 14px rgba(15, 23, 42, 0.05);
        }

        .hist-brand {
            display: flex;
            align-items: center;
            gap: 11px;
            min-width: 0;
        }

        .hist-brand-logo {
            width: 42px;
            height: 42px;
            border-radius: 12px;
            object-fit: cover;
            border: 1px solid #cbd5e1;
            background: #ffffff;
            flex-shrink: 0;
        }

        .hist-brand-fallback {
            width: 42px;
            height: 42px;
            border-radius: 12px;
            background: linear-gradient(135deg, #e2136e, #b91c1c);
            color: #ffffff;
            font-weight: 800;
            display: grid;
            place-items: center;
            font-size: 18px;
            flex-shrink: 0;
            box-shadow: 0 4px 12px rgba(226, 19, 110, 0.25);
        }

        .hist-brand-name {
            font-weight: 800;
            font-size: 16px;
            color: #0f172a;
            letter-spacing: 0.3px;
            text-transform: uppercase;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
        }

        .hist-nav-btn {
            background: #fdf2f8;
            color: #be185d;
            border: 1px solid #fbcfe8;
            padding: 8px 15px;
            border-radius: 11px;
            font-size: 12px;
            font-weight: 700;
            text-decoration: none;
            white-space: nowrap;
            transition: background-color 0.15s ease;
        }

        .hist-nav-btn:hover {
            background: #fce7f3;
        }

        .hist-container {
            width: 100%;
            max-width: 980px;
            margin: 18px auto 0;
            padding: 0 14px;
        }

        /* Category Menu Card — Large & Crisp Icons */
        .hist-menu-card {
            width: 100%;
            background: rgba(255, 255, 255, 0.99);
            border: 1px solid #e2e8f0;
            border-radius: 24px;
            padding: 24px 16px 28px;
            box-shadow: 0 12px 32px rgba(15, 23, 42, 0.06);
        }

        .hist-menu-header {
            margin-bottom: 22px;
            padding: 0 4px;
        }

        .hist-menu-title {
            font-size: 20px;
            font-weight: 800;
            color: #1d4ed8;
        }

        .hist-grid {
            display: grid;
            grid-template-columns: repeat(4, 1fr);
            gap: 22px 12px;
        }

        @media (max-width: 420px) {
            .hist-grid {
                grid-template-columns: repeat(2, 1fr);
                gap: 16px 12px;
            }
        }

        .hist-tile {
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            text-decoration: none;
            color: #0f172a;
            background: #f8fafc;
            border: 1.5px solid #e2e8f0;
            border-radius: 22px;
            padding: 18px 10px 16px;
            gap: 11px;
            transition: transform 0.14s ease, box-shadow 0.14s ease, border-color 0.14s ease, background-color 0.14s ease;
        }

        .hist-tile:hover {
            background: #ffffff;
            border-color: #fbcfe8;
            transform: translateY(-2px);
            box-shadow: 0 10px 24px rgba(15, 23, 42, 0.09);
        }

        .hist-tile:active {
            transform: scale(0.97);
        }

        .hist-icon-box {
            width: 78px;
            height: 78px;
            border-radius: 24px;
            display: grid;
            place-items: center;
            color: #ffffff;
            position: relative;
            overflow: hidden;
            box-shadow:
                0 11px 22px rgba(15, 23, 42, 0.17),
                inset 0 1.5px 1.5px rgba(255, 255, 255, 0.5);
        }

        .hist-icon-box::after {
            content: "";
            position: absolute;
            inset: 0;
            background: linear-gradient(145deg, rgba(255, 255, 255, 0.28) 0%, rgba(255, 255, 255, 0) 56%);
            pointer-events: none;
        }

        .hist-tile-label {
            font-size: 14px;
            font-weight: 700;
            color: #1e293b;
            text-align: center;
            line-height: 1.25;
        }

        /* Search Bar */
        .hist-search-box {
            width: 100%;
            display: flex;
            align-items: center;
            background: #ffffff;
            border: 1.5px solid #cbd5e1;
            border-radius: 14px;
            padding: 5px 5px 5px 15px;
            margin-bottom: 16px;
            box-shadow: 0 4px 14px rgba(15, 23, 42, 0.04);
        }

        .hist-search-box:focus-within {
            border-color: #e2136e;
            box-shadow: 0 0 0 3px rgba(226, 19, 110, 0.12);
        }

        .hist-search-input {
            flex: 1;
            border: none;
            outline: none;
            font-size: 14px;
            color: #0f172a;
            background: transparent;
            min-width: 0;
        }

        .hist-search-input::placeholder {
            color: #64748b;
        }

        .hist-search-btn {
            width: 44px;
            height: 40px;
            border: none;
            border-radius: 10px;
            background: linear-gradient(135deg, #e2136e, #be185d);
            color: #ffffff;
            display: grid;
            place-items: center;
            cursor: pointer;
            flex-shrink: 0;
        }

        /* bKash-Style Statement Row Card */
        .bk-tx-card {
            width: 100%;
            background: #ffffff;
            border: 1px solid #e2e8f0;
            border-radius: 18px;
            padding: 15px 16px;
            margin-bottom: 11px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
            cursor: pointer;
            box-shadow: 0 6px 18px rgba(15, 23, 42, 0.04);
            transition: transform 0.12s ease, box-shadow 0.12s ease, border-color 0.12s ease;
        }

        .bk-tx-card:hover {
            transform: translateY(-1px);
            border-color: #fbcfe8;
            box-shadow: 0 10px 24px rgba(15, 23, 42, 0.07);
        }

        .bk-tx-card:active {
            transform: scale(0.99);
        }

        .bk-tx-left {
            display: flex;
            align-items: center;
            gap: 13px;
            min-width: 0;
        }

        .bk-tx-avatar {
            width: 50px;
            height: 50px;
            border-radius: 50%;
            display: grid;
            place-items: center;
            flex-shrink: 0;
            font-weight: 800;
        }

        .bk-tx-avatar.debit {
            background: #fff1f2;
            color: #e11d48;
            border: 1.5px solid #fecdd3;
        }

        .bk-tx-avatar.credit {
            background: #f0fdf4;
            color: #16a34a;
            border: 1.5px solid #bbf7d0;
        }

        .bk-tx-title {
            font-size: 15px;
            font-weight: 800;
            color: #0f172a;
            word-break: break-word;
            line-height: 1.3;
        }

        .bk-tx-meta {
            font-size: 12px;
            color: #64748b;
            margin-top: 3px;
            line-height: 1.4;
        }

        .bk-tx-note-preview {
            font-size: 12px;
            color: #b91c1c;
            font-weight: 600;
            margin-top: 3px;
            line-height: 1.35;
        }

        .bk-tx-right {
            text-align: right;
            flex-shrink: 0;
        }

        .bk-amt-debit {
            font-size: 15px;
            font-weight: 800;
            color: #dc2626;
        }

        .bk-amt-credit {
            font-size: 15px;
            font-weight: 800;
            color: #16a34a;
        }

        .bk-amt-neutral {
            font-size: 14px;
            font-weight: 700;
            color: #475569;
        }

        .bk-tx-sub-right {
            font-size: 11px;
            color: #64748b;
            margin-top: 3px;
            font-weight: 600;
        }

        .bk-status-pill {
            display: inline-block;
            margin-top: 4px;
            font-size: 11px;
            font-weight: 800;
        }

        /* Empty Card */
        .hist-empty-card {
            width: 100%;
            background: #ffffff;
            border: 1px solid #e2e8f0;
            border-radius: 20px;
            padding: 34px 18px;
            text-align: center;
            box-shadow: 0 8px 22px rgba(15, 23, 42, 0.05);
        }

        .hist-empty-title {
            font-size: 20px;
            font-weight: 800;
            color: #ea580c;
        }

        /* bKash-Style Receipt Modal */
        .bk-modal-backdrop {
            position: fixed;
            inset: 0;
            background: rgba(15, 23, 42, 0.56);
            backdrop-filter: blur(4px);
            display: none;
            align-items: center;
            justify-content: center;
            padding: 16px;
            z-index: 60;
        }

        .bk-modal-backdrop.open {
            display: flex;
        }

        .bk-modal-card {
            width: 100%;
            max-width: 440px;
            background: #ffffff;
            border-radius: 22px;
            overflow: hidden;
            box-shadow: 0 24px 48px rgba(15, 23, 42, 0.25);
            animation: bkPop 0.16s ease-out;
        }

        @keyframes bkPop {
            from { opacity: 0; transform: scale(0.96); }
            to { opacity: 1; transform: scale(1); }
        }

        .bk-modal-head {
            background: linear-gradient(135deg, #e2136e, #be185d);
            color: #ffffff;
            padding: 16px 18px;
            display: flex;
            align-items: center;
            justify-content: space-between;
        }

        .bk-modal-head-title {
            font-size: 16px;
            font-weight: 800;
        }

        .bk-modal-close {
            width: 32px;
            height: 32px;
            border: none;
            border-radius: 50%;
            background: rgba(255, 255, 255, 0.2);
            color: #ffffff;
            font-size: 18px;
            font-weight: 700;
            cursor: pointer;
            display: grid;
            place-items: center;
        }

        .bk-modal-body {
            padding: 18px;
        }

        .bk-modal-amount-box {
            text-align: center;
            padding-bottom: 14px;
            margin-bottom: 14px;
            border-bottom: 1px dashed #cbd5e1;
        }

        .bk-modal-amount {
            font-size: 26px;
            font-weight: 900;
        }

        .bk-modal-amount.debit { color: #dc2626; }
        .bk-modal-amount.credit { color: #16a34a; }
        .bk-modal-amount.neutral { color: #334155; }

        .bk-modal-title {
            font-size: 14px;
            font-weight: 700;
            color: #0f172a;
            margin-top: 4px;
        }

        .bk-detail-row {
            display: flex;
            justify-content: space-between;
            align-items: flex-start;
            gap: 12px;
            padding: 8px 0;
            border-bottom: 1px solid #f1f5f9;
            font-size: 13px;
        }

        .bk-detail-row:last-of-type {
            border-bottom: none;
        }

        .bk-detail-label {
            color: #64748b;
            font-weight: 600;
        }

        .bk-detail-val {
            color: #0f172a;
            font-weight: 700;
            text-align: right;
            word-break: break-word;
        }

        .bk-admin-note-box {
            margin-top: 12px;
            padding: 12px 14px;
            border-radius: 12px;
            background: #fef2f2;
            border: 1px solid #fecaca;
            color: #991b1b;
            font-size: 13px;
            line-height: 1.45;
            display: none;
        }

        .bk-admin-note-box.visible {
            display: block;
        }

        .bk-admin-note-label {
            font-size: 11px;
            font-weight: 800;
            text-transform: uppercase;
            letter-spacing: 0.4px;
            margin-bottom: 4px;
            display: block;
            color: #b91c1c;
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
@endphp

<header class="hist-topbar">
    <div class="hist-brand">
        @if($displayLogoUrl)
            <img src="{{ $displayLogoUrl }}" alt="{{ $displaySiteName }}" class="hist-brand-logo">
        @else
            <div class="hist-brand-fallback">{{ strtoupper(substr($displaySiteName, 0, 1)) }}</div>
        @endif
        <span class="hist-brand-name">{{ $displaySiteName }}</span>
    </div>

    @if($showMenuGrid)
        <a href="{{ route('user.dashboard') }}" class="hist-nav-btn">Dashboard</a>
    @else
        <a href="{{ route('user.history') }}" class="hist-nav-btn">&#8592; {{ $activeCategoryName }}</a>
    @endif
</header>

<div class="hist-container">
    @if($showMenuGrid)
        <div class="hist-menu-card">
            <div class="hist-menu-header">
                <h1 class="hist-menu-title">Recharge &amp; Bill Payments History</h1>
            </div>

            <div class="hist-grid">
                @foreach($categories as $cat)
                    <a href="{{ route('user.history', ['category' => $cat['key']]) }}" class="hist-tile">
                        <div class="hist-icon-box" style="background: {{ $cat['bg'] }};">
                            @switch($cat['icon'])
                                @case('history')
                                    <svg width="38" height="38" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.3" stroke-linecap="round" stroke-linejoin="round"><path d="M3 12a9 9 0 1 0 9-9 9.75 9.75 0 0 0-6.74 2.74L3 8"/><path d="M3 3v5h5"/><path d="M12 7v5l3.5 2"/></svg>
                                    @break
                                @case('send')
                                    <svg width="38" height="38" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M22 2L11 13"/><path d="M22 2L15 22l-4-9-9-4 20-7z"/></svg>
                                    @break
                                @case('mobile')
                                    <svg width="38" height="38" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><rect x="6" y="2" width="12" height="20" rx="2.5"/><line x1="9" y1="6" x2="15" y2="6"/><path d="M12 10v5"/><path d="M9.5 12.5h5"/><circle cx="12" cy="18.5" r="0.8" fill="currentColor"/></svg>
                                    @break
                                @case('layers')
                                    <svg width="38" height="38" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><polygon points="12 2 2 7 12 12 22 7 12 2"/><polyline points="2 12 12 17 22 12"/><polyline points="2 17 12 22 22 17"/></svg>
                                    @break
                                @case('bkash')
                                    <svg width="38" height="38" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M3 11l9-7 3 6 6 2-9 8-2-6-7-3z"/><path d="M12 4l-2 10"/></svg>
                                    @break
                                @case('nagad')
                                    <svg width="38" height="38" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.3" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="9"/><path d="M13 7l-4 5h6l-4 5"/></svg>
                                    @break
                                @case('rocket')
                                    <svg width="38" height="38" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M4.5 16.5c-1.5 1.26-2 5-2 5s3.74-.5 5-2c.71-.84.7-2.13-.09-2.91a2.18 2.18 0 0 0-2.91-.09z"/><path d="m12 15-3-3a22 22 0 0 1 2-3.95A12.88 12.88 0 0 1 22 2c0 2.72-.78 7.5-6 11a22.35 22.35 0 0 1-4 2z"/><path d="M9 12H4s.55-3.03 2-4c1.62-1.08 5 0 5 0"/><path d="M12 15v5s3.03-.55 4-2c1.08-1.62 0-5 0-5"/></svg>
                                    @break
                                @default
                                    <svg width="38" height="38" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M4 2v20l2-1 2 1 2-1 2 1 2-1 2 1 2-1 2 1V2l-2 1-2-1-2 1-2-1-2 1-2-1-2 1Z"/><line x1="8" y1="8" x2="16" y2="8"/><line x1="8" y1="12" x2="16" y2="12"/><line x1="8" y1="16" x2="12" y2="16"/></svg>
                            @endswitch
                        </div>
                        <span class="hist-tile-label">{{ $cat['label'] }}</span>
                    </a>
                @endforeach
            </div>
        </div>
    @else
        <form action="{{ route('user.history') }}" method="GET" class="hist-search-box" id="historySearchForm">
            <input type="hidden" name="category" value="{{ $activeCategory }}">
            <input
                type="text"
                name="q"
                id="historySearchInput"
                class="hist-search-input"
                placeholder="Search number, TrxID, amount or note..."
                value="{{ $searchQuery }}"
                autocomplete="off"
            >
            <button type="submit" class="hist-search-btn" aria-label="Search">
                <svg width="19" height="19" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/></svg>
            </button>
        </form>

        <div id="historyListContainer">
            @forelse($transactions as $tx)
                @php
                    $isSettled = (bool) ($tx['affects_balance'] ?? false);
                    $isCredit = (bool) ($tx['is_credit'] ?? false);
                    $amtFormatted = '৳' . number_format((float) ($tx['amount'] ?? 0), 2);
                    $amountDisplay = $isSettled
                        ? (($isCredit ? '+' : '-') . $amtFormatted)
                        : $amtFormatted;
                    $amountClass = !$isSettled
                        ? 'bk-amt-neutral'
                        : ($isCredit ? 'bk-amt-credit' : 'bk-amt-debit');
                    $avatarClass = ($isSettled && $isCredit) ? 'credit' : 'debit';
                    $txModalPayload = [
                        'title'        => $tx['title'] ?? '',
                        'subtitle'     => $tx['subtitle'] ?? '',
                        'amount_text'  => $amountDisplay,
                        'amt_kind'     => !$isSettled ? 'neutral' : ($isCredit ? 'credit' : 'debit'),
                        'status'       => $tx['status_text'] ?? '',
                        'status_color' => $tx['status_color'] ?? '#0f172a',
                        'trx_id'       => $tx['trx_id'] ?? '',
                        'date'         => $tx['date_text'] ?? '',
                        'wallet'       => strtoupper((string) ($tx['wallet'] ?? 'main')) . ' WALLET',
                        'balance_step' => ($tx['math_prefix'] ?? '') . ($tx['math_after'] ?? ''),
                        'note'         => $tx['note_text'] ?? '',
                        'admin_note'   => $tx['admin_note'] ?? '',
                    ];
                @endphp

                <div
                    class="bk-tx-card"
                    data-search-text="{{ mb_strtolower($tx['title'] . ' ' . $tx['subtitle'] . ' ' . $tx['trx_id'] . ' ' . $tx['date_text'] . ' ' . $tx['note_text'] . ' ' . $tx['admin_note'] . ' ' . $tx['status_text'] . ' ' . $tx['wallet'] . ' ' . $amtFormatted) }}"
                    data-tx="{{ e(json_encode($txModalPayload, JSON_UNESCAPED_UNICODE)) }}"
                    onclick="openBkashReceipt(this)"
                >
                    <div class="bk-tx-left">
                        <div class="bk-tx-avatar {{ $avatarClass }}">
                            @if($isSettled && $isCredit)
                                <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><line x1="12" y1="19" x2="12" y2="5"/><polyline points="5 12 12 5 19 12"/></svg>
                            @else
                                <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><line x1="12" y1="5" x2="12" y2="19"/><polyline points="19 12 12 19 5 12"/></svg>
                            @endif
                        </div>
                        <div>
                            <div class="bk-tx-title">{{ $tx['title'] }}</div>
                            <div class="bk-tx-meta">{{ $tx['date_text'] }} • {{ strtoupper($tx['wallet']) }}</div>
                            <div class="bk-tx-meta">{{ $tx['math_prefix'] }}<strong>{{ $tx['math_after'] }}</strong></div>
                            @if(!empty($tx['admin_note']))
                                <div class="bk-tx-note-preview">Note: {{ $tx['admin_note'] }}</div>
                            @elseif(!empty($tx['note_text']))
                                <div class="bk-tx-meta">{{ $tx['note_text'] }}</div>
                            @endif
                        </div>
                    </div>

                    <div class="bk-tx-right">
                        <div class="{{ $amountClass }}">{{ $amountDisplay }}</div>
                        <div class="bk-tx-sub-right">TrxID: {{ $tx['trx_id'] }}</div>
                        <div class="bk-status-pill" style="color: {{ $tx['status_color'] }};">{{ $tx['status_text'] }}</div>
                    </div>
                </div>
            @empty
                <div class="hist-empty-card" id="historyServerEmpty">
                    <div class="hist-empty-title">No Result found</div>
                </div>
            @endforelse

            <div class="hist-empty-card" id="historyLiveEmpty" style="display: none;">
                <div class="hist-empty-title">No Result found</div>
            </div>
        </div>

        <!-- bKash-Style Transaction Detail Modal -->
        <div class="bk-modal-backdrop" id="bkashReceiptModal" onclick="if(event.target===this) closeBkashReceipt()">
            <div class="bk-modal-card">
                <div class="bk-modal-head">
                    <span class="bk-modal-head-title">Transaction Details</span>
                    <button type="button" class="bk-modal-close" onclick="closeBkashReceipt()" aria-label="Close">&times;</button>
                </div>
                <div class="bk-modal-body">
                    <div class="bk-modal-amount-box">
                        <div id="bkModalAmount" class="bk-modal-amount">-৳0.00</div>
                        <div id="bkModalTitle" class="bk-modal-title"></div>
                    </div>

                    <div class="bk-detail-row">
                        <span class="bk-detail-label">Status</span>
                        <span id="bkModalStatus" class="bk-detail-val"></span>
                    </div>
                    <div class="bk-detail-row">
                        <span class="bk-detail-label">Transaction ID</span>
                        <span id="bkModalTrx" class="bk-detail-val"></span>
                    </div>
                    <div class="bk-detail-row">
                        <span class="bk-detail-label">Wallet</span>
                        <span id="bkModalWallet" class="bk-detail-val"></span>
                    </div>
                    <div class="bk-detail-row">
                        <span class="bk-detail-label">Balance Flow</span>
                        <span id="bkModalFlow" class="bk-detail-val"></span>
                    </div>
                    <div class="bk-detail-row">
                        <span class="bk-detail-label">Date &amp; Time</span>
                        <span id="bkModalDate" class="bk-detail-val"></span>
                    </div>
                    <div class="bk-detail-row">
                        <span class="bk-detail-label">Details / Note</span>
                        <span id="bkModalNote" class="bk-detail-val"></span>
                    </div>

                    <div id="bkAdminNoteBox" class="bk-admin-note-box">
                        <span class="bk-admin-note-label">Admin Note / Reason</span>
                        <div id="bkAdminNoteText"></div>
                    </div>
                </div>
            </div>
        </div>

        <script>
        function openBkashReceipt(el) {
            try {
                const raw = el.getAttribute('data-tx');
                const tx = JSON.parse(raw);
                const modal = document.getElementById('bkashReceiptModal');
                const amtEl = document.getElementById('bkModalAmount');

                amtEl.textContent = tx.amount_text || '৳0.00';
                amtEl.className = 'bk-modal-amount ' + (tx.amt_kind || 'neutral');

                document.getElementById('bkModalTitle').textContent = tx.title || '';
                const stEl = document.getElementById('bkModalStatus');
                stEl.textContent = tx.status || '';
                stEl.style.color = tx.status_color || '#0f172a';

                document.getElementById('bkModalTrx').textContent = tx.trx_id || '-';
                document.getElementById('bkModalWallet').textContent = tx.wallet || '-';
                document.getElementById('bkModalFlow').textContent = tx.balance_step || '-';
                document.getElementById('bkModalDate').textContent = tx.date || '-';
                document.getElementById('bkModalNote').textContent = tx.note || '-';

                const adminBox = document.getElementById('bkAdminNoteBox');
                const adminText = document.getElementById('bkAdminNoteText');
                if (tx.admin_note && tx.admin_note.trim() !== '') {
                    adminText.textContent = tx.admin_note.trim();
                    adminBox.classList.add('visible');
                } else {
                    adminText.textContent = '';
                    adminBox.classList.remove('visible');
                }

                modal.classList.add('open');
            } catch (e) {}
        }

        function closeBkashReceipt() {
            const modal = document.getElementById('bkashReceiptModal');
            if (modal) modal.classList.remove('open');
        }

        (function () {
            const input = document.getElementById('historySearchInput');
            const cards = Array.from(document.querySelectorAll('#historyListContainer .bk-tx-card'));
            const liveEmpty = document.getElementById('historyLiveEmpty');
            if (!input || !cards.length || !liveEmpty) return;

            input.addEventListener('input', function () {
                const q = input.value.trim().toLowerCase();
                let visibleCount = 0;
                cards.forEach(function (card) {
                    const hay = card.getAttribute('data-search-text') || '';
                    const match = !q || hay.includes(q);
                    card.style.display = match ? '' : 'none';
                    if (match) visibleCount++;
                });
                liveEmpty.style.display = visibleCount === 0 ? '' : 'none';
            });
        })();
        </script>
    @endif
</div>
</body>
</html>
