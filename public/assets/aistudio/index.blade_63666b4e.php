@extends('admin.layouts.admin')

@section('title', 'Dashboard Banners')

@section('content')
@php
    $bannersCollection = $banners instanceof \Illuminate\Pagination\AbstractPaginator
        ? $banners->getCollection()
        : collect($banners ?? []);

    $createUrl = \Illuminate\Support\Facades\Route::has('admin.dashboard-icons.banners.create')
        ? route('admin.dashboard-icons.banners.create')
        : (\Illuminate\Support\Facades\Route::has('admin.dashboard-banners.create')
            ? route('admin.dashboard-banners.create')
            : url('/admin/dashboard-icons/banners/create'));

    $iconsListUrl = \Illuminate\Support\Facades\Route::has('admin.dashboard-icons.index')
        ? route('admin.dashboard-icons.index')
        : url('/admin/dashboard-icons');

    $categoriesUrl = \Illuminate\Support\Facades\Route::has('admin.dashboard-icons.categories')
        ? route('admin.dashboard-icons.categories')
        : url('/admin/dashboard-icons/categories');

    $settingsUrl = \Illuminate\Support\Facades\Route::has('admin.dashboard-icons.settings')
        ? route('admin.dashboard-icons.settings')
        : url('/admin/dashboard-icons/settings');

    $resolveBannerImage = static function ($banner): ?string {
        if (!empty($banner->resolved_image_url)) {
            return $banner->resolved_image_url;
        }

        $raw = trim((string) ($banner->image_path ?? ''));
        if ($raw === '') {
            return null;
        }

        if (\Illuminate\Support\Str::startsWith($raw, ['http://', 'https://', 'data:image/'])) {
            return $raw;
        }

        $clean = ltrim(preg_replace('#^(public/|storage/)#', '', ltrim($raw, '/')), '/');
        if ($clean === '') {
            return null;
        }

        foreach (array_unique([$clean, 'storage/' . $clean]) as $cand) {
            if (is_file(base_path($cand))) {
                $ver = (string) (@filemtime(base_path($cand)) ?: '');
                return url($cand) . ($ver !== '' ? '?v=' . $ver : '');
            }
            if (is_file(public_path($cand))) {
                $ver = (string) (@filemtime(public_path($cand)) ?: '');
                return url($cand) . ($ver !== '' ? '?v=' . $ver : '');
            }
        }

        return asset('storage/' . $clean);
    };

    $now = now();
    $totalCount = $banners instanceof \Illuminate\Pagination\AbstractPaginator
        ? $banners->total()
        : $bannersCollection->count();

    $activeCount = $bannersCollection->where('is_active', true)->count();
    $inactiveCount = $bannersCollection->where('is_active', false)->count();
    $liveNowCount = $bannersCollection->filter(function ($b) use ($now) {
        if (!$b->is_active) {
            return false;
        }
        if ($b->starts_at && $b->starts_at->gt($now)) {
            return false;
        }
        if ($b->ends_at && $b->ends_at->lt($now)) {
            return false;
        }
        return true;
    })->count();
    $scheduledCount = $bannersCollection->filter(fn ($b) => !empty($b->starts_at) || !empty($b->ends_at))->count();
@endphp

<div class="dbp-shell">
    {{-- Top Navigation Tabs --}}
    <div class="dbp-subnav">
        <a href="{{ $iconsListUrl }}" class="dbp-tab">
            <i class="fa-solid fa-grid-2"></i>
            <span>Dashboard Icons</span>
        </a>
        <a href="{{ $categoriesUrl }}" class="dbp-tab">
            <i class="fa-solid fa-folder-tree"></i>
            <span>Categories</span>
        </a>
        <a href="{{ url()->current() }}" class="dbp-tab is-active">
            <i class="fa-solid fa-panorama"></i>
            <span>Banners &amp; Sliders</span>
        </a>
        <a href="{{ $settingsUrl }}" class="dbp-tab">
            <i class="fa-solid fa-sliders"></i>
            <span>Display Settings</span>
        </a>
    </div>

    {{-- Executive Hero Header --}}
    <div class="dbp-hero">
        <div class="dbp-hero-left">
            <div class="dbp-hero-badge">
                <span class="pulse-dot"></span>
                <span>USER DASHBOARD PROMO &amp; SLIDER ENGINE</span>
            </div>
            <h1>Dashboard Banners</h1>
            <p>ইউজার ড্যাশবোর্ডের প্রমোশনাল স্লাইডার, অফার ব্যানার, রিডাইরেক্ট লিংক এবং অটো-শিডিউল রিয়েল-টাইমে নিয়ন্ত্রণ করুন</p>
        </div>

        <div class="dbp-hero-actions">
            <a href="{{ $createUrl }}" class="dbp-btn-primary">
                <i class="fa-solid fa-plus"></i>
                <span>Add New Banner</span>
            </a>
        </div>
    </div>

    {{-- Flash Notifications --}}
    @if(session('success'))
        <div class="dbp-toast is-success" role="status">
            <div class="dbp-toast-ico"><i class="fa-solid fa-circle-check"></i></div>
            <div class="dbp-toast-body">
                <strong>Success</strong>
                <span>{{ session('success') }}</span>
            </div>
        </div>
    @endif

    @if(session('error') || $errors->any())
        <div class="dbp-toast is-error" role="alert">
            <div class="dbp-toast-ico"><i class="fa-solid fa-triangle-exclamation"></i></div>
            <div class="dbp-toast-body">
                <strong>Action Notice</strong>
                <span>{{ session('error') ?: $errors->first() }}</span>
            </div>
        </div>
    @endif

    {{-- KPI Summary Strip --}}
    <div class="dbp-kpi-grid">
        <div class="dbp-kpi-card">
            <div class="dbp-kpi-ico blue"><i class="fa-regular fa-images"></i></div>
            <div>
                <span class="dbp-kpi-label">Total Banners</span>
                <strong class="dbp-kpi-val">{{ $totalCount }}</strong>
            </div>
        </div>

        <div class="dbp-kpi-card">
            <div class="dbp-kpi-ico green"><i class="fa-solid fa-tower-broadcast"></i></div>
            <div>
                <span class="dbp-kpi-label">Live on Dashboard</span>
                <strong class="dbp-kpi-val">{{ $liveNowCount }}</strong>
            </div>
        </div>

        <div class="dbp-kpi-card">
            <div class="dbp-kpi-ico amber"><i class="fa-regular fa-calendar-check"></i></div>
            <div>
                <span class="dbp-kpi-label">Scheduled</span>
                <strong class="dbp-kpi-val">{{ $scheduledCount }}</strong>
            </div>
        </div>

        <div class="dbp-kpi-card">
            <div class="dbp-kpi-ico slate"><i class="fa-solid fa-eye-slash"></i></div>
            <div>
                <span class="dbp-kpi-label">Inactive / Hidden</span>
                <strong class="dbp-kpi-val">{{ $inactiveCount }}</strong>
            </div>
        </div>
    </div>

    {{-- Filter & Search Control Bar --}}
    <div class="dbp-controls">
        <div class="dbp-filter-pills" id="bannerFilterPills">
            <button type="button" class="dbp-pill is-active" data-filter="all">All ({{ $bannersCollection->count() }})</button>
            <button type="button" class="dbp-pill" data-filter="live">Live Now ({{ $liveNowCount }})</button>
            <button type="button" class="dbp-pill" data-filter="active">Active ({{ $activeCount }})</button>
            <button type="button" class="dbp-pill" data-filter="inactive">Inactive ({{ $inactiveCount }})</button>
            <button type="button" class="dbp-pill" data-filter="scheduled">Scheduled ({{ $scheduledCount }})</button>
        </div>

        <div class="dbp-search">
            <i class="fa-solid fa-magnifying-glass"></i>
            <input type="text" id="bannerSearchInput" placeholder="Search title, subtitle, ID or URL...">
            <button type="button" id="bannerSearchClear" title="Clear search" style="display:none;">&times;</button>
        </div>
    </div>

    {{-- Main Data Card --}}
    <div class="dbp-surface">
        @if($bannersCollection->isEmpty())
            <div class="dbp-empty">
                <div class="dbp-empty-art">
                    <i class="fa-regular fa-images"></i>
                </div>
                <h3>No Dashboard Banners Configured</h3>
                <p>ইউজার ড্যাশবোর্ডে আকর্ষণীয় প্রমোশনাল ব্যানার ও অফার লিংক প্রদর্শন করতে আপনার প্রথম ব্যানারটি তৈরি করুন।</p>
                <a href="{{ $createUrl }}" class="dbp-btn-primary">
                    <i class="fa-solid fa-plus"></i>
                    <span>Create First Banner</span>
                </a>
            </div>
        @else
            {{-- Desktop Table View --}}
            <div class="dbp-table-wrap">
                <table class="dbp-table" id="bannersTable">
                    <thead>
                        <tr>
                            <th style="width: 78px;">Order</th>
                            <th style="width: 215px;">Banner Artwork</th>
                            <th>Title, Subtitle &amp; Destination</th>
                            <th style="width: 215px;">Visibility Schedule</th>
                            <th style="width: 145px;">State</th>
                            <th style="width: 175px; text-align: right;">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($bannersCollection as $banner)
                            @php
                                $imgUrl = $resolveBannerImage($banner);

                                $editUrl = \Illuminate\Support\Facades\Route::has('admin.dashboard-icons.banners.edit')
                                    ? route('admin.dashboard-icons.banners.edit', $banner->id)
                                    : (\Illuminate\Support\Facades\Route::has('admin.dashboard-banners.edit')
                                        ? route('admin.dashboard-banners.edit', $banner->id)
                                        : url('/admin/dashboard-icons/banners/' . $banner->id . '/edit'));

                                $toggleUrl = \Illuminate\Support\Facades\Route::has('admin.dashboard-icons.banners.toggle-status')
                                    ? route('admin.dashboard-icons.banners.toggle-status', $banner->id)
                                    : (\Illuminate\Support\Facades\Route::has('admin.dashboard-banners.toggle-status')
                                        ? route('admin.dashboard-banners.toggle-status', $banner->id)
                                        : url('/admin/dashboard-icons/banners/' . $banner->id . '/toggle'));

                                $destroyUrl = \Illuminate\Support\Facades\Route::has('admin.dashboard-icons.banners.destroy')
                                    ? route('admin.dashboard-icons.banners.destroy', $banner->id)
                                    : (\Illuminate\Support\Facades\Route::has('admin.dashboard-banners.destroy')
                                        ? route('admin.dashboard-banners.destroy', $banner->id)
                                        : url('/admin/dashboard-icons/banners/' . $banner->id));

                                $isExpired = $banner->ends_at && $banner->ends_at->lt($now);
                                $isUpcoming = $banner->starts_at && $banner->starts_at->gt($now);
                                $isLiveNow = $banner->is_active && !$isExpired && !$isUpcoming;
                                $hasSchedule = !empty($banner->starts_at) || !empty($banner->ends_at);
                                $searchHay = strtolower(($banner->id ?? '') . ' ' . ($banner->title ?? '') . ' ' . ($banner->subtitle ?? '') . ' ' . ($banner->target_url ?? ''));
                            @endphp
                            <tr class="dbp-item"
                                data-search="{{ $searchHay }}"
                                data-active="{{ $banner->is_active ? '1' : '0' }}"
                                data-live="{{ $isLiveNow ? '1' : '0' }}"
                                data-scheduled="{{ $hasSchedule ? '1' : '0' }}">
                                <td>
                                    <div class="dbp-order-chip">
                                        <span>#{{ $banner->sort_order ?? 0 }}</span>
                                        <small>ID {{ $banner->id }}</small>
                                    </div>
                                </td>

                                <td>
                                    <div class="dbp-artwork" @if($imgUrl) onclick="openBannerLightbox('{{ e($imgUrl) }}', '{{ e($banner->title ?? 'Banner #' . $banner->id) }}', '{{ e($banner->target_url ?? '') }}')" title="Click for full HD preview" @endif>
                                        @if($imgUrl)
                                            <img src="{{ $imgUrl }}"
                                                 alt="{{ $banner->title ?? 'Banner' }}"
                                                 loading="lazy"
                                                 onerror="this.style.display='none';this.nextElementSibling.style.display='flex';">
                                            <div class="dbp-artwork-empty" style="display:none;">
                                                <i class="fa-regular fa-image"></i>
                                                <span>Image Missing</span>
                                            </div>
                                            <span class="dbp-zoom-tag"><i class="fa-solid fa-expand"></i></span>
                                        @else
                                            <div class="dbp-artwork-empty">
                                                <i class="fa-regular fa-image"></i>
                                                <span>No Artwork</span>
                                            </div>
                                        @endif
                                    </div>
                                </td>

                                <td>
                                    <div class="dbp-title-row">
                                        <span class="dbp-title">{{ $banner->title ?: 'Untitled Banner #' . $banner->id }}</span>
                                        @if($isLiveNow)
                                            <span class="dbp-live-pill">LIVE</span>
                                        @endif
                                    </div>

                                    @if(!empty($banner->subtitle))
                                        <p class="dbp-sub">{{ \Illuminate\Support\Str::limit($banner->subtitle, 95) }}</p>
                                    @endif

                                    @if(!empty($banner->target_url))
                                        <div class="dbp-link-row">
                                            <a href="{{ $banner->resolved_target_url ?? $banner->target_url }}"
                                               target="_blank"
                                               rel="noopener"
                                               class="dbp-url-badge">
                                                <i class="fa-solid fa-link"></i>
                                                <span>{{ \Illuminate\Support\Str::limit($banner->target_url, 48) }}</span>
                                                <i class="fa-solid fa-arrow-up-right-from-square"></i>
                                            </a>
                                            <button type="button"
                                                    class="dbp-copy-btn"
                                                    onclick="copyBannerUrl('{{ e($banner->target_url) }}', this)"
                                                    title="Copy URL">
                                                <i class="fa-regular fa-copy"></i>
                                            </button>
                                        </div>
                                    @else
                                        <span class="dbp-no-link"><i class="fa-solid fa-ban"></i> Display only (No link)</span>
                                    @endif
                                </td>

                                <td>
                                    @if(!$hasSchedule)
                                        <span class="dbp-sch-pill always">
                                            <i class="fa-solid fa-infinity"></i>
                                            <span>Always Visible</span>
                                        </span>
                                    @else
                                        <div class="dbp-sch-box">
                                            @if($banner->starts_at)
                                                <div class="dbp-sch-line">
                                                    <span class="lbl">Start:</span>
                                                    <span>{{ $banner->starts_at->format('d M Y, h:i A') }}</span>
                                                </div>
                                            @endif
                                            @if($banner->ends_at)
                                                <div class="dbp-sch-line">
                                                    <span class="lbl">End:</span>
                                                    <span>{{ $banner->ends_at->format('d M Y, h:i A') }}</span>
                                                </div>
                                            @endif

                                            @if($isExpired)
                                                <span class="dbp-sch-state expired">Expired</span>
                                            @elseif($isUpcoming)
                                                <span class="dbp-sch-state upcoming">Scheduled</span>
                                            @else
                                                <span class="dbp-sch-state running">Running Window</span>
                                            @endif
                                        </div>
                                    @endif
                                </td>

                                <td>
                                    <form method="POST" action="{{ $toggleUrl }}">
                                        @csrf
                                        @method('PATCH')
                                        <button type="submit"
                                                class="dbp-toggle-btn {{ $banner->is_active ? 'is-on' : 'is-off' }}"
                                                title="Click to switch status">
                                            <span class="dot"></span>
                                            <span>{{ $banner->is_active ? 'Active' : 'Inactive' }}</span>
                                        </button>
                                    </form>
                                </td>

                                <td>
                                    <div class="dbp-actions">
                                        <a href="{{ $editUrl }}" class="dbp-act-btn edit" title="Edit Banner">
                                            <i class="fa-solid fa-pen-to-square"></i>
                                            <span>Edit</span>
                                        </a>

                                        <form method="POST"
                                              action="{{ $destroyUrl }}"
                                              onsubmit="return confirm('আপনি কি নিশ্চিতভাবে এই ব্যানারটি স্থায়ীভাবে ডিলিট করতে চান?');">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="dbp-act-btn del" title="Delete Banner">
                                                <i class="fa-solid fa-trash-can"></i>
                                            </button>
                                        </form>
                                    </div>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            {{-- Mobile Responsive Card List --}}
            <div class="dbp-mobile-list" id="bannersMobileList">
                @foreach($bannersCollection as $banner)
                    @php
                        $imgUrl = $resolveBannerImage($banner);
                        $editUrl = \Illuminate\Support\Facades\Route::has('admin.dashboard-icons.banners.edit')
                            ? route('admin.dashboard-icons.banners.edit', $banner->id)
                            : url('/admin/dashboard-icons/banners/' . $banner->id . '/edit');
                        $toggleUrl = \Illuminate\Support\Facades\Route::has('admin.dashboard-icons.banners.toggle-status')
                            ? route('admin.dashboard-icons.banners.toggle-status', $banner->id)
                            : url('/admin/dashboard-icons/banners/' . $banner->id . '/toggle');
                        $destroyUrl = \Illuminate\Support\Facades\Route::has('admin.dashboard-icons.banners.destroy')
                            ? route('admin.dashboard-icons.banners.destroy', $banner->id)
                            : url('/admin/dashboard-icons/banners/' . $banner->id);

                        $isExpired = $banner->ends_at && $banner->ends_at->lt($now);
                        $isUpcoming = $banner->starts_at && $banner->starts_at->gt($now);
                        $isLiveNow = $banner->is_active && !$isExpired && !$isUpcoming;
                        $hasSchedule = !empty($banner->starts_at) || !empty($banner->ends_at);
                        $searchHay = strtolower(($banner->id ?? '') . ' ' . ($banner->title ?? '') . ' ' . ($banner->subtitle ?? '') . ' ' . ($banner->target_url ?? ''));
                    @endphp
                    <div class="dbp-m-card dbp-item"
                         data-search="{{ $searchHay }}"
                         data-active="{{ $banner->is_active ? '1' : '0' }}"
                         data-live="{{ $isLiveNow ? '1' : '0' }}"
                         data-scheduled="{{ $hasSchedule ? '1' : '0' }}">
                        <div class="dbp-m-cover" @if($imgUrl) onclick="openBannerLightbox('{{ e($imgUrl) }}', '{{ e($banner->title ?? 'Banner #' . $banner->id) }}', '{{ e($banner->target_url ?? '') }}')" @endif>
                            @if($imgUrl)
                                <img src="{{ $imgUrl }}" alt="{{ $banner->title ?? 'Banner' }}">
                            @else
                                <div class="dbp-artwork-empty"><i class="fa-regular fa-image"></i><span>No Image</span></div>
                            @endif
                            <span class="dbp-m-order">Order #{{ $banner->sort_order ?? 0 }}</span>
                            @if($isLiveNow)
                                <span class="dbp-m-live">LIVE</span>
                            @endif
                        </div>

                        <div class="dbp-m-body">
                            <h4>{{ $banner->title ?: 'Untitled Banner #' . $banner->id }}</h4>
                            @if(!empty($banner->subtitle))
                                <p>{{ \Illuminate\Support\Str::limit($banner->subtitle, 90) }}</p>
                            @endif

                            @if(!empty($banner->target_url))
                                <div class="dbp-m-url">{{ \Illuminate\Support\Str::limit($banner->target_url, 42) }}</div>
                            @endif

                            <div class="dbp-m-foot">
                                <form method="POST" action="{{ $toggleUrl }}">
                                    @csrf
                                    @method('PATCH')
                                    <button type="submit" class="dbp-toggle-btn {{ $banner->is_active ? 'is-on' : 'is-off' }}">
                                        <span class="dot"></span>
                                        <span>{{ $banner->is_active ? 'Active' : 'Inactive' }}</span>
                                    </button>
                                </form>

                                <div class="dbp-actions">
                                    <a href="{{ $editUrl }}" class="dbp-act-btn edit">
                                        <i class="fa-solid fa-pen-to-square"></i>
                                        <span>Edit</span>
                                    </a>
                                    <form method="POST" action="{{ $destroyUrl }}" onsubmit="return confirm('আপনি কি নিশ্চিতভাবে এই ব্যানারটি ডিলিট করতে চান?');">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="dbp-act-btn del">
                                            <i class="fa-solid fa-trash-can"></i>
                                        </button>
                                    </form>
                                </div>
                            </div>
                        </div>
                    </div>
                @endforeach
            </div>

            {{-- Empty Search Result Notice --}}
            <div class="dbp-no-match" id="bannerNoMatch" style="display:none;">
                <i class="fa-solid fa-filter-circle-xmark"></i>
                <p>আপনার সার্চ বা ফিল্টারের সাথে কোনো ব্যানার মিলেনি।</p>
            </div>

            @if($banners instanceof \Illuminate\Pagination\AbstractPaginator && $banners->hasPages())
                <div class="dbp-pagination">
                    {{ $banners->links() }}
                </div>
            @endif
        @endif
    </div>
</div>

{{-- HD Lightbox Modal --}}
<div class="dbp-modal" id="bannerLightbox" onclick="closeBannerLightbox(event)">
    <div class="dbp-modal-dialog">
        <div class="dbp-modal-head">
            <div>
                <strong id="lightboxTitle">Banner Preview</strong>
                <small id="lightboxUrl"></small>
            </div>
            <button type="button" onclick="closeBannerLightbox()" aria-label="Close">&times;</button>
        </div>
        <div class="dbp-modal-stage">
            <img id="lightboxImg" src="" alt="Banner Preview">
        </div>
    </div>
</div>

<style>
.dbp-shell { max-width: 1220px; margin: 0 auto; padding: 16px 14px 48px; color: #0f172a; }

.dbp-subnav {
    display: flex; flex-wrap: wrap; gap: 8px; margin-bottom: 14px;
    background: #ffffff; border: 1px solid #e2e8f0; border-radius: 14px; padding: 7px;
}
.dbp-tab {
    display: inline-flex; align-items: center; gap: 7px; padding: 8px 14px;
    border-radius: 10px; font-size: 12.5px; font-weight: 750; color: #475569;
    text-decoration: none; transition: all .15s ease;
}
.dbp-tab:hover { background: #f1f5f9; color: #0f172a; }
.dbp-tab.is-active { background: #0f172a; color: #ffffff; box-shadow: 0 4px 12px rgba(15, 23, 42, 0.18); }

.dbp-hero {
    display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 16px;
    background: linear-gradient(135deg, #0f172a 0%, #1e3a8a 55%, #1d4ed8 100%);
    color: #ffffff; border-radius: 20px; padding: 22px 24px; margin-bottom: 16px;
    box-shadow: 0 14px 32px rgba(15, 23, 42, 0.18);
}
.dbp-hero-badge {
    display: inline-flex; align-items: center; gap: 7px;
    background: rgba(255, 255, 255, 0.12); border: 1px solid rgba(255, 255, 255, 0.2);
    padding: 4px 10px; border-radius: 999px; font-size: 10.5px; font-weight: 800; letter-spacing: .7px; color: #bfdbfe;
}
.pulse-dot { width: 7px; height: 7px; border-radius: 50%; background: #34d399; box-shadow: 0 0 0 4px rgba(52, 211, 153, 0.25); }
.dbp-hero h1 { margin: 7px 0 4px; font-size: 23px; font-weight: 850; letter-spacing: -0.3px; }
.dbp-hero p { margin: 0; font-size: 13px; color: #dbeafe; max-width: 650px; }

.dbp-btn-primary {
    display: inline-flex; align-items: center; gap: 8px; padding: 11px 18px;
    border-radius: 12px; background: #10b981; color: #ffffff;
    font-size: 13.5px; font-weight: 800; text-decoration: none;
    box-shadow: 0 8px 20px rgba(16, 185, 129, 0.35); transition: transform .15s ease, background .15s ease;
}
.dbp-btn-primary:hover { background: #059669; transform: translateY(-1px); }

.dbp-toast {
    display: flex; align-items: center; gap: 12px; padding: 12px 16px;
    border-radius: 14px; margin-bottom: 16px; border: 1px solid transparent;
}
.dbp-toast.is-success { background: #ecfdf5; border-color: #a7f3d0; color: #065f46; }
.dbp-toast.is-error { background: #fef2f2; border-color: #fecaca; color: #991b1b; }
.dbp-toast-ico { font-size: 18px; }
.dbp-toast-body strong { display: block; font-size: 12.5px; font-weight: 800; }
.dbp-toast-body span { font-size: 13px; }

.dbp-kpi-grid {
    display: grid; grid-template-columns: repeat(2, 1fr); gap: 11px; margin-bottom: 16px;
}
@media (min-width: 768px) { .dbp-kpi-grid { grid-template-columns: repeat(4, 1fr); } }
.dbp-kpi-card {
    display: flex; align-items: center; gap: 12px;
    background: #ffffff; border: 1px solid #e2e8f0; border-radius: 15px; padding: 13px 15px;
    box-shadow: 0 4px 14px rgba(15, 23, 42, 0.03);
}
.dbp-kpi-ico {
    width: 42px; height: 42px; border-radius: 12px; display: flex; align-items: center; justify-content: center; font-size: 17px;
}
.dbp-kpi-ico.blue { background: #eff6ff; color: #2563eb; }
.dbp-kpi-ico.green { background: #ecfdf5; color: #059669; }
.dbp-kpi-ico.amber { background: #fffbeb; color: #d97706; }
.dbp-kpi-ico.slate { background: #f1f5f9; color: #475569; }
.dbp-kpi-label { display: block; font-size: 11.5px; font-weight: 700; color: #64748b; }
.dbp-kpi-val { font-size: 20px; font-weight: 850; color: #0f172a; }

.dbp-controls {
    display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 12px; margin-bottom: 14px;
}
.dbp-filter-pills { display: flex; flex-wrap: wrap; gap: 6px; }
.dbp-pill {
    border: 1px solid #cbd5e1; background: #ffffff; color: #334155;
    padding: 6px 12px; border-radius: 999px; font-size: 12px; font-weight: 750; cursor: pointer;
}
.dbp-pill.is-active { background: #1e3a8a; border-color: #1e3a8a; color: #ffffff; }

.dbp-search { position: relative; min-width: 250px; flex: 0 1 320px; }
.dbp-search i { position: absolute; left: 12px; top: 50%; transform: translateY(-50%); color: #64748b; font-size: 13px; }
.dbp-search input {
    width: 100%; height: 39px; padding: 0 32px 0 35px; border: 1.5px solid #cbd5e1;
    border-radius: 11px; background: #ffffff; font-size: 13px; outline: none;
}
.dbp-search input:focus { border-color: #2563eb; box-shadow: 0 0 0 3px rgba(37, 99, 235, 0.12); }
.dbp-search button {
    position: absolute; right: 9px; top: 50%; transform: translateY(-50%);
    background: none; border: none; font-size: 18px; color: #64748b; cursor: pointer;
}

.dbp-surface {
    background: #ffffff; border: 1px solid #e2e8f0; border-radius: 18px;
    box-shadow: 0 10px 28px rgba(15, 23, 42, 0.05); overflow: hidden;
}
.dbp-table-wrap { display: none; overflow-x: auto; }
.dbp-mobile-list { display: grid; grid-template-columns: 1fr; gap: 12px; padding: 14px; }
@media (min-width: 820px) {
    .dbp-table-wrap { display: block; }
    .dbp-mobile-list { display: none; }
}

.dbp-table { width: 100%; border-collapse: collapse; }
.dbp-table th {
    text-align: left; padding: 13px 15px; font-size: 11px; font-weight: 800;
    text-transform: uppercase; letter-spacing: .6px; color: #475569;
    background: #f8fafc; border-bottom: 1.5px solid #e2e8f0;
}
.dbp-table td { padding: 14px 15px; border-bottom: 1px solid #f1f5f9; vertical-align: middle; }
.dbp-table tbody tr:hover { background: #f8fafc; }

.dbp-order-chip { display: inline-flex; flex-direction: column; align-items: center; }
.dbp-order-chip span {
    background: #eff6ff; color: #1d4ed8; font-weight: 850; font-size: 12.5px;
    padding: 3px 9px; border-radius: 8px;
}
.dbp-order-chip small { font-size: 10.5px; color: #94a3b8; margin-top: 3px; font-weight: 700; }

.dbp-artwork {
    position: relative; width: 192px; height: 82px; border-radius: 12px; overflow: hidden;
    border: 1px solid #cbd5e1; background: #0f172a; cursor: pointer;
    display: flex; align-items: center; justify-content: center;
}
.dbp-artwork img { width: 100%; height: 100%; object-fit: cover; transition: transform .2s ease; }
.dbp-artwork:hover img { transform: scale(1.04); }
.dbp-zoom-tag {
    position: absolute; right: 6px; bottom: 6px; width: 24px; height: 24px; border-radius: 7px;
    background: rgba(15, 23, 42, 0.72); color: #ffffff; font-size: 11px;
    display: flex; align-items: center; justify-content: center;
}
.dbp-artwork-empty { display: flex; flex-direction: column; align-items: center; gap: 3px; color: #94a3b8; font-size: 11px; font-weight: 700; }

.dbp-title-row { display: flex; align-items: center; gap: 7px; flex-wrap: wrap; margin-bottom: 3px; }
.dbp-title { font-size: 14.5px; font-weight: 800; color: #0f172a; }
.dbp-live-pill {
    background: #dcfce7; color: #15803d; font-size: 10px; font-weight: 850;
    padding: 2px 7px; border-radius: 999px; letter-spacing: .4px;
}
.dbp-sub { margin: 0 0 7px; font-size: 12px; color: #64748b; line-height: 1.4; }
.dbp-link-row { display: inline-flex; align-items: center; gap: 5px; }
.dbp-url-badge {
    display: inline-flex; align-items: center; gap: 5px; padding: 3px 9px; border-radius: 999px;
    background: #eff6ff; color: #2563eb; font-size: 11.5px; font-weight: 700; text-decoration: none;
}
.dbp-url-badge:hover { background: #dbeafe; }
.dbp-copy-btn {
    border: 1px solid #cbd5e1; background: #ffffff; color: #475569;
    width: 24px; height: 24px; border-radius: 7px; font-size: 11px; cursor: pointer;
}
.dbp-no-link { font-size: 11.5px; color: #94a3b8; font-weight: 600; }

.dbp-sch-pill {
    display: inline-flex; align-items: center; gap: 6px; padding: 5px 10px;
    border-radius: 999px; font-size: 11.5px; font-weight: 750;
}
.dbp-sch-pill.always { background: #f1f5f9; color: #475569; }
.dbp-sch-box { font-size: 11.5px; color: #334155; line-height: 1.5; }
.dbp-sch-line .lbl { font-weight: 800; color: #0f172a; }
.dbp-sch-state { display: inline-block; margin-top: 3px; padding: 1px 8px; border-radius: 999px; font-size: 10.5px; font-weight: 800; }
.dbp-sch-state.expired { background: #fef2f2; color: #b91c1c; }
.dbp-sch-state.upcoming { background: #fffbeb; color: #b45309; }
.dbp-sch-state.running { background: #ecfdf5; color: #047857; }

.dbp-toggle-btn {
    display: inline-flex; align-items: center; gap: 6px; padding: 6px 12px;
    border-radius: 999px; border: 1px solid transparent; font-size: 12px; font-weight: 800; cursor: pointer;
}
.dbp-toggle-btn .dot { width: 7px; height: 7px; border-radius: 50%; }
.dbp-toggle-btn.is-on { background: #ecfdf5; color: #065f46; border-color: #a7f3d0; }
.dbp-toggle-btn.is-on .dot { background: #10b981; }
.dbp-toggle-btn.is-off { background: #fef2f2; color: #991b1b; border-color: #fecaca; }
.dbp-toggle-btn.is-off .dot { background: #ef4444; }

.dbp-actions { display: inline-flex; align-items: center; justify-content: flex-end; gap: 7px; }
.dbp-act-btn {
    display: inline-flex; align-items: center; justify-content: center; gap: 5px;
    height: 35px; padding: 0 12px; border-radius: 10px; font-size: 12.5px; font-weight: 750;
    border: 1px solid #cbd5e1; background: #ffffff; color: #1e293b; text-decoration: none; cursor: pointer;
}
.dbp-act-btn.edit:hover { background: #eff6ff; border-color: #2563eb; color: #1d4ed8; }
.dbp-act-btn.del { background: #fef2f2; border-color: #fecaca; color: #dc2626; padding: 0 11px; }
.dbp-act-btn.del:hover { background: #fee2e2; }

/* Mobile Card Styles */
.dbp-m-card { border: 1px solid #e2e8f0; border-radius: 15px; overflow: hidden; background: #ffffff; }
.dbp-m-cover { position: relative; height: 135px; background: #0f172a; }
.dbp-m-cover img { width: 100%; height: 100%; object-fit: cover; }
.dbp-m-order {
    position: absolute; left: 10px; top: 10px; background: rgba(15, 23, 42, 0.78);
    color: #ffffff; font-size: 11px; font-weight: 800; padding: 3px 9px; border-radius: 8px;
}
.dbp-m-live {
    position: absolute; right: 10px; top: 10px; background: #10b981;
    color: #ffffff; font-size: 10.5px; font-weight: 850; padding: 3px 8px; border-radius: 8px;
}
.dbp-m-body { padding: 13px; }
.dbp-m-body h4 { margin: 0 0 4px; font-size: 15px; font-weight: 800; }
.dbp-m-body p { margin: 0 0 8px; font-size: 12.5px; color: #64748b; }
.dbp-m-url { font-size: 11.5px; color: #2563eb; font-weight: 700; margin-bottom: 10px; word-break: break-all; }
.dbp-m-foot { display: flex; align-items: center; justify-content: space-between; gap: 10px; padding-top: 10px; border-top: 1px solid #f1f5f9; }

.dbp-empty, .dbp-no-match { padding: 52px 20px; text-align: center; }
.dbp-empty-art {
    width: 68px; height: 68px; margin: 0 auto 14px; border-radius: 20px;
    background: #eff6ff; color: #2563eb; font-size: 30px;
    display: flex; align-items: center; justify-content: center;
}
.dbp-empty h3 { font-size: 18px; font-weight: 850; margin-bottom: 6px; }
.dbp-empty p, .dbp-no-match p { font-size: 13px; color: #64748b; max-width: 440px; margin: 0 auto 18px; }
.dbp-no-match i { font-size: 28px; color: #94a3b8; margin-bottom: 8px; }
.dbp-pagination { padding: 14px 16px; border-top: 1px solid #f1f5f9; }

/* Lightbox */
.dbp-modal {
    position: fixed; inset: 0; background: rgba(15, 23, 42, 0.78); z-index: 9999;
    display: none; align-items: center; justify-content: center; padding: 16px; backdrop-filter: blur(3px);
}
.dbp-modal.open { display: flex; }
.dbp-modal-dialog {
    background: #ffffff; border-radius: 18px; max-width: 780px; width: 100%;
    overflow: hidden; box-shadow: 0 25px 65px rgba(0, 0, 0, 0.45);
}
.dbp-modal-head {
    display: flex; align-items: center; justify-content: space-between; gap: 12px;
    padding: 13px 18px; border-bottom: 1px solid #e2e8f0;
}
.dbp-modal-head strong { display: block; font-size: 14.5px; color: #0f172a; }
.dbp-modal-head small { display: block; font-size: 11.5px; color: #2563eb; }
.dbp-modal-head button { background: #f1f5f9; border: none; width: 32px; height: 32px; border-radius: 9px; font-size: 20px; cursor: pointer; }
.dbp-modal-stage { background: #0f172a; display: flex; align-items: center; justify-content: center; }
.dbp-modal-stage img { width: 100%; max-height: 75vh; object-fit: contain; display: block; }
</style>

<script>
(function () {
    const searchInput = document.getElementById('bannerSearchInput');
    const clearBtn = document.getElementById('bannerSearchClear');
    const pills = document.querySelectorAll('#bannerFilterPills .dbp-pill');
    const noMatch = document.getElementById('bannerNoMatch');
    let activeFilter = 'all';

    function applyBannerFilters() {
        const q = (searchInput ? searchInput.value : '').trim().toLowerCase();
        if (clearBtn) clearBtn.style.display = q ? 'block' : 'none';

        const items = document.querySelectorAll('.dbp-item');
        let visibleDesktop = 0;

        items.forEach(function (el) {
            const hay = el.getAttribute('data-search') || '';
            const isAct = el.getAttribute('data-active') === '1';
            const isLive = el.getAttribute('data-live') === '1';
            const isSch = el.getAttribute('data-scheduled') === '1';

            let passFilter = true;
            if (activeFilter === 'live') passFilter = isLive;
            else if (activeFilter === 'active') passFilter = isAct;
            else if (activeFilter === 'inactive') passFilter = !isAct;
            else if (activeFilter === 'scheduled') passFilter = isSch;

            const passSearch = !q || hay.includes(q);
            const show = passFilter && passSearch;
            el.style.display = show ? '' : 'none';

            if (show && el.tagName === 'TR') {
                visibleDesktop++;
            }
        });

        if (noMatch && items.length > 0) {
            const anyVisible = Array.from(items).some(el => el.style.display !== 'none');
            noMatch.style.display = anyVisible ? 'none' : 'block';
        }
    }

    searchInput?.addEventListener('input', applyBannerFilters);
    clearBtn?.addEventListener('click', function () {
        if (searchInput) searchInput.value = '';
        applyBannerFilters();
    });

    pills.forEach(function (btn) {
        btn.addEventListener('click', function () {
            pills.forEach(p => p.classList.remove('is-active'));
            this.classList.add('is-active');
            activeFilter = this.getAttribute('data-filter') || 'all';
            applyBannerFilters();
        });
    });
})();

function openBannerLightbox(src, title, url) {
    const modal = document.getElementById('bannerLightbox');
    const img = document.getElementById('lightboxImg');
    const ttl = document.getElementById('lightboxTitle');
    const u = document.getElementById('lightboxUrl');
    if (!modal || !img) return;
    img.src = src;
    if (ttl) ttl.textContent = title || 'Banner Preview';
    if (u) u.textContent = url || '';
    modal.classList.add('open');
}

function closeBannerLightbox(e) {
    if (e && e.target && e.target.id !== 'bannerLightbox') return;
    document.getElementById('bannerLightbox')?.classList.remove('open');
}

function copyBannerUrl(text, btn) {
    if (!navigator.clipboard) return;
    navigator.clipboard.writeText(text).then(function () {
        const old = btn.innerHTML;
        btn.innerHTML = '<i class="fa-solid fa-check" style="color:#10b981;"></i>';
        setTimeout(() => { btn.innerHTML = old; }, 1200);
    });
}
</script>
@endsection
