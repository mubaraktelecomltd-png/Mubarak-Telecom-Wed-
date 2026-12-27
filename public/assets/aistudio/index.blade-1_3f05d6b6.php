<!DOCTYPE html>
<html lang="bn">
<head>
    @php
        $siteName = trim((string) config('app.name', ''));
        try {
            if (\Illuminate\Support\Facades\Schema::hasTable('site_settings')) {
                $dbSite = \Illuminate\Support\Facades\DB::table('site_settings')->first();
                if ($dbSite) {
                    $candidate = trim((string) ($dbSite->site_name ?? $dbSite->app_name ?? $dbSite->brand_name ?? ''));
                    if ($candidate !== '') {
                        $siteName = $candidate;
                    }
                }
            }
            if (($siteName === '' || strcasecmp($siteName, 'laravel') === 0 || strcasecmp($siteName, 'telecom server pro') === 0)
                && \Illuminate\Support\Facades\Schema::hasTable('general_settings')) {
                $dbGen = \Illuminate\Support\Facades\DB::table('general_settings')->first();
                if ($dbGen) {
                    $candidate = trim((string) ($dbGen->site_name ?? $dbGen->app_name ?? $dbGen->brand_name ?? ''));
                    if ($candidate !== '') {
                        $siteName = $candidate;
                    }
                }
            }
        } catch (\Throwable $e) {
            // Keep configured app name if settings table is unavailable.
        }
        if ($siteName === '' || strcasecmp($siteName, 'laravel') === 0) {
            $siteName = 'Drive Pack';
        }

        $driveIndexUrl = \Illuminate\Support\Facades\Route::has('user.drive-pack')
            ? route('user.drive-pack')
            : (\Illuminate\Support\Facades\Route::has('drive-pack') ? route('drive-pack') : url('/user/drive-pack'));

        $driveStoreUrl = \Illuminate\Support\Facades\Route::has('user.drive-pack.store')
            ? route('user.drive-pack.store')
            : (\Illuminate\Support\Facades\Route::has('drive-pack.store') ? route('drive-pack.store') : url('/user/drive-pack'));

        $dashboardUrl = \Illuminate\Support\Facades\Route::has('user.dashboard')
            ? route('user.dashboard')
            : (\Illuminate\Support\Facades\Route::has('dashboard') ? route('dashboard') : url('/dashboard'));

        $historyUrl = \Illuminate\Support\Facades\Route::has('user.history')
            ? route('user.history')
            : (\Illuminate\Support\Facades\Route::has('history') ? route('history') : url('/user/history'));

        $addMoneyUrl = \Illuminate\Support\Facades\Route::has('user.add-money')
            ? route('user.add-money')
            : (\Illuminate\Support\Facades\Route::has('add-money') ? route('add-money') : url('/user/add-money'));

        $resolveLogoUrl = function ($rawLogo) {
            $logo = trim((string) ($rawLogo ?? ''));
            if ($logo === '') {
                return null;
            }
            if (\Illuminate\Support\Str::startsWith($logo, ['http://', 'https://', '//'])) {
                return $logo;
            }
            $clean = ltrim($logo, '/');
            if (file_exists(public_path($clean))) {
                return asset($clean);
            }
            if (!\Illuminate\Support\Str::startsWith($clean, 'storage/') && file_exists(public_path('storage/' . $clean))) {
                return asset('storage/' . $clean);
            }
            return asset($clean);
        };

        $isRowActive = function (array $row): bool {
            if (array_key_exists('is_active', $row)) {
                return filter_var($row['is_active'], FILTER_VALIDATE_BOOLEAN);
            }
            if (array_key_exists('status', $row)) {
                return in_array(strtolower(trim((string) $row['status'])), ['active', 'enabled', '1', 'approved', 'live'], true);
            }
            return true;
        };

        // Prefer operators prepared by DrivePackController; fallback to DB if absent.
        $operatorsList = collect();
        if (isset($operators) && is_iterable($operators) && count($operators) > 0) {
            $operatorsList = collect($operators)->map(function ($op) use ($resolveLogoUrl) {
                $arr = is_array($op) ? $op : (array) $op;
                $code = strtoupper(trim((string) ($arr['code'] ?? $arr['name'] ?? '')));
                $name = trim((string) ($arr['name'] ?? $code));
                $logo = $resolveLogoUrl($arr['logo'] ?? $arr['logo_path'] ?? $arr['logo_url'] ?? $arr['icon'] ?? $arr['image'] ?? null);
                return [
                    'id'    => isset($arr['id']) && is_numeric($arr['id']) ? (int) $arr['id'] : null,
                    'code'  => $code,
                    'name'  => $name !== '' ? $name : $code,
                    'logo'  => $logo,
                    'count' => (int) ($arr['count'] ?? 0),
                ];
            })->filter(fn ($item) => $item['code'] !== '')->values();
        } elseif (\Illuminate\Support\Facades\Schema::hasTable('operators')) {
            $dbOps = \Illuminate\Support\Facades\DB::table('operators');
            if (\Illuminate\Support\Facades\Schema::hasColumn('operators', 'sort_order')) {
                $dbOps->orderBy('sort_order');
            } elseif (\Illuminate\Support\Facades\Schema::hasColumn('operators', 'id')) {
                $dbOps->orderBy('id');
            }
            $operatorsList = $dbOps->get()->map(function ($row) use ($resolveLogoUrl, $isRowActive) {
                $arr = (array) $row;
                if (!$isRowActive($arr)) {
                    return null;
                }
                $code = strtoupper(trim((string) ($arr['code'] ?? $arr['short_name'] ?? $arr['slug'] ?? $arr['name'] ?? $arr['id'])));
                $name = trim((string) ($arr['name'] ?? $arr['title'] ?? $arr['operator_name'] ?? $code));
                $logo = $resolveLogoUrl($arr['logo_path'] ?? $arr['logo'] ?? $arr['logo_url'] ?? $arr['icon'] ?? $arr['image'] ?? null);
                return [
                    'id'    => isset($arr['id']) && is_numeric($arr['id']) ? (int) $arr['id'] : null,
                    'code'  => $code,
                    'name'  => $name !== '' ? $name : $code,
                    'logo'  => $logo,
                    'count' => 0,
                ];
            })->filter(fn ($item) => $item !== null && $item['code'] !== '')->values();
        }

        $requestedOpRaw = trim((string) ($selectedOperator ?? request()->query('operator', '')));
        $selectedOpMeta = $operatorsList->first(function ($op) use ($requestedOpRaw) {
            if ($requestedOpRaw === '') {
                return false;
            }
            $reqUpper = strtoupper($requestedOpRaw);
            return strtoupper($op['code']) === $reqUpper
                || strtoupper($op['name']) === $reqUpper
                || ($op['id'] !== null && (string) $op['id'] === $requestedOpRaw);
        });

        $hasSelectedOp = $selectedOpMeta !== null;
        $activeOpCode  = $hasSelectedOp ? $selectedOpMeta['code'] : '';
        $activeOpLabel = $hasSelectedOp ? $selectedOpMeta['name'] : '';
        $activeOpLogo  = $hasSelectedOp ? $selectedOpMeta['logo'] : null;

        // Strictly use controller-filtered active offers when passed.
        $opIdToCode = $operatorsList->pluck('code', 'id')->filter();
        $rawOffers = collect();
        if (isset($offers)) {
            $rawOffers = collect($offers)->map(fn ($o) => is_array($o) ? $o : (array) $o);
        } elseif ($hasSelectedOp && \Illuminate\Support\Facades\Schema::hasTable('drive_packages')) {
            $qBuilder = \Illuminate\Support\Facades\DB::table('drive_packages');
            if (\Illuminate\Support\Facades\Schema::hasColumn('drive_packages', 'deleted_at')) {
                $qBuilder->whereNull('deleted_at');
            }
            $rawOffers = $qBuilder->get()
                ->map(fn ($r) => (array) $r)
                ->filter(fn ($r) => $isRowActive($r));
        }

        $filteredOffers = $hasSelectedOp
            ? $rawOffers->map(function ($arr) use ($opIdToCode) {
                $opId = isset($arr['operator_id']) && is_numeric($arr['operator_id']) ? (int) $arr['operator_id'] : null;
                $opCode = strtoupper(trim((string) ($arr['operator_code'] ?? $arr['operator'] ?? '')));
                if ($opCode === '' && $opId !== null && isset($opIdToCode[$opId])) {
                    $opCode = strtoupper((string) $opIdToCode[$opId]);
                }

                $title    = trim((string) ($arr['title'] ?? $arr['name'] ?? $arr['pack_name'] ?? 'Drive Pack'));
                $desc     = trim((string) ($arr['description'] ?? $arr['details'] ?? $arr['note'] ?? ''));
                $validity = trim((string) ($arr['validity'] ?? $arr['duration'] ?? $arr['days'] ?? '30 Days'));

                $buyPrice = 0.0;
                foreach (['buy_price', 'offer_price', 'reseller_price', 'dealer_price', 'sell_price', 'price', 'amount'] as $pk) {
                    if (isset($arr[$pk]) && $arr[$pk] !== '' && is_numeric($arr[$pk]) && (float) $arr[$pk] > 0) {
                        $buyPrice = round((float) $arr[$pk], 2);
                        break;
                    }
                }
                $regularPrice = 0.0;
                foreach (['regular_price', 'mrp', 'face_value', 'price', 'amount'] as $rk) {
                    if (isset($arr[$rk]) && $arr[$rk] !== '' && is_numeric($arr[$rk]) && (float) $arr[$rk] > 0) {
                        $regularPrice = round((float) $arr[$rk], 2);
                        break;
                    }
                }
                if ($regularPrice < $buyPrice) {
                    $regularPrice = $buyPrice;
                }

                $commission = (float) ($arr['commission'] ?? $arr['cashback'] ?? 0);
                $discount   = isset($arr['discount']) && is_numeric($arr['discount']) && (float) $arr['discount'] > 0
                    ? round((float) $arr['discount'], 2)
                    : max(0.0, round($regularPrice - $buyPrice, 2));
                $displaySaving = $discount > 0 ? $discount : $commission;

                $rawCat = strtoupper(trim((string) ($arr['category'] ?? $arr['pack_type'] ?? $arr['type'] ?? '')));
                $haystack = strtoupper($title . ' ' . $desc . ' ' . $rawCat);
                if (str_contains($haystack, 'MINUTE') || str_contains($haystack, 'MIN') || str_contains($haystack, 'মিনিট')) {
                    if (str_contains($haystack, 'GB') || str_contains($haystack, 'জিবি') || str_contains($haystack, 'INTERNET') || str_contains($haystack, 'BUNDLE')) {
                        $catKey = 'bundles';
                        $catLabel = 'Bundles';
                    } else {
                        $catKey = 'minutes';
                        $catLabel = 'Minutes';
                    }
                } elseif (str_contains($haystack, 'INTERNET') || str_contains($haystack, 'GB') || str_contains($haystack, 'MB') || str_contains($haystack, 'ইন্টারনেট') || str_contains($haystack, 'জিবি')) {
                    $catKey = 'internet';
                    $catLabel = 'Internet';
                } else {
                    $catKey = 'bundles';
                    $catLabel = 'Bundles';
                }

                return [
                    'id'            => (int) ($arr['id'] ?? 0),
                    'operator_id'   => $opId,
                    'operator_code' => $opCode,
                    'title'         => $title,
                    'description'   => $desc,
                    'validity'      => $validity !== '' ? $validity : '30 Days',
                    'regular_price' => $regularPrice,
                    'buy_price'     => $buyPrice,
                    'saving'        => $displaySaving,
                    'commission'    => $commission,
                    'cat_key'       => $catKey,
                    'cat_label'     => $catLabel,
                ];
            })->filter(function ($o) use ($selectedOpMeta) {
                $matchId = $selectedOpMeta['id'] !== null && $o['operator_id'] !== null && (int) $o['operator_id'] === (int) $selectedOpMeta['id'];
                $matchCode = $o['operator_code'] !== '' && strtoupper($o['operator_code']) === strtoupper($selectedOpMeta['code']);
                return $matchId || $matchCode;
            })->values()
            : collect();

        $driveBalanceVal = round((float) ($driveBalance ?? 0), 2);
        $oldOfferId = (string) old('offer_id', '');
        $oldNumber  = (string) old('number', '');
    @endphp
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, maximum-scale=1, user-scalable=no, viewport-fit=cover, interactive-widget=overlays-content">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="application-name" content="{{ $siteName }}">
    <meta property="og:site_name" content="{{ $siteName }}">
    <title>ড্রাইভ অফার | {{ $siteName }}</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Hind+Siliguri:wght@400;500;600;700&display=swap" rel="stylesheet">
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
            --ribbon-start: #4f46e5;
            --ribbon-end: #6366f1;
            --danger-soft: #fef2f2;
            --danger-text: #b91c1c;
            --warn-soft: #fffbeb;
            --warn-text: #92400e;
            --header-h: 60px;
            --nav-h: 64px;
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
            -webkit-tap-highlight-color: transparent;
        }

        /* Fixed Top Header with Live Site Name */
        .app-fixed-header {
            position: fixed;
            top: 0;
            left: 0;
            right: 0;
            height: calc(var(--header-h) + env(safe-area-inset-top, 0px));
            padding-top: env(safe-area-inset-top, 0px);
            background: linear-gradient(135deg, var(--brand-dark) 0%, var(--brand) 100%);
            color: #ffffff;
            z-index: 1030;
            box-shadow: 0 4px 16px rgba(6, 78, 59, 0.22);
            transform: translateZ(0);
        }

        .app-header-inner {
            max-width: 560px;
            height: var(--header-h);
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
            width: 40px;
            height: 40px;
            border-radius: 12px;
            background: rgba(255, 255, 255, 0.16);
            border: 1px solid rgba(255, 255, 255, 0.2);
            color: #ffffff;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            text-decoration: none;
            font-size: 16px;
            flex-shrink: 0;
            cursor: pointer;
            transition: background 0.15s ease;
        }

        .app-header-btn:hover {
            background: rgba(255, 255, 255, 0.26);
            color: #ffffff;
        }

        .app-header-title {
            font-size: 16.5px;
            font-weight: 700;
            line-height: 1.15;
            margin: 0;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
        }

        .app-header-sub {
            font-size: 11.5px;
            color: #d1fae5;
            font-weight: 500;
            line-height: 1.2;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
        }

        .app-header-bal {
            background: rgba(255, 255, 255, 0.18);
            border: 1px solid rgba(255, 255, 255, 0.26);
            border-radius: 999px;
            padding: 5px 12px;
            font-size: 12.5px;
            font-weight: 700;
            color: #ffffff;
            white-space: nowrap;
            flex-shrink: 0;
            display: inline-flex;
            align-items: center;
            gap: 5px;
        }

        /* Main Scrollable Area */
        .drv-main {
            max-width: 560px;
            margin: 0 auto;
            padding-top: calc(var(--header-h) + env(safe-area-inset-top, 0px) + 12px);
            padding-bottom: calc(var(--nav-h) + env(safe-area-inset-bottom, 0px) + 22px);
            padding-left: 12px;
            padding-right: 12px;
        }

        /* Alerts */
        .drv-alert {
            border-radius: 14px;
            padding: 11px 13px;
            font-size: 13.5px;
            font-weight: 600;
            display: flex;
            align-items: flex-start;
            gap: 9px;
            margin-bottom: 12px;
            box-shadow: var(--shadow-sm);
            line-height: 1.4;
        }

        .drv-alert-success {
            background: #ecfdf5;
            color: #065f46;
            border: 1px solid #a7f3d0;
        }

        .drv-alert-danger {
            background: var(--danger-soft);
            color: var(--danger-text);
            border: 1px solid #fecaca;
        }

        /* Operator Selection Card */
        .drv-op-card {
            background: var(--surface);
            border: 1px solid var(--line);
            border-radius: 20px;
            padding: 16px 14px;
            box-shadow: var(--shadow-sm);
        }

        .drv-op-header {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 8px;
            flex-wrap: wrap;
        }

        .drv-op-heading {
            font-size: 15.5px;
            font-weight: 700;
            color: var(--ink);
            display: flex;
            align-items: center;
            gap: 7px;
        }

        .drv-op-hint {
            font-size: 11.5px;
            font-weight: 600;
            color: var(--brand-dark);
            background: var(--brand-soft);
            padding: 3px 10px;
            border-radius: 999px;
            white-space: nowrap;
        }

        .drv-op-grid {
            display: grid;
            grid-template-columns: repeat(3, minmax(0, 1fr));
            gap: 10px;
            margin-top: 14px;
        }

        @media (max-width: 359px) {
            .drv-op-grid {
                grid-template-columns: repeat(2, minmax(0, 1fr));
            }
        }

        .drv-op-tile {
            text-decoration: none;
            background: var(--surface-alt);
            border: 1.5px solid var(--line);
            border-radius: 16px;
            padding: 12px 6px;
            color: var(--ink);
            display: flex;
            flex-direction: column;
            align-items: center;
            gap: 7px;
            min-height: 118px;
            transition: transform 0.14s ease, border-color 0.14s ease, box-shadow 0.14s ease, background 0.14s ease;
        }

        .drv-op-tile:hover,
        .drv-op-tile:active {
            transform: translateY(-2px);
            border-color: var(--brand);
            background: #ffffff;
            color: var(--ink);
            box-shadow: var(--shadow-sm);
        }

        .drv-op-avatar {
            width: 54px;
            height: 54px;
            border-radius: 14px;
            background: #ffffff;
            border: 1px solid #e2e8f0;
            color: var(--accent);
            font-weight: 700;
            font-size: 13.5px;
            display: flex;
            align-items: center;
            justify-content: center;
            overflow: hidden;
            padding: 5px;
            box-shadow: 0 2px 6px rgba(15, 23, 42, 0.04);
        }

        .drv-op-avatar img {
            width: 100%;
            height: 100%;
            object-fit: contain;
        }

        .drv-op-name {
            font-size: 12.5px;
            font-weight: 700;
            text-align: center;
            line-height: 1.2;
            word-break: break-word;
        }

        .drv-op-badge {
            font-size: 10.5px;
            font-weight: 600;
            color: var(--brand-dark);
            background: var(--brand-soft);
            padding: 2px 8px;
            border-radius: 999px;
            white-space: nowrap;
        }

        /* Filter Card */
        .drv-filter-card {
            background: var(--surface);
            border: 1px solid var(--line);
            border-radius: 18px;
            padding: 11px 12px;
            margin-bottom: 12px;
            box-shadow: var(--shadow-sm);
        }

        .drv-search-row {
            display: flex;
            align-items: center;
            gap: 8px;
        }

        .drv-op-circle {
            width: 40px;
            height: 40px;
            border-radius: 12px;
            background: #ffffff;
            border: 1px solid var(--line);
            color: var(--accent);
            display: flex;
            align-items: center;
            justify-content: center;
            font-weight: 700;
            font-size: 12px;
            overflow: hidden;
            flex-shrink: 0;
            padding: 4px;
        }

        .drv-op-circle img {
            width: 100%;
            height: 100%;
            object-fit: contain;
        }

        .drv-search-box {
            flex: 1;
            min-width: 0;
            background: var(--surface-alt);
            border: 1.5px solid var(--line);
            border-radius: 999px;
            padding: 6px 12px;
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
            min-width: 0;
            font-size: 14px;
            font-weight: 500;
            color: var(--ink);
            background: transparent;
        }

        .drv-mini-action {
            width: 40px;
            height: 40px;
            border-radius: 12px;
            border: 1px solid var(--line);
            background: var(--surface-alt);
            color: var(--ink-soft);
            display: inline-flex;
            align-items: center;
            justify-content: center;
            font-size: 14px;
            cursor: pointer;
            flex-shrink: 0;
            transition: all 0.15s ease;
        }

        .drv-mini-action.active,
        .drv-mini-action:hover {
            border-color: var(--brand);
            color: var(--brand-dark);
            background: var(--brand-soft);
        }

        .drv-cat-strip {
            display: flex;
            align-items: center;
            gap: 7px;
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
            font-weight: 600;
            padding: 6px 13px;
            border-radius: 999px;
            white-space: nowrap;
            cursor: pointer;
            min-height: 36px;
            transition: all 0.15s ease;
        }

        .drv-cat-btn.active {
            background: var(--brand);
            border-color: var(--brand);
            color: #ffffff;
            font-weight: 700;
        }

        /* Active Operator Strip */
        .drv-switch-strip {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 8px;
            margin-bottom: 10px;
            padding: 0 2px;
        }

        .drv-switch-strip span {
            font-size: 13px;
            font-weight: 700;
            color: var(--ink-soft);
            min-width: 0;
            overflow: hidden;
            text-overflow: ellipsis;
            white-space: nowrap;
        }

        .drv-switch-btn {
            background: #ffffff;
            color: var(--brand-dark);
            border: 1px solid #cbd5e1;
            border-radius: 999px;
            padding: 5px 12px;
            font-size: 12px;
            font-weight: 700;
            text-decoration: none;
            white-space: nowrap;
            flex-shrink: 0;
        }

        /* Offer Card */
        .offer-item-card {
            background: var(--surface);
            border: 1px solid var(--line);
            border-radius: 16px;
            padding: 13px 13px 12px;
            margin-bottom: 11px;
            box-shadow: var(--shadow-sm);
            position: relative;
            overflow: hidden;
            cursor: pointer;
            transition: transform 0.14s ease, box-shadow 0.14s ease, border-color 0.14s ease;
        }

        .offer-item-card:hover,
        .offer-item-card:active {
            transform: translateY(-1px);
            border-color: #6ee7b7;
            box-shadow: var(--shadow-md);
        }

        .offer-discount-ribbon {
            position: absolute;
            top: 0;
            right: 0;
            background: linear-gradient(135deg, var(--ribbon-start), var(--ribbon-end));
            color: #ffffff;
            font-size: 11.5px;
            font-weight: 600;
            padding: 3px 11px;
            border-bottom-left-radius: 12px;
        }

        .offer-main-row {
            display: flex;
            align-items: flex-start;
            gap: 10px;
            padding-top: 6px;
        }

        .offer-op-icon {
            width: 38px;
            height: 38px;
            border-radius: 11px;
            background: #ffffff;
            border: 1px solid var(--line);
            color: var(--accent);
            font-weight: 700;
            font-size: 11.5px;
            display: flex;
            align-items: center;
            justify-content: center;
            overflow: hidden;
            flex-shrink: 0;
            padding: 4px;
            margin-top: 2px;
        }

        .offer-op-icon img {
            width: 100%;
            height: 100%;
            object-fit: contain;
        }

        .offer-content-col {
            flex: 1;
            min-width: 0;
        }

        .offer-title-text {
            font-size: 15px;
            font-weight: 700;
            color: var(--ink);
            line-height: 1.35;
            margin: 0 0 5px;
            word-break: break-word;
        }

        .offer-regular-price {
            font-size: 12.5px;
            font-weight: 600;
            color: #ea580c;
            margin-bottom: 6px;
        }

        .offer-cat-chip {
            display: inline-block;
            background: #eef2ff;
            color: #4338ca;
            border: 1px solid #c7d2fe;
            font-size: 11.5px;
            font-weight: 600;
            padding: 1px 9px;
            border-radius: 7px;
            margin-bottom: 7px;
        }

        .offer-meta-row {
            display: flex;
            align-items: center;
            flex-wrap: wrap;
            gap: 12px;
            font-size: 12.5px;
            font-weight: 600;
            color: var(--ink-soft);
        }

        .offer-meta-row i.fa-clock {
            color: #059669;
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
            border: 1.5px solid var(--brand);
            background: var(--brand-soft);
            color: var(--brand-dark);
            border-radius: 10px;
            padding: 6px 11px;
            font-size: 13.5px;
            font-weight: 700;
            white-space: nowrap;
        }

        .offer-chevron-btn {
            border: none;
            background: transparent;
            color: var(--muted);
            width: 34px;
            height: 30px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            margin-top: 6px;
            cursor: pointer;
            border-radius: 8px;
        }

        .offer-chevron-btn:hover {
            background: var(--surface-alt);
            color: var(--ink);
        }

        .offer-desc-drawer {
            margin-top: 10px;
            padding-top: 9px;
            border-top: 1px dashed var(--line);
            font-size: 12.5px;
            color: var(--ink-soft);
            line-height: 1.45;
        }

        /* Step 2 Order Request Card */
        .topup-card {
            background: var(--surface);
            border-radius: 18px;
            padding: 18px 15px;
            box-shadow: var(--shadow-md);
            border: 1px solid var(--line);
        }

        .topup-heading {
            text-align: center;
            font-size: 15.5px;
            font-weight: 700;
            color: var(--ink);
            margin-bottom: 12px;
        }

        .topup-phone-row {
            display: flex;
            align-items: center;
            gap: 9px;
            margin-bottom: 13px;
        }

        .topup-op-box {
            width: 48px;
            height: 48px;
            border-radius: 12px;
            border: 1px solid var(--line);
            background: #ffffff;
            display: flex;
            align-items: center;
            justify-content: center;
            font-weight: 700;
            color: var(--accent);
            overflow: hidden;
            flex-shrink: 0;
            padding: 5px;
        }

        .topup-op-box img {
            width: 100%;
            height: 100%;
            object-fit: contain;
        }

        .topup-phone-input {
            flex: 1;
            min-width: 0;
            height: 48px;
            border-radius: 12px;
            border: 1.5px solid #94a3b8;
            padding: 0 13px;
            font-size: 17px;
            font-weight: 700;
            color: var(--ink);
            letter-spacing: 0.4px;
            outline: none;
        }

        .topup-phone-input:focus {
            border-color: var(--brand);
            box-shadow: 0 0 0 3px rgba(5, 150, 105, 0.14);
        }

        .topup-contact-btn {
            width: 44px;
            height: 48px;
            background: var(--brand-soft);
            border: 1px solid #a7f3d0;
            border-radius: 12px;
            color: var(--brand-dark);
            font-size: 19px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            cursor: pointer;
            flex-shrink: 0;
        }

        .topup-offer-preview {
            border: 1px solid #cbd5e1;
            background: var(--surface-alt);
            border-radius: 13px;
            padding: 12px 13px;
            margin-bottom: 12px;
        }

        .topup-offer-title {
            font-size: 15px;
            font-weight: 700;
            color: var(--ink);
            line-height: 1.38;
        }

        .topup-offer-sub {
            margin-top: 7px;
            font-size: 12.5px;
            font-weight: 600;
            color: var(--ink-soft);
            display: flex;
            flex-wrap: wrap;
            gap: 10px;
        }

        .topup-price-highlight {
            color: var(--brand-dark);
            font-weight: 700;
        }

        .topup-balance-warn {
            background: var(--warn-soft);
            color: var(--warn-text);
            border: 1px solid #fde68a;
            border-radius: 11px;
            padding: 9px 11px;
            font-size: 12.5px;
            font-weight: 600;
            margin-bottom: 12px;
            display: flex;
            align-items: center;
            gap: 8px;
        }

        .topup-pending-note {
            background: var(--accent-soft);
            color: #1e40af;
            border: 1px solid #bfdbfe;
            border-radius: 11px;
            padding: 8px 11px;
            font-size: 12px;
            font-weight: 500;
            margin-bottom: 13px;
            line-height: 1.4;
        }

        .topup-pin-wrap {
            position: relative;
            margin-bottom: 14px;
        }

        .topup-pin-input {
            width: 100%;
            height: 48px;
            border-radius: 12px;
            border: 1.5px solid #cbd5e1;
            padding: 0 46px 0 14px;
            font-size: 16px;
            font-weight: 700;
            color: var(--ink);
            outline: none;
        }

        .topup-pin-input:focus {
            border-color: var(--brand);
            box-shadow: 0 0 0 3px rgba(5, 150, 105, 0.14);
        }

        .pin-toggle-btn {
            position: absolute;
            right: 4px;
            top: 4px;
            width: 40px;
            height: 40px;
            border: none;
            background: transparent;
            color: var(--muted);
            cursor: pointer;
            border-radius: 10px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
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
            border-radius: 11px;
            padding: 10px 16px;
            min-height: 44px;
            font-size: 13.5px;
            font-weight: 600;
            cursor: pointer;
        }

        .btn-topup-next {
            background: var(--brand);
            color: #ffffff;
            border: none;
            border-radius: 11px;
            padding: 10px 24px;
            min-height: 44px;
            font-size: 14.5px;
            font-weight: 700;
            cursor: pointer;
            box-shadow: 0 4px 12px rgba(5, 150, 105, 0.24);
            display: inline-flex;
            align-items: center;
            gap: 7px;
        }

        .btn-topup-next:disabled {
            opacity: 0.65;
            cursor: not-allowed;
        }

        /* Fixed Bottom Navigation */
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
            box-shadow: 0 -6px 20px rgba(15, 23, 42, 0.06);
            transition: opacity 0.15s ease, visibility 0.15s ease;
        }

        body.keyboard-open .app-fixed-nav {
            opacity: 0;
            visibility: hidden;
            pointer-events: none;
        }

        .app-nav-inner {
            max-width: 560px;
            height: var(--nav-h);
            margin: 0 auto;
            padding: 0 8px;
            display: grid;
            grid-template-columns: repeat(4, 1fr);
            align-items: center;
            gap: 4px;
        }

        .app-nav-item {
            min-width: 0;
            min-height: 48px;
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
            font-weight: 600;
            touch-action: manipulation;
            transition: color 0.15s ease, background 0.15s ease;
        }

        .app-nav-item i {
            font-size: 17px;
        }

        .app-nav-item.active {
            color: var(--brand-dark);
            background: var(--brand-soft);
            font-weight: 700;
        }

        .app-nav-item:focus-visible,
        .app-header-btn:focus-visible,
        .drv-mini-action:focus-visible,
        .drv-cat-btn:focus-visible,
        .drv-op-tile:focus-visible {
            outline: 3px solid rgba(5, 150, 105, 0.28);
            outline-offset: 2px;
        }

        .empty-state-box {
            background: #ffffff;
            border: 1px dashed #cbd5e1;
            border-radius: 16px;
            padding: 30px 16px;
            text-align: center;
            color: var(--muted);
            font-weight: 600;
        }
    </style>
</head>
<body data-site-name="{{ $siteName }}">

<header class="app-fixed-header">
    <div class="app-header-inner">
        <div class="app-header-left">
            @if($hasSelectedOp)
                <a href="{{ $driveIndexUrl }}" class="app-header-btn" aria-label="অপারেটর তালিকা" title="অপারেটর তালিকা">
                    <i class="fa-solid fa-arrow-left"></i>
                </a>
            @else
                <a href="{{ $dashboardUrl }}" class="app-header-btn" aria-label="হোম" title="হোম / ড্যাশবোর্ড">
                    <i class="fa-solid fa-house"></i>
                </a>
            @endif
            <div class="min-w-0">
                <h1 class="app-header-title">ড্রাইভ অফার</h1>
                <div class="app-header-sub">
                    {{ $hasSelectedOp ? ($activeOpLabel . ' • ' . $siteName) : $siteName }}
                </div>
            </div>
        </div>
        <div class="app-header-bal" title="ড্রাইভ ব্যালেন্স">
            <i class="fa-solid fa-wallet"></i>
            <span>৳{{ number_format($driveBalanceVal, 2) }}</span>
        </div>
    </div>
</header>

<main class="drv-main">
    @if(session('success'))
        <div class="drv-alert drv-alert-success" role="status">
            <i class="fa-solid fa-circle-check mt-1"></i>
            <div>{{ session('success') }}</div>
        </div>
    @endif
    @if(session('error'))
        <div class="drv-alert drv-alert-danger" role="alert">
            <i class="fa-solid fa-circle-exclamation mt-1"></i>
            <div>{{ session('error') }}</div>
        </div>
    @endif
    @if($errors->any())
        <div class="drv-alert drv-alert-danger" role="alert">
            <i class="fa-solid fa-triangle-exclamation mt-1"></i>
            <div>{{ $errors->first() }}</div>
        </div>
    @endif

    @if(!$hasSelectedOp)
        {{-- STEP 0: Operator Grid --}}
        <section class="drv-op-card" aria-label="অপারেটর নির্বাচন">
            <div class="drv-op-header">
                <span class="drv-op-heading">
                    <i class="fa-solid fa-sim-card text-success"></i>
                    <span>অপারেটর নির্বাচন করুন</span>
                </span>
                <span class="drv-op-hint">ট্যাপ করে অফার দেখুন</span>
            </div>

            @if($operatorsList->isNotEmpty())
                <div class="drv-op-grid">
                    @foreach($operatorsList as $op)
                        @php
                            $opUrl = $driveIndexUrl . (str_contains($driveIndexUrl, '?') ? '&' : '?') . 'operator=' . urlencode($op['code']);
                        @endphp
                        <a href="{{ $opUrl }}" class="drv-op-tile">
                            <div class="drv-op-avatar">
                                @if(!empty($op['logo']))
                                    <img src="{{ $op['logo'] }}" alt="{{ $op['name'] }}" loading="lazy">
                                @else
                                    <span>{{ $op['code'] }}</span>
                                @endif
                            </div>
                            <div class="drv-op-name">{{ $op['name'] }}</div>
                            <span class="drv-op-badge">অফার দেখুন <i class="fa-solid fa-arrow-right ms-1"></i></span>
                        </a>
                    @endforeach
                </div>
            @else
                <div class="empty-state-box mt-3">
                    <i class="fa-solid fa-sim-card fs-3 mb-2 d-block text-success"></i>
                    এই মুহূর্তে কোনো অপারেটর চালু নেই।
                </div>
            @endif
        </section>
    @else
        {{-- STEP 1: Active Offers for Selected Operator --}}
        <section id="offerListView" aria-label="ড্রাইভ অফার তালিকা">
            <div class="drv-filter-card">
                <div class="drv-search-row">
                    <div class="drv-op-circle">
                        @if(!empty($activeOpLogo))
                            <img src="{{ $activeOpLogo }}" alt="{{ $activeOpLabel }}">
                        @else
                            <span>{{ $activeOpCode }}</span>
                        @endif
                    </div>
                    <div class="drv-search-box">
                        <input type="search" id="drvSearchInput" value="{{ $search ?? '' }}" placeholder="অফার বা মেয়াদ খুঁজুন..." autocomplete="off">
                        <i class="fa-solid fa-magnifying-glass text-secondary"></i>
                    </div>
                    <button type="button" class="drv-mini-action" id="drvSortBtn" aria-label="দাম অনুযায়ী সাজান" title="দাম অনুযায়ী সাজান">
                        <i class="fa-solid fa-arrow-down-wide-short"></i>
                    </button>
                </div>

                <div class="drv-cat-strip" role="tablist" aria-label="ক্যাটাগরি ফিল্টার">
                    <button type="button" class="drv-cat-btn active" data-cat="all">All</button>
                    <button type="button" class="drv-cat-btn" data-cat="minutes">Minutes</button>
                    <button type="button" class="drv-cat-btn" data-cat="internet">Internet</button>
                    <button type="button" class="drv-cat-btn" data-cat="bundles">Bundles</button>
                </div>
            </div>

            <div class="drv-switch-strip">
                <span>{{ $activeOpLabel }} ({{ $activeOpCode }}) • {{ $filteredOffers->count() }}টি অফার</span>
                <a href="{{ $driveIndexUrl }}" class="drv-switch-btn">
                    <i class="fa-solid fa-repeat me-1"></i>অপারেটর বদলান
                </a>
            </div>

            <div id="drvCardsContainer">
                @forelse($filteredOffers as $off)
                    @php
                        $searchText = mb_strtolower($off['title'] . ' ' . $off['validity'] . ' ' . $off['description'] . ' ' . $off['cat_label'], 'UTF-8');
                    @endphp
                    <article class="offer-item-card drv-offer-card"
                             data-cat="{{ $off['cat_key'] }}"
                             data-price="{{ $off['buy_price'] }}"
                             data-search="{{ e($searchText) }}"
                             data-id="{{ $off['id'] }}"
                             data-title="{{ e($off['title']) }}"
                             data-validity="{{ e($off['validity']) }}"
                             data-regular="{{ number_format($off['regular_price'], 0, '.', '') }}"
                             data-buy="{{ number_format($off['buy_price'], 2, '.', '') }}"
                             data-buy-label="{{ number_format($off['buy_price'], fmod($off['buy_price'], 1.0) == 0.0 ? 0 : 2) }}"
                             data-saving="{{ number_format($off['saving'], 0) }}"
                             data-cat-label="{{ e($off['cat_label']) }}">
                        @if($off['saving'] > 0)
                            <div class="offer-discount-ribbon">ছাড়: ৳{{ number_format($off['saving'], 0) }}</div>
                        @endif

                        <div class="offer-main-row">
                            <div class="offer-op-icon">
                                @if(!empty($activeOpLogo))
                                    <img src="{{ $activeOpLogo }}" alt="{{ $activeOpCode }}" loading="lazy">
                                @else
                                    <span>{{ $activeOpCode }}</span>
                                @endif
                            </div>

                            <div class="offer-content-col">
                                <h2 class="offer-title-text">{{ $off['title'] }}</h2>
                                @if($off['regular_price'] > $off['buy_price'])
                                    <div class="offer-regular-price">রেগুলার: ৳{{ number_format($off['regular_price'], 0) }}</div>
                                @endif
                                <span class="offer-cat-chip">{{ $off['cat_label'] }}</span>

                                <div class="offer-meta-row">
                                    <span><i class="fa-regular fa-clock me-1"></i>{{ $off['validity'] }}</span>
                                    @if($off['saving'] > 0)
                                        <span><i class="fa-solid fa-coins me-1"></i>৳{{ number_format($off['saving'], 0) }}</span>
                                    @endif
                                </div>
                            </div>

                            <div class="offer-right-col">
                                <span class="offer-buy-pill">৳{{ number_format($off['buy_price'], fmod($off['buy_price'], 1.0) == 0.0 ? 0 : 2) }}</span>
                                @if($off['description'] !== '')
                                    <button type="button" class="offer-chevron-btn" aria-label="বিস্তারিত দেখুন" title="বিস্তারিত">
                                        <i class="fa-solid fa-chevron-down"></i>
                                    </button>
                                @else
                                    <span class="offer-chevron-btn" aria-hidden="true">
                                        <i class="fa-solid fa-chevron-right"></i>
                                    </span>
                                @endif
                            </div>
                        </div>

                        @if($off['description'] !== '')
                            <div class="offer-desc-drawer d-none">{{ $off['description'] }}</div>
                        @endif
                    </article>
                @empty
                    <div class="empty-state-box">
                        <i class="fa-solid fa-box-open fs-3 mb-2 d-block text-success"></i>
                        এই অপারেটরে বর্তমানে কোনো অ্যাক্টিভ ড্রাইভ অফার নেই।
                    </div>
                @endforelse
            </div>

            <div id="drvNoMatchBox" class="empty-state-box d-none">
                <i class="fa-solid fa-magnifying-glass fs-3 mb-2 d-block text-secondary"></i>
                এই ক্যাটাগরি বা সার্চে কোনো অফার পাওয়া যায়নি।
            </div>
        </section>

        {{-- STEP 2: Order Request Form --}}
        <section id="offerTopupView" class="d-none" aria-label="অর্ডার রিকোয়েস্ট ফর্ম">
            <form method="POST" action="{{ $driveStoreUrl }}" id="driveOrderForm" novalidate>
                @csrf
                <input type="hidden" name="offer_id" id="selectedOfferId" value="{{ $oldOfferId }}">
                <input type="hidden" name="operator" value="{{ $activeOpCode }}">

                <div class="topup-card">
                    <div class="topup-heading">কাস্টমারের মোবাইল নম্বর দিন</div>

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
                               value="{{ $oldNumber }}"
                               placeholder="01XXXXXXXXX"
                               inputmode="numeric"
                               autocomplete="tel"
                               maxlength="14"
                               pattern="01[3-9][0-9]{8}"
                               required>

                        <button type="button" class="topup-contact-btn d-none" id="btnPickContact" aria-label="কন্টাক্ট থেকে নম্বর নিন" title="কন্টাক্ট থেকে নম্বর নিন">
                            <i class="fa-solid fa-address-book"></i>
                        </button>
                    </div>

                    <div class="topup-offer-preview">
                        <div class="topup-offer-title" id="previewOfferTitle"></div>
                        <div class="topup-offer-sub">
                            <span id="previewOfferValidity"></span>
                            <span class="topup-price-highlight" id="previewOfferPrice"></span>
                        </div>
                    </div>

                    <div id="insufficientBalWarn" class="topup-balance-warn d-none">
                        <i class="fa-solid fa-circle-info"></i>
                        <span id="insufficientBalText"></span>
                    </div>

                    <div class="topup-pending-note">
                        <i class="fa-solid fa-bell me-1"></i>
                        আপনার রিকোয়েস্টটি <strong>Pending</strong> হিসেবে জমা হবে। অ্যাডমিন সফল বা বাতিল করলে সাথে সাথে পুশ নোটিফিকেশন পাবেন।
                    </div>

                    <div class="topup-pin-wrap d-none" id="pinFieldContainer">
                        <input type="password"
                               name="pin"
                               id="topupPinInput"
                               class="topup-pin-input"
                               placeholder="আপনার সিকিউরিটি PIN দিন"
                               inputmode="numeric"
                               autocomplete="one-time-code"
                               minlength="4"
                               maxlength="8"
                               required>
                        <button type="button" class="pin-toggle-btn" id="btnTogglePin" aria-label="PIN দেখুন বা লুকান">
                            <i class="fa-regular fa-eye"></i>
                        </button>
                    </div>

                    <div class="topup-next-row">
                        <button type="button" class="btn-topup-back" id="btnBackToOffers">
                            <i class="fa-solid fa-arrow-left me-1"></i>অফার বদলান
                        </button>
                        <button type="button" class="btn-topup-next" id="btnTopupNext">
                            <span id="btnTopupNextText">পরবর্তী</span>
                            <i class="fa-solid fa-arrow-right" id="btnTopupNextIcon"></i>
                        </button>
                    </div>
                </div>
            </form>
        </section>
    @endif
</main>

<nav class="app-fixed-nav" aria-label="Bottom Navigation">
    <div class="app-nav-inner">
        <a href="{{ $dashboardUrl }}" class="app-nav-item">
            <i class="fa-solid fa-house"></i>
            <span>হোম</span>
        </a>
        <a href="{{ $driveIndexUrl }}" class="app-nav-item active" aria-current="page">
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
    const driveBalance = {{ json_encode($driveBalanceVal) }};
    const oldOfferId = {{ json_encode($oldOfferId) }};
    const isEditable = function (el) {
        return !!el && el.matches('input, textarea, select, [contenteditable="true"]');
    };

    const updateKeyboardState = function () {
        const vv = window.visualViewport;
        const keyboardVisible = isEditable(document.activeElement) && (
            !vv || (window.innerHeight - vv.height) > 120
        );
        document.body.classList.toggle('keyboard-open', keyboardVisible);
    };

    document.addEventListener('focusin', function (e) {
        if (isEditable(e.target)) {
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
    const btnTopupNextText = document.getElementById('btnTopupNextText');
    const btnTopupNextIcon = document.getElementById('btnTopupNextIcon');
    const pinFieldContainer = document.getElementById('pinFieldContainer');
    const topupNumberInput = document.getElementById('topupNumberInput');
    const topupPinInput = document.getElementById('topupPinInput');
    const btnTogglePin = document.getElementById('btnTogglePin');
    const selectedOfferIdInput = document.getElementById('selectedOfferId');
    const driveOrderForm = document.getElementById('driveOrderForm');
    const btnPickContact = document.getElementById('btnPickContact');
    const insufficientBalWarn = document.getElementById('insufficientBalWarn');
    const insufficientBalText = document.getElementById('insufficientBalText');

    document.querySelectorAll('.app-nav-item, .app-header-btn, .drv-switch-btn').forEach(function (link) {
        link.addEventListener('click', function () {
            if (isEditable(document.activeElement)) {
                document.activeElement.blur();
            }
        });
    });

    // Show contact picker button only when browser/WebView supports it.
    if (btnPickContact && 'contacts' in navigator && 'select' in navigator.contacts) {
        btnPickContact.classList.remove('d-none');
        btnPickContact.addEventListener('click', async function () {
            try {
                const contacts = await navigator.contacts.select(['tel'], { multiple: false });
                if (contacts && contacts.length && contacts[0].tel && contacts[0].tel.length) {
                    topupNumberInput.value = normalizeBdPhone(contacts[0].tel[0]);
                }
            } catch (e) {}
        });
    }

    function normalizeBdPhone(raw) {
        let digits = String(raw || '').replace(/[^0-9]/g, '');
        if (digits.startsWith('8801') && digits.length >= 13) {
            digits = digits.slice(2);
        }
        if (digits.length > 11) {
            digits = digits.slice(-11);
        }
        return digits;
    }

    if (topupNumberInput) {
        topupNumberInput.addEventListener('input', function () {
            const clean = normalizeBdPhone(topupNumberInput.value);
            if (topupNumberInput.value !== clean) {
                topupNumberInput.value = clean;
            }
        });
    }

    if (btnTogglePin && topupPinInput) {
        btnTogglePin.addEventListener('click', function () {
            const isHidden = topupPinInput.type === 'password';
            topupPinInput.type = isHidden ? 'text' : 'password';
            btnTogglePin.innerHTML = isHidden
                ? '<i class="fa-regular fa-eye-slash"></i>'
                : '<i class="fa-regular fa-eye"></i>';
        });
    }

    let currentCat = 'all';
    let sortAsc = true;
    let isSubmitting = false;

    function filterOffers() {
        const q = (searchInput ? searchInput.value : '').trim().toLowerCase();
        let visible = 0;

        offerCards.forEach(function (card) {
            const cat = card.getAttribute('data-cat') || 'bundles';
            const blob = card.getAttribute('data-search') || '';
            const okCat = (currentCat === 'all') || (cat === currentCat);
            const okSearch = (q === '') || blob.includes(q);

            card.classList.toggle('d-none', !(okCat && okSearch));
            if (okCat && okSearch) {
                visible++;
            }
        });

        if (noMatchBox) {
            noMatchBox.classList.toggle('d-none', offerCards.length === 0 || visible > 0);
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
        if (searchInput.value.trim() !== '') {
            filterOffers();
        }
    }

    if (sortBtn && cardsContainer) {
        sortBtn.addEventListener('click', function () {
            sortAsc = !sortAsc;
            sortBtn.classList.add('active');
            sortBtn.innerHTML = sortAsc
                ? '<i class="fa-solid fa-arrow-down-short-wide"></i>'
                : '<i class="fa-solid fa-arrow-down-wide-short"></i>';
            const sorted = [...offerCards].sort(function (a, b) {
                const pa = parseFloat(a.getAttribute('data-price') || '0');
                const pb = parseFloat(b.getAttribute('data-price') || '0');
                return sortAsc ? (pa - pb) : (pb - pa);
            });
            sorted.forEach(function (el) { cardsContainer.appendChild(el); });
        });
    }

    function openOfferOrder(card, autoFocus) {
        if (!card || !offerListView || !offerTopupView) return;

        const id = card.getAttribute('data-id') || '';
        const title = card.getAttribute('data-title') || '';
        const validity = card.getAttribute('data-validity') || '30 Days';
        const buy = parseFloat(card.getAttribute('data-buy') || '0');
        const buyLabel = card.getAttribute('data-buy-label') || '0';
        const saving = parseFloat(card.getAttribute('data-saving') || '0');

        selectedOfferIdInput.value = id;
        document.getElementById('previewOfferTitle').textContent = title;
        document.getElementById('previewOfferValidity').textContent = 'মেয়াদ: ' + validity;
        document.getElementById('previewOfferPrice').textContent =
            'মূল্য: ৳' + buyLabel + (saving > 0 ? ' (ছাড় ৳' + Math.round(saving) + ')' : '');

        if (insufficientBalWarn && insufficientBalText) {
            if (buy > driveBalance) {
                insufficientBalText.textContent =
                    'আপনার ড্রাইভ ব্যালেন্স ৳' + driveBalance.toFixed(2) +
                    '। এই প্যাকটির জন্য আরও ৳' + (buy - driveBalance).toFixed(2) + ' প্রয়োজন।';
                insufficientBalWarn.classList.remove('d-none');
            } else {
                insufficientBalWarn.classList.add('d-none');
            }
        }

        pinFieldContainer.classList.add('d-none');
        topupPinInput.value = '';
        topupPinInput.type = 'password';
        if (btnTogglePin) {
            btnTogglePin.innerHTML = '<i class="fa-regular fa-eye"></i>';
        }
        isSubmitting = false;
        btnTopupNext.disabled = false;
        btnTopupNextText.textContent = 'পরবর্তী';
        btnTopupNextIcon.className = 'fa-solid fa-arrow-right';

        offerListView.classList.add('d-none');
        offerTopupView.classList.remove('d-none');
        window.scrollTo({ top: 0, behavior: 'smooth' });
        if (autoFocus) {
            setTimeout(function () {
                if (topupNumberInput) topupNumberInput.focus();
            }, 120);
        }
    }

    offerCards.forEach(function (card) {
        const chevronBtn = card.querySelector('button.offer-chevron-btn');
        const drawer = card.querySelector('.offer-desc-drawer');
        if (chevronBtn && drawer) {
            chevronBtn.addEventListener('click', function (e) {
                e.stopPropagation();
                const isHidden = drawer.classList.toggle('d-none');
                chevronBtn.innerHTML = isHidden
                    ? '<i class="fa-solid fa-chevron-down"></i>'
                    : '<i class="fa-solid fa-chevron-up"></i>';
            });
        }

        card.addEventListener('click', function () {
            openOfferOrder(card, true);
        });
    });

    // Re-open the previously selected offer if redirected back with validation errors.
    if (oldOfferId) {
        const matchCard = offerCards.find(function (c) {
            return c.getAttribute('data-id') === oldOfferId;
        });
        if (matchCard) {
            openOfferOrder(matchCard, false);
        }
    }

    if (btnBackToOffers) {
        btnBackToOffers.addEventListener('click', function () {
            offerTopupView.classList.add('d-none');
            offerListView.classList.remove('d-none');
        });
    }

    function submitOrderSafely() {
        if (isSubmitting || !topupNumberInput || !driveOrderForm) return;

        topupNumberInput.value = normalizeBdPhone(topupNumberInput.value);
        const num = topupNumberInput.value;
        if (!/^01[3-9][0-9]{8}$/.test(num)) {
            topupNumberInput.setCustomValidity('সঠিক ১১ সংখ্যার বাংলাদেশি মোবাইল নম্বর দিন।');
            topupNumberInput.reportValidity();
            topupNumberInput.setCustomValidity('');
            return;
        }

        if (pinFieldContainer.classList.contains('d-none')) {
            pinFieldContainer.classList.remove('d-none');
            btnTopupNextText.textContent = 'অর্ডার কনফার্ম';
            btnTopupNextIcon.className = 'fa-solid fa-paper-plane';
            topupPinInput.focus();
            return;
        }

        const pinVal = topupPinInput.value.trim();
        if (pinVal.length < 4 || pinVal.length > 8) {
            topupPinInput.setCustomValidity('আপনার ৪–৮ অক্ষরের সিকিউরিটি PIN দিন।');
            topupPinInput.reportValidity();
            topupPinInput.setCustomValidity('');
            topupPinInput.focus();
            return;
        }

        isSubmitting = true;
        btnTopupNext.disabled = true;
        btnTopupNextText.textContent = 'পাঠানো হচ্ছে...';
        btnTopupNextIcon.className = 'fa-solid fa-spinner fa-spin';
        driveOrderForm.submit();
    }

    if (btnTopupNext) {
        btnTopupNext.addEventListener('click', submitOrderSafely);
    }
    if (driveOrderForm) {
        driveOrderForm.addEventListener('submit', function (e) {
            if (!isSubmitting) {
                e.preventDefault();
                submitOrderSafely();
            }
        });
    }
});
</script>
</body>
</html>