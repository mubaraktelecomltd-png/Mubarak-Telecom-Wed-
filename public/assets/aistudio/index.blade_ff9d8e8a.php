<!DOCTYPE html>
<html lang="bn">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, maximum-scale=1, user-scalable=no, interactive-widget=overlays-content">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>Drive Pack | Telecom Server Pro</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Hind+Siliguri:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <style>
        :root {
            --ink: #0f172a;
            --ink-soft: #475569;
            --muted: #64748b;
            --surface: #ffffff;
            --surface-alt: #f8fafc;
            --canvas: #eef2f7;
            --line: #e2e8f0;
            --brand-dark: #064e3b;
            --brand: #059669;
            --brand-soft: #ecfdf5;
            --accent: #1d4ed8;
            --accent-soft: #eff6ff;
            --discount-bg: #818cf8;
            --badge-bg: #818cf8;
            --header-h: 56px;
            --nav-h: 62px;
            --shadow-sm: 0 3px 12px rgba(15, 23, 42, 0.05);
            --shadow-md: 0 10px 26px rgba(15, 23, 42, 0.09);
        }

        * {
            box-sizing: border-box;
        }

        html, body {
            font-family: 'Hind Siliguri', sans-serif;
            background: var(--canvas);
            color: var(--ink);
            margin: 0;
            padding: 0;
            min-height: 100dvh;
            overflow-x: hidden;
        }

        /* Fixed Top Header (Never shifts or scrolls away when typing) */
        .app-fixed-header {
            position: fixed;
            top: 0;
            left: 0;
            right: 0;
            height: var(--header-h);
            background: linear-gradient(135deg, var(--brand-dark) 0%, var(--brand) 100%);
            color: #ffffff;
            z-index: 1030;
            box-shadow: 0 4px 16px rgba(6, 78, 59, 0.22);
            transform: translateZ(0);
            backface-visibility: hidden;
        }

        .app-header-inner {
            max-width: 560px;
            height: 100%;
            margin: 0 auto;
            padding: 0 14px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 10px;
        }

        .app-header-left {
            display: flex;
            align-items: center;
            gap: 10px;
            min-width: 0;
        }

        .app-header-btn {
            width: 36px;
            height: 36px;
            border-radius: 11px;
            background: rgba(255, 255, 255, 0.14);
            border: 1px solid rgba(255, 255, 255, 0.18);
            color: #ffffff;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            text-decoration: none;
            font-size: 15px;
            flex-shrink: 0;
            cursor: pointer;
        }

        .app-header-btn:hover {
            background: rgba(255, 255, 255, 0.24);
            color: #ffffff;
        }

        .app-header-title {
            font-size: 17px;
            font-weight: 800;
            line-height: 1.15;
            margin: 0;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
        }

        .app-header-sub {
            font-size: 11px;
            color: #d1fae5;
            font-weight: 600;
            line-height: 1.1;
        }

        .app-header-bal {
            background: rgba(255, 255, 255, 0.16);
            border: 1px solid rgba(255, 255, 255, 0.24);
            border-radius: 999px;
            padding: 5px 12px;
            font-size: 12.5px;
            font-weight: 800;
            color: #ffffff;
            white-space: nowrap;
            flex-shrink: 0;
        }

        /* Main Scrollable Content Area between Fixed Header & Fixed Bottom Nav */
        .drv-main {
            max-width: 560px;
            margin: 0 auto;
            padding-top: calc(var(--header-h) + 10px);
            padding-bottom: calc(var(--nav-h) + 22px);
            padding-left: 12px;
            padding-right: 12px;
        }

        /* Offer Search & Category Filter Bar inside Content (Moves naturally with scroll/keyboard) */
        .drv-filter-card {
            background: #ffffff;
            border: 1px solid var(--line);
            border-radius: 16px;
            padding: 10px 12px;
            margin-bottom: 12px;
            box-shadow: var(--shadow-sm);
        }

        .drv-search-row {
            display: flex;
            align-items: center;
            gap: 8px;
        }

        .drv-op-circle {
            width: 38px;
            height: 38px;
            border-radius: 50%;
            background: var(--accent-soft);
            color: var(--accent);
            border: 1px solid #bfdbfe;
            display: flex;
            align-items: center;
            justify-content: center;
            font-weight: 800;
            font-size: 12.5px;
            overflow: hidden;
            flex-shrink: 0;
        }

        .drv-op-circle img {
            width: 100%;
            height: 100%;
            object-fit: cover;
        }

        .drv-search-box {
            flex: 1;
            background: var(--surface-alt);
            border: 1.5px solid var(--line);
            border-radius: 999px;
            padding: 5px 12px;
            display: flex;
            align-items: center;
            gap: 8px;
            transition: border-color 0.15s ease, background 0.15s ease;
        }

        .drv-search-box:focus-within {
            border-color: var(--brand);
            background: #ffffff;
        }

        .drv-search-box input {
            border: none;
            outline: none;
            width: 100%;
            font-size: 14px;
            font-weight: 600;
            color: var(--ink);
            background: transparent;
        }

        .drv-mini-action {
            width: 36px;
            height: 36px;
            border-radius: 11px;
            border: 1px solid var(--line);
            background: var(--surface-alt);
            color: var(--ink-soft);
            display: inline-flex;
            align-items: center;
            justify-content: center;
            font-size: 14px;
            cursor: pointer;
            flex-shrink: 0;
        }

        .drv-mini-action:hover {
            border-color: var(--brand);
            color: var(--brand-dark);
            background: var(--brand-soft);
        }

        .drv-cat-strip {
            display: flex;
            align-items: center;
            gap: 6px;
            margin-top: 10px;
            overflow-x: auto;
            scrollbar-width: none;
        }

        .drv-cat-strip::-webkit-scrollbar {
            display: none;
        }

        .drv-cat-btn {
            background: var(--surface-alt);
            border: 1px solid var(--line);
            color: var(--ink-soft);
            font-size: 13px;
            font-weight: 700;
            padding: 5px 12px;
            border-radius: 999px;
            white-space: nowrap;
            cursor: pointer;
            transition: all 0.15s ease;
        }

        .drv-cat-btn.active {
            background: var(--brand);
            border-color: var(--brand);
            color: #ffffff;
            font-weight: 800;
        }

        /* Operator Selection Card */
        .drv-op-card {
            background: #ffffff;
            border: 1px solid var(--line);
            border-radius: 18px;
            padding: 14px;
            box-shadow: var(--shadow-sm);
        }

        .drv-op-grid {
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            gap: 10px;
            margin-top: 10px;
        }

        .drv-op-tile {
            text-decoration: none;
            background: var(--surface-alt);
            border: 1.5px solid var(--line);
            border-radius: 16px;
            padding: 12px 8px;
            color: var(--ink);
            display: flex;
            flex-direction: column;
            align-items: center;
            gap: 6px;
            transition: transform 0.15s ease, border-color 0.15s ease, box-shadow 0.15s ease;
        }

        .drv-op-tile:hover {
            transform: translateY(-2px);
            border-color: var(--brand);
            background: #ffffff;
            color: var(--ink);
            box-shadow: var(--shadow-sm);
        }

        .drv-op-avatar {
            width: 48px;
            height: 48px;
            border-radius: 14px;
            background: var(--accent-soft);
            color: var(--accent);
            font-weight: 800;
            font-size: 14px;
            display: flex;
            align-items: center;
            justify-content: center;
            overflow: hidden;
        }

        .drv-op-avatar img {
            width: 100%;
            height: 100%;
            object-fit: cover;
        }

        .drv-op-name {
            font-size: 12.5px;
            font-weight: 800;
            text-align: center;
            line-height: 1.2;
        }

        .drv-op-badge {
            font-size: 10.5px;
            font-weight: 700;
            color: var(--brand-dark);
            background: var(--brand-soft);
            padding: 2px 8px;
            border-radius: 999px;
        }

        /* Reference-Matched Offer Card */
        .drv-switch-strip {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 8px;
            margin-bottom: 10px;
            padding: 0 2px;
        }

        .drv-switch-strip span {
            font-size: 12.5px;
            font-weight: 700;
            color: var(--ink-soft);
        }

        .drv-switch-btn {
            background: #ffffff;
            color: var(--brand-dark);
            border: 1px solid #cbd5e1;
            border-radius: 999px;
            padding: 4px 12px;
            font-size: 12px;
            font-weight: 800;
            text-decoration: none;
        }

        .offer-item-card {
            background: #ffffff;
            border: 1px solid var(--line);
            border-radius: 14px;
            padding: 13px 14px;
            margin-bottom: 11px;
            box-shadow: var(--shadow-sm);
            position: relative;
            overflow: hidden;
            cursor: pointer;
            transition: transform 0.14s ease, box-shadow 0.14s ease, border-color 0.14s ease;
        }

        .offer-item-card:hover {
            transform: translateY(-1px);
            border-color: #93c5fd;
            box-shadow: var(--shadow-md);
        }

        .offer-discount-ribbon {
            position: absolute;
            top: 0;
            right: 0;
            background: var(--discount-bg);
            color: #ffffff;
            font-size: 12px;
            font-weight: 700;
            padding: 3px 12px;
            border-bottom-left-radius: 12px;
        }

        .offer-main-row {
            display: flex;
            align-items: flex-start;
            gap: 11px;
            padding-top: 4px;
        }

        .offer-op-icon {
            width: 34px;
            height: 34px;
            border-radius: 10px;
            background: var(--accent-soft);
            color: var(--accent);
            font-weight: 800;
            font-size: 12px;
            display: flex;
            align-items: center;
            justify-content: center;
            overflow: hidden;
            flex-shrink: 0;
            margin-top: 2px;
        }

        .offer-op-icon img {
            width: 100%;
            height: 100%;
            object-fit: cover;
        }

        .offer-content-col {
            flex: 1;
            min-width: 0;
            padding-right: 4px;
        }

        .offer-title-text {
            font-size: 15.5px;
            font-weight: 800;
            color: var(--ink);
            line-height: 1.35;
            margin: 0 0 6px;
        }

        .offer-regular-price {
            font-size: 13px;
            font-weight: 700;
            color: #f97316;
            margin-bottom: 6px;
        }

        .offer-cat-chip {
            display: inline-block;
            background: var(--badge-bg);
            color: #ffffff;
            font-size: 12px;
            font-weight: 700;
            padding: 2px 11px;
            border-radius: 8px;
            margin-bottom: 8px;
        }

        .offer-meta-row {
            display: flex;
            align-items: center;
            gap: 14px;
            font-size: 13px;
            font-weight: 700;
            color: var(--ink-soft);
        }

        .offer-meta-row i.fa-clock {
            color: #16a34a;
        }

        .offer-meta-row i.fa-coins {
            color: #15803d;
        }

        .offer-right-col {
            display: flex;
            flex-direction: column;
            align-items: flex-end;
            justify-content: space-between;
            align-self: stretch;
            padding-top: 18px;
            flex-shrink: 0;
        }

        .offer-buy-pill {
            border: 1.5px solid #cbd5e1;
            background: #ffffff;
            color: var(--ink);
            border-radius: 10px;
            padding: 6px 12px;
            font-size: 14px;
            font-weight: 800;
            white-space: nowrap;
        }

        .offer-chevron {
            color: var(--ink-soft);
            font-size: 13px;
            margin-top: 10px;
        }

        /* Step 2 Topup / Order Request Card */
        .topup-card {
            background: #ffffff;
            border-radius: 16px;
            padding: 18px 16px;
            box-shadow: var(--shadow-md);
            border: 1px solid #e5e7eb;
        }

        .topup-label {
            text-align: center;
            font-size: 15px;
            font-weight: 700;
            color: var(--ink);
            margin-bottom: 12px;
        }

        .topup-phone-row {
            display: flex;
            align-items: center;
            gap: 10px;
            margin-bottom: 14px;
        }

        .topup-op-box {
            width: 46px;
            height: 46px;
            border-radius: 12px;
            border: 1px solid #cbd5e1;
            background: #ffffff;
            display: flex;
            align-items: center;
            justify-content: center;
            font-weight: 800;
            color: var(--accent);
            overflow: hidden;
            flex-shrink: 0;
        }

        .topup-op-box img {
            width: 100%;
            height: 100%;
            object-fit: cover;
        }

        .topup-phone-input {
            flex: 1;
            height: 46px;
            border-radius: 12px;
            border: 1.5px solid #94a3b8;
            padding: 0 14px;
            font-size: 17px;
            font-weight: 700;
            color: var(--ink);
            outline: none;
        }

        .topup-phone-input:focus {
            border-color: var(--brand);
            box-shadow: 0 0 0 3px rgba(5, 150, 105, 0.14);
        }

        .topup-contact-btn {
            background: transparent;
            border: none;
            color: #15803d;
            font-size: 24px;
            padding: 4px 6px;
            cursor: pointer;
        }

        .topup-offer-preview {
            border: 1.5px solid #cbd5e1;
            border-radius: 12px;
            padding: 12px 14px;
            background: #ffffff;
            margin-bottom: 14px;
        }

        .topup-offer-title {
            font-size: 15px;
            font-weight: 800;
            color: #dc2626;
            line-height: 1.4;
        }

        .topup-offer-sub {
            margin-top: 6px;
            font-size: 12.5px;
            font-weight: 700;
            color: var(--ink-soft);
            display: flex;
            flex-wrap: wrap;
            gap: 10px;
        }

        .topup-pin-wrap {
            margin-bottom: 14px;
        }

        .topup-pin-input {
            width: 100%;
            height: 44px;
            border-radius: 12px;
            border: 1.5px solid #cbd5e1;
            padding: 0 14px;
            font-size: 15px;
            font-weight: 700;
            color: var(--ink);
            outline: none;
        }

        .topup-pin-input:focus {
            border-color: var(--brand);
            box-shadow: 0 0 0 3px rgba(5, 150, 105, 0.14);
        }

        .topup-next-row {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 10px;
        }

        .btn-topup-back {
            background: var(--surface-alt);
            color: var(--ink-soft);
            border: 1px solid #cbd5e1;
            border-radius: 10px;
            padding: 8px 16px;
            font-size: 14px;
            font-weight: 700;
            cursor: pointer;
        }

        .btn-topup-next {
            background: var(--brand);
            color: #ffffff;
            border: none;
            border-radius: 10px;
            padding: 9px 24px;
            font-size: 15px;
            font-weight: 800;
            cursor: pointer;
            box-shadow: 0 4px 12px rgba(5, 150, 105, 0.24);
        }

        /* Fixed Bottom Navigation Bar (Locked at bottom, never jumps up when typing) */
        .app-fixed-nav {
            position: fixed;
            left: 0;
            right: 0;
            bottom: 0;
            height: calc(var(--nav-h) + env(safe-area-inset-bottom, 0px));
            padding-bottom: env(safe-area-inset-bottom, 0px);
            background: #ffffff;
            border-top: 1px solid var(--line);
            z-index: 1030;
            box-shadow: 0 -6px 20px rgba(15, 23, 42, 0.07);
            transform: none;
            backface-visibility: visible;
            transition: opacity .15s ease, visibility .15s ease;
            will-change: auto;
        }

        /* Hide navigation while the software keyboard is open instead of letting
           Android resize it above the keyboard and make it appear to jump. */
        body.keyboard-open .app-fixed-nav {
            opacity: 0;
            visibility: hidden;
            pointer-events: none;
        }

        .app-nav-item {
            min-width: 0;
            min-height: 48px;
            position: relative;
            z-index: 1;
            -webkit-tap-highlight-color: transparent;
            touch-action: manipulation;
        }

        .app-nav-item:focus-visible,
        .app-header-btn:focus-visible,
        .drv-mini-action:focus-visible,
        .drv-cat-btn:focus-visible,
        .drv-op-tile:focus-visible {
            outline: 3px solid rgba(5, 150, 105, .28);
            outline-offset: 2px;
        }

        .app-nav-inner {
            max-width: 560px;
            height: 100%;
            margin: 0 auto;
            padding: 0 6px;
            display: grid;
            grid-template-columns: repeat(4, 1fr);
            align-items: center;
        }

        .app-nav-item {
            text-decoration: none;
            color: var(--ink-soft);
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            gap: 3px;
            padding: 6px 4px;
            border-radius: 12px;
            font-size: 11.5px;
            font-weight: 700;
            transition: color 0.15s ease, background 0.15s ease;
        }

        .app-nav-item i {
            font-size: 17px;
        }

        .app-nav-item.active {
            color: var(--brand-dark);
            background: var(--brand-soft);
            font-weight: 800;
        }

        .empty-state-box {
            background: #ffffff;
            border: 1px dashed #cbd5e1;
            border-radius: 16px;
            padding: 28px 16px;
            text-align: center;
            color: var(--muted);
            font-weight: 700;
        }
    </style>
</head>
<body>
@php
    $driveIndexUrl = \Illuminate\Support\Facades\Route::has('drive-pack')
        ? route('drive-pack')
        : (\Illuminate\Support\Facades\Route::has('user.drive-pack') ? route('user.drive-pack') : url('/drive-pack'));

    $driveStoreUrl = \Illuminate\Support\Facades\Route::has('drive-pack.store')
        ? route('drive-pack.store')
        : (\Illuminate\Support\Facades\Route::has('user.drive-pack.store') ? route('user.drive-pack.store') : url('/drive-pack'));

    $dashboardUrl = \Illuminate\Support\Facades\Route::has('dashboard')
        ? route('dashboard')
        : (\Illuminate\Support\Facades\Route::has('user.dashboard') ? route('user.dashboard') : url('/dashboard'));

    $historyUrl = \Illuminate\Support\Facades\Route::has('history')
        ? route('history')
        : (\Illuminate\Support\Facades\Route::has('user.history') ? route('user.history') : url('/user/history'));

    $addMoneyUrl = \Illuminate\Support\Facades\Route::has('add-money')
        ? route('add-money')
        : (\Illuminate\Support\Facades\Route::has('user.add-money') ? route('user.add-money') : url('/user/add-money'));

    $resolveLogoUrl = function ($rawLogo) {
        $logo = trim((string) ($rawLogo ?? ''));
        if ($logo === '') {
            return null;
        }
        if (\Illuminate\Support\Str::startsWith($logo, ['http://', 'https://', '//'])) {
            return $logo;
        }
        $clean = ltrim($logo, '/');
        if (\Illuminate\Support\Facades\Storage::disk('public')->exists($clean)) {
            return asset('storage/' . $clean);
        }
        return asset($clean);
    };

    // Load operators directly from `operators` table
    $rawOperators = collect();
    if (\Illuminate\Support\Facades\Schema::hasTable('operators')) {
        $dbOps = \Illuminate\Support\Facades\DB::table('operators');
        if (\Illuminate\Support\Facades\Schema::hasColumn('operators', 'status')) {
            $dbOps->whereIn('status', [1, '1', 'active', 'ACTIVE', 'enabled', 'ENABLED']);
        }
        if (\Illuminate\Support\Facades\Schema::hasColumn('operators', 'sort_order')) {
            $dbOps->orderBy('sort_order');
        } elseif (\Illuminate\Support\Facades\Schema::hasColumn('operators', 'id')) {
            $dbOps->orderBy('id');
        }
        $rawOperators = $dbOps->get()->map(function ($row) use ($resolveLogoUrl) {
            $code = strtoupper(trim((string) ($row->code ?? $row->short_name ?? $row->slug ?? $row->name ?? $row->id)));
            $name = trim((string) ($row->name ?? $row->title ?? $row->operator_name ?? $code));
            $logo = $resolveLogoUrl($row->logo ?? $row->icon ?? $row->image ?? null);
            return [
                'id'   => $row->id ?? null,
                'code' => $code,
                'name' => $name !== '' ? $name : $code,
                'logo' => $logo,
            ];
        })->filter(fn ($item) => $item['code'] !== '')->values();
    }

    if ($rawOperators->isEmpty() && !empty($operators)) {
        $rawOperators = collect($operators)->map(function ($op) use ($resolveLogoUrl) {
            $arr = is_array($op) ? $op : (array) $op;
            $code = strtoupper(trim((string) ($arr['code'] ?? $arr['name'] ?? '')));
            $name = trim((string) ($arr['name'] ?? $code));
            $logo = $resolveLogoUrl($arr['logo'] ?? $arr['icon'] ?? $arr['image'] ?? null);
            return [
                'id'   => $arr['id'] ?? null,
                'code' => $code,
                'name' => $name !== '' ? $name : $code,
                'logo' => $logo,
            ];
        })->filter(fn ($item) => $item['code'] !== '')->values();
    }

    // Load drive packages from `drive_packages` table
    $rawOffersCollection = collect();
    $offerTable = null;
    foreach (['drive_packages', 'drive_offers', 'drives'] as $candidateTable) {
        if (\Illuminate\Support\Facades\Schema::hasTable($candidateTable)) {
            $offerTable = $candidateTable;
            break;
        }
    }

    if ($offerTable !== null) {
        $qBuilder = \Illuminate\Support\Facades\DB::table($offerTable);
        if (\Illuminate\Support\Facades\Schema::hasColumn($offerTable, 'deleted_at')) {
            $qBuilder->whereNull('deleted_at');
        }
        $rawOffersCollection = $qBuilder->get()->map(function ($row) {
            return (array) $row;
        });
    }

    if ($rawOffersCollection->isEmpty() && !empty($offers)) {
        $rawOffersCollection = collect($offers)->map(function ($off) {
            return is_array($off) ? $off : (array) $off;
        });
    }

    $opIdToCode = $rawOperators->pluck('code', 'id')->filter();

    $mappedAllOffers = $rawOffersCollection->map(function ($arr) use ($opIdToCode) {
        $opId = $arr['operator_id'] ?? null;
        $opCode = strtoupper(trim((string) ($arr['operator_code'] ?? $arr['operator'] ?? '')));
        if ($opCode === '' && $opId !== null && isset($opIdToCode[$opId])) {
            $opCode = strtoupper((string) $opIdToCode[$opId]);
        }

        $title = trim((string) ($arr['title'] ?? $arr['name'] ?? $arr['pack_name'] ?? 'Drive Pack'));
        $desc = trim((string) ($arr['description'] ?? $arr['details'] ?? $arr['note'] ?? ''));
        $validity = trim((string) ($arr['validity'] ?? $arr['duration'] ?? $arr['days'] ?? '30 days'));

        $regularPrice = (float) ($arr['regular_price'] ?? $arr['price'] ?? 0);
        $commission = (float) ($arr['commission'] ?? $arr['cashback'] ?? $arr['discount'] ?? 0);
        $buyPrice = isset($arr['offer_price']) && (float) $arr['offer_price'] > 0
            ? (float) $arr['offer_price']
            : max(0, $regularPrice - $commission);

        if ($regularPrice <= 0 && $buyPrice > 0) {
            $regularPrice = $buyPrice + $commission;
        }

        $rawCat = strtoupper(trim((string) ($arr['category'] ?? $arr['type'] ?? $arr['pack_type'] ?? $arr['offer_type'] ?? '')));
        $haystack = strtoupper($title . ' ' . $desc . ' ' . $validity . ' ' . $rawCat);

        $catKey = 'bundles';
        $catLabel = 'Bundles';
        if (
            str_contains($haystack, 'MINUTE') ||
            str_contains($haystack, 'MIN') ||
            str_contains($haystack, 'মিনিট')
        ) {
            $catKey = 'minutes';
            $catLabel = 'Minutes';
        } elseif (
            str_contains($haystack, 'INTERNET') ||
            str_contains($haystack, 'GB') ||
            str_contains($haystack, 'MB') ||
            str_contains($haystack, 'ইন্টারনেট') ||
            str_contains($haystack, 'জিবি')
        ) {
            $catKey = 'internet';
            $catLabel = 'Internet';
        }

        return [
            'id'            => (int) ($arr['id'] ?? 0),
            'operator_id'   => $opId,
            'operator_code' => $opCode,
            'title'         => $title,
            'description'   => $desc,
            'validity'      => $validity,
            'regular_price' => $regularPrice,
            'buy_price'     => $buyPrice,
            'commission'    => $commission,
            'cat_key'       => $catKey,
            'cat_label'     => $catLabel,
        ];
    });

    // Operator selection intentionally does not calculate or expose offer counts.
    $operatorsList = $rawOperators->map(function ($op) {
        return [
            'id'   => $op['id'],
            'code' => $op['code'],
            'name' => $op['name'],
            'logo' => $op['logo'],
        ];
    })->values();

    $requestedOpRaw = trim((string) ($selectedOperator ?? request()->query('operator', '')));
    $selectedOpMeta = $operatorsList->first(function ($op) use ($requestedOpRaw) {
        if ($requestedOpRaw === '') return false;
        return strtoupper($op['code']) === strtoupper($requestedOpRaw)
            || ($op['id'] !== null && (string) $op['id'] === $requestedOpRaw);
    });

    $hasSelectedOp = $selectedOpMeta !== null;
    $activeOpCode = $hasSelectedOp ? $selectedOpMeta['code'] : '';
    $activeOpLabel = $hasSelectedOp ? $selectedOpMeta['name'] : '';
    $activeOpLogo = $hasSelectedOp ? $selectedOpMeta['logo'] : null;

    $filteredOffers = $hasSelectedOp
        ? $mappedAllOffers->filter(function ($o) use ($selectedOpMeta) {
            $matchCode = $o['operator_code'] !== '' && strtoupper($o['operator_code']) === strtoupper($selectedOpMeta['code']);
            $matchId = $selectedOpMeta['id'] !== null && $o['operator_id'] !== null && (string) $o['operator_id'] === (string) $selectedOpMeta['id'];
            return $matchCode || $matchId;
        })->values()
        : collect();
@endphp

{{-- Fixed Top Header (Remains steady while typing or scrolling) --}}
<header class="app-fixed-header">
    <div class="app-header-inner">
        <div class="app-header-left">
            @if($hasSelectedOp)
                <a href="{{ $driveIndexUrl }}" class="app-header-btn" title="অপারেটর তালিকা">
                    <i class="fa-solid fa-arrow-left"></i>
                </a>
            @else
                <a href="{{ $dashboardUrl }}" class="app-header-btn" title="হোম / ড্যাশবোর্ড">
                    <i class="fa-solid fa-house"></i>
                </a>
            @endif
            <div class="min-w-0">
                <h1 class="app-header-title">ড্রাইভ অফার</h1>
                <div class="app-header-sub">
                    {{ $hasSelectedOp ? ($activeOpLabel . ' (' . $activeOpCode . ')') : 'অপারেটর নির্বাচন করুন' }}
                </div>
            </div>
        </div>
        <div class="app-header-bal">
            ৳{{ number_format((float) ($driveBalance ?? 0), 2) }}
        </div>
    </div>
</header>

<main class="drv-main">
    {{-- Flash Alerts --}}
    @if(session('success'))
        <div class="alert alert-success border-0 shadow-sm rounded-3 fw-bold py-2 px-3 mb-2">
            <i class="fa-solid fa-circle-check me-1"></i> {{ session('success') }}
        </div>
    @endif
    @if(session('error'))
        <div class="alert alert-danger border-0 shadow-sm rounded-3 fw-bold py-2 px-3 mb-2">
            <i class="fa-solid fa-circle-exclamation me-1"></i> {{ session('error') }}
        </div>
    @endif
    @if($errors->any())
        <div class="alert alert-danger border-0 shadow-sm rounded-3 fw-bold py-2 px-3 mb-2">
            <i class="fa-solid fa-triangle-exclamation me-1"></i> {{ $errors->first() }}
        </div>
    @endif

    @if(!$hasSelectedOp)
        {{-- STEP 0: Operator Grid from `operators` Table --}}
        <div class="drv-op-card">
            <div class="d-flex align-items-center justify-content-between">
                <span class="fw-bold" style="font-size: 14.5px;">
                    <i class="fa-solid fa-sim-card text-success me-1"></i> অপারেটর নির্বাচন করুন
                </span>
                <span class="text-muted fw-semibold" style="font-size: 12px;">আপনার অপারেটর নির্বাচন করুন</span>
            </div>

            <div class="drv-op-grid">
                @foreach($operatorsList as $op)
                    @php
                        $opUrl = $driveIndexUrl . (str_contains($driveIndexUrl, '?') ? '&' : '?') . 'operator=' . urlencode($op['code']);
                    @endphp
                    <a href="{{ $opUrl }}" class="drv-op-tile">
                        <div class="drv-op-avatar">
                            @if(!empty($op['logo']))
                                <img src="{{ $op['logo'] }}" alt="{{ $op['code'] }}">
                            @else
                                <span>{{ $op['code'] }}</span>
                            @endif
                        </div>
                        <div class="drv-op-name">{{ $op['name'] }}</div>
                        <span class="drv-op-badge">অফার দেখুন <i class="fa-solid fa-arrow-right ms-1"></i></span>
                    </a>
                @endforeach
            </div>
        </div>
    @else
        {{-- STEP 1: Offer List View --}}
        <div id="offerListView">
            <div class="drv-filter-card">
                <div class="drv-search-row">
                    <div class="drv-op-circle">
                        @if(!empty($activeOpLogo))
                            <img src="{{ $activeOpLogo }}" alt="{{ $activeOpCode }}">
                        @else
                            <span>{{ $activeOpCode }}</span>
                        @endif
                    </div>
                    <div class="drv-search-box">
                        <input type="search" id="drvSearchInput" placeholder="অফার বা মেয়াদ খুঁজুন...">
                        <i class="fa-solid fa-magnifying-glass text-secondary"></i>
                    </div>
                    <button type="button" class="drv-mini-action" id="drvSortBtn" title="দাম অনুযায়ী সাজান">
                        <i class="fa-solid fa-arrow-down-wide-short"></i>
                    </button>
                </div>

                <div class="drv-cat-strip" role="tablist">
                    <button type="button" class="drv-cat-btn active" data-cat="all">All</button>
                    <button type="button" class="drv-cat-btn" data-cat="minutes">Minutes</button>
                    <button type="button" class="drv-cat-btn" data-cat="internet">Internet</button>
                    <button type="button" class="drv-cat-btn" data-cat="bundles">Bundles</button>
                </div>
            </div>

            <div class="drv-switch-strip">
                <span>{{ $activeOpLabel }} ({{ $activeOpCode }}) ড্রাইভ প্যাকসমূহ</span>
                <a href="{{ $driveIndexUrl }}" class="drv-switch-btn">অপারেটর বদলান</a>
            </div>

            <div id="drvCardsContainer">
                @forelse($filteredOffers as $off)
                    @php
                        $searchText = strtolower($off['title'] . ' ' . $off['validity'] . ' ' . $off['description'] . ' ' . $off['cat_label']);
                    @endphp
                    <div class="offer-item-card drv-offer-card"
                         data-cat="{{ $off['cat_key'] }}"
                         data-price="{{ $off['buy_price'] }}"
                         data-search="{{ e($searchText) }}"
                         data-id="{{ $off['id'] }}"
                         data-title="{{ e($off['title']) }}"
                         data-validity="{{ e($off['validity']) }}"
                         data-regular="{{ number_format($off['regular_price'], 0) }}"
                         data-buy="{{ number_format($off['buy_price'], 0) }}"
                         data-comm="{{ number_format($off['commission'], 0) }}"
                         data-cat-label="{{ e($off['cat_label']) }}">
                        @if($off['commission'] > 0)
                            <div class="offer-discount-ribbon">discount: ৳{{ number_format($off['commission'], 0) }}</div>
                        @endif

                        <div class="offer-main-row">
                            <div class="offer-op-icon">
                                @if(!empty($activeOpLogo))
                                    <img src="{{ $activeOpLogo }}" alt="{{ $activeOpCode }}">
                                @else
                                    <span>{{ $activeOpCode }}</span>
                                @endif
                            </div>

                            <div class="offer-content-col">
                                <h3 class="offer-title-text">{{ $off['title'] }}</h3>
                                @if($off['regular_price'] > 0)
                                    <div class="offer-regular-price">price: {{ number_format($off['regular_price'], 0) }}</div>
                                @endif
                                <span class="offer-cat-chip">{{ $off['cat_label'] }}</span>

                                <div class="offer-meta-row">
                                    <span><i class="fa-regular fa-clock me-1"></i> {{ $off['validity'] !== '' ? $off['validity'] : '30 days' }}</span>
                                    @if($off['commission'] > 0)
                                        <span><i class="fa-solid fa-coins me-1"></i> ৳{{ number_format($off['commission'], 0) }}</span>
                                    @endif
                                </div>
                            </div>

                            <div class="offer-right-col">
                                <span class="offer-buy-pill">buy ৳{{ number_format($off['buy_price'], 0) }}</span>
                                <i class="fa-solid fa-chevron-down offer-chevron"></i>
                            </div>
                        </div>
                    </div>
                @empty
                    <div class="empty-state-box">
                        <i class="fa-solid fa-box-open fs-3 mb-2 d-block text-success"></i>
                        এই অপারেটরে কোনো ড্রাইভ অফার পাওয়া যায়নি।
                    </div>
                @endforelse
            </div>

            <div id="drvNoMatchBox" class="empty-state-box d-none">
                <i class="fa-solid fa-magnifying-glass fs-3 mb-2 d-block text-secondary"></i>
                এই ক্যাটাগরি বা সার্চে কোনো অফার পাওয়া যায়নি।
            </div>
        </div>

        {{-- STEP 2: Single-Click Selected Offer Order / Topup Screen --}}
        <div id="offerTopupView" class="d-none">
            <form method="POST" action="{{ $driveStoreUrl }}" id="driveOrderForm">
                @csrf
                <input type="hidden" name="offer_id" id="selectedOfferId" value="">
                <input type="hidden" name="operator" value="{{ $activeOpCode }}">
                <input type="hidden" name="notify_admin" value="1">

                <div class="topup-card">
                    <div class="topup-label">Mobile number</div>

                    <div class="topup-phone-row">
                        <div class="topup-op-box">
                            @if(!empty($activeOpLogo))
                                <img src="{{ $activeOpLogo }}" alt="{{ $activeOpCode }}">
                            @else
                                <span>{{ $activeOpCode }}</span>
                            @endif
                        </div>

                        <input type="tel"
                               name="number"
                               id="topupNumberInput"
                               class="topup-phone-input"
                               placeholder="01XXXXXXXXX"
                               maxlength="11"
                               pattern="01[3-9][0-9]{8}"
                               required>

                        <button type="button" class="topup-contact-btn" id="btnPickContact" title="কন্টাক্ট থেকে নম্বর নিন">
                            <i class="fa-solid fa-address-book"></i>
                        </button>
                    </div>

                    <div class="topup-offer-preview">
                        <div class="topup-offer-title" id="previewOfferTitle"></div>
                        <div class="topup-offer-sub">
                            <span id="previewOfferValidity"></span>
                            <span id="previewOfferPrice"></span>
                        </div>
                    </div>

                    <div class="topup-pin-wrap d-none" id="pinFieldContainer">
                        <input type="password"
                               name="pin"
                               id="topupPinInput"
                               class="topup-pin-input"
                               placeholder="আপনার PIN দিন"
                               required>
                    </div>

                    <div class="topup-next-row">
                        <button type="button" class="btn-topup-back" id="btnBackToOffers">
                            <i class="fa-solid fa-arrow-left me-1"></i>অফার বদলান
                        </button>
                        <button type="button" class="btn-topup-next" id="btnTopupNext">Next</button>
                    </div>
                </div>
            </form>
        </div>
    @endif
</main>

{{-- Fixed Bottom Navigation Bar (Locked at bottom, never lifts up on keyboard open) --}}
<nav class="app-fixed-nav" aria-label="Bottom Navigation">
    <div class="app-nav-inner">
        <a href="{{ $dashboardUrl }}" class="app-nav-item">
            <i class="fa-solid fa-house"></i>
            <span>হোম</span>
        </a>
        <a href="{{ $driveIndexUrl }}" class="app-nav-item active">
            <i class="fa-solid fa-sim-card"></i>
            <span>ড্রাইভ</span>
        </a>
        <a href="{{ $addMoneyUrl }}" class="app-nav-item">
            <i class="fa-solid fa-wallet"></i>
            <span>অ্যাড মানি</span>
        </a>
        <a href="{{ $historyUrl }}" class="app-nav-item">
            <i class="fa-solid fa-clock-rotate-left"></i>
            <span>হিস্ট্রি</span>
        </a>
    </div>
</nav>

@if(\Illuminate\Support\Facades\View::exists('partials.fcm-web-push'))
    @include('partials.fcm-web-push')
@endif

<script>
document.addEventListener('DOMContentLoaded', function () {
    // Keep the fixed bottom bar from appearing to jump above Android's keyboard.
    // It is temporarily hidden while an input is focused and restored on blur.
    const isEditable = function (element) {
        if (!element) return false;
        return element.matches('input, textarea, select, [contenteditable="true"]');
    };
    const updateKeyboardState = function () {
        const active = document.activeElement;
        const vv = window.visualViewport;
        const keyboardVisible = isEditable(active) && (
            !vv || (window.innerHeight - vv.height) > 120
        );
        document.body.classList.toggle('keyboard-open', keyboardVisible);
    };
    document.addEventListener('focusin', function (event) {
        if (isEditable(event.target)) {
            document.body.classList.add('keyboard-open');
        }
    });
    document.addEventListener('focusout', function () {
        window.setTimeout(updateKeyboardState, 120);
    });
    if (window.visualViewport) {
        window.visualViewport.addEventListener('resize', updateKeyboardState, { passive: true });
        window.visualViewport.addEventListener('scroll', updateKeyboardState, { passive: true });
    }
    window.addEventListener('resize', updateKeyboardState, { passive: true });

    const catButtons = document.querySelectorAll('.drv-cat-btn');
    const cardsContainer = document.getElementById('drvCardsContainer');
    const offerCards = Array.from(document.querySelectorAll('.drv-offer-card'));
    const searchInput = document.getElementById('drvSearchInput');
    const sortBtn = document.getElementById('drvSortBtn');
    const noMatchBox = document.getElementById('drvNoMatchBox');

    const offerListView = document.getElementById('offerListView');
    const offerTopupView = document.getElementById('offerTopupView');
    const btnBackToOffers = document.getElementById('btnBackToOffers');
    const btnTopupNext = document.getElementById('btnTopupNext');
    const pinFieldContainer = document.getElementById('pinFieldContainer');
    const topupNumberInput = document.getElementById('topupNumberInput');
    const topupPinInput = document.getElementById('topupPinInput');
    const selectedOfferIdInput = document.getElementById('selectedOfferId');
    const driveOrderForm = document.getElementById('driveOrderForm');
    const btnPickContact = document.getElementById('btnPickContact');

    document.querySelectorAll('.app-nav-item, .app-header-btn, .drv-switch-btn').forEach(function (link) {
        link.addEventListener('click', function () {
            if (document.activeElement && isEditable(document.activeElement)) {
                document.activeElement.blur();
            }
        });
    });

    let currentCat = 'all';
    let sortAsc = true;

    function filterOffers() {
        const q = (searchInput ? searchInput.value : '').trim().toLowerCase();
        let visible = 0;

        offerCards.forEach(function (card) {
            const cat = card.getAttribute('data-cat') || 'bundles';
            const blob = card.getAttribute('data-search') || '';
            const okCat = (currentCat === 'all') || (cat === currentCat);
            const okSearch = (q === '') || blob.includes(q);

            if (okCat && okSearch) {
                card.classList.remove('d-none');
                visible++;
            } else {
                card.classList.add('d-none');
            }
        });

        if (noMatchBox) {
            noMatchBox.classList.toggle('d-none', visible > 0);
        }
    }

    catButtons.forEach(function (btn) {
        btn.addEventListener('click', function () {
            catButtons.forEach(function (b) { b.classList.remove('active'); });
            btn.classList.add('active');
            currentCat = btn.getAttribute('data-cat') || 'all';
            filterOffers();
        });
    });

    if (searchInput) {
        searchInput.addEventListener('input', filterOffers);
    }

    if (sortBtn && cardsContainer) {
        sortBtn.addEventListener('click', function () {
            sortAsc = !sortAsc;
            const sorted = [...offerCards].sort(function (a, b) {
                const pa = parseFloat(a.getAttribute('data-price') || '0');
                const pb = parseFloat(b.getAttribute('data-price') || '0');
                return sortAsc ? (pa - pb) : (pb - pa);
            });
            sorted.forEach(function (el) { cardsContainer.appendChild(el); });
        });
    }

    offerCards.forEach(function (card) {
        card.addEventListener('click', function () {
            if (!offerListView || !offerTopupView) return;

            const id = card.getAttribute('data-id') || '';
            const title = card.getAttribute('data-title') || '';
            const validity = card.getAttribute('data-validity') || '30 days';
            const buy = card.getAttribute('data-buy') || '0';
            const comm = card.getAttribute('data-comm') || '0';

            selectedOfferIdInput.value = id;
            document.getElementById('previewOfferTitle').textContent = title;
            document.getElementById('previewOfferValidity').textContent = 'মেয়াদ: ' + validity;
            document.getElementById('previewOfferPrice').textContent = 'মূল্য: ৳' + buy + (parseFloat(comm) > 0 ? ' (কমিশন ৳' + comm + ')' : '');

            pinFieldContainer.classList.add('d-none');
            topupPinInput.value = '';
            btnTopupNext.textContent = 'Next';

            offerListView.classList.add('d-none');
            offerTopupView.classList.remove('d-none');
            window.scrollTo({ top: 0, behavior: 'smooth' });
            setTimeout(function () {
                if (topupNumberInput) topupNumberInput.focus();
            }, 120);
        });
    });

    if (btnBackToOffers) {
        btnBackToOffers.addEventListener('click', function () {
            offerTopupView.classList.add('d-none');
            offerListView.classList.remove('d-none');
        });
    }

    function handleNextOrSubmit() {
        if (!topupNumberInput || !driveOrderForm) return;
        const num = topupNumberInput.value.trim();
        if (!/^01[3-9][0-9]{8}$/.test(num)) {
            topupNumberInput.reportValidity();
            return;
        }

        if (pinFieldContainer.classList.contains('d-none')) {
            pinFieldContainer.classList.remove('d-none');
            btnTopupNext.textContent = 'Submit';
            topupPinInput.focus();
            return;
        }

        if (!topupPinInput.value.trim()) {
            topupPinInput.reportValidity();
            return;
        }

        driveOrderForm.submit();
    }

    if (btnTopupNext) {
        btnTopupNext.addEventListener('click', handleNextOrSubmit);
    }

    if (btnPickContact && 'contacts' in navigator && 'select' in navigator.contacts) {
        btnPickContact.addEventListener('click', async function () {
            try {
                const contacts = await navigator.contacts.select(['tel'], { multiple: false });
                if (contacts && contacts.length && contacts[0].tel && contacts[0].tel.length) {
                    const digits = contacts[0].tel[0].replace(/[^0-9]/g, '');
                    topupNumberInput.value = digits.slice(-11);
                }
            } catch (e) {}
        });
    }
});
</script>
</body>
</html>
