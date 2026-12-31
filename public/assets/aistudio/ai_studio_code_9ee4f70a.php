@extends('admin.layouts.admin')

@section('title', 'Deposit & Commission Settings')
@section('page_title', 'Deposit & Commission Settings')

@section('content')
@php
    $totalLevels = $levels->count();
    $activeLevels = $levels->filter(fn ($l) => (bool) $l->status)->count();
    $selfRegLevels = $levels->filter(fn ($l) => (bool) $l->allow_self_registration)->count();
    $maxMainCommission = $levels->reduce(function ($carry, $l) {
        return max(
            $carry,
            (float) ($l->bkash_main_commission ?? 0),
            (float) ($l->nagad_main_commission ?? 0),
            (float) ($l->rocket_main_commission ?? 0)
        );
    }, 0.0);
    $nextRankOrder = ((int) ($levels->max('rank_order') ?? 0)) + 1;
@endphp

<style>
    /* Scoped exclusively to Reseller Levels page so admin layout styles remain untouched */
    .rl-page {
        --rl-bg: #f4f7fb;
        --rl-surface: #ffffff;
        --rl-surface-alt: #f8fafc;
        --rl-text: #0f172a;
        --rl-muted: #64748b;
        --rl-border: #e2e8f0;
        --rl-thead: #0f172a;
        --rl-thead-sub: #1e293b;
        --rl-primary: #2563eb;
        --rl-primary-hover: #1d4ed8;
        --rl-primary-soft: #eff6ff;
        --rl-success: #16a34a;
        --rl-success-soft: #dcfce7;
        --rl-success-text: #166534;
        --rl-warning: #d97706;
        --rl-warning-soft: #fef3c7;
        --rl-warning-text: #92400e;
        --rl-danger: #dc2626;
        --rl-danger-soft: #fee2e2;
        --rl-danger-text: #991b1b;
        --rl-row-hover: #f1f5ff;
        --rl-shadow: 0 4px 20px rgba(15, 23, 42, 0.06);
        --rl-radius: 14px;
        color: var(--rl-text);
        font-size: 13px;
        line-height: 1.45;
        width: 100%;
    }

    [data-theme="dark"] .rl-page,
    .dark .rl-page,
    body.dark-mode .rl-page,
    html.dark-mode .rl-page {
        --rl-bg: #0b1120;
        --rl-surface: #141e30;
        --rl-surface-alt: #19253b;
        --rl-text: #f1f5f9;
        --rl-muted: #94a3b8;
        --rl-border: #26344d;
        --rl-thead: #0b1120;
        --rl-thead-sub: #172338;
        --rl-primary-soft: rgba(37, 99, 235, 0.16);
        --rl-success-soft: rgba(22, 163, 74, 0.18);
        --rl-success-text: #86efac;
        --rl-warning-soft: rgba(245, 158, 11, 0.18);
        --rl-warning-text: #fcd34d;
        --rl-danger-soft: rgba(220, 38, 38, 0.18);
        --rl-danger-text: #fca5a5;
        --rl-row-hover: rgba(37, 99, 235, 0.10);
        --rl-shadow: 0 6px 24px rgba(0, 0, 0, 0.35);
    }

    .rl-page *,
    .rl-page *::before,
    .rl-page *::after {
        box-sizing: border-box;
    }

    .rl-header {
        display: flex;
        align-items: flex-start;
        justify-content: space-between;
        flex-wrap: wrap;
        gap: 14px;
        margin-bottom: 18px;
    }

    .rl-breadcrumb {
        display: flex;
        align-items: center;
        gap: 6px;
        font-size: 12px;
        color: var(--rl-muted);
        margin-bottom: 4px;
    }

    .rl-breadcrumb a {
        color: var(--rl-primary);
        text-decoration: none;
        font-weight: 600;
    }

    .rl-breadcrumb a:hover {
        text-decoration: underline;
    }

    .rl-title {
        font-size: 21px;
        font-weight: 800;
        margin: 0;
        color: var(--rl-text);
        letter-spacing: -0.01em;
    }

    .rl-subtitle {
        font-size: 12.5px;
        color: var(--rl-muted);
        margin: 3px 0 0;
    }

    .rl-header-actions {
        display: flex;
        align-items: center;
        gap: 10px;
        flex-wrap: wrap;
    }

    /* Buttons */
    .rl-btn {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        gap: 7px;
        border: 1px solid transparent;
        border-radius: 9px;
        padding: 9px 16px;
        font-size: 12.5px;
        font-weight: 600;
        cursor: pointer;
        text-decoration: none;
        transition: background-color 0.16s ease, border-color 0.16s ease, opacity 0.16s ease, transform 0.1s ease;
        white-space: nowrap;
        line-height: 1.2;
    }

    .rl-btn:active {
        transform: scale(0.98);
    }

    .rl-btn:disabled {
        opacity: 0.65;
        cursor: not-allowed;
    }

    .rl-btn svg {
        width: 15px;
        height: 15px;
        flex-shrink: 0;
    }

    .rl-btn-primary {
        background: var(--rl-primary);
        color: #fff;
        box-shadow: 0 4px 12px rgba(37, 99, 235, 0.24);
    }

    .rl-btn-primary:hover {
        background: var(--rl-primary-hover);
        color: #fff;
    }

    .rl-btn-success {
        background: var(--rl-success);
        color: #fff;
    }

    .rl-btn-success:hover {
        opacity: 0.92;
    }

    .rl-btn-ghost {
        background: var(--rl-surface);
        color: var(--rl-text);
        border-color: var(--rl-border);
    }

    .rl-btn-ghost:hover {
        background: var(--rl-surface-alt);
    }

    .rl-btn-edit {
        background: var(--rl-warning-soft);
        color: var(--rl-warning-text);
        border-color: rgba(217, 119, 6, 0.25);
        padding: 6px 10px;
        font-size: 11.5px;
        border-radius: 7px;
    }

    .rl-btn-edit:hover {
        filter: brightness(0.96);
    }

    .rl-btn-delete {
        background: var(--rl-danger-soft);
        color: var(--rl-danger-text);
        border-color: rgba(220, 38, 38, 0.22);
        padding: 6px 10px;
        font-size: 11.5px;
        border-radius: 7px;
    }

    .rl-btn-delete:hover {
        filter: brightness(0.96);
    }

    /* Alerts */
    .rl-alert {
        display: flex;
        align-items: flex-start;
        justify-content: space-between;
        gap: 12px;
        padding: 12px 15px;
        border-radius: 11px;
        margin-bottom: 16px;
        font-size: 13px;
        font-weight: 600;
        border: 1px solid transparent;
    }

    .rl-alert-content {
        display: flex;
        align-items: flex-start;
        gap: 9px;
    }

    .rl-alert-content svg {
        width: 18px;
        height: 18px;
        margin-top: 1px;
        flex-shrink: 0;
    }

    .rl-alert-success {
        background: var(--rl-success-soft);
        color: var(--rl-success-text);
        border-color: rgba(22, 163, 74, 0.28);
    }

    .rl-alert-danger {
        background: var(--rl-danger-soft);
        color: var(--rl-danger-text);
        border-color: rgba(220, 38, 38, 0.28);
    }

    .rl-alert-list {
        margin: 4px 0 0;
        padding-left: 16px;
        font-weight: 500;
    }

    .rl-alert-close {
        background: transparent;
        border: none;
        color: inherit;
        font-size: 18px;
        line-height: 1;
        cursor: pointer;
        opacity: 0.75;
        padding: 0 2px;
    }

    .rl-alert-close:hover {
        opacity: 1;
    }

    /* KPI Summary Cards */
    .rl-stats {
        display: grid;
        grid-template-columns: repeat(4, minmax(0, 1fr));
        gap: 14px;
        margin-bottom: 18px;
    }

    .rl-stat {
        background: var(--rl-surface);
        border: 1px solid var(--rl-border);
        border-radius: var(--rl-radius);
        padding: 14px 16px;
        box-shadow: var(--rl-shadow);
        display: flex;
        align-items: center;
        gap: 12px;
    }

    .rl-stat-icon {
        width: 42px;
        height: 42px;
        border-radius: 11px;
        display: flex;
        align-items: center;
        justify-content: center;
        flex-shrink: 0;
    }

    .rl-stat-icon svg {
        width: 20px;
        height: 20px;
    }

    .rl-stat-blue { background: var(--rl-primary-soft); color: var(--rl-primary); }
    .rl-stat-green { background: var(--rl-success-soft); color: var(--rl-success); }
    .rl-stat-amber { background: var(--rl-warning-soft); color: var(--rl-warning); }
    .rl-stat-indigo { background: rgba(79, 70, 229, 0.14); color: #4f46e5; }

    .rl-stat-label {
        font-size: 11.5px;
        color: var(--rl-muted);
        font-weight: 600;
    }

    .rl-stat-value {
        font-size: 20px;
        font-weight: 800;
        color: var(--rl-text);
        line-height: 1.2;
        margin-top: 2px;
    }

    /* Main Card & Toolbar */
    .rl-card {
        background: var(--rl-surface);
        border: 1px solid var(--rl-border);
        border-radius: var(--rl-radius);
        box-shadow: var(--rl-shadow);
        overflow: hidden;
    }

    .rl-toolbar {
        display: flex;
        align-items: center;
        justify-content: space-between;
        flex-wrap: wrap;
        gap: 12px;
        padding: 14px 18px;
        border-bottom: 1px solid var(--rl-border);
        background: var(--rl-surface-alt);
    }

    .rl-search-wrap {
        position: relative;
        flex: 1 1 240px;
        max-width: 340px;
    }

    .rl-search-wrap svg {
        position: absolute;
        left: 11px;
        top: 50%;
        transform: translateY(-50%);
        width: 15px;
        height: 15px;
        color: var(--rl-muted);
        pointer-events: none;
    }

    .rl-search {
        width: 100%;
        padding: 8px 12px 8px 34px;
        border-radius: 9px;
        border: 1px solid var(--rl-border);
        background: var(--rl-surface);
        color: var(--rl-text);
        font-size: 12.5px;
        outline: none;
        transition: border-color 0.16s ease, box-shadow 0.16s ease;
    }

    .rl-search:focus {
        border-color: var(--rl-primary);
        box-shadow: 0 0 0 3px rgba(37, 99, 235, 0.14);
    }

    .rl-filters {
        display: flex;
        align-items: center;
        gap: 6px;
        flex-wrap: wrap;
    }

    .rl-filter-btn {
        border: 1px solid var(--rl-border);
        background: var(--rl-surface);
        color: var(--rl-muted);
        padding: 6px 12px;
        border-radius: 999px;
        font-size: 11.5px;
        font-weight: 700;
        cursor: pointer;
        transition: all 0.15s ease;
    }

    .rl-filter-btn:hover {
        border-color: var(--rl-primary);
        color: var(--rl-primary);
    }

    .rl-filter-btn.is-active {
        background: var(--rl-primary);
        border-color: var(--rl-primary);
        color: #fff;
    }

    /* Data Table */
    .rl-table-scroll {
        width: 100%;
        overflow-x: auto;
        -webkit-overflow-scrolling: touch;
    }

    .rl-table {
        width: 100%;
        border-collapse: separate;
        border-spacing: 0;
        min-width: 1280px;
        font-size: 12.5px;
    }

    .rl-table thead th {
        background: var(--rl-thead);
        color: #f8fafc;
        font-size: 11.5px;
        font-weight: 700;
        padding: 11px 10px;
        text-align: center;
        border-bottom: 1px solid rgba(255, 255, 255, 0.12);
        border-right: 1px solid rgba(255, 255, 255, 0.08);
        white-space: nowrap;
        letter-spacing: 0.01em;
    }

    .rl-table thead tr.rl-sub-head th {
        background: var(--rl-thead-sub);
        font-size: 11px;
        padding: 8px 10px;
    }

    .rl-provider-dot {
        display: inline-block;
        width: 7px;
        height: 7px;
        border-radius: 50%;
        margin-right: 4px;
        vertical-align: middle;
    }

    .rl-dot-bkash { background: #ec4899; }
    .rl-dot-nagad { background: #f97316; }
    .rl-dot-rocket { background: #a855f7; }

    .rl-table tbody td {
        padding: 12px 10px;
        text-align: center;
        border-bottom: 1px solid var(--rl-border);
        border-right: 1px solid var(--rl-border);
        vertical-align: middle;
        white-space: nowrap;
        background: var(--rl-surface);
        color: var(--rl-text);
    }

    .rl-table tbody tr:nth-child(even) td {
        background: var(--rl-surface-alt);
    }

    .rl-table tbody tr:hover td {
        background: var(--rl-row-hover);
    }

    .rl-table tbody tr:last-child td {
        border-bottom: none;
    }

    .rl-sticky-col {
        position: sticky;
        left: 0;
        z-index: 2;
        text-align: left !important;
        min-width: 170px;
        box-shadow: 2px 0 8px rgba(15, 23, 42, 0.05);
    }

    .rl-table thead .rl-sticky-col {
        z-index: 4;
        background: var(--rl-thead);
    }

    .rl-rank-badge {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        min-width: 28px;
        height: 26px;
        padding: 0 7px;
        border-radius: 7px;
        background: var(--rl-primary-soft);
        color: var(--rl-primary);
        font-weight: 800;
        font-size: 12px;
    }

    .rl-level-name {
        font-size: 13px;
        font-weight: 700;
        color: var(--rl-text);
    }

    .rl-pill {
        display: inline-flex;
        align-items: center;
        gap: 5px;
        padding: 3px 9px;
        border-radius: 999px;
        font-size: 10.5px;
        font-weight: 700;
        line-height: 1.25;
        border: 1px solid transparent;
    }

    .rl-pill-dot {
        width: 6px;
        height: 6px;
        border-radius: 50%;
        background: currentColor;
    }

    .rl-pill-on {
        background: var(--rl-success-soft);
        color: var(--rl-success-text);
        border-color: rgba(22, 163, 74, 0.25);
    }

    .rl-pill-off {
        background: var(--rl-danger-soft);
        color: var(--rl-danger-text);
        border-color: rgba(220, 38, 38, 0.22);
    }

    .rl-pill-sm {
        font-size: 10px;
        padding: 2px 7px;
        margin-top: 4px;
    }

    .rl-toggle-btn {
        background: transparent;
        border: none;
        padding: 0;
        cursor: pointer;
    }

    .rl-toggle-btn:hover .rl-pill {
        box-shadow: 0 0 0 2px rgba(37, 99, 235, 0.2);
    }

    .rl-num-green { color: var(--rl-success); font-weight: 700; }
    .rl-num-blue { color: var(--rl-primary); font-weight: 700; }
    .rl-num-red { color: var(--rl-danger); font-weight: 700; }
    .rl-unit { display: block; font-size: 10.5px; color: var(--rl-muted); font-weight: 500; }

    .rl-actions {
        display: inline-flex;
        align-items: center;
        gap: 6px;
    }

    .rl-empty {
        padding: 40px 20px !important;
        text-align: center !important;
        color: var(--rl-muted) !important;
    }

    .rl-footer-note {
        display: flex;
        align-items: center;
        justify-content: space-between;
        flex-wrap: wrap;
        gap: 8px;
        padding: 11px 18px;
        font-size: 11.5px;
        color: var(--rl-muted);
        border-top: 1px solid var(--rl-border);
        background: var(--rl-surface-alt);
    }

    /* Modal */
    .rl-modal-backdrop {
        display: none;
        position: fixed;
        inset: 0;
        z-index: 2050;
        background: rgba(15, 23, 42, 0.62);
        backdrop-filter: blur(3px);
        align-items: center;
        justify-content: center;
        padding: 14px;
    }

    .rl-modal-backdrop.is-open {
        display: flex;
    }

    .rl-modal {
        width: 100%;
        max-width: 760px;
        max-height: 92vh;
        background: var(--rl-surface);
        border: 1px solid var(--rl-border);
        border-radius: 16px;
        box-shadow: 0 28px 60px rgba(0, 0, 0, 0.32);
        display: flex;
        flex-direction: column;
        overflow: hidden;
        animation: rlModalIn 0.18s ease-out;
    }

    @keyframes rlModalIn {
        from { opacity: 0; transform: translateY(12px) scale(0.985); }
        to { opacity: 1; transform: translateY(0) scale(1); }
    }

    .rl-modal-header {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 12px;
        padding: 15px 20px;
        background: #0f172a;
        color: #f8fafc;
    }

    .rl-modal-title {
        font-size: 15px;
        font-weight: 700;
        margin: 0;
    }

    .rl-modal-subtitle {
        font-size: 11.5px;
        color: #94a3b8;
        margin-top: 2px;
    }

    .rl-modal-close {
        width: 32px;
        height: 32px;
        border-radius: 8px;
        border: 1px solid rgba(255, 255, 255, 0.16);
        background: rgba(255, 255, 255, 0.08);
        color: #fff;
        font-size: 18px;
        line-height: 1;
        cursor: pointer;
        display: inline-flex;
        align-items: center;
        justify-content: center;
    }

    .rl-modal-close:hover {
        background: rgba(255, 255, 255, 0.18);
    }

    .rl-modal-body {
        padding: 18px 20px;
        overflow-y: auto;
        flex: 1 1 auto;
    }

    .rl-section-title {
        display: flex;
        align-items: center;
        gap: 8px;
        font-size: 11.5px;
        font-weight: 800;
        text-transform: uppercase;
        letter-spacing: 0.05em;
        color: var(--rl-primary);
        margin: 18px 0 10px;
        padding-bottom: 6px;
        border-bottom: 1px solid var(--rl-border);
    }

    .rl-section-title:first-child {
        margin-top: 0;
    }

    .rl-form-grid {
        display: grid;
        grid-template-columns: repeat(3, minmax(0, 1fr));
        gap: 12px;
    }

    .rl-field {
        display: flex;
        flex-direction: column;
        gap: 5px;
    }

    .rl-field label {
        font-size: 11.5px;
        font-weight: 600;
        color: var(--rl-muted);
    }

    .rl-input {
        width: 100%;
        padding: 9px 11px;
        border: 1px solid var(--rl-border);
        border-radius: 8px;
        background: var(--rl-surface-alt);
        color: var(--rl-text);
        font-size: 13px;
        outline: none;
        transition: border-color 0.15s ease, box-shadow 0.15s ease;
    }

    .rl-input:focus {
        border-color: var(--rl-primary);
        background: var(--rl-surface);
        box-shadow: 0 0 0 3px rgba(37, 99, 235, 0.14);
    }

    .rl-modal-footer {
        display: flex;
        align-items: center;
        justify-content: flex-end;
        gap: 10px;
        padding: 13px 20px;
        border-top: 1px solid var(--rl-border);
        background: var(--rl-surface-alt);
    }

    @media (max-width: 992px) {
        .rl-stats {
            grid-template-columns: repeat(2, minmax(0, 1fr));
        }
    }

    @media (max-width: 680px) {
        .rl-form-grid {
            grid-template-columns: repeat(2, minmax(0, 1fr));
        }
    }

    @media (max-width: 520px) {
        .rl-stats {
            grid-template-columns: 1fr;
        }
        .rl-form-grid {
            grid-template-columns: 1fr;
        }
        .rl-header-actions {
            width: 100%;
        }
        .rl-header-actions .rl-btn {
            flex: 1 1 auto;
        }
    }
</style>

<div class="rl-page" id="rlPageRoot">
    <!-- Page Header -->
    <div class="rl-header">
        <div>
            <nav class="rl-breadcrumb" aria-label="Breadcrumb">
                <a href="{{ route('admin.dashboard') }}">Dashboard</a>
                <span>/</span>
                <span>Administration</span>
                <span>/</span>
                <span>Deposit &amp; Commission Settings</span>
            </nav>
            <h1 class="rl-title">Deposit &amp; Commission Settings</h1>
            <p class="rl-subtitle">Manage reseller levels, registration fees, Add Money bonus percentages, and service charges.</p>
        </div>

        <div class="rl-header-actions">
            <a href="{{ route('admin.dashboard') }}" class="rl-btn rl-btn-ghost">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <path d="M19 12H5M12 19l-7-7 7-7"/>
                </svg>
                Dashboard
            </a>
            <button type="button" class="rl-btn rl-btn-primary" id="rlAddNewBtn">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <path d="M12 5v14M5 12h14"/>
                </svg>
                Add New Level
            </button>
        </div>
    </div>

    <!-- Flash Messages -->
    @if(session('success'))
        <div class="rl-alert rl-alert-success" role="status">
            <div class="rl-alert-content">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <circle cx="12" cy="12" r="10"/>
                    <path d="m9 12 2 2 4-4"/>
                </svg>
                <span>{{ session('success') }}</span>
            </div>
            <button type="button" class="rl-alert-close" onclick="this.parentElement.remove()" aria-label="Dismiss">&times;</button>
        </div>
    @endif

    @if(session('error'))
        <div class="rl-alert rl-alert-danger" role="alert">
            <div class="rl-alert-content">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <circle cx="12" cy="12" r="10"/>
                    <path d="m15 9-6 6M9 9l6 6"/>
                </svg>
                <span>{{ session('error') }}</span>
            </div>
            <button type="button" class="rl-alert-close" onclick="this.parentElement.remove()" aria-label="Dismiss">&times;</button>
        </div>
    @endif

    @if($errors->any())
        <div class="rl-alert rl-alert-danger" role="alert">
            <div class="rl-alert-content">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <path d="M10.29 3.86 1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0Z"/>
                    <line x1="12" y1="9" x2="12" y2="13"/>
                    <line x1="12" y1="17" x2="12.01" y2="17"/>
                </svg>
                <div>
                    <div>Please fix the following validation {{ $errors->count() > 1 ? 'errors' : 'error' }}:</div>
                    @if($errors->count() > 1)
                        <ul class="rl-alert-list">
                            @foreach($errors->all() as $err)
                                <li>{{ $err }}</li>
                            @endforeach
                        </ul>
                    @else
                        <div>{{ $errors->first() }}</div>
                    @endif
                </div>
            </div>
            <button type="button" class="rl-alert-close" onclick="this.parentElement.remove()" aria-label="Dismiss">&times;</button>
        </div>
    @endif

    <!-- KPI Summary Strip -->
    <div class="rl-stats">
        <div class="rl-stat">
            <div class="rl-stat-icon rl-stat-blue">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <path d="m12 2 10 5-10 5L2 7l10-5Z"/>
                    <path d="m2 17 10 5 10-5M2 12l10 5 10-5"/>
                </svg>
            </div>
            <div>
                <div class="rl-stat-label">Total Levels</div>
                <div class="rl-stat-value">{{ $totalLevels }}</div>
            </div>
        </div>

        <div class="rl-stat">
            <div class="rl-stat-icon rl-stat-green">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"/>
                    <polyline points="22 4 12 14.01 9 11.01"/>
                </svg>
            </div>
            <div>
                <div class="rl-stat-label">Active Levels</div>
                <div class="rl-stat-value">{{ $activeLevels }}</div>
            </div>
        </div>

        <div class="rl-stat">
            <div class="rl-stat-icon rl-stat-amber">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/>
                    <circle cx="9" cy="7" r="4"/>
                    <line x1="19" y1="8" x2="19" y2="14"/>
                    <line x1="22" y1="11" x2="16" y2="11"/>
                </svg>
            </div>
            <div>
                <div class="rl-stat-label">Self Registration ON</div>
                <div class="rl-stat-value">{{ $selfRegLevels }}</div>
            </div>
        </div>

        <div class="rl-stat">
            <div class="rl-stat-icon rl-stat-indigo">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <line x1="19" y1="5" x2="5" y2="19"/>
                    <circle cx="6.5" cy="6.5" r="2.5"/>
                    <circle cx="17.5" cy="17.5" r="2.5"/>
                </svg>
            </div>
            <div>
                <div class="rl-stat-label">Top Main Bonus</div>
                <div class="rl-stat-value">{{ number_format($maxMainCommission, 2) }}%</div>
            </div>
        </div>
    </div>

    <!-- Table Card -->
    <div class="rl-card">
        <div class="rl-toolbar">
            <div class="rl-search-wrap">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <circle cx="11" cy="11" r="8"/>
                    <path d="m21 21-4.3-4.3"/>
                </svg>
                <input type="search" id="rlSearchInput" class="rl-search" placeholder="Search by level name or rank ID..." autocomplete="off">
            </div>

            <div class="rl-filters" role="group" aria-label="Filter levels">
                <button type="button" class="rl-filter-btn is-active" data-filter="all">All ({{ $totalLevels }})</button>
                <button type="button" class="rl-filter-btn" data-filter="active">Active ({{ $activeLevels }})</button>
                <button type="button" class="rl-filter-btn" data-filter="inactive">Inactive ({{ $totalLevels - $activeLevels }})</button>
                <button type="button" class="rl-filter-btn" data-filter="selfreg">Self Reg ON ({{ $selfRegLevels }})</button>
            </div>
        </div>

        <div class="rl-table-scroll">
            <table class="rl-table" id="rlLevelsTable">
                <thead>
                    <tr>
                        <th rowspan="2">Rank</th>
                        <th rowspan="2" class="rl-sticky-col">Level</th>
                        <th rowspan="2">Registration</th>
                        <th rowspan="2">Add User</th>
                        <th colspan="3">Main Balance Add Money (%)</th>
                        <th colspan="3">Drive Balance Add Money (%)</th>
                        <th rowspan="2">Send<br>Money</th>
                        <th rowspan="2">Cash<br>Out</th>
                        <th rowspan="2">Bank</th>
                        <th rowspan="2">Pay<br>Bill</th>
                        <th rowspan="2">Referral</th>
                        <th rowspan="2">Status</th>
                        <th rowspan="2">Actions</th>
                    </tr>
                    <tr class="rl-sub-head">
                        <th><span class="rl-provider-dot rl-dot-bkash"></span>bKash</th>
                        <th><span class="rl-provider-dot rl-dot-nagad"></span>Nagad</th>
                        <th><span class="rl-provider-dot rl-dot-rocket"></span>Rocket</th>
                        <th><span class="rl-provider-dot rl-dot-bkash"></span>bKash</th>
                        <th><span class="rl-provider-dot rl-dot-nagad"></span>Nagad</th>
                        <th><span class="rl-provider-dot rl-dot-rocket"></span>Rocket</th>
                    </tr>
                </thead>
                <tbody id="rlTableBody">
                    @forelse($levels as $level)
                        <tr data-rl-row
                            data-search="{{ strtolower(($level->rank_order ?? '') . ' ' . ($level->name ?? '')) }}"
                            data-active="{{ (bool) $level->status ? '1' : '0' }}"
                            data-selfreg="{{ (bool) $level->allow_self_registration ? '1' : '0' }}">
                            <td>
                                <span class="rl-rank-badge">{{ (int) $level->rank_order }}</span>
                            </td>
                            <td class="rl-sticky-col">
                                <div class="rl-level-name">{{ $level->name }}</div>
                                @if($level->allow_self_registration)
                                    <span class="rl-pill rl-pill-on rl-pill-sm">Self Reg: ON</span>
                                @else
                                    <span class="rl-pill rl-pill-off rl-pill-sm">Self Reg: OFF</span>
                                @endif
                            </td>
                            <td>
                                <strong>{{ number_format((float) $level->registration_fee, 2) }}</strong>
                                <span class="rl-unit">TK</span>
                            </td>
                            <td>
                                <strong>{{ number_format((float) $level->add_user_fee, 2) }}</strong>
                                <span class="rl-unit">TK</span>
                            </td>

                            <!-- Main Balance Commission -->
                            <td class="rl-num-green">{{ number_format((float) $level->bkash_main_commission, 2) }}%</td>
                            <td class="rl-num-green">{{ number_format((float) $level->nagad_main_commission, 2) }}%</td>
                            <td class="rl-num-green">{{ number_format((float) $level->rocket_main_commission, 2) }}%</td>

                            <!-- Drive Balance Commission -->
                            <td>{{ number_format((float) $level->bkash_drive_commission, 2) }}%</td>
                            <td>{{ number_format((float) $level->nagad_drive_commission, 2) }}%</td>
                            <td>{{ number_format((float) $level->rocket_drive_commission, 2) }}%</td>

                            <!-- Charges & Referral -->
                            <td class="rl-num-blue">
                                {{ number_format((float) $level->send_money_charge, 2) }}
                                <span class="rl-unit">/1000</span>
                            </td>
                            <td class="rl-num-red">
                                {{ number_format((float) $level->cash_out_charge, 2) }}
                                <span class="rl-unit">/1000</span>
                            </td>
                            <td>
                                {{ number_format((float) $level->bank_charge, 2) }}
                                <span class="rl-unit">TK</span>
                            </td>
                            <td>
                                {{ number_format((float) $level->pay_bill_charge, 2) }}
                                <span class="rl-unit">TK</span>
                            </td>
                            <td>
                                <strong>{{ number_format((float) $level->referral_bonus, 2) }}</strong>
                                <span class="rl-unit">TK</span>
                            </td>

                            <!-- Status Toggle -->
                            <td>
                                <form method="POST" action="{{ route('admin.reseller-levels.toggle', $level->id) }}">
                                    @csrf
                                    @method('PATCH')
                                    <button type="submit" class="rl-toggle-btn" title="Click to toggle status">
                                        @if($level->status)
                                            <span class="rl-pill rl-pill-on">
                                                <span class="rl-pill-dot"></span>Active
                                            </span>
                                        @else
                                            <span class="rl-pill rl-pill-off">
                                                <span class="rl-pill-dot"></span>Inactive
                                            </span>
                                        @endif
                                    </button>
                                </form>
                            </td>

                            <!-- Actions -->
                            <td>
                                <div class="rl-actions">
                                    <button type="button"
                                        class="rl-btn rl-btn-edit"
                                        data-level="{{ json_encode($level) }}"
                                        data-update-url="{{ route('admin.reseller-levels.update', $level->id) }}"
                                        onclick="rlOpenEditModal(this)"
                                        title="Edit {{ $level->name }}">
                                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                            <path d="M12 20h9"/>
                                            <path d="M16.5 3.5a2.12 2.12 0 1 1 3 3L7 19l-4 1 1-4Z"/>
                                        </svg>
                                        Edit
                                    </button>

                                    <form method="POST"
                                          action="{{ route('admin.reseller-levels.destroy', $level->id) }}"
                                          data-level-name="{{ $level->name }}"
                                          onsubmit="return rlConfirmDelete(this)">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="rl-btn rl-btn-delete" title="Delete {{ $level->name }}">
                                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                                <polyline points="3 6 5 6 21 6"/>
                                                <path d="M19 6l-1 14a2 2 0 0 1-2 2H8a2 2 0 0 1-2-2L5 6"/>
                                                <path d="M10 11v6M14 11v6"/>
                                                <path d="M9 6V4a1 1 0 0 1 1-1h4a1 1 0 0 1 1 1v2"/>
                                            </svg>
                                            Delete
                                        </button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr id="rlEmptyDbRow">
                            <td colspan="17" class="rl-empty">
                                No reseller levels found. Click <strong>Add New Level</strong> above to create your first tier.
                            </td>
                        </tr>
                    @endforelse
                    <tr id="rlNoMatchRow" style="display: none;">
                        <td colspan="17" class="rl-empty">
                            No levels match your current search or filter.
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>

        <div class="rl-footer-note">
            <span id="rlVisibleCount">Showing {{ $totalLevels }} of {{ $totalLevels }} levels</span>
            <span>Tip: Click any <strong>Active / Inactive</strong> pill to toggle status immediately.</span>
        </div>
    </div>
</div>

<!-- Add / Edit Modal -->
<div class="rl-modal-backdrop" id="rlLevelModal" role="dialog" aria-modal="true" aria-labelledby="rlModalTitle">
    <div class="rl-modal">
        <div class="rl-modal-header">
            <div>
                <h2 class="rl-modal-title" id="rlModalTitle">Add New Level &amp; Commission</h2>
                <div class="rl-modal-subtitle" id="rlModalSubtitle">Configure registration fees, Add Money bonuses, and charges.</div>
            </div>
            <button type="button" class="rl-modal-close" id="rlCloseModalBtn" aria-label="Close modal">&times;</button>
        </div>

        <form id="rlLevelForm" method="POST" action="{{ route('admin.reseller-levels.store') }}">
            @csrf
            <input type="hidden" name="_method" id="rlFormMethod" value="POST">

            <div class="rl-modal-body">
                <div class="rl-section-title">1. Basic Level &amp; Registration Fees</div>
                <div class="rl-form-grid">
                    <div class="rl-field">
                        <label for="rl_f_name">Level Name *</label>
                        <input type="text" name="name" id="rl_f_name" class="rl-input" placeholder="e.g. Dealer" required>
                    </div>
                    <div class="rl-field">
                        <label for="rl_f_rank">Rank Order (ID) *</label>
                        <input type="number" name="rank_order" id="rl_f_rank" class="rl-input" value="{{ $nextRankOrder }}" min="1" required>
                    </div>
                    <div class="rl-field">
                        <label for="rl_f_self_reg">Self Registration *</label>
                        <select name="allow_self_registration" id="rl_f_self_reg" class="rl-input">
                            <option value="1">Allowed (ON)</option>
                            <option value="0">Disabled (OFF)</option>
                        </select>
                    </div>
                    <div class="rl-field">
                        <label for="rl_f_reg_fee">Registration Fee (TK) *</label>
                        <input type="number" step="0.01" name="registration_fee" id="rl_f_reg_fee" class="rl-input" value="0.00" min="0" required>
                    </div>
                    <div class="rl-field">
                        <label for="rl_f_add_user">Add User Fee (TK) *</label>
                        <input type="number" step="0.01" name="add_user_fee" id="rl_f_add_user" class="rl-input" value="0.00" min="0" required>
                    </div>
                    <div class="rl-field">
                        <label for="rl_f_status">Status *</label>
                        <select name="status" id="rl_f_status" class="rl-input">
                            <option value="1">Active</option>
                            <option value="0">Inactive</option>
                        </select>
                    </div>
                </div>

                <div class="rl-section-title">2. Main Balance Add Money Commission (%)</div>
                <div class="rl-form-grid">
                    <div class="rl-field">
                        <label for="rl_f_bkash_main">bKash Main (%)</label>
                        <input type="number" step="0.01" name="bkash_main_commission" id="rl_f_bkash_main" class="rl-input" value="0.00" min="0" max="100" required>
                    </div>
                    <div class="rl-field">
                        <label for="rl_f_nagad_main">Nagad Main (%)</label>
                        <input type="number" step="0.01" name="nagad_main_commission" id="rl_f_nagad_main" class="rl-input" value="0.00" min="0" max="100" required>
                    </div>
                    <div class="rl-field">
                        <label for="rl_f_rocket_main">Rocket Main (%)</label>
                        <input type="number" step="0.01" name="rocket_main_commission" id="rl_f_rocket_main" class="rl-input" value="0.00" min="0" max="100" required>
                    </div>
                </div>

                <div class="rl-section-title">3. Drive Balance Add Money Commission (%)</div>
                <div class="rl-form-grid">
                    <div class="rl-field">
                        <label for="rl_f_bkash_drive">bKash Drive (%)</label>
                        <input type="number" step="0.01" name="bkash_drive_commission" id="rl_f_bkash_drive" class="rl-input" value="0.00" min="0" max="100" required>
                    </div>
                    <div class="rl-field">
                        <label for="rl_f_nagad_drive">Nagad Drive (%)</label>
                        <input type="number" step="0.01" name="nagad_drive_commission" id="rl_f_nagad_drive" class="rl-input" value="0.00" min="0" max="100" required>
                    </div>
                    <div class="rl-field">
                        <label for="rl_f_rocket_drive">Rocket Drive (%)</label>
                        <input type="number" step="0.01" name="rocket_drive_commission" id="rl_f_rocket_drive" class="rl-input" value="0.00" min="0" max="100" required>
                    </div>
                </div>

                <div class="rl-section-title">4. Service Charges &amp; Referral Bonus</div>
                <div class="rl-form-grid">
                    <div class="rl-field">
                        <label for="rl_f_send_money">Send Money (/1000)</label>
                        <input type="number" step="0.01" name="send_money_charge" id="rl_f_send_money" class="rl-input" value="0.00" min="0" required>
                    </div>
                    <div class="rl-field">
                        <label for="rl_f_cash_out">Cash Out (/1000)</label>
                        <input type="number" step="0.01" name="cash_out_charge" id="rl_f_cash_out" class="rl-input" value="0.00" min="0" required>
                    </div>
                    <div class="rl-field">
                        <label for="rl_f_bank">Bank Charge (TK)</label>
                        <input type="number" step="0.01" name="bank_charge" id="rl_f_bank" class="rl-input" value="0.00" min="0" required>
                    </div>
                    <div class="rl-field">
                        <label for="rl_f_pay_bill">Pay Bill Charge (TK)</label>
                        <input type="number" step="0.01" name="pay_bill_charge" id="rl_f_pay_bill" class="rl-input" value="0.00" min="0" required>
                    </div>
                    <div class="rl-field">
                        <label for="rl_f_referral">Referral Bonus (TK)</label>
                        <input type="number" step="0.01" name="referral_bonus" id="rl_f_referral" class="rl-input" value="0.00" min="0" required>
                    </div>
                </div>
            </div>

            <div class="rl-modal-footer">
                <button type="button" class="rl-btn rl-btn-ghost" id="rlCancelModalBtn">Cancel</button>
                <button type="submit" class="rl-btn rl-btn-success" id="rlSubmitBtn">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <path d="M19 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11l5 5v11a2 2 0 0 1-2 2z"/>
                        <polyline points="17 21 17 13 7 13 7 21"/>
                        <polyline points="7 3 7 8 15 8"/>
                    </svg>
                    <span id="rlSubmitText">Save Settings</span>
                </button>
            </div>
        </form>
    </div>
</div>

<script>
    (function () {
        const modal = document.getElementById('rlLevelModal');
        const form = document.getElementById('rlLevelForm');
        const methodInput = document.getElementById('rlFormMethod');
        const modalTitle = document.getElementById('rlModalTitle');
        const modalSubtitle = document.getElementById('rlModalSubtitle');
        const submitBtn = document.getElementById('rlSubmitBtn');
        const submitText = document.getElementById('rlSubmitText');
        const addBtn = document.getElementById('rlAddNewBtn');
        const closeBtn = document.getElementById('rlCloseModalBtn');
        const cancelBtn = document.getElementById('rlCancelModalBtn');

        const storeUrl = @json(route('admin.reseller-levels.store'));
        const nextRank = {{ $nextRankOrder }};
        const totalLevels = {{ $totalLevels }};

        const fmt = (val) => Number(val ?? 0).toFixed(2);

        function setVal(id, value) {
            const el = document.getElementById(id);
            if (el) el.value = value;
        }

        function resetSubmitButton() {
            submitBtn.disabled = false;
            submitText.textContent = 'Save Settings';
        }

        function openModal() {
            resetSubmitButton();
            modal.classList.add('is-open');
            document.body.style.overflow = 'hidden';
            setTimeout(() => {
                const nameInput = document.getElementById('rl_f_name');
                if (nameInput) nameInput.focus();
            }, 60);
        }

        function closeModal() {
            modal.classList.remove('is-open');
            document.body.style.overflow = '';
        }

        function openAddModal() {
            modalTitle.textContent = 'Add New Level & Commission';
            modalSubtitle.textContent = 'Create a new reseller tier with default fee and bonus rates.';
            form.action = storeUrl;
            methodInput.value = 'POST';

            setVal('rl_f_name', '');
            setVal('rl_f_rank', nextRank);
            setVal('rl_f_self_reg', '1');
            setVal('rl_f_reg_fee', '100.00');
            setVal('rl_f_add_user', '30.00');
            setVal('rl_f_status', '1');
            setVal('rl_f_bkash_main', '2.00');
            setVal('rl_f_nagad_main', '2.00');
            setVal('rl_f_rocket_main', '2.00');
            setVal('rl_f_bkash_drive', '0.00');
            setVal('rl_f_nagad_drive', '0.00');
            setVal('rl_f_rocket_drive', '0.00');
            setVal('rl_f_send_money', '15.00');
            setVal('rl_f_cash_out', '20.00');
            setVal('rl_f_bank', '10.00');
            setVal('rl_f_pay_bill', '10.00');
            setVal('rl_f_referral', '15.00');

            openModal();
        }

        window.rlOpenEditModal = function (btn) {
            let level;
            try {
                level = JSON.parse(btn.dataset.level || '{}');
            } catch (e) {
                return;
            }

            modalTitle.textContent = 'Edit Level — ' + (level.name || '');
            modalSubtitle.textContent = 'Update commission percentages, fees, and registration rules.';
            form.action = btn.dataset.updateUrl || storeUrl;
            methodInput.value = 'PUT';

            setVal('rl_f_name', level.name ?? '');
            setVal('rl_f_rank', level.rank_order ?? 1);
            setVal('rl_f_self_reg', level.allow_self_registration ? '1' : '0');
            setVal('rl_f_reg_fee', fmt(level.registration_fee));
            setVal('rl_f_add_user', fmt(level.add_user_fee));
            setVal('rl_f_status', level.status ? '1' : '0');
            setVal('rl_f_bkash_main', fmt(level.bkash_main_commission));
            setVal('rl_f_nagad_main', fmt(level.nagad_main_commission));
            setVal('rl_f_rocket_main', fmt(level.rocket_main_commission));
            setVal('rl_f_bkash_drive', fmt(level.bkash_drive_commission));
            setVal('rl_f_nagad_drive', fmt(level.nagad_drive_commission));
            setVal('rl_f_rocket_drive', fmt(level.rocket_drive_commission));
            setVal('rl_f_send_money', fmt(level.send_money_charge));
            setVal('rl_f_cash_out', fmt(level.cash_out_charge));
            setVal('rl_f_bank', fmt(level.bank_charge));
            setVal('rl_f_pay_bill', fmt(level.pay_bill_charge));
            setVal('rl_f_referral', fmt(level.referral_bonus));

            openModal();
        };

        window.rlConfirmDelete = function (deleteForm) {
            const name = deleteForm.dataset.levelName || 'this level';
            return window.confirm('Are you sure you want to delete "' + name + '"? This action cannot be undone.');
        };

        if (addBtn) addBtn.addEventListener('click', openAddModal);
        if (closeBtn) closeBtn.addEventListener('click', closeModal);
        if (cancelBtn) cancelBtn.addEventListener('click', closeModal);

        modal.addEventListener('click', function (e) {
            if (e.target === modal) closeModal();
        });

        document.addEventListener('keydown', function (e) {
            if (e.key === 'Escape' && modal.classList.contains('is-open')) {
                closeModal();
            }
        });

        form.addEventListener('submit', function () {
            submitBtn.disabled = true;
            submitText.textContent = 'Saving...';
        });

        // Client-side search & filter
        const searchInput = document.getElementById('rlSearchInput');
        const filterButtons = document.querySelectorAll('.rl-filter-btn');
        const rows = Array.from(document.querySelectorAll('[data-rl-row]'));
        const noMatchRow = document.getElementById('rlNoMatchRow');
        const visibleCountEl = document.getElementById('rlVisibleCount');
        let activeFilter = 'all';

        function applyFilters() {
            const query = (searchInput ? searchInput.value : '').trim().toLowerCase();
            let visible = 0;

            rows.forEach((row) => {
                const hay = row.dataset.search || '';
                const isActive = row.dataset.active === '1';
                const isSelfReg = row.dataset.selfreg === '1';

                let filterMatch = true;
                if (activeFilter === 'active') filterMatch = isActive;
                else if (activeFilter === 'inactive') filterMatch = !isActive;
                else if (activeFilter === 'selfreg') filterMatch = isSelfReg;

                const searchMatch = !query || hay.includes(query);
                const show = filterMatch && searchMatch;
                row.style.display = show ? '' : 'none';
                if (show) visible++;
            });

            if (noMatchRow && rows.length > 0) {
                noMatchRow.style.display = visible === 0 ? '' : 'none';
            }

            if (visibleCountEl) {
                visibleCountEl.textContent = 'Showing ' + visible + ' of ' + totalLevels + ' levels';
            }
        }

        if (searchInput) searchInput.addEventListener('input', applyFilters);

        filterButtons.forEach((btn) => {
            btn.addEventListener('click', function () {
                filterButtons.forEach((b) => b.classList.remove('is-active'));
                this.classList.add('is-active');
                activeFilter = this.dataset.filter || 'all';
                applyFilters();
            });
        });
    })();
</script>
@endsection