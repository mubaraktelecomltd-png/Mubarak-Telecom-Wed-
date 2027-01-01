<!DOCTYPE html>
<html lang="bn">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    <meta name="theme-color" content="#0b2466">
    @php
        use Illuminate\Support\Facades\Route;
        use Carbon\Carbon;

        $appSiteName = $siteName ?? config('app.name', 'Mubarak Telecom');
        $bdTz = $timezone ?? 'Asia/Dhaka';
        $u = $user ?? auth()->user();

        $refCode = trim((string) ($referralCode ?? ($u->referral_code ?? '')));
        $refLink = trim((string) ($referralLink ?? ($refCode !== '' ? url('/ref/' . $refCode) : '')));

        $statsArr = is_array($stats ?? null) ? $stats : [];
        $totalReferrals = (int) ($statsArr['total_referrals'] ?? ($totalReferrals ?? 0));
        $activeReferrals = (int) ($statsArr['active_referrals'] ?? ($activeReferrals ?? 0));
        $inactiveReferrals = (int) ($statsArr['inactive_referrals'] ?? ($inactiveReferrals ?? max(0, $totalReferrals - $activeReferrals)));
        $thisMonthReferrals = (int) ($statsArr['this_month_referrals'] ?? ($thisMonthReferrals ?? 0));
        $totalBonus = (float) ($statsArr['total_bonus'] ?? ($totalBonus ?? 0));

        $currentYear = (int) ($selectedYear ?? $year ?? request('year', Carbon::now($bdTz)->year));
        $yearOptions = collect($availableYears ?? [])->map(fn ($y) => (int) $y)->filter()->unique()->sortDesc()->values();
        if ($yearOptions->isEmpty()) {
            $nowYear = (int) Carbon::now($bdTz)->year;
            $yearOptions = collect([$nowYear, $nowYear - 1, $nowYear - 2]);
        }
        if (!$yearOptions->contains($currentYear)) {
            $yearOptions->prepend($currentYear);
        }

        $bnMonths = [
            1 => 'জানুয়ারি', 2 => 'ফেব্রুয়ারি', 3 => 'মার্চ', 4 => 'এপ্রিল',
            5 => 'মে', 6 => 'জুন', 7 => 'জুলাই', 8 => 'আগস্ট',
            9 => 'সেপ্টেম্বর', 10 => 'অক্টোবর', 11 => 'নভেম্বর', 12 => 'ডিসেম্বর',
        ];

        $rawMonthly = $monthlyCounts ?? $monthly_counts ?? [];
        $monthData = [];
        for ($m = 1; $m <= 12; $m++) {
            $monthData[$m] = 0;
        }
        if (is_iterable($rawMonthly)) {
            foreach ($rawMonthly as $k => $v) {
                if (is_array($v) && isset($v['month'])) {
                    $mNum = (int) $v['month'];
                    if ($mNum >= 1 && $mNum <= 12) {
                        $monthData[$mNum] = max(0, (int) ($v['count'] ?? $v['total'] ?? 0));
                    }
                } elseif (is_object($v) && isset($v->month)) {
                    $mNum = (int) $v->month;
                    if ($mNum >= 1 && $mNum <= 12) {
                        $monthData[$mNum] = max(0, (int) ($v->count ?? $v->total ?? 0));
                    }
                } elseif (is_numeric($k)) {
                    $idx = (int) $k;
                    // Supports both 1..12 keyed arrays and 0..11 indexed arrays
                    $mNum = ($idx >= 1 && $idx <= 12) ? $idx : (($idx === 0) ? 1 : 0);
                    if ($mNum >= 1 && $mNum <= 12) {
                        $monthData[$mNum] = max(0, (int) $v);
                    }
                }
            }
        }
        $yearTotal = array_sum($monthData);
        $maxMonthVal = max(1, ...array_values($monthData));
        $currentMonthNum = (int) Carbon::now($bdTz)->month;
        $isCurrentYear = $currentYear === (int) Carbon::now($bdTz)->year;

        $bonusItems = isset($bonuses)
            ? (method_exists($bonuses, 'items') ? collect($bonuses->items()) : collect($bonuses))
            : collect();
        $bonusPaginator = (isset($bonuses) && method_exists($bonuses, 'hasPages') && $bonuses->hasPages())
            ? $bonuses->withQueryString()
            : null;

        $hasReferrer = (bool) ($hasReferrer ?? !empty($u->referred_by ?? $u->referrer_id ?? null));

        $dashboardUrl = Route::has('user.dashboard') ? route('user.dashboard') : url('/user/dashboard');
        $referralUrl = Route::has('user.referral') ? route('user.referral') : url('/user/referral');
        $applyUrl = Route::has('user.referral.apply') ? route('user.referral.apply') : url('/user/referral/apply');

        $formatBd = static function ($val) use ($bdTz): string {
            if (empty($val)) return '—';
            try {
                return Carbon::parse((string) $val)->setTimezone($bdTz)->format('d M Y, h:i A');
            } catch (\Throwable) {
                return (string) $val;
            }
        };
    @endphp
    <title>রেফারেল ও বোনাস | {{ $appSiteName }}</title>

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Hind+Siliguri:wght@400;500;600;700&family=Poppins:wght@500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css" crossorigin="anonymous" referrerpolicy="no-referrer">

    <style>
        :root {
            --royal-deep: #0b2466;
            --royal-mid: #1d4ed8;
            --royal-bright: #2563eb;
            --emerald: #059669;
            --emerald-soft: #ecfdf5;
            --emerald-border: #a7f3d0;
            --amber: #d97706;
            --amber-soft: #fffbeb;
            --danger: #dc2626;
            --danger-soft: #fef2f2;
            --danger-border: #fecaca;
            --bg: #f1f5f9;
            --card: #ffffff;
            --border: #e2e8f0;
            --text: #0f172a;
            --muted: #64748b;
            --shadow: 0 12px 30px rgba(11, 36, 102, 0.08);
        }

        * { box-sizing: border-box; margin: 0; padding: 0; -webkit-tap-highlight-color: transparent; }

        body {
            font-family: 'Hind Siliguri', 'Poppins', system-ui, -apple-system, sans-serif;
            background: var(--bg);
            color: var(--text);
            min-height: 100vh;
            line-height: 1.45;
            padding-bottom: calc(98px + env(safe-area-inset-bottom));
        }

        .num { font-family: 'Poppins', 'Hind Siliguri', sans-serif; font-variant-numeric: tabular-nums; }

        /* Standard Portal Header (auto-hidden inside Android app) */
        .app-header {
            position: sticky;
            top: 0;
            z-index: 40;
            background: linear-gradient(135deg, var(--royal-deep) 0%, var(--royal-mid) 65%, var(--royal-bright) 100%);
            color: #fff;
            padding: 12px 14px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 10px;
            box-shadow: 0 6px 20px rgba(11, 36, 102, 0.22);
        }

        .hdr-left { display: flex; align-items: center; gap: 10px; min-width: 0; }
        .hdr-btn {
            width: 40px; height: 40px; border-radius: 12px;
            border: 1px solid rgba(255,255,255,0.22);
            background: rgba(255,255,255,0.14);
            color: #fff; display: inline-flex; align-items: center; justify-content: center;
            text-decoration: none; font-size: 15px; cursor: pointer; flex-shrink: 0;
        }
        .hdr-title h1 { font-size: 17px; font-weight: 700; line-height: 1.2; }
        .hdr-title p { font-size: 11.5px; color: rgba(255,255,255,0.85); }

        .page-wrap { max-width: 680px; margin: 0 auto; padding: 14px 14px 24px; }

        /* Hero Invite Card */
        .hero-card {
            background: linear-gradient(135deg, var(--royal-deep) 0%, var(--royal-mid) 58%, var(--royal-bright) 100%);
            color: #fff;
            border-radius: 22px;
            padding: 20px 16px;
            box-shadow: 0 14px 32px rgba(11, 36, 102, 0.22);
            position: relative;
            overflow: hidden;
            margin-bottom: 14px;
        }
        .hero-card::after {
            content: ''; position: absolute; width: 190px; height: 190px; border-radius: 50%;
            background: radial-gradient(circle, rgba(255,255,255,0.18) 0%, transparent 70%);
            top: -65px; right: -45px; pointer-events: none;
        }
        .hero-content { position: relative; z-index: 1; }
        .hero-badge {
            display: inline-flex; align-items: center; gap: 6px;
            padding: 4px 11px; border-radius: 999px;
            background: rgba(255,255,255,0.16);
            border: 1px solid rgba(255,255,255,0.22);
            font-size: 11.5px; font-weight: 600; margin-bottom: 10px;
        }
        .hero-card h2 { font-size: 19px; font-weight: 700; margin-bottom: 4px; }
        .hero-card p { font-size: 12.5px; color: rgba(255,255,255,0.86); margin-bottom: 14px; }

        .code-box {
            background: rgba(255,255,255,0.14);
            border: 1.5px dashed rgba(255,255,255,0.52);
            border-radius: 15px;
            padding: 12px 14px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 10px;
            margin-bottom: 10px;
        }
        .code-box small { display: block; font-size: 10.5px; color: rgba(255,255,255,0.8); }
        .code-text {
            font-family: 'Poppins', ui-monospace, monospace;
            font-size: 21px; font-weight: 800; letter-spacing: 1.4px;
            word-break: break-all;
        }
        .link-preview {
            background: rgba(15, 23, 42, 0.24);
            border-radius: 11px;
            padding: 8px 11px;
            font-size: 12px;
            color: rgba(255,255,255,0.92);
            word-break: break-all;
            margin-bottom: 12px;
        }

        .hero-btns { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 8px; }
        .btn {
            min-height: 44px; padding: 9px 12px; border-radius: 12px;
            border: 1px solid transparent; font-family: inherit;
            font-size: 13px; font-weight: 600;
            display: inline-flex; align-items: center; justify-content: center; gap: 6px;
            cursor: pointer; text-decoration: none; transition: transform 0.14s ease;
        }
        .btn:active { transform: scale(0.96); }
        .btn-white { background: #fff; color: var(--royal-deep); }
        .btn-glass { background: rgba(255,255,255,0.16); color: #fff; border-color: rgba(255,255,255,0.28); }
        .btn-emerald { background: var(--emerald); color: #fff; }
        .btn-primary { background: linear-gradient(135deg, var(--royal-deep), var(--royal-bright)); color: #fff; }

        /* Alerts */
        .alert {
            border-radius: 13px; padding: 11px 14px; font-size: 13px; font-weight: 600;
            margin-bottom: 12px; display: flex; align-items: flex-start; gap: 9px;
        }
        .alert-ok { background: var(--emerald-soft); border: 1px solid var(--emerald-border); color: #065f46; }
        .alert-err { background: var(--danger-soft); border: 1px solid var(--danger-border); color: #991b1b; }

        /* Bonus Strip */
        .bonus-banner {
            background: linear-gradient(135deg, #047857 0%, var(--emerald) 100%);
            color: #fff;
            border-radius: 18px;
            padding: 15px 16px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
            margin-bottom: 13px;
            box-shadow: 0 10px 24px rgba(5, 150, 105, 0.22);
        }
        .bonus-banner small { font-size: 12px; color: rgba(255,255,255,0.88); display: block; }
        .bonus-banner strong { font-size: 25px; font-weight: 800; line-height: 1.15; }
        .bonus-ic {
            width: 48px; height: 48px; border-radius: 14px;
            background: rgba(255,255,255,0.18); display: grid; place-items: center; font-size: 22px; flex-shrink: 0;
        }

        /* Numeric KPI Grid (Count Only) */
        .kpi-grid {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 10px;
            margin-bottom: 14px;
        }
        @media (min-width: 520px) {
            .kpi-grid { grid-template-columns: repeat(4, minmax(0, 1fr)); }
        }
        .kpi-card {
            background: var(--card);
            border: 1px solid var(--border);
            border-radius: 16px;
            padding: 14px 12px;
            text-align: center;
            box-shadow: 0 5px 16px rgba(15, 23, 42, 0.04);
        }
        .kpi-ic {
            width: 38px; height: 38px; border-radius: 11px; margin: 0 auto 7px;
            display: grid; place-items: center; font-size: 16px;
        }
        .kpi-num { font-size: 23px; font-weight: 800; line-height: 1.1; color: var(--royal-deep); }
        .kpi-lbl { font-size: 11.5px; font-weight: 600; color: var(--muted); margin-top: 3px; }

        /* Card */
        .card {
            background: var(--card);
            border: 1px solid var(--border);
            border-radius: 20px;
            box-shadow: var(--shadow);
            padding: 16px;
            margin-bottom: 14px;
        }
        .card-head {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 10px;
            margin-bottom: 12px;
            flex-wrap: wrap;
        }
        .card-head h3 {
            font-size: 15px; font-weight: 700; display: flex; align-items: center; gap: 7px;
        }
        .card-head h3 i { color: var(--royal-mid); }

        .year-select {
            min-height: 36px; padding: 5px 11px; border-radius: 10px;
            border: 1.5px solid var(--border); background: #f8fafc;
            color: var(--text); font-family: 'Poppins', sans-serif;
            font-size: 13px; font-weight: 700; cursor: pointer;
        }

        .privacy-note {
            font-size: 11.5px; color: #047857; background: var(--emerald-soft);
            border: 1px solid var(--emerald-border); border-radius: 10px;
            padding: 7px 10px; margin-bottom: 12px;
            display: flex; align-items: center; gap: 7px; font-weight: 600;
        }

        /* 12-Month Count List */
        .month-row {
            display: grid;
            grid-template-columns: 92px 1fr 48px;
            align-items: center;
            gap: 10px;
            padding: 7px 0;
            border-bottom: 1px solid #f1f5f9;
        }
        .month-row:last-child { border-bottom: none; }
        .month-name { font-size: 13px; font-weight: 600; color: #334155; }
        .month-row.is-now .month-name { color: var(--royal-mid); font-weight: 700; }
        .bar-track {
            height: 10px; border-radius: 999px; background: #e2e8f0; overflow: hidden;
        }
        .bar-fill {
            height: 100%; border-radius: 999px;
            background: linear-gradient(90deg, var(--royal-mid), var(--royal-bright));
            min-width: 0;
            transition: width 0.3s ease;
        }
        .month-row.is-now .bar-fill {
            background: linear-gradient(90deg, #047857, #10b981);
        }
        .month-count {
            text-align: right; font-size: 14px; font-weight: 800; color: var(--royal-deep);
        }
        .year-total-bar {
            margin-top: 10px; padding-top: 10px; border-top: 1.5px dashed #cbd5e1;
            display: flex; align-items: center; justify-content: space-between;
            font-size: 13.5px; font-weight: 700; color: var(--royal-deep);
        }

        /* Apply Code Form */
        .apply-form { display: flex; gap: 8px; }
        .apply-input {
            flex: 1; min-width: 0; min-height: 46px; padding: 10px 13px;
            border-radius: 12px; border: 1.5px solid var(--border);
            background: #f8fafc; color: var(--text);
            font-family: 'Poppins', monospace; font-size: 14px; font-weight: 700;
            text-transform: uppercase; outline: none;
        }
        .apply-input:focus { border-color: var(--royal-bright); background: #fff; }

        /* Bonus Ledger */
        .bonus-item {
            display: flex; align-items: center; justify-content: space-between; gap: 10px;
            padding: 11px 0; border-bottom: 1px solid #f1f5f9;
        }
        .bonus-item:last-child { border-bottom: none; }
        .bonus-left { display: flex; align-items: center; gap: 10px; min-width: 0; }
        .bonus-dot {
            width: 38px; height: 38px; border-radius: 11px;
            background: var(--emerald-soft); color: var(--emerald);
            display: grid; place-items: center; font-size: 16px; flex-shrink: 0;
        }
        .bonus-title { font-size: 13.5px; font-weight: 700; color: var(--text); }
        .bonus-meta { font-size: 11.5px; color: var(--muted); }
        .bonus-amt { font-size: 15px; font-weight: 800; color: var(--emerald); white-space: nowrap; }

        /* Pagination */
        .pg-wrap { display: flex; justify-content: space-between; align-items: center; gap: 10px; margin-top: 12px; padding-top: 10px; border-top: 1px solid #f1f5f9; }
        .pg-btn { min-height: 36px; padding: 5px 12px; border-radius: 9px; border: 1px solid var(--border); background: #f8fafc; color: var(--royal-deep); text-decoration: none; font-size: 12.5px; font-weight: 600; }
        .pg-btn.disabled { opacity: 0.45; pointer-events: none; }

        /* Toast */
        .toast {
            position: fixed; left: 50%; bottom: calc(96px + env(safe-area-inset-bottom));
            transform: translateX(-50%) translateY(18px);
            background: #0f172a; color: #fff; padding: 10px 18px; border-radius: 999px;
            font-size: 13px; font-weight: 600; box-shadow: 0 12px 26px rgba(15, 23, 42, 0.28);
            opacity: 0; pointer-events: none; transition: all 0.22s ease; z-index: 999; white-space: nowrap;
        }
        .toast.show { opacity: 1; transform: translateX(-50%) translateY(0); }
    </style>
</head>
<body>

    <header class="app-header">
        <div class="hdr-left">
            <a href="{{ $dashboardUrl }}" class="hdr-btn" aria-label="ড্যাশবোর্ডে ফিরে যান">
                <i class="fa-solid fa-arrow-left"></i>
            </a>
            <div class="hdr-title">
                <h1>রেফারেল ও বোনাস</h1>
                <p>কোড শেয়ার করে অটোমেটিক বোনাস নিন</p>
            </div>
        </div>
        <a href="{{ $referralUrl }}" class="hdr-btn" aria-label="রিফ্রেশ">
            <i class="fa-solid fa-rotate"></i>
        </a>
    </header>

    <main class="page-wrap">

        {{-- Alerts --}}
        @if(session('success'))
            <div class="alert alert-ok"><i class="fa-solid fa-circle-check"></i><span>{{ session('success') }}</span></div>
        @endif
        @if(session('error'))
            <div class="alert alert-err"><i class="fa-solid fa-circle-exclamation"></i><span>{{ session('error') }}</span></div>
        @endif
        @if($errors->any())
            <div class="alert alert-err">
                <i class="fa-solid fa-triangle-exclamation"></i>
                <div>@foreach($errors->all() as $err)<div>{{ $err }}</div>@endforeach</div>
            </div>
        @endif

        {{-- Hero Invite Card --}}
        <section class="hero-card">
            <div class="hero-content">
                <span class="hero-badge"><i class="fa-solid fa-bell"></i> সাইনআপ ও ব্যালেন্স এডে সাথে সাথে পুশ অ্যালার্ট</span>
                <h2>বন্ধুদের ইনভাইট করুন</h2>
                <p>আপনার রেফারেল কোড ব্যবহার করে নতুন ইউজার সাইনআপ ও অ্যাড মানি করলেই স্বয়ংক্রিয়ভাবে বোনাস আপনার ব্যালেন্সে যোগ হবে।</p>

                <div class="code-box">
                    <div style="min-width:0;">
                        <small>আপনার রেফারেল কোড</small>
                        <div class="code-text">{{ $refCode !== '' ? $refCode : 'N/A' }}</div>
                    </div>
                    <i class="fa-solid fa-gift" style="font-size:26px; opacity:0.85;"></i>
                </div>

                @if($refLink !== '')
                    <div class="link-preview num">{{ $refLink }}</div>
                @endif

                <div class="hero-btns">
                    <button type="button" class="btn btn-white" data-copy="{{ $refCode }}" data-copy-msg="রেফারেল কোড কপি হয়েছে!">
                        <i class="fa-regular fa-copy"></i> কোড
                    </button>
                    <button type="button" class="btn btn-glass" data-copy="{{ $refLink }}" data-copy-msg="ইনভাইট লিংক কপি হয়েছে!">
                        <i class="fa-solid fa-link"></i> লিংক
                    </button>
                    <button type="button" class="btn btn-emerald" id="btnShareInvite" data-code="{{ $refCode }}" data-link="{{ $refLink }}">
                        <i class="fa-solid fa-share-nodes"></i> শেয়ার
                    </button>
                </div>
            </div>
        </section>

        {{-- Total Earned Bonus Banner --}}
        <section class="bonus-banner" aria-label="মোট রেফারেল বোনাস">
            <div>
                <small>মোট অর্জিত রেফারেল বোনাস</small>
                <strong class="num">৳{{ number_format($totalBonus, 2) }}</strong>
            </div>
            <div class="bonus-ic"><i class="fa-solid fa-sack-dollar"></i></div>
        </section>

        {{-- 4 Numeric KPIs (Count Only) --}}
        <section class="kpi-grid" aria-label="রেফারেল সংখ্যার সারসংক্ষেপ">
            <div class="kpi-card">
                <div class="kpi-ic" style="background:#eff6ff; color:#1d4ed8;"><i class="fa-solid fa-users"></i></div>
                <div class="kpi-num num">{{ number_format($totalReferrals) }}</div>
                <div class="kpi-lbl">মোট রেফারেল</div>
            </div>
            <div class="kpi-card">
                <div class="kpi-ic" style="background:#ecfdf5; color:#059669;"><i class="fa-solid fa-user-check"></i></div>
                <div class="kpi-num num" style="color:#059669;">{{ number_format($activeReferrals) }}</div>
                <div class="kpi-lbl">একটিভ ইউজার</div>
            </div>
            <div class="kpi-card">
                <div class="kpi-ic" style="background:#fffbeb; color:#d97706;"><i class="fa-solid fa-calendar-check"></i></div>
                <div class="kpi-num num" style="color:#d97706;">{{ number_format($thisMonthReferrals) }}</div>
                <div class="kpi-lbl">এই মাসে</div>
            </div>
            <div class="kpi-card">
                <div class="kpi-ic" style="background:#fef2f2; color:#dc2626;"><i class="fa-solid fa-user-clock"></i></div>
                <div class="kpi-num num" style="color:#dc2626;">{{ number_format($inactiveReferrals) }}</div>
                <div class="kpi-lbl">ইনএকটিভ</div>
            </div>
        </section>

        {{-- Optional Apply Referrer Code Card --}}
        @if(!$hasReferrer)
            <section class="card" aria-label="রেফারেল কোড যুক্ত করুন">
                <div class="card-head" style="margin-bottom:8px;">
                    <h3><i class="fa-solid fa-ticket"></i> কারো রেফারেল কোড আছে?</h3>
                </div>
                <form method="POST" action="{{ $applyUrl }}" class="apply-form">
                    @csrf
                    <input type="text" name="referral_code" class="apply-input" placeholder="কোড লিখুন" maxlength="40" required>
                    <button type="submit" class="btn btn-primary">যুক্ত করুন</button>
                </form>
            </section>
        @endif

        {{-- 12-Month Referral Count Stats (Strictly Numbers Only) --}}
        <section class="card" aria-label="মাসভিত্তিক রেফারেল সংখ্যা">
            <div class="card-head">
                <h3><i class="fa-solid fa-chart-column"></i> মাসভিত্তিক রেফারেল ({{ $currentYear }})</h3>
                <form method="GET" action="{{ $referralUrl }}" id="yearForm">
                    <select name="year" class="year-select" onchange="this.form.submit()" aria-label="বছর নির্বাচন করুন">
                        @foreach($yearOptions as $y)
                            <option value="{{ $y }}" {{ (int) $y === $currentYear ? 'selected' : '' }}>{{ $y }}</option>
                        @endforeach
                    </select>
                </form>
            </div>

            <div class="privacy-note">
                <i class="fa-solid fa-shield-halved"></i>
                <span>গোপনীয়তার জন্য এখানে শুধুমাত্র প্রতি মাসের মোট রেফারেল <strong>সংখ্যা</strong> দেখানো হয়।</span>
            </div>

            @for($m = 1; $m <= 12; $m++)
                @php
                    $mCount = (int) ($monthData[$m] ?? 0);
                    $pct = $mCount > 0 ? max(5, (int) round(($mCount / $maxMonthVal) * 100)) : 0;
                    $isNow = $isCurrentYear && $m === $currentMonthNum;
                @endphp
                <div class="month-row {{ $isNow ? 'is-now' : '' }}">
                    <span class="month-name">
                        {{ $bnMonths[$m] }}
                        @if($isNow) • @endif
                    </span>
                    <div class="bar-track" aria-hidden="true">
                        <div class="bar-fill" style="width: {{ $pct }}%;"></div>
                    </div>
                    <span class="month-count num">{{ number_format($mCount) }}</span>
                </div>
            @endfor

            <div class="year-total-bar">
                <span>{{ $currentYear }} সালের মোট রেফারেল সংখ্যা</span>
                <span class="num">{{ number_format($yearTotal) }}</span>
            </div>
        </section>

        {{-- Bonus Ledger (No Referred User PII) --}}
        <section class="card" aria-label="বোনাস হিস্ট্রি">
            <div class="card-head">
                <h3><i class="fa-solid fa-clock-rotate-left"></i> রেফারেল বোনাস হিস্ট্রি</h3>
            </div>

            @forelse($bonusItems as $b)
                @php
                    $amt = (float) ($b->bonus_amount ?? $b->amount ?? 0);
                    $eventLabel = match (strtolower((string) ($b->event_type ?? 'add_money'))) {
                        'signup' => 'সাইনআপ বোনাস',
                        'add_money' => 'অ্যাড মানি বোনাস',
                        default => 'রেফারেল বোনাস',
                    };
                    $srcTrx = trim((string) ($b->source_trx_id ?? ''));
                    $timeBd = $formatBd($b->created_at ?? null);
                @endphp
                <div class="bonus-item">
                    <div class="bonus-left">
                        <div class="bonus-dot"><i class="fa-solid fa-arrow-down-left"></i></div>
                        <div style="min-width:0;">
                            <div class="bonus-title">{{ $eventLabel }}</div>
                            <div class="bonus-meta num">
                                {{ $timeBd }} (BST)
                                @if($srcTrx !== '')
                                    · {{ $srcTrx }}
                                @endif
                            </div>
                        </div>
                    </div>
                    <span class="bonus-amt num">+৳{{ number_format($amt, 2) }}</span>
                </div>
            @empty
                <div style="text-align:center; padding:22px 10px; color:var(--muted); font-size:13px;">
                    <i class="fa-solid fa-gift" style="font-size:26px; color:#94a3b8; display:block; margin-bottom:6px;"></i>
                    এখনো কোনো রেফারেল বোনাস যুক্ত হয়নি। আপনার কোড শেয়ার করে আয় শুরু করুন!
                </div>
            @endforelse

            @if($bonusPaginator)
                <div class="pg-wrap">
                    <a href="{{ $bonusPaginator->previousPageUrl() ?? '#' }}" class="pg-btn {{ $bonusPaginator->onFirstPage() ? 'disabled' : '' }}">পূর্ববর্তী</a>
                    <span class="num" style="font-size:12px; color:var(--muted); font-weight:600;">{{ $bonusPaginator->currentPage() }} / {{ $bonusPaginator->lastPage() }}</span>
                    <a href="{{ $bonusPaginator->nextPageUrl() ?? '#' }}" class="pg-btn {{ !$bonusPaginator->hasMorePages() ? 'disabled' : '' }}">পরবর্তী</a>
                </div>
            @endif
        </section>

    </main>

    <div class="toast" id="refToast" role="status" aria-live="polite"></div>

    @includeIf('user.partials.bottom-nav')

    <script>
        (function () {
            'use strict';

            var toastEl = document.getElementById('refToast');
            var toastTimer = null;

            function toast(msg) {
                if (!toastEl || !msg) return;
                toastEl.textContent = msg;
                toastEl.classList.add('show');
                clearTimeout(toastTimer);
                toastTimer = setTimeout(function () {
                    toastEl.classList.remove('show');
                }, 2200);
            }

            function copyText(text, msg) {
                if (!text) return;
                if (navigator.clipboard && window.isSecureContext) {
                    navigator.clipboard.writeText(text).then(function () {
                        toast(msg || 'কপি হয়েছে!');
                    }).catch(function () { fallbackCopy(text, msg); });
                } else {
                    fallbackCopy(text, msg);
                }
            }

            function fallbackCopy(text, msg) {
                var ta = document.createElement('textarea');
                ta.value = text;
                ta.style.position = 'fixed';
                ta.style.opacity = '0';
                document.body.appendChild(ta);
                ta.select();
                try {
                    document.execCommand('copy');
                    toast(msg || 'কপি হয়েছে!');
                } catch (e) {
                    toast('কপি করা যায়নি।');
                }
                document.body.removeChild(ta);
            }

            document.querySelectorAll('[data-copy]').forEach(function (btn) {
                btn.addEventListener('click', function () {
                    copyText(btn.getAttribute('data-copy') || '', btn.getAttribute('data-copy-msg') || 'কপি হয়েছে!');
                });
            });

            var shareBtn = document.getElementById('btnShareInvite');
            if (shareBtn) {
                shareBtn.addEventListener('click', function () {
                    var code = shareBtn.getAttribute('data-code') || '';
                    var link = shareBtn.getAttribute('data-link') || '';
                    var msg = 'আমার রেফারেল কোড ' + code + ' ব্যবহার করে একাউন্ট খুলুন: ' + link;
                    if (navigator.share) {
                        navigator.share({ title: 'রেফারেল ইনভাইট', text: msg, url: link }).catch(function () {});
                    } else {
                        copyText(msg, 'ইনভাইট মেসেজ কপি হয়েছে!');
                    }
                });
            }
        })();
    </script>
</body>
</html>