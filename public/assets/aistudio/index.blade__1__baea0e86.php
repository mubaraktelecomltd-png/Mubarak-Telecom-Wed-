<!DOCTYPE html>
<html lang="bn">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">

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
                                    if (isset($row->{$col}) && is_scalar($row->{$col}) && trim((string)$row->{$col}) !== '') {
                                        $resolvedSiteName = trim((string)$row->{$col});
                                        break;
                                    }
                                }
                            }
                            if (!$resolvedSiteLogo) {
                                foreach (['site_logo', 'logo', 'app_logo', 'brand_logo', 'header_logo'] as $lcol) {
                                    if (isset($row->{$lcol}) && is_scalar($row->{$lcol}) && trim((string)$row->{$lcol}) !== '') {
                                        $resolvedSiteLogo = trim((string)$row->{$lcol});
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
        $displaySiteLogoUrl = null;
        if (!empty($resolvedSiteLogo)) {
            $rawLogo = trim((string)$resolvedSiteLogo);
            if (preg_match('#^https?://#i', $rawLogo)) {
                $displaySiteLogoUrl = $rawLogo;
            } else {
                $cleanLogo = ltrim(preg_replace('#^(public/|storage/)#', '', $rawLogo), '/');
                if (file_exists(public_path($cleanLogo))) {
                    $displaySiteLogoUrl = asset($cleanLogo);
                } elseif (file_exists(public_path('storage/' . $cleanLogo))) {
                    $displaySiteLogoUrl = asset('storage/' . $cleanLogo);
                } else {
                    $displaySiteLogoUrl = asset($cleanLogo);
                }
            }
        }

        $collection = method_exists($users, 'getCollection') ? $users->getCollection() : collect($users);
        $totalAllCount = (int) ($totalAllResellers ?? (method_exists($users, 'total') ? $users->total() : $collection->count()));
        $activeAllCount = (int) ($totalActiveResellers ?? $collection->filter(fn ($u) => in_array(strtolower((string)($u->status ?? '')), ['active', 'approved', '1'], true))->count());
        $mainBalTotal = (float) ($globalMainBalance ?? $collection->sum(fn ($u) => (float)($u->balance ?? 0)));
        $driveBalTotal = (float) ($globalDriveBalance ?? $collection->sum(fn ($u) => (float)($u->drive_balance ?? 0)));
        $historyRows = $walletHistory ?? [];
    @endphp

    <title>Users &amp; Resellers | {{ $displaySiteName }}</title>

    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css" rel="stylesheet">

    <style>
        :root {
            --primary: #1769d2;
            --primary-dark: #104a99;
            --dark: #0b1e38;
            --dark-2: #15345e;
            --bg: #edf2f9;
            --border: #dde6f2;
            --text-main: #131c31;
            --text-muted: #64748b;
        }

        body {
            background: var(--bg);
            color: var(--text-main);
            font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, "Helvetica Neue", Arial, sans-serif;
            font-size: 14.5px;
            line-height: 1.55;
            padding-bottom: 64px;
        }

        .topbar {
            background: linear-gradient(135deg, var(--dark) 0%, var(--dark-2) 100%);
            color: #fff;
            padding: 15px 28px;
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 14px;
            box-shadow: 0 6px 24px rgba(11, 30, 56, 0.22);
            position: sticky;
            top: 0;
            z-index: 1020;
            border-bottom: 1px solid rgba(255, 255, 255, 0.12);
        }

        .brand-wrap {
            display: flex;
            align-items: center;
            gap: 14px;
            min-width: 0;
        }

        .site-logo-box {
            width: 48px;
            height: 48px;
            border-radius: 13px;
            background: #ffffff;
            border: 2px solid rgba(255, 255, 255, 0.35);
            display: flex;
            align-items: center;
            justify-content: center;
            overflow: hidden;
            flex-shrink: 0;
            box-shadow: 0 4px 12px rgba(0, 0, 0, 0.22);
        }

        .site-logo-box img {
            width: 100%;
            height: 100%;
            object-fit: contain;
            padding: 3px;
        }

        .site-logo-fallback {
            width: 100%;
            height: 100%;
            background: linear-gradient(135deg, #2563eb, #0284c7);
            color: #ffffff;
            font-weight: 800;
            font-size: 18px;
            display: flex;
            align-items: center;
            justify-content: center;
        }

        .brand-title {
            font-weight: 800;
            font-size: 19px;
            letter-spacing: -0.2px;
            color: #ffffff;
            line-height: 1.2;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
        }

        .brand-sub {
            font-size: 12.5px;
            color: rgba(255, 255, 255, 0.78);
            font-weight: 500;
            margin-top: 2px;
        }

        .main {
            padding: 28px 28px;
            max-width: 1720px;
            margin: auto;
        }

        .page-title {
            font-weight: 800;
            font-size: 25px;
            color: var(--dark);
            letter-spacing: -0.3px;
        }

        .kpi-card {
            background: #ffffff;
            border: 1px solid var(--border);
            border-radius: 16px;
            padding: 21px 23px;
            box-shadow: 0 5px 20px rgba(20, 40, 70, 0.045);
            display: flex;
            align-items: center;
            justify-content: space-between;
            transition: transform 0.15s ease, box-shadow 0.15s ease;
        }

        .kpi-card:hover {
            transform: translateY(-2px);
            box-shadow: 0 10px 26px rgba(20, 40, 70, 0.09);
        }

        .kpi-label {
            font-size: 12px;
            font-weight: 700;
            text-transform: uppercase;
            color: var(--text-muted);
            letter-spacing: 0.45px;
            margin-bottom: 5px;
        }

        .kpi-value {
            font-size: 24px;
            font-weight: 800;
            color: var(--text-main);
        }

        .kpi-icon {
            width: 52px;
            height: 52px;
            border-radius: 14px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            font-size: 21px;
            flex-shrink: 0;
        }

        .panel {
            background: #fff;
            border: 1px solid var(--border);
            border-radius: 16px;
            padding: 24px;
            box-shadow: 0 6px 24px rgba(20, 40, 70, 0.05);
        }

        .category-link {
            margin: 3px;
            border-radius: 9px;
            font-weight: 600;
            padding: 8px 15px;
            font-size: 13.5px;
        }

        .table thead th {
            background: #f0f5fc;
            color: #3d4e68;
            font-size: 12px;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.35px;
            white-space: nowrap;
            padding: 15px 12px;
            border-bottom: 2px solid #dce6f3;
        }

        .table tbody td {
            padding: 15px 12px;
            vertical-align: middle;
            white-space: nowrap;
            font-size: 13.5px;
            border-bottom: 1px solid #edf2f8;
        }

        .table tbody tr:hover {
            background-color: #f7faff;
        }

        .user-avatar {
            width: 42px;
            height: 42px;
            border-radius: 12px;
            background: linear-gradient(135deg, #1769d2, #0b1e38);
            color: #ffffff;
            font-weight: 800;
            font-size: 16px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            flex-shrink: 0;
        }

        .user-name {
            font-weight: 700;
            font-size: 14.5px;
            color: #131c31;
        }

        .user-sub {
            color: #64748b;
            font-size: 12px;
            margin-top: 2px;
        }

        .balance-main {
            color: #087443;
            font-weight: 800;
            font-size: 14.5px;
        }

        .balance-drive {
            color: #1769d2;
            font-weight: 800;
            font-size: 14.5px;
        }

        .balance-bank {
            color: #7c3aed;
            font-weight: 700;
            font-size: 14px;
        }

        .balance-label {
            display: block;
            font-size: 10.5px;
            color: #8993a2;
            font-weight: 600;
        }

        .status-badge {
            padding: 6px 12px;
            border-radius: 20px;
            font-size: 11.5px;
            font-weight: 700;
            letter-spacing: 0.25px;
        }

        .btn-primary {
            background: var(--primary);
            border-color: var(--primary);
            font-weight: 600;
        }

        .btn-primary:hover {
            background: var(--primary-dark);
            border-color: var(--primary-dark);
        }

        .btn-action {
            width: 34px;
            height: 34px;
            padding: 0;
            border-radius: 9px;
            display: inline-flex;
            justify-content: center;
            align-items: center;
            font-size: 13px;
        }

        .modal-content {
            border: 0;
            border-radius: 18px;
            overflow: hidden;
            box-shadow: 0 26px 64px rgba(11, 30, 56, 0.28);
        }

        .modal-header {
            background: #f3f7fc;
            border-bottom: 1px solid var(--border);
            padding: 18px 24px;
        }

        .modal-body {
            padding: 24px;
        }

        .modal-footer {
            background: #f8fafd;
            border-top: 1px solid var(--border);
            padding: 15px 24px;
        }

        .form-label {
            font-weight: 700;
            font-size: 12.5px;
            color: #42526b;
            margin-bottom: 6px;
        }

        .form-control, .form-select {
            min-height: 45px;
            border-color: #d5dfec;
            border-radius: 9px;
            font-size: 14px;
            padding: 9px 13px;
        }

        .form-control:focus, .form-select:focus {
            border-color: var(--primary);
            box-shadow: 0 0 0 3.5px rgba(23, 105, 210, 0.14);
        }

        .balance-box {
            background: #f5f9ff;
            border: 1px solid #d5e5fb;
            padding: 16px;
            border-radius: 12px;
        }

        .balance-box h6 {
            font-size: 13.5px;
            font-weight: 800;
            margin-bottom: 10px;
        }

        .balance-help {
            color: #64748b;
            font-size: 11.5px;
            margin-top: 6px;
        }

        .detail-hero {
            background: linear-gradient(135deg, #0b1e38 0%, #1769d2 100%);
            color: #ffffff;
            border-radius: 14px;
            padding: 20px;
            margin-bottom: 18px;
        }

        .detail-item {
            background: #f8fafd;
            border: 1px solid #e2eaf4;
            border-radius: 10px;
            padding: 12px 14px;
            height: 100%;
        }

        .detail-item-label {
            font-size: 11px;
            font-weight: 700;
            text-transform: uppercase;
            color: #64748b;
            margin-bottom: 3px;
        }

        .detail-item-val {
            font-size: 14px;
            font-weight: 700;
            color: #131c31;
            word-break: break-word;
        }

        @media(max-width: 768px) {
            .main { padding: 14px; }
            .panel { padding: 15px; }
            .page-title { font-size: 20px; }
            .topbar { padding: 13px 16px; }
            .brand-title { font-size: 16.5px; }
            .site-logo-box { width: 42px; height: 42px; }
            .kpi-value { font-size: 20px; }
        }
    </style>
</head>

<body>

<header class="topbar">
    <div class="brand-wrap">
        <div class="site-logo-box">
            @if($displaySiteLogoUrl)
                <img src="{{ $displaySiteLogoUrl }}" alt="{{ $displaySiteName }}">
            @else
                <div class="site-logo-fallback">
                    {{ strtoupper(substr((string)$displaySiteName, 0, 1)) }}
                </div>
            @endif
        </div>
        <div style="min-width: 0;">
            <div class="brand-title">{{ $displaySiteName }}</div>
            <div class="brand-sub">Users &amp; Resellers Administration Panel</div>
        </div>
    </div>

    <div class="d-flex align-items-center gap-2 flex-shrink-0">
        <a href="{{ url('/admin') }}" class="btn btn-sm btn-light fw-bold px-3 py-2 shadow-sm">
            <i class="fa-solid fa-gauge-high me-1 text-primary"></i> Dashboard
        </a>
    </div>
</header>

<main class="main">

    @if(session('success'))
        <div class="alert alert-success alert-dismissible fade show shadow-sm" role="alert">
            <i class="fa-solid fa-circle-check me-2"></i>{{ session('success') }}
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    @endif

    @if(session('error'))
        <div class="alert alert-danger alert-dismissible fade show shadow-sm" role="alert">
            <i class="fa-solid fa-circle-exclamation me-2"></i>{{ session('error') }}
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    @endif

    @if($errors->any())
        <div class="alert alert-danger shadow-sm">
            <strong><i class="fa-solid fa-triangle-exclamation me-1"></i> Validation Error</strong>
            <ul class="mb-0 mt-1">
                @foreach($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <!-- Page Header -->
    <div class="d-flex justify-content-between align-items-center flex-wrap gap-3 mb-4">
        <div>
            <h4 class="page-title mb-1">Users &amp; Resellers Management</h4>
            <div class="text-muted">{{ $displaySiteName }} — Full account hierarchy, wallet balance add/deduct history, and instant 4-digit PIN / 6-digit password reset</div>
        </div>

        <button class="btn btn-primary px-4 py-2 shadow-sm" data-bs-toggle="modal" data-bs-target="#addModal">
            <i class="fa-solid fa-user-plus me-2"></i> Add New Reseller
        </button>
    </div>

    <!-- KPI Overview Strip -->
    <div class="row g-3 mb-4">
        <div class="col-xl-3 col-md-6">
            <div class="kpi-card">
                <div>
                    <div class="kpi-label">Total Resellers</div>
                    <div class="kpi-value">{{ number_format($totalAllCount) }}</div>
                </div>
                <div class="kpi-icon bg-primary bg-opacity-10 text-primary">
                    <i class="fa-solid fa-users"></i>
                </div>
            </div>
        </div>
        <div class="col-xl-3 col-md-6">
            <div class="kpi-card">
                <div>
                    <div class="kpi-label">Active Accounts</div>
                    <div class="kpi-value text-success">{{ number_format($activeAllCount) }}</div>
                </div>
                <div class="kpi-icon bg-success bg-opacity-10 text-success">
                    <i class="fa-solid fa-user-check"></i>
                </div>
            </div>
        </div>
        <div class="col-xl-3 col-md-6">
            <div class="kpi-card">
                <div>
                    <div class="kpi-label">Main Wallet Total</div>
                    <div class="kpi-value text-success">৳{{ number_format($mainBalTotal, 2) }}</div>
                </div>
                <div class="kpi-icon bg-success bg-opacity-10 text-success">
                    <i class="fa-solid fa-wallet"></i>
                </div>
            </div>
        </div>
        <div class="col-xl-3 col-md-6">
            <div class="kpi-card">
                <div>
                    <div class="kpi-label">Drive Wallet Total</div>
                    <div class="kpi-value text-primary">৳{{ number_format($driveBalTotal, 2) }}</div>
                </div>
                <div class="kpi-icon bg-primary bg-opacity-10 text-primary">
                    <i class="fa-solid fa-sim-card"></i>
                </div>
            </div>
        </div>
    </div>

    <!-- Categories -->
    <div class="panel mb-4">
        <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-2">
            <div class="fw-bold text-dark">
                <i class="fa-solid fa-layer-group me-2 text-primary"></i>
                Reseller Hierarchy &amp; Categories
            </div>
            <span class="text-muted small">Filter users by reseller tier</span>
        </div>

        <div class="pt-1">
            <a href="{{ route('admin.resellers.all') }}"
               class="btn btn-sm {{ request()->routeIs('admin.resellers.all') ? 'btn-primary' : 'btn-outline-primary' }} category-link">
                <i class="fa-solid fa-globe me-1"></i> All Resellers
            </a>

            @php
                $routeMap = [
                    'sub_admin' => 'admin.resellers.sub-admin',
                    'house' => 'admin.resellers.house',
                    'dgm' => 'admin.resellers.dgm',
                    'dealer' => 'admin.resellers.dealer',
                    'seller' => 'admin.resellers.seller',
                    'retail' => 'admin.resellers.retailer',
                ];
            @endphp

            @foreach($levels as $item)
                @php
                    $slugKey = strtolower((string) ($item->slug ?? ''));
                    $targetRoute = $routeMap[$slugKey] ?? null;
                @endphp

                @if($targetRoute && \Illuminate\Support\Facades\Route::has($targetRoute))
                    <a href="{{ route($targetRoute) }}"
                       class="btn btn-sm {{ request()->routeIs($targetRoute) ? 'btn-dark' : 'btn-outline-secondary' }} category-link">
                        {{ $item->name }}
                    </a>
                @endif
            @endforeach
        </div>
    </div>

    <!-- Reseller Table Panel -->
    <div class="panel mb-4">

        <form method="GET" action="{{ url()->current() }}" class="row g-2 mb-3">
            <div class="col-md-5">
                <div class="input-group">
                    <span class="input-group-text bg-white border-end-0"><i class="fa-solid fa-magnifying-glass text-muted"></i></span>
                    <input type="search" name="search" class="form-control border-start-0"
                           placeholder="Search by ID, name, username, phone or email..."
                           value="{{ request('search') }}">
                </div>
            </div>

            <div class="col-md-2">
                <select name="status" class="form-select">
                    <option value="">All Status</option>
                    <option value="active" {{ request('status') === 'active' ? 'selected' : '' }}>Active</option>
                    <option value="pending" {{ request('status') === 'pending' ? 'selected' : '' }}>Pending</option>
                    <option value="inactive" {{ request('status') === 'inactive' ? 'selected' : '' }}>Inactive</option>
                    <option value="suspended" {{ request('status') === 'suspended' ? 'selected' : '' }}>Suspended</option>
                </select>
            </div>

            <div class="col-md-2">
                <button class="btn btn-primary w-100 h-100">
                    <i class="fa-solid fa-filter me-1"></i> Filter
                </button>
            </div>

            <div class="col-md-2">
                <a href="{{ url()->current() }}" class="btn btn-outline-secondary w-100 h-100 d-inline-flex align-items-center justify-content-center">
                    <i class="fa-solid fa-rotate-left me-1"></i> Reset
                </a>
            </div>
        </form>

        <!-- Bulk Action Bar (Separate from Bulk Delete Form so form actions never collide) -->
        <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3 bg-light p-2 px-3 rounded-3 border">
            <div class="d-flex align-items-center flex-wrap gap-2">
                <form id="bulkUpdateForm" method="POST" action="{{ route('admin.resellers.bulk-update') }}" class="d-inline-flex align-items-center flex-wrap gap-2">
                    @csrf
                    <select name="status" class="form-select form-select-sm" style="min-height:34px; width:auto;">
                        <option value="">Bulk Status...</option>
                        <option value="active">Set Active</option>
                        <option value="pending">Set Pending</option>
                        <option value="inactive">Set Inactive</option>
                        <option value="suspended">Set Suspended</option>
                    </select>
                    <select name="reseller_level_id" class="form-select form-select-sm" style="min-height:34px; width:auto;">
                        <option value="">Bulk Level...</option>
                        @foreach($levels as $item)
                            <option value="{{ $item->id }}">{{ $item->name }}</option>
                        @endforeach
                    </select>
                    <button type="submit" class="btn btn-sm btn-dark fw-semibold">
                        <i class="fa-solid fa-check-double me-1"></i> Bulk Update
                    </button>
                </form>

                <form id="bulkDeleteForm" method="POST" action="{{ route('admin.resellers.bulk-destroy') }}" class="d-inline">
                    @csrf
                    @method('DELETE')
                    <button type="submit" class="btn btn-sm btn-danger fw-semibold"
                            onclick="return confirm('নির্বাচিত Reseller-দের Delete করতে চান?')">
                        <i class="fa-solid fa-trash-can me-1"></i> Delete Selected
                    </button>
                </form>

                <span class="text-muted small ms-1">
                    Selected: <strong id="selectedCount" class="text-dark">0</strong>
                </span>
            </div>

            <div class="text-muted small">
                Showing <strong>{{ $collection->count() }}</strong> of <strong>{{ $totalAllCount }}</strong> records
            </div>
        </div>

        <div class="table-responsive">
            <table class="table table-hover align-middle">
                <thead>
                <tr>
                    <th style="width: 38px;"><input type="checkbox" id="selectAll" class="form-check-input"></th>
                    <th>ID</th>
                    <th>Reseller Information</th>
                    <th>Phone &amp; Email</th>
                    <th>Level &amp; Role</th>
                    <th>Parent</th>
                    <th>Main Balance</th>
                    <th>Drive Balance</th>
                    <th>Bank Balance</th>
                    <th>Status</th>
                    <th>Joined</th>
                    <th class="text-end">Action</th>
                </tr>
                </thead>

                <tbody>
                @forelse($users as $user)
                    @php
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
                            'status'            => $user->status ?? 'active',
                            'balance'           => round((float)($user->balance ?? 0), 2),
                            'drive_balance'     => round((float)($user->drive_balance ?? 0), 2),
                            'bank_balance'      => round((float)($user->bank_balance ?? 0), 2),
                            'nid_number'        => $user->nid_number ?? ($user->nid ?? '-'),
                            'address'           => $user->address ?? '-',
                            'last_login_ip'     => $user->last_login_ip ?? ($user->ip_address ?? '-'),
                            'created_at'        => optional($user->created_at)->format('d M Y, h:i A') ?? '-',
                            'updated_at'        => optional($user->updated_at)->format('d M Y, h:i A') ?? '-',
                        ];
                        $encodedUser = htmlspecialchars(json_encode($userPayload, JSON_UNESCAPED_UNICODE), ENT_QUOTES, 'UTF-8');
                    @endphp
                    <tr>
                        <td>
                            <input type="checkbox" class="form-check-input user-check" value="{{ $user->id }}">
                        </td>

                        <td><strong>#{{ $user->id }}</strong></td>

                        <td>
                            <div class="d-flex align-items-center gap-2">
                                <div class="user-avatar">
                                    {{ strtoupper(substr((string)($user->name ?? 'U'), 0, 1)) }}
                                </div>
                                <div>
                                    <div class="user-name">{{ $user->name }}</div>
                                    <div class="user-sub">@{{ $user->username }}</div>
                                </div>
                            </div>
                        </td>

                        <td>
                            <div class="fw-semibold text-dark">{{ $user->phone ?? '-' }}</div>
                            <div class="user-sub">{{ $user->email ?? 'No email' }}</div>
                        </td>

                        <td>
                            <span class="badge bg-primary bg-opacity-10 text-primary border border-primary-subtle px-2 py-1">
                                {{ $user->resellerLevel->name ?? ($user->level ?? '-') }}
                            </span>
                            @if(!empty($user->role?->name) || is_string($user->role ?? null))
                                <div class="user-sub">Role: {{ $user->role->name ?? $user->role }}</div>
                            @endif
                        </td>

                        <td>
                            @if(!empty($user->parent_id))
                                <span class="badge bg-light text-dark border">#{{ $user->parent_id }}</span>
                            @else
                                <span class="text-muted small">Root / Admin</span>
                            @endif
                        </td>

                        <td>
                            <span class="balance-main">
                                ৳{{ number_format((float)($user->balance ?? 0), 2) }}
                            </span>
                            <span class="balance-label">Main Wallet</span>
                        </td>

                        <td>
                            <span class="balance-drive">
                                ৳{{ number_format((float)($user->drive_balance ?? 0), 2) }}
                            </span>
                            <span class="balance-label">Drive Wallet</span>
                        </td>

                        <td>
                            <span class="balance-bank">
                                ৳{{ number_format((float)($user->bank_balance ?? 0), 2) }}
                            </span>
                            <span class="balance-label">Bank Wallet</span>
                        </td>

                        <td>
                            @if(($user->status ?? '') === 'active')
                                <span class="badge bg-success status-badge">Active</span>
                            @elseif(($user->status ?? '') === 'pending')
                                <span class="badge bg-warning text-dark status-badge">Pending</span>
                            @elseif(($user->status ?? '') === 'suspended')
                                <span class="badge bg-danger status-badge">Suspended</span>
                            @else
                                <span class="badge bg-secondary status-badge">
                                    {{ ucfirst($user->status ?? 'Active') }}
                                </span>
                            @endif
                        </td>

                        <td>
                            <div class="fw-semibold">{{ optional($user->created_at)->format('d M Y') }}</div>
                            <div class="user-sub">{{ optional($user->created_at)->format('h:i A') }}</div>
                        </td>

                        <td class="text-end">
                            <div class="d-inline-flex align-items-center gap-1">
                                <button type="button"
                                        class="btn btn-sm btn-outline-info btn-action"
                                        title="View Full Profile"
                                        data-user="{{ $encodedUser }}"
                                        onclick="openViewModalFromBtn(this)">
                                    <i class="fa-solid fa-eye"></i>
                                </button>

                                <button type="button"
                                        class="btn btn-sm btn-outline-success btn-action"
                                        title="Add / Deduct Wallet Balance"
                                        data-user="{{ $encodedUser }}"
                                        onclick="openBalanceModalFromBtn(this)">
                                    <i class="fa-solid fa-bangladeshi-taka-sign"></i>
                                </button>

                                <button type="button"
                                        class="btn btn-sm btn-outline-warning btn-action text-dark"
                                        title="Reset 4-Digit PIN / 6-Digit Password & Email"
                                        data-user="{{ $encodedUser }}"
                                        onclick="openResetModalFromBtn(this)">
                                    <i class="fa-solid fa-key"></i>
                                </button>

                                <button type="button"
                                        class="btn btn-sm btn-outline-primary btn-action"
                                        title="Edit Reseller & Balances"
                                        data-user="{{ $encodedUser }}"
                                        onclick="openEditModalFromBtn(this)">
                                    <i class="fa-solid fa-pen"></i>
                                </button>

                                <form method="POST"
                                      action="{{ route('admin.resellers.destroy', $user->id) }}"
                                      class="d-inline"
                                      onsubmit="return confirm('এই Reseller-কে Delete করতে চান?')">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="btn btn-sm btn-outline-danger btn-action" title="Delete Reseller">
                                        <i class="fa-solid fa-trash"></i>
                                    </button>
                                </form>
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="12" class="text-center text-muted py-5">
                            <i class="fa-solid fa-users-slash fa-2x mb-2 text-secondary"></i>
                            <div class="fw-semibold">কোনো Reseller পাওয়া যায়নি।</div>
                        </td>
                    </tr>
                @endforelse
                </tbody>
            </table>
        </div>

        <div class="mt-3">
            {{ $users->withQueryString()->links() }}
        </div>
    </div>

    <!-- Wallet Balance Add / Deduct History Panel -->
    <div class="panel">
        <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
            <div>
                <h5 class="fw-bold mb-0 text-dark">
                    <i class="fa-solid fa-clock-rotate-left me-2 text-primary"></i>
                    Wallet Balance Add / Deduct History
                </h5>
                <div class="text-muted small">Recent Main, Drive &amp; Bank wallet adjustments with transaction IDs and balance audit trail</div>
            </div>
            <span class="badge bg-primary bg-opacity-10 text-primary border border-primary-subtle px-3 py-2">
                Latest {{ count($walletHistory ?? []) }} Logs
            </span>
        </div>

        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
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
                        <td><span class="badge bg-light text-dark border font-monospace">{{ $h['trx_id'] ?? '-' }}</span></td>
                        <td class="fw-semibold">{{ $h['user_name'] ?? '-' }}</td>
                        <td><span class="badge bg-info bg-opacity-10 text-dark border">{{ $h['wallet'] ?? 'MAIN' }}</span></td>
                        <td>
                            @if(!empty($h['is_credit']))
                                <span class="badge bg-success status-badge">{{ $h['action'] ?? 'ADD (+)' }}</span>
                            @else
                                <span class="badge bg-danger status-badge">{{ $h['action'] ?? 'DEDUCT (-)' }}</span>
                            @endif
                        </td>
                        <td>
                            <strong class="{{ !empty($h['is_credit']) ? 'text-success' : 'text-danger' }}">
                                {{ !empty($h['is_credit']) ? '+' : '-' }}৳{{ number_format((float)($h['amount'] ?? 0), 2) }}
                            </strong>
                        </td>
                        <td class="text-muted small" style="white-space: normal; min-width: 220px;">{{ $h['note'] ?? '-' }}</td>
                        <td class="small text-muted">{{ $h['created_at'] ?? '-' }}</td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="7" class="text-center text-muted py-4">
                            এখনো কোনো ব্যালেন্স অ্যাড বা বিয়োগ হিস্ট্রি রেকর্ড হয়নি।
                        </td>
                    </tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </div>

</main>

<!-- VIEW FULL USER PROFILE MODAL -->
<div class="modal fade" id="viewModal" tabindex="-1">
    <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title fw-bold">
                    <i class="fa-solid fa-id-card text-primary me-2"></i>
                    {{ $displaySiteName }} — Complete User Profile
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>

            <div class="modal-body">
                <div class="detail-hero d-flex justify-content-between align-items-center flex-wrap gap-3">
                    <div>
                        <div class="small text-uppercase opacity-75 fw-bold">Account Holder</div>
                        <h4 class="fw-bold mb-1" id="viewHeroName">-</h4>
                        <div class="small opacity-90" id="viewHeroSub">-</div>
                    </div>
                    <div class="text-end">
                        <span class="badge bg-light text-dark px-3 py-2 fs-6 fw-bold" id="viewHeroId">#0</span>
                    </div>
                </div>

                <div class="row g-3 mb-3">
                    <div class="col-md-4">
                        <div class="balance-box border-success-subtle bg-success bg-opacity-10">
                            <div class="detail-item-label text-success">Main Balance</div>
                            <div class="fs-5 fw-bold text-success" id="viewMainBal">৳0.00</div>
                        </div>
                    </div>
                    <div class="col-md-4">
                        <div class="balance-box">
                            <div class="detail-item-label text-primary">Drive Balance</div>
                            <div class="fs-5 fw-bold text-primary" id="viewDriveBal">৳0.00</div>
                        </div>
                    </div>
                    <div class="col-md-4">
                        <div class="balance-box border-info-subtle bg-info bg-opacity-10">
                            <div class="detail-item-label text-dark">Bank Balance</div>
                            <div class="fs-5 fw-bold text-dark" id="viewBankBal">৳0.00</div>
                        </div>
                    </div>
                </div>

                <div class="row g-3">
                    <div class="col-md-6">
                        <div class="detail-item">
                            <div class="detail-item-label">Full Name</div>
                            <div class="detail-item-val" id="viewName">-</div>
                        </div>
                    </div>
                    <div class="col-md-6">
                        <div class="detail-item">
                            <div class="detail-item-label">Username</div>
                            <div class="detail-item-val" id="viewUsername">-</div>
                        </div>
                    </div>
                    <div class="col-md-6">
                        <div class="detail-item">
                            <div class="detail-item-label">Mobile Number</div>
                            <div class="detail-item-val" id="viewPhone">-</div>
                        </div>
                    </div>
                    <div class="col-md-6">
                        <div class="detail-item">
                            <div class="detail-item-label">Email Address</div>
                            <div class="detail-item-val" id="viewEmail">-</div>
                        </div>
                    </div>
                    <div class="col-md-6">
                        <div class="detail-item">
                            <div class="detail-item-label">Reseller Level</div>
                            <div class="detail-item-val" id="viewLevel">-</div>
                        </div>
                    </div>
                    <div class="col-md-6">
                        <div class="detail-item">
                            <div class="detail-item-label">Assigned Role</div>
                            <div class="detail-item-val" id="viewRole">-</div>
                        </div>
                    </div>
                    <div class="col-md-4">
                        <div class="detail-item">
                            <div class="detail-item-label">Account Status</div>
                            <div class="detail-item-val" id="viewStatus">-</div>
                        </div>
                    </div>
                    <div class="col-md-4">
                        <div class="detail-item">
                            <div class="detail-item-label">Parent Reseller ID</div>
                            <div class="detail-item-val" id="viewParent">-</div>
                        </div>
                    </div>
                    <div class="col-md-4">
                        <div class="detail-item">
                            <div class="detail-item-label">NID / KYC Number</div>
                            <div class="detail-item-val" id="viewNid">-</div>
                        </div>
                    </div>
                    <div class="col-md-12">
                        <div class="detail-item">
                            <div class="detail-item-label">Address</div>
                            <div class="detail-item-val" id="viewAddress">-</div>
                        </div>
                    </div>
                    <div class="col-md-6">
                        <div class="detail-item">
                            <div class="detail-item-label">Joined Date &amp; Time</div>
                            <div class="detail-item-val" id="viewCreated">-</div>
                        </div>
                    </div>
                    <div class="col-md-6">
                        <div class="detail-item">
                            <div class="detail-item-label">Last Updated / IP</div>
                            <div class="detail-item-val" id="viewUpdated">-</div>
                        </div>
                    </div>
                </div>
            </div>

            <div class="modal-footer">
                <button type="button" class="btn btn-light" data-bs-dismiss="modal">Close</button>
                <button type="button" class="btn btn-primary" id="viewToEditBtn">
                    <i class="fa-solid fa-pen-to-square me-1"></i> Edit This Account
                </button>
            </div>
        </div>
    </div>
</div>

<!-- BALANCE ADD / DEDUCT MODAL -->
<div class="modal fade" id="balanceModal" tabindex="-1">
    <div class="modal-dialog modal-md modal-dialog-centered">
        <div class="modal-content">
            <form id="balanceForm" method="POST">
                @csrf

                <div class="modal-header">
                    <h5 class="modal-title fw-bold">
                        <i class="fa-solid fa-wallet text-success me-2"></i>
                        Add / Deduct Wallet Balance
                    </h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>

                <div class="modal-body">
                    <div class="mb-3">
                        <label class="form-label">Selected Reseller</label>
                        <input type="text" id="balUserLabel" class="form-control fw-bold bg-light" readonly>
                    </div>

                    <div class="row g-3 mb-3">
                        <div class="col-md-6">
                            <label class="form-label">Wallet *</label>
                            <select name="wallet" id="balWalletSelect" class="form-select" required>
                                <option value="balance">Main Balance</option>
                                <option value="drive_balance">Drive Balance</option>
                                <option value="bank_balance">Bank Balance</option>
                            </select>
                        </div>

                        <div class="col-md-6">
                            <label class="form-label">Action *</label>
                            <select name="action_type" class="form-select" required>
                                <option value="add">Add Balance (+)</option>
                                <option value="deduct">Deduct Balance (-)</option>
                            </select>
                        </div>
                    </div>

                    <div class="mb-3">
                        <label class="form-label">Amount (BDT) *</label>
                        <input type="number" step="0.01" min="1" name="amount" class="form-control" placeholder="e.g. 500" required>
                    </div>

                    <div class="mb-0">
                        <label class="form-label">Note / Reference</label>
                        <input type="text" name="note" class="form-control" placeholder="e.g. Admin Manual Top-up / Adjustment">
                    </div>
                </div>

                <div class="modal-footer">
                    <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-success px-4 fw-bold">
                        <i class="fa-solid fa-check me-1"></i> Submit &amp; Save History
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- RESET 4-DIGIT PIN & 6-DIGIT PASSWORD MODAL -->
<div class="modal fade" id="resetCredModal" tabindex="-1">
    <div class="modal-dialog modal-md modal-dialog-centered">
        <div class="modal-content">
            <form id="resetCredForm" method="POST">
                @csrf

                <div class="modal-header">
                    <h5 class="modal-title fw-bold">
                        <i class="fa-solid fa-key text-warning me-2"></i>
                        Reset PIN (4-Digit) &amp; Password (6-Digit)
                    </h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>

                <div class="modal-body">
                    <div class="mb-3">
                        <label class="form-label">Reseller Account</label>
                        <input type="text" id="resetUserLabel" class="form-control fw-bold bg-light" readonly>
                    </div>

                    <div class="mb-3">
                        <label class="form-label">Recipient Email</label>
                        <input type="text" id="resetUserEmail" class="form-control bg-light" readonly>
                    </div>

                    <div class="mb-3">
                        <label class="form-label">What to Reset? *</label>
                        <select name="reset_type" class="form-select" required>
                            <option value="both">Both: 4-Digit PIN + 6-Digit Password</option>
                            <option value="pin">4-Digit Security PIN Only</option>
                            <option value="password">6-Digit Login Password Only</option>
                        </select>
                    </div>

                    <div class="alert alert-info small mb-0">
                        <i class="fa-solid fa-envelope-circle-check me-1"></i>
                        ক্লিক করার সাথে সাথে নতুন <strong>৪ সংখ্যার PIN</strong> এবং/অথবা <strong>৬ সংখ্যার Password</strong> জেনারেট হয়ে ইউজারের ইমেইলে পাঠানো হবে এবং ওই কোড দিয়েই লগইন করা যাবে।
                    </div>
                </div>

                <div class="modal-footer">
                    <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-warning text-dark px-4 fw-bold">
                        <i class="fa-solid fa-paper-plane me-1"></i> Reset &amp; Send Email
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- ADD RESELLER MODAL -->
<div class="modal fade" id="addModal" tabindex="-1">
    <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content">

            <form method="POST" action="{{ route('admin.resellers.store') }}">
                @csrf

                <div class="modal-header">
                    <h5 class="modal-title fw-bold">
                        <i class="fa-solid fa-user-plus text-primary me-2"></i>
                        Add New Reseller Account
                    </h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>

                <div class="modal-body">
                    <div class="row g-3">

                        <div class="col-md-6">
                            <label class="form-label">Full Name *</label>
                            <input type="text" name="name" class="form-control" placeholder="e.g. Md. Mubarak Khan" required>
                        </div>

                        <div class="col-md-6">
                            <label class="form-label">Username *</label>
                            <input type="text" name="username" class="form-control" placeholder="e.g. mubarak_dealer" required>
                        </div>

                        <div class="col-md-6">
                            <label class="form-label">Phone Number *</label>
                            <input type="text" name="phone" class="form-control" placeholder="017XXXXXXXX" required>
                        </div>

                        <div class="col-md-6">
                            <label class="form-label">Email Address</label>
                            <input type="email" name="email" class="form-control" placeholder="reseller@example.com">
                        </div>

                        <div class="col-md-6">
                            <label class="form-label">Password *</label>
                            <input type="password" name="password" class="form-control"
                                   placeholder="Minimum 6 characters" required minlength="6">
                        </div>

                        <div class="col-md-6">
                            <label class="form-label">Security PIN (4-6 Digit)</label>
                            <input type="text" name="pin" class="form-control" maxlength="6" placeholder="e.g. 1234">
                        </div>

                        <div class="col-md-4">
                            <label class="form-label">Reseller Level *</label>
                            <select name="reseller_level_id" class="form-select" required>
                                <option value="">Select Level</option>
                                @foreach($levels as $item)
                                    <option value="{{ $item->id }}">{{ $item->name }}</option>
                                @endforeach
                            </select>
                        </div>

                        <div class="col-md-4">
                            <label class="form-label">Role *</label>
                            <select name="role_id" class="form-select" required>
                                <option value="">Select Role</option>
                                @foreach($roles as $role)
                                    <option value="{{ $role->id }}">{{ $role->name }}</option>
                                @endforeach
                            </select>
                        </div>

                        <div class="col-md-4">
                            <label class="form-label">Parent Reseller ID</label>
                            <input type="number" name="parent_id" class="form-control" min="1" placeholder="Optional">
                        </div>

                        <div class="col-md-6">
                            <label class="form-label">NID Number</label>
                            <input type="text" name="nid_number" class="form-control" placeholder="Optional NID Number">
                        </div>

                        <div class="col-md-6">
                            <label class="form-label">Address</label>
                            <input type="text" name="address" class="form-control" placeholder="Optional Address">
                        </div>

                        <div class="col-md-4">
                            <div class="balance-box">
                                <h6 class="text-success"><i class="fa-solid fa-wallet me-1"></i> Main Balance</h6>
                                <input type="number" step="0.01" min="0"
                                       name="balance" class="form-control" value="0.00">
                                <div class="balance-help">Initial Main Balance (BDT)</div>
                            </div>
                        </div>

                        <div class="col-md-4">
                            <div class="balance-box">
                                <h6 class="text-primary"><i class="fa-solid fa-coins me-1"></i> Drive Balance</h6>
                                <input type="number" step="0.01" min="0"
                                       name="drive_balance" class="form-control" value="0.00">
                                <div class="balance-help">Initial Drive Balance (BDT)</div>
                            </div>
                        </div>

                        <div class="col-md-4">
                            <div class="balance-box">
                                <h6 class="text-dark"><i class="fa-solid fa-building-columns me-1"></i> Bank Balance</h6>
                                <input type="number" step="0.01" min="0"
                                       name="bank_balance" class="form-control" value="0.00">
                                <div class="balance-help">Initial Bank Balance (BDT)</div>
                            </div>
                        </div>

                    </div>
                </div>

                <div class="modal-footer">
                    <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary px-4">
                        <i class="fa-solid fa-check me-1"></i> Create Reseller
                    </button>
                </div>
            </form>

        </div>
    </div>
</div>

<!-- EDIT RESELLER MODAL -->
<div class="modal fade" id="editModal" tabindex="-1">
    <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content">

            <form id="editForm" method="POST">
                @csrf
                @method('PUT')

                <div class="modal-header">
                    <h5 class="modal-title fw-bold">
                        <i class="fa-solid fa-user-pen text-primary me-2"></i>
                        Edit Complete Reseller Account
                    </h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>

                <div class="modal-body">

                    <div class="row g-3 mb-4">

                        <div class="col-md-6">
                            <label class="form-label">Full Name *</label>
                            <input type="text" name="name" id="editName"
                                   class="form-control" required>
                        </div>

                        <div class="col-md-6">
                            <label class="form-label">Username *</label>
                            <input type="text" name="username" id="editUsername"
                                   class="form-control" required>
                        </div>

                        <div class="col-md-6">
                            <label class="form-label">Phone Number</label>
                            <input type="text" name="phone" id="editPhone"
                                   class="form-control">
                        </div>

                        <div class="col-md-6">
                            <label class="form-label">Email Address</label>
                            <input type="email" name="email" id="editEmail"
                                   class="form-control">
                        </div>

                        <div class="col-md-4">
                            <label class="form-label">Reseller Level *</label>
                            <select name="reseller_level_id" id="editLevel"
                                    class="form-select" required>
                                <option value="">Select Level</option>
                                @foreach($levels as $item)
                                    <option value="{{ $item->id }}">{{ $item->name }}</option>
                                @endforeach
                            </select>
                        </div>

                        <div class="col-md-4">
                            <label class="form-label">Role</label>
                            <select name="role_id" id="editRole" class="form-select">
                                <option value="">Select Role</option>
                                @foreach($roles as $role)
                                    <option value="{{ $role->id }}">{{ $role->name }}</option>
                                @endforeach
                            </select>
                        </div>

                        <div class="col-md-4">
                            <label class="form-label">Account Status</label>
                            <select name="status" id="editStatus" class="form-select">
                                <option value="active">Active</option>
                                <option value="pending">Pending</option>
                                <option value="inactive">Inactive</option>
                                <option value="suspended">Suspended</option>
                            </select>
                        </div>

                        <div class="col-md-4">
                            <label class="form-label">Parent Reseller ID</label>
                            <input type="number" name="parent_id" id="editParentId"
                                   class="form-control" min="1" placeholder="Optional">
                        </div>

                        <div class="col-md-4">
                            <label class="form-label">New Password (Optional)</label>
                            <input type="password" name="password" id="editPassword"
                                   class="form-control" minlength="6" placeholder="Leave blank to keep current">
                        </div>

                        <div class="col-md-4">
                            <label class="form-label">New Security PIN (4-6 Digit)</label>
                            <input type="text" name="pin" id="editPin"
                                   class="form-control" maxlength="6" placeholder="Leave blank to keep current">
                        </div>

                        <div class="col-md-6">
                            <label class="form-label">NID Number</label>
                            <input type="text" name="nid_number" id="editNid"
                                   class="form-control" placeholder="NID Number">
                        </div>

                        <div class="col-md-6">
                            <label class="form-label">Address</label>
                            <input type="text" name="address" id="editAddress"
                                   class="form-control" placeholder="Address">
                        </div>

                    </div>

                    <div class="border-top pt-3">
                        <h6 class="fw-bold mb-3">
                            <i class="fa-solid fa-wallet text-primary me-2"></i>
                            Wallet Balance Management
                        </h6>

                        <div class="row g-3">

                            <div class="col-md-4">
                                <div class="balance-box">
                                    <h6 class="text-success">
                                        <i class="fa-solid fa-wallet me-1"></i>
                                        Main Balance (BDT)
                                    </h6>

                                    <input type="number" step="0.01" min="0"
                                           name="balance" id="editBalance"
                                           class="form-control" required>

                                    <div class="balance-help">
                                        Reseller-এর Main Wallet Balance
                                    </div>
                                </div>
                            </div>

                            <div class="col-md-4">
                                <div class="balance-box">
                                    <h6 class="text-primary">
                                        <i class="fa-solid fa-coins me-1"></i>
                                        Drive Balance (BDT)
                                    </h6>

                                    <input type="number" step="0.01" min="0"
                                           name="drive_balance" id="editDriveBalance"
                                           class="form-control" required>

                                    <div class="balance-help">
                                        Reseller-এর Drive Wallet Balance
                                    </div>
                                </div>
                            </div>

                            <div class="col-md-4">
                                <div class="balance-box">
                                    <h6 class="text-dark">
                                        <i class="fa-solid fa-building-columns me-1"></i>
                                        Bank Balance (BDT)
                                    </h6>

                                    <input type="number" step="0.01" min="0"
                                           name="bank_balance" id="editBankBalance"
                                           class="form-control">

                                    <div class="balance-help">
                                        Reseller-এর Bank Wallet Balance
                                    </div>
                                </div>
                            </div>

                        </div>

                        <div class="alert alert-warning small mt-3 mb-0">
                            <i class="fa-solid fa-triangle-exclamation me-1"></i>
                            ব্যালেন্স পরিবর্তন করলে স্বয়ংক্রিয়ভাবে Wallet History-তে তার হিসাব সংরক্ষিত হবে।
                        </div>
                    </div>

                </div>

                <div class="modal-footer">
                    <button type="button" class="btn btn-light" data-bs-dismiss="modal">
                        Cancel
                    </button>

                    <button type="submit" class="btn btn-primary px-4">
                        <i class="fa-solid fa-floppy-disk me-1"></i>
                        Save Changes
                    </button>
                </div>

            </form>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>

<script>
    const selectAll = document.getElementById('selectAll');
    const resellersBaseUrl = {{ json_encode(url('/admin/resellers')) }};
    let activeViewedUser = null;

    function getChecks() {
        return [...document.querySelectorAll('.user-check')];
    }

    function getSelectedIds() {
        return getChecks().filter(item => item.checked).map(item => item.value);
    }

    function updateSelectedCount() {
        const count = getSelectedIds().length;
        const countEl = document.getElementById('selectedCount');
        if (countEl) {
            countEl.textContent = count;
        }
    }

    function syncSelectedIdsToForm(formEl) {
        if (!formEl) return;
        formEl.querySelectorAll('input[name="ids[]"]').forEach(el => el.remove());
        getSelectedIds().forEach(id => {
            const hidden = document.createElement('input');
            hidden.type = 'hidden';
            hidden.name = 'ids[]';
            hidden.value = id;
            formEl.appendChild(hidden);
        });
    }

    selectAll?.addEventListener('change', function () {
        getChecks().forEach(item => item.checked = this.checked);
        updateSelectedCount();
    });

    getChecks().forEach(item => {
        item.addEventListener('change', updateSelectedCount);
    });

    document.getElementById('bulkUpdateForm')?.addEventListener('submit', function (event) {
        const ids = getSelectedIds();
        if (ids.length === 0) {
            event.preventDefault();
            alert('প্রথমে অন্তত একজন Reseller নির্বাচন করুন।');
            return;
        }
        syncSelectedIdsToForm(this);
    });

    document.getElementById('bulkDeleteForm')?.addEventListener('submit', function (event) {
        const ids = getSelectedIds();
        if (ids.length === 0) {
            event.preventDefault();
            alert('প্রথমে অন্তত একজন Reseller নির্বাচন করুন।');
            return;
        }
        syncSelectedIdsToForm(this);
    });

    function parseUserButton(btn) {
        try {
            const u = JSON.parse(btn.getAttribute('data-user') || '{}');
            return (u && u.id) ? u : null;
        } catch (e) {
            return null;
        }
    }

    function openViewModalFromBtn(btn) {
        const user = parseUserButton(btn);
        if (!user) return;

        activeViewedUser = user;

        document.getElementById('viewHeroId').textContent = '#' + user.id;
        document.getElementById('viewHeroName').textContent = user.name || '-';
        document.getElementById('viewHeroSub').textContent = '@' + (user.username || '-') + ' • ' + (user.level_name || '-');

        document.getElementById('viewMainBal').textContent = '৳' + Number(user.balance || 0).toFixed(2);
        document.getElementById('viewDriveBal').textContent = '৳' + Number(user.drive_balance || 0).toFixed(2);
        document.getElementById('viewBankBal').textContent = '৳' + Number(user.bank_balance || 0).toFixed(2);

        document.getElementById('viewName').textContent = user.name || '-';
        document.getElementById('viewUsername').textContent = user.username || '-';
        document.getElementById('viewPhone').textContent = user.phone || '-';
        document.getElementById('viewEmail').textContent = user.email || '-';
        document.getElementById('viewLevel').textContent = user.level_name || '-';
        document.getElementById('viewRole').textContent = user.role_name || '-';
        document.getElementById('viewStatus').textContent = (user.status || 'active').toUpperCase();
        document.getElementById('viewParent').textContent = user.parent_id ? ('#' + user.parent_id) : 'Root / Admin';
        document.getElementById('viewNid').textContent = user.nid_number || '-';
        document.getElementById('viewAddress').textContent = user.address || '-';
        document.getElementById('viewCreated').textContent = user.created_at || '-';
        document.getElementById('viewUpdated').textContent = (user.updated_at || '-') + ' (' + (user.last_login_ip || '-') + ')';

        bootstrap.Modal.getOrCreateInstance(document.getElementById('viewModal')).show();
    }

    document.getElementById('viewToEditBtn')?.addEventListener('click', function () {
        if (!activeViewedUser) return;
        bootstrap.Modal.getOrCreateInstance(document.getElementById('viewModal')).hide();
        populateAndShowEditModal(activeViewedUser);
    });

    function openBalanceModalFromBtn(btn) {
        const user = parseUserButton(btn);
        if (!user) return;

        document.getElementById('balanceForm').action = resellersBaseUrl + '/' + user.id + '/balance';
        document.getElementById('balUserLabel').value =
            (user.name || '') + ' (#' + user.id + ' • Main: ৳' + Number(user.balance || 0).toFixed(2) + ' • Drive: ৳' + Number(user.drive_balance || 0).toFixed(2) + ')';

        bootstrap.Modal.getOrCreateInstance(document.getElementById('balanceModal')).show();
    }

    function openResetModalFromBtn(btn) {
        const user = parseUserButton(btn);
        if (!user) return;

        document.getElementById('resetCredForm').action = resellersBaseUrl + '/' + user.id + '/reset-credentials';
        document.getElementById('resetUserLabel').value = (user.name || '') + ' (@' + (user.username || user.id) + ')';
        document.getElementById('resetUserEmail').value = user.email || 'ইমেইল সেট করা নেই';

        bootstrap.Modal.getOrCreateInstance(document.getElementById('resetCredModal')).show();
    }

    function openEditModalFromBtn(btn) {
        const user = parseUserButton(btn);
        if (!user) return;
        populateAndShowEditModal(user);
    }

    function populateAndShowEditModal(user) {
        const form = document.getElementById('editForm');
        form.action = resellersBaseUrl + '/' + user.id;

        document.getElementById('editName').value = user.name || '';
        document.getElementById('editUsername').value = user.username || '';
        document.getElementById('editPhone').value = user.phone || '';
        document.getElementById('editEmail').value = user.email || '';
        document.getElementById('editLevel').value = user.reseller_level_id || '';
        document.getElementById('editRole').value = user.role_id || '';
        document.getElementById('editStatus').value = user.status || 'active';
        document.getElementById('editParentId').value = user.parent_id || '';
        document.getElementById('editPassword').value = '';
        document.getElementById('editPin').value = '';
        document.getElementById('editNid').value = (user.nid_number && user.nid_number !== '-') ? user.nid_number : '';
        document.getElementById('editAddress').value = (user.address && user.address !== '-') ? user.address : '';

        document.getElementById('editBalance').value = Number(user.balance || 0).toFixed(2);
        document.getElementById('editDriveBalance').value = Number(user.drive_balance || 0).toFixed(2);
        document.getElementById('editBankBalance').value = Number(user.bank_balance || 0).toFixed(2);

        bootstrap.Modal.getOrCreateInstance(document.getElementById('editModal')).show();
    }

    document.getElementById('editForm')?.addEventListener('submit', function (event) {
        const confirmed = confirm(
            'আপনি কি Reseller-এর তথ্য ও Wallet Balance পরিবর্তন করতে চান?'
        );

        if (!confirmed) {
            event.preventDefault();
        }
    });
</script>

</body>
</html>
