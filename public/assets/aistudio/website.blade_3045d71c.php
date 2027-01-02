@php
    $branding = $branding ?? (class_exists(\App\Support\SiteBranding::class) ? \App\Support\SiteBranding::get() : []);
    $siteName = trim((string) ($branding['name'] ?? 'Telecom Server Pro'));
    $logoUrl = $branding['logo_url'] ?? null;
    $faviconUrl = $branding['favicon_url'] ?? null;

    $cfg = $contactSettings ?? [];
    $phone = trim((string) ($cfg['contact_phone'] ?? ''));
    $whatsapp = trim((string) ($cfg['contact_whatsapp'] ?? ''));
    $telegram = trim((string) ($cfg['contact_telegram'] ?? ''));
    $email = trim((string) ($cfg['contact_email'] ?? ''));
    $address = trim((string) ($cfg['contact_address'] ?? ''));
    $supportHours = trim((string) ($cfg['contact_support_hours'] ?? '24/7 Live Support'));

    $facebook = trim((string) ($cfg['social_facebook'] ?? ''));
    $youtube = trim((string) ($cfg['social_youtube'] ?? ''));
    $instagram = trim((string) ($cfg['social_instagram'] ?? ''));
    $tiktok = trim((string) ($cfg['social_tiktok'] ?? ''));
    $linkedin = trim((string) ($cfg['social_linkedin'] ?? ''));
    $twitter = trim((string) ($cfg['social_twitter'] ?? ''));
    $tgChannel = trim((string) ($cfg['social_telegram_channel'] ?? ''));

    $contactPageEnabled = (string) ($cfg['contact_page_enabled'] ?? '1') === '1';
    $socialBarEnabled = (string) ($cfg['social_bar_enabled'] ?? '1') === '1';

    $formAction = \Illuminate\Support\Facades\Route::has('admin.settings.website.update')
        ? route('admin.settings.website.update')
        : url('/admin/settings/website');

    $tabs = [
        [
            'label'  => 'General & Branding',
            'icon'   => 'fa-solid fa-palette',
            'href'   => url('/admin/settings/general'),
            'active' => false,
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
            'href'   => url('/admin/settings/website'),
            'active' => true,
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
    <title>Contact &amp; Social Links · {{ $siteName }}</title>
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
            --blue: #0b57d0;
            --blue-soft: #eff6ff;
            --blue-border: #bfdbfe;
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
            padding-bottom: 60px;
            -webkit-font-smoothing: antialiased;
        }
        a { color: inherit; text-decoration: none; }
        button, input, textarea, select { font: inherit; }

        .admin-topbar {
            position: sticky; top: 0; z-index: 40;
            background: linear-gradient(135deg, #059669, #047857);
            color: #ffffff; padding: 13px clamp(16px, 3vw, 32px);
            display: flex; align-items: center; justify-content: space-between; gap: 12px;
            box-shadow: 0 6px 20px rgba(4, 120, 87, 0.22);
        }
        .topbar-brand { display: flex; align-items: center; gap: 10px; font-size: 17px; font-weight: 800; }
        .topbar-brand-logo {
            width: 35px; height: 35px; border-radius: 10px;
            background: rgba(255, 255, 255, 0.2);
            display: inline-flex; align-items: center; justify-content: center;
            overflow: hidden; flex-shrink: 0;
        }
        .topbar-brand-logo img { width: 100%; height: 100%; object-fit: cover; }
        .btn-back-dash {
            display: inline-flex; align-items: center; gap: 7px;
            padding: 8px 14px; border-radius: 10px;
            background: rgba(255, 255, 255, 0.16); border: 1px solid rgba(255, 255, 255, 0.28);
            color: #ffffff; font-size: 13px; font-weight: 700;
        }
        .btn-back-dash:hover { background: rgba(255, 255, 255, 0.26); }

        .page-wrap { max-width: 1200px; margin: 0 auto; padding: 24px clamp(14px, 3vw, 28px) 0; }
        .page-head { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 12px; margin-bottom: 18px; }
        .page-title { font-size: clamp(21px, 2.2vw, 26px); font-weight: 800; color: var(--navy); display: flex; align-items: center; gap: 10px; }
        .page-title i { color: var(--emerald); }
        .page-sub { font-size: 13.5px; color: var(--slate-500); margin-top: 2px; }

        .settings-tabs {
            display: flex; align-items: center; gap: 8px; overflow-x: auto; padding: 6px; margin-bottom: 20px;
            background: var(--white); border: 1px solid var(--slate-200); border-radius: 16px;
            box-shadow: 0 4px 14px rgba(15, 23, 42, 0.04);
        }
        .settings-tab {
            display: inline-flex; align-items: center; gap: 8px; padding: 10px 15px; border-radius: 11px;
            font-size: 13.5px; font-weight: 700; color: var(--slate-600); white-space: nowrap;
        }
        .settings-tab:hover { background: var(--slate-100); color: var(--navy); }
        .settings-tab.active { background: var(--emerald); color: #ffffff; box-shadow: 0 6px 14px -4px rgba(5, 150, 105, 0.48); }

        .alert { display: flex; align-items: flex-start; gap: 10px; padding: 13px 16px; border-radius: 14px; font-size: 14px; font-weight: 600; margin-bottom: 18px; }
        .alert i { margin-top: 3px; font-size: 16px; }
        .alert-success { background: var(--emerald-soft); border: 1px solid var(--emerald-border); color: #065f46; }
        .alert-error { background: var(--rose-soft); border: 1px solid var(--rose-border); color: #9f1239; }

        .grid-2 { display: grid; grid-template-columns: 1fr; gap: 20px; margin-bottom: 20px; }
        @media (min-width: 920px) { .grid-2 { grid-template-columns: 1fr 1fr; align-items: start; } }

        .panel-card {
            background: var(--white); border: 1px solid var(--slate-200); border-radius: 22px;
            padding: clamp(18px, 2.4vw, 26px); box-shadow: var(--shadow-card); margin-bottom: 20px;
        }
        .panel-head { display: flex; align-items: center; justify-content: space-between; gap: 11px; padding-bottom: 14px; margin-bottom: 18px; border-bottom: 1.5px solid var(--slate-100); }
        .panel-head-left { display: flex; align-items: center; gap: 11px; }
        .panel-head-icon { width: 38px; height: 38px; border-radius: 11px; background: var(--emerald-soft); color: var(--emerald); display: inline-flex; align-items: center; justify-content: center; font-size: 16px; flex-shrink: 0; }
        .panel-head h2 { font-size: 17px; font-weight: 800; color: var(--navy); }
        .panel-head p { font-size: 12.5px; color: var(--slate-500); }

        .form-group { margin-bottom: 15px; }
        .form-label { display: flex; align-items: center; gap: 7px; font-size: 13.5px; font-weight: 700; color: var(--slate-800); margin-bottom: 6px; }
        .form-label i { width: 16px; text-align: center; color: var(--emerald); }
        .form-control {
            width: 100%; height: 45px; padding: 0 14px; border: 1.5px solid var(--slate-300);
            border-radius: 12px; background: var(--white); color: var(--navy); font-size: 14px; font-weight: 500; outline: none;
        }
        .form-control:focus { border-color: var(--emerald); box-shadow: 0 0 0 3.5px rgba(5, 150, 105, 0.14); }
        .form-textarea {
            width: 100%; min-height: 82px; padding: 11px 14px; border: 1.5px solid var(--slate-300);
            border-radius: 12px; background: var(--white); color: var(--navy); font-size: 14px; font-weight: 500; resize: vertical; outline: none;
        }
        .form-textarea:focus { border-color: var(--emerald); box-shadow: 0 0 0 3.5px rgba(5, 150, 105, 0.14); }

        .toggle-list { display: flex; flex-direction: column; gap: 12px; margin-top: 8px; }
        .toggle-item { display: flex; align-items: center; justify-content: space-between; gap: 12px; padding: 13px 15px; border-radius: 14px; background: #f8fafc; border: 1px solid var(--slate-200); }
        .toggle-title { font-size: 14px; font-weight: 700; color: var(--navy); }
        .toggle-desc { font-size: 12px; color: var(--slate-500); }
        .switch { position: relative; display: inline-block; width: 50px; height: 28px; flex-shrink: 0; }
        .switch input { opacity: 0; width: 0; height: 0; }
        .slider { position: absolute; cursor: pointer; inset: 0; background-color: #cbd5e1; border-radius: 999px; transition: .2s ease; }
        .slider::before { position: absolute; content: ""; height: 22px; width: 22px; left: 3px; bottom: 3px; background-color: #ffffff; border-radius: 50%; box-shadow: 0 2px 5px rgba(15, 23, 42, 0.22); transition: .2s ease; }
        .switch input:checked + .slider { background-color: var(--emerald); }
        .switch input:checked + .slider::before { transform: translateX(22px); }

        .save-bar { background: var(--white); border: 1px solid var(--slate-200); border-radius: 18px; padding: 16px 22px; display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 12px; box-shadow: var(--shadow-card); }
        .save-bar-note { font-size: 13px; color: var(--slate-600); font-weight: 600; }
        .btn-save-primary { display: inline-flex; align-items: center; justify-content: center; gap: 9px; height: 48px; padding: 0 26px; border: none; border-radius: 12px; background: linear-gradient(135deg, #059669, #047857); color: #ffffff; font-size: 15px; font-weight: 800; cursor: pointer; box-shadow: 0 10px 22px -6px rgba(5, 150, 105, 0.55); }
    </style>
</head>
<body>
    <header class="admin-topbar">
        <div class="topbar-brand">
            <span class="topbar-brand-logo">
                @if($logoUrl)
                    <img src="{{ $logoUrl }}" alt="{{ $siteName }}">
                @else
                    <i class="fa-solid fa-bolt"></i>
                @endif
            </span>
            <span>{{ $siteName }} · Admin</span>
        </div>
        <a href="{{ url('/admin/dashboard') }}" class="btn-back-dash">
            <i class="fa-solid fa-arrow-left"></i>
            <span>Dashboard</span>
        </a>
    </header>

    <main class="page-wrap">
        <div class="page-head">
            <div>
                <h1 class="page-title"><i class="fa-solid fa-share-nodes"></i> Contact &amp; Social Links</h1>
                <p class="page-sub">হেল্পলাইন, WhatsApp, Telegram, ইমেইল ও সোশ্যাল মিডিয়া লিংকসমূহ পরিচালনা করুন।</p>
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

        <form method="POST" action="{{ $formAction }}" id="contactSocialForm">
            @csrf

            <div class="grid-2">
                <!-- Left Card: Direct Contact & Support -->
                <section class="panel-card" style="margin-bottom:0;">
                    <div class="panel-head">
                        <div class="panel-head-left">
                            <span class="panel-head-icon"><i class="fa-solid fa-headset"></i></span>
                            <div>
                                <h2>Support &amp; Contact Info</h2>
                                <p>ফোন, WhatsApp, Telegram, ইমেইল ও ঠিকানা</p>
                            </div>
                        </div>
                    </div>

                    <div class="form-group">
                        <label class="form-label" for="contactPhone"><i class="fa-solid fa-phone"></i> Helpline / Phone Number</label>
                        <input type="text" id="contactPhone" name="contact_phone" class="form-control" value="{{ old('contact_phone', $phone) }}" placeholder="+88017XXXXXXXX">
                    </div>

                    <div class="form-group">
                        <label class="form-label" for="contactWhatsapp"><i class="fa-brands fa-whatsapp"></i> WhatsApp Number or Link</label>
                        <input type="text" id="contactWhatsapp" name="contact_whatsapp" class="form-control" value="{{ old('contact_whatsapp', $whatsapp) }}" placeholder="017XXXXXXXX বা https://wa.me/88017...">
                    </div>

                    <div class="form-group">
                        <label class="form-label" for="contactTelegram"><i class="fa-brands fa-telegram"></i> Telegram Support Username or Link</label>
                        <input type="text" id="contactTelegram" name="contact_telegram" class="form-control" value="{{ old('contact_telegram', $telegram) }}" placeholder="@username বা https://t.me/username">
                    </div>

                    <div class="form-group">
                        <label class="form-label" for="contactEmail"><i class="fa-solid fa-envelope"></i> Support Email</label>
                        <input type="email" id="contactEmail" name="contact_email" class="form-control" value="{{ old('contact_email', $email) }}" placeholder="support@example.com">
                    </div>

                    <div class="form-group">
                        <label class="form-label" for="supportHours"><i class="fa-solid fa-clock"></i> Support Availability</label>
                        <input type="text" id="supportHours" name="contact_support_hours" class="form-control" value="{{ old('contact_support_hours', $supportHours) }}" placeholder="24/7 Live Support">
                    </div>

                    <div class="form-group" style="margin-bottom:0;">
                        <label class="form-label" for="contactAddress"><i class="fa-solid fa-location-dot"></i> Office Address</label>
                        <textarea id="contactAddress" name="contact_address" class="form-textarea" placeholder="অফিসের ঠিকানা লিখুন...">{{ old('contact_address', $address) }}</textarea>
                    </div>
                </section>

                <!-- Right Card: Social Media & Channels -->
                <section class="panel-card" style="margin-bottom:0;">
                    <div class="panel-head">
                        <div class="panel-head-left">
                            <span class="panel-head-icon"><i class="fa-solid fa-globe"></i></span>
                            <div>
                                <h2>Social Media &amp; Channels</h2>
                                <p>Facebook, YouTube, Telegram Channel ও অন্যান্য লিংক</p>
                            </div>
                        </div>
                    </div>

                    <div class="form-group">
                        <label class="form-label" for="socialFacebook"><i class="fa-brands fa-facebook"></i> Facebook Page / Profile URL</label>
                        <input type="text" id="socialFacebook" name="social_facebook" class="form-control" value="{{ old('social_facebook', $facebook) }}" placeholder="https://facebook.com/yourpage">
                    </div>

                    <div class="form-group">
                        <label class="form-label" for="socialTgChannel"><i class="fa-brands fa-telegram"></i> Telegram Channel / Group Link</label>
                        <input type="text" id="socialTgChannel" name="social_telegram_channel" class="form-control" value="{{ old('social_telegram_channel', $tgChannel) }}" placeholder="https://t.me/yourchannel">
                    </div>

                    <div class="form-group">
                        <label class="form-label" for="socialYoutube"><i class="fa-brands fa-youtube"></i> YouTube Channel URL</label>
                        <input type="text" id="socialYoutube" name="social_youtube" class="form-control" value="{{ old('social_youtube', $youtube) }}" placeholder="https://youtube.com/@yourchannel">
                    </div>

                    <div class="form-group">
                        <label class="form-label" for="socialInstagram"><i class="fa-brands fa-instagram"></i> Instagram URL</label>
                        <input type="text" id="socialInstagram" name="social_instagram" class="form-control" value="{{ old('social_instagram', $instagram) }}" placeholder="https://instagram.com/yourhandle">
                    </div>

                    <div class="form-group">
                        <label class="form-label" for="socialTiktok"><i class="fa-brands fa-tiktok"></i> TikTok URL</label>
                        <input type="text" id="socialTiktok" name="social_tiktok" class="form-control" value="{{ old('social_tiktok', $tiktok) }}" placeholder="https://tiktok.com/@yourhandle">
                    </div>

                    <div class="form-group">
                        <label class="form-label" for="socialLinkedin"><i class="fa-brands fa-linkedin"></i> LinkedIn URL</label>
                        <input type="text" id="socialLinkedin" name="social_linkedin" class="form-control" value="{{ old('social_linkedin', $linkedin) }}" placeholder="https://linkedin.com/company/yourcompany">
                    </div>

                    <div class="toggle-list">
                        <div class="toggle-item">
                            <div>
                                <div class="toggle-title">Show Contact Information on Website</div>
                                <div class="toggle-desc">ইউজার পোর্টাল ও যোগাযোগ পেজে হেল্পলাইন ও সাপোর্ট তথ্য দেখাবে</div>
                            </div>
                            <label class="switch">
                                <input type="checkbox" name="contact_page_enabled" value="1" {{ old('contact_page_enabled', $contactPageEnabled) ? 'checked' : '' }}>
                                <span class="slider"></span>
                            </label>
                        </div>

                        <div class="toggle-item">
                            <div>
                                <div class="toggle-title">Show Social &amp; Channel Links</div>
                                <div class="toggle-desc">সোশ্যাল মিডিয়া ও টেলিগ্রাম চ্যানেল লিংকগুলো সক্রিয় রাখবে</div>
                            </div>
                            <label class="switch">
                                <input type="checkbox" name="social_bar_enabled" value="1" {{ old('social_bar_enabled', $socialBarEnabled) ? 'checked' : '' }}>
                                <span class="slider"></span>
                            </label>
                        </div>
                    </div>
                </section>
            </div>

            <div class="save-bar">
                <div class="save-bar-note">
                    <i class="fa-solid fa-circle-info" style="color:#059669;"></i>
                    সংরক্ষিত কন্টাক্ট ও সোশ্যাল লিংকগুলো ডাটাবেজের <strong>site_settings</strong> টেবিলে সেভ হবে।
                </div>
                <button type="submit" class="btn-save-primary">
                    <i class="fa-solid fa-circle-check"></i>
                    <span>Save Contact &amp; Social Links</span>
                </button>
            </div>
        </form>
    </main>
</body>
</html>
