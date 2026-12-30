@php
    use Illuminate\Support\Facades\DB;
    use Illuminate\Support\Facades\File;
    use Illuminate\Support\Facades\Route;
    use Illuminate\Support\Facades\Schema;
    use Illuminate\Support\Str;

    $resolveMediaUrl = static function ($raw): string {
        $s = trim((string) ($raw ?? ''));
        if ($s === '') {
            return '';
        }
        if (Str::startsWith($s, ['http://', 'https://', 'data:image/'])) {
            return $s;
        }
        $clean = ltrim((string) preg_replace('#^(public/|storage/)#i', '', ltrim($s, '/')), '/');
        if ($clean === '') {
            return '';
        }
        if (File::exists(public_path('storage/' . $clean))) {
            return asset('storage/' . $clean);
        }
        if (File::exists(public_path($clean))) {
            return asset($clean);
        }
        if (File::exists(storage_path('app/public/' . $clean))) {
            return asset('storage/' . $clean);
        }
        return asset($clean);
    };

    $parsePrefixes = static function ($raw): array {
        if (is_array($raw)) {
            $items = $raw;
        } else {
            $str = trim((string) ($raw ?? ''));
            if ($str === '') {
                return [];
            }
            $decoded = json_decode($str, true);
            if (json_last_error() === JSON_ERROR_NONE && is_array($decoded)) {
                $items = $decoded;
            } else {
                $items = preg_split('/[\s,;|\/]+/', $str, -1, PREG_SPLIT_NO_EMPTY) ?: [];
            }
        }
        $out = [];
        foreach ($items as $item) {
            $digits = preg_replace('/\D+/', '', (string) $item);
            if (strlen($digits) >= 3) {
                $out[] = substr($digits, 0, 3);
            }
        }
        return array_values(array_unique($out));
    };

    $siteSettings = Schema::hasTable('site_settings')
        ? DB::table('site_settings')->pluck('setting_value', 'setting_key')
        : collect();

    $displaySiteName = trim((string) ($siteSettings['site_name'] ?? ($siteSettings['company_name'] ?? config('app.name', 'TELECOM MY'))));
    if ($displaySiteName === '') {
        $displaySiteName = 'TELECOM MY';
    }
    $displayLogoUrl = $resolveMediaUrl($siteSettings['logo'] ?? ($siteSettings['site_logo'] ?? ($siteSettings['company_logo'] ?? '')));

    $currentUser = auth()->user();
    $mainBalance = (float) ($balance ?? 0);
    if ($currentUser) {
        $rawMain = DB::table('users')->where('id', $currentUser->id)->value('balance');
        if ($rawMain !== null) {
            $mainBalance = (float) $rawMain;
        }
    }

    $rawAvatar = trim((string) ($currentUser->avatar ?? $currentUser->profile_photo_path ?? $currentUser->profile_photo ?? $currentUser->photo ?? $currentUser->image ?? ''));
    $hdrAvatarUrl = $resolveMediaUrl($rawAvatar);

    $canonicalOrder = ['GP', 'RB', 'AT', 'BL', 'TT'];
    $defaultOps = [
        'GP' => ['code' => 'GP', 'name' => 'Grameenphone', 'logo' => '', 'color' => '#0078d4', 'account_type' => 'both', 'service_charge' => 0.0, 'prefixes' => ['017', '013']],
        'RB' => ['code' => 'RB', 'name' => 'Robi',         'logo' => '', 'color' => '#e11d48', 'account_type' => 'both', 'service_charge' => 0.0, 'prefixes' => ['018']],
        'AT' => ['code' => 'AT', 'name' => 'Airtel',       'logo' => '', 'color' => '#dc2626', 'account_type' => 'both', 'service_charge' => 0.0, 'prefixes' => ['016']],
        'BL' => ['code' => 'BL', 'name' => 'Banglalink',   'logo' => '', 'color' => '#f97316', 'account_type' => 'both', 'service_charge' => 0.0, 'prefixes' => ['019', '014']],
        'TT' => ['code' => 'TT', 'name' => 'Teletalk',     'logo' => '', 'color' => '#16a34a', 'account_type' => 'both', 'service_charge' => 0.0, 'prefixes' => ['015']],
    ];

    $detectCanonical = static function (string $codeRaw, string $shortRaw, string $nameRaw): ?string {
        $combined = strtoupper(trim($codeRaw . ' ' . $shortRaw . ' ' . $nameRaw));
        return match (true) {
            preg_match('/\bGP\b|GRAMEEN/i', $combined) === 1 => 'GP',
            preg_match('/\bRB\b|\bROBI\b/i', $combined) === 1 => 'RB',
            preg_match('/\bAT\b|AIRTEL/i', $combined) === 1 => 'AT',
            preg_match('/\bBL\b|BANGLALINK/i', $combined) === 1 => 'BL',
            preg_match('/\bTT\b|TELETALK/i', $combined) === 1 => 'TT',
            default => null,
        };
    };

    $operatorMap = $defaultOps;

    // Query mubkbdto_demo4.operators FIRST (reads logo_path, icon, prefixes JSON, color, service_charge, account_type)
    foreach (['operators', 'telecom_operators', 'mobile_operators', 'telecom'] as $tbl) {
        if (!Schema::hasTable($tbl)) {
            continue;
        }
        try {
            $q = DB::table($tbl);
            if (Schema::hasColumn($tbl, 'sort_order')) {
                $q->orderBy('sort_order', 'asc');
            }
            if (Schema::hasColumn($tbl, 'id')) {
                $q->orderBy('id', 'asc');
            }

            $foundAny = false;
            foreach ($q->get() as $row) {
                $arr = (array) $row;

                // Respect active flags safely
                $isActive = true;
                if (array_key_exists('status', $arr) && $arr['status'] !== null && trim((string) $arr['status']) !== '') {
                    $isActive = in_array(strtolower(trim((string) $arr['status'])), ['1', 'active', 'enabled', 'on', 'true'], true);
                }
                if ($isActive && array_key_exists('is_active', $arr) && $arr['is_active'] !== null) {
                    $isActive = in_array(strtolower(trim((string) $arr['is_active'])), ['1', 'active', 'enabled', 'on', 'true'], true);
                }

                $codeRaw  = (string) ($arr['code'] ?? $arr['operator_code'] ?? $arr['opcode'] ?? '');
                $shortRaw = (string) ($arr['short_code'] ?? $arr['short_name'] ?? '');
                $nameRaw  = (string) ($arr['name'] ?? $arr['operator_name'] ?? $arr['title'] ?? '');

                $canon = $detectCanonical($codeRaw, $shortRaw, $nameRaw);
                if ($canon === null) {
                    continue;
                }
                if (!$isActive) {
                    continue;
                }

                $rawLogo = $arr['logo_path'] ?? $arr['logo'] ?? $arr['icon'] ?? $arr['image'] ?? $arr['photo'] ?? '';
                $logoUrl = $resolveMediaUrl($rawLogo);
                $dbPrefixes = $parsePrefixes($arr['prefixes'] ?? ($arr['prefix'] ?? ''));

                $acctType = strtolower(trim((string) ($arr['account_type'] ?? 'both')));
                if (!in_array($acctType, ['prepaid', 'postpaid', 'both'], true)) {
                    $acctType = 'both';
                }

                $color = trim((string) ($arr['color'] ?? ''));
                if ($color === '' || !preg_match('/^#[0-9a-fA-F]{3,8}$/', $color)) {
                    $color = $defaultOps[$canon]['color'];
                }

                $operatorMap[$canon] = [
                    'code'           => $canon,
                    'name'           => trim($nameRaw) !== '' ? trim($nameRaw) : $defaultOps[$canon]['name'],
                    'logo'           => $logoUrl !== '' ? $logoUrl : $operatorMap[$canon]['logo'],
                    'color'          => $color,
                    'account_type'   => $acctType,
                    'service_charge' => round((float) ($arr['service_charge'] ?? 0), 2),
                    'prefixes'       => !empty($dbPrefixes)
                        ? array_values(array_unique(array_merge($defaultOps[$canon]['prefixes'], $dbPrefixes)))
                        : $defaultOps[$canon]['prefixes'],
                ];
                $foundAny = true;
            }
            if ($foundAny) {
                break;
            }
        } catch (\Throwable $e) {
            // Keep safe defaults on schema mismatch
        }
    }

    // Strict canonical 5-operator order (GP, RB, AT, BL, TT)
    $orderedOperators = [];
    foreach ($canonicalOrder as $c) {
        $orderedOperators[$c] = $operatorMap[$c];
    }
    $operatorMap = $orderedOperators;

    // Detect Auto API vs Manual mode
    $isAutoMode = false;
    if (isset($isManualMode)) {
        $isAutoMode = !$isManualMode;
    } elseif (Schema::hasTable('recharge_apis')) {
        try {
            $aq = DB::table('recharge_apis');
            if (Schema::hasColumn('recharge_apis', 'is_active')) {
                $aq->where('is_active', 1);
            } elseif (Schema::hasColumn('recharge_apis', 'status')) {
                $aq->whereIn(DB::raw('LOWER(status)'), ['active', 'enabled', '1']);
            }
            $isAutoMode = $aq->exists();
        } catch (\Throwable $e) {
            $isAutoMode = false;
        }
    }

    // Load Regular & Drive Offers (Regular -> Main Balance, Drive -> /user/drive-pack)
    $rawOffers = [];
    if (isset($offers) && is_array($offers) && count($offers) > 0) {
        $rawOffers = array_values($offers);
    } else {
        foreach (['regular_offers', 'offers', 'drive_offers', 'packages'] as $offerTbl) {
            if (!Schema::hasTable($offerTbl)) {
                continue;
            }
            try {
                $oq = DB::table($offerTbl);
                if (Schema::hasColumn($offerTbl, 'status')) {
                    $oq->whereIn(DB::raw('LOWER(status)'), ['active', 'enabled', '1']);
                } elseif (Schema::hasColumn($offerTbl, 'is_active')) {
                    $oq->where('is_active', 1);
                }
                foreach ($oq->limit(200)->get() as $row) {
                    $arr = (array) $row;
                    $price = (float) ($arr['price'] ?? $arr['offer_price'] ?? $arr['amount'] ?? 0);
                    if ($price <= 0) {
                        continue;
                    }
                    $rawType = strtolower((string) ($arr['offer_type'] ?? $arr['type'] ?? $arr['category'] ?? (str_contains($offerTbl, 'drive') ? 'drive' : 'regular')));
                    $offerType = str_contains($rawType, 'drive') ? 'drive' : 'regular';
                    $opRaw = (string) ($arr['operator_code'] ?? $arr['operator'] ?? 'ALL');
                    $opCode = $detectCanonical($opRaw, '', $opRaw) ?? 'ALL';

                    $rawOffers[] = [
                        'id'         => (int) ($arr['id'] ?? 0),
                        'table'      => $offerTbl,
                        'type'       => $offerType,
                        'operator'   => $opCode,
                        'price'      => round($price, 2),
                        'title'      => (string) ($arr['title'] ?? $arr['name'] ?? $arr['package_name'] ?? ('৳' . number_format($price, 0) . ' Package')),
                        'validity'   => (string) ($arr['validity'] ?? $arr['duration'] ?? ''),
                        'commission' => round((float) ($arr['commission'] ?? $arr['cashback'] ?? 0), 2),
                    ];
                }
            } catch (\Throwable $e) {
                // Skip unreadable table
            }
        }
    }

    // Recent saved recharge numbers for browser fallback modal
    $savedContacts = [];
    if ($currentUser) {
        foreach (['recharge_requests', 'recharges', 'flexiloads', 'telecom_requests'] as $histTbl) {
            if (!Schema::hasTable($histTbl) || !Schema::hasColumn($histTbl, 'user_id')) {
                continue;
            }
            $numCol = Schema::hasColumn($histTbl, 'phone') ? 'phone'
                : (Schema::hasColumn($histTbl, 'number') ? 'number'
                : (Schema::hasColumn($histTbl, 'mobile') ? 'mobile' : null));
            if (!$numCol) {
                continue;
            }
            try {
                foreach (DB::table($histTbl)->where('user_id', $currentUser->id)->orderByDesc('id')->limit(30)->get() as $r) {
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

    $selectedOp      = strtoupper((string) old('operator', 'GP'));
    if (!isset($operatorMap[$selectedOp])) {
        $selectedOp = 'GP';
    }
    $selectedSimType = strtolower((string) old('sim_type', 'prepaid'));
    $formAction      = Route::has('user.flexiload.store') ? route('user.flexiload.store') : url('/user/flexiload');
    $dashboardUrl    = Route::has('user.dashboard') ? route('user.dashboard') : url('/user/dashboard');
    $historyUrl      = Route::has('user.history') ? route('user.history') : url('/user/history');
    $tallyUrl        = Route::has('user.tally-khata') ? route('user.tally-khata') : url('/user/tally-khata');
    $profileUrl      = Route::has('user.profile') ? route('user.profile') : url('/user/profile');
    $drivePackUrl    = Route::has('user.drive-pack') ? route('user.drive-pack') : url('/user/drive-pack');
    $initOp          = $operatorMap[$selectedOp];
@endphp
<!DOCTYPE html>
<html lang="bn">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, maximum-scale=1, user-scalable=no, viewport-fit=cover">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="theme-color" content="#ffffff">
    <title>Flexiload | {{ $displaySiteName }}</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Hind+Siliguri:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <style>
        :root {
            --brand: #059669;
            --brand-dark: #047857;
            --primary: #1d4ed8;
            --sky: #0ea5e9;
            --ink: #0f172a;
            --muted: #64748b;
            --bg: #f1f5f9;
            --card: #ffffff;
            --border: #e2e8f0;
            --focus-ring: rgba(14, 165, 233, 0.22);
        }

        * { box-sizing: border-box; -webkit-tap-highlight-color: transparent; }

        body {
            font-family: 'Hind Siliguri', 'Segoe UI', system-ui, sans-serif;
            background:
                radial-gradient(circle at 12% 8%, rgba(219, 234, 254, 0.85), transparent 42%),
                radial-gradient(circle at 88% 92%, rgba(224, 231, 255, 0.72), transparent 45%),
                linear-gradient(180deg, #f8fafc 0%, #eef2f6 100%);
            color: var(--ink);
            min-height: 100vh;
            padding-top: calc(68px + env(safe-area-inset-top, 0px));
            padding-bottom: calc(108px + env(safe-area-inset-bottom, 0px));
            margin: 0;
        }

        /* Exact Dashboard / Send Money White Header (auto-hidden inside Android app PersistentPortalHeader) */
        .app-header {
            position: fixed;
            top: 0;
            left: 0;
            right: 0;
            z-index: 1050;
            background: #ffffff;
            border-bottom: 1px solid #e5eaf2;
            padding: calc(10px + env(safe-area-inset-top, 0px)) clamp(12px, 3vw, 24px) 10px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 10px;
            box-shadow: 0 2px 12px rgba(15, 23, 42, 0.05);
        }
        .header-left { display: flex; align-items: center; gap: 10px; flex-shrink: 0; }
        .avatar-ring {
            width: 40px; height: 40px; border-radius: 50%;
            border: 2px solid #0f2b5b; background: #f1f5f9; color: #0f172a;
            display: inline-flex; align-items: center; justify-content: center;
            overflow: hidden; flex-shrink: 0; text-decoration: none;
        }
        .avatar-ring img { width: 100%; height: 100%; object-fit: cover; display: block; }
        .header-brand-center { flex: 1 1 auto; min-width: 0; text-align: center; text-decoration: none; }
        .header-brand {
            font-size: clamp(15px, 4.2vw, 19px);
            font-weight: 800; color: #1d4ed8; letter-spacing: 0.4px;
            text-transform: uppercase; white-space: nowrap; overflow: hidden;
            text-overflow: ellipsis; line-height: 1.2;
        }
        .header-right { display: flex; align-items: center; gap: 8px; flex-shrink: 0; }
        .pro-icon-btn {
            position: relative; width: 38px; height: 38px; border-radius: 50%;
            border: 1px solid #e2e8f0; background: #f8fafc; color: #334155;
            display: inline-flex; align-items: center; justify-content: center;
            text-decoration: none; cursor: pointer;
        }
        .pro-level-btn {
            width: 38px; height: 38px; border-radius: 50%;
            border: 2px solid #1e293b; background: #0f172a; color: #fbbf24;
            display: inline-flex; align-items: center; justify-content: center;
            overflow: hidden; flex-shrink: 0; text-decoration: none;
        }
        .pro-level-btn img { width: 100%; height: 100%; object-fit: cover; border-radius: 50%; display: block; }

        /* Main Container */
        .flx-shell {
            max-width: 550px;
            margin: 8px auto 0;
            padding: 0 14px;
        }

        /* Balance Strip */
        .bal-strip {
            background: linear-gradient(135deg, #090d1e 0%, #172554 55%, #1e3a8a 100%);
            color: #fff;
            border-radius: 20px;
            padding: 13px 15px;
            margin-bottom: 13px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 10px;
            border: 1px solid rgba(147, 197, 253, 0.25);
            box-shadow: 0 12px 24px -10px rgba(15, 23, 42, 0.34);
        }
        .bal-strip-left { display: flex; align-items: center; gap: 10px; min-width: 0; }
        .bal-strip-ico {
            width: 40px; height: 40px; border-radius: 12px; flex-shrink: 0;
            background: rgba(56, 189, 248, 0.2); border: 1px solid rgba(125, 211, 252, 0.35);
            color: #38bdf8; display: grid; place-items: center; font-size: 16px;
        }
        .bal-strip-title-row { display: flex; align-items: center; gap: 6px; flex-wrap: wrap; }
        .bal-strip-title { font-size: 15.5px; font-weight: 800; line-height: 1.2; }
        .mode-pill {
            font-size: 9.5px; font-weight: 800; letter-spacing: 0.4px;
            padding: 2px 7px; border-radius: 999px; text-transform: uppercase;
        }
        .mode-pill.auto { background: rgba(16, 185, 129, 0.22); color: #6ee7b7; border: 1px solid rgba(52, 211, 153, 0.4); }
        .mode-pill.manual { background: rgba(251, 191, 36, 0.22); color: #fde68a; border: 1px solid rgba(251, 191, 36, 0.45); }
        .bal-strip-sub { font-size: 11px; color: #cbd5e1; font-weight: 600; margin-top: 2px; line-height: 1.3; }
        .bal-strip-amt {
            background: rgba(255, 255, 255, 0.13);
            border: 1px solid rgba(255, 255, 255, 0.22);
            padding: 6px 12px; border-radius: 13px; text-align: right; flex-shrink: 0;
        }
        .bal-strip-amt small { display: block; font-size: 9.5px; color: #bae6fd; text-transform: uppercase; font-weight: 800; }
        .bal-strip-amt strong { font-size: 15px; font-weight: 800; color: #fff; white-space: nowrap; }

        /* Main Card */
        .flx-card {
            background: var(--card);
            border: 1px solid rgba(203, 213, 225, 0.85);
            border-radius: 24px;
            padding: 18px 15px 22px;
            box-shadow: 0 16px 36px -14px rgba(15, 23, 42, 0.1);
        }

        .top-num-head {
            display: flex; align-items: center; justify-content: space-between;
            margin-bottom: 10px; gap: 8px;
        }
        .top-num-title { font-size: 15.5px; font-weight: 800; color: var(--ink); }
        .top-meta-pills { display: flex; align-items: center; gap: 6px; min-width: 0; }
        .op-detected-badge {
            font-size: 11px; font-weight: 800; padding: 3px 9px; border-radius: 999px;
            background: #e0f2fe; color: #0369a1; border: 1px solid #bae6fd;
            white-space: nowrap; overflow: hidden; text-overflow: ellipsis; max-width: 165px;
        }
        .top-plus-btn {
            width: 32px; height: 32px; border-radius: 10px; flex-shrink: 0;
            border: 1px solid #a7f3d0; background: #ecfdf5; color: #059669;
            display: grid; place-items: center; font-size: 14px; cursor: pointer;
        }

        /* Row 1: [Live Operator Logo Box] [Number Input] [Green Contact Picker] */
        .num-row-grid { display: flex; align-items: center; gap: 9px; margin-bottom: 11px; }
        .op-logo-slot {
            width: 52px; height: 52px; border-radius: 14px;
            border: 1.5px solid #cbd5e1; background: #ffffff;
            display: flex; align-items: center; justify-content: center;
            flex-shrink: 0; cursor: pointer; overflow: hidden;
            box-shadow: 0 4px 12px rgba(15, 23, 42, 0.06);
            transition: border-color 0.15s ease, transform 0.12s ease;
        }
        .op-logo-slot:active { transform: scale(0.95); }
        .op-logo-slot img { width: 38px; height: 38px; object-fit: contain; display: block; }

        .op-fallback-pill {
            width: 36px; height: 36px; border-radius: 10px;
            display: grid; place-items: center;
            font-size: 11.5px; font-weight: 800; color: #fff;
            letter-spacing: 0.2px;
        }
        .op-mini-fallback {
            width: 20px; height: 20px; border-radius: 6px;
            display: grid; place-items: center;
            font-size: 8.5px; font-weight: 800; color: #fff; flex-shrink: 0;
        }

        .num-input-wrap { flex: 1; position: relative; display: flex; align-items: center; min-width: 0; }
        .num-input-box {
            width: 100%; height: 52px; border: 1.5px solid #cbd5e1; border-radius: 14px;
            background: #ffffff; padding: 0 36px 0 13px;
            font-size: 18.5px; font-weight: 800; letter-spacing: 0.5px; color: var(--ink);
            outline: none; transition: all 0.15s ease;
        }
        .num-input-box::placeholder { color: #94a3b8; font-weight: 600; font-size: 16px; }
        .num-input-box:focus { border-color: var(--sky); box-shadow: 0 0 0 3.5px var(--focus-ring); }
        .num-valid-tick { position: absolute; right: 11px; font-size: 16px; color: #cbd5e1; pointer-events: none; }
        .num-valid-tick.valid { color: var(--brand); }

        .contact-square-btn {
            width: 52px; height: 52px; border-radius: 14px; border: none; flex-shrink: 0;
            background: linear-gradient(135deg, #16a34a 0%, #047857 100%);
            color: #ffffff; display: grid; place-items: center; font-size: 19px;
            cursor: pointer; box-shadow: 0 6px 14px rgba(5, 150, 105, 0.28);
        }
        .contact-square-btn:active { transform: scale(0.95); }

        /* Strictly 5 equal operator chips (GP, RB, AT, BL, TT) — zero clipping */
        .op-strip-grid {
            display: grid;
            grid-template-columns: repeat(5, minmax(0, 1fr));
            gap: 5px;
            margin-bottom: 14px;
        }
        .op-pill-btn {
            display: inline-flex; align-items: center; justify-content: center;
            gap: 4px; padding: 7px 3px; border-radius: 11px;
            border: 1.5px solid #e2e8f0; background: #f8fafc; color: #334155;
            font-size: 11.5px; font-weight: 800; cursor: pointer;
            min-width: 0; white-space: nowrap; transition: all 0.14s ease;
        }
        .op-pill-btn img { width: 19px; height: 19px; object-fit: contain; display: block; flex-shrink: 0; }
        .op-pill-btn.active {
            border-color: #0284c7; background: #e0f2fe; color: #0369a1;
            box-shadow: 0 3px 9px rgba(2, 132, 199, 0.16);
        }

        /* Row 2: Amount Input + Quick Chips */
        .amt-row-grid { display: flex; align-items: center; gap: 8px; margin-bottom: 15px; }
        .amt-inline-box { width: 112px; flex-shrink: 0; }
        .amt-inline-input {
            width: 100%; height: 46px; border: 1.5px solid #cbd5e1; border-radius: 13px;
            background: #ffffff; padding: 0 11px; font-size: 18px; font-weight: 800;
            color: var(--ink); outline: none;
        }
        .amt-inline-input:focus { border-color: var(--sky); box-shadow: 0 0 0 3.5px var(--focus-ring); }
        .sky-chips-scroll {
            display: flex; align-items: center; gap: 6px;
            overflow-x: auto; scrollbar-width: none; padding: 2px 0; flex: 1;
        }
        .sky-chips-scroll::-webkit-scrollbar { display: none; }
        .sky-chip {
            min-width: 44px; height: 44px; padding: 0 10px; border: none; border-radius: 12px;
            background: linear-gradient(135deg, #0ea5e9 0%, #0284c7 100%);
            color: #ffffff; font-size: 14.5px; font-weight: 800; cursor: pointer; flex-shrink: 0;
            box-shadow: 0 4px 10px rgba(2, 132, 199, 0.22);
        }
        .sky-chip.active { background: linear-gradient(135deg, #0f172a 0%, #1e3a8a 100%); }

        /* Matched Offers Box */
        .offer-match-box {
            margin-bottom: 14px; border-radius: 14px; border: 1.5px solid #bae6fd;
            background: #f0f9ff; padding: 10px 12px; display: none;
        }
        .offer-match-box.visible { display: block; }
        .offer-match-head {
            font-size: 12px; font-weight: 800; color: #0369a1;
            margin-bottom: 7px; display: flex; justify-content: space-between; align-items: center;
        }
        .offer-item {
            background: #ffffff; border: 1px solid #e0f2fe; border-radius: 10px;
            padding: 8px 10px; display: flex; align-items: center; justify-content: space-between;
            gap: 8px; margin-bottom: 6px;
        }
        .offer-item:last-child { margin-bottom: 0; }
        .offer-tag { font-size: 10px; font-weight: 800; padding: 2px 7px; border-radius: 999px; display: inline-block; }
        .offer-tag.regular { background: #dcfce7; color: #166534; }
        .offer-tag.drive { background: #fef3c7; color: #92400e; }
        .offer-title { font-size: 12.5px; font-weight: 700; color: #0f172a; }
        .offer-meta { font-size: 11px; color: #64748b; }
        .offer-apply-btn {
            border: none; background: #0284c7; color: #fff; font-size: 11px; font-weight: 700;
            padding: 5px 10px; border-radius: 8px; cursor: pointer; flex-shrink: 0; text-decoration: none;
        }
        .offer-apply-btn.drive { background: #d97706; color: #fff; }
        .selected-offer-chip {
            margin-bottom: 12px; background: #ecfdf5; border: 1px solid #6ee7b7;
            border-radius: 11px; padding: 7px 10px; font-size: 12px; font-weight: 700;
            color: #065f46; display: none; align-items: center; justify-content: space-between; gap: 8px;
        }
        .selected-offer-chip.visible { display: flex; }

        /* SIM Segment */
        .flx-label {
            font-size: 13.5px; font-weight: 800; color: #1e293b;
            margin-bottom: 7px; display: flex; justify-content: space-between; align-items: center;
        }
        .flx-label .req { color: #dc2626; }
        .sim-segment {
            display: grid; grid-template-columns: repeat(3, 1fr); gap: 6px;
            background: #f1f5f9; padding: 5px; border-radius: 13px;
            border: 1px solid #e2e8f0; margin-bottom: 14px;
        }
        .sim-opt {
            border: none; background: transparent; padding: 9px 6px; border-radius: 9px;
            font-size: 13.5px; font-weight: 800; color: #475569; cursor: pointer;
        }
        .sim-opt.active { background: #ffffff; color: var(--brand-dark); box-shadow: 0 2px 8px rgba(15, 23, 42, 0.08); }
        .sim-opt:disabled { opacity: 0.42; cursor: not-allowed; }

        /* PIN Input */
        .pin-shell {
            display: flex; align-items: center; border: 1.5px solid #cbd5e1;
            border-radius: 13px; background: #ffffff; overflow: hidden; margin-bottom: 14px;
        }
        .pin-shell:focus-within { border-color: var(--sky); box-shadow: 0 0 0 3.5px var(--focus-ring); }
        .pin-shell .icon-box { padding: 0 13px; color: #475569; font-size: 15px; }
        .pin-shell input { border: none; background: transparent; width: 100%; padding: 12px 8px 12px 0; font-size: 16px; font-weight: 700; outline: none; }
        .pin-toggle { border: none; background: transparent; color: #64748b; padding: 0 14px; cursor: pointer; font-size: 15px; }

        /* Summary Strip */
        .flx-summary {
            background: #f8fafc; border: 1px dashed #cbd5e1; border-radius: 13px;
            padding: 10px 13px; margin-bottom: 14px; font-size: 12.5px; color: #475569;
        }
        .flx-summary-row { display: flex; justify-content: space-between; align-items: center; gap: 8px; }
        .flx-summary-row + .flx-summary-row { margin-top: 4px; }
        .flx-summary strong { color: var(--ink); }

        .btn-submit {
            width: 100%; border: none; border-radius: 14px; padding: 14px 18px;
            font-size: 16px; font-weight: 800; color: #ffffff;
            background: linear-gradient(135deg, #059669 0%, #047857 100%);
            box-shadow: 0 8px 20px rgba(5, 150, 105, 0.28);
            display: inline-flex; align-items: center; justify-content: center; gap: 8px;
            cursor: pointer;
        }
        .btn-submit:disabled { opacity: 0.72; cursor: not-allowed; }

        .bottom-status-box {
            margin-top: 13px; border-radius: 13px; padding: 11px 13px;
            font-size: 13px; font-weight: 700; display: flex; align-items: flex-start; gap: 8px;
        }
        .bottom-status-box.success { background: #ecfdf5; border: 1.5px solid #6ee7b7; color: #065f46; }
        .bottom-status-box.danger { background: #fef2f2; border: 1.5px solid #fca5a5; color: #991b1b; }

        /* Fixed Bottom Navigation */
        .pro-bottom-nav {
            position: fixed; bottom: calc(10px + env(safe-area-inset-bottom, 0px));
            left: 12px; right: 12px; max-width: 550px; margin: 0 auto; z-index: 1040;
            background: rgba(9, 13, 30, 0.97); backdrop-filter: blur(16px);
            border: 1px solid rgba(147, 197, 253, 0.25); border-radius: 22px;
            padding: 7px 8px; display: grid; grid-template-columns: repeat(5, 1fr); gap: 4px;
            box-shadow: 0 16px 36px rgba(11, 19, 64, 0.4);
        }
        .bnav-item {
            display: flex; flex-direction: column; align-items: center; justify-content: center;
            gap: 3px; padding: 6px 4px; border-radius: 15px; text-decoration: none;
            color: #cbd5e1; font-size: 11px; font-weight: 700;
        }
        .bnav-item i { font-size: 16px; }
        .bnav-item.active {
            background: linear-gradient(135deg, #2563eb 0%, #0ea5e9 100%);
            color: #ffffff; font-weight: 800;
        }

        .contact-item-btn {
            width: 100%; border: 1px solid #e2e8f0; background: #f8fafc;
            border-radius: 12px; padding: 10px 12px;
            display: flex; align-items: center; justify-content: space-between;
            margin-bottom: 8px; text-align: left; cursor: pointer;
        }
    </style>
</head>
<body>

    <!-- Exact Dashboard / Send Money White Header (auto-hidden inside Android app) -->
    <header class="app-header" id="persistentAppHeader">
        <div class="header-left">
            <a href="{{ $profileUrl }}" class="avatar-ring" title="Profile" aria-label="Profile">
                @if($hdrAvatarUrl !== '')
                    <img src="{{ $hdrAvatarUrl }}" alt="Profile" onerror="this.style.display='none'; if(this.nextElementSibling) this.nextElementSibling.style.display='block';">
                    <svg width="21" height="21" viewBox="0 0 24 24" fill="currentColor" style="display:none;"><path d="M12 12a4.5 4.5 0 1 0-4.5-4.5A4.5 4.5 0 0 0 12 12Zm0 2c-4.4 0-8 2.2-8 5v1h16v-1c0-2.8-3.6-5-8-5Z"/></svg>
                @else
                    <svg width="21" height="21" viewBox="0 0 24 24" fill="currentColor"><path d="M12 12a4.5 4.5 0 1 0-4.5-4.5A4.5 4.5 0 0 0 12 12Zm0 2c-4.4 0-8 2.2-8 5v1h16v-1c0-2.8-3.6-5-8-5Z"/></svg>
                @endif
            </a>
        </div>

        <a href="{{ $dashboardUrl }}" class="header-brand-center">
            <div class="header-brand">{{ $displaySiteName }}</div>
        </a>

        <div class="header-right">
            <a href="{{ $dashboardUrl }}" class="pro-icon-btn" title="Notifications" aria-label="Notifications">
                <svg width="19" height="19" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 11.5a8.38 8.38 0 0 1-.9 3.8 8.5 8.5 0 0 1-7.6 4.7 8.38 8.38 0 0 1-3.8-.9L3 21l1.9-5.7a8.38 8.38 0 0 1-.9-3.8 8.5 8.5 0 0 1 4.7-7.6 8.38 8.38 0 0 1 3.8-.9h.5a8.48 8.48 0 0 1 8 8v.5z"/></svg>
            </a>
            <a href="{{ $dashboardUrl }}" class="pro-level-btn" title="{{ $displaySiteName }}" aria-label="{{ $displaySiteName }}">
                @if($displayLogoUrl !== '')
                    <img src="{{ $displayLogoUrl }}" alt="{{ $displaySiteName }}" onerror="this.style.display='none'; if(this.nextElementSibling) this.nextElementSibling.style.display='block';">
                    <svg width="17" height="17" viewBox="0 0 24 24" fill="currentColor" style="display:none;"><path d="M5 16L3 5l5.5 5L12 4l3.5 6L21 5l-2 11H5zm14 3c0 .6-.4 1-1 1H6c-.6 0-1-.4-1-1v-1h14v1z"/></svg>
                @else
                    <svg width="17" height="17" viewBox="0 0 24 24" fill="currentColor"><path d="M5 16L3 5l5.5 5L12 4l3.5 6L21 5l-2 11H5zm14 3c0 .6-.4 1-1 1H6c-.6 0-1-.4-1-1v-1h14v1z"/></svg>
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
                    <div class="bal-strip-title-row">
                        <span class="bal-strip-title">Flexiload</span>
                        <span class="mode-pill {{ $isAutoMode ? 'auto' : 'manual' }}">{{ $isAutoMode ? 'AUTO API' : 'MANUAL' }}</span>
                    </div>
                    <div class="bal-strip-sub">রিচার্জ ও রেগুলার অফার → Main Balance থেকে কাটবে</div>
                </div>
            </div>
            <div class="bal-strip-amt">
                <small>Main Balance</small>
                <strong>৳{{ number_format($mainBalance, 2) }}</strong>
            </div>
        </div>

        <div class="flx-card">
            <form method="POST" action="{{ $formAction }}" id="flexiloadForm" autocomplete="off">
                @csrf
                <input type="hidden" name="operator" id="operatorCodeInput" value="{{ $selectedOp }}">
                <input type="hidden" name="sim_type" id="simTypeInput" value="{{ $selectedSimType }}">
                <input type="hidden" name="offer_id" id="offerIdInput" value="">
                <input type="hidden" name="offer_table" id="offerTableInput" value="">
                <input type="hidden" name="offer_type" id="offerTypeInput" value="">
                <input type="hidden" name="offer_title" id="offerTitleInput" value="">

                <div class="top-num-head">
                    <span class="top-num-title">Mobile number</span>
                    <div class="top-meta-pills">
                        <span class="op-detected-badge" id="opDetectedBadge">{{ $initOp['name'] }} ({{ $selectedOp }})</span>
                        <button type="button" class="top-plus-btn" onclick="openPhoneContacts(true)" title="নতুন নম্বর সেভ করুন">
                            <i class="fa-solid fa-plus"></i>
                        </button>
                    </div>
                </div>

                <!-- Row 1: [Live Real Operator Logo Box] [Number Input] [Green Contact Picker] -->
                <div class="num-row-grid">
                    <div class="op-logo-slot" id="liveOpLogoSlot" onclick="cycleOperator()" title="অপারেটর পরিবর্তন করুন">
                        @if(!empty($initOp['logo']))
                            <img src="{{ $initOp['logo'] }}" alt="{{ $initOp['name'] }}" onerror="this.style.display='none'; if(this.nextElementSibling) this.nextElementSibling.style.display='grid';">
                            <span class="op-fallback-pill" style="display:none; background:{{ $initOp['color'] }};">{{ $selectedOp }}</span>
                        @else
                            <span class="op-fallback-pill" style="background:{{ $initOp['color'] }};">{{ $selectedOp }}</span>
                        @endif
                    </div>

                    <div class="num-input-wrap">
                        <input type="tel"
                               inputmode="numeric"
                               name="number"
                               id="mobileNum"
                               value="{{ old('number') }}"
                               class="num-input-box"
                               placeholder="017XXXXXXXX"
                               maxlength="11"
                               pattern="01[3-9][0-9]{8}"
                               required>
                        <i class="fa-solid fa-circle-check num-valid-tick" id="phoneStatus"></i>
                    </div>

                    <button type="button" class="contact-square-btn" onclick="openPhoneContacts(false)" title="কন্ট্যাক্ট থেকে নম্বর নিন">
                        <i class="fa-solid fa-address-book"></i>
                    </button>
                </div>

                <!-- Strictly 5 Equal Operator Chips (GP, RB, AT, BL, TT) -->
                <div class="op-strip-grid" id="opQuickStrip">
                    @foreach($operatorMap as $opCode => $opItem)
                        <button type="button"
                                class="op-pill-btn {{ $selectedOp === $opCode ? 'active' : '' }}"
                                data-code="{{ $opCode }}"
                                onclick="selectOperatorByCode('{{ $opCode }}', true)">
                            @if(!empty($opItem['logo']))
                                <img src="{{ $opItem['logo'] }}" alt="{{ $opItem['name'] }}" onerror="this.style.display='none'; if(this.nextElementSibling) this.nextElementSibling.style.display='grid';">
                                <span class="op-mini-fallback" style="display:none; background:{{ $opItem['color'] }};">{{ $opCode }}</span>
                            @else
                                <span class="op-mini-fallback" style="background:{{ $opItem['color'] }};">{{ $opCode }}</span>
                            @endif
                            <span>{{ $opCode }}</span>
                        </button>
                    @endforeach
                </div>

                <!-- Row 2: Amount Input + Quick Preset Chips -->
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
                                    class="sky-chip {{ (string) old('amount') === (string) $preset ? 'active' : '' }}"
                                    data-amt="{{ $preset }}"
                                    onclick="setAmt(this, {{ $preset }})">
                                {{ $preset }}
                            </button>
                        @endforeach
                    </div>
                </div>

                <!-- Selected Regular Offer Pill -->
                <div class="selected-offer-chip" id="selectedOfferChip">
                    <span id="selectedOfferText">Regular Offer সিলেক্টেড</span>
                    <button type="button" class="btn-close btn-close-sm" aria-label="Clear offer" onclick="clearSelectedOffer()"></button>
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
                    <input type="password" inputmode="numeric" name="pin" id="pinInput" maxlength="6" placeholder="আপনার ৪–৬ সংখ্যার PIN লিখুন" required>
                    <button type="button" class="pin-toggle" onclick="togglePin()">
                        <i class="fa-regular fa-eye" id="pinEye"></i>
                    </button>
                </div>

                <!-- Live Summary Strip -->
                <div class="flx-summary">
                    <div class="flx-summary-row">
                        <span><i class="fa-solid fa-route text-success me-1"></i>চ্যানেল: <strong id="sumOp">{{ $selectedOp }} ({{ strtoupper($selectedSimType) }})</strong></span>
                        <span>ওয়ালেট: <strong class="text-success">Main Balance</strong></span>
                    </div>
                    <div class="flx-summary-row">
                        <span>সার্ভিস চার্জ: <strong id="sumCharge">৳0.00</strong></span>
                        <span>মোট কাটবে: <strong id="sumAmt">৳0.00</strong></span>
                    </div>
                </div>

                <button type="submit" class="btn-submit" id="submitBtn">
                    <i class="fa-solid fa-paper-plane"></i>
                    <span>{{ $isAutoMode ? 'Send Automatic Recharge' : 'Send Recharge Request' }}</span>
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

    <!-- Bottom Navigation -->
    <nav class="pro-bottom-nav" aria-label="Main navigation">
        <a href="{{ $dashboardUrl }}" class="bnav-item"><i class="fa-solid fa-house"></i><span>Home</span></a>
        <a href="{{ $tallyUrl }}" class="bnav-item"><i class="fa-solid fa-book-open"></i><span>টালিখাতা</span></a>
        <a href="{{ url()->current() }}" class="bnav-item active" aria-current="page"><i class="fa-solid fa-bolt"></i><span>Flexiload</span></a>
        <a href="{{ $historyUrl }}" class="bnav-item"><i class="fa-solid fa-clock-rotate-left"></i><span>History</span></a>
        <a href="{{ $profileUrl }}" class="bnav-item"><i class="fa-solid fa-user"></i><span>Profile</span></a>
    </nav>

    <!-- Browser Fallback Contact Modal -->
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
        const drivePackUrl = @json($drivePackUrl);
        const isAutoMode = @json($isAutoMode);

        // Complete BD 3-digit prefix -> operator map (DB prefixes merged below)
        const opPrefixMap = {
            '017': 'GP',
            '013': 'GP',
            '018': 'RB',
            '016': 'AT',
            '019': 'BL',
            '014': 'BL',
            '015': 'TT'
        };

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
        let lastRenderedOp = null;

        function escapeHtml(str) {
            return String(str || '')
                .replace(/&/g, '&amp;').replace(/</g, '&lt;')
                .replace(/>/g, '&gt;').replace(/"/g, '&quot;');
        }

        function normalizeBdPhone(raw) {
            let digits = String(raw || '').replace(/\D/g, '');
            if (digits.startsWith('88001') && digits.length >= 14) {
                digits = digits.slice(3);
            } else if (digits.startsWith('880') && digits.length > 11) {
                digits = '0' + digits.slice(3);
            }
            return digits.slice(0, 11);
        }

        function resolveOperatorCode(code) {
            const upper = String(code || 'GP').toUpperCase();
            if (operatorMap[upper]) return upper;
            const aliases = { GRAMEENPHONE: 'GP', GRAMEEN: 'GP', ROBI: 'RB', AIRTEL: 'AT', BANGLALINK: 'BL', TELETALK: 'TT' };
            if (aliases[upper] && operatorMap[aliases[upper]]) return aliases[upper];
            return Object.keys(operatorMap)[0] || 'GP';
        }

        function updateSimAvailability(opCode) {
            const opData = operatorMap[opCode] || {};
            const acct = String(opData.account_type || 'both').toLowerCase();
            const allowedPre = (acct === 'prepaid' || acct === 'both');
            const allowedPost = (acct === 'postpaid' || acct === 'both');
            const allowedSkitto = (opCode === 'GP' && allowedPre);

            const rules = { prepaid: allowedPre, postpaid: allowedPost, skitto: allowedSkitto };
            const simInput = document.getElementById('simTypeInput');
            let currentSim = (simInput?.value || 'prepaid').toLowerCase();

            document.querySelectorAll('.sim-opt').forEach(btn => {
                const sim = btn.getAttribute('data-sim');
                const ok = !!rules[sim];
                btn.disabled = !ok;
                if (!ok) btn.classList.remove('active');
            });

            if (!rules[currentSim]) {
                currentSim = allowedPre ? 'prepaid' : 'postpaid';
                if (simInput) simInput.value = currentSim;
            }
            document.querySelectorAll('.sim-opt').forEach(btn => {
                btn.classList.toggle('active', btn.getAttribute('data-sim') === currentSim);
            });
        }

        function selectOperatorByCode(code, isManual = false) {
            const targetCode = resolveOperatorCode(code);
            if (isManual) {
                manualOverrideCode = targetCode;
            }
            const opData = operatorMap[targetCode] || { code: targetCode, name: targetCode, logo: '', color: '#1d4ed8', service_charge: 0 };

            const hiddenInput = document.getElementById('operatorCodeInput');
            if (hiddenInput) hiddenInput.value = targetCode;

            // Update main left real-logo slot cleanly
            const slot = document.getElementById('liveOpLogoSlot');
            if (slot && lastRenderedOp !== targetCode) {
                lastRenderedOp = targetCode;
                if (opData.logo) {
                    slot.innerHTML =
                        `<img src="${escapeHtml(opData.logo)}" alt="${escapeHtml(opData.name)}" onerror="this.style.display='none'; if(this.nextElementSibling) this.nextElementSibling.style.display='grid';">` +
                        `<span class="op-fallback-pill" style="display:none; background:${escapeHtml(opData.color || '#1d4ed8')};">${escapeHtml(targetCode)}</span>`;
                } else {
                    slot.innerHTML = `<span class="op-fallback-pill" style="background:${escapeHtml(opData.color || '#1d4ed8')};">${escapeHtml(targetCode)}</span>`;
                }
            }

            const nameLbl = document.getElementById('opNameLabel');
            if (nameLbl) nameLbl.textContent = opData.name;
            const detBadge = document.getElementById('opDetectedBadge');
            if (detBadge) detBadge.textContent = `${opData.name} (${targetCode})`;

            document.querySelectorAll('.op-pill-btn').forEach(btn => {
                btn.classList.toggle('active', btn.getAttribute('data-code') === targetCode);
            });

            updateSimAvailability(targetCode);
            renderMatchedOffers();
            refreshSummary();
        }

        function cycleOperator() {
            const keys = Object.keys(operatorMap);
            if (!keys.length) return;
            const current = (document.getElementById('operatorCodeInput')?.value || keys[0]).toUpperCase();
            selectOperatorByCode(keys[(keys.indexOf(current) + 1) % keys.length], true);
        }

        function refreshSummary() {
            const op = (document.getElementById('operatorCodeInput')?.value || 'GP').toUpperCase();
            const sim = (document.getElementById('simTypeInput')?.value || 'prepaid').toUpperCase();
            const charge = Number(operatorMap[op]?.service_charge || 0);
            const rawAmt = parseFloat(document.getElementById('amountInput')?.value || '0');
            const total = Number.isFinite(rawAmt) && rawAmt > 0 ? (rawAmt + charge) : 0;

            const sumOp = document.getElementById('sumOp');
            const sumCharge = document.getElementById('sumCharge');
            const sumAmt = document.getElementById('sumAmt');
            if (sumOp) sumOp.textContent = `${op} (${sim})`;
            if (sumCharge) sumCharge.textContent = '৳' + charge.toFixed(2);
            if (sumAmt) sumAmt.textContent = '৳' + total.toFixed(2);
        }

        function pickSim(btn) {
            if (btn.disabled) return;
            document.querySelectorAll('.sim-opt').forEach(b => b.classList.remove('active'));
            btn.classList.add('active');
            document.getElementById('simTypeInput').value = btn.getAttribute('data-sim');
            refreshSummary();
        }

        function clearSelectedOffer() {
            document.getElementById('offerIdInput').value = '';
            document.getElementById('offerTableInput').value = '';
            document.getElementById('offerTypeInput').value = '';
            document.getElementById('offerTitleInput').value = '';
            document.getElementById('selectedOfferChip')?.classList.remove('visible');
        }

        function applyRegularOffer(id, table, title, price) {
            document.getElementById('amountInput').value = price;
            document.getElementById('offerIdInput').value = id || '';
            document.getElementById('offerTableInput').value = table || '';
            document.getElementById('offerTypeInput').value = 'regular';
            document.getElementById('offerTitleInput').value = title || '';

            const chip = document.getElementById('selectedOfferChip');
            const txt = document.getElementById('selectedOfferText');
            if (chip && txt) {
                txt.textContent = `Regular Offer: ${title} (Main Balance থেকে কাটবে)`;
                chip.classList.add('visible');
            }
            document.querySelectorAll('.sky-chip').forEach(c => {
                c.classList.toggle('active', parseFloat(c.getAttribute('data-amt')) === parseFloat(price));
            });
            refreshSummary();
        }

        function setAmt(btn, val) {
            clearSelectedOffer();
            document.getElementById('amountInput').value = val;
            document.querySelectorAll('.sky-chip').forEach(c => c.classList.remove('active'));
            if (btn) btn.classList.add('active');
            renderMatchedOffers();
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
            listEl.innerHTML = matched.map((off, idx) => {
                const isDrive = off.type === 'drive';
                const tagLabel = isDrive ? 'Drive Offer' : 'Regular Offer';
                const tagClass = isDrive ? 'drive' : 'regular';
                const metaParts = [];
                if (off.validity) metaParts.push(off.validity);
                if (parseFloat(off.commission) > 0) metaParts.push('কমিশন ৳' + Number(off.commission).toFixed(2));
                const actionHtml = isDrive
                    ? `<a class="offer-apply-btn drive" href="${escapeHtml(drivePackUrl)}">Drive পেইজ</a>`
                    : `<button type="button" class="offer-apply-btn" data-off-idx="${idx}" onclick="onOfferPickClick(${idx})">৳${Number(off.price).toFixed(0)} নিন</button>`;
                return `
                    <div class="offer-item">
                        <div>
                            <span class="offer-tag ${tagClass}">${tagLabel}</span>
                            <div class="offer-title">${escapeHtml(off.title)}</div>
                            <div class="offer-meta">${escapeHtml(metaParts.join(' • ') || ('৳' + Number(off.price).toFixed(2)))}</div>
                        </div>
                        ${actionHtml}
                    </div>
                `;
            }).join('');

            window.__MATCHED_FLEXI_OFFERS__ = matched;
            box.classList.add('visible');
        }

        function onOfferPickClick(idx) {
            const off = (window.__MATCHED_FLEXI_OFFERS__ || [])[idx];
            if (!off || off.type === 'drive') return;
            applyRegularOffer(off.id || '', off.table || '', off.title || '', Number(off.price));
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
            phoneStatusEl?.classList.toggle('valid', /^01[3-9]\d{8}$/.test(digits));

            if (digits.length < 3) {
                manualOverrideCode = null;
            }

            const prefix = digits.slice(0, 3);
            if (prefix.length === 3 && opPrefixMap[prefix]) {
                // Always auto-select operator & real logo immediately on 3-digit prefix
                manualOverrideCode = null;
                selectOperatorByCode(opPrefixMap[prefix], false);
            } else if (manualOverrideCode) {
                selectOperatorByCode(manualOverrideCode, false);
            } else {
                selectOperatorByCode(document.getElementById('operatorCodeInput')?.value || 'GP', false);
            }
            refreshSummary();
        }

        // Native Android Contact Picker integration (v3.9+)
        window.__onNativeContactPicked = function (rawNumber) {
            const clean = normalizeBdPhone(rawNumber);
            if (mobileEl && clean) {
                mobileEl.value = clean;
                syncMobileState();
            }
        };
        window.addEventListener('mubk:contact-picked', function (ev) {
            const num = ev && ev.detail ? ev.detail.number : '';
            if (num) window.__onNativeContactPicked(num);
        });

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
                container.innerHTML = '<div class="text-center text-muted py-3 small">কোনো কন্ট্যাক্ট পাওয়া যায়নি।</div>';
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
            if (!forceModal && window.MubkApp && typeof window.MubkApp.pickContact === 'function') {
                try {
                    window.MubkApp.pickContact();
                    return;
                } catch (e) {}
            }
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

        ['input', 'keyup', 'change', 'paste'].forEach(evt => {
            mobileEl?.addEventListener(evt, function () {
                setTimeout(syncMobileState, evt === 'paste' ? 10 : 0);
            });
        });

        document.getElementById('pinInput')?.addEventListener('input', function () {
            this.value = this.value.replace(/\D/g, '').slice(0, 6);
        });

        document.getElementById('amountInput')?.addEventListener('input', function () {
            clearSelectedOffer();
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
                    txt.textContent = 'সঠিক ১১ ডিজিটের মোবাইল নম্বর দিন (যেমন: 017XXXXXXXX)।';
                }
                return;
            }
            const btn = document.getElementById('submitBtn');
            if (btn) {
                btn.disabled = true;
                btn.innerHTML = '<i class="fa-solid fa-spinner fa-spin"></i><span>Processing...</span>';
            }
        });

        window.addEventListener('pageshow', function () {
            const btn = document.getElementById('submitBtn');
            if (btn) {
                btn.disabled = false;
                btn.innerHTML = '<i class="fa-solid fa-paper-plane"></i><span>' +
                    (isAutoMode ? 'Send Automatic Recharge' : 'Send Recharge Request') + '</span>';
            }
        });

        // Initial render
        syncMobileState();
        renderMatchedOffers();
        refreshSummary();
    </script>
</body>
</html>