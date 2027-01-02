@extends('admin.layouts.admin')

@section('title', 'Dashboard Display Settings')

@push('styles')
<style>
    .dds-wrap {
        max-width: 1180px;
        margin: 0 auto;
    }

    /* Top Sub-Navigation Pills (Matching Dashboard Icons / Categories / Banners) */
    .dds-subnav {
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        gap: 8px;
        background: #ffffff;
        border: 1px solid #e4e8f0;
        border-radius: 14px;
        padding: 8px;
        margin-bottom: 18px;
        box-shadow: 0 4px 14px rgba(20, 28, 48, 0.04);
    }

    .dds-subnav-link {
        display: inline-flex;
        align-items: center;
        gap: 7px;
        padding: 8px 15px;
        border-radius: 10px;
        font-size: 13px;
        font-weight: 700;
        color: #475569;
        text-decoration: none;
        transition: all 0.18s ease;
    }

    .dds-subnav-link:hover {
        background: #f1f5f9;
        color: #0f172a;
    }

    .dds-subnav-link.is-active {
        background: #0f172a;
        color: #ffffff;
        box-shadow: 0 4px 12px rgba(15, 23, 42, 0.18);
    }

    /* Hero Header Banner */
    .dds-hero {
        position: relative;
        overflow: hidden;
        background: linear-gradient(125deg, #078b58 0%, #066d46 52%, #0a4d68 100%);
        border-radius: 16px;
        padding: 22px 24px;
        color: #ffffff;
        margin-bottom: 20px;
        box-shadow: 0 12px 28px rgba(6, 109, 70, 0.22);
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        justify-content: space-between;
        gap: 16px;
    }

    .dds-hero::after {
        content: "";
        position: absolute;
        right: -45px;
        top: -45px;
        width: 190px;
        height: 190px;
        border-radius: 50%;
        background: radial-gradient(circle, rgba(255, 255, 255, 0.14), transparent 70%);
        pointer-events: none;
    }

    .dds-hero-badge {
        display: inline-flex;
        align-items: center;
        gap: 6px;
        padding: 4px 10px;
        border-radius: 999px;
        background: rgba(255, 255, 255, 0.14);
        border: 1px solid rgba(255, 255, 255, 0.22);
        font-size: 10.5px;
        font-weight: 800;
        letter-spacing: 0.7px;
        text-transform: uppercase;
        margin-bottom: 8px;
    }

    .dds-hero-dot {
        width: 7px;
        height: 7px;
        border-radius: 50%;
        background: #34d399;
        box-shadow: 0 0 0 3px rgba(52, 211, 153, 0.25);
    }

    .dds-hero-title {
        margin: 0 0 4px;
        font-size: clamp(19px, 2.2vw, 24px);
        font-weight: 800;
        color: #ffffff;
        line-height: 1.25;
    }

    .dds-hero-desc {
        margin: 0;
        font-size: 13px;
        color: rgba(255, 255, 255, 0.86);
        max-width: 600px;
    }

    .dds-hero-actions {
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        gap: 10px;
        position: relative;
        z-index: 2;
    }

    .dds-btn-reset {
        display: inline-flex;
        align-items: center;
        gap: 7px;
        padding: 9px 15px;
        border-radius: 11px;
        border: 1px solid rgba(255, 255, 255, 0.28);
        background: rgba(255, 255, 255, 0.14);
        color: #ffffff;
        font-size: 13px;
        font-weight: 700;
        backdrop-filter: blur(4px);
        transition: all 0.18s ease;
    }

    .dds-btn-reset:hover {
        background: rgba(255, 255, 255, 0.24);
        transform: translateY(-1px);
    }

    /* Validation Error Box */
    .dds-error-box {
        background: #fff1f2;
        border: 1px solid #fecdd3;
        color: #be123c;
        border-radius: 12px;
        padding: 13px 16px;
        margin-bottom: 18px;
        font-size: 13.5px;
    }

    .dds-error-box ul {
        margin: 0;
        padding-left: 18px;
    }

    /* Two-Column Settings Grid */
    .dds-grid {
        display: grid;
        grid-template-columns: repeat(2, minmax(0, 1fr));
        gap: 20px;
    }

    @media (max-width: 920px) {
        .dds-grid {
            grid-template-columns: 1fr;
        }
    }

    .dds-card {
        background: #ffffff;
        border: 1px solid #e4e8f0;
        border-radius: 16px;
        box-shadow: 0 10px 28px rgba(20, 28, 48, 0.05);
        overflow: hidden;
        display: flex;
        flex-direction: column;
    }

    .dds-card-head {
        padding: 16px 20px;
        border-bottom: 1px solid #edf1f7;
        background: linear-gradient(180deg, #fafbfe 0%, #ffffff 100%);
        display: flex;
        align-items: center;
        gap: 12px;
    }

    .dds-card-icon {
        width: 38px;
        height: 38px;
        border-radius: 11px;
        display: inline-grid;
        place-items: center;
        flex-shrink: 0;
    }

    .dds-card-icon.is-green {
        background: #e8f8f0;
        color: #078b58;
    }

    .dds-card-icon.is-blue {
        background: #eff6ff;
        color: #2563eb;
    }

    .dds-card-title {
        margin: 0;
        font-size: 15.5px;
        font-weight: 800;
        color: #1b2234;
    }

    .dds-card-subtitle {
        margin: 1px 0 0;
        font-size: 12px;
        color: #6e778c;
    }

    .dds-card-body {
        padding: 20px;
        flex: 1 1 auto;
    }

    /* Form Controls */
    .dds-field {
        margin-bottom: 18px;
    }

    .dds-field:last-child {
        margin-bottom: 0;
    }

    .dds-label {
        display: flex;
        align-items: center;
        justify-content: space-between;
        font-size: 13.5px;
        font-weight: 700;
        color: #1e293b;
        margin-bottom: 7px;
    }

    .dds-label-hint {
        font-size: 11.5px;
        font-weight: 500;
        color: #64748b;
    }

    .dds-select,
    .dds-textarea {
        width: 100%;
        border: 1.5px solid #dbe2ec;
        border-radius: 11px;
        background: #f8fafc;
        color: #1e293b;
        padding: 10.5px 13px;
        font-size: 13.5px;
        font-weight: 500;
        outline: none;
        transition: border-color 0.18s ease, box-shadow 0.18s ease, background 0.18s ease;
    }

    .dds-select:focus,
    .dds-textarea:focus {
        background: #ffffff;
        border-color: #078b58;
        box-shadow: 0 0 0 3.5px rgba(7, 139, 88, 0.14);
    }

    .dds-textarea {
        resize: vertical;
        min-height: 92px;
        line-height: 1.55;
    }

    /* Visual Theme Swatches */
    .dds-theme-pills {
        display: grid;
        grid-template-columns: repeat(4, minmax(0, 1fr));
        gap: 8px;
        margin-top: 9px;
    }

    @media (max-width: 480px) {
        .dds-theme-pills {
            grid-template-columns: repeat(2, minmax(0, 1fr));
        }
    }

    .dds-theme-chip {
        display: flex;
        align-items: center;
        gap: 7px;
        padding: 7px 10px;
        border-radius: 10px;
        border: 1.5px solid #e2e8f0;
        background: #ffffff;
        font-size: 12px;
        font-weight: 700;
        color: #334155;
        cursor: pointer;
        transition: all 0.16s ease;
    }

    .dds-theme-chip:hover {
        border-color: #94a3b8;
    }

    .dds-theme-chip.is-selected {
        border-color: #078b58;
        background: #f0fdf7;
        color: #065f46;
        box-shadow: 0 2px 8px rgba(7, 139, 88, 0.12);
    }

    .dds-swatch {
        width: 14px;
        height: 14px;
        border-radius: 50%;
        flex-shrink: 0;
    }

    /* Toggle Rows */
    .dds-toggle-list {
        display: flex;
        flex-direction: column;
        gap: 12px;
    }

    .dds-toggle-item {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 14px;
        padding: 13px 15px;
        border: 1px solid #e8edf5;
        border-radius: 13px;
        background: #fbfcfe;
        transition: border-color 0.18s ease, background 0.18s ease, box-shadow 0.18s ease;
    }

    .dds-toggle-item:hover {
        border-color: #cbd5e1;
        background: #ffffff;
        box-shadow: 0 4px 12px rgba(15, 23, 42, 0.04);
    }

    .dds-toggle-info {
        min-width: 0;
    }

    .dds-toggle-title {
        display: block;
        font-size: 13.8px;
        font-weight: 700;
        color: #1e293b;
        cursor: pointer;
        margin-bottom: 2px;
    }

    .dds-toggle-desc {
        font-size: 12px;
        color: #64748b;
        line-height: 1.45;
    }

    /* Custom Modern Toggle Switch */
    .dds-switch {
        position: relative;
        display: inline-block;
        width: 48px;
        height: 27px;
        flex-shrink: 0;
    }

    .dds-switch input {
        opacity: 0;
        width: 0;
        height: 0;
        position: absolute;
    }

    .dds-slider {
        position: absolute;
        inset: 0;
        cursor: pointer;
        background-color: #cbd5e1;
        border-radius: 999px;
        transition: background-color 0.22s ease;
    }

    .dds-slider::before {
        content: "";
        position: absolute;
        height: 21px;
        width: 21px;
        left: 3px;
        top: 3px;
        background-color: #ffffff;
        border-radius: 50%;
        box-shadow: 0 2px 5px rgba(15, 23, 42, 0.22);
        transition: transform 0.22s cubic-bezier(0.22, 1, 0.36, 1);
    }

    .dds-switch input:checked + .dds-slider {
        background: linear-gradient(135deg, #078b58 0%, #059669 100%);
    }

    .dds-switch input:checked + .dds-slider::before {
        transform: translateX(21px);
    }

    .dds-switch input:focus-visible + .dds-slider {
        box-shadow: 0 0 0 3px rgba(7, 139, 88, 0.25);
    }

    /* Bottom Action Bar */
    .dds-footer-bar {
        margin-top: 22px;
        background: #ffffff;
        border: 1px solid #e4e8f0;
        border-radius: 15px;
        padding: 14px 20px;
        box-shadow: 0 8px 24px rgba(20, 28, 48, 0.05);
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        justify-content: space-between;
        gap: 12px;
    }

    .dds-footer-note {
        display: inline-flex;
        align-items: center;
        gap: 8px;
        font-size: 12.5px;
        color: #64748b;
        font-weight: 500;
    }

    .dds-footer-btns {
        display: flex;
        align-items: center;
        gap: 10px;
        margin-left: auto;
    }

    .dds-btn-secondary {
        display: inline-flex;
        align-items: center;
        gap: 7px;
        padding: 10px 16px;
        border-radius: 11px;
        border: 1px solid #cbd5e1;
        background: #f8fafc;
        color: #334155;
        font-size: 13.5px;
        font-weight: 700;
        text-decoration: none;
        transition: all 0.16s ease;
    }

    .dds-btn-secondary:hover {
        background: #eef2f6;
        color: #0f172a;
    }

    .dds-btn-save {
        display: inline-flex;
        align-items: center;
        gap: 8px;
        padding: 10.5px 22px;
        border: 0;
        border-radius: 11px;
        background: linear-gradient(135deg, #078b58 0%, #056b44 100%);
        color: #ffffff;
        font-size: 13.8px;
        font-weight: 700;
        box-shadow: 0 6px 18px rgba(7, 139, 88, 0.28);
        transition: transform 0.15s ease, box-shadow 0.15s ease, filter 0.15s ease;
    }

    .dds-btn-save:hover {
        filter: brightness(1.04);
        transform: translateY(-1px);
        box-shadow: 0 8px 22px rgba(7, 139, 88, 0.34);
    }

    .dds-btn-save:active {
        transform: translateY(0);
    }
</style>
@endpush

@section('content')
@php
    $currentTheme      = old('settings.dashboard.theme', $settings['dashboard.theme'] ?? 'blue');
    $showBalance       = old('settings.dashboard.show_balance', $settings['dashboard.show_balance'] ?? '1');
    $showNotifications = old('settings.dashboard.show_notifications', $settings['dashboard.show_notifications'] ?? '1');
    $showBanners       = old('settings.dashboard.show_banners', $settings['dashboard.show_banners'] ?? '1');
    $mobileBottomNav   = old('settings.dashboard.mobile_bottom_nav', $settings['dashboard.mobile_bottom_nav'] ?? '1');
    $announcementText  = old('settings.dashboard.announcement_text', $settings['dashboard.announcement_text'] ?? '');
    $gridColumns       = old('settings.dashboard.grid_columns', $settings['dashboard.grid_columns'] ?? '3');

    $themes = [
        'blue'    => ['label' => 'Blue', 'color' => '#2563eb'],
        'emerald' => ['label' => 'Emerald', 'color' => '#078b58'],
        'indigo'  => ['label' => 'Indigo', 'color' => '#4f46e5'],
        'slate'   => ['label' => 'Slate', 'color' => '#334155'],
    ];

    $toggles = [
        [
            'key'     => 'dashboard.show_balance',
            'id'      => 'show_balance',
            'title'   => 'Show Wallet / Balance Card',
            'desc'    => 'ইউজার ড্যাশবোর্ডে ওয়ালেট ব্যালেন্স ও কুইক সামারি কার্ড প্রদর্শন করুন।',
            'enabled' => (string) $showBalance === '1',
        ],
        [
            'key'     => 'dashboard.show_notifications',
            'id'      => 'show_notifications',
            'title'   => 'Show Notifications Bell / Bar',
            'desc'    => 'ড্যাশবোর্ডে সিস্টেম অ্যালার্ট ও নোটিফিকেশন বার চালু রাখুন।',
            'enabled' => (string) $showNotifications === '1',
        ],
        [
            'key'     => 'dashboard.show_banners',
            'id'      => 'show_banners',
            'title'   => 'Show Promotional Banners',
            'desc'    => 'সার্ভিস আইকনের উপরে বা নিচে অ্যাক্টিভ প্রোমোশনাল স্লাইডার ব্যানার দেখান।',
            'enabled' => (string) $showBanners === '1',
        ],
        [
            'key'     => 'dashboard.mobile_bottom_nav',
            'id'      => 'mobile_bottom_nav',
            'title'   => 'Enable Mobile Bottom Navigation',
            'desc'    => 'মোবাইল স্ক্রিনে নিচে ফিক্সড নেভিগেশন বার চালু রাখুন।',
            'enabled' => (string) $mobileBottomNav === '1',
        ],
    ];
@endphp

<div class="dds-wrap">
    {{-- Top Navigation Tabs --}}
    <nav class="dds-subnav" aria-label="Dashboard management navigation">
        <a href="{{ route('admin.dashboard-icons.index') }}" class="dds-subnav-link">
            Dashboard Icons
        </a>
        @if (\Illuminate\Support\Facades\Route::has('admin.dashboard-icons.categories'))
            <a href="{{ route('admin.dashboard-icons.categories') }}" class="dds-subnav-link">
                Categories
            </a>
        @elseif (\Illuminate\Support\Facades\Route::has('admin.dashboard-icon-categories.index'))
            <a href="{{ route('admin.dashboard-icon-categories.index') }}" class="dds-subnav-link">
                Categories
            </a>
        @endif
        <a href="{{ route('admin.dashboard-icons.banners') }}" class="dds-subnav-link">
            Banners &amp; Sliders
        </a>
        <a href="{{ route('admin.dashboard-icons.settings') }}" class="dds-subnav-link is-active">
            Display Settings
        </a>
    </nav>

    {{-- Hero Banner --}}
    <div class="dds-hero">
        <div>
            <div class="dds-hero-badge">
                <span class="dds-hero-dot"></span>
                <span>USER DASHBOARD APPEARANCE &amp; CONTROLS</span>
            </div>
            <h1 class="dds-hero-title">Dashboard Display Settings</h1>
            <p class="dds-hero-desc">
                ইউজার ড্যাশবোর্ডের কালার থিম, আইকন গ্রিড কলাম, নোটিশ বার এবং বিভিন্ন সেকশনের দৃশ্যমানতা এখান থেকে নিয়ন্ত্রণ করুন।
            </p>
        </div>

        <div class="dds-hero-actions">
            @if (\Illuminate\Support\Facades\Route::has('admin.dashboard-icons.settings.reset'))
                <form action="{{ route('admin.dashboard-icons.settings.reset') }}" method="POST" onsubmit="return confirm('আপনি কি নিশ্চিতভাবে সব ডিসপ্লে সেটিংস ডিফল্ট অবস্থায় ফিরিয়ে নিতে চান?');">
                    @csrf
                    <button type="submit" class="dds-btn-reset">
                        <svg viewBox="0 0 24 24" width="16" height="16" fill="none" aria-hidden="true">
                            <path d="M4 12a8 8 0 0 1 13.66-5.66L20 8.5M20 4v4.5h-4.5M20 12a8 8 0 0 1-13.66 5.66L4 15.5M4 20v-4.5h4.5" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"/>
                        </svg>
                        <span>Reset Defaults</span>
                    </button>
                </form>
            @endif
        </div>
    </div>

    @if ($errors->any())
        <div class="dds-error-box" role="alert">
            <ul>
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <form action="{{ route('admin.dashboard-icons.settings.update') }}" method="POST">
        @csrf

        <div class="dds-grid">
            {{-- Left Card: Appearance & Layout --}}
            <section class="dds-card">
                <div class="dds-card-head">
                    <div class="dds-card-icon is-green" aria-hidden="true">
                        <svg viewBox="0 0 24 24" width="20" height="20" fill="none">
                            <path d="M12 3a9 9 0 1 0 0 18c.9 0 1.6-.7 1.6-1.6 0-.4-.15-.8-.4-1.1-.25-.3-.4-.7-.4-1.1 0-.9.7-1.6 1.6-1.6h1.9A4.7 4.7 0 0 0 21 10.9C21 6.5 16.9 3 12 3Z" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round"/>
                            <circle cx="7.5" cy="10.5" r="1.1" fill="currentColor"/>
                            <circle cx="10.5" cy="7.5" r="1.1" fill="currentColor"/>
                            <circle cx="14.5" cy="7.5" r="1.1" fill="currentColor"/>
                            <circle cx="16.8" cy="10.8" r="1.1" fill="currentColor"/>
                        </svg>
                    </div>
                    <div>
                        <h2 class="dds-card-title">Appearance &amp; Layout</h2>
                        <p class="dds-card-subtitle">থিম কালার, গ্রিড লেআউট এবং টপ অ্যানাউন্সমেন্ট সেট করুন</p>
                    </div>
                </div>

                <div class="dds-card-body">
                    <div class="dds-field">
                        <label for="dashboard_theme" class="dds-label">
                            <span>Dashboard Color Theme</span>
                            <span class="dds-label-hint">Primary accent</span>
                        </label>
                        <select name="settings[dashboard.theme]" id="dashboard_theme" class="dds-select">
                            <option value="blue" {{ $currentTheme === 'blue' ? 'selected' : '' }}>Blue (Default)</option>
                            <option value="emerald" {{ $currentTheme === 'emerald' ? 'selected' : '' }}>Emerald Green</option>
                            <option value="indigo" {{ $currentTheme === 'indigo' ? 'selected' : '' }}>Indigo</option>
                            <option value="slate" {{ $currentTheme === 'slate' ? 'selected' : '' }}>Slate Dark Accent</option>
                        </select>

                        <div class="dds-theme-pills" id="ddsThemeChips">
                            @foreach ($themes as $key => $meta)
                                <button
                                    type="button"
                                    class="dds-theme-chip {{ $currentTheme === $key ? 'is-selected' : '' }}"
                                    data-theme-value="{{ $key }}"
                                >
                                    <span class="dds-swatch" style="background: {{ $meta['color'] }};"></span>
                                    <span>{{ $meta['label'] }}</span>
                                </button>
                            @endforeach
                        </div>
                    </div>

                    <div class="dds-field">
                        <label for="grid_columns" class="dds-label">
                            <span>Icon Grid Columns</span>
                            <span class="dds-label-hint">Per row on mobile/app</span>
                        </label>
                        <select name="settings[dashboard.grid_columns]" id="grid_columns" class="dds-select">
                            <option value="2" {{ (string) $gridColumns === '2' ? 'selected' : '' }}>2 Columns (Large Cards)</option>
                            <option value="3" {{ (string) $gridColumns === '3' ? 'selected' : '' }}>3 Columns (Balanced Standard)</option>
                            <option value="4" {{ (string) $gridColumns === '4' ? 'selected' : '' }}>4 Columns (Compact Grid)</option>
                        </select>
                    </div>

                    <div class="dds-field">
                        <label for="announcement_text" class="dds-label">
                            <span>Top Notice / Announcement</span>
                            <span class="dds-label-hint">Optional</span>
                        </label>
                        <textarea
                            name="settings[dashboard.announcement_text]"
                            id="announcement_text"
                            rows="3"
                            class="dds-textarea"
                            placeholder="ইউজার ড্যাশবোর্ডের উপরে দেখানোর জন্য সংক্ষিপ্ত নোটিশ লিখুন (ফাঁকা রাখলে হাইড থাকবে)..."
                        >{{ $announcementText }}</textarea>
                    </div>
                </div>
            </section>

            {{-- Right Card: Section Visibility Controls --}}
            <section class="dds-card">
                <div class="dds-card-head">
                    <div class="dds-card-icon is-blue" aria-hidden="true">
                        <svg viewBox="0 0 24 24" width="20" height="20" fill="none">
                            <path d="M4 7h9M17 7h3M4 17h3M11 17h9" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"/>
                            <circle cx="15" cy="7" r="2.2" stroke="currentColor" stroke-width="1.8"/>
                            <circle cx="9" cy="17" r="2.2" stroke="currentColor" stroke-width="1.8"/>
                        </svg>
                    </div>
                    <div>
                        <h2 class="dds-card-title">Section Visibility Controls</h2>
                        <p class="dds-card-subtitle">ড্যাশবোর্ডের কোন কোন অংশ ইউজার দেখতে পাবে তা চালু বা বন্ধ করুন</p>
                    </div>
                </div>

                <div class="dds-card-body">
                    <div class="dds-toggle-list">
                        @foreach ($toggles as $toggle)
                            <div class="dds-toggle-item">
                                <div class="dds-toggle-info">
                                    <label for="{{ $toggle['id'] }}" class="dds-toggle-title">{{ $toggle['title'] }}</label>
                                    <div class="dds-toggle-desc">{{ $toggle['desc'] }}</div>
                                </div>
                                <label class="dds-switch" aria-label="{{ $toggle['title'] }}">
                                    <input type="hidden" name="settings[{{ $toggle['key'] }}]" value="0">
                                    <input
                                        type="checkbox"
                                        id="{{ $toggle['id'] }}"
                                        name="settings[{{ $toggle['key'] }}]"
                                        value="1"
                                        {{ $toggle['enabled'] ? 'checked' : '' }}
                                    >
                                    <span class="dds-slider"></span>
                                </label>
                            </div>
                        @endforeach
                    </div>
                </div>
            </section>
        </div>

        {{-- Sticky/Clean Save Action Bar --}}
        <div class="dds-footer-bar">
            <div class="dds-footer-note">
                <svg viewBox="0 0 24 24" width="16" height="16" fill="none" aria-hidden="true">
                    <circle cx="12" cy="12" r="9" stroke="#078b58" stroke-width="1.8"/>
                    <path d="M12 8v4.2l2.6 1.5" stroke="#078b58" stroke-width="1.8" stroke-linecap="round"/>
                </svg>
                <span>পরিবর্তনগুলো সংরক্ষণ করলে সাথে সাথে ইউজার ড্যাশবোর্ডে কার্যকর হবে।</span>
            </div>

            <div class="dds-footer-btns">
                <a href="{{ route('admin.dashboard-icons.index') }}" class="dds-btn-secondary">
                    Back to Icons
                </a>
                <button type="submit" class="dds-btn-save">
                    <svg viewBox="0 0 24 24" width="17" height="17" fill="none" aria-hidden="true">
                        <path d="M5 12.5 9.5 17 19 7.5" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"/>
                    </svg>
                    <span>Save Display Settings</span>
                </button>
            </div>
        </div>
    </form>
</div>
@endsection

@push('scripts')
<script>
    document.addEventListener('DOMContentLoaded', function () {
        const themeSelect = document.getElementById('dashboard_theme');
        const chips = document.querySelectorAll('#ddsThemeChips .dds-theme-chip');

        if (!themeSelect || !chips.length) return;

        function syncThemeChips(val) {
            chips.forEach(function (chip) {
                chip.classList.toggle('is-selected', chip.getAttribute('data-theme-value') === val);
            });
        }

        chips.forEach(function (chip) {
            chip.addEventListener('click', function () {
                const val = chip.getAttribute('data-theme-value');
                themeSelect.value = val;
                syncThemeChips(val);
            });
        });

        themeSelect.addEventListener('change', function () {
            syncThemeChips(themeSelect.value);
        });
    });
</script>
@endpush
