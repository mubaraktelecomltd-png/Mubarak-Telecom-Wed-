@extends('admin.layouts.admin')

@section('title', 'Dashboard Icon Management')

@section('content')
@php
    $iconsCollection = $icons instanceof \Illuminate\Pagination\AbstractPaginator
        ? $icons->getCollection()
        : collect($icons ?? []);

    $createUrl = \Illuminate\Support\Facades\Route::has('admin.dashboard-icons.create')
        ? route('admin.dashboard-icons.create')
        : url('/admin/dashboard-icons/create');

    $categoriesUrl = \Illuminate\Support\Facades\Route::has('admin.dashboard-icons.categories')
        ? route('admin.dashboard-icons.categories')
        : url('/admin/dashboard-icons/categories');

    $bannersUrl = \Illuminate\Support\Facades\Route::has('admin.dashboard-icons.banners')
        ? route('admin.dashboard-icons.banners')
        : url('/admin/dashboard-icons/banners');

    $settingsUrl = \Illuminate\Support\Facades\Route::has('admin.dashboard-icons.settings')
        ? route('admin.dashboard-icons.settings')
        : url('/admin/dashboard-icons/settings');

    $sortUrl = \Illuminate\Support\Facades\Route::has('admin.dashboard-icons.sort')
        ? route('admin.dashboard-icons.sort')
        : null;

    $resolveIconImage = static function ($icon): ?string {
        if (!empty($icon->resolved_image_url)) {
            return $icon->resolved_image_url;
        }

        $raw = trim((string) ($icon->image_path ?? ''));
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

    $totalIcons = $icons instanceof \Illuminate\Pagination\AbstractPaginator
        ? $icons->total()
        : $iconsCollection->count();
    $activeCount = $iconsCollection->where('is_active', true)->count();
    $inactiveCount = $iconsCollection->where('is_active', false)->count();
    $visibleCount = $iconsCollection->where('show_on_dashboard', true)->count();
    $categoriesList = $iconsCollection
        ->map(fn ($item) => $item->category?->name)
        ->filter()
        ->unique()
        ->values();
@endphp

<div class="dip-shell">
    {{-- Module Navigation Tabs --}}
    <div class="dip-subnav">
        <a href="{{ url()->current() }}" class="dip-tab is-active">
            <i class="fa-solid fa-grid-2"></i>
            <span>Dashboard Icons</span>
        </a>
        <a href="{{ $categoriesUrl }}" class="dip-tab">
            <i class="fa-solid fa-folder-tree"></i>
            <span>Categories</span>
        </a>
        <a href="{{ $bannersUrl }}" class="dip-tab">
            <i class="fa-solid fa-panorama"></i>
            <span>Banners &amp; Sliders</span>
        </a>
        <a href="{{ $settingsUrl }}" class="dip-tab">
            <i class="fa-solid fa-sliders"></i>
            <span>Display Settings</span>
        </a>
    </div>

    {{-- Executive Hero Header --}}
    <div class="dip-hero">
        <div>
            <div class="dip-hero-badge">
                <span class="pulse-dot"></span>
                <span>USER DASHBOARD GRID &amp; SERVICE LAUNCHER</span>
            </div>
            <h1>Dashboard Icon Management</h1>
            <p>ইউজার ড্যাশবোর্ডের সার্ভিস আইকন, কাস্টম ছবি, ক্যাটাগরি, কালার থিম ও দৃশ্যমানতা নিয়ন্ত্রণ করুন</p>
        </div>

        <div class="dip-hero-actions">
            @if($sortUrl && $iconsCollection->count() > 1)
                <button type="button" id="saveIconOrderBtn" class="dip-btn-ghost" style="display:none;">
                    <i class="fa-solid fa-arrow-down-1-9"></i>
                    <span>Save Order</span>
                </button>
            @endif
            <a href="{{ $createUrl }}" class="dip-btn-primary">
                <i class="fa-solid fa-plus"></i>
                <span>Add New Icon</span>
            </a>
        </div>
    </div>

    {{-- Flash Alerts --}}
    @if(session('success'))
        <div class="dip-toast is-success" role="status">
            <div class="dip-toast-ico"><i class="fa-solid fa-circle-check"></i></div>
            <div class="dip-toast-body">
                <strong>Success</strong>
                <span>{{ session('success') }}</span>
            </div>
        </div>
    @endif

    @if(session('error'))
        <div class="dip-toast is-error" role="alert">
            <div class="dip-toast-ico"><i class="fa-solid fa-triangle-exclamation"></i></div>
            <div class="dip-toast-body">
                <strong>Error</strong>
                <span>{{ session('error') }}</span>
            </div>
        </div>
    @endif

    @if($errors->any())
        <div class="dip-toast is-error" role="alert">
            <div class="dip-toast-ico"><i class="fa-solid fa-circle-exclamation"></i></div>
            <div class="dip-toast-body">
                <strong>Validation Notice</strong>
                <span>{{ $errors->first() }}</span>
            </div>
        </div>
    @endif

    {{-- KPI Summary Cards --}}
    <div class="dip-kpi-grid">
        <div class="dip-kpi-card">
            <div class="dip-kpi-ico blue"><i class="fa-solid fa-icons"></i></div>
            <div>
                <span class="dip-kpi-label">Total Icons</span>
                <strong class="dip-kpi-val">{{ $totalIcons }}</strong>
            </div>
        </div>

        <div class="dip-kpi-card">
            <div class="dip-kpi-ico green"><i class="fa-solid fa-circle-check"></i></div>
            <div>
                <span class="dip-kpi-label">Active (Page)</span>
                <strong class="dip-kpi-val">{{ $activeCount }}</strong>
            </div>
        </div>

        <div class="dip-kpi-card">
            <div class="dip-kpi-ico indigo"><i class="fa-solid fa-eye"></i></div>
            <div>
                <span class="dip-kpi-label">Dashboard Visible</span>
                <strong class="dip-kpi-val">{{ $visibleCount }}</strong>
            </div>
        </div>

        <div class="dip-kpi-card">
            <div class="dip-kpi-ico slate"><i class="fa-solid fa-eye-slash"></i></div>
            <div>
                <span class="dip-kpi-label">Inactive (Page)</span>
                <strong class="dip-kpi-val">{{ $inactiveCount }}</strong>
            </div>
        </div>
    </div>

    {{-- Filter & Search Controls --}}
    <div class="dip-controls">
        <div class="dip-filter-pills" id="iconFilterPills">
            <button type="button" class="dip-pill is-active" data-filter="all">All ({{ $iconsCollection->count() }})</button>
            <button type="button" class="dip-pill" data-filter="active">Active ({{ $activeCount }})</button>
            <button type="button" class="dip-pill" data-filter="inactive">Inactive ({{ $inactiveCount }})</button>
            <button type="button" class="dip-pill" data-filter="visible">Dashboard Visible ({{ $visibleCount }})</button>
        </div>

        <div class="dip-search-group">
            @if($categoriesList->isNotEmpty())
                <select id="iconCategoryFilter" class="dip-select" aria-label="Filter by category">
                    <option value="">All Categories</option>
                    @foreach($categoriesList as $catName)
                        <option value="{{ strtolower($catName) }}">{{ $catName }}</option>
                    @endforeach
                </select>
            @endif

            <div class="dip-search">
                <i class="fa-solid fa-magnifying-glass"></i>
                <input type="text" id="iconSearch" placeholder="Search title, slug or category...">
                <button type="button" id="iconSearchClear" title="Clear search" style="display:none;">&times;</button>
            </div>
        </div>
    </div>

    {{-- Main Surface --}}
    <div class="dip-surface">
        @if($iconsCollection->isEmpty())
            <div class="dip-empty">
                <div class="dip-empty-art">
                    <i class="fa-solid fa-icons"></i>
                </div>
                <h3>No Dashboard Icons Found</h3>
                <p>ইউজার ড্যাশবোর্ডে রিচার্জ, ড্রাইভ অফার বা অন্যান্য সার্ভিস দেখানোর জন্য প্রথম আইকনটি যুক্ত করুন।</p>
                <a href="{{ $createUrl }}" class="dip-btn-primary">
                    <i class="fa-solid fa-plus"></i>
                    <span>Add First Icon</span>
                </a>
            </div>
        @else
            {{-- Desktop Table --}}
            <div class="dip-table-wrap">
                <table class="dip-table" id="iconTable">
                    <thead>
                        <tr>
                            <th style="width: 78px;">Order</th>
                            <th style="width: 78px;">Icon</th>
                            <th>Title &amp; Route / Slug</th>
                            <th style="width: 165px;">Category</th>
                            <th style="width: 130px;">Type</th>
                            <th style="width: 130px;">Dashboard</th>
                            <th style="width: 135px;">Status</th>
                            <th style="width: 165px; text-align: right;">Actions</th>
                        </tr>
                    </thead>
                    <tbody id="iconSortableBody">
                        @foreach($iconsCollection as $icon)
                            @php
                                $imgUrl = ($icon->icon_type === 'image') ? $resolveIconImage($icon) : null;
                                $catName = $icon->category?->name ?? 'Uncategorized';
                                $editUrl = \Illuminate\Support\Facades\Route::has('admin.dashboard-icons.edit')
                                    ? route('admin.dashboard-icons.edit', $icon->id)
                                    : url('/admin/dashboard-icons/' . $icon->id . '/edit');
                                $toggleUrl = \Illuminate\Support\Facades\Route::has('admin.dashboard-icons.toggle-status')
                                    ? route('admin.dashboard-icons.toggle-status', $icon->id)
                                    : url('/admin/dashboard-icons/' . $icon->id . '/toggle');
                                $destroyUrl = \Illuminate\Support\Facades\Route::has('admin.dashboard-icons.destroy')
                                    ? route('admin.dashboard-icons.destroy', $icon->id)
                                    : url('/admin/dashboard-icons/' . $icon->id);
                                $targetLink = $icon->route_name ?? $icon->url ?? $icon->target_url ?? $icon->slug ?? '';
                                $searchHay = strtolower(($icon->title ?? '') . ' ' . ($icon->slug ?? '') . ' ' . $catName . ' ' . $targetLink);
                            @endphp
                            <tr class="dip-item"
                                data-id="{{ $icon->id }}"
                                data-search="{{ $searchHay }}"
                                data-category="{{ strtolower($catName) }}"
                                data-active="{{ $icon->is_active ? '1' : '0' }}"
                                data-visible="{{ $icon->show_on_dashboard ? '1' : '0' }}">
                                <td>
                                    <div class="dip-order-cell">
                                        @if($sortUrl)
                                            <span class="dip-drag-handle" title="Drag to reorder"><i class="fa-solid fa-grip-vertical"></i></span>
                                        @endif
                                        <span class="dip-order-badge">#{{ $icon->sort_order ?? 0 }}</span>
                                    </div>
                                </td>

                                <td>
                                    <div class="dip-icon-box"
                                         style="color: {{ $icon->icon_color ?: '#2563eb' }}; background: {{ $icon->background_color ?: '#eff6ff' }};">
                                        @if($imgUrl)
                                            <img src="{{ $imgUrl }}"
                                                 alt="{{ $icon->title }}"
                                                 onerror="this.style.display='none';this.nextElementSibling.style.display='inline-block';">
                                            <i class="{{ $icon->icon_class ?: 'fas fa-icons' }}" style="display:none;"></i>
                                        @else
                                            <i class="{{ $icon->icon_class ?: 'fas fa-icons' }}"></i>
                                        @endif
                                    </div>
                                </td>

                                <td>
                                    <div class="dip-title">{{ $icon->title }}</div>
                                    <div class="dip-slug-row">
                                        <span class="dip-slug">{{ $icon->slug }}</span>
                                        @if(!empty($icon->badge_text))
                                            <span class="dip-mini-badge">{{ $icon->badge_text }}</span>
                                        @endif
                                    </div>
                                </td>

                                <td>
                                    <span class="dip-cat-chip">{{ $catName }}</span>
                                </td>

                                <td>
                                    @if($icon->icon_type === 'image')
                                        <span class="dip-type-chip img"><i class="fa-regular fa-image"></i> Image</span>
                                    @else
                                        <span class="dip-type-chip fa"><i class="fa-solid fa-icons"></i> Icon Class</span>
                                    @endif
                                </td>

                                <td>
                                    @if($icon->show_on_dashboard)
                                        <span class="dip-vis-chip on"><i class="fa-solid fa-eye"></i> Visible</span>
                                    @else
                                        <span class="dip-vis-chip off"><i class="fa-solid fa-eye-slash"></i> Hidden</span>
                                    @endif
                                </td>

                                <td>
                                    <form action="{{ $toggleUrl }}" method="POST" class="d-inline">
                                        @csrf
                                        @method('PATCH')
                                        <button type="submit"
                                                class="dip-toggle-btn {{ $icon->is_active ? 'is-on' : 'is-off' }}"
                                                title="Click to toggle status">
                                            <span class="dot"></span>
                                            <span>{{ $icon->is_active ? 'Active' : 'Inactive' }}</span>
                                        </button>
                                    </form>
                                </td>

                                <td>
                                    <div class="dip-actions">
                                        <a href="{{ $editUrl }}" class="dip-act-btn edit" title="Edit Icon">
                                            <i class="fa-solid fa-pen-to-square"></i>
                                            <span>Edit</span>
                                        </a>

                                        <form action="{{ $destroyUrl }}"
                                              method="POST"
                                              onsubmit="return confirm('আপনি কি নিশ্চিতভাবে এই আইকনটি ডিলিট করতে চান?');">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="dip-act-btn del" title="Delete Icon">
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
            <div class="dip-mobile-list">
                @foreach($iconsCollection as $icon)
                    @php
                        $imgUrl = ($icon->icon_type === 'image') ? $resolveIconImage($icon) : null;
                        $catName = $icon->category?->name ?? 'Uncategorized';
                        $editUrl = \Illuminate\Support\Facades\Route::has('admin.dashboard-icons.edit')
                            ? route('admin.dashboard-icons.edit', $icon->id)
                            : url('/admin/dashboard-icons/' . $icon->id . '/edit');
                        $toggleUrl = \Illuminate\Support\Facades\Route::has('admin.dashboard-icons.toggle-status')
                            ? route('admin.dashboard-icons.toggle-status', $icon->id)
                            : url('/admin/dashboard-icons/' . $icon->id . '/toggle');
                        $destroyUrl = \Illuminate\Support\Facades\Route::has('admin.dashboard-icons.destroy')
                            ? route('admin.dashboard-icons.destroy', $icon->id)
                            : url('/admin/dashboard-icons/' . $icon->id);
                        $searchHay = strtolower(($icon->title ?? '') . ' ' . ($icon->slug ?? '') . ' ' . $catName);
                    @endphp
                    <div class="dip-m-card dip-item"
                         data-search="{{ $searchHay }}"
                         data-category="{{ strtolower($catName) }}"
                         data-active="{{ $icon->is_active ? '1' : '0' }}"
                         data-visible="{{ $icon->show_on_dashboard ? '1' : '0' }}">
                        <div class="dip-m-top">
                            <div class="dip-icon-box"
                                 style="color: {{ $icon->icon_color ?: '#2563eb' }}; background: {{ $icon->background_color ?: '#eff6ff' }};">
                                @if($imgUrl)
                                    <img src="{{ $imgUrl }}" alt="{{ $icon->title }}">
                                @else
                                    <i class="{{ $icon->icon_class ?: 'fas fa-icons' }}"></i>
                                @endif
                            </div>

                            <div class="dip-m-info">
                                <div class="dip-title">{{ $icon->title }}</div>
                                <div class="dip-slug">{{ $icon->slug }}</div>
                                <div class="dip-m-tags">
                                    <span class="dip-cat-chip">{{ $catName }}</span>
                                    <span class="dip-order-badge">#{{ $icon->sort_order ?? 0 }}</span>
                                    @if($icon->show_on_dashboard)
                                        <span class="dip-vis-chip on">Visible</span>
                                    @else
                                        <span class="dip-vis-chip off">Hidden</span>
                                    @endif
                                </div>
                            </div>
                        </div>

                        <div class="dip-m-foot">
                            <form action="{{ $toggleUrl }}" method="POST">
                                @csrf
                                @method('PATCH')
                                <button type="submit" class="dip-toggle-btn {{ $icon->is_active ? 'is-on' : 'is-off' }}">
                                    <span class="dot"></span>
                                    <span>{{ $icon->is_active ? 'Active' : 'Inactive' }}</span>
                                </button>
                            </form>

                            <div class="dip-actions">
                                <a href="{{ $editUrl }}" class="dip-act-btn edit">
                                    <i class="fa-solid fa-pen-to-square"></i>
                                    <span>Edit</span>
                                </a>
                                <form action="{{ $destroyUrl }}" method="POST" onsubmit="return confirm('আপনি কি নিশ্চিতভাবে এই আইকনটি ডিলিট করতে চান?');">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="dip-act-btn del">
                                        <i class="fa-solid fa-trash-can"></i>
                                    </button>
                                </form>
                            </div>
                        </div>
                    </div>
                @endforeach
            </div>

            <div class="dip-no-match" id="iconNoMatch" style="display:none;">
                <i class="fa-solid fa-filter-circle-xmark"></i>
                <p>আপনার সার্চ বা ফিল্টারের সাথে কোনো আইকন মিলেনি।</p>
            </div>

            @if($icons instanceof \Illuminate\Pagination\AbstractPaginator && $icons->hasPages())
                <div class="dip-pagination">
                    {{ $icons->links() }}
                </div>
            @endif
        @endif
    </div>
</div>

<style>
.dip-shell { max-width: 1220px; margin: 0 auto; padding: 16px 14px 48px; color: #0f172a; }
.dip-subnav {
    display: flex; flex-wrap: wrap; gap: 8px; margin-bottom: 14px;
    background: #ffffff; border: 1px solid #e2e8f0; border-radius: 14px; padding: 7px;
}
.dip-tab {
    display: inline-flex; align-items: center; gap: 7px; padding: 8px 14px;
    border-radius: 10px; font-size: 12.5px; font-weight: 750; color: #475569;
    text-decoration: none; transition: all .15s ease;
}
.dip-tab:hover { background: #f1f5f9; color: #0f172a; }
.dip-tab.is-active { background: #0f172a; color: #ffffff; box-shadow: 0 4px 12px rgba(15, 23, 42, 0.18); }

.dip-hero {
    display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 16px;
    background: linear-gradient(135deg, #0f172a 0%, #1e3a8a 55%, #2563eb 100%);
    color: #ffffff; border-radius: 20px; padding: 22px 24px; margin-bottom: 16px;
    box-shadow: 0 14px 32px rgba(15, 23, 42, 0.18);
}
.dip-hero-badge {
    display: inline-flex; align-items: center; gap: 7px;
    background: rgba(255, 255, 255, 0.12); border: 1px solid rgba(255, 255, 255, 0.2);
    padding: 4px 10px; border-radius: 999px; font-size: 10.5px; font-weight: 800; letter-spacing: .7px; color: #bfdbfe;
}
.pulse-dot { width: 7px; height: 7px; border-radius: 50%; background: #34d399; box-shadow: 0 0 0 4px rgba(52, 211, 153, 0.25); }
.dip-hero h1 { margin: 7px 0 4px; font-size: 23px; font-weight: 850; letter-spacing: -0.3px; }
.dip-hero p { margin: 0; font-size: 13px; color: #dbeafe; max-width: 650px; }
.dip-hero-actions { display: flex; flex-wrap: wrap; gap: 10px; }

.dip-btn-primary, .dip-btn-ghost {
    display: inline-flex; align-items: center; gap: 8px; padding: 11px 18px;
    border-radius: 12px; font-size: 13.5px; font-weight: 800; text-decoration: none; border: 0; cursor: pointer;
}
.dip-btn-primary { background: #10b981; color: #ffffff; box-shadow: 0 8px 20px rgba(16, 185, 129, 0.35); }
.dip-btn-primary:hover { background: #059669; }
.dip-btn-ghost { background: rgba(255, 255, 255, 0.16); color: #ffffff; border: 1px solid rgba(255, 255, 255, 0.28); }

.dip-toast {
    display: flex; align-items: center; gap: 12px; padding: 12px 16px;
    border-radius: 14px; margin-bottom: 16px; border: 1px solid transparent;
}
.dip-toast.is-success { background: #ecfdf5; border-color: #a7f3d0; color: #065f46; }
.dip-toast.is-error { background: #fef2f2; border-color: #fecaca; color: #991b1b; }
.dip-toast-ico { font-size: 18px; }
.dip-toast-body strong { display: block; font-size: 12.5px; font-weight: 800; }
.dip-toast-body span { font-size: 13px; }

.dip-kpi-grid { display: grid; grid-template-columns: repeat(2, 1fr); gap: 11px; margin-bottom: 16px; }
@media (min-width: 768px) { .dip-kpi-grid { grid-template-columns: repeat(4, 1fr); } }
.dip-kpi-card {
    display: flex; align-items: center; gap: 12px;
    background: #ffffff; border: 1px solid #e2e8f0; border-radius: 15px; padding: 13px 15px;
    box-shadow: 0 4px 14px rgba(15, 23, 42, 0.03);
}
.dip-kpi-ico { width: 42px; height: 42px; border-radius: 12px; display: flex; align-items: center; justify-content: center; font-size: 17px; }
.dip-kpi-ico.blue { background: #eff6ff; color: #2563eb; }
.dip-kpi-ico.green { background: #ecfdf5; color: #059669; }
.dip-kpi-ico.indigo { background: #eef2ff; color: #4f46e5; }
.dip-kpi-ico.slate { background: #f1f5f9; color: #475569; }
.dip-kpi-label { display: block; font-size: 11.5px; font-weight: 700; color: #64748b; }
.dip-kpi-val { font-size: 20px; font-weight: 850; color: #0f172a; }

.dip-controls {
    display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 12px; margin-bottom: 14px;
}
.dip-filter-pills { display: flex; flex-wrap: wrap; gap: 6px; }
.dip-pill {
    border: 1px solid #cbd5e1; background: #ffffff; color: #334155;
    padding: 6px 12px; border-radius: 999px; font-size: 12px; font-weight: 750; cursor: pointer;
}
.dip-pill.is-active { background: #1e3a8a; border-color: #1e3a8a; color: #ffffff; }

.dip-search-group { display: flex; flex-wrap: wrap; gap: 8px; flex: 1 1 auto; justify-content: flex-end; }
.dip-select {
    height: 39px; padding: 0 12px; border: 1.5px solid #cbd5e1; border-radius: 11px;
    background: #ffffff; font-size: 13px; font-weight: 650; color: #1e293b; outline: none;
}
.dip-search { position: relative; min-width: 230px; flex: 0 1 280px; }
.dip-search i { position: absolute; left: 12px; top: 50%; transform: translateY(-50%); color: #64748b; font-size: 13px; }
.dip-search input {
    width: 100%; height: 39px; padding: 0 32px 0 35px; border: 1.5px solid #cbd5e1;
    border-radius: 11px; background: #ffffff; font-size: 13px; outline: none;
}
.dip-search input:focus, .dip-select:focus { border-color: #2563eb; }
.dip-search button {
    position: absolute; right: 9px; top: 50%; transform: translateY(-50%);
    background: none; border: none; font-size: 18px; color: #64748b; cursor: pointer;
}

.dip-surface {
    background: #ffffff; border: 1px solid #e2e8f0; border-radius: 18px;
    box-shadow: 0 10px 28px rgba(15, 23, 42, 0.05); overflow: hidden;
}
.dip-table-wrap { display: none; overflow-x: auto; }
.dip-mobile-list { display: grid; grid-template-columns: 1fr; gap: 11px; padding: 13px; }
@media (min-width: 820px) {
    .dip-table-wrap { display: block; }
    .dip-mobile-list { display: none; }
}

.dip-table { width: 100%; border-collapse: collapse; }
.dip-table th {
    text-align: left; padding: 13px 15px; font-size: 11px; font-weight: 800;
    text-transform: uppercase; letter-spacing: .6px; color: #475569;
    background: #f8fafc; border-bottom: 1.5px solid #e2e8f0;
}
.dip-table td { padding: 13px 15px; border-bottom: 1px solid #f1f5f9; vertical-align: middle; }
.dip-table tbody tr:hover { background: #f8fafc; }

.dip-order-cell { display: inline-flex; align-items: center; gap: 6px; }
.dip-drag-handle { color: #94a3b8; cursor: grab; padding: 4px; }
.dip-order-badge {
    display: inline-flex; align-items: center; justify-content: center;
    background: #eff6ff; color: #1d4ed8; font-weight: 850; font-size: 12px;
    padding: 3px 9px; border-radius: 8px;
}

.dip-icon-box {
    width: 48px; height: 48px; border-radius: 14px; flex-shrink: 0;
    display: flex; align-items: center; justify-content: center;
    overflow: hidden; font-size: 22px; border: 1px solid rgba(15, 23, 42, 0.08);
}
.dip-icon-box img { width: 100%; height: 100%; object-fit: cover; }

.dip-title { font-size: 14.5px; font-weight: 800; color: #0f172a; }
.dip-slug-row { display: flex; align-items: center; gap: 6px; margin-top: 2px; }
.dip-slug { font-size: 12px; color: #64748b; font-family: monospace; }
.dip-mini-badge {
    background: #fef3c7; color: #b45309; font-size: 10px; font-weight: 800; padding: 1px 7px; border-radius: 999px;
}

.dip-cat-chip {
    display: inline-block; background: #f1f5f9; color: #334155;
    font-size: 12px; font-weight: 750; padding: 4px 10px; border-radius: 8px;
}
.dip-type-chip {
    display: inline-flex; align-items: center; gap: 5px; font-size: 11.5px; font-weight: 750;
    padding: 4px 9px; border-radius: 999px;
}
.dip-type-chip.img { background: #e0f2fe; color: #0369a1; }
.dip-type-chip.fa { background: #eef2ff; color: #4338ca; }

.dip-vis-chip {
    display: inline-flex; align-items: center; gap: 5px; font-size: 11.5px; font-weight: 800;
    padding: 4px 10px; border-radius: 999px;
}
.dip-vis-chip.on { background: #ecfdf5; color: #047857; }
.dip-vis-chip.off { background: #f1f5f9; color: #64748b; }

.dip-toggle-btn {
    display: inline-flex; align-items: center; gap: 6px; padding: 6px 12px;
    border-radius: 999px; border: 1px solid transparent; font-size: 12px; font-weight: 800; cursor: pointer;
}
.dip-toggle-btn .dot { width: 7px; height: 7px; border-radius: 50%; }
.dip-toggle-btn.is-on { background: #ecfdf5; color: #065f46; border-color: #a7f3d0; }
.dip-toggle-btn.is-on .dot { background: #10b981; }
.dip-toggle-btn.is-off { background: #fef2f2; color: #991b1b; border-color: #fecaca; }
.dip-toggle-btn.is-off .dot { background: #ef4444; }

.dip-actions { display: inline-flex; align-items: center; justify-content: flex-end; gap: 7px; }
.dip-act-btn {
    display: inline-flex; align-items: center; justify-content: center; gap: 5px;
    height: 35px; padding: 0 12px; border-radius: 10px; font-size: 12.5px; font-weight: 750;
    border: 1px solid #cbd5e1; background: #ffffff; color: #1e293b; text-decoration: none; cursor: pointer;
}
.dip-act-btn.edit:hover { background: #eff6ff; border-color: #2563eb; color: #1d4ed8; }
.dip-act-btn.del { background: #fef2f2; border-color: #fecaca; color: #dc2626; padding: 0 11px; }
.dip-act-btn.del:hover { background: #fee2e2; }

.dip-m-card { border: 1px solid #e2e8f0; border-radius: 15px; padding: 13px; background: #ffffff; }
.dip-m-top { display: flex; align-items: flex-start; gap: 12px; }
.dip-m-info { flex: 1; min-width: 0; }
.dip-m-tags { display: flex; flex-wrap: wrap; gap: 6px; margin-top: 7px; }
.dip-m-foot {
    display: flex; align-items: center; justify-content: space-between; gap: 10px;
    margin-top: 11px; padding-top: 10px; border-top: 1px solid #f1f5f9;
}

.dip-empty, .dip-no-match { padding: 52px 20px; text-align: center; }
.dip-empty-art {
    width: 68px; height: 68px; margin: 0 auto 14px; border-radius: 20px;
    background: #eff6ff; color: #2563eb; font-size: 30px;
    display: flex; align-items: center; justify-content: center;
}
.dip-empty h3 { font-size: 18px; font-weight: 850; margin-bottom: 6px; }
.dip-empty p, .dip-no-match p { font-size: 13px; color: #64748b; max-width: 440px; margin: 0 auto 18px; }
.dip-no-match i { font-size: 28px; color: #94a3b8; margin-bottom: 8px; }
.dip-pagination { padding: 14px 16px; border-top: 1px solid #f1f5f9; }
</style>

<script>
(function () {
    const searchInput = document.getElementById('iconSearch');
    const clearBtn = document.getElementById('iconSearchClear');
    const catSelect = document.getElementById('iconCategoryFilter');
    const pills = document.querySelectorAll('#iconFilterPills .dip-pill');
    const noMatch = document.getElementById('iconNoMatch');
    let activeFilter = 'all';

    function applyIconFilters() {
        const q = (searchInput ? searchInput.value : '').trim().toLowerCase();
        const cat = (catSelect ? catSelect.value : '').trim().toLowerCase();
        if (clearBtn) clearBtn.style.display = q ? 'block' : 'none';

        const items = document.querySelectorAll('.dip-item');
        items.forEach(function (el) {
            const hay = el.getAttribute('data-search') || '';
            const itemCat = el.getAttribute('data-category') || '';
            const isAct = el.getAttribute('data-active') === '1';
            const isVis = el.getAttribute('data-visible') === '1';

            let passFilter = true;
            if (activeFilter === 'active') passFilter = isAct;
            else if (activeFilter === 'inactive') passFilter = !isAct;
            else if (activeFilter === 'visible') passFilter = isVis;

            const passCat = !cat || itemCat === cat;
            const passSearch = !q || hay.includes(q);

            el.style.display = (passFilter && passCat && passSearch) ? '' : 'none';
        });

        if (noMatch && items.length > 0) {
            const anyVisible = Array.from(items).some(el => el.style.display !== 'none');
            noMatch.style.display = anyVisible ? 'none' : 'block';
        }
    }

    searchInput?.addEventListener('input', applyIconFilters);
    catSelect?.addEventListener('change', applyIconFilters);
    clearBtn?.addEventListener('click', function () {
        if (searchInput) searchInput.value = '';
        applyIconFilters();
    });

    pills.forEach(function (btn) {
        btn.addEventListener('click', function () {
            pills.forEach(p => p.classList.remove('is-active'));
            this.classList.add('is-active');
            activeFilter = this.getAttribute('data-filter') || 'all';
            applyIconFilters();
        });
    });

    @if($sortUrl)
    const tbody = document.getElementById('iconSortableBody');
    const saveOrderBtn = document.getElementById('saveIconOrderBtn');
    let dragRow = null;

    if (tbody) {
        tbody.querySelectorAll('tr').forEach(row => {
            row.setAttribute('draggable', 'true');
            row.addEventListener('dragstart', function () {
                dragRow = this;
                this.style.opacity = '0.5';
            });
            row.addEventListener('dragend', function () {
                this.style.opacity = '1';
                dragRow = null;
            });
            row.addEventListener('dragover', function (e) {
                e.preventDefault();
                if (!dragRow || dragRow === this) return;
                const rect = this.getBoundingClientRect();
                const next = (e.clientY - rect.top) > (rect.height / 2);
                tbody.insertBefore(dragRow, next ? this.nextSibling : this);
                if (saveOrderBtn) saveOrderBtn.style.display = 'inline-flex';
            });
        });

        saveOrderBtn?.addEventListener('click', function () {
            const ids = Array.from(tbody.querySelectorAll('tr')).map(r => r.getAttribute('data-id'));
            fetch('{{ $sortUrl }}', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': '{{ csrf_token() }}'
                },
                body: JSON.stringify({ order: ids, ids: ids })
            }).then(() => {
                window.location.reload();
            });
        });
    }
    @endif
})();
</script>
@endsection
