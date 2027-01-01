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

        $userName = (string) ($u->name ?? $u->username ?? 'User');
        $userUsername = (string) ($u->username ?? '');
        $userEmail = (string) ($u->email ?? '');
        $userPhone = (string) ($u->phone ?? $u->mobile ?? '');
        $userAddress = (string) ($u->address ?? '');
        $userRole = ucwords(str_replace(['_', '-'], ' ', (string) ($u->level_name ?? $u->role ?? $u->level ?? 'Reseller')));
        $userInitial = mb_strtoupper(mb_substr($userName, 0, 1) ?: 'U');
        $userBalance = (float) ($u->balance ?? $u->main_balance ?? 0);

        $resolvedAvatar = $avatarUrl ?? null;
        if (empty($resolvedAvatar) && $u) {
            foreach (['avatar', 'profile_photo_path', 'profile_photo', 'photo', 'profile_image', 'image', 'picture'] as $col) {
                if (!empty($u->{$col})) {
                    $raw = trim((string) $u->{$col});
                    if (preg_match('#^https?://#i', $raw)) {
                        $resolvedAvatar = $raw;
                    } else {
                        $clean = ltrim(preg_replace('#^(public/|storage/)#', '', $raw), '/');
                        $local = public_path($clean);
                        $resolvedAvatar = is_file($local) ? (url($clean) . '?v=' . @filemtime($local)) : url($clean);
                    }
                    break;
                }
            }
        }

        $refCode = trim((string) ($referralCode ?? ($u->referral_code ?? '')));
        $refLink = trim((string) ($referralLink ?? ($refCode !== '' ? url('/ref/' . $refCode) : '')));
        $bdNowLabel = Carbon::now($bdTz)->format('d M Y, h:i A');

        $dashboardUrl = Route::has('user.dashboard') ? route('user.dashboard') : url('/user/dashboard');
        $referralUrl = Route::has('user.referral') ? route('user.referral') : url('/user/referral');
        $profileUpdateUrl = Route::has('user.profile.update') ? route('user.profile.update') : url('/user/profile');
        $photoUploadUrl = Route::has('user.profile.photo') ? route('user.profile.photo') : url('/user/profile/photo');
        $photoDeleteUrl = Route::has('user.profile.photo.delete') ? route('user.profile.photo.delete') : url('/user/profile/photo');
        $passwordUrl = Route::has('user.profile.password') ? route('user.profile.password') : url('/user/profile/password');
        $pinUrl = Route::has('user.profile.pin') ? route('user.profile.pin') : url('/user/profile/pin');
        $deviceRemoveUrl = Route::has('user.profile.devices.remove') ? route('user.profile.devices.remove') : url('/user/profile/devices/remove');
        $logoutUrl = Route::has('user.logout') ? route('user.logout') : (Route::has('logout') ? route('logout') : url('/user/logout'));

        $deviceList = isset($devices) ? collect($devices) : collect();
        $logList = isset($loginLogs) ? collect($loginLogs) : collect();
        $activeTab = in_array(request('tab', $activeTab ?? 'profile'), ['profile', 'password', 'pin', 'devices'], true)
            ? (string) request('tab', $activeTab ?? 'profile')
            : 'profile';

        $formatBd = static function ($val) use ($bdTz): string {
            if (empty($val)) return '—';
            try {
                return Carbon::parse((string) $val)->setTimezone($bdTz)->format('d M Y, h:i A');
            } catch (\Throwable) {
                return (string) $val;
            }
        };
    @endphp
    <title>আমার প্রোফাইল | {{ $appSiteName }}</title>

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

        .page-wrap { max-width: 640px; margin: 0 auto; padding: 14px 14px 24px; }

        /* Hero Profile Card */
        .hero-card {
            background: linear-gradient(135deg, var(--royal-deep) 0%, var(--royal-mid) 58%, var(--royal-bright) 100%);
            color: #fff;
            border-radius: 22px;
            padding: 20px 16px;
            box-shadow: 0 14px 30px rgba(11, 36, 102, 0.22);
            position: relative;
            overflow: hidden;
            margin-bottom: 13px;
        }
        .hero-card::after {
            content: ''; position: absolute; width: 180px; height: 180px; border-radius: 50%;
            background: radial-gradient(circle, rgba(255,255,255,0.16) 0%, transparent 70%);
            top: -60px; right: -45px; pointer-events: none;
        }

        .hero-top { display: flex; align-items: center; gap: 14px; position: relative; z-index: 1; }
        .avatar-wrap { position: relative; width: 76px; height: 76px; flex: 0 0 76px; }
        .avatar-frame {
            width: 76px; height: 76px; border-radius: 20px; overflow: hidden;
            background: rgba(255,255,255,0.18);
            border: 2.5px solid rgba(255,255,255,0.8);
            display: grid; place-items: center;
            font-size: 29px; font-weight: 800; color: #fff;
            box-shadow: 0 8px 20px rgba(2, 6, 23, 0.28);
        }
        .avatar-frame img { width: 100%; height: 100%; object-fit: cover; display: block; }
        .cam-btn {
            position: absolute; right: -4px; bottom: -4px;
            width: 30px; height: 30px; border-radius: 10px;
            border: 2px solid #fff; background: var(--emerald); color: #fff;
            display: grid; place-items: center; font-size: 12px; cursor: pointer;
            box-shadow: 0 4px 10px rgba(5, 150, 105, 0.42);
        }

        .hero-meta { min-width: 0; flex: 1; }
        .hero-name { font-size: 19px; font-weight: 700; line-height: 1.2; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
        .hero-user { font-size: 12.5px; color: rgba(255,255,255,0.86); margin-top: 2px; }
        .hero-chips { display: flex; flex-wrap: wrap; gap: 6px; margin-top: 8px; }
        .hero-chip {
            display: inline-flex; align-items: center; gap: 5px;
            padding: 3px 9px; border-radius: 999px;
            background: rgba(255,255,255,0.16);
            border: 1px solid rgba(255,255,255,0.22);
            font-size: 11px; font-weight: 600;
        }

        /* Photo Control Strip */
        .photo-strip {
            background: var(--card);
            border: 1px solid var(--border);
            border-radius: 16px;
            padding: 11px 13px;
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            justify-content: space-between;
            gap: 10px;
            margin-bottom: 13px;
            box-shadow: 0 5px 16px rgba(15, 23, 42, 0.04);
        }

        /* Referral Highlight Card */
        .ref-card {
            background: linear-gradient(135deg, #ecfdf5 0%, #f0fdfa 100%);
            border: 1px solid var(--emerald-border);
            border-radius: 18px;
            padding: 13px 14px;
            margin-bottom: 14px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 10px;
            flex-wrap: wrap;
        }
        .ref-info small { display: block; font-size: 11px; color: #047857; font-weight: 700; }
        .ref-code { font-family: 'Poppins', ui-monospace, monospace; font-size: 18px; font-weight: 800; color: #064e3b; letter-spacing: 0.8px; }
        .ref-actions { display: flex; gap: 7px; flex-wrap: wrap; }

        /* Alerts */
        .alert {
            border-radius: 13px; padding: 11px 14px; font-size: 13px; font-weight: 600;
            margin-bottom: 12px; display: flex; align-items: flex-start; gap: 9px;
        }
        .alert-ok { background: var(--emerald-soft); border: 1px solid var(--emerald-border); color: #065f46; }
        .alert-err { background: var(--danger-soft); border: 1px solid var(--danger-border); color: #991b1b; }

        /* Tabs */
        .tabs-strip {
            display: flex; gap: 7px; overflow-x: auto; padding-bottom: 4px; margin-bottom: 12px;
            scrollbar-width: none;
        }
        .tabs-strip::-webkit-scrollbar { display: none; }
        .tab-btn {
            flex-shrink: 0; min-height: 40px; padding: 7px 14px;
            border-radius: 999px; border: 1px solid var(--border);
            background: var(--card); color: #334155;
            font-family: inherit; font-size: 12.5px; font-weight: 700;
            display: inline-flex; align-items: center; gap: 6px; cursor: pointer;
        }
        .tab-btn.active {
            background: var(--royal-deep); color: #fff; border-color: var(--royal-deep);
            box-shadow: 0 5px 14px rgba(11, 36, 102, 0.22);
        }
        .tab-panel { display: none; }
        .tab-panel.active { display: block; }

        /* Card & Forms */
        .card {
            background: var(--card);
            border: 1px solid var(--border);
            border-radius: 20px;
            box-shadow: var(--shadow);
            padding: 16px;
            margin-bottom: 13px;
        }
        .card-title {
            font-size: 15px; font-weight: 700; color: var(--text);
            margin-bottom: 13px; display: flex; align-items: center; gap: 8px;
        }
        .card-title i { color: var(--royal-mid); }

        .field { margin-bottom: 12px; }
        .field label { display: block; font-size: 12px; font-weight: 600; color: #334155; margin-bottom: 4px; }
        .input-wrap { position: relative; }
        .input {
            width: 100%; min-height: 46px; padding: 10px 13px;
            border-radius: 12px; border: 1.5px solid var(--border);
            background: #f8fafc; color: var(--text);
            font-family: inherit; font-size: 14px; outline: none;
            transition: border-color 0.16s ease, background 0.16s ease;
        }
        .input:focus {
            border-color: var(--royal-bright); background: #fff;
            box-shadow: 0 0 0 3px rgba(37, 99, 235, 0.12);
        }
        .input[readonly] { background: #f1f5f9; color: var(--muted); }
        .input.has-eye { padding-right: 46px; }
        .eye-btn {
            position: absolute; right: 6px; top: 50%; transform: translateY(-50%);
            width: 36px; height: 36px; border: none; background: transparent;
            color: var(--muted); border-radius: 9px; cursor: pointer;
        }

        /* Buttons */
        .btn {
            min-height: 44px; padding: 9px 15px; border-radius: 12px;
            border: 1px solid transparent; font-family: inherit;
            font-size: 13.5px; font-weight: 600;
            display: inline-flex; align-items: center; justify-content: center; gap: 7px;
            text-decoration: none; cursor: pointer; transition: transform 0.14s ease;
        }
        .btn:active { transform: scale(0.97); }
        .btn-sm { min-height: 36px; padding: 6px 11px; font-size: 12px; border-radius: 10px; }
        .btn-full { width: 100%; }
        .btn-primary { background: linear-gradient(135deg, var(--royal-deep), var(--royal-bright)); color: #fff; box-shadow: 0 8px 18px rgba(29, 78, 216, 0.24); }
        .btn-emerald { background: var(--emerald); color: #fff; }
        .btn-outline { background: #fff; color: var(--text); border-color: var(--border); }
        .btn-danger-soft { background: var(--danger-soft); color: var(--danger); border-color: var(--danger-border); }

        /* Devices & Logs */
        .dev-item {
            border: 1px solid var(--border); border-radius: 14px; padding: 12px;
            display: flex; align-items: center; justify-content: space-between; gap: 10px;
            margin-bottom: 9px; background: #fff;
        }
        .dev-left { display: flex; align-items: center; gap: 10px; min-width: 0; }
        .dev-ic {
            width: 40px; height: 40px; border-radius: 11px; background: #eff6ff; color: var(--royal-mid);
            display: grid; place-items: center; font-size: 16px; flex-shrink: 0;
        }
        .dev-title { font-size: 13.5px; font-weight: 700; }
        .dev-sub { font-size: 11.5px; color: var(--muted); }

        .log-row {
            display: flex; align-items: center; justify-content: space-between; gap: 10px;
            padding: 9px 0; border-bottom: 1px solid #f1f5f9; font-size: 12.5px;
        }
        .log-row:last-child { border-bottom: none; }

        /* Toast */
        .toast {
            position: fixed; left: 50%; bottom: calc(96px + env(safe-area-inset-bottom));
            transform: translateX(-50%) translateY(18px);
            background: #0f172a; color: #fff; padding: 10px 18px; border-radius: 999px;
            font-size: 13px; font-weight: 600; box-shadow: 0 12px 26px rgba(15, 23, 42, 0.28);
            opacity: 0; pointer-events: none; transition: all 0.22s ease; z-index: 999; white-space: nowrap;
        }
        .toast.show { opacity: 1; transform: translateX(-50%) translateY(0); }
        .toast.err { background: #b91c1c; }
    </style>
</head>
<body>

    <header class="app-header">
        <div class="hdr-left">
            <a href="{{ $dashboardUrl }}" class="hdr-btn" aria-label="ড্যাশবোর্ডে ফিরে যান">
                <i class="fa-solid fa-arrow-left"></i>
            </a>
            <div class="hdr-title">
                <h1>আমার প্রোফাইল</h1>
                <p>তথ্য, ছবি ও একাউন্ট সিকিউরিটি</p>
            </div>
        </div>
        <a href="{{ $referralUrl }}" class="hdr-btn" aria-label="রেফারেল">
            <i class="fa-solid fa-gift"></i>
        </a>
    </header>

    <main class="page-wrap">

        {{-- Hero Profile Card --}}
        <section class="hero-card">
            <div class="hero-top">
                <div class="avatar-wrap">
                    <div class="avatar-frame" id="avatarFrame">
                        @if(!empty($resolvedAvatar))
                            <img src="{{ $resolvedAvatar }}" alt="{{ $userName }}">
                        @else
                            <span>{{ $userInitial }}</span>
                        @endif
                    </div>
                    <label for="userPhotoInput" class="cam-btn" aria-label="প্রোফাইল ছবি পরিবর্তন করুন">
                        <i class="fa-solid fa-camera"></i>
                    </label>
                </div>
                <div class="hero-meta">
                    <div class="hero-name">{{ $userName }}</div>
                    <div class="hero-user">{{ $userUsername !== '' ? '@' . $userUsername : $userEmail }}</div>
                    <div class="hero-chips">
                        <span class="hero-chip"><i class="fa-solid fa-award"></i> {{ $userRole }}</span>
                        <span class="hero-chip num"><i class="fa-solid fa-wallet"></i> ৳{{ number_format($userBalance, 2) }}</span>
                        <span class="hero-chip num"><i class="fa-regular fa-clock"></i> {{ $bdNowLabel }} (BST)</span>
                    </div>
                </div>
            </div>
        </section>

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

        {{-- Photo Upload Strip --}}
        <section class="photo-strip" aria-label="প্রোফাইল ছবি আপলোড">
            <div style="font-size:12.5px; color:#334155;">
                <strong>প্রোফাইল ছবি</strong> (JPG/PNG/WebP, সর্বোচ্চ 2MB)
                <div id="pickedPhotoName" style="color:var(--royal-mid); font-weight:600;"></div>
            </div>
            <div style="display:flex; gap:7px; flex-wrap:wrap; align-items:center;">
                <form method="POST" action="{{ $photoUploadUrl }}" enctype="multipart/form-data" style="display:flex; gap:7px; align-items:center;">
                    @csrf
                    <input type="file" name="photo" id="userPhotoInput" accept="image/jpeg,image/png,image/webp" style="display:none;">
                    <label for="userPhotoInput" class="btn btn-outline btn-sm" style="margin:0;">
                        <i class="fa-regular fa-image"></i> ছবি নিন
                    </label>
                    <button type="submit" class="btn btn-primary btn-sm" id="btnUploadPhoto" style="display:none;">
                        <i class="fa-solid fa-cloud-arrow-up"></i> সেভ
                    </button>
                </form>
                @if(!empty($resolvedAvatar))
                    <form method="POST" action="{{ $photoDeleteUrl }}" onsubmit="return confirm('প্রোফাইল ছবি মুছে ফেলবেন?');">
                        @csrf
                        @method('DELETE')
                        <button type="submit" class="btn btn-danger-soft btn-sm">
                            <i class="fa-solid fa-trash"></i>
                        </button>
                    </form>
                @endif
            </div>
        </section>

        {{-- Referral Quick Card --}}
        @if($refCode !== '')
            <section class="ref-card" aria-label="আপনার রেফারেল কোড">
                <div class="ref-info">
                    <small><i class="fa-solid fa-gift"></i> আপনার রেফারেল কোড</small>
                    <div class="ref-code">{{ $refCode }}</div>
                </div>
                <div class="ref-actions">
                    <button type="button" class="btn btn-emerald btn-sm" data-copy="{{ $refCode }}" data-copy-msg="রেফারেল কোড কপি হয়েছে!">
                        <i class="fa-regular fa-copy"></i> কপি
                    </button>
                    @if($refLink !== '')
                        <button type="button" class="btn btn-outline btn-sm" id="btnShareRef" data-link="{{ $refLink }}" data-code="{{ $refCode }}">
                            <i class="fa-solid fa-share-nodes"></i> শেয়ার
                        </button>
                    @endif
                    <a href="{{ $referralUrl }}" class="btn btn-outline btn-sm">
                        <i class="fa-solid fa-chart-simple"></i> হিসাব
                    </a>
                </div>
            </section>
        @endif

        {{-- Tabs --}}
        <div class="tabs-strip" role="tablist">
            <button type="button" class="tab-btn {{ $activeTab === 'profile' ? 'active' : '' }}" data-tab="profile">
                <i class="fa-solid fa-user-pen"></i> তথ্য
            </button>
            <button type="button" class="tab-btn {{ $activeTab === 'password' ? 'active' : '' }}" data-tab="password">
                <i class="fa-solid fa-lock"></i> পাসওয়ার্ড
            </button>
            <button type="button" class="tab-btn {{ $activeTab === 'pin' ? 'active' : '' }}" data-tab="pin">
                <i class="fa-solid fa-key"></i> পিন (PIN)
            </button>
            <button type="button" class="tab-btn {{ $activeTab === 'devices' ? 'active' : '' }}" data-tab="devices">
                <i class="fa-solid fa-shield-halved"></i> ডিভাইস ও লগ
            </button>
        </div>

        {{-- TAB 1: Profile Details --}}
        <section class="tab-panel {{ $activeTab === 'profile' ? 'active' : '' }}" id="panel-profile">
            <div class="card">
                <h2 class="card-title"><i class="fa-solid fa-id-card"></i> ব্যক্তিগত তথ্য আপডেট</h2>
                <form method="POST" action="{{ $profileUpdateUrl }}">
                    @csrf
                    @method('PUT')
                    <div class="field">
                        <label for="pf_name">পূর্ণ নাম *</label>
                        <input id="pf_name" type="text" name="name" class="input" value="{{ old('name', $userName) }}" required maxlength="120">
                    </div>
                    <div class="field">
                        <label for="pf_username">ইউজারনেম</label>
                        <input id="pf_username" type="text" class="input" value="{{ $userUsername }}" readonly>
                    </div>
                    <div class="field">
                        <label for="pf_email">ইমেইল ঠিকানা</label>
                        <input id="pf_email" type="email" name="email" class="input" value="{{ old('email', $userEmail) }}" maxlength="190">
                    </div>
                    <div class="field">
                        <label for="pf_phone">মোবাইল নম্বর</label>
                        <input id="pf_phone" type="text" name="phone" class="input num" value="{{ old('phone', $userPhone) }}" maxlength="25" placeholder="01XXXXXXXXX">
                    </div>
                    <div class="field">
                        <label for="pf_address">ঠিকানা</label>
                        <input id="pf_address" type="text" name="address" class="input" value="{{ old('address', $userAddress) }}" maxlength="250" placeholder="আপনার ঠিকানা লিখুন">
                    </div>
                    <button type="submit" class="btn btn-primary btn-full">
                        <i class="fa-solid fa-floppy-disk"></i> প্রোফাইল সংরক্ষণ করুন
                    </button>
                </form>
            </div>
        </section>

        {{-- TAB 2: Password --}}
        <section class="tab-panel {{ $activeTab === 'password' ? 'active' : '' }}" id="panel-password">
            <div class="card">
                <h2 class="card-title"><i class="fa-solid fa-lock"></i> পাসওয়ার্ড পরিবর্তন</h2>
                <form method="POST" action="{{ $passwordUrl }}">
                    @csrf
                    <div class="field">
                        <label for="pw_curr">বর্তমান পাসওয়ার্ড *</label>
                        <div class="input-wrap">
                            <input id="pw_curr" type="password" name="current_password" class="input has-eye" required autocomplete="current-password">
                            <button type="button" class="eye-btn js-eye" data-target="pw_curr" aria-label="দেখুন"><i class="fa-regular fa-eye"></i></button>
                        </div>
                    </div>
                    <div class="field">
                        <label for="pw_new">নতুন পাসওয়ার্ড (কমপক্ষে ৬ অক্ষর) *</label>
                        <div class="input-wrap">
                            <input id="pw_new" type="password" name="password" class="input has-eye" required minlength="6" autocomplete="new-password">
                            <button type="button" class="eye-btn js-eye" data-target="pw_new" aria-label="দেখুন"><i class="fa-regular fa-eye"></i></button>
                        </div>
                    </div>
                    <div class="field">
                        <label for="pw_conf">নতুন পাসওয়ার্ড নিশ্চিত করুন *</label>
                        <div class="input-wrap">
                            <input id="pw_conf" type="password" name="password_confirmation" class="input has-eye" required minlength="6" autocomplete="new-password">
                            <button type="button" class="eye-btn js-eye" data-target="pw_conf" aria-label="দেখুন"><i class="fa-regular fa-eye"></i></button>
                        </div>
                    </div>
                    <button type="submit" class="btn btn-primary btn-full">
                        <i class="fa-solid fa-shield-halved"></i> পাসওয়ার্ড আপডেট করুন
                    </button>
                </form>
            </div>
        </section>

        {{-- TAB 3: PIN --}}
        <section class="tab-panel {{ $activeTab === 'pin' ? 'active' : '' }}" id="panel-pin">
            <div class="card">
                <h2 class="card-title"><i class="fa-solid fa-key"></i> ট্রানজেকশন পিন (PIN) পরিবর্তন</h2>
                <form method="POST" action="{{ $pinUrl }}">
                    @csrf
                    <div class="field">
                        <label for="pin_curr">বর্তমান PIN *</label>
                        <div class="input-wrap">
                            <input id="pin_curr" type="password" name="current_pin" class="input has-eye num" required inputmode="numeric" maxlength="8">
                            <button type="button" class="eye-btn js-eye" data-target="pin_curr" aria-label="দেখুন"><i class="fa-regular fa-eye"></i></button>
                        </div>
                    </div>
                    <div class="field">
                        <label for="pin_new">নতুন PIN *</label>
                        <div class="input-wrap">
                            <input id="pin_new" type="password" name="new_pin" class="input has-eye num" required inputmode="numeric" maxlength="8">
                            <button type="button" class="eye-btn js-eye" data-target="pin_new" aria-label="দেখুন"><i class="fa-regular fa-eye"></i></button>
                        </div>
                    </div>
                    <div class="field">
                        <label for="pin_conf">নতুন PIN নিশ্চিত করুন *</label>
                        <div class="input-wrap">
                            <input id="pin_conf" type="password" name="new_pin_confirmation" class="input has-eye num" required inputmode="numeric" maxlength="8">
                            <button type="button" class="eye-btn js-eye" data-target="pin_conf" aria-label="দেখুন"><i class="fa-regular fa-eye"></i></button>
                        </div>
                    </div>
                    <button type="submit" class="btn btn-primary btn-full">
                        <i class="fa-solid fa-key"></i> PIN আপডেট করুন
                    </button>
                </form>
            </div>
        </section>

        {{-- TAB 4: Devices & Login Logs --}}
        <section class="tab-panel {{ $activeTab === 'devices' ? 'active' : '' }}" id="panel-devices">
            <div class="card">
                <h2 class="card-title"><i class="fa-solid fa-mobile-screen-button"></i> সংযুক্ত ডিভাইস সমূহ</h2>
                @forelse($deviceList as $dev)
                    <div class="dev-item">
                        <div class="dev-left">
                            <div class="dev-ic"><i class="fa-solid fa-mobile-screen"></i></div>
                            <div>
                                <div class="dev-title">{{ $dev->device_name ?? $dev->platform ?? 'Trusted Device' }}</div>
                                <div class="dev-sub num">সর্বশেষ: {{ $formatBd($dev->last_used_at ?? $dev->updated_at ?? null) }} (BST)</div>
                            </div>
                        </div>
                        <form method="POST" action="{{ $deviceRemoveUrl }}" onsubmit="return confirm('এই ডিভাইসটি রিমুভ করবেন?');">
                            @csrf
                            <input type="hidden" name="device_id" value="{{ $dev->id ?? '' }}">
                            <button type="submit" class="btn btn-danger-soft btn-sm">রিমুভ</button>
                        </form>
                    </div>
                @empty
                    <div style="text-align:center; padding:18px; font-size:13px; color:var(--muted);">কোনো সংরক্ষিত ডিভাইস পাওয়া যায়নি।</div>
                @endforelse
            </div>

            @if($logList->isNotEmpty())
                <div class="card">
                    <h2 class="card-title"><i class="fa-solid fa-clock-rotate-left"></i> সাম্প্রতিক লগইন</h2>
                    @foreach($logList as $log)
                        <div class="log-row">
                            <span style="font-weight:600;">{{ $log->event ?? $log->status ?? 'Login' }} · {{ $log->ip_address ?? '—' }}</span>
                            <span class="num" style="color:var(--muted);">{{ $formatBd($log->created_at ?? null) }}</span>
                        </div>
                    @endforeach
                </div>
            @endif
        </section>

        {{-- Logout Button --}}
        <form method="POST" action="{{ $logoutUrl }}" onsubmit="return confirm('একাউন্ট থেকে লগআউট করবেন?');">
            @csrf
            <button type="submit" class="btn btn-danger-soft btn-full">
                <i class="fa-solid fa-right-from-bracket"></i> লগআউট করুন
            </button>
        </form>

    </main>

    <div class="toast" id="profileToast" role="status" aria-live="polite"></div>

    @includeIf('user.partials.bottom-nav')

    <script>
        (function () {
            'use strict';

            var toastEl = document.getElementById('profileToast');
            var toastTimer = null;

            function toast(msg, isErr) {
                if (!toastEl || !msg) return;
                toastEl.textContent = msg;
                toastEl.className = 'toast show' + (isErr ? ' err' : '');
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
                    toast('কপি করা যায়নি।', true);
                }
                document.body.removeChild(ta);
            }

            document.querySelectorAll('[data-copy]').forEach(function (el) {
                el.addEventListener('click', function () {
                    copyText(el.getAttribute('data-copy') || '', el.getAttribute('data-copy-msg') || 'কপি হয়েছে!');
                });
            });

            var shareBtn = document.getElementById('btnShareRef');
            if (shareBtn) {
                shareBtn.addEventListener('click', function () {
                    var link = shareBtn.getAttribute('data-link') || '';
                    var code = shareBtn.getAttribute('data-code') || '';
                    var txt = 'আমার রেফারেল কোড ' + code + ' ব্যবহার করে একাউন্ট খুলুন: ' + link;
                    if (navigator.share) {
                        navigator.share({ title: 'রেফারেল ইনভাইট', text: txt, url: link }).catch(function () {});
                    } else {
                        copyText(txt, 'রেফারেল লিংক কপি হয়েছে!');
                    }
                });
            }

            // Tabs
            document.querySelectorAll('.tab-btn').forEach(function (btn) {
                btn.addEventListener('click', function () {
                    var target = btn.getAttribute('data-tab');
                    document.querySelectorAll('.tab-btn').forEach(function (b) { b.classList.toggle('active', b === btn); });
                    document.querySelectorAll('.tab-panel').forEach(function (p) { p.classList.toggle('active', p.id === 'panel-' + target); });
                });
            });

            // Eye toggle
            document.querySelectorAll('.js-eye').forEach(function (btn) {
                btn.addEventListener('click', function () {
                    var input = document.getElementById(btn.getAttribute('data-target'));
                    if (!input) return;
                    var show = input.type === 'password';
                    input.type = show ? 'text' : 'password';
                    var ic = btn.querySelector('i');
                    if (ic) ic.className = show ? 'fa-regular fa-eye-slash' : 'fa-regular fa-eye';
                });
            });

            // Avatar instant preview
            var photoInput = document.getElementById('userPhotoInput');
            var btnUpload = document.getElementById('btnUploadPhoto');
            var pickedName = document.getElementById('pickedPhotoName');
            var frame = document.getElementById('avatarFrame');
            if (photoInput) {
                photoInput.addEventListener('change', function () {
                    var file = photoInput.files && photoInput.files[0];
                    if (!file) return;
                    if (['image/jpeg', 'image/png', 'image/webp'].indexOf(file.type) === -1) {
                        toast('শুধুমাত্র JPG, PNG বা WebP ছবি দিন।', true);
                        photoInput.value = '';
                        return;
                    }
                    if (file.size > 2 * 1024 * 1024) {
                        toast('ছবি সর্বোচ্চ 2MB হতে পারবে।', true);
                        photoInput.value = '';
                        return;
                    }
                    if (pickedName) pickedName.textContent = file.name;
                    if (btnUpload) btnUpload.style.display = 'inline-flex';
                    var reader = new FileReader();
                    reader.onload = function (ev) {
                        if (!frame || !ev.target || !ev.target.result) return;
                        frame.innerHTML = '';
                        var img = document.createElement('img');
                        img.src = ev.target.result;
                        img.alt = 'Preview';
                        frame.appendChild(img);
                    };
                    reader.readAsDataURL(file);
                });
            }
        })();
    </script>
</body>
</html>