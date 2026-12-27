@php
    $resolveMediaUrl = function ($raw): string {
        $s = trim((string) ($raw ?? ''));
        if ($s === '') {
            return '';
        }
        if (\Illuminate\Support\Str::startsWith($s, ['http://', 'https://', 'data:image/'])) {
            return $s;
        }
        $clean = ltrim(preg_replace('#^(public/|storage/)#', '', ltrim($s, '/')), '/');
        if (\Illuminate\Support\Facades\File::exists(public_path('storage/' . $clean))) {
            return asset('storage/' . $clean);
        }
        if (\Illuminate\Support\Facades\File::exists(public_path($clean))) {
            return asset($clean);
        }
        return url('storage/' . $clean);
    };

    $siteSettings = \Illuminate\Support\Facades\Schema::hasTable('site_settings')
        ? \Illuminate\Support\Facades\DB::table('site_settings')->pluck('setting_value', 'setting_key')
        : collect();

    $siteName = trim((string) ($siteSettings['site_name'] ?? ($siteSettings['company_name'] ?? config('app.name', 'Telecom My'))));
    if ($siteName === '') {
        $siteName = 'Telecom My';
    }

    $siteLogo = $resolveMediaUrl($siteSettings['logo'] ?? ($siteSettings['site_logo'] ?? ($siteSettings['company_logo'] ?? '')));

    $currentUser = auth()->user();
    $mainBalance = $balance ?? ($currentUser->balance ?? 0);
    $userLevelName = strtoupper((string) ($level->name ?? ($currentUser->level_name ?? 'VIP')));

    $rawAvatar = trim((string) ($currentUser->avatar ?? $currentUser->profile_photo_path ?? $currentUser->profile_photo ?? $currentUser->photo ?? $currentUser->image ?? ''));
    $userAvatarUrl = $resolveMediaUrl($rawAvatar);

    // Load operators dynamically from database (name, code, logo, and custom prefixes if any)
    $dbOperators = [];
    foreach (['telecom_operators', 'telecom', 'operators'] as $tbl) {
        if (\Illuminate\Support\Facades\Schema::hasTable($tbl)) {
            try {
                $q = \Illuminate\Support\Facades\DB::table($tbl);
                if (\Illuminate\Support\Facades\Schema::hasColumn($tbl, 'status')) {
                    $q->whereIn(\Illuminate\Support\Facades\DB::raw('LOWER(status)'), ['active', 'enabled', '1', 'on']);
                } elseif (\Illuminate\Support\Facades\Schema::hasColumn($tbl, 'is_active')) {
                    $q->where('is_active', 1);
                }
                if (\Illuminate\Support\Facades\Schema::hasColumn($tbl, 'sort_order')) {
                    $q->orderBy('sort_order');
                } elseif (\Illuminate\Support\Facades\Schema::hasColumn($tbl, 'id')) {
                    $q->orderBy('id');
                }

                foreach ($q->get() as $row) {
                    $arr = (array) $row;
                    $rawCode = strtoupper(trim((string) ($arr['code'] ?? $arr['operator_code'] ?? $arr['short_name'] ?? '')));
                    $name = trim((string) ($arr['name'] ?? $arr['operator_name'] ?? $arr['title'] ?? $rawCode));

                    $code = match (true) {
                        str_contains(strtoupper($rawCode . ' ' . $name), 'GP') || str_contains(strtoupper($name), 'GRAMEEN') => 'GP',
                        str_contains(strtoupper($rawCode . ' ' . $name), 'RB') || str_contains(strtoupper($name), 'ROBI') => 'RB',
                        str_contains(strtoupper($rawCode . ' ' . $name), 'AT') || str_contains(strtoupper($name), 'AIRTEL') => 'AT',
                        str_contains(strtoupper($rawCode . ' ' . $name), 'BL') || str_contains(strtoupper($name), 'BANGLALINK') => 'BL',
                        str_contains(strtoupper($rawCode . ' ' . $name), 'TT') || str_contains(strtoupper($name), 'TELETALK') => 'TT',
                        default => ($rawCode !== '' ? substr(preg_replace('/[^A-Z0-9]/', '', $rawCode), 0, 4) : strtoupper(substr($name, 0, 2))),
                    };

                    $logo = $resolveMediaUrl($arr['logo'] ?? ($arr['image'] ?? ($arr['icon'] ?? ($arr['photo'] ?? ''))));
                    $prefixes = preg_split('/[\s,;|]+/', (string) ($arr['prefixes'] ?? ($arr['prefix'] ?? '')), -1, PREG_SPLIT_NO_EMPTY);

                    if ($code !== '' || $name !== '') {
                        $key = $code !== '' ? $code : strtoupper(substr($name, 0, 3));
                        $dbOperators[$key] = [
                            'code'     => $key,
                            'name'     => $name !== '' ? $name : $key,
                            'logo'     => $logo,
                            'prefixes' => $prefixes,
                        ];
                    }
                }
                if (!empty($dbOperators)) {
                    break;
                }
            } catch (\Throwable $e) {
                // Ignore schema differences
            }
        }
    }

    $defaultOps = [
        'GP' => ['code' => 'GP', 'name' => 'Grameenphone', 'logo' => '', 'prefixes' => ['017', '013']],
        'RB' => ['code' => 'RB', 'name' => 'Robi',         'logo' => '', 'prefixes' => ['018']],
        'AT' => ['code' => 'AT', 'name' => 'Airtel',       'logo' => '', 'prefixes' => ['016']],
        'BL' => ['code' => 'BL', 'name' => 'Banglalink',   'logo' => '', 'prefixes' => ['019', '014']],
        'TT' => ['code' => 'TT', 'name' => 'Teletalk',     'logo' => '', 'prefixes' => ['015']],
    ];

    $operatorMap = $defaultOps;
    foreach ($dbOperators as $k => $v) {
        if (isset($operatorMap[$k])) {
            $operatorMap[$k]['name'] = $v['name'] ?: $operatorMap[$k]['name'];
            if (!empty($v['logo'])) {
                $operatorMap[$k]['logo'] = $v['logo'];
            }
            if (!empty($v['prefixes'])) {
                $operatorMap[$k]['prefixes'] = array_values(array_unique(array_merge($operatorMap[$k]['prefixes'], $v['prefixes'])));
            }
        } else {
            $operatorMap[$k] = $v;
        }
    }

    // Load offers (Regular & Drive)
    $rawOffers = [];
    foreach (['offers', 'drive_offers', 'regular_offers', 'packages'] as $offerTbl) {
        if (!\Illuminate\Support\Facades\Schema::hasTable($offerTbl)) {
            continue;
        }
        try {
            $q = \Illuminate\Support\Facades\DB::table($offerTbl);
            if (\Illuminate\Support\Facades\Schema::hasColumn($offerTbl, 'status')) {
                $q->whereIn(\Illuminate\Support\Facades\DB::raw('LOWER(status)'), ['active', 'enabled', '1']);
            } elseif (\Illuminate\Support\Facades\Schema::hasColumn($offerTbl, 'is_active')) {
                $q->where('is_active', 1);
            }
            foreach ($q->limit(150)->get() as $row) {
                $arr = (array) $row;
                $price = (float) ($arr['price'] ?? $arr['offer_price'] ?? $arr['amount'] ?? 0);
                if ($price <= 0) {
                    continue;
                }
                $rawType = strtolower((string) ($arr['offer_type'] ?? $arr['type'] ?? $arr['category'] ?? (str_contains($offerTbl, 'drive') ? 'drive' : 'regular')));
                $offerType = str_contains($rawType, 'drive') ? 'drive' : 'regular';
                $rawOp = strtoupper((string) ($arr['operator_code'] ?? $arr['operator'] ?? 'ALL'));
                $opCode = match (true) {
                    str_contains($rawOp, 'GP') || str_contains($rawOp, 'GRAMEEN') => 'GP',
                    str_contains($rawOp, 'RB') || str_contains($rawOp, 'ROBI') => 'RB',
                    str_contains($rawOp, 'AT') || str_contains($rawOp, 'AIRTEL') => 'AT',
                    str_contains($rawOp, 'BL') || str_contains($rawOp, 'BANGLALINK') => 'BL',
                    str_contains($rawOp, 'TT') || str_contains($rawOp, 'TELETALK') => 'TT',
                    default => 'ALL',
                };
                $rawOffers[] = [
                    'type'       => $offerType,
                    'operator'   => $opCode,
                    'price'      => $price,
                    'title'      => (string) ($arr['title'] ?? $arr['name'] ?? $arr['package_name'] ?? ('৳' . number_format($price, 0) . ' Package')),
                    'validity'   => (string) ($arr['validity'] ?? $arr['duration'] ?? ''),
                    'commission' => (float) ($arr['commission'] ?? $arr['cashback'] ?? 0),
                ];
            }
        } catch (\Throwable $e) {
            // Ignore
        }
    }

    // Recent contacts
    $savedContacts = [];
    if ($currentUser) {
        foreach (['recharge_requests', 'recharges', 'flexiloads', 'telecom_requests'] as $histTbl) {
            if (!\Illuminate\Support\Facades\Schema::hasTable($histTbl) || !\Illuminate\Support\Facades\Schema::hasColumn($histTbl, 'user_id')) {
                continue;
            }
            $numCol = \Illuminate\Support\Facades\Schema::hasColumn($histTbl, 'phone') ? 'phone'
                : (\Illuminate\Support\Facades\Schema::hasColumn($histTbl, 'number') ? 'number'
                : (\Illuminate\Support\Facades\Schema::hasColumn($histTbl, 'mobile') ? 'mobile' : null));
            if (!$numCol) {
                continue;
            }
            try {
                $rows = \Illuminate\Support\Facades\DB::table($histTbl)
                    ->where('user_id', $currentUser->id)
                    ->orderByDesc('id')->limit(30)->get();
                foreach ($rows as $r) {
                    $p = preg_replace('/\D+/', '', (string) ($r->{$numCol} ?? ''));
                    if (str_starts_with($p, '880') && strlen($p) === 13) {
                        $p = '0' . substr($p, 3);
                    }
                    if (preg_match('/^01[3-9]\d{8}$/', $p) && !isset($savedContacts[$p])) {
                        $savedContacts[$p] = ['name' => 'Recent Recharge', 'number' => $p];
                    }
                }
            } catch (\Throwable $e) {
                // Ignore
            }
        }
    }

    $selectedOp = strtoupper((string) old('operator', 'GP'));
    $selectedSimType = strtolower((string) old('sim_type', 'prepaid'));
    $formAction = \Illuminate\Support\Facades\Route::has('user.flexiload.store') ? route('user.flexiload.store') : url('/user/flexiload');
    $dashboardUrl = \Illuminate\Support\Facades\Route::has('user.dashboard') ? route('user.dashboard') : url('/user/dashboard');
    $historyUrl = \Illuminate\Support\Facades\Route::has('user.history') ? route('user.history') : url('/user/history');
    $tallyUrl = \Illuminate\Support\Facades\Route::has('user.tally-khata') ? route('user.tally-khata') : url('/user/tally-khata');
    $profileUrl = \Illuminate\Support\Facades\Route::has('user.profile') ? route('user.profile') : url('/user/profile');
    $initOp = $operatorMap[$selectedOp] ?? ['code' => $selectedOp, 'name' => $selectedOp, 'logo' => ''];
@endphp
<!DOCTYPE html>
<html lang="bn">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, maximum-scale=1, user-scalable=no, viewport-fit=cover">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="theme-color" content="#0f172a">
    <title>Flexiload | {{ $siteName }}</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Hind+Siliguri:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <style>
        :root {
            --navy: #0f172a;
            --navy-2: #1e3a8a;
            --blue: #1d4ed8;
            --sky: #0ea5e9;
            --brand: #059669;
            --brand-dark: #047857;
            --brand-soft: #ecfdf5;
            --ink: #0f172a;
            --muted: #64748b;
            --bg: #edf2fb;
            --card: #ffffff;
            --border: #e2e8f0;
            --focus-ring: rgba(14, 165, 233, 0.2);
        }

        * { box-sizing: border-box; -webkit-tap-highlight-color: transparent; }

        body {
            font-family: 'Hind Siliguri', 'Segoe UI', system-ui, sans-serif;
            background:
                radial-gradient(1050px 460px at 95% -10%, rgba(14, 165, 233, 0.2), transparent 62%),
                radial-gradient(800px 420px at 5% 6%, rgba(37, 99, 235, 0.12), transparent 58%),
                linear-gradient(180deg, #e7eefc 0%, var(--bg) 52%);
            color: var(--ink);
            min-height: 100vh;
            padding-top: calc(76px + env(safe-area-inset-top, 0px));
            padding-bottom: calc(114px + env(safe-area-inset-bottom, 0px));
            margin: 0;
        }

        /* Fixed Pro Header */
        .pro-header {
            position: fixed !important;
            top: 0 !important; left: 0 !important; right: 0 !important;
            z-index: 1050 !important;
            height: calc(64px + env(safe-area-inset-top, 0px));
            padding: env(safe-area-inset-top, 0px) 16px 0;
            background: linear-gradient(135deg, #090d1e 0%, #162470 55%, #1d4ed8 100%);
            border-bottom: 1px solid rgba(147, 197, 253, 0.25);
            box-shadow: 0 10px 28px rgba(11, 19, 64, 0.28);
            display: flex !important;
            align-items: center;
            justify-content: space-between;
            gap: 10px;
            visibility: visible !important;
            opacity: 1 !important;
        }
        .pro-brand {
            display: flex; align-items: center; gap: 10px;
            text-decoration: none; min-width: 0;
        }
        .pro-logo {
            width: 38px; height: 38px; border-radius: 12px;
            object-fit: cover; background: #fff;
            border: 1.5px solid rgba(255,255,255,0.45);
            flex-shrink: 0;
        }
        .pro-logo-fallback {
            width: 38px; height: 38px; border-radius: 12px;
            background: rgba(255,255,255,0.16);
            color: #fff; font-weight: 800; font-size: 16px;
            display: grid; place-items: center; flex-shrink: 0;
            border: 1.5px solid rgba(255,255,255,0.3);
        }
        .pro-site-name {
            color: #ffffff; font-size: 16px; font-weight: 800;
            white-space: nowrap; overflow: hidden; text-overflow: ellipsis;
            letter-spacing: 0.2px;
        }
        .pro-actions { display: flex; align-items: center; gap: 8px; flex-shrink: 0; }
        .hdr-icon-btn {
            width: 36px; height: 36px; border-radius: 50%;
            background: rgba(255,255,255,0.14);
            border: 1px solid rgba(255,255,255,0.22);
            color: #fff; display: grid; place-items: center;
            text-decoration: none; position: relative; font-size: 14px;
            overflow: hidden;
        }
        .hdr-icon-btn img { width: 100%; height: 100%; object-fit: cover; }
        .hdr-dot {
            position: absolute; top: 7px; right: 8px;
            width: 7px; height: 7px; border-radius: 50%;
            background: #f43f5e; border: 1.5px solid #162470;
        }
        .hdr-crown { color: #fbbf24; }
        .hdr-profile {
            background: #ffffff; color: #0f172a;
            border: 2px solid #38bdf8;
        }

        /* Main Container */
        .flx-shell {
            max-width: 550px;
            margin: 0 auto;
            padding: 6px 14px 0;
        }

        /* Balance Strip */
        .bal-strip {
            background: linear-gradient(135deg, #090d1e 0%, #172554 55%, #1e3a8a 100%);
            color: #fff;
            border-radius: 20px;
            padding: 13px 16px;
            margin-bottom: 14px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            border: 1px solid rgba(147, 197, 253, 0.25);
            box-shadow: 0 12px 26px -8px rgba(15, 23, 42, 0.36);
        }
        .bal-strip-left { display: flex; align-items: center; gap: 11px; }
        .bal-strip-ico {
            width: 40px; height: 40px; border-radius: 12px;
            background: linear-gradient(135deg, rgba(56, 189, 248, 0.25), rgba(37, 99, 235, 0.25));
            border: 1px solid rgba(125, 211, 252, 0.35);
            color: #38bdf8; display: grid; place-items: center; font-size: 17px;
        }
        .bal-strip-title { font-size: 15.5px; font-weight: 800; line-height: 1.2; }
        .bal-strip-sub { font-size: 11.5px; color: #cbd5e1; font-weight: 600; }
        .bal-strip-amt {
            background: rgba(255,255,255,0.13);
            border: 1px solid rgba(255,255,255,0.22);
            padding: 6px 13px; border-radius: 13px; text-align: right;
        }
        .bal-strip-amt small { display: block; font-size: 10px; color: #bae6fd; text-transform: uppercase; font-weight: 800; }
        .bal-strip-amt strong { font-size: 15.5px; font-weight: 800; color: #fff; }

        /* Main Card */
        .flx-card {
            background: var(--card);
            border: 1px solid rgba(203, 213, 225, 0.85);
            border-radius: 24px;
            padding: 18px 16px 22px;
            box-shadow: 0 18px 40px -12px rgba(15, 23, 42, 0.09);
        }

        .top-num-head {
            display: flex;
            align-items: center;
            justify-content: space-between;
            margin-bottom: 10px;
            gap: 8px;
        }
        .top-num-title {
            font-size: 16px;
            font-weight: 800;
            color: #0f172a;
            letter-spacing: 0.2px;
        }
        .top-meta-pills {
            display: flex;
            align-items: center;
            gap: 6px;
        }
        .op-detected-badge {
            font-size: 11px;
            font-weight: 800;
            padding: 3px 9px;
            border-radius: 999px;
            background: #e0f2fe;
            color: #0369a1;
            border: 1px solid #bae6fd;
        }
        .top-plus-btn {
            width: 32px; height: 32px; border-radius: 10px;
            border: 1px solid #a7f3d0; background: #ecfdf5; color: #059669;
            display: grid; place-items: center; font-size: 15px;
            cursor: pointer; transition: all 0.15s ease;
        }
        .top-plus-btn:hover { background: #059669; color: #fff; }

        /* Row 1: [Operator Logo Box] [Number Input] [Green Contact Icon] */
        .num-row-grid {
            display: flex;
            align-items: center;
            gap: 9px;
            margin-bottom: 11px;
        }
        .op-logo-slot {
            width: 50px;
            height: 50px;
            border-radius: 14px;
            border: 1.5px solid #cbd5e1;
            background: #ffffff;
            display: flex;
            align-items: center;
            justify-content: center;
            flex-shrink: 0;
            cursor: pointer;
            position: relative;
            overflow: hidden;
            box-shadow: 0 4px 12px rgba(15, 23, 42, 0.06);
            transition: border-color 0.15s ease, transform 0.12s ease, box-shadow 0.15s ease;
        }
        .op-logo-slot:hover {
            border-color: var(--sky);
            box-shadow: 0 6px 16px rgba(14, 165, 233, 0.18);
        }
        .op-logo-slot:active { transform: scale(0.96); }
        .op-logo-slot img {
            width: 36px;
            height: 36px;
            object-fit: contain;
            display: block;
        }
        .op-fallback-pill {
            width: 36px; height: 36px; border-radius: 10px;
            display: grid; place-items: center;
            font-size: 12px; font-weight: 800; color: #fff;
        }
        .op-bg-GP { background: linear-gradient(135deg, #0078d4, #0284c7); }
        .op-bg-RB { background: linear-gradient(135deg, #e11d48, #be123c); }
        .op-bg-AT { background: linear-gradient(135deg, #dc2626, #b91c1c); }
        .op-bg-BL { background: linear-gradient(135deg, #f97316, #ea580c); }
        .op-bg-TT { background: linear-gradient(135deg, #16a34a, #15803d); }
        .op-bg-DEF { background: linear-gradient(135deg, #334155, #1e293b); }

        .num-input-wrap {
            flex: 1;
            position: relative;
            display: flex;
            align-items: center;
        }
        .num-input-box {
            width: 100%;
            height: 50px;
            border: 1.5px solid #cbd5e1;
            border-radius: 14px;
            background: #ffffff;
            padding: 0 38px 0 14px;
            font-size: 19px;
            font-weight: 800;
            letter-spacing: 0.6px;
            color: var(--ink);
            outline: none;
            transition: all 0.16s ease;
        }
        .num-input-box::placeholder {
            color: #94a3b8;
            font-weight: 600;
            font-size: 16.5px;
        }
        .num-input-box:focus {
            border-color: var(--sky);
            box-shadow: 0 0 0 3.5px var(--focus-ring);
        }
        .num-valid-tick {
            position: absolute;
            right: 12px;
            font-size: 16px;
            color: #cbd5e1;
            pointer-events: none;
            transition: color 0.15s ease, transform 0.15s ease;
        }
        .num-valid-tick.valid {
            color: var(--brand);
            transform: scale(1.08);
        }

        .contact-square-btn {
            width: 50px;
            height: 50px;
            border-radius: 14px;
            border: none;
            background: linear-gradient(135deg, #16a34a 0%, #047857 100%);
            color: #ffffff;
            display: grid;
            place-items: center;
            font-size: 19px;
            cursor: pointer;
            flex-shrink: 0;
            box-shadow: 0 7px 16px rgba(5, 150, 105, 0.28);
            transition: transform 0.12s ease;
        }
        .contact-square-btn:active { transform: scale(0.95); }

        /* Operator Quick Switcher Strip (Visible & Tap-to-Switch) */
        .op-strip-row {
            display: flex;
            align-items: center;
            gap: 6px;
            overflow-x: auto;
            scrollbar-width: none;
            margin-bottom: 13px;
            padding-bottom: 2px;
        }
        .op-strip-row::-webkit-scrollbar { display: none; }
        .op-pill-btn {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            padding: 5px 10px;
            border-radius: 11px;
            border: 1.5px solid #e2e8f0;
            background: #f8fafc;
            color: #334155;
            font-size: 12px;
            font-weight: 800;
            cursor: pointer;
            flex-shrink: 0;
            transition: all 0.15s ease;
        }
        .op-pill-btn img {
            width: 18px;
            height: 18px;
            object-fit: contain;
            display: block;
        }
        .op-pill-btn.active {
            border-color: #0284c7;
            background: #e0f2fe;
            color: #0369a1;
            box-shadow: 0 4px 10px rgba(2, 132, 199, 0.15);
        }

        /* Row 2: [Amount Input Box] [Blue Quick Chips: 19, 20, 29, 49...] */
        .amt-row-grid {
            display: flex;
            align-items: center;
            gap: 8px;
            margin-bottom: 16px;
        }
        .amt-inline-box {
            width: 118px;
            flex-shrink: 0;
            position: relative;
            display: flex;
            align-items: center;
        }
        .amt-inline-input {
            width: 100%;
            height: 46px;
            border: 1.5px solid #cbd5e1;
            border-radius: 13px;
            background: #ffffff;
            padding: 0 12px;
            font-size: 18px;
            font-weight: 800;
            color: var(--ink);
            outline: none;
            transition: all 0.16s ease;
        }
        .amt-inline-input::placeholder { color: #94a3b8; font-weight: 600; }
        .amt-inline-input:focus {
            border-color: var(--sky);
            box-shadow: 0 0 0 3.5px var(--focus-ring);
        }

        .sky-chips-scroll {
            display: flex;
            align-items: center;
            gap: 6px;
            overflow-x: auto;
            scrollbar-width: none;
            padding: 2px 0;
        }
        .sky-chips-scroll::-webkit-scrollbar { display: none; }

        .sky-chip {
            min-width: 44px;
            height: 44px;
            padding: 0 10px;
            border: none;
            border-radius: 12px;
            background: linear-gradient(135deg, #0ea5e9 0%, #0284c7 100%);
            color: #ffffff;
            font-size: 15px;
            font-weight: 800;
            cursor: pointer;
            flex-shrink: 0;
            box-shadow: 0 4px 10px rgba(2, 132, 199, 0.24);
            transition: transform 0.12s ease, background 0.15s ease;
        }
        .sky-chip:hover { background: linear-gradient(135deg, #0284c7 0%, #0369a1 100%); }
        .sky-chip.active {
            background: linear-gradient(135deg, #0f172a 0%, #1e3a8a 100%);
            box-shadow: 0 5px 12px rgba(15, 23, 42, 0.3);
        }
        .sky-chip:active { transform: scale(0.95); }

        /* Matched Offers Box */
        .offer-match-box {
            margin-bottom: 15px;
            border-radius: 14px;
            border: 1.5px solid #bae6fd;
            background: #f0f9ff;
            padding: 10px 12px;
            display: none;
        }
        .offer-match-box.visible { display: block; }
        .offer-match-head {
            font-size: 12px; font-weight: 800; color: #0369a1;
            margin-bottom: 7px; display: flex; justify-content: space-between;
        }
        .offer-item {
            background: #ffffff; border: 1px solid #e0f2fe;
            border-radius: 10px; padding: 8px 10px;
            display: flex; align-items: center; justify-content: space-between; gap: 8px;
            margin-bottom: 6px;
        }
        .offer-item:last-child { margin-bottom: 0; }
        .offer-tag {
            font-size: 10px; font-weight: 800; padding: 2px 7px;
            border-radius: 999px; text-transform: uppercase; display: inline-block;
        }
        .offer-tag.drive { background: #fef3c7; color: #92400e; }
        .offer-tag.regular { background: #dcfce7; color: #166534; }
        .offer-title { font-size: 12.5px; font-weight: 700; color: #0f172a; }
        .offer-meta { font-size: 11px; color: #64748b; }
        .offer-apply-btn {
            border: none; background: #0284c7; color: #fff;
            font-size: 11px; font-weight: 700; padding: 5px 10px;
            border-radius: 8px; cursor: pointer; flex-shrink: 0;
        }

        /* Section Label */
        .flx-label {
            font-size: 13.5px; font-weight: 800; color: #1e293b;
            margin-bottom: 7px; display: flex; justify-content: space-between;
        }
        .flx-label .req { color: #dc2626; }

        /* SIM Segment */
        .sim-segment {
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            gap: 6px;
            background: #f1f5f9;
            padding: 5px;
            border-radius: 13px;
            border: 1px solid #e2e8f0;
            margin-bottom: 15px;
        }
        .sim-opt {
            border: none; background: transparent;
            padding: 9px 8px; border-radius: 9px;
            font-size: 13.5px; font-weight: 800; color: #475569;
            cursor: pointer; transition: all 0.15s ease;
        }
        .sim-opt.active {
            background: #ffffff; color: var(--brand-dark);
            box-shadow: 0 2px 8px rgba(15, 23, 42, 0.08);
        }

        /* PIN Input */
        .pin-shell {
            display: flex; align-items: center;
            border: 1.5px solid #cbd5e1; border-radius: 13px;
            background: #ffffff; overflow: hidden; margin-bottom: 15px;
        }
        .pin-shell:focus-within {
            border-color: var(--sky);
            box-shadow: 0 0 0 3.5px var(--focus-ring);
        }
        .pin-shell .icon-box { padding: 0 13px; color: #475569; font-size: 15px; }
        .pin-shell input {
            border: none; background: transparent; width: 100%;
            padding: 12px 10px 12px 0; font-size: 16px; font-weight: 700; outline: none;
        }
        .pin-toggle {
            border: none; background: transparent; color: #64748b;
            padding: 0 14px; cursor: pointer; font-size: 15px;
        }

        /* Live Summary Strip */
        .flx-summary {
            background: #f8fafc;
            border: 1px dashed #cbd5e1;
            border-radius: 13px;
            padding: 10px 14px;
            margin-bottom: 15px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            font-size: 13px;
            color: #475569;
        }
        .flx-summary strong { color: var(--ink); }

        /* Submit Button */
        .btn-submit {
            width: 100%;
            border: none;
            border-radius: 14px;
            padding: 14px 20px;
            font-size: 16px;
            font-weight: 800;
            color: #ffffff;
            background: linear-gradient(135deg, #059669 0%, #047857 100%);
            box-shadow: 0 8px 20px rgba(5, 150, 105, 0.28);
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
            cursor: pointer;
            transition: transform 0.14s ease;
        }
        .btn-submit:active { transform: scale(0.99); }
        .btn-submit:disabled { opacity: 0.7; cursor: not-allowed; }

        /* Status Alert Box */
        .bottom-status-box {
            margin-top: 14px;
            border-radius: 13px;
            padding: 11px 14px;
            font-size: 13px;
            font-weight: 700;
            display: flex;
            align-items: flex-start;
            gap: 9px;
        }
        .bottom-status-box.success { background: #ecfdf5; border: 1.5px solid #6ee7b7; color: #065f46; }
        .bottom-status-box.danger { background: #fef2f2; border: 1.5px solid #fca5a5; color: #991b1b; }

        /* Floating Bottom Navigation Bar (Always Visible) */
        .pro-bottom-nav {
            position: fixed !important;
            bottom: calc(10px + env(safe-area-inset-bottom, 0px)) !important;
            left: 12px !important;
            right: 12px !important;
            max-width: 550px;
            margin: 0 auto;
            z-index: 1050 !important;
            background: rgba(9, 13, 30, 0.97);
            backdrop-filter: blur(16px);
            border: 1px solid rgba(147, 197, 253, 0.28);
            border-radius: 22px;
            padding: 7px 8px;
            display: grid !important;
            grid-template-columns: repeat(5, 1fr);
            gap: 4px;
            box-shadow: 0 16px 36px rgba(11, 19, 64, 0.42);
            visibility: visible !important;
            opacity: 1 !important;
        }
        .bnav-item {
            display: flex; flex-direction: column; align-items: center; justify-content: center;
            gap: 3px; padding: 6px 4px; border-radius: 15px;
            text-decoration: none; color: #cbd5e1;
            font-size: 11px; font-weight: 700;
            transition: all 0.16s ease;
        }
        .bnav-item i { font-size: 16px; }
        .bnav-item.active {
            background: linear-gradient(135deg, #2563eb 0%, #0ea5e9 100%);
            color: #ffffff;
            font-weight: 800;
            box-shadow: 0 6px 16px rgba(14, 165, 233, 0.38);
        }

        .contact-item-btn {
            width: 100%; border: 1px solid #e2e8f0; background: #f8fafc;
            border-radius: 12px; padding: 10px 12px;
            display: flex; align-items: center; justify-content: space-between;
            margin-bottom: 8px; text-align: left; cursor: pointer;
        }
        .contact-item-btn:hover { border-color: #059669; background: #ecfdf5; }
    </style>
</head>
<body>

    <!-- Fixed Pro Header -->
    <header class="pro-header" id="flxFixedHeader">
        <a href="{{ $dashboardUrl }}" class="pro-brand">
            @if($siteLogo !== '')
                <img src="{{ $siteLogo }}" alt="{{ $siteName }}" class="pro-logo" onerror="this.style.display='none'; if(this.nextElementSibling) this.nextElementSibling.style.display='grid';">
                <span class="pro-logo-fallback" style="display:none;">{{ strtoupper(substr($siteName, 0, 1)) }}</span>
            @else
                <span class="pro-logo-fallback">{{ strtoupper(substr($siteName, 0, 1)) }}</span>
            @endif
            <span class="pro-site-name">{{ $siteName }}</span>
        </a>
        <div class="pro-actions">
            <a href="{{ $dashboardUrl }}" class="hdr-icon-btn" aria-label="Notifications">
                <i class="fa-solid fa-bell"></i>
                <span class="hdr-dot"></span>
            </a>
            <span class="hdr-icon-btn hdr-crown" title="{{ $userLevelName }}">
                <i class="fa-solid fa-crown"></i>
            </span>
            <a href="{{ $profileUrl }}" class="hdr-icon-btn hdr-profile" aria-label="Profile">
                @if($userAvatarUrl !== '')
                    <img src="{{ $userAvatarUrl }}" alt="Profile" onerror="this.style.display='none'; if(this.nextElementSibling) this.nextElementSibling.style.display='inline';">
                    <i class="fa-solid fa-user" style="display:none;"></i>
                @else
                    <i class="fa-solid fa-user"></i>
                @endif
            </a>
        </div>
    </header>

    <div class="flx-shell">
        <!-- Balance Summary Strip -->
        <div class="bal-strip">
            <div class="bal-strip-left">
                <div class="bal-strip-ico"><i class="fa-solid fa-bolt"></i></div>
                <div>
                    <div class="bal-strip-title">Automatic Flexiload</div>
                    <div class="bal-strip-sub">013–019 নম্বর দিলে অপারেটর অটো সিলেক্ট হবে</div>
                </div>
            </div>
            <div class="bal-strip-amt">
                <small>Main Balance</small>
                <strong>৳{{ number_format((float) $mainBalance, 2) }}</strong>
            </div>
        </div>

        <div class="flx-card">
            <form method="POST" action="{{ $formAction }}" id="flexiloadForm" autocomplete="off">
                @csrf
                <input type="hidden" name="operator" id="operatorCodeInput" value="{{ $selectedOp }}">
                <input type="hidden" name="sim_type" id="simTypeInput" value="{{ $selectedSimType }}">

                <!-- Top Title + Auto-Detected Operator Pill + Quick Add Contact (+) -->
                <div class="top-num-head">
                    <span class="top-num-title">Mobile number</span>
                    <div class="top-meta-pills">
                        <span class="op-detected-badge" id="opDetectedBadge">{{ $initOp['name'] }} ({{ $selectedOp }})</span>
                        <button type="button" class="top-plus-btn" onclick="openPhoneContacts(true)" title="নতুন নম্বর সেভ করুন">
                            <i class="fa-solid fa-plus"></i>
                        </button>
                    </div>
                </div>

                <!-- Row 1: [Live Operator Logo Box] [Number Input] [Green Contact Picker] -->
                <div class="num-row-grid">
                    <div class="op-logo-slot" id="liveOpLogoSlot" onclick="cycleOperator()" title="অপারেটর পরিবর্তন করতে ক্লিক করুন">
                        @if(!empty($initOp['logo']))
                            <img src="{{ $initOp['logo'] }}" alt="{{ $initOp['name'] }}">
                        @else
                            <span class="op-fallback-pill op-bg-{{ $selectedOp }}">{{ $selectedOp }}</span>
                        @endif
                    </div>

                    <div class="num-input-wrap">
                        <input type="tel"
                               inputmode="numeric"
                               name="number"
                               id="mobileNum"
                               value="{{ old('number') }}"
                               class="num-input-box"
                               placeholder="016XXXXXXXX"
                               maxlength="11"
                               pattern="01[3-9][0-9]{8}"
                               required>
                        <i class="fa-solid fa-circle-check num-valid-tick" id="phoneStatus"></i>
                    </div>

                    <button type="button" class="contact-square-btn" onclick="openPhoneContacts(false)" title="কন্ট্যাক্ট থেকে নম্বর নিন">
                        <i class="fa-solid fa-address-book"></i>
                    </button>
                </div>

                <!-- Operator Quick Pills (016 = AT/Airtel, 017/013 = GP, 018 = RB, 019/014 = BL, 015 = TT) -->
                <div class="op-strip-row" id="opQuickStrip">
                    @foreach($operatorMap as $opCode => $opItem)
                        <button type="button"
                                class="op-pill-btn {{ $selectedOp === $opCode ? 'active' : '' }}"
                                data-code="{{ $opCode }}"
                                onclick="selectOperatorByCode('{{ $opCode }}', true)">
                            @if(!empty($opItem['logo']))
                                <img src="{{ $opItem['logo'] }}" alt="{{ $opItem['name'] }}">
                            @endif
                            <span>{{ $opCode }}</span>
                        </button>
                    @endforeach
                </div>

                <!-- Row 2: [Amount Input Box] [Blue Quick Chips: 19, 20, 29, 49...] -->
                <div class="amt-row-grid">
                    <div class="amt-inline-box">
                        <input type="number"
                               inputmode="decimal"
                               step="0.01"
                               min="10"
                               max="25000"
                               name="amount"
                               id="amountInput"
                               value="{{ old('amount') }}"
                               class="amt-inline-input"
                               placeholder="৳ 20"
                               required>
                    </div>

                    <div class="sky-chips-scroll">
                        @foreach([19, 20, 29, 49, 50, 100, 200, 500] as $preset)
                            <button type="button"
                                    class="sky-chip {{ (string)old('amount') === (string)$preset ? 'active' : '' }}"
                                    data-amt="{{ $preset }}"
                                    onclick="setAmt(this, {{ $preset }})">
                                {{ $preset }}
                            </button>
                        @endforeach
                    </div>
                </div>

                <!-- Matched Regular & Drive Offers -->
                <div class="offer-match-box" id="offerMatchBox">
                    <div class="offer-match-head">
                        <span><i class="fa-solid fa-tags me-1"></i>এই অ্যামাউন্টে উপলব্ধ অফার</span>
                        <span id="offerMatchCount">0টি</span>
                    </div>
                    <div id="offerMatchList"></div>
                </div>

                <!-- SIM Type -->
                <div class="flx-label">
                    <span>সিম টাইপ (SIM Type)<span class="req">*</span></span>
                    <span class="text-primary" style="font-size:12px;" id="opNameLabel">{{ $initOp['name'] }}</span>
                </div>
                <div class="sim-segment">
                    <button type="button" class="sim-opt {{ $selectedSimType === 'prepaid' ? 'active' : '' }}" data-sim="prepaid" onclick="pickSim(this)">Prepaid</button>
                    <button type="button" class="sim-opt {{ $selectedSimType === 'postpaid' ? 'active' : '' }}" data-sim="postpaid" onclick="pickSim(this)">Postpaid</button>
                    <button type="button" class="sim-opt {{ $selectedSimType === 'skitto' ? 'active' : '' }}" data-sim="skitto" onclick="pickSim(this)">Skitto</button>
                </div>

                <!-- Security PIN -->
                <div class="flx-label">
                    <span>সিকিউরিটি PIN<span class="req">*</span></span>
                </div>
                <div class="pin-shell">
                    <span class="icon-box"><i class="fa-solid fa-lock"></i></span>
                    <input type="password" inputmode="numeric" name="pin" id="pinInput" placeholder="আপনার ৪ সংখ্যার PIN লিখুন" required>
                    <button type="button" class="pin-toggle" onclick="togglePin()">
                        <i class="fa-regular fa-eye" id="pinEye"></i>
                    </button>
                </div>

                <!-- Live Summary Strip -->
                <div class="flx-summary">
                    <div>
                        <i class="fa-solid fa-route text-success me-1"></i>
                        চ্যানেল: <strong id="sumOp">{{ $selectedOp }} ({{ strtoupper($selectedSimType) }})</strong>
                    </div>
                    <div>
                        অ্যামাউন্ট: <strong id="sumAmt">৳0.00</strong>
                    </div>
                </div>

                <!-- Submit Button -->
                <button type="submit" class="btn-submit" id="submitBtn">
                    <i class="fa-solid fa-paper-plane"></i>
                    <span>Send Automatic Recharge</span>
                </button>

                @if(session('success'))
                    <div class="bottom-status-box success" id="bottomStatusBox">
                        <i class="fa-solid fa-circle-check mt-1"></i>
                        <div>{{ session('success') }}</div>
                    </div>
                @elseif(session('error'))
                    <div class="bottom-status-box danger" id="bottomStatusBox">
                        <i class="fa-solid fa-circle-exclamation mt-1"></i>
                        <div>{{ session('error') }}</div>
                    </div>
                @elseif($errors->any())
                    <div class="bottom-status-box danger" id="bottomStatusBox">
                        <i class="fa-solid fa-triangle-exclamation mt-1"></i>
                        <div>{{ $errors->first() }}</div>
                    </div>
                @else
                    <div class="bottom-status-box danger d-none" id="bottomStatusBox">
                        <i class="fa-solid fa-circle-exclamation mt-1"></i>
                        <div id="bottomStatusText"></div>
                    </div>
                @endif
            </form>
        </div>
    </div>

    <!-- Always-Visible Pro Bottom Navigation -->
    <nav class="pro-bottom-nav" id="flxFixedBottomNav" aria-label="Main navigation">
        <a href="{{ $dashboardUrl }}" class="bnav-item">
            <i class="fa-solid fa-house"></i>
            <span>Home</span>
        </a>
        <a href="{{ $tallyUrl }}" class="bnav-item">
            <i class="fa-solid fa-book-open"></i>
            <span>টালিখাতা</span>
        </a>
        <a href="{{ url()->current() }}" class="bnav-item active" aria-current="page">
            <i class="fa-solid fa-bolt"></i>
            <span>Flexiload</span>
        </a>
        <a href="{{ $historyUrl }}" class="bnav-item">
            <i class="fa-solid fa-clock-rotate-left"></i>
            <span>History</span>
        </a>
        <a href="{{ $profileUrl }}" class="bnav-item">
            <i class="fa-solid fa-user"></i>
            <span>Profile</span>
        </a>
    </nav>

    <!-- Saved Contacts Modal -->
    <div class="modal fade" id="savedContactsModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-scrollable modal-dialog-centered">
            <div class="modal-content rounded-4 border-0 shadow">
                <div class="modal-header">
                    <h6 class="modal-title fw-bold"><i class="fa-solid fa-address-book text-success me-2"></i>কন্ট্যাক্ট নম্বর নির্বাচন করুন</h6>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <input type="search" id="contactSearchInput" class="form-control mb-3" placeholder="নাম বা নম্বর খুঁজুন...">
                    <div class="d-flex gap-2 mb-3">
                        <input type="text" id="manualContactName" class="form-control form-control-sm" placeholder="নাম (যেমন: ভাইয়া)">
                        <input type="tel" id="manualContactNum" class="form-control form-control-sm" placeholder="017XXXXXXXX" maxlength="11">
                        <button type="button" class="btn btn-sm btn-success fw-bold px-3" onclick="addLocalContact()">Save</button>
                    </div>
                    <div id="contactListContainer"></div>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        const operatorMap = @json($operatorMap);
        const availableOffers = @json($rawOffers);
        const serverRecentContacts = @json(array_values($savedContacts));

        // Complete BD telecom prefix -> operator code map (016 -> AT / Airtel included)
        const opPrefixMap = {
            '017': 'GP',
            '013': 'GP',
            '018': 'RB',
            '016': 'AT',
            '019': 'BL',
            '014': 'BL',
            '015': 'TT'
        };

        // Merge any custom DB prefixes into opPrefixMap
        Object.keys(operatorMap || {}).forEach(code => {
            const pList = operatorMap[code]?.prefixes || [];
            if (Array.isArray(pList)) {
                pList.forEach(rawP => {
                    const cleanP = String(rawP || '').replace(/\D+/g, '').slice(0, 3);
                    if (cleanP.length === 3) {
                        opPrefixMap[cleanP] = code;
                    }
                });
            }
        });

        let manualOverrideCode = null;

        function escapeHtml(str) {
            return String(str || '')
                .replace(/&/g, '&amp;').replace(/</g, '&lt;')
                .replace(/>/g, '&gt;').replace(/"/g, '&quot;');
        }

        function normalizeBdPhone(raw) {
            let digits = String(raw || '').replace(/\D/g, '');
            if (digits.startsWith('880') && digits.length > 11) {
                digits = '0' + digits.slice(3);
            }
            return digits.slice(0, 11);
        }

        function resolveTargetOperatorCode(requestedCode) {
            const upper = String(requestedCode || 'GP').toUpperCase();
            if (operatorMap[upper]) return upper;

            const aliasMap = {
                'AIRTEL': 'AT',
                'GRAMEENPHONE': 'GP',
                'GRAMEEN': 'GP',
                'ROBI': 'RB',
                'BANGLALINK': 'BL',
                'TELETALK': 'TT'
            };
            if (aliasMap[upper] && operatorMap[aliasMap[upper]]) {
                return aliasMap[upper];
            }

            // Fallback match by operator name in operatorMap
            const byName = Object.keys(operatorMap).find(k =>
                String(operatorMap[k]?.name || '').toUpperCase().includes(upper)
            );
            if (byName) return byName;

            const firstKey = Object.keys(operatorMap)[0];
            return firstKey || upper;
        }

        function selectOperatorByCode(code, isManual = false) {
            const targetCode = resolveTargetOperatorCode(code);
            if (isManual) {
                manualOverrideCode = targetCode;
            }
            const opData = operatorMap[targetCode] || { code: targetCode, name: targetCode, logo: '' };

            const hiddenInput = document.getElementById('operatorCodeInput');
            if (hiddenInput) hiddenInput.value = targetCode;

            const slot = document.getElementById('liveOpLogoSlot');
            if (slot) {
                if (opData.logo) {
                    slot.innerHTML = `<img src="${escapeHtml(opData.logo)}" alt="${escapeHtml(opData.name)}">`;
                } else {
                    const cls = ['GP','RB','AT','BL','TT'].includes(targetCode) ? targetCode : 'DEF';
                    slot.innerHTML = `<span class="op-fallback-pill op-bg-${cls}">${escapeHtml(targetCode)}</span>`;
                }
            }

            const nameLbl = document.getElementById('opNameLabel');
            if (nameLbl) nameLbl.textContent = opData.name;

            const detBadge = document.getElementById('opDetectedBadge');
            if (detBadge) detBadge.textContent = `${opData.name} (${targetCode})`;

            document.querySelectorAll('.op-pill-btn').forEach(btn => {
                btn.classList.toggle('active', btn.getAttribute('data-code') === targetCode);
            });

            renderMatchedOffers();
            refreshSummary();
        }

        function cycleOperator() {
            const keys = Object.keys(operatorMap || {});
            if (!keys.length) return;
            const current = (document.getElementById('operatorCodeInput')?.value || keys[0]).toUpperCase();
            const idx = keys.indexOf(current);
            const nextKey = keys[(idx + 1) % keys.length];
            selectOperatorByCode(nextKey, true);
        }

        function refreshSummary() {
            const op = (document.getElementById('operatorCodeInput')?.value || 'GP').toUpperCase();
            const sim = (document.getElementById('simTypeInput')?.value || 'prepaid').toUpperCase();
            const rawAmt = parseFloat(document.getElementById('amountInput')?.value || '0');
            const amtText = Number.isFinite(rawAmt) && rawAmt > 0 ? '৳' + rawAmt.toFixed(2) : '৳0.00';

            const sumOp = document.getElementById('sumOp');
            const sumAmt = document.getElementById('sumAmt');
            if (sumOp) sumOp.textContent = `${op} (${sim})`;
            if (sumAmt) sumAmt.textContent = amtText;
        }

        function pickSim(btn) {
            document.querySelectorAll('.sim-opt').forEach(b => b.classList.remove('active'));
            btn.classList.add('active');
            document.getElementById('simTypeInput').value = btn.getAttribute('data-sim');
            refreshSummary();
        }

        function setAmt(btn, val) {
            document.getElementById('amountInput').value = val;
            document.querySelectorAll('.sky-chip').forEach(c => c.classList.remove('active'));
            if (btn) btn.classList.add('active');
            renderMatchedOffers();
            refreshSummary();
        }

        function applyOfferAmount(price) {
            document.getElementById('amountInput').value = price;
            document.querySelectorAll('.sky-chip').forEach(c => {
                c.classList.toggle('active', parseFloat(c.getAttribute('data-amt')) === parseFloat(price));
            });
            refreshSummary();
        }

        function renderMatchedOffers() {
            const box = document.getElementById('offerMatchBox');
            const listEl = document.getElementById('offerMatchList');
            const countEl = document.getElementById('offerMatchCount');
            if (!box || !listEl) return;

            const amtVal = parseFloat(document.getElementById('amountInput')?.value || '0');
            const selectedOp = (document.getElementById('operatorCodeInput')?.value || '').toUpperCase();

            if (!Number.isFinite(amtVal) || amtVal <= 0 || !Array.isArray(availableOffers) || availableOffers.length === 0) {
                box.classList.remove('visible');
                listEl.innerHTML = '';
                return;
            }

            const matched = availableOffers.filter(item => {
                const samePrice = Math.abs(parseFloat(item.price) - amtVal) < 0.01;
                const sameOp = !item.operator || item.operator === 'ALL' || item.operator === selectedOp;
                return samePrice && sameOp;
            });

            if (matched.length === 0) {
                box.classList.remove('visible');
                listEl.innerHTML = '';
                return;
            }

            if (countEl) countEl.textContent = matched.length + 'টি অফার';
            listEl.innerHTML = matched.map(off => {
                const isDrive = off.type === 'drive';
                const tagLabel = isDrive ? 'Drive Offer' : 'Regular Offer';
                const tagClass = isDrive ? 'drive' : 'regular';
                const metaParts = [];
                if (off.validity) metaParts.push(off.validity);
                if (parseFloat(off.commission) > 0) metaParts.push('কমিশন ৳' + Number(off.commission).toFixed(2));
                return `
                    <div class="offer-item">
                        <div>
                            <span class="offer-tag ${tagClass}">${tagLabel}</span>
                            <div class="offer-title">${escapeHtml(off.title)}</div>
                            <div class="offer-meta">${escapeHtml(metaParts.join(' • ') || ('৳' + Number(off.price).toFixed(2)))}</div>
                        </div>
                        <button type="button" class="offer-apply-btn" onclick="applyOfferAmount(${Number(off.price)})">
                            ৳${Number(off.price).toFixed(0)} নিন
                        </button>
                    </div>
                `;
            }).join('');

            box.classList.add('visible');
        }

        function togglePin() {
            const input = document.getElementById('pinInput');
            const eye = document.getElementById('pinEye');
            if (!input) return;
            const isPass = input.type === 'password';
            input.type = isPass ? 'text' : 'password';
            eye.className = isPass ? 'fa-regular fa-eye-slash' : 'fa-regular fa-eye';
        }

        const mobileEl = document.getElementById('mobileNum');
        const phoneStatusEl = document.getElementById('phoneStatus');

        function syncMobileState() {
            if (!mobileEl) return;
            const digits = normalizeBdPhone(mobileEl.value);
            if (mobileEl.value !== digits) {
                mobileEl.value = digits;
            }

            const isValid = /^01[3-9]\d{8}$/.test(digits);
            phoneStatusEl?.classList.toggle('valid', isValid);

            if (digits.length < 3) {
                manualOverrideCode = null;
            }

            const prefix = digits.slice(0, 3);
            if (prefix.length === 3 && opPrefixMap[prefix]) {
                selectOperatorByCode(opPrefixMap[prefix], false);
            } else if (manualOverrideCode) {
                selectOperatorByCode(manualOverrideCode, false);
            } else {
                selectOperatorByCode(document.getElementById('operatorCodeInput')?.value || 'GP', false);
            }
            refreshSummary();
        }

        function loadMergedContacts() {
            let localSaved = [];
            try { localSaved = JSON.parse(localStorage.getItem('flx_saved_contacts_v1') || '[]'); } catch (e) {}
            const map = new Map();
            [...localSaved, ...serverRecentContacts].forEach(c => {
                const num = normalizeBdPhone(c.number || c.phone || '');
                if (/^01[3-9]\d{8}$/.test(num) && !map.has(num)) {
                    map.set(num, { name: String(c.name || 'Saved Contact').trim(), number: num });
                }
            });
            return Array.from(map.values());
        }

        function renderContactModalList(filterText = '') {
            const container = document.getElementById('contactListContainer');
            if (!container) return;
            const q = String(filterText || '').trim().toLowerCase();
            const list = loadMergedContacts().filter(item =>
                !q || item.name.toLowerCase().includes(q) || item.number.includes(q)
            );
            if (list.length === 0) {
                container.innerHTML = '<div class="text-center text-muted py-3 small">কোনো কন্ট্যাক্ট পাওয়া যায়নি। ওপরে নাম ও নম্বর দিয়ে সেভ করতে পারেন।</div>';
                return;
            }
            container.innerHTML = list.map(item => `
                <button type="button" class="contact-item-btn" onclick="selectContactNumber('${item.number}')">
                    <div>
                        <div class="fw-bold text-dark" style="font-size:13.5px;">${escapeHtml(item.name)}</div>
                        <div class="text-success fw-semibold" style="font-size:12.5px;">${escapeHtml(item.number)}</div>
                    </div>
                    <span class="badge bg-success bg-opacity-10 text-success px-3 py-2 rounded-pill">সিলেক্ট</span>
                </button>
            `).join('');
        }

        function selectContactNumber(num) {
            const clean = normalizeBdPhone(num);
            if (mobileEl) {
                mobileEl.value = clean;
                syncMobileState();
            }
            const inst = bootstrap.Modal.getInstance(document.getElementById('savedContactsModal'));
            if (inst) inst.hide();
        }

        function addLocalContact() {
            const nameInput = document.getElementById('manualContactName');
            const numInput = document.getElementById('manualContactNum');
            const name = (nameInput?.value || '').trim() || 'Saved Number';
            const num = normalizeBdPhone(numInput?.value || '');
            if (!/^01[3-9]\d{8}$/.test(num)) {
                alert('সঠিক ১১ ডিজিটের মোবাইল নম্বর দিন।');
                return;
            }
            let localSaved = [];
            try { localSaved = JSON.parse(localStorage.getItem('flx_saved_contacts_v1') || '[]'); } catch (e) {}
            localSaved.unshift({ name, number: num });
            localStorage.setItem('flx_saved_contacts_v1', JSON.stringify(localSaved.slice(0, 100)));
            if (nameInput) nameInput.value = '';
            if (numInput) numInput.value = '';
            renderContactModalList(document.getElementById('contactSearchInput')?.value || '');
        }

        async function openPhoneContacts(forceModal = false) {
            if (!forceModal && 'contacts' in navigator && typeof navigator.contacts?.select === 'function') {
                try {
                    const picked = await navigator.contacts.select(['name', 'tel'], { multiple: false });
                    if (Array.isArray(picked) && picked.length > 0) {
                        const firstTel = Array.isArray(picked[0].tel) ? picked[0].tel[0] : picked[0].tel;
                        const clean = normalizeBdPhone(firstTel);
                        if (/^01[3-9]\d{8}$/.test(clean)) {
                            selectContactNumber(clean);
                            return;
                        }
                    }
                } catch (err) {}
            }
            renderContactModalList('');
            new bootstrap.Modal(document.getElementById('savedContactsModal')).show();
        }

        document.getElementById('contactSearchInput')?.addEventListener('input', function () {
            renderContactModalList(this.value);
        });

        mobileEl?.addEventListener('input', syncMobileState);
        mobileEl?.addEventListener('keyup', syncMobileState);
        mobileEl?.addEventListener('change', syncMobileState);
        syncMobileState();

        document.getElementById('amountInput')?.addEventListener('input', function () {
            const val = this.value.trim();
            document.querySelectorAll('.sky-chip').forEach(c => {
                c.classList.toggle('active', c.getAttribute('data-amt') === val);
            });
            renderMatchedOffers();
            refreshSummary();
        });

        document.getElementById('flexiloadForm')?.addEventListener('submit', function (e) {
            const num = normalizeBdPhone(mobileEl?.value || '');
            if (!/^01[3-9]\d{8}$/.test(num)) {
                e.preventDefault();
                const box = document.getElementById('bottomStatusBox');
                const txt = document.getElementById('bottomStatusText');
                if (box && txt) {
                    box.classList.remove('d-none', 'success');
                    box.classList.add('danger');
                    txt.textContent = 'সঠিক ১১ ডিজিটের মোবাইল নম্বর দিন (যেমন: 016XXXXXXXX)।';
                }
                return;
            }
            const btn = document.getElementById('submitBtn');
            if (btn) {
                btn.disabled = true;
                btn.innerHTML = '<i class="fa-solid fa-spinner fa-spin"></i><span>Processing...</span>';
            }
        });

        renderMatchedOffers();
        refreshSummary();
    </script>
</body>
</html>
