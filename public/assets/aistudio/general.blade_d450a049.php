@php
    $settings = $settings ?? [];

    $branding        = $branding ?? [];
    $siteName        = trim((string) ($settings['site_name'] ?? $branding['name'] ?? '')) ?: 'Telecom Server Pro';
    $siteTagline     = trim((string) ($settings['site_tagline'] ?? $branding['tagline'] ?? '')) ?: 'Fastest Auto Recharge & Drive Reseller Platform';
    $footerCopyright = trim((string) ($settings['footer_copyright'] ?? $branding['footer_copyright'] ?? '')) ?: ('© ' . date('Y') . ' ' . $siteName . '. All rights reserved.');
    $makeBrandingUrl = function ($value) {
        $value = trim((string) $value);
        if ($value === '') return null;
        if (preg_match('~^https?://~i', $value)) return $value;
        $value = ltrim($value, '/');
        if (str_starts_with($value, 'public/')) $value = substr($value, 7);
        if (str_starts_with($value, 'storage/branding/')) {
            $value = 'branding-assets/' . basename($value);
        }
        return asset($value);
    };
    $logoUrl = $makeBrandingUrl($settings['site_logo'] ?? null);
    $faviconUrl = $makeBrandingUrl($settings['site_favicon'] ?? null);
    $currencySymbol  = trim((string) ($settings['currency_symbol'] ?? '৳'));
    $currencyCode    = trim((string) ($settings['currency_code'] ?? 'BDT'));
    $timezone        = trim((string) ($settings['timezone'] ?? 'Asia/Dhaka'));
    $allowReg        = (string) ($settings['allow_user_registration'] ?? '1') === '1';
    $requireNid      = (string) ($settings['require_nid_on_register'] ?? '1') === '1';


    $formAction = \Illuminate\Support\Facades\Route::has('admin.settings.general.update')
        ? route('admin.settings.general.update')
        : (\Illuminate\Support\Facades\Route::has('admin.global-settings.general.update')
            ? route('admin.global-settings.general.update')
            : url('/admin/settings/general'));

    $tabs = [
        [
            'label'  => 'General & Branding',
            'icon'   => 'fa-solid fa-palette',
            'href'   => url('/admin/settings/general'),
            'active' => true,
        ],
        [
            'label'  => 'Service On / Off Control',
            'icon'   => 'fa-solid fa-sliders',
            'href'   => url('/admin/global/service-control'),
            'active' => false,
        ],
        [
            'label'  => 'App Version Control',
            'icon'   => 'fa-solid fa-mobile-screen-button',
            'href'   => url('/admin/global/app-version'),
            'active' => false,
        ],
        [
            'label'  => 'Contact & Social Links',
            'icon'   => 'fa-solid fa-share-nodes',
            'href'   => url('/admin/settings/contact-social'),
            'active' => false,
        ],
        [
            'label'  => 'Maintenance Mode',
            'icon'   => 'fa-solid fa-screwdriver-wrench',
            'href'   => url('/admin/global/maintenance'),
            'active' => false,
        ],
    ];
@endphp
<!DOCTYPE html>
<html lang="bn">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="robots" content="noindex, nofollow">
    <title>General &amp; Branding · {{ $siteName }}</title>
    @if($faviconUrl)
        <link rel="icon" href="{{ $faviconUrl }}">
    @endif
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Hind+Siliguri:wght@400;500;600;700&family=Plus+Jakarta+Sans:wght@500;600;700;800&display=swap">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">
    <style>
        :root {
            --emerald: #059669;
            --emerald-dark: #047857;
            --emerald-soft: #ecfdf5;
            --emerald-border: #a7f3d0;
            --navy: #0f172a;
            --slate-800: #1e293b;
            --slate-600: #475569;
            --slate-500: #64748b;
            --slate-300: #cbd5e1;
            --slate-200: #e2e8f0;
            --slate-100: #f1f5f9;
            --bg-page: #f3f6fb;
            --white: #ffffff;
            --rose: #e11d48;
            --rose-soft: #fef2f2;
            --rose-border: #fecaca;
            --shadow-card: 0 12px 30px -10px rgba(15, 23, 42, 0.08), 0 2px 6px rgba(15, 23, 42, 0.04);
        }

        *, *::before, *::after { box-sizing: border-box; margin: 0; padding: 0; }
        body {
            font-family: 'Plus Jakarta Sans', 'Hind Siliguri', system-ui, -apple-system, sans-serif;
            background: var(--bg-page);
            color: var(--navy);
            line-height: 1.5;
            padding-bottom: 52px;
            -webkit-font-smoothing: antialiased;
        }
        a { color: inherit; text-decoration: none; }
        button, input, select { font: inherit; }
        :focus-visible { outline: 3px solid rgba(5, 150, 105, 0.35); outline-offset: 2px; }

        .admin-topbar {
            position: sticky;
            top: 0;
            z-index: 40;
            background: linear-gradient(135deg, #059669, #047857);
            color: #ffffff;
            padding: 13px clamp(16px, 3vw, 32px);
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
            box-shadow: 0 6px 20px rgba(4, 120, 87, 0.22);
        }
        .topbar-brand {
            display: flex;
            align-items: center;
            gap: 10px;
            font-size: 17px;
            font-weight: 800;
            letter-spacing: -0.01em;
        }
        .topbar-brand-logo {
            width: 35px;
            height: 35px;
            border-radius: 10px;
            background: rgba(255, 255, 255, 0.2);
            display: inline-flex;
            align-items: center;
            justify-content: center;
            font-size: 16px;
            overflow: hidden;
            flex-shrink: 0;
        }
        .topbar-brand-logo img { width: 100%; height: 100%; object-fit: cover; }
        .btn-back-dash {
            display: inline-flex;
            align-items: center;
            gap: 7px;
            padding: 8px 14px;
            border-radius: 10px;
            background: rgba(255, 255, 255, 0.16);
            border: 1px solid rgba(255, 255, 255, 0.28);
            color: #ffffff;
            font-size: 13px;
            font-weight: 700;
            transition: background-color .15s ease;
        }
        .btn-back-dash:hover { background: rgba(255, 255, 255, 0.26); }

        .page-wrap {
            max-width: 1180px;
            margin: 0 auto;
            padding: 24px clamp(14px, 3vw, 28px) 0;
        }
        .page-head {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
            margin-bottom: 18px;
        }
        .page-title {
            font-size: clamp(21px, 2.2vw, 26px);
            font-weight: 800;
            color: var(--navy);
            display: flex;
            align-items: center;
            gap: 10px;
        }
        .page-title i { color: var(--emerald); }
        .page-sub { font-size: 13.5px; color: var(--slate-500); margin-top: 2px; }
        .status-chip {
            display: inline-flex;
            align-items: center;
            gap: 7px;
            padding: 7px 14px;
            border-radius: 999px;
            background: var(--emerald-soft);
            border: 1px solid var(--emerald-border);
            color: var(--emerald-dark);
            font-size: 12.5px;
            font-weight: 700;
        }
        .status-dot { width: 8px; height: 8px; border-radius: 50%; background: var(--emerald); }

        .settings-tabs {
            display: flex;
            align-items: center;
            gap: 8px;
            overflow-x: auto;
            padding: 6px;
            margin-bottom: 20px;
            background: var(--white);
            border: 1px solid var(--slate-200);
            border-radius: 16px;
            box-shadow: 0 4px 14px rgba(15, 23, 42, 0.04);
        }
        .settings-tab {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            padding: 10px 15px;
            border-radius: 11px;
            font-size: 13.5px;
            font-weight: 700;
            color: var(--slate-600);
            white-space: nowrap;
            transition: all .15s ease;
        }
        .settings-tab:hover { background: var(--slate-100); color: var(--navy); }
        .settings-tab.active {
            background: var(--emerald);
            color: #ffffff;
            box-shadow: 0 6px 14px -4px rgba(5, 150, 105, 0.48);
        }

        .alert {
            display: flex;
            align-items: flex-start;
            gap: 10px;
            padding: 13px 16px;
            border-radius: 14px;
            font-size: 14px;
            font-weight: 600;
            margin-bottom: 18px;
        }
        .alert i { margin-top: 3px; font-size: 16px; }
        .alert-success { background: var(--emerald-soft); border: 1px solid var(--emerald-border); color: #065f46; }
        .alert-error { background: var(--rose-soft); border: 1px solid var(--rose-border); color: #9f1239; }

        .settings-grid {
            display: grid;
            grid-template-columns: 1fr;
            gap: 20px;
        }
        @media (min-width: 900px) {
            .settings-grid { grid-template-columns: 1.18fr 0.82fr; align-items: start; }
        }

        .panel-card {
            background: var(--white);
            border: 1px solid var(--slate-200);
            border-radius: 22px;
            padding: clamp(18px, 2.4vw, 26px);
            box-shadow: var(--shadow-card);
        }
        .panel-head {
            display: flex;
            align-items: center;
            gap: 11px;
            padding-bottom: 14px;
            margin-bottom: 18px;
            border-bottom: 1.5px solid var(--slate-100);
        }
        .panel-head-icon {
            width: 38px;
            height: 38px;
            border-radius: 11px;
            background: var(--emerald-soft);
            color: var(--emerald);
            display: inline-flex;
            align-items: center;
            justify-content: center;
            font-size: 16px;
        }
        .panel-head h2 { font-size: 17px; font-weight: 800; color: var(--navy); }
        .panel-head p { font-size: 12.5px; color: var(--slate-500); }

        .form-group { margin-bottom: 16px; }
        .form-label { display: block; font-size: 13.5px; font-weight: 700; color: var(--slate-800); margin-bottom: 6px; }
        .form-label span.req { color: var(--rose); }
        .form-control {
            width: 100%;
            height: 46px;
            padding: 0 14px;
            border: 1.5px solid var(--slate-300);
            border-radius: 12px;
            background: var(--white);
            color: var(--navy);
            font-size: 14.5px;
            font-weight: 500;
            outline: none;
            transition: border-color .15s ease, box-shadow .15s ease;
        }
        .form-control:focus { border-color: var(--emerald); box-shadow: 0 0 0 3.5px rgba(5, 150, 105, 0.14); }

        .row-2 { display: grid; grid-template-columns: 1fr; gap: 14px; }
        @media (min-width: 560px) { .row-2 { grid-template-columns: 1fr 1fr; } }

        .toggle-list { display: flex; flex-direction: column; gap: 12px; margin-top: 8px; }
        .toggle-item {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
            padding: 13px 15px;
            border-radius: 14px;
            background: #f8fafc;
            border: 1px solid var(--slate-200);
        }
        .toggle-title { font-size: 14px; font-weight: 700; color: var(--navy); }
        .toggle-desc { font-size: 12px; color: var(--slate-500); }

        .switch { position: relative; display: inline-block; width: 50px; height: 28px; flex-shrink: 0; }
        .switch input { opacity: 0; width: 0; height: 0; }
        .slider {
            position: absolute; cursor: pointer; inset: 0;
            background-color: #cbd5e1; border-radius: 999px; transition: .2s ease;
        }
        .slider::before {
            position: absolute; content: ""; height: 22px; width: 22px; left: 3px; bottom: 3px;
            background-color: #ffffff; border-radius: 50%; box-shadow: 0 2px 5px rgba(15, 23, 42, 0.22); transition: .2s ease;
        }
        .switch input:checked + .slider { background-color: var(--emerald); }
        .switch input:checked + .slider::before { transform: translateX(22px); }

        .asset-box {
            border: 1.5px dashed var(--slate-300);
            border-radius: 16px;
            padding: 16px;
            background: #f8fafc;
            text-align: center;
            margin-bottom: 16px;
            transition: border-color .15s ease, background-color .15s ease;
        }
        .asset-box.drag-over {
            border-color: var(--emerald);
            background: var(--emerald-soft);
        }
        .logo-preview-frame {
            width: 100%;
            min-height: 126px;
            border-radius: 13px;
            background: #ffffff;
            border: 1px solid var(--slate-200);
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 14px;
            margin-bottom: 12px;
            overflow: hidden;
        }
        .logo-preview-frame img { max-width: 190px; max-height: 92px; object-fit: contain; display: block; }
        .favicon-preview-frame {
            width: 68px;
            height: 68px;
            margin: 0 auto 12px;
            border-radius: 16px;
            background: #ffffff;
            border: 1px solid var(--slate-200);
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 10px;
        }
        .favicon-preview-frame img { width: 42px; height: 42px; object-fit: contain; }
        .placeholder-badge {
            display: flex; flex-direction: column; align-items: center; gap: 6px;
            color: var(--slate-500); font-size: 12.5px; font-weight: 600;
        }
        .placeholder-badge i { font-size: 26px; color: var(--emerald); }

        .asset-actions { display: flex; flex-wrap: wrap; align-items: center; justify-content: center; gap: 8px; }
        .btn-upload-label {
            display: inline-flex; align-items: center; gap: 7px; padding: 8px 14px;
            border-radius: 10px; background: var(--navy); color: #ffffff;
            font-size: 13px; font-weight: 700; cursor: pointer; transition: opacity .15s ease;
        }
        .btn-upload-label:hover { opacity: 0.9; }
        .btn-remove-asset {
            display: inline-flex; align-items: center; gap: 6px; padding: 8px 12px;
            border-radius: 10px; background: var(--rose-soft); border: 1px solid var(--rose-border);
            color: var(--rose); font-size: 12.5px; font-weight: 700; cursor: pointer;
        }
        .hidden-file { display: none; }

        .live-mini-preview {
            border-radius: 16px;
            border: 1px solid var(--slate-200);
            background: linear-gradient(135deg, #eef2ff, #f0f9ff);
            padding: 14px;
        }
        .live-mini-tag {
            font-size: 11px; font-weight: 800; text-transform: uppercase;
            letter-spacing: .05em; color: var(--slate-500); margin-bottom: 8px;
        }
        .live-mini-bar {
            background: #ffffff; border: 1px solid var(--slate-200); border-radius: 13px;
            padding: 10px 13px; display: flex; align-items: center; gap: 10px;
        }
        .mini-avatar {
            width: 38px; height: 38px; border-radius: 50%; border: 2px solid #11185e;
            background: #f8fafc; display: flex; align-items: center; justify-content: center;
            overflow: hidden; flex-shrink: 0; color: #11185e;
        }
        .mini-avatar img { width: 100%; height: 100%; object-fit: cover; }
        .mini-site-name { font-size: 14.5px; font-weight: 800; color: #11185e; text-transform: uppercase; }
        .mini-site-tag { font-size: 11.5px; color: var(--slate-500); }

        .save-bar {
            margin-top: 20px; background: var(--white); border: 1px solid var(--slate-200);
            border-radius: 18px; padding: 16px 22px; display: flex; flex-wrap: wrap;
            align-items: center; justify-content: space-between; gap: 12px; box-shadow: var(--shadow-card);
        }
        .save-bar-note { font-size: 13px; color: var(--slate-600); font-weight: 600; }
        .btn-save-primary {
            display: inline-flex; align-items: center; justify-content: center; gap: 9px;
            height: 48px; padding: 0 26px; border: none; border-radius: 12px;
            background: linear-gradient(135deg, #059669, #047857); color: #ffffff;
            font-size: 15px; font-weight: 800; cursor: pointer;
            box-shadow: 0 10px 22px -6px rgba(5, 150, 105, 0.55); transition: transform .12s ease, opacity .15s ease;
        }
        .btn-save-primary:hover { opacity: 0.95; }
        .btn-save-primary:active { transform: scale(0.98); }
        .btn-save-primary:disabled { opacity: 0.7; cursor: progress; }
        .upload-status-note { margin: 10px 4px 0; font-size: 12px; font-weight: 600; line-height: 1.5; }
    </style>
</head>
<body>
    <header class="admin-topbar">
        <div class="topbar-brand">
            <span class="topbar-brand-logo" id="topbarLogoBox">
                @if($logoUrl)
                    <img src="{{ $logoUrl }}" alt="{{ $siteName }}" id="topbarLogoImg" onerror="topbarLogoFailed()">
                    <i class="fa-solid fa-bolt" id="topbarLogoIcon" style="display:none;"></i>
                @else
                    <i class="fa-solid fa-bolt" id="topbarLogoIcon"></i>
                @endif
            </span>
            <span id="topbarBrandTitle">{{ $siteName }} · Admin</span>
        </div>
        <a href="{{ url('/admin/dashboard') }}" class="btn-back-dash">
            <i class="fa-solid fa-arrow-left"></i>
            <span>Dashboard</span>
        </a>
    </header>

    <main class="page-wrap">
        <div class="page-head">
            <div>
                <h1 class="page-title"><i class="fa-solid fa-globe"></i> Global Settings</h1>
                <p class="page-sub">ওয়েবসাইটের মূল পরিচয়, লোগো, ফেভিকন, কারেন্সি ও রেজিস্ট্রেশন পলিসি পরিচালনা করুন।</p>
            </div>
            <div class="status-chip">
                <span class="status-dot"></span>
                <span>DB Sync Active</span>
            </div>
        </div>

        <nav class="settings-tabs" aria-label="Global Settings Sections">
            @foreach($tabs as $tab)
                <a href="{{ $tab['href'] }}" class="settings-tab {{ $tab['active'] ? 'active' : '' }}">
                    <i class="{{ $tab['icon'] }}"></i>
                    <span>{{ $tab['label'] }}</span>
                </a>
            @endforeach
        </nav>

        @if(session('success'))
            <div class="alert alert-success" role="status">
                <i class="fa-solid fa-circle-check"></i>
                <span>{{ session('success') }}</span>
            </div>
        @endif

        @if(session('error'))
            <div class="alert alert-error" role="alert">
                <i class="fa-solid fa-circle-exclamation"></i>
                <span>{{ session('error') }}</span>
            </div>
        @endif

        @if($errors->any())
            <div class="alert alert-error" role="alert">
                <i class="fa-solid fa-circle-exclamation"></i>
                <span>{{ $errors->first() }}</span>
            </div>
        @endif

        <form method="POST" action="{{ $formAction }}" enctype="multipart/form-data" id="generalSettingsForm">
            @csrf

            <div class="settings-grid">
                <section class="panel-card">
                    <div class="panel-head">
                        <span class="panel-head-icon"><i class="fa-solid fa-building-shield"></i></span>
                        <div>
                            <h2>Brand Identity &amp; System</h2>
                            <p>ইউজার প্যানেল, লগইন পেজ ও অ্যাপ হেডারে প্রদর্শিত মূল তথ্য</p>
                        </div>
                    </div>

                    <div class="form-group">
                        <label class="form-label" for="siteNameInput">Site Name <span class="req">*</span></label>
                        <input type="text"
                               id="siteNameInput"
                               name="site_name"
                               class="form-control"
                               value="{{ old('site_name', $siteName) }}"
                               placeholder="যেমন: Telecom Server Pro"
                               required>
                    </div>

                    <div class="form-group">
                        <label class="form-label" for="siteTaglineInput">Site Tagline / Subtitle</label>
                        <input type="text"
                               id="siteTaglineInput"
                               name="site_tagline"
                               class="form-control"
                               value="{{ old('site_tagline', $siteTagline) }}"
                               placeholder="যেমন: Fastest Auto Recharge & Drive Reseller Platform">
                    </div>

                    <div class="form-group">
                        <label class="form-label" for="footerCopyrightInput">Footer Copyright Text</label>
                        <input type="text"
                               id="footerCopyrightInput"
                               name="footer_copyright"
                               class="form-control"
                               value="{{ old('footer_copyright', $footerCopyright) }}"
                               placeholder="© 2026 Telecom Server Pro">
                    </div>

                    <div class="row-2">
                        <div class="form-group">
                            <label class="form-label" for="currencySymbolInput">Currency Symbol <span class="req">*</span></label>
                            <input type="text"
                                   id="currencySymbolInput"
                                   name="currency_symbol"
                                   class="form-control"
                                   value="{{ old('currency_symbol', $currencySymbol) }}"
                                   placeholder="৳"
                                   required>
                        </div>

                        <div class="form-group">
                            <label class="form-label" for="currencyCodeInput">Currency Code</label>
                            <input type="text"
                                   id="currencyCodeInput"
                                   name="currency_code"
                                   class="form-control"
                                   value="{{ old('currency_code', $currencyCode) }}"
                                   placeholder="BDT">
                        </div>
                    </div>

                    <div class="form-group">
                        <label class="form-label" for="timezoneSelect">System Timezone</label>
                        <select id="timezoneSelect" name="timezone" class="form-control">
                            <option value="Asia/Dhaka" {{ old('timezone', $timezone) === 'Asia/Dhaka' ? 'selected' : '' }}>Asia/Dhaka (GMT +06:00 · Bangladesh)</option>
                            <option value="Asia/Kolkata" {{ old('timezone', $timezone) === 'Asia/Kolkata' ? 'selected' : '' }}>Asia/Kolkata (GMT +05:30)</option>
                            <option value="Asia/Dubai" {{ old('timezone', $timezone) === 'Asia/Dubai' ? 'selected' : '' }}>Asia/Dubai (GMT +04:00)</option>
                            <option value="Asia/Riyadh" {{ old('timezone', $timezone) === 'Asia/Riyadh' ? 'selected' : '' }}>Asia/Riyadh (GMT +03:00)</option>
                            <option value="UTC" {{ old('timezone', $timezone) === 'UTC' ? 'selected' : '' }}>UTC (GMT +00:00)</option>
                        </select>
                    </div>

                    <div class="toggle-list">
                        <div class="toggle-item">
                            <div>
                                <div class="toggle-title">Allow New User Registration</div>
                                <div class="toggle-desc">চালু থাকলে নতুন রিসেলার/ইউজার রেজিস্ট্রেশন করতে পারবেন</div>
                            </div>
                            <label class="switch">
                                <input type="checkbox" name="allow_user_registration" value="1" {{ old('allow_user_registration', $allowReg) ? 'checked' : '' }}>
                                <span class="slider"></span>
                            </label>
                        </div>

                        <div class="toggle-item">
                            <div>
                                <div class="toggle-title">Require NID on Registration</div>
                                <div class="toggle-desc">রেজিস্ট্রেশন ফর্মে জাতীয় পরিচয়পত্র (NID) নম্বর বাধ্যতামূলক রাখুন</div>
                            </div>
                            <label class="switch">
                                <input type="checkbox" name="require_nid_on_register" value="1" {{ old('require_nid_on_register', $requireNid) ? 'checked' : '' }}>
                                <span class="slider"></span>
                            </label>
                        </div>
                    </div>
                </section>

                <section class="panel-card">
                    <div class="panel-head">
                        <span class="panel-head-icon"><i class="fa-solid fa-image"></i></span>
                        <div>
                            <h2>Logo, Favicon &amp; Preview</h2>
                            <p>PNG, JPG, WEBP, SVG বা GIF ফরম্যাটে আপলোড করুন (Logo Max 10MB)</p>
                        </div>
                    </div>

                    <div class="form-group">
                        <label class="form-label">Site Logo (Max 10MB)</label>
                        <div class="asset-box" data-drop-type="logo">
                            <div class="logo-preview-frame" id="logoPreviewFrame">
                                @if($logoUrl)
                                    <img src="{{ $logoUrl }}" alt="Site Logo" id="logoPreviewImg" onerror="brokenPreview('logoPreviewFrame', 'লোগো ফাইলটি পাওয়া যাচ্ছে না। আবার আপলোড করুন।')">
                                @else
                                    <div class="placeholder-badge" id="logoPlaceholder">
                                        <i class="fa-solid fa-cloud-arrow-up"></i>
                                        <span>লোগো ড্র্যাগ করুন বা আপলোড বাটনে ক্লিক করুন</span>
                                    </div>
                                @endif
                            </div>

                            <input type="hidden" name="remove_logo" id="removeLogoFlag" value="0">
                            <input type="file" name="site_logo" id="siteLogoInput" class="hidden-file" accept="image/png,image/jpeg,image/webp,image/svg+xml,image/gif">

                            <div class="asset-actions">
                                <label for="siteLogoInput" class="btn-upload-label">
                                    <i class="fa-solid fa-upload"></i>
                                    <span>Upload Logo</span>
                                </label>
                                <button type="button" class="btn-remove-asset" id="btnRemoveLogo" style="{{ $logoUrl ? '' : 'display:none;' }}">
                                    <i class="fa-solid fa-trash-can"></i>
                                    <span>Remove</span>
                                </button>
                            </div>
                        </div>
                    </div>

                    <div class="form-group">
                        <label class="form-label">Site Favicon (Max 1MB)</label>
                        <div class="asset-box" data-drop-type="favicon">
                            <div class="favicon-preview-frame" id="faviconPreviewFrame">
                                @if($faviconUrl)
                                    <img src="{{ $faviconUrl }}" alt="Favicon" id="faviconPreviewImg" onerror="brokenPreview('faviconPreviewFrame', 'Favicon')">
                                @else
                                    <div class="placeholder-badge" id="faviconPlaceholder">
                                        <i class="fa-solid fa-icons" style="font-size:22px;"></i>
                                    </div>
                                @endif
                            </div>

                            <input type="hidden" name="remove_favicon" id="removeFaviconFlag" value="0">
                            <input type="file" name="site_favicon" id="siteFaviconInput" class="hidden-file" accept="image/png,image/jpeg,image/x-icon,image/webp,image/svg+xml">

                            <div class="asset-actions">
                                <label for="siteFaviconInput" class="btn-upload-label">
                                    <i class="fa-solid fa-upload"></i>
                                    <span>Upload Favicon</span>
                                </label>
                                <button type="button" class="btn-remove-asset" id="btnRemoveFavicon" style="{{ $faviconUrl ? '' : 'display:none;' }}">
                                    <i class="fa-solid fa-trash-can"></i>
                                    <span>Remove</span>
                                </button>
                            </div>
                        </div>
                    </div>

                    <div class="live-mini-preview">
                        <div class="live-mini-tag"><i class="fa-solid fa-eye"></i> User &amp; Admin Header Live Preview</div>
                        <div class="live-mini-bar">
                            <div class="mini-avatar" id="miniAvatarBox">
                                @if($logoUrl)
                                    <img src="{{ $logoUrl }}" alt="Logo" id="miniAvatarImg" onerror="this.style.display='none';">
                                @else
                                    <i class="fa-solid fa-user" id="miniAvatarIcon"></i>
                                @endif
                            </div>
                            <div>
                                <div class="mini-site-name" id="previewSiteName">{{ $siteName }}</div>
                                <div class="mini-site-tag" id="previewSiteTag">{{ $siteTagline }}</div>
                            </div>
                        </div>
                    </div>
                </section>
            </div>

            <div class="save-bar">
                <div class="save-bar-note">
                    <i class="fa-solid fa-database" style="color:#059669;"></i>
                    সেভ করলে <strong>site_settings</strong> ডাটাবেজে সংরক্ষিত হয়ে ইউজার ও অ্যাডমিন প্যানেলে সাথে সাথে আপডেট হবে।
                </div>
                <button type="submit" class="btn-save-primary" id="saveGeneralBtn">
                    <i class="fa-solid fa-circle-check"></i>
                    <span>Save General &amp; Branding Settings</span>
                </button>
            </div>
        </form>
    </main>

    <script>
        const DEFAULTS = @json([
            'name'    => 'Telecom Server Pro',
            'tagline' => 'Fastest Auto Recharge & Drive Reseller Platform',
        ]);

        const ASSETS = {
            logo: {
                label: 'Site Logo', maxBytes: 10 * 1024 * 1024, maxLabel: '10MB',
                inputId: 'siteLogoInput', flagId: 'removeLogoFlag', frameId: 'logoPreviewFrame', btnId: 'btnRemoveLogo',
                types: ['image/png', 'image/jpeg', 'image/webp', 'image/svg+xml', 'image/gif'],
            },
            favicon: {
                label: 'Site Favicon', maxBytes: 1024 * 1024, maxLabel: '1MB',
                inputId: 'siteFaviconInput', flagId: 'removeFaviconFlag', frameId: 'faviconPreviewFrame', btnId: 'btnRemoveFavicon',
                types: ['image/png', 'image/jpeg', 'image/webp', 'image/svg+xml', 'image/x-icon', 'image/vnd.microsoft.icon'],
            },
        };

        const $ = (id) => document.getElementById(id);

        function el(tag, attrs = {}, text = '') {
            const node = document.createElement(tag);
            Object.entries(attrs).forEach(([key, value]) => node.setAttribute(key, value));
            if (text) node.textContent = text;
            return node;
        }

        function placeholder(iconClass, text = '', iconStyle = '') {
            const wrap = el('div', { class: 'placeholder-badge' });
            wrap.appendChild(el('i', { class: iconClass, ...(iconStyle ? { style: iconStyle } : {}) }));
            if (text) wrap.appendChild(el('span', {}, text));
            return wrap;
        }

        function brokenPreview(frameId, message) {
            $(frameId).replaceChildren(placeholder('fa-solid fa-triangle-exclamation', message, 'color:#e11d48;'));
        }

        function topbarLogoFailed() {
            $('topbarLogoBox').replaceChildren(el('i', { class: 'fa-solid fa-bolt' }));
        }

        function syncLivePreview() {
            const name = $('siteNameInput').value.trim() || DEFAULTS.name;
            const tagline = $('siteTaglineInput').value.trim() || DEFAULTS.tagline;
            $('previewSiteName').textContent = name;
            $('previewSiteTag').textContent = tagline;
            $('topbarBrandTitle').textContent = name + ' · Admin';
        }

        function validateFile(file, type) {
            const asset = ASSETS[type];
            const isIco = type === 'favicon' && /\.ico$/i.test(file.name);
            if (!asset.types.includes(file.type) && !isIco) {
                return 'এই ফরম্যাটটি সমর্থিত নয়। ' + asset.label + ' এর জন্য সঠিক ছবি বাছাই করুন।';
            }
            if (file.size > asset.maxBytes) {
                return asset.label + ' সর্বোচ্চ ' + asset.maxLabel + ' হতে পারবে।';
            }
            return null;
        }

        function showUploadedPreview(type, src) {
            const asset = ASSETS[type];
            $(asset.flagId).value = '0';
            $(asset.btnId).style.display = 'inline-flex';

            const img = el('img', { src, alt: asset.label, id: type === 'logo' ? 'logoPreviewImg' : 'faviconPreviewImg' });
            $(asset.frameId).replaceChildren(img);

            if (type === 'logo') {
                $('miniAvatarBox').replaceChildren(el('img', { src, alt: 'Logo', id: 'miniAvatarImg' }));
                $('topbarLogoBox').replaceChildren(el('img', { src, alt: 'Logo', id: 'topbarLogoImg' }));
            }
        }

        // Android Gallery / Photo Picker safe upload:
        // Read the selected file immediately into memory, then replace the
        // temporary provider-backed File with a fresh browser-owned File.
        // This avoids stale temporary URI errors such as ERR_UPLOAD_FILE_CHANGED.
        let assetProcessing = 0;
        let submitAfterAssetProcessing = false;
        let submittingGeneralForm = false;

        function applyFile(type, file) {
            const error = validateFile(file, type);
            if (error) {
                showAssetMessage(type, error, true);
                return false;
            }

            assetProcessing++;
            showAssetMessage(type, 'ছবিটি প্রস্তুত হচ্ছে…', false);

            const reader = new FileReader();
            reader.onload = () => {
                try {
                    const bytes = reader.result;
                    const stableFile = new File([bytes], safeFileName(file.name, type), {
                        type: file.type || mimeFromName(file.name),
                        lastModified: Date.now()
                    });

                    // Re-attach the in-memory copy to the real form input.
                    const input = $(ASSETS[type].inputId);
                    const transfer = new DataTransfer();
                    transfer.items.add(stableFile);
                    input.files = transfer.files;

                    const previewUrl = URL.createObjectURL(stableFile);
                    showUploadedPreview(type, previewUrl);
                    showAssetMessage(type, 'ছবি প্রস্তুত। Save চাপলে আপলোড হবে।', false);
                } catch (err) {
                    showAssetMessage(type, 'এই ছবিটি প্রস্তুত করা যায়নি। আবার ছবি নির্বাচন করুন।', true);
                    const input = $(ASSETS[type].inputId);
                    if (input) input.value = '';
                } finally {
                    assetProcessing = Math.max(0, assetProcessing - 1);
                    if (assetProcessing === 0 && submitAfterAssetProcessing) {
                        submitAfterAssetProcessing = false;
                        const form = $('generalSettingsForm');
                        if (form && typeof form.requestSubmit === 'function') {
                            form.requestSubmit();
                        } else if (form) {
                            form.submit();
                        }
                    }
                }
            };
            reader.onerror = () => {
                assetProcessing = Math.max(0, assetProcessing - 1);
                showAssetMessage(type, 'ছবিটি পড়া যায়নি। আবার নির্বাচন করুন।', true);
                const input = $(ASSETS[type].inputId);
                if (input) input.value = '';
            };
            reader.readAsArrayBuffer(file);
            return true;
        }

        function safeFileName(originalName, type) {
            const ext = (String(originalName || '').split('.').pop() || (type === 'logo' ? 'png' : 'ico'))
                .toLowerCase().replace(/[^a-z0-9]/g, '');
            return (type === 'logo' ? 'site-logo.' : 'site-favicon.') + (ext || 'png');
        }

        function mimeFromName(name) {
            const ext = String(name || '').split('.').pop().toLowerCase();
            return ({ jpg: 'image/jpeg', jpeg: 'image/jpeg', png: 'image/png', webp: 'image/webp', gif: 'image/gif', svg: 'image/svg+xml', ico: 'image/x-icon' })[ext] || 'application/octet-stream';
        }

        function showAssetMessage(type, message, isError) {
            const input = $(ASSETS[type].inputId);
            if (!input) return;
            let note = document.getElementById(type + 'UploadStatus');
            if (!note) {
                note = el('div', { id: type + 'UploadStatus', class: 'upload-status-note' });
                const box = input.closest('.asset-box');
                if (box) box.appendChild(note);
            }
            note.textContent = message;
            note.style.color = isError ? '#b91c1c' : '#047857';
        }

        function handleFileSelect(input, type) {
            const file = input.files && input.files[0];
            if (!file) return;
            if (!applyFile(type, file)) input.value = '';
        }

        function clearAsset(type) {
            const asset = ASSETS[type];
            $(asset.inputId).value = '';
            $(asset.flagId).value = '1';
            $(asset.btnId).style.display = 'none';

            if (type === 'logo') {
                $(asset.frameId).replaceChildren(placeholder('fa-solid fa-cloud-arrow-up', 'লোগো সরানো হয়েছে (সেভ করুন)'));
                $('miniAvatarBox').replaceChildren(el('i', { class: 'fa-solid fa-user' }));
                $('topbarLogoBox').replaceChildren(el('i', { class: 'fa-solid fa-bolt' }));
            } else {
                $(asset.frameId).replaceChildren(placeholder('fa-solid fa-icons', '', 'font-size:22px;'));
            }
        }

        function setupDropZone(box) {
            const type = box.getAttribute('data-drop-type');
            const input = $(ASSETS[type].inputId);

            ['dragenter', 'dragover'].forEach((name) => box.addEventListener(name, (e) => {
                e.preventDefault();
                box.classList.add('drag-over');
            }));

            ['dragleave', 'drop'].forEach((name) => box.addEventListener(name, (e) => {
                e.preventDefault();
                box.classList.remove('drag-over');
            }));

            box.addEventListener('drop', (e) => {
                const file = e.dataTransfer && e.dataTransfer.files[0];
                if (!file || !applyFile(type, file)) return;
                try {
                    const transfer = new DataTransfer();
                    transfer.items.add(file);
                    input.files = transfer.files;
                } catch (err) {
                    // Older browsers fallback
                }
            });
        }

        function resetSubmitButton() {
            const btn = $('saveGeneralBtn');
            if (!btn) return;
            btn.disabled = false;
            btn.replaceChildren(
                el('i', { class: 'fa-solid fa-circle-check' }),
                el('span', {}, 'Save General & Branding Settings')
            );
        }

        document.addEventListener('DOMContentLoaded', () => {
            ['siteNameInput', 'siteTaglineInput'].forEach((id) => $(id).addEventListener('input', syncLivePreview));
            $('siteLogoInput').addEventListener('change', function () { handleFileSelect(this, 'logo'); });
            $('siteFaviconInput').addEventListener('change', function () { handleFileSelect(this, 'favicon'); });
            $('btnRemoveLogo').addEventListener('click', function () { clearAsset('logo'); });
            $('btnRemoveFavicon').addEventListener('click', function () { clearAsset('favicon'); });
            document.querySelectorAll('.asset-box[data-drop-type]').forEach(setupDropZone);

            const form = $('generalSettingsForm');
            form.addEventListener('submit', (e) => {
                // Wait until Gallery/Photo Picker files have been copied into
                // browser memory and reattached to the form.
                if (assetProcessing > 0) {
                    e.preventDefault();
                    submitAfterAssetProcessing = true;
                    const btn = $('saveGeneralBtn');
                    btn.disabled = true;
                    btn.replaceChildren(el('i', { class: 'fa-solid fa-spinner fa-spin' }), el('span', {}, 'ছবি প্রস্তুত হচ্ছে…'));
                    return;
                }

                if (submittingGeneralForm) {
                    e.preventDefault();
                    return;
                }
                submittingGeneralForm = true;
                const btn = $('saveGeneralBtn');
                btn.disabled = true;
                btn.replaceChildren(el('i', { class: 'fa-solid fa-spinner fa-spin' }), el('span', {}, 'Saving to Database...'));
            });
        });

        window.addEventListener('pageshow', resetSubmitButton);
    </script>
</body>
</html>
