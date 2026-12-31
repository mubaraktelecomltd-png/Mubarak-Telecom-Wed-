@php
    $hdrUser = $user ?? auth()->user();

    $displaySiteName = $siteName ?? config('app.name', 'Mubarak Telecom');
    if (strtoupper((string) $displaySiteName) === 'TELECOM SERVER PRO') {
        $displaySiteName = 'Mubarak Telecom';
    }

    $displayLogoUrl = $logoUrl ?? null;
    if (!$displayLogoUrl) {
        foreach (['site_settings', 'general_settings', 'settings', 'app_settings'] as $stTable) {
            if (!\Illuminate\Support\Facades\Schema::hasTable($stTable)) {
                continue;
            }
            $rawLogo = '';
            if (
                \Illuminate\Support\Facades\Schema::hasColumn($stTable, 'setting_key')
                && \Illuminate\Support\Facades\Schema::hasColumn($stTable, 'setting_value')
            ) {
                $rawLogo = trim((string) (
                    \Illuminate\Support\Facades\DB::table($stTable)
                        ->whereIn('setting_key', ['site_logo', 'logo', 'app_logo', 'brand_logo'])
                        ->value('setting_value') ?? ''
                ));
            } else {
                $row = \Illuminate\Support\Facades\DB::table($stTable)->orderBy('id', 'asc')->first();
                if ($row) {
                    foreach (['site_logo', 'logo', 'app_logo', 'brand_logo', 'header_logo'] as $logoCol) {
                        if (property_exists($row, $logoCol) && !empty($row->{$logoCol})) {
                            $rawLogo = trim((string) $row->{$logoCol});
                            break;
                        }
                    }
                }
            }
            if ($rawLogo !== '') {
                $displayLogoUrl = preg_match('#^https?://#i', $rawLogo)
                    ? $rawLogo
                    : asset(ltrim(preg_replace('#^public/#', '', $rawLogo), '/'));
                break;
            }
        }
    }

    $rawUserRow = null;
    if ($hdrUser && !empty($hdrUser->id)) {
        try {
            $rawUserRow = \Illuminate\Support\Facades\DB::table('users')
                ->where('id', $hdrUser->id)
                ->first();
        } catch (\Throwable $e) {
            $rawUserRow = null;
        }
    }

    $hdrAvatarUrl = null;
    $avatarSource = $rawUserRow ?? $hdrUser;
    if ($avatarSource) {
        foreach (['avatar', 'photo', 'image', 'profile_photo', 'profile_image', 'picture'] as $col) {
            $rawAvatar = '';
            if (is_object($avatarSource) && (property_exists($avatarSource, $col) || isset($avatarSource->{$col}))) {
                $rawAvatar = trim((string) ($avatarSource->{$col} ?? ''));
            }
            if ($rawAvatar !== '') {
                $hdrAvatarUrl = preg_match('#^https?://#i', $rawAvatar)
                    ? $rawAvatar
                    : asset(ltrim(preg_replace('#^public/#', '', $rawAvatar), '/'));
                break;
            }
        }
    }

    $hdrUnread = 0;
    if ($hdrUser && \Illuminate\Support\Facades\Schema::hasTable('notifications')) {
        $nq = \Illuminate\Support\Facades\DB::table('notifications');
        if (\Illuminate\Support\Facades\Schema::hasColumn('notifications', 'user_id')) {
            $nq->where('user_id', $hdrUser->id);
        } elseif (\Illuminate\Support\Facades\Schema::hasColumn('notifications', 'notifiable_id')) {
            $nq->where('notifiable_id', $hdrUser->id);
        }
        if (\Illuminate\Support\Facades\Schema::hasColumn('notifications', 'is_read')) {
            $nq->where('is_read', 0);
        } elseif (\Illuminate\Support\Facades\Schema::hasColumn('notifications', 'read_at')) {
            $nq->whereNull('read_at');
        }
        $hdrUnread = (int) $nq->count();
    }

    $hdrDashboardUrl = \Illuminate\Support\Facades\Route::has('user.dashboard')
        ? route('user.dashboard')
        : url('/user/dashboard');
    $hdrAddMoneyUrl = \Illuminate\Support\Facades\Route::has('user.add-money')
        ? route('user.add-money')
        : url('/user/add-money');
    $hdrHistoryUrl = \Illuminate\Support\Facades\Route::has('user.history')
        ? route('user.history')
        : url('/user/history');
    $hdrProfileUrl = \Illuminate\Support\Facades\Route::has('user.profile')
        ? route('user.profile')
        : url('/user/profile');
    $hdrNotifUrl = \Illuminate\Support\Facades\Route::has('user.notifications.index')
        ? route('user.notifications.index')
        : $hdrDashboardUrl;

    // Read raw DB columns directly (bypasses stale Eloquent accessors)
    $rawMainVal = null;
    $rawDriveVal = null;
    if ($rawUserRow) {
        foreach (['balance', 'main_balance', 'wallet_balance'] as $mCol) {
            if (property_exists($rawUserRow, $mCol) && $rawUserRow->{$mCol} !== null) {
                $rawMainVal = (float) $rawUserRow->{$mCol};
                break;
            }
        }
        foreach (['drive_balance', 'drive', 'drive_wallet'] as $dCol) {
            if (property_exists($rawUserRow, $dCol) && $rawUserRow->{$dCol} !== null) {
                $rawDriveVal = (float) $rawUserRow->{$dCol};
                break;
            }
        }
    }

    $mainBal = round((float) ($rawMainVal ?? $mainBalance ?? ($hdrUser->balance ?? 0)), 2);
    $driveBal = round((float) ($rawDriveVal ?? $driveBalance ?? ($hdrUser->drive_balance ?? 0)), 2);
    $ratePer1000 = round((float) ($chargePer1000 ?? 0), 2);

    $liveBalanceUrl = \Illuminate\Support\Facades\Route::has('user.live-balance')
        ? route('user.live-balance')
        : url('/user/live-balance');
@endphp
<!DOCTYPE html>
<html lang="bn">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no, viewport-fit=cover">
    <meta http-equiv="Cache-Control" content="no-cache, no-store, must-revalidate">
    <meta http-equiv="Pragma" content="no-cache">
    <meta http-equiv="Expires" content="0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="robots" content="noindex, nofollow">
    <meta name="theme-color" content="#0f172a">
    <title>Send Money · {{ $displaySiteName }}</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Hind+Siliguri:wght@400;500;600;700;800&display=swap">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">
    <style>
        :root {
            --sm-primary: #2563eb;
            --sm-primary-dark: #1d4ed8;
            --sm-sky: #0284c7;
            --sm-accent: #059669;
            --sm-accent-2: #10b981;
            --sm-accent-soft: #ecfdf5;
            --sm-danger: #dc2626;
            --sm-danger-soft: #fef2f2;
            --sm-navy: #0f172a;
            --sm-card: #ffffff;
            --sm-border: #e2e8f0;
            --sm-text: #0f172a;
            --sm-muted: #64748b;
        }

        *, *::before, *::after {
            box-sizing: border-box;
            margin: 0;
            padding: 0;
            -webkit-tap-highlight-color: transparent;
        }

        html, body {
            width: 100%;
            max-width: 100%;
            overflow-x: hidden;
        }

        body {
            font-family: 'Hind Siliguri', 'Segoe UI', system-ui, sans-serif;
            min-height: 100vh;
            background:
                radial-gradient(1100px 520px at 95% -10%, rgba(14, 165, 233, 0.16), transparent 62%),
                radial-gradient(820px 420px at 5% 6%, rgba(37, 99, 235, 0.12), transparent 58%),
                linear-gradient(180deg, #e8effd 0%, #eef3fc 48%);
            color: var(--sm-text);
            padding-top: calc(64px + env(safe-area-inset-top));
            padding-bottom: calc(114px + env(safe-area-inset-bottom));
            -webkit-font-smoothing: antialiased;
        }

        a { color: inherit; text-decoration: none; }
        button, input, select { font: inherit; color: inherit; }

        /* Exact Dashboard Header (auto-hidden inside Android app persistent header) */
        .app-header {
            position: fixed;
            top: 0;
            left: 0;
            right: 0;
            z-index: 1050;
            background: #ffffff;
            border-bottom: 1px solid #e5eaf2;
            padding: calc(10px + env(safe-area-inset-top)) clamp(12px, 3vw, 24px) 10px;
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
            overflow: hidden; flex-shrink: 0;
        }
        .avatar-ring img { width: 100%; height: 100%; object-fit: cover; display: block; }
        .header-brand-center { flex: 1 1 auto; min-width: 0; text-align: center; }
        .header-brand {
            font-size: clamp(15px, 4.2vw, 19px);
            font-weight: 800; color: #1d4ed8;
            letter-spacing: 0.4px; text-transform: uppercase;
            white-space: nowrap; overflow: hidden; text-overflow: ellipsis; line-height: 1.2;
        }
        .header-right { display: flex; align-items: center; gap: 8px; flex-shrink: 0; }
        .pro-icon-btn {
            position: relative; width: 38px; height: 38px; border-radius: 50%;
            border: 1px solid #e2e8f0; background: #f8fafc; color: #334155;
            display: inline-flex; align-items: center; justify-content: center;
            cursor: pointer; transition: background-color 0.15s ease;
        }
        .pro-icon-btn:active { background: #e2e8f0; }
        .pro-notif-badge {
            position: absolute; top: -3px; right: -3px;
            min-width: 18px; height: 18px; padding: 0 4px; border-radius: 999px;
            background: #e11d48; color: #ffffff; font-size: 10px; font-weight: 800;
            display: inline-flex; align-items: center; justify-content: center;
            border: 2px solid #ffffff;
        }
        .pro-level-btn {
            width: 38px; height: 38px; border-radius: 50%;
            border: 2px solid #1e293b; background: #0f172a; color: #fbbf24;
            display: inline-flex; align-items: center; justify-content: center;
            overflow: hidden; flex-shrink: 0;
        }
        .pro-level-btn img { width: 100%; height: 100%; object-fit: cover; border-radius: 50%; display: block; }

        .sm-container {
            width: 100%;
            max-width: 680px;
            margin: 14px auto 0;
            padding: 0 12px;
        }

        /* Alerts */
        .sm-alert {
            padding: 13px 15px; border-radius: 15px;
            font-size: 13.5px; font-weight: 700; margin-bottom: 12px;
            line-height: 1.48; display: flex; align-items: flex-start; gap: 9px;
            word-break: break-word;
        }
        .sm-alert.error { background: var(--sm-danger-soft); color: #b91c1c; border: 1px solid #fecaca; }
        .sm-alert.success { background: var(--sm-accent-soft); color: #047857; border: 1px solid #a7f3d0; }

        /* Modern Fintech Transfer Card */
        .sm-card {
            width: 100%;
            background: linear-gradient(180deg, #ffffff 0%, rgba(255, 255, 255, 0.98) 100%);
            border: 1px solid rgba(203, 213, 225, 0.85);
            border-radius: 26px;
            padding: 20px 16px 22px;
            box-shadow:
                0 18px 40px -12px rgba(15, 23, 42, 0.09),
                0 4px 12px -2px rgba(37, 99, 235, 0.05),
                inset 0 1px 0 rgba(255, 255, 255, 0.95);
            overflow: hidden;
        }

        .sm-card-header {
            display: flex; align-items: center; justify-content: space-between;
            flex-wrap: wrap; gap: 10px;
            padding-bottom: 15px; margin-bottom: 16px;
            border-bottom: 1px solid #eef2f7;
        }
        .sm-title-wrap { display: flex; align-items: center; gap: 12px; min-width: 0; flex: 1 1 190px; }
        .sm-header-icon {
            width: 46px; height: 46px; border-radius: 15px;
            background: linear-gradient(135deg, #2563eb 0%, #0284c7 100%);
            color: #ffffff; display: grid; place-items: center; flex-shrink: 0;
            box-shadow: 0 10px 20px -8px rgba(37, 99, 235, 0.65);
        }
        .sm-card-title { font-size: 19px; font-weight: 800; color: var(--sm-navy); line-height: 1.2; }
        .sm-card-subtitle { font-size: 12px; color: var(--sm-muted); margin-top: 2px; font-weight: 600; }

        .sm-auto-badge {
            background: var(--sm-accent-soft); color: #047857;
            border: 1px solid #a7f3d0; padding: 5px 11px; border-radius: 999px;
            font-size: 10.5px; font-weight: 800; letter-spacing: 0.35px;
            white-space: nowrap; display: inline-flex; align-items: center; gap: 6px;
        }
        .sm-live-dot {
            width: 7px; height: 7px; border-radius: 50%;
            background: #10b981; box-shadow: 0 0 0 3px rgba(16, 185, 129, 0.22);
        }

        /* Step Blocks */
        .sm-route-wrapper { margin-bottom: 16px; }
        .sm-selector-block {
            background: #f8fafc; border: 1.5px solid var(--sm-border);
            border-radius: 18px; padding: 12px;
        }
        .sm-selector-block.top { margin-bottom: 10px; }
        .sm-selector-head {
            display: flex; align-items: center; justify-content: space-between;
            flex-wrap: wrap; gap: 6px 8px; margin-bottom: 10px;
        }
        .sm-selector-label { font-size: 12.5px; font-weight: 800; color: #334155; flex: 1 1 160px; }
        .sm-head-right { display: flex; align-items: center; gap: 6px; flex-shrink: 0; }
        .sm-step-tag {
            font-size: 9.5px; font-weight: 800; text-transform: uppercase; letter-spacing: 0.35px;
            padding: 3.5px 9px; border-radius: 999px; background: #e2e8f0; color: #475569; white-space: nowrap;
        }
        .sm-refresh-bal-btn {
            width: 30px; height: 30px; border-radius: 999px;
            border: 1px solid #cbd5e1; background: #ffffff; color: var(--sm-primary-dark);
            display: grid; place-items: center; cursor: pointer;
            transition: background-color 0.15s ease, border-color 0.15s ease;
        }
        .sm-refresh-bal-btn:hover, .sm-refresh-bal-btn:active { background: #eff6ff; border-color: #93c5fd; }
        .sm-refresh-bal-btn.spinning i { animation: smSpin 0.7s linear infinite; }
        @keyframes smSpin { from { transform: rotate(0deg); } to { transform: rotate(360deg); } }

        .sm-pill-row { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 9px; }
        .sm-pill-item {
            position: relative; min-width: 0;
            border: 1.5px solid #cbd5e1; background: #ffffff;
            border-radius: 15px; padding: 11px 10px;
            display: flex; align-items: center; gap: 8px; cursor: pointer;
            transition: all 0.16s ease;
        }
        .sm-pill-item.active-from {
            border-color: var(--sm-primary);
            background: linear-gradient(135deg, #eff6ff 0%, #dbeafe 100%);
            box-shadow: 0 8px 18px -8px rgba(37, 99, 235, 0.35);
        }
        .sm-pill-item.active-to {
            border-color: var(--sm-accent);
            background: linear-gradient(135deg, #ecfdf5 0%, #d1fae5 100%);
            box-shadow: 0 8px 18px -8px rgba(5, 150, 105, 0.32);
        }
        .sm-pill-item input { accent-color: var(--sm-primary-dark); width: 16px; height: 16px; flex-shrink: 0; }
        .sm-pill-item.to-item input { accent-color: var(--sm-accent); }
        .sm-pill-meta { min-width: 0; flex: 1 1 auto; }
        .sm-pill-meta strong { display: block; font-size: 12.5px; font-weight: 800; color: var(--sm-navy); line-height: 1.2; }
        .sm-pill-meta small {
            display: block; font-size: 13px; font-weight: 800;
            color: var(--sm-primary-dark); margin-top: 2px;
            font-variant-numeric: tabular-nums;
            overflow: hidden; text-overflow: ellipsis; white-space: nowrap;
        }
        .sm-pill-item.to-item .sm-pill-meta small {
            color: #047857; font-weight: 700; font-size: 11px; white-space: normal; line-height: 1.2;
        }

        .sm-route-banner {
            margin-top: 10px;
            background: linear-gradient(135deg, #eff6ff 0%, #ecfdf5 100%);
            border: 1.5px solid #bfdbfe; border-radius: 13px;
            padding: 9px 12px; display: flex; align-items: center; justify-content: center; gap: 8px;
            font-size: 12.5px; font-weight: 800; color: #1e3a8a; text-align: center;
        }
        .sm-sync-note {
            margin-top: 6px; padding-right: 2px; font-size: 11px;
            font-weight: 600; color: var(--sm-muted); text-align: right; min-height: 14px;
        }

        /* Form Fields */
        .sm-field { margin-bottom: 14px; }
        .sm-field-header { display: flex; align-items: center; justify-content: space-between; margin-bottom: 6px; gap: 8px; }
        .sm-field-label { font-size: 13px; font-weight: 800; color: #334155; }
        .sm-field-hint { font-size: 11px; font-weight: 700; color: var(--sm-muted); }
        .sm-max-btn {
            border: 1px solid #bfdbfe; background: #eff6ff; color: var(--sm-primary-dark);
            font-size: 11px; font-weight: 800; padding: 4px 11px; border-radius: 999px; cursor: pointer;
        }
        .sm-max-btn:hover, .sm-max-btn:active { background: #dbeafe; }

        .sm-input-wrap { position: relative; display: flex; align-items: center; width: 100%; }
        .sm-input-icon { position: absolute; left: 14px; color: #64748b; display: grid; place-items: center; pointer-events: none; }
        .sm-input {
            width: 100%; height: 52px; border: 1.5px solid #cbd5e1; border-radius: 15px;
            padding: 0 14px 0 42px; font-size: 15px; font-weight: 700;
            color: var(--sm-text); background: #ffffff;
            transition: border-color 0.15s ease, box-shadow 0.15s ease;
        }
        .sm-input.has-right-btn { padding-right: 76px; }
        .sm-input:focus { outline: none; border-color: var(--sm-primary); box-shadow: 0 0 0 3.5px rgba(37, 99, 235, 0.14); }
        .sm-pin-toggle {
            position: absolute; right: 9px; border: 1px solid #e2e8f0;
            background: #f1f5f9; color: #334155; font-size: 11px; font-weight: 800;
            padding: 7px 11px; border-radius: 10px; cursor: pointer;
        }

        /* Quick Chips */
        .sm-quick-chips { display: grid; grid-template-columns: repeat(5, minmax(0, 1fr)); gap: 7px; margin-top: 9px; }
        .sm-chip {
            border: 1.5px solid var(--sm-border); background: #f8fafc; color: #1e293b;
            border-radius: 999px; padding: 8px 2px; font-size: 12px; font-weight: 800;
            cursor: pointer; font-variant-numeric: tabular-nums;
            transition: all 0.14s ease; white-space: nowrap;
        }
        .sm-chip:hover, .sm-chip.active-chip {
            border-color: var(--sm-primary); background: #eff6ff; color: var(--sm-primary-dark);
            transform: translateY(-1px);
        }

        /* Live User Verify Card */
        .sm-verify-box {
            margin-top: 8px; padding: 10px 12px; border-radius: 13px;
            font-size: 12.5px; font-weight: 700; display: none;
            align-items: center; gap: 10px; line-height: 1.35; word-break: break-word;
        }
        .sm-verify-box.valid { display: flex; background: var(--sm-accent-soft); color: #065f46; border: 1px solid #6ee7b7; }
        .sm-verify-box.invalid { display: flex; background: var(--sm-danger-soft); color: #b91c1c; border: 1px solid #fecaca; }
        .sm-verify-box.checking { display: flex; background: #eff6ff; color: var(--sm-primary-dark); border: 1px solid #bfdbfe; }
        .sm-verify-avatar {
            width: 32px; height: 32px; border-radius: 999px;
            background: linear-gradient(135deg, #10b981, #059669); color: #ffffff;
            display: grid; place-items: center; font-weight: 800; font-size: 13px; flex-shrink: 0;
        }
        .sm-verify-text { min-width: 0; flex: 1 1 auto; }
        .sm-verify-text strong { display: block; font-size: 13px; color: #064e3b; }
        .sm-verify-text small { display: block; font-size: 11.5px; color: #047857; font-weight: 700; }

        /* Calculation Summary Panel */
        .sm-calc-panel {
            background: linear-gradient(135deg, #f8faff 0%, #f0fdf4 100%);
            border: 1.5px solid #cbd5e1; border-radius: 18px;
            padding: 14px 16px; margin-bottom: 16px;
            font-size: 13px; font-variant-numeric: tabular-nums;
        }
        .sm-calc-line {
            display: flex; justify-content: space-between; align-items: baseline;
            gap: 10px; margin-bottom: 7px; color: #475569; font-weight: 700;
        }
        .sm-calc-line strong { text-align: right; white-space: nowrap; }
        .sm-calc-line.total {
            border-top: 1px dashed #93c5fd; padding-top: 9px; margin-bottom: 0;
            font-size: 15px; font-weight: 800; color: var(--sm-primary-dark);
        }
        .sm-calc-line.remain {
            margin-top: 7px; margin-bottom: 0; padding-top: 7px;
            border-top: 1px dotted #cbd5e1; font-size: 12px; color: #047857; font-weight: 700;
        }
        .sm-calc-line.remain.insufficient { color: var(--sm-danger); }

        /* Primary CTA Button */
        .sm-submit-btn {
            width: 100%; height: 54px; border: none; border-radius: 16px;
            background: linear-gradient(135deg, #2563eb 0%, #0284c7 100%);
            color: #ffffff; font-size: 15.5px; font-weight: 800; letter-spacing: 0.35px;
            cursor: pointer; display: flex; align-items: center; justify-content: center; gap: 9px;
            box-shadow: 0 14px 26px -10px rgba(37, 99, 235, 0.72), inset 0 1px 1px rgba(255,255,255,0.35);
            transition: transform 0.14s ease, box-shadow 0.16s ease, opacity 0.15s ease;
        }
        .sm-submit-btn:hover { transform: translateY(-1px); }
        .sm-submit-btn:active { transform: scale(0.985); }
        .sm-submit-btn:disabled { opacity: 0.65; cursor: not-allowed; }
        .sm-btn-spinner {
            width: 17px; height: 17px;
            border: 2.5px solid rgba(255, 255, 255, 0.35); border-top-color: #ffffff;
            border-radius: 50%; animation: smSpin 0.65s linear infinite; display: none;
        }
        .sm-submit-btn.loading .sm-btn-spinner { display: inline-block; }
        .sm-submit-btn.loading .sm-btn-icon { display: none; }

        .sm-security-note {
            margin-top: 12px; display: flex; align-items: center; justify-content: center; gap: 6px;
            font-size: 11.5px; font-weight: 600; color: var(--sm-muted); text-align: center;
        }

        /* bKash-Style Confirmation Bottom Sheet / Modal */
        .sm-modal-backdrop {
            position: fixed; inset: 0;
            background: rgba(15, 23, 42, 0.68);
            backdrop-filter: blur(5px); -webkit-backdrop-filter: blur(5px);
            display: none; align-items: flex-end; justify-content: center;
            padding: 12px 12px calc(16px + env(safe-area-inset-bottom));
            z-index: 1300;
        }
        @media (min-width: 560px) { .sm-modal-backdrop { align-items: center; padding: 18px; } }
        .sm-modal-backdrop.open { display: flex; }

        .sm-modal-card {
            width: 100%; max-width: 430px;
            background: #ffffff; border-radius: 26px; overflow: hidden;
            box-shadow: 0 28px 60px rgba(15, 23, 42, 0.38);
            animation: smSheetUp 0.22s cubic-bezier(0.22, 1, 0.36, 1);
        }
        @keyframes smSheetUp {
            from { opacity: 0; transform: translateY(36px) scale(0.97); }
            to { opacity: 1; transform: translateY(0) scale(1); }
        }

        .sm-modal-head {
            background: linear-gradient(135deg, #0f172a 0%, #1d4ed8 65%, #0284c7 100%);
            color: #ffffff; padding: 18px 20px;
            display: flex; align-items: center; justify-content: space-between; gap: 10px;
        }
        .sm-modal-head h3 { font-size: 17px; font-weight: 800; line-height: 1.25; }
        .sm-modal-head small { display: block; font-size: 11.5px; color: #bfdbfe; font-weight: 600; margin-top: 2px; }
        .sm-modal-close {
            border: 1px solid rgba(255,255,255,0.28); background: rgba(255, 255, 255, 0.16);
            color: #ffffff; width: 34px; height: 34px; border-radius: 999px;
            font-size: 18px; font-weight: 800; cursor: pointer; display: grid; place-items: center; flex-shrink: 0;
        }

        .sm-modal-body { padding: 16px 20px 20px; }
        .sm-confirm-grid {
            background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 16px;
            padding: 6px 14px; margin-bottom: 12px;
        }
        .sm-confirm-row {
            display: flex; justify-content: space-between; gap: 12px;
            padding: 9px 0; border-bottom: 1px dashed #e2e8f0;
            font-size: 13.5px; font-variant-numeric: tabular-nums;
        }
        .sm-confirm-row:last-child { border-bottom: none; }
        .sm-confirm-row span { color: var(--sm-muted); font-weight: 600; }
        .sm-confirm-row strong { color: var(--sm-navy); font-weight: 800; text-align: right; word-break: break-word; }

        .sm-notify-hint {
            padding: 9px 12px; background: #eff6ff; border: 1px solid #bfdbfe;
            border-radius: 12px; font-size: 11.5px; font-weight: 700; color: #1e40af;
            display: flex; align-items: center; gap: 8px; margin-bottom: 14px;
        }

        /* bKash-Style Tap & Hold Bar */
        .sm-hold-wrap {
            position: relative;
            width: 100%;
            height: 62px;
            border-radius: 999px;
            background: linear-gradient(135deg, #1d4ed8 0%, #0284c7 100%);
            box-shadow: 0 14px 28px -10px rgba(29, 78, 216, 0.72), inset 0 1px 1px rgba(255,255,255,0.35);
            overflow: hidden;
            cursor: pointer;
            border: none;
            display: flex;
            align-items: center;
            justify-content: center;
            user-select: none;
            -webkit-user-select: none;
            -webkit-touch-callout: none;
            touch-action: none;
            transition: transform 0.14s ease, background 0.2s ease;
        }
        .sm-hold-wrap:active { transform: scale(0.985); }
        .sm-hold-wrap.completed {
            background: linear-gradient(135deg, #059669 0%, #10b981 100%);
            box-shadow: 0 14px 28px -10px rgba(5, 150, 105, 0.78);
        }
        .sm-hold-progress {
            position: absolute;
            top: 0; left: 0; bottom: 0;
            width: 0%;
            background: linear-gradient(90deg, rgba(16, 185, 129, 0.92), rgba(5, 150, 105, 0.98));
            z-index: 1;
            transition: width 0.18s ease-out;
        }
        .sm-hold-wrap.holding .sm-hold-progress {
            transition: width 1.25s linear;
            width: 100%;
        }
        .sm-hold-wrap.completed .sm-hold-progress {
            width: 100%;
            transition: none;
        }
        .sm-hold-content {
            position: relative; z-index: 2;
            display: flex; align-items: center; justify-content: center; gap: 11px;
            color: #ffffff; font-size: 15.5px; font-weight: 800; letter-spacing: 0.2px;
            pointer-events: none;
        }
        .sm-hold-icon-ring {
            width: 36px; height: 36px; border-radius: 50%;
            background: rgba(255, 255, 255, 0.22);
            border: 1.5px solid rgba(255, 255, 255, 0.55);
            display: grid; place-items: center;
            animation: smRingPulse 1.8s infinite;
        }
        .sm-hold-wrap.holding .sm-hold-icon-ring,
        .sm-hold-wrap.completed .sm-hold-icon-ring {
            animation: none;
            background: rgba(255, 255, 255, 0.3);
        }
        @keyframes smRingPulse {
            0%, 100% { box-shadow: 0 0 0 0 rgba(255, 255, 255, 0.45); }
            50% { box-shadow: 0 0 0 8px rgba(255, 255, 255, 0); }
        }
        .sm-hold-sub {
            text-align: center; font-size: 11.5px; font-weight: 700;
            color: var(--sm-muted); margin-top: 8px; min-height: 16px;
        }
        .sm-hold-sub.warn { color: #b45309; }
        .sm-modal-cancel-link {
            width: 100%; margin-top: 10px; height: 42px;
            border: 1.5px solid #cbd5e1; border-radius: 12px;
            background: #ffffff; color: #475569; font-size: 13.5px; font-weight: 800;
            cursor: pointer;
        }

        /* Exact Add Money Floating Pro Bottom Nav */
        .user-bottom-nav {
            position: fixed !important;
            left: 50% !important;
            bottom: max(10px, env(safe-area-inset-bottom)) !important;
            transform: translateX(-50%) !important;
            width: min(calc(100% - 18px), 740px);
            min-height: 68px;
            padding: 6px 8px;
            display: grid !important;
            grid-template-columns: repeat(5, minmax(0, 1fr));
            align-items: center;
            gap: 4px;
            background: linear-gradient(145deg, rgba(15, 23, 42, 0.98), rgba(23, 37, 84, 0.98));
            border: 1px solid rgba(125, 211, 252, 0.3) !important;
            border-radius: 25px;
            box-shadow: 0 20px 46px rgba(15, 23, 42, 0.48), 0 6px 18px rgba(14, 165, 233, 0.2) !important;
            backdrop-filter: saturate(190%) blur(22px);
            -webkit-backdrop-filter: saturate(190%) blur(22px);
            z-index: 1100 !important;
            visibility: visible !important;
            opacity: 1 !important;
            pointer-events: auto !important;
        }
        .user-bottom-nav a {
            position: relative;
            width: 100%; min-width: 0; min-height: 54px;
            border-radius: 18px;
            display: flex !important; flex-direction: column;
            align-items: center; justify-content: center; gap: 3px;
            color: #94a3b8; text-decoration: none;
            font-size: 10.5px; line-height: 1.15; font-weight: 700;
            visibility: visible !important; opacity: 1 !important;
            transition: color .2s ease, background-color .2s ease, transform .16s ease, box-shadow .2s ease;
        }
        .user-bottom-nav a i { font-size: 18.5px; }
        .user-bottom-nav a.active {
            color: #ffffff;
            background: linear-gradient(145deg, #2563eb 0%, #0284c7 100%);
            box-shadow: 0 10px 24px -4px rgba(2, 132, 199, 0.72), inset 0 1px 1px rgba(255,255,255,0.45);
        }
        .user-bottom-nav a:not(.active):hover { color: #f8fafc; background: rgba(255, 255, 255, 0.08); }
        .user-bottom-nav a:active { transform: scale(.93); }

        @media (max-width: 390px) {
            .sm-card { padding: 16px 12px 20px; border-radius: 22px; }
            .sm-selector-block { padding: 10px; }
            .sm-pill-row { gap: 6px; }
            .sm-pill-item { padding: 9px 7px; gap: 6px; }
            .sm-pill-meta strong { font-size: 11.5px; }
            .sm-pill-meta small { font-size: 11.5px; }
            .sm-quick-chips { gap: 4px; }
            .sm-chip { font-size: 11px; padding: 7px 1px; }
        }
    </style>
</head>
<body>

<!-- Exact Dashboard Header -->
<header class="app-header" id="persistentAppHeader">
    <div class="header-left">
        <a href="{{ $hdrProfileUrl }}" class="avatar-ring" title="Profile" aria-label="Profile">
            @if($hdrAvatarUrl)
                <img src="{{ $hdrAvatarUrl }}" alt="Profile" onerror="this.style.display='none'; if(this.nextElementSibling) this.nextElementSibling.style.display='block';">
                <i class="fa-solid fa-user" style="display:none;" aria-hidden="true"></i>
            @else
                <i class="fa-solid fa-user" aria-hidden="true"></i>
            @endif
        </a>
    </div>

    <a href="{{ $hdrDashboardUrl }}" class="header-brand-center">
        <div class="header-brand">{{ $displaySiteName }}</div>
    </a>

    <div class="header-right">
        <a href="{{ $hdrNotifUrl }}" class="pro-icon-btn" title="Notifications" aria-label="Notifications">
            <i class="fa-regular fa-comment-dots" style="font-size:18px;" aria-hidden="true"></i>
            @if($hdrUnread > 0)
                <span class="pro-notif-badge">{{ $hdrUnread > 99 ? '99+' : $hdrUnread }}</span>
            @endif
        </a>

        <a href="{{ $hdrDashboardUrl }}" class="pro-level-btn" title="{{ $displaySiteName }}" aria-label="{{ $displaySiteName }}">
            @if($displayLogoUrl)
                <img src="{{ $displayLogoUrl }}" alt="{{ $displaySiteName }}" onerror="this.style.display='none'; if(this.nextElementSibling) this.nextElementSibling.style.display='block';">
                <i class="fa-solid fa-crown" style="display:none;" aria-hidden="true"></i>
            @else
                <i class="fa-solid fa-crown" aria-hidden="true"></i>
            @endif
        </a>
    </div>
</header>

<div class="sm-container">
    @if(session('error'))
        <div class="sm-alert error" id="serverErrorAlert" role="alert"><i class="fa-solid fa-circle-exclamation" aria-hidden="true"></i><span>{{ session('error') }}</span></div>
    @endif

    @if(session('success'))
        <div class="sm-alert success" id="serverSuccessAlert" role="status"><i class="fa-solid fa-circle-check" aria-hidden="true"></i><span>{{ session('success') }}</span></div>
    @endif

    @if($errors->any())
        <div class="sm-alert error" id="serverValidationAlert" role="alert"><i class="fa-solid fa-circle-exclamation" aria-hidden="true"></i><span>{{ $errors->first() }}</span></div>
    @endif

    <div class="sm-alert error" id="clientInlineError" role="alert" aria-live="polite" style="display: none;"></div>

    <div class="sm-card">
        <div class="sm-card-header">
            <div class="sm-title-wrap">
                <div class="sm-header-icon">
                    <i class="fa-solid fa-paper-plane" style="font-size:19px;" aria-hidden="true"></i>
                </div>
                <div style="min-width:0;">
                    <h1 class="sm-card-title">Send Money</h1>
                    <p class="sm-card-subtitle">Instant Wallet-to-Wallet Auto Transfer</p>
                </div>
            </div>
            <span class="sm-auto-badge"><span class="sm-live-dot"></span>INSTANT AUTO</span>
        </div>

        <form action="{{ route('user.send-money.store') }}" method="POST" id="sendMoneyForm" autocomplete="off" novalidate>
            @csrf

            <div class="sm-route-wrapper">
                <!-- Step 1: Sender Wallet -->
                <div class="sm-selector-block top">
                    <div class="sm-selector-head">
                        <span class="sm-selector-label">আপনার কোন ব্যালেন্স থেকে কাটবে (From Wallet):</span>
                        <div class="sm-head-right">
                            <button type="button" class="sm-refresh-bal-btn" id="refreshBalanceBtn" onclick="smRefreshLiveBalance(true)" title="লাইভ ব্যালেন্স রিফ্রেশ করুন" aria-label="Refresh Live Balance">
                                <i class="fa-solid fa-rotate-right" style="font-size:13px;" aria-hidden="true"></i>
                            </button>
                            <span class="sm-step-tag">Step 1 • Sender</span>
                        </div>
                    </div>
                    <div class="sm-pill-row">
                        <label class="sm-pill-item" id="fromPillMain">
                            <input type="radio" name="from_wallet" value="main" {{ old('from_wallet', 'main') === 'main' ? 'checked' : '' }} onchange="smSyncAll()">
                            <div class="sm-pill-meta">
                                <strong>Main Balance</strong>
                                <small id="fromMainBalText">৳{{ number_format($mainBal, 2) }}</small>
                            </div>
                        </label>

                        <label class="sm-pill-item" id="fromPillDrive">
                            <input type="radio" name="from_wallet" value="drive" {{ old('from_wallet') === 'drive' ? 'checked' : '' }} onchange="smSyncAll()">
                            <div class="sm-pill-meta">
                                <strong>Drive Balance</strong>
                                <small id="fromDriveBalText">৳{{ number_format($driveBal, 2) }}</small>
                            </div>
                        </label>
                    </div>
                    <div class="sm-sync-note" id="liveBalanceStatus"></div>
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
                    <label for="recipientUsername" class="sm-field-label">Recipient Username / Number</label>
                    <span class="sm-field-hint">Active Registered User</span>
                </div>
                <div class="sm-input-wrap">
                    <span class="sm-input-icon"><i class="fa-regular fa-user" aria-hidden="true"></i></span>
                    <input
                        type="text"
                        name="recipient_username"
                        id="recipientUsername"
                        class="sm-input"
                        placeholder="রেজিস্টার্ড ইউজারনেম বা নম্বর লিখুন"
                        value="{{ old('recipient_username') }}"
                        maxlength="100"
                        autocapitalize="none"
                        spellcheck="false"
                        oninput="smScheduleVerify()"
                        onblur="smRunVerifyNow()"
                        required
                    >
                </div>
                <div id="userVerifyBox" class="sm-verify-box" aria-live="polite"></div>
            </div>

            <!-- Transfer Amount + Quick Chips -->
            <div class="sm-field">
                <div class="sm-field-header">
                    <label for="transferAmount" class="sm-field-label">Transfer Amount (৳)</label>
                    <button type="button" class="sm-max-btn" onclick="smPickMaxAmount()">MAX</button>
                </div>
                <div class="sm-input-wrap">
                    <span class="sm-input-icon" style="font-weight:800;font-size:17px;">৳</span>
                    <input
                        type="number"
                        name="amount"
                        id="transferAmount"
                        class="sm-input"
                        inputmode="decimal"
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
                    <span class="sm-field-hint" id="noteCountText">0/255</span>
                </div>
                <div class="sm-input-wrap">
                    <span class="sm-input-icon"><i class="fa-regular fa-note-sticky" aria-hidden="true"></i></span>
                    <input
                        type="text"
                        name="note"
                        id="transferNote"
                        class="sm-input"
                        maxlength="255"
                        placeholder="নোট বা রেফারেন্স লিখুন"
                        value="{{ old('note') }}"
                        oninput="smUpdateNoteCount()"
                    >
                </div>
            </div>

            <!-- Security PIN -->
            <div class="sm-field">
                <div class="sm-field-header">
                    <label for="securityPin" class="sm-field-label">Security PIN</label>
                    <span class="sm-field-hint">4–6 digits</span>
                </div>
                <div class="sm-input-wrap">
                    <span class="sm-input-icon"><i class="fa-solid fa-lock" aria-hidden="true"></i></span>
                    <input
                        type="password"
                        name="pin"
                        id="securityPin"
                        class="sm-input has-right-btn"
                        inputmode="numeric"
                        pattern="[0-9]{4,6}"
                        minlength="4"
                        maxlength="6"
                        placeholder="••••"
                        autocomplete="new-password"
                        oninput="this.value=this.value.replace(/\D+/g,'').slice(0,6); smClearError();"
                        required
                    >
                    <button type="button" class="sm-pin-toggle" id="togglePinBtn" onclick="smTogglePin()">SHOW</button>
                </div>
            </div>

            <button type="submit" id="openConfirmBtn" class="sm-submit-btn">
                <span class="sm-btn-spinner" aria-hidden="true"></span>
                <i class="fa-solid fa-paper-plane sm-btn-icon" aria-hidden="true"></i>
                <span id="openConfirmBtnText">SEND MONEY NOW</span>
            </button>

            <div class="sm-security-note">
                <i class="fa-solid fa-shield-halved" aria-hidden="true"></i>
                <span>PIN-সুরক্ষিত ও ইনস্ট্যান্ট অটো ট্রান্সফার (উভয় ইউজারে পুশ অ্যালার্ট)</span>
            </div>
        </form>
    </div>
</div>

<!-- bKash-Style Tap & Hold Confirmation Sheet -->
<div class="sm-modal-backdrop" id="confirmTransferModal" role="dialog" aria-modal="true" aria-labelledby="confirmModalTitle" onclick="if(event.target===this) smCloseConfirmModal()">
    <div class="sm-modal-card">
        <div class="sm-modal-head">
            <div>
                <h3 id="confirmModalTitle">Confirm Send Money</h3>
                <small>তথ্য যাচাই করে নিচে ট্যাপ করে ধরে রাখুন</small>
            </div>
            <button type="button" class="sm-modal-close" onclick="smCloseConfirmModal()" aria-label="Close">&times;</button>
        </div>
        <div class="sm-modal-body">
            <div class="sm-confirm-grid">
                <div class="sm-confirm-row">
                    <span>Recipient</span>
                    <strong id="cfRecipient">-</strong>
                </div>
                <div class="sm-confirm-row" id="cfNameRow" style="display: none;">
                    <span>Account Name</span>
                    <strong id="cfRecipientName">-</strong>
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
                <div class="sm-confirm-row">
                    <span>Total Deduct</span>
                    <strong id="cfTotal" style="color:#1d4ed8;font-size:16px;">৳0.00</strong>
                </div>
            </div>

            <div class="sm-notify-hint">
                <i class="fa-solid fa-bell" aria-hidden="true"></i>
                <span>সফল হলে আপনার ও প্রাপকের অ্যাকাউন্টে সাথে সাথে পুশ নোটিফিকেশন যাবে।</span>
            </div>

            <button type="button" class="sm-hold-wrap" id="holdConfirmBtn" aria-label="Hold to confirm Send Money">
                <span class="sm-hold-progress" aria-hidden="true"></span>
                <span class="sm-hold-content">
                    <span class="sm-hold-icon-ring">
                        <i class="fa-solid fa-paper-plane" id="holdConfirmIcon" aria-hidden="true"></i>
                    </span>
                    <span id="holdConfirmText">ট্যাপ করে ধরে রাখুন</span>
                </span>
            </button>
            <div class="sm-hold-sub" id="holdHintText">নিশ্চিত করতে বাটনটি ১.৩ সেকেন্ড চেপে ধরে রাখুন</div>

            <button type="button" class="sm-modal-cancel-link" onclick="smCloseConfirmModal()">বাতিল করুন (Cancel)</button>
        </div>
    </div>
</div>

<!-- Exact Add Money Floating Pro 5-Tab Bottom Navigation Bar -->
<nav class="user-bottom-nav" id="sendMoneyBottomNav" aria-label="User main navigation">
    <a href="{{ $hdrDashboardUrl }}" data-nav-key="home">
        <i class="fa-solid fa-house" aria-hidden="true"></i>
        <span>Home</span>
    </a>
    <a href="{{ url('/user/tally-khata') }}" data-nav-key="tally">
        <i class="fa-solid fa-book-open" aria-hidden="true"></i>
        <span>টালিখাতা</span>
    </a>
    <a href="{{ $hdrAddMoneyUrl }}" class="active" data-nav-key="add-money">
        <i class="fa-solid fa-wallet" aria-hidden="true"></i>
        <span>Add Money</span>
    </a>
    <a href="{{ $hdrHistoryUrl }}" data-nav-key="history">
        <i class="fa-solid fa-clock-rotate-left" aria-hidden="true"></i>
        <span>History</span>
    </a>
    <a href="{{ $hdrProfileUrl }}" data-nav-key="profile">
        <i class="fa-solid fa-user" aria-hidden="true"></i>
        <span>Profile</span>
    </a>
</nav>

<script>
(function () {
    const SM_WALLETS = {
        main: Number(@json($mainBal)) || 0,
        drive: Number(@json($driveBal)) || 0
    };
    const SM_RATE_PER_1000 = Number(@json($ratePer1000)) || 0;
    const SM_CHECK_URL = @json(route('user.check-username'));
    const SM_LIVE_BAL_URL = @json($liveBalanceUrl);
    const HOLD_DURATION_MS = 1250;

    let smVerifiedUsername = '';
    let smVerifiedName = '';
    let smVerifyTimer = null;
    let smVerifySeq = 0;
    let smConfirmedOnce = false;
    let smBalanceFetching = false;
    let smHoldTimer = null;
    let smIsHolding = false;

    function round2(val) {
        return Math.round((Number(val) || 0) * 100) / 100;
    }

    function parseBal(value) {
        if (value === null || value === undefined) return null;
        if (typeof value === 'number') return isFinite(value) ? round2(value) : null;
        const bnDigits = '০১২৩৪৫৬৭৮৯';
        let str = String(value).replace(/[০-৯]/g, function (d) {
            return String(bnDigits.indexOf(d));
        });
        str = str.replace(/[^0-9.-]/g, '');
        if (str === '' || str === '-' || str === '.') return null;
        const num = parseFloat(str);
        return isFinite(num) ? round2(num) : null;
    }

    function fmtBdt(num) {
        return '৳' + round2(num).toLocaleString('en-US', {
            minimumFractionDigits: 2,
            maximumFractionDigits: 2
        });
    }

    function calcCharge(amt) {
        return round2((amt / 1000) * SM_RATE_PER_1000);
    }

    function getFromWallet() {
        const el = document.querySelector('input[name="from_wallet"]:checked');
        return el && el.value === 'drive' ? 'drive' : 'main';
    }

    function getToWallet() {
        const el = document.querySelector('input[name="to_wallet"]:checked');
        return el && el.value === 'main' ? 'main' : 'drive';
    }

    function ensureSendMoneyNavVisible() {
        const nav = document.getElementById('sendMoneyBottomNav');
        if (nav) {
            nav.style.display = 'grid';
            nav.style.visibility = 'visible';
            nav.style.opacity = '1';
            nav.style.transform = 'translateX(-50%)';
        }
    }

    function resetHoldButton() {
        smIsHolding = false;
        if (smHoldTimer) {
            clearTimeout(smHoldTimer);
            smHoldTimer = null;
        }
        const holdBtn = document.getElementById('holdConfirmBtn');
        const holdText = document.getElementById('holdConfirmText');
        const holdIcon = document.getElementById('holdConfirmIcon');
        const holdHint = document.getElementById('holdHintText');
        if (holdBtn) {
            holdBtn.classList.remove('holding', 'completed');
            holdBtn.disabled = false;
        }
        if (holdText) holdText.textContent = 'ট্যাপ করে ধরে রাখুন';
        if (holdIcon) holdIcon.className = 'fa-solid fa-paper-plane';
        if (holdHint) {
            holdHint.classList.remove('warn');
            holdHint.textContent = 'নিশ্চিত করতে বাটনটি ১.৩ সেকেন্ড চেপে ধরে রাখুন';
        }
    }

    function resetSubmitState() {
        smConfirmedOnce = false;
        resetHoldButton();
        const mainBtn = document.getElementById('openConfirmBtn');
        const mainBtnText = document.getElementById('openConfirmBtnText');
        if (mainBtn) {
            mainBtn.disabled = false;
            mainBtn.classList.remove('loading');
        }
        if (mainBtnText) mainBtnText.textContent = 'SEND MONEY NOW';
    }

    function paintWalletBalances() {
        const mainEl = document.getElementById('fromMainBalText');
        const driveEl = document.getElementById('fromDriveBalText');
        if (mainEl) mainEl.textContent = fmtBdt(SM_WALLETS.main);
        if (driveEl) driveEl.textContent = fmtBdt(SM_WALLETS.drive);
    }

    window.smRefreshLiveBalance = function (showFeedback) {
        if (smBalanceFetching || !SM_LIVE_BAL_URL) return Promise.resolve();
        smBalanceFetching = true;

        const btn = document.getElementById('refreshBalanceBtn');
        const statusEl = document.getElementById('liveBalanceStatus');
        if (btn) btn.classList.add('spinning');
        if (showFeedback && statusEl) statusEl.textContent = 'লাইভ ব্যালেন্স আপডেট হচ্ছে...';

        const sep = SM_LIVE_BAL_URL.indexOf('?') === -1 ? '?' : '&';
        return fetch(SM_LIVE_BAL_URL + sep + '_t=' + Date.now(), {
            method: 'GET',
            cache: 'no-store',
            credentials: 'same-origin',
            headers: {
                'Accept': 'application/json',
                'X-Requested-With': 'XMLHttpRequest'
            }
        })
        .then(function (resp) {
            if (!resp.ok) throw new Error('http_' + resp.status);
            return resp.json();
        })
        .then(function (data) {
            if (!data || typeof data !== 'object') return;
            const b = data.balances && typeof data.balances === 'object' ? data.balances : data;

            const parsedMain =
                parseBal(b.main_raw) ?? parseBal(data.main_raw) ??
                parseBal(b.balance) ?? parseBal(data.balance) ??
                parseBal(b.main) ?? parseBal(data.main);

            const parsedDrive =
                parseBal(b.drive_raw) ?? parseBal(data.drive_raw) ??
                parseBal(b.drive_balance) ?? parseBal(data.drive_balance) ??
                parseBal(b.drive) ?? parseBal(data.drive);

            if (parsedMain !== null) SM_WALLETS.main = parsedMain;
            if (parsedDrive !== null) SM_WALLETS.drive = parsedDrive;

            paintWalletBalances();
            window.smSyncAll();

            if (statusEl) {
                const now = new Date();
                statusEl.textContent = 'লাইভ আপডেট: ' +
                    String(now.getHours()).padStart(2, '0') + ':' +
                    String(now.getMinutes()).padStart(2, '0') + ':' +
                    String(now.getSeconds()).padStart(2, '0');
            }
        })
        .catch(function () {
            if (showFeedback && statusEl) statusEl.textContent = 'ব্যালেন্স রিফ্রেশ করা যায়নি, আবার চেষ্টা করুন।';
        })
        .finally(function () {
            smBalanceFetching = false;
            if (btn) btn.classList.remove('spinning');
        });
    };

    window.smClearError = function () {
        const errEl = document.getElementById('clientInlineError');
        if (errEl) {
            errEl.textContent = '';
            errEl.style.display = 'none';
        }
    };

    function smShowError(msg) {
        const errEl = document.getElementById('clientInlineError');
        if (!errEl) return;
        errEl.textContent = msg;
        errEl.style.display = 'flex';
        errEl.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
    }

    window.smUpdateNoteCount = function () {
        const noteEl = document.getElementById('transferNote');
        const countEl = document.getElementById('noteCountText');
        if (noteEl && countEl) countEl.textContent = noteEl.value.length + '/255';
    };

    window.smSyncAll = function () {
        smClearError();

        const fromW = getFromWallet();
        const toW = getToWallet();
        const fromLabel = fromW === 'drive' ? 'Drive' : 'Main';
        const toLabel = toW === 'drive' ? 'Drive' : 'Main';

        document.getElementById('fromPillMain').classList.toggle('active-from', fromW === 'main');
        document.getElementById('fromPillDrive').classList.toggle('active-from', fromW === 'drive');
        document.getElementById('toPillDrive').classList.toggle('active-to', toW === 'drive');
        document.getElementById('toPillMain').classList.toggle('active-to', toW === 'main');

        document.getElementById('routeBannerText').textContent =
            'My ' + fromLabel + ' Balance → Receiver ' + toLabel + ' Balance';

        const amtInput = document.getElementById('transferAmount');
        const rawVal = amtInput ? parseFloat(amtInput.value) : 0;
        const amt = (!isNaN(rawVal) && rawVal > 0) ? round2(rawVal) : 0;
        const charge = calcCharge(amt);
        const total = round2(amt + charge);
        const currentBal = round2(SM_WALLETS[fromW] || 0);
        const remain = round2(currentBal - total);

        document.getElementById('calcSendAmount').textContent = fmtBdt(amt);
        document.getElementById('calcChargeAmount').textContent = fmtBdt(charge);
        document.getElementById('calcTotalLabel').textContent = 'Total Deduct (From ' + fromLabel + ')';
        document.getElementById('calcTotalDeduct').textContent = fmtBdt(total);
        document.getElementById('calcRemainLabel').textContent = 'Remaining ' + fromLabel + ' Balance';

        const remainRow = document.getElementById('calcRemainRow');
        const remainVal = document.getElementById('calcRemainVal');
        if (remain < 0) {
            remainRow.classList.add('insufficient');
            remainVal.textContent = 'Insufficient (' + fmtBdt(currentBal) + ')';
        } else {
            remainRow.classList.remove('insufficient');
            remainVal.textContent = fmtBdt(remain);
        }

        document.querySelectorAll('.sm-chip').forEach(function (chip) {
            const chipAmt = Number(chip.getAttribute('data-amt')) || 0;
            chip.classList.toggle('active-chip', amt > 0 && amt === chipAmt);
        });
    };

    window.smPickAmount = function (val) {
        const amtInput = document.getElementById('transferAmount');
        if (amtInput) amtInput.value = String(round2(val));
        window.smSyncAll();
    };

    window.smPickMaxAmount = function () {
        const fromW = getFromWallet();
        const bal = round2(SM_WALLETS[fromW] || 0);
        if (bal < 1) {
            smShowError('আপনার নির্বাচিত ওয়ালেটে পর্যাপ্ত ব্যালেন্স নেই।');
            return;
        }
        const divisor = 1 + (SM_RATE_PER_1000 / 1000);
        let maxAmt = Math.floor((bal / divisor) * 100) / 100;
        let guard = 0;
        while (maxAmt > 0 && round2(maxAmt + calcCharge(maxAmt)) > bal && guard < 10) {
            maxAmt = round2(maxAmt - 0.01);
            guard++;
        }
        if (maxAmt < 1) {
            smShowError('চার্জ বাদে সর্বনিম্ন ৳1.00 পাঠানোর মতো ব্যালেন্স নেই।');
            return;
        }
        window.smPickAmount(maxAmt);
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

    function renderVerifyBox(box, state, primaryText, secondaryText, avatarChar) {
        while (box.firstChild) box.removeChild(box.firstChild);
        box.className = 'sm-verify-box' + (state ? (' ' + state) : '');
        if (!state) return;

        if (state === 'valid' && avatarChar) {
            const avatar = document.createElement('div');
            avatar.className = 'sm-verify-avatar';
            avatar.textContent = avatarChar;
            box.appendChild(avatar);

            const wrap = document.createElement('div');
            wrap.className = 'sm-verify-text';
            const strong = document.createElement('strong');
            strong.textContent = primaryText;
            wrap.appendChild(strong);

            if (secondaryText) {
                const small = document.createElement('small');
                small.textContent = secondaryText;
                wrap.appendChild(small);
            }
            box.appendChild(wrap);
            return;
        }

        const span = document.createElement('span');
        span.textContent = primaryText;
        box.appendChild(span);
    }

    function runUsernameCheck() {
        const userInput = document.getElementById('recipientUsername');
        const box = document.getElementById('userVerifyBox');
        if (!userInput || !box) return Promise.resolve(false);

        const clean = userInput.value.trim().replace(/^@+/, '');
        smVerifiedUsername = '';
        smVerifiedName = '';
        const seq = ++smVerifySeq;

        if (!clean) {
            renderVerifyBox(box, '', '');
            return Promise.resolve(false);
        }

        renderVerifyBox(box, 'checking', 'ইউজার যাচাই করা হচ্ছে...');
        const url = SM_CHECK_URL + (SM_CHECK_URL.indexOf('?') === -1 ? '?' : '&') + 'username=' + encodeURIComponent(clean);

        return fetch(url, {
            method: 'GET',
            cache: 'no-store',
            credentials: 'same-origin',
            headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }
        })
        .then(function (resp) { return resp.json(); })
        .then(function (data) {
            if (seq !== smVerifySeq) return false;
            if (data && data.valid) {
                smVerifiedUsername = String(data.username || clean);
                smVerifiedName = String(data.name || '');
                const initial = (smVerifiedName || smVerifiedUsername).trim().charAt(0).toUpperCase() || 'U';
                const title = smVerifiedName && smVerifiedName !== smVerifiedUsername
                    ? smVerifiedName + ' (@' + smVerifiedUsername + ')'
                    : '@' + smVerifiedUsername;
                renderVerifyBox(box, 'valid', title, 'Verified Registered User (Active)', initial);
                return true;
            }
            renderVerifyBox(box, 'invalid', '✕ ' + ((data && data.message) || 'রেজিস্টার্ড ইউজার পাওয়া যায়নি!'));
            return false;
        })
        .catch(function () {
            if (seq !== smVerifySeq) return false;
            renderVerifyBox(box, 'invalid', '✕ ইউজার যাচাই করতে সমস্যা হয়েছে।');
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

    window.smOpenConfirmModal = function () {
        resetHoldButton();
        const modal = document.getElementById('confirmTransferModal');
        if (modal) {
            modal.classList.add('open');
            document.body.style.overflow = 'hidden';
        }
    };

    window.smCloseConfirmModal = function () {
        if (smConfirmedOnce) return;
        resetHoldButton();
        const modal = document.getElementById('confirmTransferModal');
        if (modal) {
            modal.classList.remove('open');
            document.body.style.overflow = '';
        }
    };

    function executeConfirmedTransfer() {
        if (smConfirmedOnce) return;
        smConfirmedOnce = true;

        if (navigator.vibrate) {
            try { navigator.vibrate(45); } catch (e) {}
        }

        const holdBtn = document.getElementById('holdConfirmBtn');
        const holdText = document.getElementById('holdConfirmText');
        const holdIcon = document.getElementById('holdConfirmIcon');
        const holdHint = document.getElementById('holdHintText');
        const mainBtn = document.getElementById('openConfirmBtn');
        const mainBtnText = document.getElementById('openConfirmBtnText');

        if (holdBtn) {
            holdBtn.classList.remove('holding');
            holdBtn.classList.add('completed');
            holdBtn.disabled = true;
        }
        if (holdText) holdText.textContent = 'পাঠানো হচ্ছে...';
        if (holdIcon) holdIcon.className = 'fa-solid fa-check';
        if (holdHint) holdHint.textContent = 'অনুগ্রহ করে অপেক্ষা করুন...';

        if (mainBtn) {
            mainBtn.disabled = true;
            mainBtn.classList.add('loading');
        }
        if (mainBtnText) mainBtnText.textContent = 'PROCESSING...';

        const form = document.getElementById('sendMoneyForm');
        setTimeout(function () {
            if (form) HTMLFormElement.prototype.submit.call(form);
        }, 200);
    }

    function startHold(e) {
        if (e && e.cancelable && (e.type === 'touchstart' || e.type === 'mousedown')) {
            e.preventDefault();
        }
        if (smConfirmedOnce || smIsHolding) return;
        smIsHolding = true;

        const holdBtn = document.getElementById('holdConfirmBtn');
        const holdText = document.getElementById('holdConfirmText');
        const holdHint = document.getElementById('holdHintText');

        if (holdBtn) holdBtn.classList.add('holding');
        if (holdText) holdText.textContent = 'ধরে রাখুন...';
        if (holdHint) {
            holdHint.classList.remove('warn');
            holdHint.textContent = 'ছেড়ে দেবেন না, ট্রান্সফার নিশ্চিত হচ্ছে...';
        }

        smHoldTimer = setTimeout(executeConfirmedTransfer, HOLD_DURATION_MS);
    }

    function cancelHold() {
        if (smConfirmedOnce || !smIsHolding) return;
        resetHoldButton();
        const holdHint = document.getElementById('holdHintText');
        if (holdHint) {
            holdHint.classList.add('warn');
            holdHint.textContent = 'সম্পূর্ণ না হওয়া পর্যন্ত ট্যাপ করে ধরে রাখুন';
        }
    }

    window.addEventListener('pageshow', function () {
        ensureSendMoneyNavVisible();
        resetSubmitState();
        const modal = document.getElementById('confirmTransferModal');
        if (modal) modal.classList.remove('open');
        document.body.style.overflow = '';
        window.smRefreshLiveBalance(false);
    });

    window.addEventListener('scroll', ensureSendMoneyNavVisible, { passive: true });

    document.addEventListener('visibilitychange', function () {
        if (document.visibilityState === 'visible') {
            window.smRefreshLiveBalance(false);
        }
    });

    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape') window.smCloseConfirmModal();
    });

    document.addEventListener('DOMContentLoaded', function () {
        ensureSendMoneyNavVisible();
        paintWalletBalances();
        window.smSyncAll();
        window.smUpdateNoteCount();
        window.smRefreshLiveBalance(false);

        const holdBtn = document.getElementById('holdConfirmBtn');
        if (holdBtn) {
            holdBtn.addEventListener('touchstart', startHold, { passive: false });
            holdBtn.addEventListener('touchend', cancelHold);
            holdBtn.addEventListener('touchcancel', cancelHold);
            holdBtn.addEventListener('mousedown', startHold);
            holdBtn.addEventListener('mouseup', cancelHold);
            holdBtn.addEventListener('mouseleave', cancelHold);
            holdBtn.addEventListener('contextmenu', function (e) { e.preventDefault(); });
            holdBtn.addEventListener('keydown', function (e) {
                if ((e.key === ' ' || e.key === 'Enter') && !e.repeat) startHold(e);
            });
            holdBtn.addEventListener('keyup', function (e) {
                if (e.key === ' ' || e.key === 'Enter') cancelHold();
            });
        }

        const userInput = document.getElementById('recipientUsername');
        if (userInput && userInput.value.trim() !== '') runUsernameCheck();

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
                if (!/^\d{4,6}$/.test(pinVal)) {
                    smShowError('সঠিক 4 থেকে 6 সংখ্যার Security PIN দিন।');
                    if (pInput) pInput.focus();
                    return;
                }

                const fromW = getFromWallet();
                const toW = getToWallet();
                const fromLabel = fromW === 'drive' ? 'Drive' : 'Main';
                const toLabel = toW === 'drive' ? 'Drive' : 'Main';

                const cleanAmt = round2(amt);
                const charge = calcCharge(cleanAmt);
                const total = round2(cleanAmt + charge);
                const currentBal = round2(SM_WALLETS[fromW] || 0);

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

                const nameRow = document.getElementById('cfNameRow');
                const nameVal = document.getElementById('cfRecipientName');
                if (smVerifiedName && smVerifiedName !== smVerifiedUsername) {
                    nameVal.textContent = smVerifiedName;
                    nameRow.style.display = 'flex';
                } else {
                    nameRow.style.display = 'none';
                }

                document.getElementById('cfRoute').textContent = fromLabel + ' → ' + toLabel;
                document.getElementById('cfAmount').textContent = fmtBdt(cleanAmt);
                document.getElementById('cfCharge').textContent = fmtBdt(charge);
                document.getElementById('cfTotal').textContent = fmtBdt(total);

                window.smOpenConfirmModal();
            });
        }
    });
})();
</script>
</body>
</html>