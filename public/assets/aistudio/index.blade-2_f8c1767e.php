@extends('admin.layouts.admin')

@section('title', 'Login Notice Management')

@section('content')

@php
    $collection = $notices->getCollection();
    $totalNotices = $notices->total();
    $pageCount = $collection->count();
    $pageUnread = $collection->whereNull('read_at')->count();
    $pageRead = $collection->whereNotNull('read_at')->count();
    $pageReadRate = $pageCount > 0 ? (int) round(($pageRead / $pageCount) * 100) : 0;

    $pageAllUsers = $collection->filter(function ($item) {
        $rawData = $item->data ?? null;
        $meta = [];
        if (is_array($rawData)) {
            $meta = $rawData;
        } elseif (is_string($rawData) && trim($rawData) !== '') {
            $decoded = json_decode($rawData, true);
            $meta = is_array($decoded) ? $decoded : [];
        }
        $audience = strtolower((string) ($meta['audience'] ?? ''));
        return $audience === 'all' || empty($item->user_id);
    })->count();

    $pageSpecificUsers = max(0, $pageCount - $pageAllUsers);

    $canCreate = \Illuminate\Support\Facades\Route::has('admin.login-notice.create');
    $canEdit = \Illuminate\Support\Facades\Route::has('admin.login-notice.edit');
    $canMarkRead = \Illuminate\Support\Facades\Route::has('admin.login-notice.mark-read');
    $canDestroy = \Illuminate\Support\Facades\Route::has('admin.login-notice.destroy');
    $canBulkDestroy = \Illuminate\Support\Facades\Route::has('admin.login-notice.bulk-destroy');
    $canRefresh = \Illuminate\Support\Facades\Route::has('admin.login-notice.index');
    $hasDashboardIcons = \Illuminate\Support\Facades\Route::has('admin.dashboard-icons.index');

    $formatDhaka = function ($dt, string $format = 'd M Y') {
        if (!$dt) {
            return '—';
        }
        try {
            if ($dt instanceof \Carbon\CarbonInterface) {
                return $dt->copy()->timezone('Asia/Dhaka')->format($format);
            }
            return \Illuminate\Support\Carbon::parse($dt)->timezone('Asia/Dhaka')->format($format);
        } catch (\Throwable $e) {
            return '—';
        }
    };

    $humanDhaka = function ($dt) {
        if (!$dt) {
            return '';
        }
        try {
            if ($dt instanceof \Carbon\CarbonInterface) {
                return $dt->copy()->timezone('Asia/Dhaka')->diffForHumans();
            }
            return \Illuminate\Support\Carbon::parse($dt)->timezone('Asia/Dhaka')->diffForHumans();
        } catch (\Throwable $e) {
            return '';
        }
    };
@endphp

<meta http-equiv="Cache-Control" content="private, no-store, no-cache, must-revalidate">
<meta http-equiv="Pragma" content="no-cache">
<meta http-equiv="Expires" content="0">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css" crossorigin="anonymous" referrerpolicy="no-referrer">

<style>
    .ln-page {
        --ln-navy: #071949;
        --ln-navy-soft: #0b2466;
        --ln-blue: #1d4ed8;
        --ln-blue-bright: #2563eb;
        --ln-emerald: #059669;
        --ln-emerald-soft: #ecfdf5;
        --ln-danger: #dc2626;
        --ln-danger-soft: #fef2f2;
        --ln-purple: #6d28d9;
        --ln-purple-soft: #f5f3ff;
        --ln-amber: #b45309;
        --ln-amber-soft: #fffbeb;
        --ln-bg: #f4f7fc;
        --ln-surface: #ffffff;
        --ln-border: #e5ebf5;
        --ln-text: #0f172a;
        --ln-muted: #64748b;
        --ln-subtle: #94a3b8;
        --ln-radius: 18px;
        --ln-shadow: 0 8px 30px rgba(7, 25, 73, 0.055);
        --ln-shadow-hover: 0 14px 34px rgba(7, 25, 73, 0.10);
        color: var(--ln-text);
        padding-bottom: 36px;
    }

    /* Hero Header */
    .ln-hero {
        position: relative;
        overflow: hidden;
        border-radius: 22px;
        background: linear-gradient(135deg, var(--ln-navy) 0%, var(--ln-navy-soft) 52%, var(--ln-blue) 100%);
        color: #fff;
        padding: 26px 28px;
        box-shadow: 0 14px 36px rgba(7, 25, 73, 0.18);
        margin-bottom: 20px;
    }

    .ln-hero::before {
        content: "";
        position: absolute;
        top: -90px;
        right: -60px;
        width: 280px;
        height: 280px;
        border-radius: 50%;
        background: radial-gradient(circle, rgba(5, 150, 105, 0.34) 0%, rgba(5, 150, 105, 0) 70%);
        pointer-events: none;
    }

    .ln-hero::after {
        content: "";
        position: absolute;
        bottom: -110px;
        left: 24%;
        width: 300px;
        height: 220px;
        border-radius: 50%;
        background: radial-gradient(circle, rgba(96, 165, 250, 0.24) 0%, rgba(96, 165, 250, 0) 72%);
        pointer-events: none;
    }

    .ln-hero-inner {
        position: relative;
        z-index: 1;
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        justify-content: space-between;
        gap: 16px;
    }

    .ln-kicker {
        display: inline-flex;
        align-items: center;
        gap: 8px;
        padding: 6px 12px;
        border-radius: 999px;
        background: rgba(255, 255, 255, 0.13);
        border: 1px solid rgba(255, 255, 255, 0.18);
        font-size: 11px;
        font-weight: 700;
        letter-spacing: 0.7px;
        text-transform: uppercase;
        color: #dbeafe;
        margin-bottom: 10px;
    }

    .ln-kicker .dot {
        width: 7px;
        height: 7px;
        border-radius: 50%;
        background: #34d399;
        box-shadow: 0 0 0 4px rgba(52, 211, 153, 0.25);
    }

    .ln-title {
        font-size: 24px;
        font-weight: 800;
        letter-spacing: -0.5px;
        margin: 0 0 6px;
        color: #ffffff;
    }

    .ln-subtitle {
        font-size: 13px;
        color: rgba(241, 245, 249, 0.84);
        margin: 0;
        max-width: 580px;
        line-height: 1.5;
    }

    .ln-hero-actions {
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        gap: 10px;
    }

    .ln-btn-create {
        display: inline-flex;
        align-items: center;
        gap: 8px;
        background: linear-gradient(135deg, #10b981 0%, var(--ln-emerald) 100%);
        color: #fff !important;
        border: 0;
        border-radius: 12px;
        padding: 11px 18px;
        font-size: 13px;
        font-weight: 700;
        text-decoration: none;
        box-shadow: 0 8px 20px rgba(5, 150, 105, 0.32);
        transition: transform 0.18s ease, box-shadow 0.18s ease, filter 0.18s ease;
        min-height: 44px;
    }

    .ln-btn-create:hover {
        transform: translateY(-2px);
        box-shadow: 0 12px 24px rgba(5, 150, 105, 0.42);
        filter: brightness(1.03);
    }

    .ln-btn-ghost {
        display: inline-flex;
        align-items: center;
        gap: 7px;
        background: rgba(255, 255, 255, 0.12);
        color: #fff !important;
        border: 1px solid rgba(255, 255, 255, 0.24);
        border-radius: 12px;
        padding: 10px 14px;
        font-size: 12.5px;
        font-weight: 600;
        text-decoration: none;
        transition: background 0.18s ease, transform 0.18s ease;
        min-height: 44px;
    }

    .ln-btn-ghost:hover {
        background: rgba(255, 255, 255, 0.20);
        transform: translateY(-1px);
    }

    /* Alerts */
    .ln-alert {
        border-radius: 14px;
        border: 1px solid transparent;
        padding: 13px 16px;
        font-size: 13px;
        font-weight: 600;
        box-shadow: 0 4px 16px rgba(15, 23, 42, 0.04);
    }

    .ln-alert-success {
        background: #ecfdf5;
        border-color: #a7f3d0;
        color: #065f46;
    }

    .ln-alert-info {
        background: #eff6ff;
        border-color: #bfdbfe;
        color: #1e40af;
    }

    .ln-alert-danger {
        background: #fef2f2;
        border-color: #fecaca;
        color: #991b1b;
    }

    /* Cards & Stats */
    .ln-card {
        background: var(--ln-surface);
        border: 1px solid var(--ln-border);
        border-radius: var(--ln-radius);
        box-shadow: var(--ln-shadow);
    }

    .ln-stat {
        padding: 18px 19px;
        display: flex;
        align-items: center;
        gap: 14px;
        height: 100%;
        transition: transform 0.18s ease, box-shadow 0.18s ease, border-color 0.18s ease;
    }

    .ln-stat:hover {
        transform: translateY(-2px);
        box-shadow: var(--ln-shadow-hover);
        border-color: #d6e0f0;
    }

    .ln-stat-icon {
        width: 50px;
        height: 50px;
        flex: 0 0 50px;
        border-radius: 15px;
        display: flex;
        align-items: center;
        justify-content: center;
        font-size: 19px;
    }

    .ln-stat-icon.is-blue {
        background: linear-gradient(135deg, #eff6ff, #dbeafe);
        color: var(--ln-blue);
    }

    .ln-stat-icon.is-emerald {
        background: linear-gradient(135deg, #ecfdf5, #d1fae5);
        color: var(--ln-emerald);
    }

    .ln-stat-icon.is-purple {
        background: linear-gradient(135deg, #f5f3ff, #ede9fe);
        color: var(--ln-purple);
    }

    .ln-stat-icon.is-amber {
        background: linear-gradient(135deg, #fffbeb, #fef3c7);
        color: var(--ln-amber);
    }

    .ln-stat-meta {
        min-width: 0;
        flex: 1;
    }

    .ln-stat-label {
        font-size: 11.5px;
        font-weight: 600;
        color: var(--ln-muted);
        margin-bottom: 3px;
        display: flex;
        align-items: center;
        gap: 6px;
        flex-wrap: wrap;
    }

    .ln-stat-tag {
        font-size: 9.5px;
        font-weight: 700;
        padding: 2px 6px;
        border-radius: 999px;
        background: #f1f5f9;
        color: #64748b;
        text-transform: uppercase;
        letter-spacing: 0.4px;
    }

    .ln-stat-value {
        font-size: 24px;
        line-height: 1.15;
        font-weight: 800;
        color: var(--ln-navy);
        letter-spacing: -0.4px;
    }

    .ln-stat-sub {
        font-size: 11px;
        color: var(--ln-subtle);
        margin-top: 3px;
    }

    .ln-progress {
        height: 5px;
        border-radius: 999px;
        background: #e2e8f0;
        overflow: hidden;
        margin-top: 7px;
    }

    .ln-progress-bar {
        height: 100%;
        border-radius: 999px;
        background: linear-gradient(90deg, var(--ln-blue-bright), var(--ln-emerald));
        transition: width 0.35s ease;
    }

    /* Toolbar */
    .ln-toolbar {
        padding: 18px 20px;
        border-bottom: 1px solid var(--ln-border);
        background: linear-gradient(180deg, #fbfdff 0%, #ffffff 100%);
    }

    .ln-toolbar-title {
        font-size: 15.5px;
        font-weight: 800;
        color: var(--ln-navy);
        margin: 0 0 3px;
        display: flex;
        align-items: center;
        gap: 8px;
    }

    .ln-count-pill {
        display: inline-flex;
        align-items: center;
        padding: 2px 9px;
        border-radius: 999px;
        background: #eff6ff;
        color: var(--ln-blue);
        font-size: 11px;
        font-weight: 700;
    }

    .ln-toolbar-sub {
        font-size: 12px;
        color: var(--ln-muted);
        margin: 0;
    }

    .ln-search-wrap {
        position: relative;
        min-width: 240px;
        max-width: 340px;
        width: 100%;
    }

    .ln-search-wrap .ln-search-icon {
        position: absolute;
        left: 13px;
        top: 50%;
        transform: translateY(-50%);
        color: #94a3b8;
        font-size: 13px;
        pointer-events: none;
    }

    .ln-search-input {
        width: 100%;
        min-height: 42px;
        border-radius: 12px;
        border: 1px solid #dbe3f0;
        background: #f8fafd;
        padding: 9px 38px 9px 38px;
        font-size: 13px;
        color: var(--ln-text);
        transition: border-color 0.16s ease, box-shadow 0.16s ease, background 0.16s ease;
    }

    .ln-search-input:focus {
        outline: none;
        background: #fff;
        border-color: var(--ln-blue-bright);
        box-shadow: 0 0 0 3.5px rgba(37, 99, 235, 0.12);
    }

    .ln-search-clear {
        position: absolute;
        right: 8px;
        top: 50%;
        transform: translateY(-50%);
        width: 28px;
        height: 28px;
        border: 0;
        border-radius: 8px;
        background: transparent;
        color: #94a3b8;
        display: none;
        align-items: center;
        justify-content: center;
        cursor: pointer;
    }

    .ln-search-clear:hover {
        background: #e2e8f0;
        color: #334155;
    }

    .ln-filter-row {
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        justify-content: space-between;
        gap: 10px;
        margin-top: 14px;
        padding-top: 14px;
        border-top: 1px dashed #e5ebf5;
    }

    .ln-chips {
        display: flex;
        flex-wrap: wrap;
        gap: 7px;
    }

    .ln-chip {
        display: inline-flex;
        align-items: center;
        gap: 6px;
        padding: 7px 12px;
        min-height: 36px;
        border-radius: 999px;
        border: 1px solid #dbe3f0;
        background: #fff;
        color: #475569;
        font-size: 12px;
        font-weight: 700;
        cursor: pointer;
        transition: all 0.16s ease;
    }

    .ln-chip:hover {
        border-color: #93c5fd;
        color: var(--ln-blue);
        background: #f8fbff;
    }

    .ln-chip.active {
        background: var(--ln-navy);
        border-color: var(--ln-navy);
        color: #fff;
        box-shadow: 0 4px 12px rgba(7, 25, 73, 0.18);
    }

    .ln-chip .chip-num {
        font-size: 10.5px;
        font-weight: 800;
        padding: 1px 6px;
        border-radius: 999px;
        background: rgba(100, 116, 139, 0.12);
        color: #475569;
    }

    .ln-chip.active .chip-num {
        background: rgba(255, 255, 255, 0.22);
        color: #fff;
    }

    /* Bulk Action Bar */
    .ln-bulk-bar {
        display: none;
        align-items: center;
        justify-content: space-between;
        flex-wrap: wrap;
        gap: 10px;
        padding: 11px 20px;
        background: linear-gradient(90deg, #eff6ff 0%, #f0fdf4 100%);
        border-bottom: 1px solid #bfdbfe;
    }

    .ln-bulk-bar.is-visible {
        display: flex;
    }

    .ln-bulk-info {
        display: inline-flex;
        align-items: center;
        gap: 8px;
        font-size: 13px;
        font-weight: 700;
        color: var(--ln-navy);
    }

    .ln-bulk-count {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        min-width: 24px;
        height: 24px;
        padding: 0 7px;
        border-radius: 999px;
        background: var(--ln-blue);
        color: #fff;
        font-size: 11.5px;
        font-weight: 800;
    }

    /* Desktop Table */
    .ln-table {
        margin: 0;
        min-width: 920px;
    }

    .ln-table thead th {
        background: #f5f8fe;
        color: #475569;
        font-size: 10.5px;
        font-weight: 800;
        letter-spacing: 0.7px;
        text-transform: uppercase;
        padding: 13px 14px;
        border-bottom: 1px solid var(--ln-border);
        white-space: nowrap;
    }

    .ln-table tbody td {
        padding: 15px 14px;
        border-bottom: 1px solid #eef2f8;
        vertical-align: middle;
    }

    .ln-table tbody tr:last-child td {
        border-bottom: 0;
    }

    .ln-table tbody tr {
        transition: background 0.14s ease;
    }

    .ln-table tbody tr:hover {
        background: #f8fbff;
    }

    .ln-table tbody tr.is-unread {
        background: #fcfdff;
    }

    .ln-table tbody tr.is-selected {
        background: #eff6ff !important;
    }

    .ln-checkbox {
        width: 18px;
        height: 18px;
        cursor: pointer;
        border-radius: 5px;
        border: 1.5px solid #cbd5e1;
        accent-color: var(--ln-blue);
    }

    .ln-row-num {
        font-size: 12px;
        font-weight: 700;
        color: #94a3b8;
        font-variant-numeric: tabular-nums;
    }

    .ln-notice-head {
        display: flex;
        align-items: flex-start;
        gap: 10px;
    }

    .ln-status-dot {
        width: 9px;
        height: 9px;
        flex: 0 0 9px;
        border-radius: 50%;
        margin-top: 5px;
    }

    .ln-status-dot.unread {
        background: var(--ln-emerald);
        box-shadow: 0 0 0 4px rgba(5, 150, 105, 0.16);
    }

    .ln-status-dot.read {
        background: #cbd5e1;
    }

    .ln-notice-title {
        font-size: 13.5px;
        font-weight: 700;
        color: var(--ln-navy);
        max-width: 220px;
        overflow-wrap: anywhere;
        line-height: 1.38;
        cursor: pointer;
        transition: color 0.15s ease;
    }

    .ln-notice-title:hover {
        color: var(--ln-blue);
    }

    .ln-notice-id {
        display: inline-block;
        margin-top: 4px;
        font-size: 10.5px;
        font-weight: 600;
        color: #64748b;
        background: #f1f5f9;
        padding: 1px 7px;
        border-radius: 6px;
        font-variant-numeric: tabular-nums;
    }

    .ln-preview-text {
        max-width: 290px;
        font-size: 12.5px;
        line-height: 1.55;
        color: #475569;
        overflow-wrap: anywhere;
    }

    .ln-badge {
        display: inline-flex;
        align-items: center;
        gap: 6px;
        padding: 6px 11px;
        border-radius: 999px;
        font-size: 11px;
        font-weight: 700;
        white-space: nowrap;
    }

    .ln-badge-all {
        background: #eff6ff;
        color: #1d4ed8;
        border: 1px solid #dbeafe;
    }

    .ln-badge-user {
        background: var(--ln-purple-soft);
        color: var(--ln-purple);
        border: 1px solid #e9d5ff;
    }

    .ln-badge-unread {
        background: var(--ln-emerald-soft);
        color: #047857;
        border: 1px solid #a7f3d0;
    }

    .ln-badge-read {
        background: #f1f5f9;
        color: #475569;
        border: 1px solid #e2e8f0;
    }

    .ln-user-meta {
        display: block;
        font-size: 10.5px;
        color: var(--ln-muted);
        margin-top: 3px;
        max-width: 155px;
        overflow: hidden;
        text-overflow: ellipsis;
        white-space: nowrap;
    }

    .ln-date-main {
        font-size: 12.5px;
        font-weight: 700;
        color: #1e293b;
        white-space: nowrap;
    }

    .ln-date-time {
        font-size: 10.5px;
        color: #64748b;
        margin-top: 2px;
        white-space: nowrap;
    }

    .ln-date-rel {
        font-size: 10px;
        color: #94a3b8;
        margin-top: 2px;
        white-space: nowrap;
    }

    /* Action Buttons */
    .ln-actions {
        display: inline-flex;
        align-items: center;
        gap: 6px;
    }

    .ln-act-btn {
        width: 36px;
        height: 36px;
        padding: 0;
        border-radius: 10px;
        border: 1px solid #e2e8f0;
        background: #fff;
        color: #475569;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        font-size: 13px;
        text-decoration: none;
        cursor: pointer;
        transition: all 0.16s ease;
    }

    .ln-act-btn:hover {
        transform: translateY(-2px);
        box-shadow: 0 6px 14px rgba(15, 23, 42, 0.08);
    }

    .ln-act-view:hover {
        background: #eff6ff;
        border-color: #93c5fd;
        color: var(--ln-blue);
    }

    .ln-act-read {
        color: var(--ln-emerald);
        border-color: #bbf7d0;
        background: #f0fdf4;
    }

    .ln-act-read:hover {
        background: var(--ln-emerald);
        border-color: var(--ln-emerald);
        color: #fff;
    }

    .ln-act-edit:hover {
        background: #f5f3ff;
        border-color: #c4b5fd;
        color: var(--ln-purple);
    }

    .ln-act-delete {
        color: var(--ln-danger);
        border-color: #fecaca;
        background: #fef2f2;
    }

    .ln-act-delete:hover {
        background: var(--ln-danger);
        border-color: var(--ln-danger);
        color: #fff;
    }

    /* Mobile Cards */
    .ln-mobile-list {
        padding: 14px;
        display: flex;
        flex-direction: column;
        gap: 12px;
    }

    .ln-m-card {
        border: 1px solid var(--ln-border);
        border-radius: 16px;
        background: #fff;
        padding: 14px;
        box-shadow: 0 4px 14px rgba(7, 25, 73, 0.04);
        transition: border-color 0.16s ease, background 0.16s ease;
    }

    .ln-m-card.is-unread {
        border-left: 4px solid var(--ln-emerald);
    }

    .ln-m-card.is-selected {
        border-color: #93c5fd;
        background: #f5f9ff;
    }

    .ln-m-head {
        display: flex;
        align-items: flex-start;
        justify-content: space-between;
        gap: 10px;
        margin-bottom: 8px;
    }

    .ln-m-title {
        font-size: 14px;
        font-weight: 700;
        color: var(--ln-navy);
        line-height: 1.35;
        overflow-wrap: anywhere;
    }

    .ln-m-body {
        font-size: 12.5px;
        line-height: 1.55;
        color: #475569;
        margin: 8px 0 11px;
        overflow-wrap: anywhere;
    }

    .ln-m-badges {
        display: flex;
        flex-wrap: wrap;
        gap: 6px;
        align-items: center;
        margin-bottom: 11px;
    }

    .ln-m-footer {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 8px;
        padding-top: 10px;
        border-top: 1px dashed #e5ebf5;
        flex-wrap: wrap;
    }

    /* Empty State */
    .ln-empty {
        text-align: center;
        padding: 58px 20px;
    }

    .ln-empty-icon {
        width: 78px;
        height: 78px;
        border-radius: 24px;
        margin: 0 auto 18px;
        display: flex;
        align-items: center;
        justify-content: center;
        background: linear-gradient(135deg, #eff6ff, #e0e7ff);
        color: var(--ln-blue);
        font-size: 30px;
    }

    .ln-no-match {
        display: none;
        text-align: center;
        padding: 46px 20px;
        color: var(--ln-muted);
    }

    .ln-no-match.is-visible {
        display: block;
    }

    /* Footer / Pagination */
    .ln-pagination-bar {
        padding: 14px 20px;
        border-top: 1px solid var(--ln-border);
        background: #fbfdff;
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        justify-content: space-between;
        gap: 12px;
    }

    .ln-pagination-bar .pagination {
        margin: 0;
        gap: 4px;
    }

    .ln-pagination-bar .page-link {
        border-radius: 9px !important;
        border-color: #dbe3f0;
        color: var(--ln-navy);
        font-size: 12.5px;
        font-weight: 600;
        min-width: 36px;
        text-align: center;
    }

    .ln-pagination-bar .page-item.active .page-link {
        background: var(--ln-navy);
        border-color: var(--ln-navy);
        color: #fff;
    }

    /* Modal Polish */
    .ln-modal .modal-content {
        border: 0;
        border-radius: 20px;
        overflow: hidden;
        box-shadow: 0 24px 60px rgba(7, 25, 73, 0.22);
    }

    .ln-modal .modal-header {
        background: linear-gradient(135deg, var(--ln-navy) 0%, var(--ln-blue) 100%);
        color: #fff;
        border-bottom: 0;
        padding: 18px 22px;
    }

    .ln-modal-danger .modal-header {
        background: linear-gradient(135deg, #7f1d1d 0%, var(--ln-danger) 100%);
    }

    .ln-modal-body-box {
        background: #f8fafd;
        border: 1px solid var(--ln-border);
        border-radius: 14px;
        padding: 15px 16px;
        font-size: 13.5px;
        line-height: 1.65;
        color: #1e293b;
        white-space: pre-line;
        overflow-wrap: anywhere;
        max-height: 320px;
        overflow-y: auto;
    }

    .ln-footer-note {
        text-align: center;
        margin-top: 18px;
        font-size: 12px;
        color: #64748b;
    }

    @media (max-width: 767.98px) {
        .ln-hero {
            padding: 20px 18px;
            border-radius: 18px;
        }

        .ln-title {
            font-size: 20px;
        }

        .ln-hero-actions {
            width: 100%;
        }

        .ln-btn-create {
            flex: 1 1 auto;
            justify-content: center;
        }

        .ln-stat {
            padding: 14px;
            gap: 11px;
        }

        .ln-stat-icon {
            width: 42px;
            height: 42px;
            flex-basis: 42px;
            font-size: 16px;
            border-radius: 12px;
        }

        .ln-stat-value {
            font-size: 20px;
        }

        .ln-toolbar {
            padding: 15px;
        }

        .ln-search-wrap {
            max-width: 100%;
            min-width: 0;
        }

        .ln-pagination-bar {
            padding: 14px 15px;
            justify-content: center;
        }
    }
</style>

<div class="container-fluid py-3 ln-page">

    {{-- HERO HEADER --}}
    <div class="ln-hero">
        <div class="ln-hero-inner">
            <div>
                <div class="ln-kicker">
                    <span class="dot"></span>
                    <i class="fas fa-bell"></i>
                    <span>Notification Center</span>
                </div>
                <h1 class="ln-title">Login Notice Management</h1>
                <p class="ln-subtitle">
                    Publish, preview, filter, and manage announcements displayed to your Mubarak Telecom users on login and dashboard.
                </p>
            </div>

            <div class="ln-hero-actions">
                @if($hasDashboardIcons)
                    <a href="{{ route('admin.dashboard-icons.index') }}" class="ln-btn-ghost">
                        <i class="fas fa-icons"></i>
                        <span>Dashboard Icons</span>
                    </a>
                @endif

                @if($canRefresh)
                    <a href="{{ route('admin.login-notice.index') }}" class="ln-btn-ghost" title="Refresh Notice List">
                        <i class="fas fa-rotate-right"></i>
                        <span class="d-none d-sm-inline">Refresh</span>
                    </a>
                @endif

                @if($canCreate)
                    <a href="{{ route('admin.login-notice.create') }}" class="ln-btn-create">
                        <i class="fas fa-plus"></i>
                        <span>Create New Notice</span>
                    </a>
                @endif
            </div>
        </div>
    </div>

    {{-- FLASH ALERTS --}}
    @if(session('success'))
        <div class="alert ln-alert ln-alert-success alert-dismissible fade show d-flex align-items-center gap-2 mb-3" role="alert">
            <i class="fas fa-circle-check fa-lg"></i>
            <div class="flex-grow-1">{{ session('success') }}</div>
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
    @endif

    @if(session('info'))
        <div class="alert ln-alert ln-alert-info alert-dismissible fade show d-flex align-items-center gap-2 mb-3" role="alert">
            <i class="fas fa-circle-info fa-lg"></i>
            <div class="flex-grow-1">{{ session('info') }}</div>
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
    @endif

    @if(session('error'))
        <div class="alert ln-alert ln-alert-danger alert-dismissible fade show d-flex align-items-center gap-2 mb-3" role="alert">
            <i class="fas fa-triangle-exclamation fa-lg"></i>
            <div class="flex-grow-1">{{ session('error') }}</div>
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
    @endif

    @if($errors->any())
        <div class="alert ln-alert ln-alert-danger alert-dismissible fade show d-flex align-items-center gap-2 mb-3" role="alert">
            <i class="fas fa-circle-exclamation fa-lg"></i>
            <div class="flex-grow-1">{{ $errors->first() }}</div>
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
    @endif

    {{-- KPI STATS --}}
    <div class="row g-3 mb-4">
        <div class="col-6 col-xl-3">
            <div class="ln-card ln-stat">
                <div class="ln-stat-icon is-blue">
                    <i class="fas fa-layer-group"></i>
                </div>
                <div class="ln-stat-meta">
                    <div class="ln-stat-label">
                        <span>Total Records</span>
                        <span class="ln-stat-tag">All</span>
                    </div>
                    <div class="ln-stat-value">{{ number_format($totalNotices) }}</div>
                    <div class="ln-stat-sub">Showing {{ $pageCount }} on this page</div>
                </div>
            </div>
        </div>

        <div class="col-6 col-xl-3">
            <div class="ln-card ln-stat">
                <div class="ln-stat-icon is-emerald">
                    <i class="fas fa-envelope-open-text"></i>
                </div>
                <div class="ln-stat-meta">
                    <div class="ln-stat-label">
                        <span>Unread</span>
                        <span class="ln-stat-tag">Page</span>
                    </div>
                    <div class="ln-stat-value">{{ number_format($pageUnread) }}</div>
                    <div class="ln-stat-sub">Active pending views</div>
                </div>
            </div>
        </div>

        <div class="col-6 col-xl-3">
            <div class="ln-card ln-stat">
                <div class="ln-stat-icon is-purple">
                    <i class="fas fa-check-double"></i>
                </div>
                <div class="ln-stat-meta">
                    <div class="ln-stat-label">
                        <span>Read Rate</span>
                        <span class="ln-stat-tag">Page</span>
                    </div>
                    <div class="ln-stat-value">{{ $pageReadRate }}%</div>
                    <div class="ln-progress" aria-hidden="true">
                        <div class="ln-progress-bar" style="width: {{ $pageReadRate }}%;"></div>
                    </div>
                </div>
            </div>
        </div>

        <div class="col-6 col-xl-3">
            <div class="ln-card ln-stat">
                <div class="ln-stat-icon is-amber">
                    <i class="fas fa-bullhorn"></i>
                </div>
                <div class="ln-stat-meta">
                    <div class="ln-stat-label">
                        <span>Broadcast</span>
                        <span class="ln-stat-tag">Page</span>
                    </div>
                    <div class="ln-stat-value">{{ number_format($pageAllUsers) }}</div>
                    <div class="ln-stat-sub">{{ number_format($pageSpecificUsers) }} targeted user(s)</div>
                </div>
            </div>
        </div>
    </div>

    {{-- MAIN NOTICE PANEL --}}
    <div class="ln-card overflow-hidden">

        {{-- TOOLBAR --}}
        <div class="ln-toolbar">
            <div class="d-flex flex-wrap justify-content-between align-items-center gap-3">
                <div>
                    <h2 class="ln-toolbar-title">
                        <i class="fas fa-list-check text-primary"></i>
                        <span>Published Notices</span>
                        <span class="ln-count-pill" id="lnVisibleCount">{{ $pageCount }} shown</span>
                    </h2>
                    <p class="ln-toolbar-sub">
                        Search by title, message, ID, or user. Timestamps shown in Asia/Dhaka (BST).
                    </p>
                </div>

                @if($pageCount > 0)
                    <div class="ln-search-wrap">
                        <i class="fas fa-search ln-search-icon"></i>
                        <input type="search"
                               id="lnSearchInput"
                               class="ln-search-input"
                               placeholder="Search title, message, ID or user..."
                               autocomplete="off"
                               aria-label="Search login notices">
                        <button type="button" id="lnSearchClear" class="ln-search-clear" title="Clear search" aria-label="Clear search">
                            <i class="fas fa-times"></i>
                        </button>
                    </div>
                @endif
            </div>

            @if($pageCount > 0)
                <div class="ln-filter-row">
                    <div class="ln-chips" role="group" aria-label="Filter notices">
                        <button type="button" class="ln-chip active" data-filter="all">
                            <span>All</span>
                            <span class="chip-num">{{ $pageCount }}</span>
                        </button>
                        <button type="button" class="ln-chip" data-filter="unread">
                            <i class="fas fa-circle text-success" style="font-size:7px;"></i>
                            <span>Unread</span>
                            <span class="chip-num">{{ $pageUnread }}</span>
                        </button>
                        <button type="button" class="ln-chip" data-filter="read">
                            <i class="fas fa-check-double"></i>
                            <span>Read</span>
                            <span class="chip-num">{{ $pageRead }}</span>
                        </button>
                        <button type="button" class="ln-chip" data-filter="audience-all">
                            <i class="fas fa-users"></i>
                            <span>All Users</span>
                            <span class="chip-num">{{ $pageAllUsers }}</span>
                        </button>
                        <button type="button" class="ln-chip" data-filter="audience-user">
                            <i class="fas fa-user"></i>
                            <span>Specific User</span>
                            <span class="chip-num">{{ $pageSpecificUsers }}</span>
                        </button>
                    </div>

                    @if($canBulkDestroy)
                        <div class="d-flex align-items-center gap-2 d-md-none">
                            <label class="d-inline-flex align-items-center gap-2 mb-0 small fw-semibold text-muted" style="cursor:pointer;">
                                <input type="checkbox" class="ln-checkbox js-select-all" aria-label="Select all notices">
                                <span>Select all</span>
                            </label>
                        </div>
                    @endif
                </div>
            @endif
        </div>

        {{-- BULK ACTION BAR --}}
        @if($pageCount > 0 && $canBulkDestroy)
            <div class="ln-bulk-bar" id="lnBulkBar">
                <div class="ln-bulk-info">
                    <span class="ln-bulk-count" id="lnSelectedCount">0</span>
                    <span>notice(s) selected on this page</span>
                </div>
                <div class="d-flex align-items-center gap-2">
                    <button type="button" class="btn btn-sm btn-light border rounded-3 fw-semibold" id="lnClearSelectionBtn">
                        Clear
                    </button>
                    <button type="button" class="btn btn-sm btn-danger rounded-3 fw-semibold px-3" id="lnOpenBulkDeleteBtn">
                        <i class="fas fa-trash-alt me-1"></i>
                        Delete Selected
                    </button>
                </div>
            </div>
        @endif

        @if($pageCount > 0)

            {{-- DESKTOP TABLE VIEW --}}
            <div class="table-responsive d-none d-md-block">
                <table class="table ln-table align-middle">
                    <thead>
                        <tr>
                            @if($canBulkDestroy)
                                <th class="ps-3" style="width:44px;">
                                    <input type="checkbox" class="ln-checkbox js-select-all" title="Select all visible notices" aria-label="Select all visible notices">
                                </th>
                            @endif
                            <th class="{{ $canBulkDestroy ? '' : 'ps-3' }}" style="width:52px;">#</th>
                            <th>Notice</th>
                            <th>Message Preview</th>
                            <th>Audience</th>
                            <th>Status</th>
                            <th>Published (BST)</th>
                            <th class="text-end pe-3" style="width:180px;">Actions</th>
                        </tr>
                    </thead>

                    <tbody id="lnTableBody">
                        @foreach($notices as $notice)
                            @php
                                $rowNumber = ($notices->firstItem() ?? 1) + $loop->index;

                                $rawData = $notice->data ?? null;
                                $meta = [];
                                if (is_array($rawData)) {
                                    $meta = $rawData;
                                } elseif (is_string($rawData) && trim($rawData) !== '') {
                                    $decoded = json_decode($rawData, true);
                                    $meta = is_array($decoded) ? $decoded : [];
                                }

                                $audienceKey = strtolower((string) ($meta['audience'] ?? ''));
                                $isAllUsers = $audienceKey === 'all' || empty($notice->user_id);
                                $isUnread = empty($notice->read_at);

                                $noticeTitle = trim((string) ($notice->title ?? '')) !== '' ? (string) $notice->title : 'Untitled Notice';
                                $noticeBody = (string) ($notice->body ?? '');

                                $loadedUser = (method_exists($notice, 'relationLoaded') && $notice->relationLoaded('user')) ? $notice->user : null;
                                $audienceLabel = $isAllUsers ? 'All Users' : ('User #' . $notice->user_id);
                                $audienceSub = '';
                                if (!$isAllUsers && $loadedUser) {
                                    $audienceSub = trim((string) ($loadedUser->name ?? $loadedUser->phone ?? $loadedUser->email ?? ''));
                                }

                                $createdDate = $formatDhaka($notice->created_at, 'd M Y');
                                $createdTime = $formatDhaka($notice->created_at, 'h:i A');
                                $createdHuman = $humanDhaka($notice->created_at);
                                $readDateFull = $notice->read_at ? ($formatDhaka($notice->read_at, 'd M Y · h:i A') . ' BST') : '';

                                $searchBlob = strtolower(trim($noticeTitle . ' ' . $noticeBody . ' #' . $notice->id . ' ' . $notice->id . ' ' . $audienceLabel . ' ' . $audienceSub));
                                $deleteUrl = $canDestroy ? route('admin.login-notice.destroy', $notice->id) : '';
                                $editUrl = $canEdit ? route('admin.login-notice.edit', $notice->id) : '';
                            @endphp

                            <tr class="js-notice-item {{ $isUnread ? 'is-unread' : '' }}"
                                data-view="desktop"
                                data-id="{{ $notice->id }}"
                                data-status="{{ $isUnread ? 'unread' : 'read' }}"
                                data-audience="{{ $isAllUsers ? 'all' : 'user' }}"
                                data-search="{{ $searchBlob }}">

                                @if($canBulkDestroy)
                                    <td class="ps-3">
                                        <input type="checkbox"
                                               class="ln-checkbox js-row-check"
                                               value="{{ $notice->id }}"
                                               aria-label="Select notice #{{ $notice->id }}">
                                    </td>
                                @endif

                                <td class="{{ $canBulkDestroy ? '' : 'ps-3' }}">
                                    <span class="ln-row-num">{{ $rowNumber }}</span>
                                </td>

                                <td>
                                    <div class="ln-notice-head">
                                        <span class="ln-status-dot {{ $isUnread ? 'unread' : 'read' }}" title="{{ $isUnread ? 'Unread' : 'Read' }}"></span>
                                        <div>
                                            <div class="ln-notice-title js-open-preview"
                                                 role="button"
                                                 tabindex="0"
                                                 data-id="{{ $notice->id }}"
                                                 data-title="{{ $noticeTitle }}"
                                                 data-body="{{ $noticeBody }}"
                                                 data-audience="{{ $audienceLabel }}{{ $audienceSub !== '' ? ' · ' . $audienceSub : '' }}"
                                                 data-status="{{ $isUnread ? 'Unread' : 'Read' }}"
                                                 data-published="{{ $createdDate }} · {{ $createdTime }} BST"
                                                 data-read-at="{{ $readDateFull }}"
                                                 data-edit-url="{{ $editUrl }}"
                                                 data-delete-url="{{ $deleteUrl }}">
                                                {{ $noticeTitle }}
                                            </div>
                                            <span class="ln-notice-id">ID #{{ $notice->id }}</span>
                                        </div>
                                    </div>
                                </td>

                                <td>
                                    <div class="ln-preview-text">
                                        {{ \Illuminate\Support\Str::limit($noticeBody, 105) }}
                                    </div>
                                </td>

                                <td>
                                    @if($isAllUsers)
                                        <span class="ln-badge ln-badge-all">
                                            <i class="fas fa-users"></i>
                                            All Users
                                        </span>
                                    @else
                                        <span class="ln-badge ln-badge-user">
                                            <i class="fas fa-user"></i>
                                            User #{{ $notice->user_id }}
                                        </span>
                                        @if($audienceSub !== '')
                                            <span class="ln-user-meta" title="{{ $audienceSub }}">{{ $audienceSub }}</span>
                                        @endif
                                    @endif
                                </td>

                                <td>
                                    @if($isUnread)
                                        <span class="ln-badge ln-badge-unread">
                                            <i class="fas fa-envelope"></i>
                                            Unread
                                        </span>
                                    @else
                                        <span class="ln-badge ln-badge-read" title="{{ $readDateFull }}">
                                            <i class="fas fa-check-double"></i>
                                            Read
                                        </span>
                                    @endif
                                </td>

                                <td>
                                    <div class="ln-date-main">{{ $createdDate }}</div>
                                    <div class="ln-date-time">{{ $createdTime }}</div>
                                    @if($createdHuman !== '')
                                        <div class="ln-date-rel">{{ $createdHuman }}</div>
                                    @endif
                                </td>

                                <td class="text-end pe-3 text-nowrap">
                                    <div class="ln-actions">
                                        <button type="button"
                                                class="ln-act-btn ln-act-view js-open-preview"
                                                title="View Full Notice"
                                                aria-label="View notice #{{ $notice->id }}"
                                                data-id="{{ $notice->id }}"
                                                data-title="{{ $noticeTitle }}"
                                                data-body="{{ $noticeBody }}"
                                                data-audience="{{ $audienceLabel }}{{ $audienceSub !== '' ? ' · ' . $audienceSub : '' }}"
                                                data-status="{{ $isUnread ? 'Unread' : 'Read' }}"
                                                data-published="{{ $createdDate }} · {{ $createdTime }} BST"
                                                data-read-at="{{ $readDateFull }}"
                                                data-edit-url="{{ $editUrl }}"
                                                data-delete-url="{{ $deleteUrl }}">
                                            <i class="fas fa-eye"></i>
                                        </button>

                                        @if($canMarkRead && $isUnread)
                                            <form action="{{ route('admin.login-notice.mark-read', $notice->id) }}"
                                                  method="POST"
                                                  class="d-inline js-once-form">
                                                @csrf
                                                @method('PATCH')
                                                <button type="submit"
                                                        class="ln-act-btn ln-act-read"
                                                        title="Mark as Read"
                                                        aria-label="Mark notice #{{ $notice->id }} as read">
                                                    <i class="fas fa-check"></i>
                                                </button>
                                            </form>
                                        @endif

                                        @if($canEdit)
                                            <a href="{{ $editUrl }}"
                                               class="ln-act-btn ln-act-edit"
                                               title="Edit Notice"
                                               aria-label="Edit notice #{{ $notice->id }}">
                                                <i class="fas fa-pen"></i>
                                            </a>
                                        @endif

                                        @if($canDestroy)
                                            <button type="button"
                                                    class="ln-act-btn ln-act-delete js-open-delete"
                                                    title="Delete Notice"
                                                    aria-label="Delete notice #{{ $notice->id }}"
                                                    data-id="{{ $notice->id }}"
                                                    data-title="{{ $noticeTitle }}"
                                                    data-delete-url="{{ $deleteUrl }}">
                                                <i class="fas fa-trash-alt"></i>
                                            </button>
                                        @endif
                                    </div>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            {{-- MOBILE CARD VIEW --}}
            <div class="ln-mobile-list d-md-none" id="lnMobileList">
                @foreach($notices as $notice)
                    @php
                        $rawData = $notice->data ?? null;
                        $meta = [];
                        if (is_array($rawData)) {
                            $meta = $rawData;
                        } elseif (is_string($rawData) && trim($rawData) !== '') {
                            $decoded = json_decode($rawData, true);
                            $meta = is_array($decoded) ? $decoded : [];
                        }

                        $audienceKey = strtolower((string) ($meta['audience'] ?? ''));
                        $isAllUsers = $audienceKey === 'all' || empty($notice->user_id);
                        $isUnread = empty($notice->read_at);

                        $noticeTitle = trim((string) ($notice->title ?? '')) !== '' ? (string) $notice->title : 'Untitled Notice';
                        $noticeBody = (string) ($notice->body ?? '');

                        $loadedUser = (method_exists($notice, 'relationLoaded') && $notice->relationLoaded('user')) ? $notice->user : null;
                        $audienceLabel = $isAllUsers ? 'All Users' : ('User #' . $notice->user_id);
                        $audienceSub = '';
                        if (!$isAllUsers && $loadedUser) {
                            $audienceSub = trim((string) ($loadedUser->name ?? $loadedUser->phone ?? $loadedUser->email ?? ''));
                        }

                        $createdDate = $formatDhaka($notice->created_at, 'd M Y');
                        $createdTime = $formatDhaka($notice->created_at, 'h:i A');
                        $createdHuman = $humanDhaka($notice->created_at);
                        $readDateFull = $notice->read_at ? ($formatDhaka($notice->read_at, 'd M Y · h:i A') . ' BST') : '';

                        $searchBlob = strtolower(trim($noticeTitle . ' ' . $noticeBody . ' #' . $notice->id . ' ' . $notice->id . ' ' . $audienceLabel . ' ' . $audienceSub));
                        $deleteUrl = $canDestroy ? route('admin.login-notice.destroy', $notice->id) : '';
                        $editUrl = $canEdit ? route('admin.login-notice.edit', $notice->id) : '';
                    @endphp

                    <div class="ln-m-card js-notice-item {{ $isUnread ? 'is-unread' : '' }}"
                         data-view="mobile"
                         data-id="{{ $notice->id }}"
                         data-status="{{ $isUnread ? 'unread' : 'read' }}"
                         data-audience="{{ $isAllUsers ? 'all' : 'user' }}"
                         data-search="{{ $searchBlob }}">

                        <div class="ln-m-head">
                            <div class="d-flex align-items-start gap-2 flex-grow-1 min-w-0">
                                @if($canBulkDestroy)
                                    <input type="checkbox"
                                           class="ln-checkbox js-row-check mt-1"
                                           value="{{ $notice->id }}"
                                           aria-label="Select notice #{{ $notice->id }}">
                                @endif
                                <div class="min-w-0">
                                    <div class="ln-m-title js-open-preview"
                                         role="button"
                                         tabindex="0"
                                         data-id="{{ $notice->id }}"
                                         data-title="{{ $noticeTitle }}"
                                         data-body="{{ $noticeBody }}"
                                         data-audience="{{ $audienceLabel }}{{ $audienceSub !== '' ? ' · ' . $audienceSub : '' }}"
                                         data-status="{{ $isUnread ? 'Unread' : 'Read' }}"
                                         data-published="{{ $createdDate }} · {{ $createdTime }} BST"
                                         data-read-at="{{ $readDateFull }}"
                                         data-edit-url="{{ $editUrl }}"
                                         data-delete-url="{{ $deleteUrl }}">
                                        {{ $noticeTitle }}
                                    </div>
                                    <span class="ln-notice-id">ID #{{ $notice->id }}</span>
                                </div>
                            </div>
                        </div>

                        <div class="ln-m-body">
                            {{ \Illuminate\Support\Str::limit($noticeBody, 140) }}
                        </div>

                        <div class="ln-m-badges">
                            @if($isAllUsers)
                                <span class="ln-badge ln-badge-all">
                                    <i class="fas fa-users"></i> All Users
                                </span>
                            @else
                                <span class="ln-badge ln-badge-user">
                                    <i class="fas fa-user"></i> User #{{ $notice->user_id }}
                                </span>
                            @endif

                            @if($isUnread)
                                <span class="ln-badge ln-badge-unread">
                                    <i class="fas fa-envelope"></i> Unread
                                </span>
                            @else
                                <span class="ln-badge ln-badge-read">
                                    <i class="fas fa-check-double"></i> Read
                                </span>
                            @endif
                        </div>

                        <div class="ln-m-footer">
                            <div>
                                <div class="ln-date-main">{{ $createdDate }} · {{ $createdTime }}</div>
                                @if($createdHuman !== '')
                                    <div class="ln-date-rel">{{ $createdHuman }}</div>
                                @endif
                            </div>

                            <div class="ln-actions">
                                <button type="button"
                                        class="ln-act-btn ln-act-view js-open-preview"
                                        title="View Notice"
                                        aria-label="View notice #{{ $notice->id }}"
                                        data-id="{{ $notice->id }}"
                                        data-title="{{ $noticeTitle }}"
                                        data-body="{{ $noticeBody }}"
                                        data-audience="{{ $audienceLabel }}{{ $audienceSub !== '' ? ' · ' . $audienceSub : '' }}"
                                        data-status="{{ $isUnread ? 'Unread' : 'Read' }}"
                                        data-published="{{ $createdDate }} · {{ $createdTime }} BST"
                                        data-read-at="{{ $readDateFull }}"
                                        data-edit-url="{{ $editUrl }}"
                                        data-delete-url="{{ $deleteUrl }}">
                                    <i class="fas fa-eye"></i>
                                </button>

                                @if($canMarkRead && $isUnread)
                                    <form action="{{ route('admin.login-notice.mark-read', $notice->id) }}"
                                          method="POST"
                                          class="d-inline js-once-form">
                                        @csrf
                                        @method('PATCH')
                                        <button type="submit"
                                                class="ln-act-btn ln-act-read"
                                                title="Mark as Read"
                                                aria-label="Mark notice #{{ $notice->id }} as read">
                                            <i class="fas fa-check"></i>
                                        </button>
                                    </form>
                                @endif

                                @if($canEdit)
                                    <a href="{{ $editUrl }}"
                                       class="ln-act-btn ln-act-edit"
                                       title="Edit Notice"
                                       aria-label="Edit notice #{{ $notice->id }}">
                                        <i class="fas fa-pen"></i>
                                    </a>
                                @endif

                                @if($canDestroy)
                                    <button type="button"
                                            class="ln-act-btn ln-act-delete js-open-delete"
                                            title="Delete Notice"
                                            aria-label="Delete notice #{{ $notice->id }}"
                                            data-id="{{ $notice->id }}"
                                            data-title="{{ $noticeTitle }}"
                                            data-delete-url="{{ $deleteUrl }}">
                                        <i class="fas fa-trash-alt"></i>
                                    </button>
                                @endif
                            </div>
                        </div>
                    </div>
                @endforeach
            </div>

            {{-- NO SEARCH MATCH STATE --}}
            <div class="ln-no-match" id="lnNoMatch">
                <i class="fas fa-search fa-2x mb-2 opacity-50"></i>
                <h6 class="fw-bold text-dark mb-1">No matching notices found</h6>
                <p class="small mb-3">Try changing your search keyword or switching the active filter.</p>
                <button type="button" class="btn btn-sm btn-outline-primary rounded-3 px-3" id="lnResetFiltersBtn">
                    <i class="fas fa-rotate-left me-1"></i> Reset Filters
                </button>
            </div>

            {{-- PAGINATION --}}
            @if($notices->hasPages())
                <div class="ln-pagination-bar">
                    <div class="text-muted small">
                        Showing <strong>{{ $notices->firstItem() }}</strong> to <strong>{{ $notices->lastItem() }}</strong>
                        of <strong>{{ number_format($totalNotices) }}</strong> records
                    </div>
                    <div>
                        {{ $notices->withQueryString()->links() }}
                    </div>
                </div>
            @endif

        @else

            {{-- EMPTY STATE --}}
            <div class="ln-empty">
                <div class="ln-empty-icon">
                    <i class="far fa-bell-slash"></i>
                </div>
                <h5 class="fw-bold mb-2">No Login Notices Yet</h5>
                <p class="text-muted small mb-4 mx-auto" style="max-width:420px;">
                    You haven't published any login notices yet. Create your first announcement to inform users right after they sign in.
                </p>
                @if($canCreate)
                    <a href="{{ route('admin.login-notice.create') }}" class="ln-btn-create">
                        <i class="fas fa-plus"></i>
                        <span>Create Your First Notice</span>
                    </a>
                @endif
            </div>

        @endif

    </div>

    <div class="ln-footer-note">
        <i class="fas fa-shield-alt me-1 text-success"></i>
        Mubarak Telecom • Admin Notification Center
    </div>
</div>

{{-- SHARED HIDDEN FORMS (No nested forms) --}}
@if($canDestroy)
    <form id="lnSingleDeleteForm" method="POST" action="" class="d-none">
        @csrf
        @method('DELETE')
    </form>
@endif

@if($canBulkDestroy)
    <form id="lnBulkDeleteForm" method="POST" action="{{ route('admin.login-notice.bulk-destroy') }}" class="d-none">
        @csrf
        <div id="lnBulkIdsContainer"></div>
    </form>
@endif

{{-- PREVIEW MODAL --}}
<div class="modal fade ln-modal" id="lnPreviewModal" tabindex="-1" aria-labelledby="lnPreviewModalTitle" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <div class="modal-content">
            <div class="modal-header">
                <div>
                    <div class="small text-white-50 fw-semibold mb-1" id="lnPreviewId">Notice Preview</div>
                    <h5 class="modal-title fw-bold mb-0" id="lnPreviewModalTitle">Notice Title</h5>
                </div>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body p-4">
                <div class="d-flex flex-wrap gap-2 mb-3">
                    <span class="ln-badge ln-badge-all">
                        <i class="fas fa-users"></i>
                        <span id="lnPreviewAudience">All Users</span>
                    </span>
                    <span class="ln-badge ln-badge-unread" id="lnPreviewStatusBadge">
                        <i class="fas fa-circle" style="font-size:8px;"></i>
                        <span id="lnPreviewStatus">Unread</span>
                    </span>
                    <span class="ln-badge ln-badge-read">
                        <i class="far fa-clock"></i>
                        <span id="lnPreviewPublished">—</span>
                    </span>
                </div>

                <div class="small text-muted fw-semibold mb-2">Full Notice Message</div>
                <div class="ln-modal-body-box" id="lnPreviewBody"></div>

                <div class="small text-muted mt-3 d-none" id="lnPreviewReadAtWrap">
                    <i class="fas fa-check-double text-success me-1"></i>
                    Read at: <strong id="lnPreviewReadAt"></strong>
                </div>
            </div>
            <div class="modal-footer bg-light border-top d-flex flex-wrap justify-content-between gap-2 px-4 py-3">
                <button type="button" class="btn btn-outline-secondary rounded-3 fw-semibold" id="lnCopyBodyBtn">
                    <i class="fas fa-copy me-1"></i>
                    <span id="lnCopyBodyText">Copy Message</span>
                </button>
                <div class="d-flex flex-wrap gap-2">
                    @if($canEdit)
                        <a href="#" class="btn btn-outline-primary rounded-3 fw-semibold d-none" id="lnPreviewEditBtn">
                            <i class="fas fa-pen me-1"></i> Edit
                        </a>
                    @endif
                    @if($canDestroy)
                        <button type="button" class="btn btn-outline-danger rounded-3 fw-semibold d-none" id="lnPreviewDeleteBtn">
                            <i class="fas fa-trash-alt me-1"></i> Delete
                        </button>
                    @endif
                    <button type="button" class="btn btn-dark rounded-3 fw-semibold px-4" data-bs-dismiss="modal">Close</button>
                </div>
            </div>
        </div>
    </div>
</div>

{{-- SINGLE DELETE CONFIRM MODAL --}}
@if($canDestroy)
    <div class="modal fade ln-modal ln-modal-danger" id="lnDeleteModal" tabindex="-1" aria-labelledby="lnDeleteModalTitle" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title fw-bold mb-0" id="lnDeleteModalTitle">
                        <i class="fas fa-trash-alt me-2"></i>Delete Login Notice
                    </h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body p-4">
                    <p class="mb-2 text-dark fw-semibold">Are you sure you want to delete this notice?</p>
                    <div class="p-3 rounded-3 bg-light border mb-3">
                        <div class="small text-muted fw-semibold" id="lnDeleteNoticeId">Notice #—</div>
                        <div class="fw-bold text-dark mt-1" id="lnDeleteNoticeTitle">—</div>
                    </div>
                    <p class="small text-danger mb-0">
                        <i class="fas fa-triangle-exclamation me-1"></i>
                        This action cannot be undone.
                    </p>
                </div>
                <div class="modal-footer bg-light border-top px-4 py-3">
                    <button type="button" class="btn btn-light border rounded-3 fw-semibold" data-bs-dismiss="modal">Cancel</button>
                    <button type="button" class="btn btn-danger rounded-3 fw-semibold px-4" id="lnConfirmDeleteBtn">
                        <i class="fas fa-trash-alt me-1"></i> Yes, Delete
                    </button>
                </div>
            </div>
        </div>
    </div>
@endif

{{-- BULK DELETE CONFIRM MODAL --}}
@if($canBulkDestroy)
    <div class="modal fade ln-modal ln-modal-danger" id="lnBulkDeleteModal" tabindex="-1" aria-labelledby="lnBulkDeleteModalTitle" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title fw-bold mb-0" id="lnBulkDeleteModalTitle">
                        <i class="fas fa-layer-group me-2"></i>Delete Selected Notices
                    </h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body p-4">
                    <p class="mb-2 text-dark fw-semibold">
                        You are about to permanently delete <span class="text-danger fw-bold" id="lnBulkConfirmCount">0</span> selected notice(s).
                    </p>
                    <p class="small text-muted mb-0">
                        This action cannot be undone. Please confirm before proceeding.
                    </p>
                </div>
                <div class="modal-footer bg-light border-top px-4 py-3">
                    <button type="button" class="btn btn-light border rounded-3 fw-semibold" data-bs-dismiss="modal">Cancel</button>
                    <button type="button" class="btn btn-danger rounded-3 fw-semibold px-4" id="lnConfirmBulkDeleteBtn">
                        <i class="fas fa-trash-alt me-1"></i> Delete Selected
                    </button>
                </div>
            </div>
        </div>
    </div>
@endif

<script>
(function () {
    document.addEventListener('DOMContentLoaded', function () {
        const searchInput = document.getElementById('lnSearchInput');
        const searchClear = document.getElementById('lnSearchClear');
        const chips = document.querySelectorAll('.ln-chip[data-filter]');
        const items = document.querySelectorAll('.js-notice-item');
        const visibleCountEl = document.getElementById('lnVisibleCount');
        const noMatchEl = document.getElementById('lnNoMatch');
        const resetFiltersBtn = document.getElementById('lnResetFiltersBtn');

        const bulkBar = document.getElementById('lnBulkBar');
        const selectedCountEl = document.getElementById('lnSelectedCount');
        const selectAllBoxes = document.querySelectorAll('.js-select-all');
        const rowCheckboxes = document.querySelectorAll('.js-row-check');
        const clearSelectionBtn = document.getElementById('lnClearSelectionBtn');
        const openBulkDeleteBtn = document.getElementById('lnOpenBulkDeleteBtn');

        const singleDeleteForm = document.getElementById('lnSingleDeleteForm');
        const confirmDeleteBtn = document.getElementById('lnConfirmDeleteBtn');
        const bulkDeleteForm = document.getElementById('lnBulkDeleteForm');
        const bulkIdsContainer = document.getElementById('lnBulkIdsContainer');
        const confirmBulkDeleteBtn = document.getElementById('lnConfirmBulkDeleteBtn');
        const bulkConfirmCountEl = document.getElementById('lnBulkConfirmCount');

        let activeFilter = 'all';
        let activeDeleteUrl = '';
        let activeDeleteId = '';
        let activeDeleteTitle = '';
        let isSubmitting = false;
        const selectedIds = new Set();

        function showModal(el) {
            if (!el) return null;
            if (window.bootstrap && window.bootstrap.Modal) {
                const instance = window.bootstrap.Modal.getOrCreateInstance(el);
                instance.show();
                return instance;
            }
            return null;
        }

        function hideModal(el) {
            if (!el || !window.bootstrap || !window.bootstrap.Modal) return;
            const instance = window.bootstrap.Modal.getInstance(el);
            if (instance) instance.hide();
        }

        function resetButtons() {
            isSubmitting = false;
            if (confirmDeleteBtn) {
                confirmDeleteBtn.disabled = false;
                confirmDeleteBtn.innerHTML = '<i class="fas fa-trash-alt me-1"></i> Yes, Delete';
            }
            if (confirmBulkDeleteBtn) {
                confirmBulkDeleteBtn.disabled = false;
                confirmBulkDeleteBtn.innerHTML = '<i class="fas fa-trash-alt me-1"></i> Delete Selected';
            }
            document.querySelectorAll('.js-once-form button[type="submit"]').forEach(function (btn) {
                btn.disabled = false;
            });
        }

        window.addEventListener('pageshow', resetButtons);

        function matchesFilters(el) {
            const query = searchInput ? searchInput.value.toLowerCase().trim() : '';
            const status = el.getAttribute('data-status') || '';
            const audience = el.getAttribute('data-audience') || '';
            const blob = el.getAttribute('data-search') || '';

            if (activeFilter === 'unread' && status !== 'unread') return false;
            if (activeFilter === 'read' && status !== 'read') return false;
            if (activeFilter === 'audience-all' && audience !== 'all') return false;
            if (activeFilter === 'audience-user' && audience !== 'user') return false;
            if (query !== '' && !blob.includes(query)) return false;

            return true;
        }

        function applyFilters() {
            const visibleIds = new Set();

            items.forEach(function (el) {
                const ok = matchesFilters(el);
                el.style.display = ok ? '' : 'none';
                if (ok && el.getAttribute('data-id')) {
                    visibleIds.add(el.getAttribute('data-id'));
                }
            });

            if (visibleCountEl) {
                visibleCountEl.textContent = visibleIds.size + ' shown';
            }

            if (noMatchEl) {
                noMatchEl.classList.toggle('is-visible', items.length > 0 && visibleIds.size === 0);
            }

            if (searchClear && searchInput) {
                searchClear.style.display = searchInput.value.trim() !== '' ? 'inline-flex' : 'none';
            }

            syncSelectAllState();
        }

        function syncSelectionUI() {
            rowCheckboxes.forEach(function (cb) {
                const checked = selectedIds.has(cb.value);
                cb.checked = checked;
                const holder = cb.closest('.js-notice-item');
                if (holder) {
                    holder.classList.toggle('is-selected', checked);
                }
            });

            if (selectedCountEl) {
                selectedCountEl.textContent = String(selectedIds.size);
            }
            if (bulkBar) {
                bulkBar.classList.toggle('is-visible', selectedIds.size > 0);
            }
            syncSelectAllState();
        }

        function syncSelectAllState() {
            if (!selectAllBoxes.length) return;
            const visibleUniqueIds = new Set();
            items.forEach(function (el) {
                if (el.style.display !== 'none') {
                    const id = el.getAttribute('data-id');
                    if (id) visibleUniqueIds.add(id);
                }
            });

            let checkedVisible = 0;
            visibleUniqueIds.forEach(function (id) {
                if (selectedIds.has(id)) checkedVisible++;
            });

            const allChecked = visibleUniqueIds.size > 0 && checkedVisible === visibleUniqueIds.size;
            const someChecked = checkedVisible > 0 && checkedVisible < visibleUniqueIds.size;

            selectAllBoxes.forEach(function (box) {
                box.checked = allChecked;
                box.indeterminate = someChecked;
            });
        }

        if (searchInput) {
            searchInput.addEventListener('input', applyFilters);
        }

        if (searchClear && searchInput) {
            searchClear.addEventListener('click', function () {
                searchInput.value = '';
                applyFilters();
                searchInput.focus();
            });
        }

        chips.forEach(function (chip) {
            chip.addEventListener('click', function () {
                chips.forEach(function (c) { c.classList.remove('active'); });
                chip.classList.add('active');
                activeFilter = chip.getAttribute('data-filter') || 'all';
                applyFilters();
            });
        });

        if (resetFiltersBtn) {
            resetFiltersBtn.addEventListener('click', function () {
                if (searchInput) searchInput.value = '';
                activeFilter = 'all';
                chips.forEach(function (c) {
                    c.classList.toggle('active', c.getAttribute('data-filter') === 'all');
                });
                applyFilters();
            });
        }

        rowCheckboxes.forEach(function (cb) {
            cb.addEventListener('change', function () {
                if (cb.checked) {
                    selectedIds.add(cb.value);
                } else {
                    selectedIds.delete(cb.value);
                }
                syncSelectionUI();
            });
        });

        selectAllBoxes.forEach(function (box) {
            box.addEventListener('change', function () {
                const shouldSelect = box.checked;
                items.forEach(function (el) {
                    if (el.style.display !== 'none') {
                        const id = el.getAttribute('data-id');
                        if (!id) return;
                        if (shouldSelect) {
                            selectedIds.add(id);
                        } else {
                            selectedIds.delete(id);
                        }
                    }
                });
                syncSelectionUI();
            });
        });

        if (clearSelectionBtn) {
            clearSelectionBtn.addEventListener('click', function () {
                selectedIds.clear();
                syncSelectionUI();
            });
        }

        // Single Mark Read double-submit guard
        document.querySelectorAll('.js-once-form').forEach(function (form) {
            form.addEventListener('submit', function (e) {
                if (form.dataset.submitted === '1') {
                    e.preventDefault();
                    return;
                }
                form.dataset.submitted = '1';
                const btn = form.querySelector('button[type="submit"]');
                if (btn) btn.disabled = true;
            });
        });

        // Preview Modal (XSS-safe textContent binding)
        const previewModal = document.getElementById('lnPreviewModal');
        const previewIdEl = document.getElementById('lnPreviewId');
        const previewTitleEl = document.getElementById('lnPreviewModalTitle');
        const previewAudienceEl = document.getElementById('lnPreviewAudience');
        const previewStatusBadge = document.getElementById('lnPreviewStatusBadge');
        const previewStatusEl = document.getElementById('lnPreviewStatus');
        const previewPublishedEl = document.getElementById('lnPreviewPublished');
        const previewBodyEl = document.getElementById('lnPreviewBody');
        const previewReadAtWrap = document.getElementById('lnPreviewReadAtWrap');
        const previewReadAtEl = document.getElementById('lnPreviewReadAt');
        const previewEditBtn = document.getElementById('lnPreviewEditBtn');
        const previewDeleteBtn = document.getElementById('lnPreviewDeleteBtn');
        const copyBodyBtn = document.getElementById('lnCopyBodyBtn');
        const copyBodyText = document.getElementById('lnCopyBodyText');

        function openPreview(trigger) {
            const id = trigger.getAttribute('data-id') || '';
            const title = trigger.getAttribute('data-title') || 'Untitled Notice';
            const body = trigger.getAttribute('data-body') || '';
            const audience = trigger.getAttribute('data-audience') || 'All Users';
            const status = trigger.getAttribute('data-status') || 'Unread';
            const published = trigger.getAttribute('data-published') || '—';
            const readAt = trigger.getAttribute('data-read-at') || '';
            const editUrl = trigger.getAttribute('data-edit-url') || '';
            const deleteUrl = trigger.getAttribute('data-delete-url') || '';

            if (previewIdEl) previewIdEl.textContent = 'Login Notice #' + id;
            if (previewTitleEl) previewTitleEl.textContent = title;
            if (previewAudienceEl) previewAudienceEl.textContent = audience;
            if (previewStatusEl) previewStatusEl.textContent = status;
            if (previewPublishedEl) previewPublishedEl.textContent = published;
            if (previewBodyEl) previewBodyEl.textContent = body !== '' ? body : 'No message content.';

            if (previewStatusBadge) {
                previewStatusBadge.classList.remove('ln-badge-unread', 'ln-badge-read');
                previewStatusBadge.classList.add(status === 'Unread' ? 'ln-badge-unread' : 'ln-badge-read');
            }

            if (previewReadAtWrap && previewReadAtEl) {
                if (readAt !== '') {
                    previewReadAtEl.textContent = readAt;
                    previewReadAtWrap.classList.remove('d-none');
                } else {
                    previewReadAtWrap.classList.add('d-none');
                }
            }

            if (previewEditBtn) {
                if (editUrl !== '' && editUrl.startsWith('http') || editUrl.startsWith('/')) {
                    previewEditBtn.href = editUrl;
                    previewEditBtn.classList.remove('d-none');
                } else {
                    previewEditBtn.classList.add('d-none');
                }
            }

            if (previewDeleteBtn) {
                if (deleteUrl !== '') {
                    activeDeleteId = id;
                    activeDeleteTitle = title;
                    activeDeleteUrl = deleteUrl;
                    previewDeleteBtn.classList.remove('d-none');
                } else {
                    previewDeleteBtn.classList.add('d-none');
                }
            }

            if (copyBodyText) copyBodyText.textContent = 'Copy Message';
            showModal(previewModal);
        }

        document.querySelectorAll('.js-open-preview').forEach(function (el) {
            el.addEventListener('click', function () { openPreview(el); });
            el.addEventListener('keydown', function (e) {
                if (e.key === 'Enter' || e.key === ' ') {
                    e.preventDefault();
                    openPreview(el);
                }
            });
        });

        if (copyBodyBtn && previewBodyEl) {
            copyBodyBtn.addEventListener('click', function () {
                const text = previewBodyEl.textContent || '';
                if (!text) return;

                const onCopied = function () {
                    if (copyBodyText) copyBodyText.textContent = 'Copied!';
                    setTimeout(function () {
                        if (copyBodyText) copyBodyText.textContent = 'Copy Message';
                    }, 1800);
                };

                if (navigator.clipboard && navigator.clipboard.writeText) {
                    navigator.clipboard.writeText(text).then(onCopied).catch(function () {});
                } else {
                    const ta = document.createElement('textarea');
                    ta.value = text;
                    ta.style.position = 'fixed';
                    ta.style.opacity = '0';
                    document.body.appendChild(ta);
                    ta.select();
                    try { document.execCommand('copy'); onCopied(); } catch (err) {}
                    document.body.removeChild(ta);
                }
            });
        }

        // Single Delete Modal
        const deleteModal = document.getElementById('lnDeleteModal');
        const deleteIdEl = document.getElementById('lnDeleteNoticeId');
        const deleteTitleEl = document.getElementById('lnDeleteNoticeTitle');

        function openDeleteConfirm(id, title, url) {
            activeDeleteId = id;
            activeDeleteTitle = title;
            activeDeleteUrl = url;
            if (deleteIdEl) deleteIdEl.textContent = 'Notice #' + id;
            if (deleteTitleEl) deleteTitleEl.textContent = title;
            if (!showModal(deleteModal) && singleDeleteForm && url) {
                if (window.confirm('Are you sure you want to delete "' + title + '"?')) {
                    singleDeleteForm.action = url;
                    singleDeleteForm.submit();
                }
            }
        }

        document.querySelectorAll('.js-open-delete').forEach(function (btn) {
            btn.addEventListener('click', function () {
                openDeleteConfirm(
                    btn.getAttribute('data-id') || '',
                    btn.getAttribute('data-title') || 'Notice',
                    btn.getAttribute('data-delete-url') || ''
                );
            });
        });

        if (previewDeleteBtn) {
            previewDeleteBtn.addEventListener('click', function () {
                if (!activeDeleteUrl) return;
                hideModal(previewModal);
                setTimeout(function () {
                    openDeleteConfirm(activeDeleteId, activeDeleteTitle, activeDeleteUrl);
                }, 180);
            });
        }

        if (confirmDeleteBtn && singleDeleteForm) {
            confirmDeleteBtn.addEventListener('click', function () {
                if (isSubmitting || !activeDeleteUrl) return;
                isSubmitting = true;
                confirmDeleteBtn.disabled = true;
                confirmDeleteBtn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span> Deleting...';
                singleDeleteForm.action = activeDeleteUrl;
                singleDeleteForm.submit();
            });
        }

        // Bulk Delete Modal
        const bulkDeleteModal = document.getElementById('lnBulkDeleteModal');

        if (openBulkDeleteBtn && bulkDeleteForm && bulkIdsContainer) {
            openBulkDeleteBtn.addEventListener('click', function () {
                if (selectedIds.size === 0) return;
                if (bulkConfirmCountEl) bulkConfirmCountEl.textContent = String(selectedIds.size);
                if (!showModal(bulkDeleteModal)) {
                    if (window.confirm('Delete ' + selectedIds.size + ' selected notice(s)?')) {
                        submitBulkDelete();
                    }
                }
            });
        }

        function submitBulkDelete() {
            if (isSubmitting || !bulkDeleteForm || !bulkIdsContainer || selectedIds.size === 0) return;
            isSubmitting = true;
            if (confirmBulkDeleteBtn) {
                confirmBulkDeleteBtn.disabled = true;
                confirmBulkDeleteBtn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span> Deleting...';
            }
            bulkIdsContainer.innerHTML = '';
            selectedIds.forEach(function (id) {
                const input = document.createElement('input');
                input.type = 'hidden';
                input.name = 'ids[]';
                input.value = id;
                bulkIdsContainer.appendChild(input);
            });
            bulkDeleteForm.submit();
        }

        if (confirmBulkDeleteBtn) {
            confirmBulkDeleteBtn.addEventListener('click', submitBulkDelete);
        }
    });
})();
</script>

@endsection