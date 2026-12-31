@php
    $siteSettings = \Illuminate\Support\Facades\Schema::hasTable('site_settings')
        ? \Illuminate\Support\Facades\DB::table('site_settings')->pluck('setting_value', 'setting_key')
        : collect();
    $siteName = trim((string) ($siteSettings['site_name'] ?? 'Telecom Server Pro'));

    $mainBalance  = (float) ($user->balance ?? 0);
    $driveBalance = (float) ($user->drive_balance ?? 0);
    $levelName    = strtoupper((string) ($level->name ?? 'RESELLER'));

    $commissionRates = [
        'main' => [
            'bkash'  => (float) ($level->bkash_main_commission ?? 0),
            'nagad'  => (float) ($level->nagad_main_commission ?? 0),
            'rocket' => (float) ($level->rocket_main_commission ?? 0),
        ],
        'drive' => [
            'bkash'  => (float) ($level->bkash_drive_commission ?? 0),
            'nagad'  => (float) ($level->nagad_drive_commission ?? 0),
            'rocket' => (float) ($level->rocket_drive_commission ?? 0),
        ],
    ];

    $dashboardUrl = \Illuminate\Support\Facades\Route::has('user.dashboard')
        ? route('user.dashboard')
        : url('/user/dashboard');

    $historyUrl = \Illuminate\Support\Facades\Route::has('user.history')
        ? route('user.history')
        : url('/user/history');

    $profileUrl = \Illuminate\Support\Facades\Route::has('user.profile')
        ? route('user.profile')
        : url('/user/profile');
@endphp
<!DOCTYPE html>
<html lang="bn">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no, viewport-fit=cover">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="robots" content="noindex, nofollow">
    <meta name="theme-color" content="#0f172a">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
    <title>Add Money · {{ $siteName }}</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Hind+Siliguri:wght@400;500;600;700;800&display=swap">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">
    <style>
        :root {
            --navy: #0f172a;
            --navy-2: #1e3a8a;
            --blue: #2563eb;
            --sky: #0ea5e9;
            --emerald: #059669;
            --emerald-2: #10b981;
            --rose: #e11d48;
            --text: #0f172a;
            --text-2: #1e293b;
            --muted: #64748b;
            --line: #e2e8f0;
            --surface: #ffffff;
            --page: #eef3fc;
            --r-xl: 26px;
            --r-md: 15px;
            --shadow-card:
                0 18px 40px -12px rgba(15, 23, 42, 0.08),
                0 4px 12px -2px rgba(37, 99, 235, 0.05),
                inset 0 1px 0 rgba(255, 255, 255, 0.9);
        }
        *, *::before, *::after { box-sizing: border-box; margin: 0; padding: 0; -webkit-tap-highlight-color: transparent; }
        body {
            font-family: 'Hind Siliguri', 'Segoe UI', system-ui, sans-serif;
            background:
                radial-gradient(1100px 520px at 95% -10%, rgba(14, 165, 233, 0.18), transparent 62%),
                radial-gradient(820px 420px at 5% 6%, rgba(37, 99, 235, 0.12), transparent 58%),
                linear-gradient(180deg, #e8effd 0%, var(--page) 46%);
            color: var(--text);
            min-height: 100vh;
            line-height: 1.5;
            padding-top: calc(74px + env(safe-area-inset-top));
            padding-bottom: calc(108px + env(safe-area-inset-bottom));
            -webkit-font-smoothing: antialiased;
        }
        a { color: inherit; text-decoration: none; }
        button, input, select { font: inherit; color: inherit; }

        /* Always-Visible Fixed Pro Header */
        .topbar {
            position: fixed !important;
            top: 0 !important;
            left: 0 !important;
            right: 0 !important;
            width: 100% !important;
            z-index: 1050 !important;
            background: linear-gradient(135deg, rgba(9, 13, 30, 0.97) 0%, rgba(17, 24, 94, 0.96) 55%, rgba(29, 78, 216, 0.92) 100%);
            backdrop-filter: saturate(190%) blur(20px);
            -webkit-backdrop-filter: saturate(190%) blur(20px);
            border-bottom: 1px solid rgba(147, 197, 253, 0.22);
            padding: calc(10px + env(safe-area-inset-top)) clamp(12px, 2.8vw, 28px) 10px;
            display: flex !important;
            align-items: center;
            justify-content: space-between;
            gap: 10px;
            box-shadow: 0 12px 32px -6px rgba(15, 23, 42, 0.36);
            color: #ffffff;
            visibility: visible !important;
            opacity: 1 !important;
            transform: none !important;
        }
        .back-btn {
            display: inline-flex; align-items: center; gap: 7px;
            padding: 8px 13px; border-radius: 12px;
            background: rgba(255, 255, 255, 0.12);
            border: 1px solid rgba(147, 197, 253, 0.3);
            font-size: 13.5px; font-weight: 700; color: #ffffff;
            transition: background-color .15s ease, transform .15s ease;
        }
        .back-btn:hover { background: rgba(255, 255, 255, 0.2); transform: translateY(-1px); }
        .topbar-title {
            font-size: clamp(16.5px, 1.7vw, 20px);
            font-weight: 800;
            color: #ffffff;
            letter-spacing: .01em;
            white-space: nowrap;
        }
        .lvl-badge {
            padding: 5px 12px; border-radius: 999px;
            background: linear-gradient(135deg, rgba(245, 158, 11, 0.25), rgba(217, 119, 6, 0.16));
            border: 1px solid rgba(253, 230, 138, 0.45);
            color: #fde68a; font-size: 11.5px; font-weight: 800;
            white-space: nowrap;
        }

        .container { max-width: 720px; margin: 0 auto; padding: 18px 14px 0; }
        @media (min-width: 760px) { .container { max-width: 860px; padding: 24px 24px 0; } }

        .card {
            background: linear-gradient(180deg, var(--surface) 0%, rgba(255, 255, 255, 0.98) 100%);
            border: 1px solid rgba(203, 213, 225, 0.78);
            border-radius: var(--r-xl);
            box-shadow: var(--shadow-card);
            padding: clamp(18px, 2.4vw, 26px);
            margin-bottom: 18px;
        }

        .wallet-strip {
            display: grid; grid-template-columns: 1fr 1fr; gap: 12px;
            margin-bottom: 18px;
        }
        .wallet-pill {
            padding: 13px 15px; border-radius: 18px;
            background: linear-gradient(135deg, #f8faff 0%, #eff6ff 100%);
            border: 1px solid rgba(191, 219, 254, 0.9);
            box-shadow: inset 0 1px 0 rgba(255,255,255,0.9);
        }
        .wallet-pill span { display: block; font-size: 11.5px; font-weight: 800; color: var(--muted); text-transform: uppercase; letter-spacing: .04em; }
        .wallet-pill strong { font-size: clamp(16px, 1.7vw, 19px); font-weight: 800; color: var(--navy); }

        .method-tabs {
            display: grid; grid-template-columns: 1fr 1fr; gap: 12px;
            margin-bottom: 18px;
        }
        .method-tab {
            padding: 13px 12px; border-radius: 16px; cursor: pointer;
            border: 1.5px solid var(--line); background: #f8fafc;
            font-size: 14px; font-weight: 800; color: var(--text-2);
            display: flex; align-items: center; justify-content: center; gap: 8px;
            transition: all .18s cubic-bezier(0.22, 1, 0.36, 1);
        }
        .method-tab.active {
            border-color: var(--blue);
            background: linear-gradient(135deg, #eff6ff 0%, #dbeafe 100%);
            color: var(--blue);
            box-shadow: 0 8px 18px -6px rgba(37, 99, 235, 0.25);
        }

        .field { margin-bottom: 15px; }
        .field label { display: block; font-size: 13.5px; font-weight: 700; color: var(--text-2); margin-bottom: 6px; }
        .input {
            width: 100%; height: 48px; padding: 0 14px;
            border: 1.5px solid #cbd5e1; border-radius: var(--r-md);
            background: #fff; font-size: 15px; outline: none;
            transition: border-color .15s ease, box-shadow .15s ease;
        }
        .input:focus { border-color: var(--blue); box-shadow: 0 0 0 3px rgba(37, 99, 235, 0.16); }

        .quick-amounts { display: flex; flex-wrap: wrap; gap: 8px; margin-top: 9px; }
        .q-btn {
            padding: 6px 13px; border-radius: 999px; border: 1px solid #cbd5e1;
            background: #f8fafc; font-size: 12.5px; font-weight: 800; cursor: pointer;
            transition: all .14s ease;
        }
        .q-btn:hover { border-color: var(--blue); background: #eff6ff; color: var(--blue); transform: translateY(-1px); }

        .comm-card {
            background: linear-gradient(135deg, #ecfdf5 0%, #f0f9ff 100%);
            border: 1.5px solid #a7f3d0;
            border-radius: 18px;
            padding: 15px 17px;
            margin-bottom: 18px;
            box-shadow: 0 6px 18px -10px rgba(5, 150, 105, 0.25);
        }
        .comm-row { display: flex; justify-content: space-between; font-size: 13.5px; font-weight: 700; margin-bottom: 6px; color: var(--text-2); }
        .comm-row.total {
            border-top: 1px dashed #6ee7b7; padding-top: 9px; margin-top: 6px; margin-bottom: 0;
            font-size: 16.5px; font-weight: 800; color: #065f46;
        }

        .personal-panel {
            display: none;
            background: #f8fafc; border: 1.5px solid #cbd5e1; border-radius: 18px;
            padding: 15px; margin-bottom: 16px;
        }
        .personal-panel.show { display: block; }
        .num-box {
            display: flex; align-items: center; justify-content: space-between; gap: 10px;
            background: #fffbeb; border: 1px solid #fde68a; border-radius: 13px;
            padding: 11px 13px; margin-bottom: 12px; color: #92400e; font-size: 13.5px; font-weight: 700;
        }
        .copy-btn {
            border: none; border-radius: 9px; padding: 6px 12px;
            background: #0f172a; color: #fff; font-size: 12px; font-weight: 700; cursor: pointer; flex-shrink: 0;
        }

        .btn-submit {
            width: 100%; height: 52px; border: none; border-radius: var(--r-md); cursor: pointer;
            background: linear-gradient(135deg, var(--emerald-2) 0%, var(--emerald) 100%); color: #fff;
            font-size: 16px; font-weight: 800;
            box-shadow: 0 14px 26px -10px rgba(5, 150, 105, 0.78), inset 0 1px 1px rgba(255,255,255,0.35);
            transition: transform .16s ease, box-shadow .18s ease;
        }
        .btn-submit:hover { transform: translateY(-1px); box-shadow: 0 16px 30px -10px rgba(5, 150, 105, 0.85); }
        .btn-submit:disabled { opacity: 0.7; cursor: progress; }

        .flash {
            padding: 12px 15px; border-radius: var(--r-md); font-size: 14px; font-weight: 700;
            margin-bottom: 14px; display: flex; align-items: flex-start; gap: 9px;
        }
        .flash-ok   { background: #ecfdf5; border: 1px solid #a7f3d0; color: #065f46; }
        .flash-info { background: #eff6ff; border: 1px solid #bfdbfe; color: #1e40af; }
        .flash-err  { background: #fef2f2; border: 1px solid #fecaca; color: #991b1b; }

        .hist-title { font-size: 16.5px; font-weight: 800; color: var(--navy); margin-bottom: 12px; }
        .hist-item {
            display: flex; align-items: center; justify-content: space-between; gap: 10px;
            padding: 12px 0; border-bottom: 1px solid var(--line); font-size: 13.5px;
        }
        .hist-item:last-child { border-bottom: none; padding-bottom: 0; }
        .badge-st {
            display: inline-block; padding: 3px 9px; border-radius: 999px; font-size: 11px; font-weight: 800; text-transform: uppercase;
        }
        .st-completed { background: #dcfce7; color: #166534; }
        .st-pending   { background: #fef3c7; color: #92400e; }
        .st-failed    { background: #fee2e2; color: #991b1b; }

        /* Always-Visible Floating Pro Bottom Nav */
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
        .user-bottom-nav a,
        .user-bottom-nav button.nav-btn-item {
            position: relative;
            width: 100%;
            min-width: 0;
            min-height: 54px;
            border: none;
            background: transparent;
            border-radius: 18px;
            display: flex !important;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            gap: 3px;
            color: #94a3b8;
            text-decoration: none;
            font-size: 10.5px;
            line-height: 1.15;
            font-weight: 700;
            cursor: pointer;
            visibility: visible !important;
            opacity: 1 !important;
            transition: color .2s ease, background-color .2s ease, transform .16s ease, box-shadow .2s ease;
        }
        .user-bottom-nav a i,
        .user-bottom-nav button.nav-btn-item i {
            font-size: 18.5px;
            transition: transform .2s ease;
        }
        .user-bottom-nav a.active,
        .user-bottom-nav button.nav-btn-item.active {
            color: #ffffff;
            background: linear-gradient(145deg, #2563eb 0%, #0284c7 100%);
            box-shadow: 0 10px 24px -4px rgba(2, 132, 199, 0.72), inset 0 1px 1px rgba(255,255,255,0.45);
        }
        .user-bottom-nav a:not(.active):hover,
        .user-bottom-nav button.nav-btn-item:not(.active):hover {
            color: #f8fafc;
            background: rgba(255, 255, 255, 0.08);
        }
        .user-bottom-nav a:active,
        .user-bottom-nav button.nav-btn-item:active {
            transform: scale(.93);
        }
    </style>
</head>
<body>
    <header class="topbar" id="addMoneyHeader">
        <a href="{{ $dashboardUrl }}" class="back-btn">
            <i class="fa-solid fa-arrow-left" aria-hidden="true"></i> <span>Dashboard</span>
        </a>
        <div class="topbar-title">Add Money</div>
        <span class="lvl-badge">{{ $levelName }}</span>
    </header>

    <main class="container">
        @if(session('success'))
            <div class="flash flash-ok"><i class="fa-solid fa-circle-check" aria-hidden="true"></i><span>{{ session('success') }}</span></div>
        @endif
        @if(session('info'))
            <div class="flash flash-info"><i class="fa-solid fa-circle-info" aria-hidden="true"></i><span>{{ session('info') }}</span></div>
        @endif
        @if(session('error'))
            <div class="flash flash-err"><i class="fa-solid fa-circle-exclamation" aria-hidden="true"></i><span>{{ session('error') }}</span></div>
        @endif
        @if($errors->any())
            <div class="flash flash-err"><i class="fa-solid fa-circle-exclamation" aria-hidden="true"></i><span>{{ $errors->first() }}</span></div>
        @endif

        <div class="card">
            <div class="wallet-strip">
                <div class="wallet-pill">
                    <span>Main Balance</span>
                    <strong>৳ {{ number_format($mainBalance, 2) }}</strong>
                </div>
                <div class="wallet-pill">
                    <span>Drive Balance</span>
                    <strong>৳ {{ number_format($driveBalance, 2) }}</strong>
                </div>
            </div>

            <div class="method-tabs">
                <button type="button" class="method-tab active" id="tabGateway" onclick="switchAddMethod('gateway')">
                    <i class="fa-solid fa-bolt" aria-hidden="true"></i> Auto Gateway
                </button>
                <button type="button" class="method-tab" id="tabPersonal" onclick="switchAddMethod('personal')">
                    <i class="fa-solid fa-mobile-screen" aria-hidden="true"></i> Personal Auto
                </button>
            </div>

            <form method="POST" action="{{ route('user.add-money.submit') }}" id="fullAddMoneyForm" autocomplete="off">
                @csrf
                <input type="hidden" name="add_method" id="addMethodInput" value="{{ old('add_method', 'gateway') }}">

                <div class="field">
                    <label for="walletTypeSelect">Target Wallet *</label>
                    <select name="wallet_type" id="walletTypeSelect" class="input" onchange="recalcCommission()">
                        <option value="main" {{ old('wallet_type') === 'main' ? 'selected' : '' }}>Main Balance</option>
                        <option value="drive" {{ old('wallet_type') === 'drive' ? 'selected' : '' }}>Drive Balance</option>
                    </select>
                </div>

                <div class="field">
                    <label for="providerSelect">Payment Provider (Commission Rate অনুযায়ী) *</label>
                    <select name="provider" id="providerSelect" class="input" onchange="onProviderChange()">
                        <option value="bkash" {{ old('provider') === 'bkash' ? 'selected' : '' }}>bKash</option>
                        <option value="nagad" {{ old('provider') === 'nagad' ? 'selected' : '' }}>Nagad</option>
                        <option value="rocket" {{ old('provider') === 'rocket' ? 'selected' : '' }}>Rocket</option>
                    </select>
                </div>

                <div class="field">
                    <label for="amountInput">Amount (৳) *</label>
                    <input type="number" step="0.01" min="1" name="amount" id="amountInput" class="input"
                           value="{{ old('amount', '100') }}" placeholder="যেমন: 500" oninput="recalcCommission()" required>
                    <div class="quick-amounts">
                        @foreach([50, 100, 200, 500, 1000, 2000] as $qAmt)
                            <button type="button" class="q-btn" onclick="setQuickAmount({{ $qAmt }})">৳{{ $qAmt }}</button>
                        @endforeach
                    </div>
                </div>

                <!-- Live Level Commission Preview -->
                <div class="comm-card">
                    <div class="comm-row">
                        <span>Deposit Amount:</span>
                        <span id="prevAmount">৳ 100.00</span>
                    </div>
                    <div class="comm-row">
                        <span>Level Bonus (<span id="prevRate">0.00</span>%):</span>
                        <span id="prevBonus" style="color:#059669;">+ ৳ 0.00</span>
                    </div>
                    <div class="comm-row total">
                        <span>Total Wallet Credit:</span>
                        <span id="prevTotal">৳ 100.00</span>
                    </div>
                </div>

                <!-- Personal Number Auto Section -->
                <div class="personal-panel" id="personalPanel">
                    <div class="num-box">
                        <div>
                            <div id="personalNumDisplay">নম্বর লোড হচ্ছে...</div>
                            <div id="personalInstDisplay" style="font-size:12px; font-weight:600; margin-top:2px;"></div>
                        </div>
                        <button type="button" class="copy-btn" onclick="copyPersonalNumber()">Copy</button>
                    </div>

                    <div class="field">
                        <label for="senderNumberInput">Your Sender Number *</label>
                        <input type="text" name="sender_number" id="senderNumberInput" class="input"
                               value="{{ old('sender_number') }}" placeholder="01XXXXXXXXX" inputmode="tel">
                    </div>

                    <div class="field" style="margin-bottom:0;">
                        <label for="trxIdInput">Transaction ID (TrxID) *</label>
                        <input type="text" name="trx_id" id="trxIdInput" class="input"
                               value="{{ old('trx_id') }}" placeholder="যেমন: C9A7X2K81P">
                    </div>
                </div>

                <div class="field">
                    <label for="pinInput">Security PIN *</label>
                    <input type="password" name="pin" id="pinInput" class="input"
                           placeholder="আপনার 4-6 ডিজিট Security PIN দিন" inputmode="numeric" required>
                </div>

                <button type="submit" class="btn-submit" id="submitAddMoneyBtn">
                    Proceed &amp; Add Money
                </button>
            </form>
        </div>

        @if(isset($recentRequests) && $recentRequests->isNotEmpty())
        <div class="card">
            <div class="hist-title">Recent Add Money Requests</div>
            @foreach($recentRequests as $req)
                @php
                    $st = strtolower((string) ($req->status ?? 'pending'));
                    $stClass = $st === 'completed' ? 'st-completed' : ($st === 'failed' || $st === 'cancelled' ? 'st-failed' : 'st-pending');
                @endphp
                <div class="hist-item">
                    <div>
                        <div style="font-weight:800; color:var(--navy);">
                            {{ strtoupper((string) $req->provider) }} · {{ ucfirst((string) $req->wallet_type) }} Wallet
                        </div>
                        <div style="font-size:12px; color:var(--muted);">
                            {{ $req->trx_id ?? $req->invoice_id ?? '#' . $req->id }} · {{ $req->created_at?->format('d M Y, h:i A') }}
                        </div>
                    </div>
                    <div style="text-align:right;">
                        <div style="font-weight:800; color:#059669;">৳ {{ number_format((float) ($req->total_credit ?? $req->amount), 2) }}</div>
                        <span class="badge-st {{ $stClass }}">{{ $st }}</span>
                    </div>
                </div>
            @endforeach
        </div>
        @endif
    </main>

    <!-- Always-Visible Bottom Navigation Bar -->
    <nav class="user-bottom-nav" id="addMoneyBottomNav" aria-label="User main navigation">
        <a href="{{ $dashboardUrl }}" data-nav-key="home">
            <i class="fa-solid fa-house" aria-hidden="true"></i>
            <span>Home</span>
        </a>
        <a href="{{ url('/user/tally-khata') }}" data-nav-key="tally">
            <i class="fa-solid fa-book-open" aria-hidden="true"></i>
            <span>টালিখাতা</span>
        </a>
        <a href="{{ $dashboardUrl }}#rechargeHead" class="active" data-nav-key="add-money">
            <i class="fa-solid fa-wallet" aria-hidden="true"></i>
            <span>Add Money</span>
        </a>
        <a href="{{ $historyUrl }}" data-nav-key="history">
            <i class="fa-solid fa-clock-rotate-left" aria-hidden="true"></i>
            <span>History</span>
        </a>
        <a href="{{ $profileUrl }}" data-nav-key="profile">
            <i class="fa-solid fa-user" aria-hidden="true"></i>
            <span>Profile</span>
        </a>
    </nav>

    <script>
        const levelCommissions = @json($commissionRates);
        const personalNumbersList = @json($personalNumbers ?? []);
        let activeCopiedNumber = '';

        function ensureAddMoneyBarsVisible() {
            const hdr = document.getElementById('addMoneyHeader');
            const nav = document.getElementById('addMoneyBottomNav');
            if (hdr) {
                hdr.style.display = 'flex';
                hdr.style.visibility = 'visible';
                hdr.style.opacity = '1';
                hdr.style.transform = 'none';
            }
            if (nav) {
                nav.style.display = 'grid';
                nav.style.visibility = 'visible';
                nav.style.opacity = '1';
                nav.style.transform = 'translateX(-50%)';
            }
        }

        function switchAddMethod(mode) {
            document.getElementById('addMethodInput').value = mode;
            document.getElementById('tabGateway').classList.toggle('active', mode === 'gateway');
            document.getElementById('tabPersonal').classList.toggle('active', mode === 'personal');

            const panel = document.getElementById('personalPanel');
            const sender = document.getElementById('senderNumberInput');
            const trx = document.getElementById('trxIdInput');

            if (mode === 'personal') {
                panel.classList.add('show');
                sender.required = true;
                trx.required = true;
                syncPersonalNumberBox();
            } else {
                panel.classList.remove('show');
                sender.required = false;
                trx.required = false;
            }
        }

        function syncPersonalNumberBox() {
            const provider = document.getElementById('providerSelect').value;
            const found = personalNumbersList.find(item => String(item.provider).toLowerCase() === provider);
            const numEl = document.getElementById('personalNumDisplay');
            const instEl = document.getElementById('personalInstDisplay');

            if (found) {
                activeCopiedNumber = found.phone_number || '';
                numEl.textContent = provider.toUpperCase() + ' (' + (found.account_type || 'Personal') + '): ' + activeCopiedNumber;
                instEl.textContent = found.instruction_bn || 'Send Money করে নিচে Sender Number ও TrxID দিন।';
            } else {
                activeCopiedNumber = '';
                numEl.textContent = provider.toUpperCase() + ' এর কোনো সক্রিয় পার্সোনাল নম্বর সেট করা নেই।';
                instEl.textContent = 'Auto Gateway ব্যবহার করুন অথবা অ্যাডমিনের সাথে যোগাযোগ করুন।';
            }
        }

        function onProviderChange() {
            recalcCommission();
            syncPersonalNumberBox();
        }

        function setQuickAmount(val) {
            document.getElementById('amountInput').value = val;
            recalcCommission();
        }

        function recalcCommission() {
            const wallet = document.getElementById('walletTypeSelect').value || 'main';
            const provider = document.getElementById('providerSelect').value || 'bkash';
            const amount = Math.max(0, parseFloat(document.getElementById('amountInput').value || '0'));

            const rate = parseFloat((levelCommissions[wallet] && levelCommissions[wallet][provider]) || 0);
            const bonus = (amount * rate) / 100;
            const total = amount + bonus;

            document.getElementById('prevAmount').textContent = '৳ ' + amount.toFixed(2);
            document.getElementById('prevRate').textContent = rate.toFixed(2);
            document.getElementById('prevBonus').textContent = '+ ৳ ' + bonus.toFixed(2);
            document.getElementById('prevTotal').textContent = '৳ ' + total.toFixed(2);
        }

        function copyPersonalNumber() {
            if (!activeCopiedNumber) return;
            if (navigator.clipboard && navigator.clipboard.writeText) {
                navigator.clipboard.writeText(activeCopiedNumber).then(() => alert('নম্বর কপি হয়েছে: ' + activeCopiedNumber));
            }
        }

        document.getElementById('fullAddMoneyForm').addEventListener('submit', function () {
            const btn = document.getElementById('submitAddMoneyBtn');
            btn.disabled = true;
            btn.textContent = 'প্রসেস হচ্ছে...';
        });

        window.addEventListener('DOMContentLoaded', function () {
            ensureAddMoneyBarsVisible();
            switchAddMethod(document.getElementById('addMethodInput').value || 'gateway');
            recalcCommission();
        });
        window.addEventListener('pageshow', ensureAddMoneyBarsVisible);
        window.addEventListener('scroll', ensureAddMoneyBarsVisible, { passive: true });
    </script>
</body>
</html>
