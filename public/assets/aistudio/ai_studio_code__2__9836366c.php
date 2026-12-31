@extends('admin.layouts.admin')

@section('title', 'Users & Resellers Management')
@section('page_title', 'Users & Resellers Management')

@section('content')
@php
    $resolvedSiteName = $siteName ?? null;
    $resolvedSiteLogo = $siteLogo ?? null;

    if (!$resolvedSiteName || !$resolvedSiteLogo) {
        try {
            foreach (['general_settings', 'site_settings', 'settings', 'app_settings'] as $tbl) {
                if (!\Illuminate\Support\Facades\Schema::hasTable($tbl)) {
                    continue;
                }
                if ($tbl === 'site_settings'
                    && \Illuminate\Support\Facades\Schema::hasColumn($tbl, 'setting_key')
                    && \Illuminate\Support\Facades\Schema::hasColumn($tbl, 'setting_value')) {
                    if (!$resolvedSiteName) {
                        $val = \Illuminate\Support\Facades\DB::table($tbl)->where('setting_key', 'site_name')->value('setting_value');
                        if (is_string($val) && trim($val) !== '') {
                            $resolvedSiteName = trim($val);
                        }
                    }
                    if (!$resolvedSiteLogo) {
                        $logoVal = \Illuminate\Support\Facades\DB::table($tbl)
                            ->whereIn('setting_key', ['site_logo', 'logo', 'app_logo', 'brand_logo'])
                            ->value('setting_value');
                        if (is_string($logoVal) && trim($logoVal) !== '') {
                            $resolvedSiteLogo = trim($logoVal);
                        }
                    }
                } else {
                    $row = \Illuminate\Support\Facades\DB::table($tbl)->orderBy('id', 'asc')->first();
                    if ($row) {
                        if (!$resolvedSiteName) {
                            foreach (['site_name', 'app_name', 'brand_name', 'company_name', 'title', 'name'] as $col) {
                                if (isset($row->{$col}) && is_scalar($row->{$col}) && trim((string) $row->{$col}) !== '') {
                                    $resolvedSiteName = trim((string) $row->{$col});
                                    break;
                                }
                            }
                        }
                        if (!$resolvedSiteLogo) {
                            foreach (['site_logo', 'logo', 'app_logo', 'brand_logo', 'header_logo'] as $lcol) {
                                if (isset($row->{$lcol}) && is_scalar($row->{$lcol}) && trim((string) $row->{$lcol}) !== '') {
                                    $resolvedSiteLogo = trim((string) $row->{$lcol});
                                    break;
                                }
                            }
                        }
                    }
                }
                if ($resolvedSiteName && $resolvedSiteLogo) {
                    break;
                }
            }
        } catch (\Throwable $e) {
            // Silent fallback
        }
    }

    $displaySiteName = $resolvedSiteName ?: (config('app.name') ?: 'Telecom Server Pro');
    $collection = method_exists($users, 'getCollection') ? $users->getCollection() : collect($users);
    $totalAllCount = (int) ($totalAllResellers ?? (method_exists($users, 'total') ? $users->total() : $collection->count()));
    $activeAllCount = (int) ($totalActiveResellers ?? $collection->filter(fn ($u) => in_array(strtolower((string) ($u->status ?? '')), ['active', 'approved', '1'], true))->count());
    $mainBalTotal = (float) ($globalMainBalance ?? $collection->sum(fn ($u) => (float) ($u->balance ?? 0)));
    $driveBalTotal = (float) ($globalDriveBalance ?? $collection->sum(fn ($u) => (float) ($u->drive_balance ?? 0)));
    $historyRows = $walletHistory ?? [];
    $dashboardUrl = \Illuminate\Support\Facades\Route::has('admin.dashboard') ? route('admin.dashboard') : url('/admin');
    $routeMap = [
        'sub_admin' => 'admin.resellers.sub-admin',
        'house'     => 'admin.resellers.house',
        'dgm'       => 'admin.resellers.dgm',
        'dealer'    => 'admin.resellers.dealer',
        'seller'    => 'admin.resellers.seller',
        'retail'    => 'admin.resellers.retailer',
    ];
@endphp

<style>
    /* Scoped exclusively to Resellers page & its modals */
    .rs-page,
    .rs-modal-backdrop {
        --rs-surface: #ffffff;
        --rs-surface-alt: #f8fafc;
        --rs-surface-soft: #f1f5f9;
        --rs-text: #0f172a;
        --rs-muted: #64748b;
        --rs-border: #e2e8f0;
        --rs-border-strong: #cbd5e1;
        --rs-thead-bg: #0f172a;
        --rs-thead-text: #f8fafc;
        --rs-row-hover: #f1f6ff;
        --rs-primary: #2563eb;
        --rs-primary-hover: #1d4ed8;
        --rs-primary-soft: #eff6ff;
        --rs-success: #059669;
        --rs-success-soft: #dcfce7;
        --rs-success-text: #065f46;
        --rs-warning: #d97706;
        --rs-warning-soft: #fef3c7;
        --rs-warning-text: #92400e;
        --rs-danger: #dc2626;
        --rs-danger-soft: #fee2e2;
        --rs-danger-text: #991b1b;
        --rs-info: #0284c7;
        --rs-info-soft: #e0f2fe;
        --rs-info-text: #075985;
        --rs-purple: #7c3aed;
        --rs-purple-soft: #f3e8ff;
        --rs-shadow: 0 4px 20px rgba(15, 23, 42, 0.055);
        --rs-radius: 15px;
        color: var(--rs-text);
        font-size: 13.5px;
        line-height: 1.5;
    }

    .rs-page {
        width: 100%;
    }

    [data-theme="dark"] .rs-page,
    [data-theme="dark"] .rs-modal-backdrop,
    .dark .rs-page,
    .dark .rs-modal-backdrop,
    body.dark-mode .rs-page,
    body.dark-mode .rs-modal-backdrop,
    html.dark-mode .rs-page,
    html.dark-mode .rs-modal-backdrop {
        --rs-surface: #141e30;
        --rs-surface-alt: #19253b;
        --rs-surface-soft: #1f2e47;
        --rs-text: #f1f5f9;
        --rs-muted: #94a3b8;
        --rs-border: #26344d;
        --rs-border-strong: #334563;
        --rs-thead-bg: #0b1120;
        --rs-row-hover: rgba(37, 99, 235, 0.12);
        --rs-primary-soft: rgba(37, 99, 235, 0.18);
        --rs-success-soft: rgba(16, 185, 129, 0.18);
        --rs-success-text: #6ee7b7;
        --rs-warning-soft: rgba(245, 158, 11, 0.18);
        --rs-warning-text: #fcd34d;
        --rs-danger-soft: rgba(220, 38, 38, 0.18);
        --rs-danger-text: #fca5a5;
        --rs-info-soft: rgba(14, 165, 233, 0.18);
        --rs-info-text: #7dd3fc;
        --rs-purple-soft: rgba(139, 92, 246, 0.18);
        --rs-shadow: 0 8px 28px rgba(0, 0, 0, 0.36);
    }

    .rs-page *,
    .rs-page *::before,
    .rs-page *::after,
    .rs-modal-backdrop *,
    .rs-modal-backdrop *::before,
    .rs-modal-backdrop *::after {
        box-sizing: border-box;
    }

    /* Header */
    .rs-header {
        display: flex;
        align-items: flex-start;
        justify-content: space-between;
        flex-wrap: wrap;
        gap: 14px;
        margin-bottom: 18px;
    }

    .rs-breadcrumb {
        display: flex;
        align-items: center;
        gap: 6px;
        font-size: 12px;
        color: var(--rs-muted);
        margin-bottom: 4px;
    }

    .rs-breadcrumb a {
        color: var(--rs-primary);
        text-decoration: none;
        font-weight: 600;
    }

    .rs-breadcrumb a:hover {
        text-decoration: underline;
    }

    .rs-title {
        font-size: 22px;
        font-weight: 800;
        margin: 0;
        color: var(--rs-text);
        letter-spacing: -0.02em;
    }

    .rs-subtitle {
        font-size: 12.5px;
        color: var(--rs-muted);
        margin: 3px 0 0;
    }

    .rs-header-actions {
        display: flex;
        align-items: center;
        gap: 10px;
        flex-wrap: wrap;
    }

    /* Buttons */
    .rs-btn {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        gap: 7px;
        border: 1px solid transparent;
        border-radius: 10px;
        padding: 9px 16px;
        font-size: 12.5px;
        font-weight: 600;
        cursor: pointer;
        text-decoration: none;
        transition: all 0.16s ease;
        white-space: nowrap;
        line-height: 1.2;
        font-family: inherit;
    }

    .rs-btn:active { transform: scale(0.98); }
    .rs-btn:disabled { opacity: 0.65; cursor: not-allowed; }
    .rs-btn svg { width: 15px; height: 15px; flex-shrink: 0; }

    .rs-btn-sm { padding: 7px 12px; font-size: 12px; border-radius: 8px; }
    .rs-btn-primary { background: var(--rs-primary, #2563eb); color: #fff; box-shadow: 0 4px 14px rgba(37, 99, 235, 0.24); }
    .rs-btn-primary:hover { background: var(--rs-primary-hover, #1d4ed8); color: #fff; }
    .rs-btn-success { background: var(--rs-success, #059669); color: #fff; }
    .rs-btn-success:hover { filter: brightness(0.94); color: #fff; }
    .rs-btn-warning { background: #f59e0b; color: #0f172a; }
    .rs-btn-warning:hover { filter: brightness(0.95); }
    .rs-btn-danger { background: var(--rs-danger, #dc2626); color: #fff; }
    .rs-btn-danger:hover { filter: brightness(0.93); color: #fff; }
    .rs-btn-dark { background: #0f172a; color: #fff; }
    .rs-btn-dark:hover { background: #1e293b; color: #fff; }
    .rs-btn-ghost {
        background: var(--rs-surface, #ffffff);
        color: var(--rs-text, #0f172a);
        border-color: var(--rs-border, #e2e8f0);
    }
    .rs-btn-ghost:hover { background: var(--rs-surface-soft, #f1f5f9); }

    /* Alerts */
    .rs-alert {
        display: flex;
        align-items: flex-start;
        justify-content: space-between;
        gap: 12px;
        padding: 12px 16px;
        border-radius: 12px;
        margin-bottom: 16px;
        font-size: 13px;
        font-weight: 600;
        border: 1px solid transparent;
    }
    .rs-alert-body { display: flex; align-items: flex-start; gap: 9px; }
    .rs-alert-body svg { width: 18px; height: 18px; flex-shrink: 0; margin-top: 1px; }
    .rs-alert-success { background: var(--rs-success-soft); color: var(--rs-success-text); border-color: rgba(16, 185, 129, 0.3); }
    .rs-alert-danger { background: var(--rs-danger-soft); color: var(--rs-danger-text); border-color: rgba(220, 38, 38, 0.3); }
    .rs-alert-info { background: var(--rs-info-soft, #e0f2fe); color: var(--rs-info-text, #075985); border-color: rgba(14, 165, 233, 0.28); font-weight: 500; font-size: 12.5px; }
    .rs-alert-warning { background: var(--rs-warning-soft, #fef3c7); color: var(--rs-warning-text, #92400e); border-color: rgba(217, 119, 6, 0.28); font-weight: 500; font-size: 12.5px; }
    .rs-alert-list { margin: 4px 0 0; padding-left: 16px; font-weight: 500; }
    .rs-alert-close { background: none; border: none; color: inherit; font-size: 19px; line-height: 1; cursor: pointer; opacity: 0.7; }
    .rs-alert-close:hover { opacity: 1; }

    /* KPI Grid */
    .rs-kpis {
        display: grid;
        grid-template-columns: repeat(4, minmax(0, 1fr));
        gap: 14px;
        margin-bottom: 18px;
    }

    .rs-kpi {
        background: var(--rs-surface);
        border: 1px solid var(--rs-border);
        border-radius: var(--rs-radius);
        padding: 16px 18px;
        box-shadow: var(--rs-shadow);
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 12px;
        transition: transform 0.16s ease, box-shadow 0.16s ease;
    }

    .rs-kpi:hover {
        transform: translateY(-2px);
        box-shadow: 0 10px 26px rgba(15, 23, 42, 0.08);
    }

    .rs-kpi-label {
        font-size: 11px;
        font-weight: 700;
        text-transform: uppercase;
        letter-spacing: 0.05em;
        color: var(--rs-muted);
        margin-bottom: 4px;
    }

    .rs-kpi-value {
        font-size: 22px;
        font-weight: 800;
        color: var(--rs-text);
        line-height: 1.15;
    }

    .rs-kpi-green { color: var(--rs-success); }
    .rs-kpi-blue { color: var(--rs-primary); }

    .rs-kpi-icon {
        width: 46px;
        height: 46px;
        border-radius: 13px;
        display: flex;
        align-items: center;
        justify-content: center;
        flex-shrink: 0;
    }

    .rs-kpi-icon svg { width: 22px; height: 22px; }
    .rs-icon-blue { background: var(--rs-primary-soft); color: var(--rs-primary); }
    .rs-icon-green { background: var(--rs-success-soft); color: var(--rs-success); }
    .rs-icon-purple { background: var(--rs-purple-soft); color: var(--rs-purple); }

    /* Cards / Panels */
    .rs-card {
        background: var(--rs-surface);
        border: 1px solid var(--rs-border);
        border-radius: var(--rs-radius);
        box-shadow: var(--rs-shadow);
        margin-bottom: 18px;
        overflow: hidden;
    }

    .rs-card-head {
        display: flex;
        align-items: center;
        justify-content: space-between;
        flex-wrap: wrap;
        gap: 10px;
        padding: 15px 20px;
        border-bottom: 1px solid var(--rs-border);
        background: var(--rs-surface-alt);
    }

    .rs-card-title {
        display: flex;
        align-items: center;
        gap: 8px;
        font-size: 14.5px;
        font-weight: 800;
        color: var(--rs-text);
        margin: 0;
    }

    .rs-card-title svg { width: 17px; height: 17px; color: var(--rs-primary); }
    .rs-card-body { padding: 16px 20px; }

    /* Hierarchy Category Pills */
    .rs-cat-row {
        display: flex;
        flex-wrap: wrap;
        gap: 8px;
    }

    .rs-cat-pill {
        display: inline-flex;
        align-items: center;
        gap: 6px;
        padding: 7px 14px;
        border-radius: 999px;
        font-size: 12.5px;
        font-weight: 600;
        text-decoration: none;
        border: 1px solid var(--rs-border);
        background: var(--rs-surface);
        color: var(--rs-text);
        transition: all 0.15s ease;
    }

    .rs-cat-pill:hover {
        border-color: var(--rs-primary);
        color: var(--rs-primary);
        background: var(--rs-primary-soft);
    }

    .rs-cat-pill.is-active {
        background: var(--rs-primary);
        border-color: var(--rs-primary);
        color: #ffffff;
        box-shadow: 0 3px 10px rgba(37, 99, 235, 0.25);
    }

    .rs-cat-pill.is-active-dark {
        background: #0f172a;
        border-color: #0f172a;
        color: #ffffff;
    }

    /* Filter Bar */
    .rs-filter-grid {
        display: grid;
        grid-template-columns: minmax(220px, 1fr) 180px auto auto;
        gap: 10px;
        align-items: center;
        padding: 15px 20px;
        border-bottom: 1px solid var(--rs-border);
    }

    .rs-search-wrap {
        position: relative;
        width: 100%;
    }

    .rs-search-wrap svg {
        position: absolute;
        left: 12px;
        top: 50%;
        transform: translateY(-50%);
        width: 16px;
        height: 16px;
        color: var(--rs-muted);
        pointer-events: none;
    }

    .rs-input,
    .rs-select {
        width: 100%;
        min-height: 40px;
        padding: 8px 12px;
        border: 1px solid var(--rs-border-strong, #cbd5e1);
        border-radius: 9px;
        background: var(--rs-surface, #ffffff);
        color: var(--rs-text, #0f172a);
        font-size: 13px;
        outline: none;
        transition: border-color 0.15s ease, box-shadow 0.15s ease;
        font-family: inherit;
    }

    .rs-search-input {
        padding-left: 36px;
    }

    .rs-input:focus,
    .rs-select:focus {
        border-color: var(--rs-primary, #2563eb);
        box-shadow: 0 0 0 3px rgba(37, 99, 235, 0.14);
    }

    .rs-input[readonly] {
        background: var(--rs-surface-soft, #f1f5f9);
        color: var(--rs-text, #0f172a);
        cursor: not-allowed;
    }

    /* Bulk Actions Bar */
    .rs-bulk-bar {
        display: flex;
        align-items: center;
        justify-content: space-between;
        flex-wrap: wrap;
        gap: 10px;
        padding: 11px 20px;
        background: var(--rs-surface-alt);
        border-bottom: 1px solid var(--rs-border);
    }

    .rs-bulk-group {
        display: flex;
        align-items: center;
        flex-wrap: wrap;
        gap: 8px;
    }

    .rs-bulk-form {
        display: inline-flex;
        align-items: center;
        flex-wrap: wrap;
        gap: 8px;
        margin: 0;
    }

    .rs-bulk-select {
        min-height: 34px;
        padding: 5px 10px;
        font-size: 12px;
        width: auto;
        min-width: 130px;
    }

    .rs-count-pill {
        display: inline-flex;
        align-items: center;
        gap: 5px;
        padding: 4px 10px;
        border-radius: 999px;
        font-size: 11.5px;
        font-weight: 700;
        background: var(--rs-primary-soft);
        color: var(--rs-primary);
    }

    .rs-muted { color: var(--rs-muted); font-size: 12px; }

    /* Table */
    .rs-table-scroll {
        width: 100%;
        overflow-x: auto;
        -webkit-overflow-scrolling: touch;
    }

    .rs-table {
        width: 100%;
        border-collapse: separate;
        border-spacing: 0;
        min-width: 1180px;
        font-size: 13px;
    }

    .rs-table thead th {
        background: var(--rs-thead-bg);
        color: var(--rs-thead-text);
        font-size: 11px;
        font-weight: 700;
        text-transform: uppercase;
        letter-spacing: 0.04em;
        padding: 12px 11px;
        text-align: left;
        white-space: nowrap;
        border-bottom: 1px solid rgba(255, 255, 255, 0.08);
    }

    .rs-table tbody td {
        padding: 12px 11px;
        vertical-align: middle;
        border-bottom: 1px solid var(--rs-border);
        white-space: nowrap;
        background: var(--rs-surface);
        color: var(--rs-text);
    }

    .rs-table tbody tr:nth-child(even) td { background: var(--rs-surface-alt); }
    .rs-table tbody tr:hover td { background: var(--rs-row-hover); }
    .rs-table tbody tr:last-child td { border-bottom: none; }

    .rs-checkbox {
        width: 16px;
        height: 16px;
        accent-color: var(--rs-primary);
        cursor: pointer;
    }

    .rs-user-cell {
        display: flex;
        align-items: center;
        gap: 10px;
    }

    .rs-avatar {
        width: 38px;
        height: 38px;
        border-radius: 11px;
        background: linear-gradient(135deg, #2563eb 0%, #0f172a 100%);
        color: #fff;
        font-weight: 800;
        font-size: 14px;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        flex-shrink: 0;
    }

    .rs-user-name { font-weight: 700; font-size: 13.5px; color: var(--rs-text); }
    .rs-user-sub { font-size: 11.5px; color: var(--rs-muted); margin-top: 1px; }

    .rs-bal-main { color: var(--rs-success); font-weight: 800; font-size: 13.5px; }
    .rs-bal-drive { color: var(--rs-primary); font-weight: 800; font-size: 13.5px; }
    .rs-bal-bank { color: var(--rs-purple); font-weight: 700; font-size: 13px; }
    .rs-bal-label { display: block; font-size: 10px; color: var(--rs-muted); font-weight: 600; text-transform: uppercase; letter-spacing: 0.03em; }

    /* Badges */
    .rs-badge {
        display: inline-flex;
        align-items: center;
        gap: 5px;
        padding: 4px 10px;
        border-radius: 999px;
        font-size: 11px;
        font-weight: 700;
        line-height: 1.2;
        border: 1px solid transparent;
    }

    .rs-badge-dot { width: 6px; height: 6px; border-radius: 50%; background: currentColor; }
    .rs-badge-primary { background: var(--rs-primary-soft); color: var(--rs-primary); border-color: rgba(37, 99, 235, 0.22); }
    .rs-badge-success { background: var(--rs-success-soft); color: var(--rs-success-text); border-color: rgba(16, 185, 129, 0.25); }
    .rs-badge-warning { background: var(--rs-warning-soft); color: var(--rs-warning-text); border-color: rgba(217, 119, 6, 0.25); }
    .rs-badge-danger { background: var(--rs-danger-soft); color: var(--rs-danger-text); border-color: rgba(220, 38, 38, 0.25); }
    .rs-badge-neutral { background: var(--rs-surface-soft); color: var(--rs-muted); border-color: var(--rs-border); }
    .rs-badge-info { background: var(--rs-info-soft); color: var(--rs-info-text); border-color: rgba(14, 165, 233, 0.22); }
    .rs-mono { font-family: ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, monospace; font-size: 11.5px; }

    /* Row Icon Actions */
    .rs-action-row {
        display: inline-flex;
        align-items: center;
        justify-content: flex-end;
        gap: 5px;
    }

    .rs-icon-act {
        width: 32px;
        height: 32px;
        border-radius: 8px;
        border: 1px solid var(--rs-border);
        background: var(--rs-surface);
        display: inline-flex;
        align-items: center;
        justify-content: center;
        cursor: pointer;
        transition: all 0.14s ease;
        padding: 0;
        font-weight: 800;
        font-size: 13px;
    }

    .rs-icon-act svg { width: 15px; height: 15px; }
    .rs-act-view { color: var(--rs-info); }
    .rs-act-view:hover { background: var(--rs-info-soft); border-color: var(--rs-info); }
    .rs-act-bal { color: var(--rs-success); }
    .rs-act-bal:hover { background: var(--rs-success-soft); border-color: var(--rs-success); }
    .rs-act-key { color: var(--rs-warning); }
    .rs-act-key:hover { background: var(--rs-warning-soft); border-color: var(--rs-warning); }
    .rs-act-edit { color: var(--rs-primary); }
    .rs-act-edit:hover { background: var(--rs-primary-soft); border-color: var(--rs-primary); }
    .rs-act-del { color: var(--rs-danger); }
    .rs-act-del:hover { background: var(--rs-danger-soft); border-color: var(--rs-danger); }

    .rs-empty {
        text-align: center !important;
        padding: 42px 20px !important;
        color: var(--rs-muted) !important;
    }

    /* Pagination Styling (works for both Bootstrap & Tailwind Laravel paginators) */
    .rs-pagination {
        padding: 14px 20px;
        border-top: 1px solid var(--rs-border);
        background: var(--rs-surface-alt);
        display: flex;
        justify-content: flex-end;
        flex-wrap: wrap;
        gap: 6px;
    }

    .rs-pagination nav { display: flex; flex-wrap: wrap; align-items: center; gap: 8px; }
    .rs-pagination ul.pagination { display: flex; flex-wrap: wrap; list-style: none; margin: 0; padding: 0; gap: 4px; }
    .rs-pagination .page-link,
    .rs-pagination nav a,
    .rs-pagination nav span[aria-current="page"] span {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        min-width: 34px;
        height: 34px;
        padding: 0 10px;
        border-radius: 8px;
        border: 1px solid var(--rs-border);
        background: var(--rs-surface);
        color: var(--rs-text);
        font-size: 12.5px;
        font-weight: 600;
        text-decoration: none;
    }
    .rs-pagination .page-item.active .page-link,
    .rs-pagination nav span[aria-current="page"] span {
        background: var(--rs-primary);
        border-color: var(--rs-primary);
        color: #fff;
    }
    .rs-pagination svg { width: 14px; height: 14px; }

    /* Modals */
    .rs-modal-backdrop {
        display: none;
        position: fixed;
        inset: 0;
        z-index: 9999;
        background: rgba(15, 23, 42, 0.65);
        backdrop-filter: blur(3px);
        -webkit-backdrop-filter: blur(3px);
        align-items: center;
        justify-content: center;
        padding: 14px;
    }

    .rs-modal-backdrop.is-open {
        display: flex;
    }

    .rs-modal {
        width: 100%;
        max-height: 92vh;
        background: var(--rs-surface, #ffffff);
        color: var(--rs-text, #0f172a);
        border: 1px solid var(--rs-border, #e2e8f0);
        border-radius: 16px;
        box-shadow: 0 28px 64px rgba(0, 0, 0, 0.36);
        display: flex;
        flex-direction: column;
        overflow: hidden;
        animation: rsModalPop 0.18s ease-out;
    }

    .rs-modal-md { max-width: 520px; }
    .rs-modal-lg { max-width: 780px; }
    .rs-modal-xl { max-width: 960px; }

    @keyframes rsModalPop {
        from { opacity: 0; transform: translateY(12px) scale(0.985); }
        to { opacity: 1; transform: translateY(0) scale(1); }
    }

    .rs-modal-header {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 12px;
        padding: 16px 22px;
        background: #0f172a;
        color: #f8fafc;
        flex-shrink: 0;
    }

    .rs-modal-title { font-size: 15.5px; font-weight: 700; margin: 0; color: #ffffff; }
    .rs-modal-sub { font-size: 11.5px; color: #cbd5e1; margin-top: 2px; }

    .rs-modal-close {
        width: 34px;
        height: 34px;
        border-radius: 8px;
        border: 1px solid rgba(255, 255, 255, 0.18);
        background: rgba(255, 255, 255, 0.1);
        color: #ffffff;
        font-size: 20px;
        line-height: 1;
        cursor: pointer;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        flex-shrink: 0;
    }
    .rs-modal-close:hover { background: rgba(255, 255, 255, 0.22); }

    .rs-modal-form {
        display: flex;
        flex-direction: column;
        flex: 1 1 auto;
        min-height: 0;
        margin: 0;
    }

    .rs-modal-body {
        padding: 20px 22px;
        overflow-y: auto;
        -webkit-overflow-scrolling: touch;
        flex: 1 1 auto;
        min-height: 0;
        background: var(--rs-surface, #ffffff);
    }

    .rs-modal-footer {
        display: flex;
        align-items: center;
        justify-content: flex-end;
        gap: 10px;
        padding: 14px 22px;
        border-top: 1px solid var(--rs-border, #e2e8f0);
        background: var(--rs-surface-alt, #f8fafc);
        flex-shrink: 0;
    }

    /* Form Grids inside Modals */
    .rs-grid-2 { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 13px; }
    .rs-grid-3 { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 13px; }
    .rs-span-2 { grid-column: span 2; }
    .rs-field { display: flex; flex-direction: column; gap: 5px; }
    .rs-field label { font-size: 11.5px; font-weight: 700; color: var(--rs-muted, #64748b); }
    .rs-mb-3 { margin-bottom: 14px; }

    .rs-section-label {
        font-size: 11.5px;
        font-weight: 800;
        text-transform: uppercase;
        letter-spacing: 0.05em;
        color: var(--rs-primary, #2563eb);
        margin: 18px 0 10px;
        padding-bottom: 6px;
        border-bottom: 1px solid var(--rs-border, #e2e8f0);
    }
    .rs-section-label:first-child { margin-top: 0; }

    .rs-wallet-box {
        background: var(--rs-surface-alt, #f8fafc);
        border: 1px solid var(--rs-border, #e2e8f0);
        border-radius: 12px;
        padding: 14px;
    }
    .rs-wallet-box-title { font-size: 12px; font-weight: 800; margin-bottom: 8px; }
    .rs-wallet-help { font-size: 11px; color: var(--rs-muted, #64748b); margin-top: 5px; }

    /* Profile View Modal Hero */
    .rs-profile-hero {
        background: linear-gradient(135deg, #0b1e38 0%, #2563eb 100%);
        color: #ffffff;
        border-radius: 14px;
        padding: 18px 20px;
        display: flex;
        align-items: center;
        justify-content: space-between;
        flex-wrap: wrap;
        gap: 12px;
        margin-bottom: 16px;
    }

    .rs-profile-id {
        background: rgba(255, 255, 255, 0.16);
        border: 1px solid rgba(255, 255, 255, 0.28);
        color: #fff;
        padding: 6px 14px;
        border-radius: 999px;
        font-size: 14px;
        font-weight: 800;
    }

    .rs-detail-card {
        background: var(--rs-surface-alt, #f8fafc);
        border: 1px solid var(--rs-border, #e2e8f0);
        border-radius: 10px;
        padding: 11px 13px;
    }
    .rs-detail-label { font-size: 10.5px; font-weight: 700; text-transform: uppercase; color: var(--rs-muted, #64748b); margin-bottom: 2px; }
    .rs-detail-val { font-size: 13.5px; font-weight: 700; color: var(--rs-text, #0f172a); word-break: break-word; }

    @media (max-width: 1024px) {
        .rs-kpis { grid-template-columns: repeat(2, minmax(0, 1fr)); }
        .rs-filter-grid { grid-template-columns: 1fr 1fr; }
    }

    @media (max-width: 700px) {
        .rs-grid-3 { grid-template-columns: repeat(2, minmax(0, 1fr)); }
        .rs-span-2 { grid-column: span 1; }
    }

    @media (max-width: 540px) {
        .rs-kpis { grid-template-columns: 1fr; }
        .rs-filter-grid { grid-template-columns: 1fr; }
        .rs-grid-2, .rs-grid-3 { grid-template-columns: 1fr; }
        .rs-header-actions { width: 100%; }
        .rs-header-actions .rs-btn { flex: 1 1 auto; }
    }
</style>

<div class="rs-page">
    <!-- Page Header -->
    <div class="rs-header">
        <div>
            <nav class="rs-breadcrumb" aria-label="Breadcrumb">
                <a href="{{ $dashboardUrl }}">Dashboard</a>
                <span>/</span>
                <span>Users &amp; Resellers</span>
            </nav>
            <h1 class="rs-title">Users &amp; Resellers Management</h1>
            <p class="rs-subtitle">{{ $displaySiteName }} — Account hierarchy, wallet add/deduct history, and instant 4-digit PIN / 6-digit password reset.</p>
        </div>

        <div class="rs-header-actions">
            <a href="{{ $dashboardUrl }}" class="rs-btn rs-btn-ghost">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <path d="M19 12H5M12 19l-7-7 7-7"/>
                </svg>
                Dashboard
            </a>
            <button type="button" class="rs-btn rs-btn-primary" id="rsOpenAddBtn">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/>
                    <circle cx="9" cy="7" r="4"/>
                    <line x1="19" y1="8" x2="19" y2="14"/>
                    <line x1="22" y1="11" x2="16" y2="11"/>
                </svg>
                Add New Reseller
            </button>
        </div>
    </div>

    <!-- Flash Messages -->
    @if(session('success'))
        <div class="rs-alert rs-alert-success" role="status">
            <div class="rs-alert-body">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <circle cx="12" cy="12" r="10"/><path d="m9 12 2 2 4-4"/>
                </svg>
                <span>{{ session('success') }}</span>
            </div>
            <button type="button" class="rs-alert-close" onclick="this.parentElement.remove()" aria-label="Dismiss">&times;</button>
        </div>
    @endif

    @if(session('error'))
        <div class="rs-alert rs-alert-danger" role="alert">
            <div class="rs-alert-body">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <circle cx="12" cy="12" r="10"/><path d="m15 9-6 6M9 9l6 6"/>
                </svg>
                <span>{{ session('error') }}</span>
            </div>
            <button type="button" class="rs-alert-close" onclick="this.parentElement.remove()" aria-label="Dismiss">&times;</button>
        </div>
    @endif

    @if($errors->any())
        <div class="rs-alert rs-alert-danger" role="alert">
            <div class="rs-alert-body">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <path d="M10.29 3.86 1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0Z"/>
                    <line x1="12" y1="9" x2="12" y2="13"/><line x1="12" y1="17" x2="12.01" y2="17"/>
                </svg>
                <div>
                    <div>Validation {{ $errors->count() > 1 ? 'Errors' : 'Error' }}</div>
                    <ul class="rs-alert-list">
                        @foreach($errors->all() as $error)
                            <li>{{ $error }}</li>
                        @endforeach
                    </ul>
                </div>
            </div>
            <button type="button" class="rs-alert-close" onclick="this.parentElement.remove()" aria-label="Dismiss">&times;</button>
        </div>
    @endif

    <!-- KPI Cards -->
    <div class="rs-kpis">
        <div class="rs-kpi">
            <div>
                <div class="rs-kpi-label">Total Resellers</div>
                <div class="rs-kpi-value">{{ number_format($totalAllCount) }}</div>
            </div>
            <div class="rs-kpi-icon rs-icon-blue">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/>
                    <path d="M22 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/>
                </svg>
            </div>
        </div>

        <div class="rs-kpi">
            <div>
                <div class="rs-kpi-label">Active Accounts</div>
                <div class="rs-kpi-value rs-kpi-green">{{ number_format($activeAllCount) }}</div>
            </div>
            <div class="rs-kpi-icon rs-icon-green">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"/><polyline points="22 4 12 14.01 9 11.01"/>
                </svg>
            </div>
        </div>

        <div class="rs-kpi">
            <div>
                <div class="rs-kpi-label">Main Wallet Total</div>
                <div class="rs-kpi-value rs-kpi-green">&#2547;{{ number_format($mainBalTotal, 2) }}</div>
            </div>
            <div class="rs-kpi-icon rs-icon-green">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <path d="M21 12V7H5a2 2 0 0 1 0-4h14v4"/>
                    <path d="M3 5v14a2 2 0 0 0 2 2h16v-5"/>
                    <path d="M18 12a2 2 0 0 0 0 4h4v-4Z"/>
                </svg>
            </div>
        </div>

        <div class="rs-kpi">
            <div>
                <div class="rs-kpi-label">Drive Wallet Total</div>
                <div class="rs-kpi-value rs-kpi-blue">&#2547;{{ number_format($driveBalTotal, 2) }}</div>
            </div>
            <div class="rs-kpi-icon rs-icon-purple">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <rect x="2" y="5" width="20" height="14" rx="2"/><line x1="2" y1="10" x2="22" y2="10"/>
                </svg>
            </div>
        </div>
    </div>

    <!-- Reseller Hierarchy Filter Card -->
    <div class="rs-card">
        <div class="rs-card-head">
            <h2 class="rs-card-title">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <path d="m12 2 10 5-10 5L2 7l10-5Z"/><path d="m2 17 10 5 10-5M2 12l10 5 10-5"/>
                </svg>
                Reseller Hierarchy &amp; Categories
            </h2>
            <span class="rs-muted">Filter users by reseller tier</span>
        </div>
        <div class="rs-card-body">
            <div class="rs-cat-row">
                <a href="{{ route('admin.resellers.all') }}"
                   class="rs-cat-pill {{ request()->routeIs('admin.resellers.all') ? 'is-active' : '' }}">
                    All Resellers
                </a>

                @foreach($levels as $item)
                    @php
                        $slugKey = strtolower((string) ($item->slug ?? ''));
                        $targetRoute = $routeMap[$slugKey] ?? null;
                    @endphp
                    @if($targetRoute && \Illuminate\Support\Facades\Route::has($targetRoute))
                        <a href="{{ route($targetRoute) }}"
                           class="rs-cat-pill {{ request()->routeIs($targetRoute) ? 'is-active-dark' : '' }}">
                            {{ $item->name }}
                        </a>
                    @endif
                @endforeach
            </div>
        </div>
    </div>

    <!-- Reseller Table Card -->
    <div class="rs-card">
        <!-- Search & Filter Form -->
        <form method="GET" action="{{ url()->current() }}" class="rs-filter-grid">
            <div class="rs-search-wrap">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <circle cx="11" cy="11" r="8"/><path d="m21 21-4.3-4.3"/>
                </svg>
                <input type="search" name="search" class="rs-input rs-search-input"
                       placeholder="Search by ID, name, username, phone or email..."
                       value="{{ request('search') }}">
            </div>

            <select name="status" class="rs-select">
                <option value="">All Status</option>
                <option value="active" {{ request('status') === 'active' ? 'selected' : '' }}>Active</option>
                <option value="pending" {{ request('status') === 'pending' ? 'selected' : '' }}>Pending</option>
                <option value="inactive" {{ request('status') === 'inactive' ? 'selected' : '' }}>Inactive</option>
                <option value="suspended" {{ request('status') === 'suspended' ? 'selected' : '' }}>Suspended</option>
            </select>

            <button type="submit" class="rs-btn rs-btn-primary">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <polygon points="22 3 2 3 10 12.46 10 19 14 21 14 12.46 22 3"/>
                </svg>
                Filter
            </button>

            <a href="{{ url()->current() }}" class="rs-btn rs-btn-ghost">Reset</a>
        </form>

        <!-- Bulk Action Bar -->
        <div class="rs-bulk-bar">
            <div class="rs-bulk-group">
                <form id="rsBulkUpdateForm" method="POST" action="{{ route('admin.resellers.bulk-update') }}" class="rs-bulk-form">
                    @csrf
                    <select name="status" class="rs-select rs-bulk-select">
                        <option value="">Bulk Status...</option>
                        <option value="active">Set Active</option>
                        <option value="pending">Set Pending</option>
                        <option value="inactive">Set Inactive</option>
                        <option value="suspended">Set Suspended</option>
                    </select>
                    <select name="reseller_level_id" class="rs-select rs-bulk-select">
                        <option value="">Bulk Level...</option>
                        @foreach($levels as $item)
                            <option value="{{ $item->id }}">{{ $item->name }}</option>
                        @endforeach
                    </select>
                    <button type="submit" class="rs-btn rs-btn-sm rs-btn-dark">Bulk Update</button>
                </form>

                <form id="rsBulkDeleteForm" method="POST" action="{{ route('admin.resellers.bulk-destroy') }}" class="rs-bulk-form">
                    @csrf
                    @method('DELETE')
                    <button type="submit" class="rs-btn rs-btn-sm rs-btn-danger">Delete Selected</button>
                </form>

                <span class="rs-count-pill">Selected: <strong id="rsSelectedCount">0</strong></span>
            </div>

            <div class="rs-muted">
                Showing <strong>{{ $collection->count() }}</strong> of <strong>{{ number_format($totalAllCount) }}</strong> records
            </div>
        </div>

        <!-- Data Table -->
        <div class="rs-table-scroll">
            <table class="rs-table">
                <thead>
                <tr>
                    <th style="width: 40px;">
                        <input type="checkbox" id="rsSelectAll" class="rs-checkbox" aria-label="Select all resellers">
                    </th>
                    <th>ID</th>
                    <th>Reseller</th>
                    <th>Phone &amp; Email</th>
                    <th>Level &amp; Role</th>
                    <th>Parent</th>
                    <th>Main Wallet</th>
                    <th>Drive Wallet</th>
                    <th>Bank Wallet</th>
                    <th>Status</th>
                    <th>Joined</th>
                    <th style="text-align: right;">Actions</th>
                </tr>
                </thead>
                <tbody>
                @forelse($users as $user)
                    @php
                        $statusKey = strtolower((string) ($user->status ?? 'active'));
                        $userPayload = [
                            'id'                => $user->id,
                            'name'              => $user->name ?? '',
                            'username'          => $user->username ?? '',
                            'phone'             => $user->phone ?? '',
                            'email'             => $user->email ?? '',
                            'reseller_level_id' => $user->reseller_level_id ?? '',
                            'level_name'        => $user->resellerLevel->name ?? ($user->level ?? '-'),
                            'role_id'           => $user->role_id ?? '',
                            'role_name'         => $user->role->name ?? (is_string($user->role ?? null) ? $user->role : '-'),
                            'parent_id'         => $user->parent_id ?? '',
                            'status'            => $statusKey,
                            'balance'           => round((float) ($user->balance ?? 0), 2),
                            'drive_balance'     => round((float) ($user->drive_balance ?? 0), 2),
                            'bank_balance'      => round((float) ($user->bank_balance ?? 0), 2),
                            'nid_number'        => $user->nid_number ?? ($user->nid ?? '-'),
                            'address'           => $user->address ?? '-',
                            'last_login_ip'     => $user->last_login_ip ?? ($user->ip_address ?? '-'),
                            'created_at'        => optional($user->created_at)->format('d M Y, h:i A') ?? '-',
                            'updated_at'        => optional($user->updated_at)->format('d M Y, h:i A') ?? '-',
                        ];
                    @endphp
                    <tr>
                        <td>
                            <input type="checkbox" class="rs-checkbox rs-user-check" value="{{ $user->id }}" aria-label="Select {{ $user->name }}">
                        </td>
                        <td><strong>#{{ $user->id }}</strong></td>
                        <td>
                            <div class="rs-user-cell">
                                <div class="rs-avatar">{{ strtoupper(substr((string) ($user->name ?? 'U'), 0, 1)) }}</div>
                                <div>
                                    <div class="rs-user-name">{{ $user->name }}</div>
                                    <div class="rs-user-sub">&#64;{{ $user->username }}</div>
                                </div>
                            </div>
                        </td>
                        <td>
                            <div style="font-weight: 600;">{{ $user->phone ?? '-' }}</div>
                            <div class="rs-user-sub">{{ $user->email ?? 'No email' }}</div>
                        </td>
                        <td>
                            <span class="rs-badge rs-badge-primary">{{ $user->resellerLevel->name ?? ($user->level ?? '-') }}</span>
                            @if(!empty($user->role?->name) || is_string($user->role ?? null))
                                <div class="rs-user-sub">Role: {{ $user->role->name ?? $user->role }}</div>
                            @endif
                        </td>
                        <td>
                            @if(!empty($user->parent_id))
                                <span class="rs-badge rs-badge-neutral">#{{ $user->parent_id }}</span>
                            @else
                                <span class="rs-muted">Root / Admin</span>
                            @endif
                        </td>
                        <td>
                            <span class="rs-bal-main">&#2547;{{ number_format((float) ($user->balance ?? 0), 2) }}</span>
                            <span class="rs-bal-label">Main</span>
                        </td>
                        <td>
                            <span class="rs-bal-drive">&#2547;{{ number_format((float) ($user->drive_balance ?? 0), 2) }}</span>
                            <span class="rs-bal-label">Drive</span>
                        </td>
                        <td>
                            <span class="rs-bal-bank">&#2547;{{ number_format((float) ($user->bank_balance ?? 0), 2) }}</span>
                            <span class="rs-bal-label">Bank</span>
                        </td>
                        <td>
                            @if($statusKey === 'active')
                                <span class="rs-badge rs-badge-success"><span class="rs-badge-dot"></span>Active</span>
                            @elseif($statusKey === 'pending')
                                <span class="rs-badge rs-badge-warning"><span class="rs-badge-dot"></span>Pending</span>
                            @elseif($statusKey === 'suspended')
                                <span class="rs-badge rs-badge-danger"><span class="rs-badge-dot"></span>Suspended</span>
                            @else
                                <span class="rs-badge rs-badge-neutral"><span class="rs-badge-dot"></span>{{ ucfirst($statusKey ?: 'Inactive') }}</span>
                            @endif
                        </td>
                        <td>
                            <div style="font-weight: 600;">{{ optional($user->created_at)->format('d M Y') }}</div>
                            <div class="rs-user-sub">{{ optional($user->created_at)->format('h:i A') }}</div>
                        </td>
                        <td style="text-align: right;">
                            <div class="rs-action-row">
                                <button type="button" class="rs-icon-act rs-act-view" title="View Full Profile"
                                        data-user="{{ json_encode($userPayload, JSON_UNESCAPED_UNICODE) }}"
                                        onclick="rsOpenView(this)">
                                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                        <path d="M2 12s3-7 10-7 10 7 10 7-3 7-10 7-10-7-10-7Z"/><circle cx="12" cy="12" r="3"/>
                                    </svg>
                                </button>

                                <button type="button" class="rs-icon-act rs-act-bal" title="Add / Deduct Balance"
                                        data-user="{{ json_encode($userPayload, JSON_UNESCAPED_UNICODE) }}"
                                        onclick="rsOpenBalance(this)">
                                    &#2547;
                                </button>

                                <button type="button" class="rs-icon-act rs-act-key" title="Reset PIN / Password"
                                        data-user="{{ json_encode($userPayload, JSON_UNESCAPED_UNICODE) }}"
                                        onclick="rsOpenReset(this)">
                                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                        <circle cx="7.5" cy="15.5" r="5.5"/><path d="m21 2-9.6 9.6"/><path d="m15.5 7.5 3 3L22 7l-3-3"/>
                                    </svg>
                                </button>

                                <button type="button" class="rs-icon-act rs-act-edit" title="Edit Reseller"
                                        data-user="{{ json_encode($userPayload, JSON_UNESCAPED_UNICODE) }}"
                                        onclick="rsOpenEdit(this)">
                                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                        <path d="M12 20h9"/><path d="M16.5 3.5a2.12 2.12 0 1 1 3 3L7 19l-4 1 1-4Z"/>
                                    </svg>
                                </button>

                                <form method="POST" action="{{ route('admin.resellers.destroy', $user->id) }}"
                                      data-user-name="{{ $user->name }}"
                                      onsubmit="return rsConfirmDelete(this)" style="display: inline; margin: 0;">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="rs-icon-act rs-act-del" title="Delete Reseller">
                                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                            <polyline points="3 6 5 6 21 6"/><path d="M19 6l-1 14a2 2 0 0 1-2 2H8a2 2 0 0 1-2-2L5 6"/>
                                            <path d="M10 11v6M14 11v6"/><path d="M9 6V4a1 1 0 0 1 1-1h4a1 1 0 0 1 1 1v2"/>
                                        </svg>
                                    </button>
                                </form>
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="12" class="rs-empty">No resellers found matching your filters.</td>
                    </tr>
                @endforelse
                </tbody>
            </table>
        </div>

        @if(method_exists($users, 'hasPages') && $users->hasPages())
            <div class="rs-pagination">
                {{ $users->withQueryString()->links() }}
            </div>
        @endif
    </div>

    <!-- Wallet Balance History Card -->
    <div class="rs-card">
        <div class="rs-card-head">
            <div>
                <h2 class="rs-card-title">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <path d="M3 12a9 9 0 1 0 9-9 9.75 9.75 0 0 0-6.74 2.74L3 8"/>
                        <path d="M3 3v5h5"/><path d="M12 7v5l4 2"/>
                    </svg>
                    Wallet Balance Add / Deduct History
                </h2>
                <div class="rs-muted">Recent Main, Drive &amp; Bank wallet adjustments with audit trail.</div>
            </div>
            <span class="rs-badge rs-badge-primary">Latest {{ count($historyRows) }} Logs</span>
        </div>

        <div class="rs-table-scroll">
            <table class="rs-table" style="min-width: 900px;">
                <thead>
                <tr>
                    <th>Trx ID</th>
                    <th>User / Reseller</th>
                    <th>Wallet</th>
                    <th>Action</th>
                    <th>Amount</th>
                    <th>Note / Audit</th>
                    <th>Time (Asia/Dhaka)</th>
                </tr>
                </thead>
                <tbody>
                @forelse($historyRows as $h)
                    <tr>
                        <td><span class="rs-badge rs-badge-neutral rs-mono">{{ $h['trx_id'] ?? '-' }}</span></td>
                        <td style="font-weight: 600;">{{ $h['user_name'] ?? '-' }}</td>
                        <td><span class="rs-badge rs-badge-info">{{ $h['wallet'] ?? 'MAIN' }}</span></td>
                        <td>
                            @if(!empty($h['is_credit']))
                                <span class="rs-badge rs-badge-success">{{ $h['action'] ?? 'ADD (+)' }}</span>
                            @else
                                <span class="rs-badge rs-badge-danger">{{ $h['action'] ?? 'DEDUCT (-)' }}</span>
                            @endif
                        </td>
                        <td>
                            <strong style="color: {{ !empty($h['is_credit']) ? 'var(--rs-success)' : 'var(--rs-danger)' }};">
                                {{ !empty($h['is_credit']) ? '+' : '-' }}&#2547;{{ number_format((float) ($h['amount'] ?? 0), 2) }}
                            </strong>
                        </td>
                        <td class="rs-muted" style="white-space: normal; min-width: 220px;">{{ $h['note'] ?? '-' }}</td>
                        <td class="rs-muted">{{ $h['created_at'] ?? '-' }}</td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="7" class="rs-empty">No wallet balance adjustment history recorded yet.</td>
                    </tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>

<!-- 1. VIEW PROFILE MODAL -->
<div class="rs-modal-backdrop" id="rsViewModal" role="dialog" aria-modal="true">
    <div class="rs-modal rs-modal-lg">
        <div class="rs-modal-header">
            <div>
                <h3 class="rs-modal-title">{{ $displaySiteName }} — Complete User Profile</h3>
                <div class="rs-modal-sub">Read-only account overview and wallet snapshot.</div>
            </div>
            <button type="button" class="rs-modal-close" data-rs-close aria-label="Close">&times;</button>
        </div>
        <div class="rs-modal-body">
            <div class="rs-profile-hero">
                <div>
                    <div style="font-size: 10.5px; text-transform: uppercase; letter-spacing: 0.06em; opacity: 0.8; font-weight: 700;">Account Holder</div>
                    <div style="font-size: 20px; font-weight: 800; margin: 2px 0;" id="rsViewHeroName">-</div>
                    <div style="font-size: 12.5px; opacity: 0.9;" id="rsViewHeroSub">-</div>
                </div>
                <span class="rs-profile-id" id="rsViewHeroId">#0</span>
            </div>

            <div class="rs-grid-3 rs-mb-3">
                <div class="rs-wallet-box" style="border-color: rgba(5, 150, 105, 0.3); background: var(--rs-success-soft, #dcfce7);">
                    <div class="rs-detail-label" style="color: var(--rs-success-text, #065f46);">Main Balance</div>
                    <div style="font-size: 18px; font-weight: 800; color: var(--rs-success-text, #065f46);" id="rsViewMainBal">&#2547;0.00</div>
                </div>
                <div class="rs-wallet-box" style="border-color: rgba(37, 99, 235, 0.3); background: var(--rs-primary-soft, #eff6ff);">
                    <div class="rs-detail-label" style="color: var(--rs-primary, #2563eb);">Drive Balance</div>
                    <div style="font-size: 18px; font-weight: 800; color: var(--rs-primary, #2563eb);" id="rsViewDriveBal">&#2547;0.00</div>
                </div>
                <div class="rs-wallet-box" style="border-color: rgba(124, 58, 237, 0.3); background: var(--rs-purple-soft, #f3e8ff);">
                    <div class="rs-detail-label" style="color: var(--rs-purple, #7c3aed);">Bank Balance</div>
                    <div style="font-size: 18px; font-weight: 800; color: var(--rs-purple, #7c3aed);" id="rsViewBankBal">&#2547;0.00</div>
                </div>
            </div>

            <div class="rs-grid-2">
                <div class="rs-detail-card"><div class="rs-detail-label">Full Name</div><div class="rs-detail-val" id="rsViewName">-</div></div>
                <div class="rs-detail-card"><div class="rs-detail-label">Username</div><div class="rs-detail-val" id="rsViewUsername">-</div></div>
                <div class="rs-detail-card"><div class="rs-detail-label">Mobile Number</div><div class="rs-detail-val" id="rsViewPhone">-</div></div>
                <div class="rs-detail-card"><div class="rs-detail-label">Email Address</div><div class="rs-detail-val" id="rsViewEmail">-</div></div>
                <div class="rs-detail-card"><div class="rs-detail-label">Reseller Level</div><div class="rs-detail-val" id="rsViewLevel">-</div></div>
                <div class="rs-detail-card"><div class="rs-detail-label">Assigned Role</div><div class="rs-detail-val" id="rsViewRole">-</div></div>
                <div class="rs-detail-card"><div class="rs-detail-label">Status</div><div class="rs-detail-val" id="rsViewStatus">-</div></div>
                <div class="rs-detail-card"><div class="rs-detail-label">Parent Reseller ID</div><div class="rs-detail-val" id="rsViewParent">-</div></div>
                <div class="rs-detail-card"><div class="rs-detail-label">NID / KYC Number</div><div class="rs-detail-val" id="rsViewNid">-</div></div>
                <div class="rs-detail-card"><div class="rs-detail-label">Joined Date &amp; Time</div><div class="rs-detail-val" id="rsViewCreated">-</div></div>
                <div class="rs-detail-card rs-span-2"><div class="rs-detail-label">Address</div><div class="rs-detail-val" id="rsViewAddress">-</div></div>
                <div class="rs-detail-card rs-span-2"><div class="rs-detail-label">Last Updated / IP</div><div class="rs-detail-val" id="rsViewUpdated">-</div></div>
            </div>
        </div>
        <div class="rs-modal-footer">
            <button type="button" class="rs-btn rs-btn-ghost" data-rs-close>Close</button>
            <button type="button" class="rs-btn rs-btn-primary" id="rsViewToEditBtn">Edit This Account</button>
        </div>
    </div>
</div>

<!-- 2. BALANCE ADD / DEDUCT MODAL -->
<div class="rs-modal-backdrop" id="rsBalanceModal" role="dialog" aria-modal="true">
    <div class="rs-modal rs-modal-md">
        <div class="rs-modal-header">
            <div>
                <h3 class="rs-modal-title">Add / Deduct Wallet Balance</h3>
                <div class="rs-modal-sub">Every adjustment is saved permanently in Wallet History.</div>
            </div>
            <button type="button" class="rs-modal-close" data-rs-close aria-label="Close">&times;</button>
        </div>
        <form id="rsBalanceForm" class="rs-modal-form" method="POST">
            @csrf
            <div class="rs-modal-body">
                <div class="rs-field rs-mb-3">
                    <label>Selected Reseller</label>
                    <input type="text" id="rsBalUserLabel" class="rs-input" readonly>
                </div>
                <div class="rs-grid-2 rs-mb-3">
                    <div class="rs-field">
                        <label for="rsBalWallet">Wallet *</label>
                        <select name="wallet" id="rsBalWallet" class="rs-select" required>
                            <option value="balance">Main Balance</option>
                            <option value="drive_balance">Drive Balance</option>
                            <option value="bank_balance">Bank Balance</option>
                        </select>
                    </div>
                    <div class="rs-field">
                        <label for="rsBalAction">Action *</label>
                        <select name="action_type" id="rsBalAction" class="rs-select" required>
                            <option value="add">Add Balance (+)</option>
                            <option value="deduct">Deduct Balance (-)</option>
                        </select>
                    </div>
                </div>
                <div class="rs-field rs-mb-3">
                    <label for="rsBalAmount">Amount (BDT) *</label>
                    <input type="number" step="0.01" min="1" name="amount" id="rsBalAmount" class="rs-input" placeholder="e.g. 500" required>
                </div>
                <div class="rs-field">
                    <label for="rsBalNote">Note / Reference</label>
                    <input type="text" name="note" id="rsBalNote" class="rs-input" placeholder="e.g. Admin Manual Top-up / Adjustment">
                </div>
            </div>
            <div class="rs-modal-footer">
                <button type="button" class="rs-btn rs-btn-ghost" data-rs-close>Cancel</button>
                <button type="submit" class="rs-btn rs-btn-success" data-submit-btn>Submit &amp; Save History</button>
            </div>
        </form>
    </div>
</div>

<!-- 3. RESET PIN & PASSWORD MODAL -->
<div class="rs-modal-backdrop" id="rsResetModal" role="dialog" aria-modal="true">
    <div class="rs-modal rs-modal-md">
        <div class="rs-modal-header">
            <div>
                <h3 class="rs-modal-title">Reset PIN (4-Digit) &amp; Password (6-Digit)</h3>
                <div class="rs-modal-sub">Generates new credentials and emails them to the user.</div>
            </div>
            <button type="button" class="rs-modal-close" data-rs-close aria-label="Close">&times;</button>
        </div>
        <form id="rsResetForm" class="rs-modal-form" method="POST">
            @csrf
            <div class="rs-modal-body">
                <div class="rs-field rs-mb-3">
                    <label>Reseller Account</label>
                    <input type="text" id="rsResetUserLabel" class="rs-input" readonly>
                </div>
                <div class="rs-field rs-mb-3">
                    <label>Recipient Email</label>
                    <input type="text" id="rsResetUserEmail" class="rs-input" readonly>
                </div>
                <div class="rs-field rs-mb-3">
                    <label for="rsResetType">What to Reset? *</label>
                    <select name="reset_type" id="rsResetType" class="rs-select" required>
                        <option value="both">Both: 4-Digit PIN + 6-Digit Password</option>
                        <option value="pin">4-Digit Security PIN Only</option>
                        <option value="password">6-Digit Login Password Only</option>
                    </select>
                </div>
                <div class="rs-alert rs-alert-info" style="margin-bottom: 0;">
                    <span>Submitting will immediately generate a new <strong>4-digit PIN</strong> and/or <strong>6-digit password</strong> and send it to the user's email address.</span>
                </div>
            </div>
            <div class="rs-modal-footer">
                <button type="button" class="rs-btn rs-btn-ghost" data-rs-close>Cancel</button>
                <button type="submit" class="rs-btn rs-btn-warning" data-submit-btn>Reset &amp; Send Email</button>
            </div>
        </form>
    </div>
</div>

<!-- 4. ADD RESELLER MODAL -->
<div class="rs-modal-backdrop" id="rsAddModal" role="dialog" aria-modal="true">
    <div class="rs-modal rs-modal-xl">
        <div class="rs-modal-header">
            <div>
                <h3 class="rs-modal-title">Add New Reseller Account</h3>
                <div class="rs-modal-sub">Create a new reseller with initial role, tier, and wallet balances.</div>
            </div>
            <button type="button" class="rs-modal-close" data-rs-close aria-label="Close">&times;</button>
        </div>
        <form id="rsAddForm" class="rs-modal-form" method="POST" action="{{ route('admin.resellers.store') }}">
            @csrf
            <div class="rs-modal-body">
                <div class="rs-section-label">1. Account Identity &amp; Credentials</div>
                <div class="rs-grid-2 rs-mb-3">
                    <div class="rs-field">
                        <label>Full Name *</label>
                        <input type="text" name="name" class="rs-input" placeholder="e.g. Md. Mubarak Khan" required>
                    </div>
                    <div class="rs-field">
                        <label>Username *</label>
                        <input type="text" name="username" class="rs-input" placeholder="e.g. mubarak_dealer" required>
                    </div>
                    <div class="rs-field">
                        <label>Phone Number *</label>
                        <input type="text" name="phone" class="rs-input" placeholder="017XXXXXXXX" required>
                    </div>
                    <div class="rs-field">
                        <label>Email Address</label>
                        <input type="email" name="email" class="rs-input" placeholder="reseller@example.com">
                    </div>
                    <div class="rs-field">
                        <label>Password *</label>
                        <input type="password" name="password" class="rs-input" placeholder="Minimum 6 characters" required minlength="6">
                    </div>
                    <div class="rs-field">
                        <label>Security PIN (4-6 Digit)</label>
                        <input type="text" name="pin" class="rs-input" maxlength="6" placeholder="e.g. 1234">
                    </div>
                </div>

                <div class="rs-section-label">2. Hierarchy &amp; KYC Details</div>
                <div class="rs-grid-3 rs-mb-3">
                    <div class="rs-field">
                        <label>Reseller Level *</label>
                        <select name="reseller_level_id" class="rs-select" required>
                            <option value="">Select Level</option>
                            @foreach($levels as $item)
                                <option value="{{ $item->id }}">{{ $item->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="rs-field">
                        <label>Role *</label>
                        <select name="role_id" class="rs-select" required>
                            <option value="">Select Role</option>
                            @foreach($roles as $role)
                                <option value="{{ $role->id }}">{{ $role->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="rs-field">
                        <label>Parent Reseller ID</label>
                        <input type="number" name="parent_id" class="rs-input" min="1" placeholder="Optional">
                    </div>
                </div>
                <div class="rs-grid-2 rs-mb-3">
                    <div class="rs-field">
                        <label>NID Number</label>
                        <input type="text" name="nid_number" class="rs-input" placeholder="Optional NID Number">
                    </div>
                    <div class="rs-field">
                        <label>Address</label>
                        <input type="text" name="address" class="rs-input" placeholder="Optional Address">
                    </div>
                </div>

                <div class="rs-section-label">3. Initial Wallet Balances (BDT)</div>
                <div class="rs-grid-3">
                    <div class="rs-wallet-box">
                        <div class="rs-wallet-box-title" style="color: var(--rs-success);">Main Balance</div>
                        <input type="number" step="0.01" min="0" name="balance" class="rs-input" value="0.00">
                        <div class="rs-wallet-help">Initial Main Wallet</div>
                    </div>
                    <div class="rs-wallet-box">
                        <div class="rs-wallet-box-title" style="color: var(--rs-primary);">Drive Balance</div>
                        <input type="number" step="0.01" min="0" name="drive_balance" class="rs-input" value="0.00">
                        <div class="rs-wallet-help">Initial Drive Wallet</div>
                    </div>
                    <div class="rs-wallet-box">
                        <div class="rs-wallet-box-title" style="color: var(--rs-purple);">Bank Balance</div>
                        <input type="number" step="0.01" min="0" name="bank_balance" class="rs-input" value="0.00">
                        <div class="rs-wallet-help">Initial Bank Wallet</div>
                    </div>
                </div>
            </div>
            <div class="rs-modal-footer">
                <button type="button" class="rs-btn rs-btn-ghost" data-rs-close>Cancel</button>
                <button type="submit" class="rs-btn rs-btn-primary" data-submit-btn>Create Reseller</button>
            </div>
        </form>
    </div>
</div>

<!-- 5. EDIT RESELLER MODAL -->
<div class="rs-modal-backdrop" id="rsEditModal" role="dialog" aria-modal="true">
    <div class="rs-modal rs-modal-xl">
        <div class="rs-modal-header">
            <div>
                <h3 class="rs-modal-title" id="rsEditModalTitle">Edit Reseller Account</h3>
                <div class="rs-modal-sub">Update profile info, hierarchy status, credentials, and wallet balances.</div>
            </div>
            <button type="button" class="rs-modal-close" data-rs-close aria-label="Close">&times;</button>
        </div>
        <form id="rsEditForm" class="rs-modal-form" method="POST">
            @csrf
            @method('PUT')
            <div class="rs-modal-body">
                <div class="rs-section-label">1. Account Identity</div>
                <div class="rs-grid-2 rs-mb-3">
                    <div class="rs-field">
                        <label for="rsEditName">Full Name *</label>
                        <input type="text" name="name" id="rsEditName" class="rs-input" required>
                    </div>
                    <div class="rs-field">
                        <label for="rsEditUsername">Username *</label>
                        <input type="text" name="username" id="rsEditUsername" class="rs-input" required>
                    </div>
                    <div class="rs-field">
                        <label for="rsEditPhone">Phone Number</label>
                        <input type="text" name="phone" id="rsEditPhone" class="rs-input">
                    </div>
                    <div class="rs-field">
                        <label for="rsEditEmail">Email Address</label>
                        <input type="email" name="email" id="rsEditEmail" class="rs-input">
                    </div>
                </div>

                <div class="rs-section-label">2. Hierarchy, Status &amp; Security</div>
                <div class="rs-grid-3 rs-mb-3">
                    <div class="rs-field">
                        <label for="rsEditLevel">Reseller Level *</label>
                        <select name="reseller_level_id" id="rsEditLevel" class="rs-select" required>
                            <option value="">Select Level</option>
                            @foreach($levels as $item)
                                <option value="{{ $item->id }}">{{ $item->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="rs-field">
                        <label for="rsEditRole">Role</label>
                        <select name="role_id" id="rsEditRole" class="rs-select">
                            <option value="">Select Role</option>
                            @foreach($roles as $role)
                                <option value="{{ $role->id }}">{{ $role->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="rs-field">
                        <label for="rsEditStatus">Account Status</label>
                        <select name="status" id="rsEditStatus" class="rs-select">
                            <option value="active">Active</option>
                            <option value="pending">Pending</option>
                            <option value="inactive">Inactive</option>
                            <option value="suspended">Suspended</option>
                        </select>
                    </div>
                    <div class="rs-field">
                        <label for="rsEditParentId">Parent Reseller ID</label>
                        <input type="number" name="parent_id" id="rsEditParentId" class="rs-input" min="1" placeholder="Optional">
                    </div>
                    <div class="rs-field">
                        <label for="rsEditPassword">New Password (Optional)</label>
                        <input type="password" name="password" id="rsEditPassword" class="rs-input" minlength="6" placeholder="Leave blank to keep">
                    </div>
                    <div class="rs-field">
                        <label for="rsEditPin">New PIN (4-6 Digit)</label>
                        <input type="text" name="pin" id="rsEditPin" class="rs-input" maxlength="6" placeholder="Leave blank to keep">
                    </div>
                </div>
                <div class="rs-grid-2 rs-mb-3">
                    <div class="rs-field">
                        <label for="rsEditNid">NID Number</label>
                        <input type="text" name="nid_number" id="rsEditNid" class="rs-input" placeholder="NID Number">
                    </div>
                    <div class="rs-field">
                        <label for="rsEditAddress">Address</label>
                        <input type="text" name="address" id="rsEditAddress" class="rs-input" placeholder="Address">
                    </div>
                </div>

                <div class="rs-section-label">3. Wallet Balance Management</div>
                <div class="rs-grid-3 rs-mb-3">
                    <div class="rs-wallet-box">
                        <div class="rs-wallet-box-title" style="color: var(--rs-success);">Main Balance (BDT)</div>
                        <input type="number" step="0.01" min="0" name="balance" id="rsEditBalance" class="rs-input" required>
                        <div class="rs-wallet-help">Main Wallet Balance</div>
                    </div>
                    <div class="rs-wallet-box">
                        <div class="rs-wallet-box-title" style="color: var(--rs-primary);">Drive Balance (BDT)</div>
                        <input type="number" step="0.01" min="0" name="drive_balance" id="rsEditDriveBalance" class="rs-input" required>
                        <div class="rs-wallet-help">Drive Wallet Balance</div>
                    </div>
                    <div class="rs-wallet-box">
                        <div class="rs-wallet-box-title" style="color: var(--rs-purple);">Bank Balance (BDT)</div>
                        <input type="number" step="0.01" min="0" name="bank_balance" id="rsEditBankBalance" class="rs-input">
                        <div class="rs-wallet-help">Bank Wallet Balance</div>
                    </div>
                </div>

                <div class="rs-alert rs-alert-warning" style="margin-bottom: 0;">
                    <span>Any balance changes made here are automatically logged in Wallet History.</span>
                </div>
            </div>
            <div class="rs-modal-footer">
                <button type="button" class="rs-btn rs-btn-ghost" data-rs-close>Cancel</button>
                <button type="submit" class="rs-btn rs-btn-primary" data-submit-btn>Save Changes</button>
            </div>
        </form>
    </div>
</div>

<script>
    (function () {
        const resellersBaseUrl = @json(url('/admin/resellers'));
        const modalIds = ['rsViewModal', 'rsBalanceModal', 'rsResetModal', 'rsAddModal', 'rsEditModal'];
        const modals = modalIds.map(id => document.getElementById(id)).filter(Boolean);
        let activeViewedUser = null;

        // Move modals directly under <body> so parent overflow/transform never clips or traps them
        modals.forEach(m => {
            if (m.parentElement !== document.body) {
                document.body.appendChild(m);
            }
            m.addEventListener('click', function (e) {
                if (e.target === m) closeModal(m);
            });
            m.querySelectorAll('[data-rs-close]').forEach(btn => {
                btn.addEventListener('click', () => closeModal(m));
            });
        });

        function closeAllModals() {
            modals.forEach(m => m.classList.remove('is-open'));
            document.body.style.overflow = '';
        }

        function openModal(id) {
            closeAllModals();
            const m = document.getElementById(id);
            if (!m) return;
            const btn = m.querySelector('[data-submit-btn]');
            if (btn) btn.disabled = false;
            m.classList.add('is-open');
            document.body.style.overflow = 'hidden';
        }

        function closeModal(m) {
            if (!m) return;
            m.classList.remove('is-open');
            if (!modals.some(el => el.classList.contains('is-open'))) {
                document.body.style.overflow = '';
            }
        }

        document.addEventListener('keydown', function (e) {
            if (e.key === 'Escape') closeAllModals();
        });

        document.getElementById('rsOpenAddBtn')?.addEventListener('click', () => openModal('rsAddModal'));

        // Helper functions
        function parseUser(btn) {
            try {
                const u = JSON.parse(btn.dataset.user || '{}');
                return (u && u.id) ? u : null;
            } catch (e) {
                return null;
            }
        }

        function setText(id, val) {
            const el = document.getElementById(id);
            if (el) el.textContent = val;
        }

        function setVal(id, val) {
            const el = document.getElementById(id);
            if (el) el.value = val;
        }

        const fmt = (v) => Number(v || 0).toFixed(2);

        window.rsOpenView = function (btn) {
            const user = parseUser(btn);
            if (!user) return;
            activeViewedUser = user;

            setText('rsViewHeroId', '#' + user.id);
            setText('rsViewHeroName', user.name || '-');
            setText('rsViewHeroSub', '@' + (user.username || '-') + ' • ' + (user.level_name || '-'));
            setText('rsViewMainBal', '\u09F3' + fmt(user.balance));
            setText('rsViewDriveBal', '\u09F3' + fmt(user.drive_balance));
            setText('rsViewBankBal', '\u09F3' + fmt(user.bank_balance));
            setText('rsViewName', user.name || '-');
            setText('rsViewUsername', user.username || '-');
            setText('rsViewPhone', user.phone || '-');
            setText('rsViewEmail', user.email || '-');
            setText('rsViewLevel', user.level_name || '-');
            setText('rsViewRole', user.role_name || '-');
            setText('rsViewStatus', (user.status || 'active').toUpperCase());
            setText('rsViewParent', user.parent_id ? ('#' + user.parent_id) : 'Root / Admin');
            setText('rsViewNid', user.nid_number || '-');
            setText('rsViewAddress', user.address || '-');
            setText('rsViewCreated', user.created_at || '-');
            setText('rsViewUpdated', (user.updated_at || '-') + ' (' + (user.last_login_ip || '-') + ')');

            openModal('rsViewModal');
        };

        document.getElementById('rsViewToEditBtn')?.addEventListener('click', function () {
            if (!activeViewedUser) return;
            populateEditModal(activeViewedUser);
        });

        window.rsOpenBalance = function (btn) {
            const user = parseUser(btn);
            if (!user) return;
            document.getElementById('rsBalanceForm').action = resellersBaseUrl + '/' + user.id + '/balance';
            setVal('rsBalUserLabel', (user.name || '') + ' (#' + user.id + ' • Main: \u09F3' + fmt(user.balance) + ' • Drive: \u09F3' + fmt(user.drive_balance) + ')');
            setVal('rsBalAmount', '');
            setVal('rsBalNote', '');
            openModal('rsBalanceModal');
        };

        window.rsOpenReset = function (btn) {
            const user = parseUser(btn);
            if (!user) return;
            document.getElementById('rsResetForm').action = resellersBaseUrl + '/' + user.id + '/reset-credentials';
            setVal('rsResetUserLabel', (user.name || '') + ' (@' + (user.username || user.id) + ')');
            setVal('rsResetUserEmail', user.email || 'No email set');
            openModal('rsResetModal');
        };

        window.rsOpenEdit = function (btn) {
            const user = parseUser(btn);
            if (!user) return;
            populateEditModal(user);
        };

        function populateEditModal(user) {
            document.getElementById('rsEditForm').action = resellersBaseUrl + '/' + user.id;
            setText('rsEditModalTitle', 'Edit Reseller — ' + (user.name || ('#' + user.id)));
            setVal('rsEditName', user.name || '');
            setVal('rsEditUsername', user.username || '');
            setVal('rsEditPhone', user.phone || '');
            setVal('rsEditEmail', user.email || '');
            setVal('rsEditLevel', user.reseller_level_id || '');
            setVal('rsEditRole', user.role_id || '');
            setVal('rsEditStatus', user.status || 'active');
            setVal('rsEditParentId', user.parent_id || '');
            setVal('rsEditPassword', '');
            setVal('rsEditPin', '');
            setVal('rsEditNid', (user.nid_number && user.nid_number !== '-') ? user.nid_number : '');
            setVal('rsEditAddress', (user.address && user.address !== '-') ? user.address : '');
            setVal('rsEditBalance', fmt(user.balance));
            setVal('rsEditDriveBalance', fmt(user.drive_balance));
            setVal('rsEditBankBalance', fmt(user.bank_balance));
            openModal('rsEditModal');
        }

        window.rsConfirmDelete = function (formEl) {
            const name = formEl.dataset.userName || 'this reseller';
            return window.confirm('Are you sure you want to delete "' + name + '"? This action cannot be undone.');
        };

        // Bulk selection
        const selectAll = document.getElementById('rsSelectAll');
        const getChecks = () => Array.from(document.querySelectorAll('.rs-user-check'));
        const getSelectedIds = () => getChecks().filter(c => c.checked).map(c => c.value);

        function updateSelectedCount() {
            setText('rsSelectedCount', getSelectedIds().length);
        }

        function syncIds(formEl) {
            formEl.querySelectorAll('input[name="ids[]"]').forEach(el => el.remove());
            getSelectedIds().forEach(id => {
                const input = document.createElement('input');
                input.type = 'hidden';
                input.name = 'ids[]';
                input.value = id;
                formEl.appendChild(input);
            });
        }

        selectAll?.addEventListener('change', function () {
            getChecks().forEach(c => c.checked = this.checked);
            updateSelectedCount();
        });

        getChecks().forEach(c => c.addEventListener('change', updateSelectedCount));

        document.getElementById('rsBulkUpdateForm')?.addEventListener('submit', function (e) {
            const ids = getSelectedIds();
            if (ids.length === 0) {
                e.preventDefault();
                alert('Please select at least one reseller first.');
                return;
            }
            const status = this.querySelector('[name="status"]').value;
            const level = this.querySelector('[name="reseller_level_id"]').value;
            if (!status && !level) {
                e.preventDefault();
                alert('Please choose a bulk status or reseller level to update.');
                return;
            }
            syncIds(this);
        });

        document.getElementById('rsBulkDeleteForm')?.addEventListener('submit', function (e) {
            const ids = getSelectedIds();
            if (ids.length === 0) {
                e.preventDefault();
                alert('Please select at least one reseller first.');
                return;
            }
            if (!window.confirm('Are you sure you want to delete ' + ids.length + ' selected reseller(s)?')) {
                e.preventDefault();
                return;
            }
            syncIds(this);
        });

        // Edit confirmation & double-submit guard
        document.getElementById('rsEditForm')?.addEventListener('submit', function (e) {
            if (!window.confirm('Save changes to this reseller account and wallet balances?')) {
                e.preventDefault();
                return;
            }
            const btn = this.querySelector('[data-submit-btn]');
            if (btn) btn.disabled = true;
        });

        ['rsAddForm', 'rsBalanceForm', 'rsResetForm'].forEach(formId => {
            document.getElementById(formId)?.addEventListener('submit', function () {
                const btn = this.querySelector('[data-submit-btn]');
                if (btn) btn.disabled = true;
            });
        });
    })();
</script>
@endsection