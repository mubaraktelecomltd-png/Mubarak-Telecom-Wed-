@extends('admin.layouts.admin')

@section('title', 'Dashboard Icon Categories')

@section('content')
@php
    $isPaginator = $categories instanceof \Illuminate\Pagination\AbstractPaginator;
    $catsCollection = $isPaginator ? $categories->getCollection() : collect($categories ?? []);

    $iconsIndexUrl = \Illuminate\Support\Facades\Route::has('admin.dashboard-icons.index')
        ? route('admin.dashboard-icons.index')
        : url('/admin/dashboard-icons');

    $createUrl = \Illuminate\Support\Facades\Route::has('admin.dashboard-icons.categories.create')
        ? route('admin.dashboard-icons.categories.create')
        : url('/admin/dashboard-icon-categories/create');

    $bannersUrl = \Illuminate\Support\Facades\Route::has('admin.dashboard-icons.banners')
        ? route('admin.dashboard-icons.banners')
        : url('/admin/dashboard-icons/banners');

    $settingsUrl = \Illuminate\Support\Facades\Route::has('admin.dashboard-icons.settings')
        ? route('admin.dashboard-icons.settings')
        : url('/admin/dashboard-icons/settings');

    $sortUrl = \Illuminate\Support\Facades\Route::has('admin.dashboard-icons.categories.sort')
        ? route('admin.dashboard-icons.categories.sort')
        : null;

    $totalCategories = $isPaginator ? $categories->total() : $catsCollection->count();
    $activeCount = $catsCollection->where('is_active', true)->count();
    $inactiveCount = $catsCollection->where('is_active', false)->count();
    $totalIconsOnPage = (int) $catsCollection->sum('icons_count');
@endphp

<div class="dic-shell">
    {{-- Module Navigation Tabs --}}
    <div class="dic-subnav">
        <a href="{{ $iconsIndexUrl }}" class="dic-tab">
            <i class="fa-solid fa-grid-2"></i>
            <span>Dashboard Icons</span>
        </a>
        <a href="{{ url()->current() }}" class="dic-tab is-active">
            <i class="fa-solid fa-folder-tree"></i>
            <span>Categories</span>
        </a>
        <a href="{{ $bannersUrl }}" class="dic-tab">
            <i class="fa-solid fa-panorama"></i>
            <span>Banners &amp; Sliders</span>
        </a>
        <a href="{{ $settingsUrl }}" class="dic-tab">
            <i class="fa-solid fa-sliders"></i>
            <span>Display Settings</span>
        </a>
    </div>

    {{-- Executive Hero Banner --}}
    <div class="dic-hero">
        <div>
            <div class="dic-hero-badge">
                <span class="dic-dot"></span>
                <span>SERVICE GROUPING &amp; GRID TAXONOMY</span>
            </div>
            <h1>Dashboard Icon Categories</h1>
            <p>ইউজার ড্যাশবোর্ডের সার্ভিস আইকনগুলো ক্যাটাগরি অনুযায়ী গুছিয়ে রাখুন, সর্ট করুন ও স্ট্যাটাস নিয়ন্ত্রণ করুন</p>
        </div>

        <div class="dic-hero-actions">
            @if($sortUrl && $catsCollection->count() > 1)
                <button type="button" id="saveCategoryOrderBtn" class="dic-btn-ghost" style="display:none;">
                    <i class="fa-solid fa-arrow-down-1-9"></i>
                    <span>Save Order</span>
                </button>
            @endif
            <a href="{{ $createUrl }}" class="dic-btn-primary">
                <i class="fa-solid fa-plus"></i>
                <span>Add New Category</span>
            </a>
        </div>
    </div>

    {{-- Flash Alerts --}}
    @if(session('success'))
        <div class="dic-toast is-success" role="status">
            <i class="fa-solid fa-circle-check"></i>
            <div>
                <strong>Success</strong>
                <span>{{ session('success') }}</span>
            </div>
        </div>
    @endif

    @if(session('error'))
        <div class="dic-toast is-error" role="alert">
            <i class="fa-solid fa-triangle-exclamation"></i>
            <div>
                <strong>Error</strong>
                <span>{{ session('error') }}</span>
            </div>
        </div>
    @endif

    @if($errors->any())
        <div class="dic-toast is-error" role="alert">
            <i class="fa-solid fa-circle-exclamation"></i>
            <div>
                <strong>Validation Notice</strong>
                <span>{{ $errors->first() }}</span>
            </div>
        </div>
    @endif

    {{-- KPI Summary Cards --}}
    <div class="dic-kpi-grid">
        <div class="dic-kpi">
            <div class="dic-kpi-ico blue"><i class="fa-solid fa-layer-group"></i></div>
            <div>
                <span class="dic-kpi-label">Total Categories</span>
                <strong class="dic-kpi-val">{{ $totalCategories }}</strong>
            </div>
        </div>

        <div class="dic-kpi">
            <div class="dic-kpi-ico green"><i class="fa-solid fa-circle-check"></i></div>
            <div>
                <span class="dic-kpi-label">Active (Page)</span>
                <strong class="dic-kpi-val">{{ $activeCount }}</strong>
            </div>
        </div>

        <div class="dic-kpi">
            <div class="dic-kpi-ico amber"><i class="fa-solid fa-ban"></i></div>
            <div>
                <span class="dic-kpi-label">Inactive (Page)</span>
                <strong class="dic-kpi-val">{{ $inactiveCount }}</strong>
            </div>
        </div>

        <div class="dic-kpi">
            <div class="dic-kpi-ico violet"><i class="fa-solid fa-icons"></i></div>
            <div>
                <span class="dic-kpi-label">Assigned Icons (Page)</span>
                <strong class="dic-kpi-val">{{ $totalIconsOnPage }}</strong>
            </div>
        </div>
    </div>

    {{-- Filter & Search Bar --}}
    <div class="dic-toolbar">
        <div class="dic-pills" id="catFilterPills">
            <button type="button" class="dic-pill is-active" data-filter="all">All ({{ $catsCollection->count() }})</button>
            <button type="button" class="dic-pill" data-filter="active">Active ({{ $activeCount }})</button>
            <button type="button" class="dic-pill" data-filter="inactive">Inactive ({{ $inactiveCount }})</button>
            <button type="button" class="dic-pill" data-filter="has-icons">With Icons</button>
        </div>

        <div class="dic-search">
            <i class="fa-solid fa-magnifying-glass"></i>
            <input type="search" id="catSearchInput" placeholder="Search name, slug or description..." autocomplete="off">
            <button type="button" id="catSearchClear" title="Clear" style="display:none;">&times;</button>
        </div>
    </div>

    {{-- Main Data Surface --}}
    <div class="dic-surface">
        @if($catsCollection->isEmpty())
            <div class="dic-empty">
                <div class="dic-empty-ico"><i class="fa-solid fa-folder-plus"></i></div>
                <h3>No Dashboard Categories Found</h3>
                <p>রিচার্জ, ড্রাইভ অফার, ইউটিলিটি বিল বা অন্যান্য সার্ভিস গুছিয়ে রাখতে প্রথম ক্যাটাগরিটি তৈরি করুন।</p>
                <a href="{{ $createUrl }}" class="dic-btn-primary">
                    <i class="fa-solid fa-plus"></i>
                    <span>Create First Category</span>
                </a>
            </div>
        @else
            {{-- Desktop Table --}}
            <div class="dic-table-wrap">
                <table class="dic-table" id="catTable">
                    <thead>
                        <tr>
                            <th style="width: 68px;">#</th>
                            <th style="width: 82px;">Order</th>
                            <th>Category &amp; Slug</th>
                            <th>Description</th>
                            <th style="width: 120px;">Icons</th>
                            <th style="width: 130px;">Status</th>
                            <th style="width: 175px; text-align: right;">Actions</th>
                        </tr>
                    </thead>
                    <tbody id="catSortableBody">
                        @foreach($catsCollection as $category)
                            @php
                                $rowNumber = ($isPaginator && $categories->firstItem())
                                    ? ($categories->firstItem() + $loop->index)
                                    : ($loop->iteration);
                                $iconsCnt = (int) ($category->icons_count ?? 0);
                                $editUrl = \Illuminate\Support\Facades\Route::has('admin.dashboard-icons.categories.edit')
                                    ? route('admin.dashboard-icons.categories.edit', $category->id)
                                    : url('/admin/dashboard-icon-categories/' . $category->id . '/edit');
                                $toggleUrl = \Illuminate\Support\Facades\Route::has('admin.dashboard-icons.categories.toggle-status')
                                    ? route('admin.dashboard-icons.categories.toggle-status', $category->id)
                                    : url('/admin/dashboard-icon-categories/' . $category->id . '/toggle');
                                $destroyUrl = \Illuminate\Support\Facades\Route::has('admin.dashboard-icons.categories.destroy')
                                    ? route('admin.dashboard-icons.categories.destroy', $category->id)
                                    : url('/admin/dashboard-icon-categories/' . $category->id);
                                $hay = strtolower(($category->name ?? '') . ' ' . ($category->slug ?? '') . ' ' . ($category->description ?? ''));
                            @endphp
                            <tr class="dic-row"
                                data-id="{{ $category->id }}"
                                data-search="{{ $hay }}"
                                data-active="{{ $category->is_active ? '1' : '0' }}"
                                data-icons="{{ $iconsCnt }}">
                                <td class="dic-muted">{{ $rowNumber }}</td>

                                <td>
                                    <div class="dic-order">
                                        @if($sortUrl)
                                            <span class="dic-grip" title="Drag to reorder"><i class="fa-solid fa-grip-vertical"></i></span>
                                        @endif
                                        <span class="dic-pos">#{{ $category->sort_order ?? 0 }}</span>
                                    </div>
                                </td>

                                <td>
                                    <div class="dic-cat-title-wrap">
                                        <span class="dic-cat-swatch"
                                              style="background: {{ $category->badge_color ?: '#eff6ff' }}; color: {{ $category->icon_color ?: '#2563eb' }};">
                                            <i class="{{ $category->icon_class ?: 'fas fa-folder' }}"></i>
                                        </span>
                                        <div>
                                            <div class="dic-cat-name">{{ $category->name }}</div>
                                            <div class="dic-cat-slug">{{ $category->slug }}</div>
                                        </div>
                                    </div>
                                </td>

                                <td>
                                    <span class="dic-desc">
                                        {{ \Illuminate\Support\Str::limit($category->description ?: 'No description provided', 64) }}
                                    </span>
                                </td>

                                <td>
                                    <span class="dic-count-pill {{ $iconsCnt > 0 ? 'has-items' : '' }}">
                                        <i class="fa-solid fa-icons"></i>
                                        <span>{{ $iconsCnt }}</span>
                                    </span>
                                </td>

                                <td>
                                    <form action="{{ $toggleUrl }}" method="POST">
                                        @csrf
                                        @method('PATCH')
                                        <button type="submit"
                                                class="dic-status-btn {{ $category->is_active ? 'is-active' : 'is-inactive' }}"
                                                title="Toggle Category Status">
                                            <span class="dot"></span>
                                            <span>{{ $category->is_active ? 'Active' : 'Inactive' }}</span>
                                        </button>
                                    </form>
                                </td>

                                <td>
                                    <div class="dic-actions">
                                        <a href="{{ $editUrl }}" class="dic-act edit" title="Edit Category">
                                            <i class="fa-solid fa-pen-to-square"></i>
                                            <span>Edit</span>
                                        </a>
                                        <form action="{{ $destroyUrl }}"
                                              method="POST"
                                              onsubmit="return confirm('আপনি কি নিশ্চিতভাবে এই ক্যাটাগরিটি ডিলিট করতে চান? এর অধীনে থাকা আইকনগুলো Uncategorized থাকবে।');">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="dic-act del" title="Delete Category">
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

            {{-- Mobile Responsive Cards --}}
            <div class="dic-mobile-list">
                @foreach($catsCollection as $category)
                    @php
                        $iconsCnt = (int) ($category->icons_count ?? 0);
                        $editUrl = \Illuminate\Support\Facades\Route::has('admin.dashboard-icons.categories.edit')
                            ? route('admin.dashboard-icons.categories.edit', $category->id)
                            : url('/admin/dashboard-icon-categories/' . $category->id . '/edit');
                        $toggleUrl = \Illuminate\Support\Facades\Route::has('admin.dashboard-icons.categories.toggle-status')
                            ? route('admin.dashboard-icons.categories.toggle-status', $category->id)
                            : url('/admin/dashboard-icon-categories/' . $category->id . '/toggle');
                        $destroyUrl = \Illuminate\Support\Facades\Route::has('admin.dashboard-icons.categories.destroy')
                            ? route('admin.dashboard-icons.categories.destroy', $category->id)
                            : url('/admin/dashboard-icon-categories/' . $category->id);
                        $hay = strtolower(($category->name ?? '') . ' ' . ($category->slug ?? '') . ' ' . ($category->description ?? ''));
                    @endphp
                    <div class="dic-m-card dic-row"
                         data-search="{{ $hay }}"
                         data-active="{{ $category->is_active ? '1' : '0' }}"
                         data-icons="{{ $iconsCnt }}">
                        <div class="dic-m-top">
                            <span class="dic-cat-swatch"
                                  style="background: {{ $category->badge_color ?: '#eff6ff' }}; color: {{ $category->icon_color ?: '#2563eb' }};">
                                <i class="{{ $category->icon_class ?: 'fas fa-folder' }}"></i>
                            </span>
                            <div class="dic-m-body">
                                <div class="dic-cat-name">{{ $category->name }}</div>
                                <div class="dic-cat-slug">{{ $category->slug }}</div>
                                <div class="dic-m-meta">
                                    <span class="dic-pos">#{{ $category->sort_order ?? 0 }}</span>
                                    <span class="dic-count-pill {{ $iconsCnt > 0 ? 'has-items' : '' }}">
                                        {{ $iconsCnt }} Icons
                                    </span>
                                </div>
                                @if(!empty($category->description))
                                    <p class="dic-m-desc">{{ \Illuminate\Support\Str::limit($category->description, 95) }}</p>
                                @endif
                            </div>
                        </div>

                        <div class="dic-m-foot">
                            <form action="{{ $toggleUrl }}" method="POST">
                                @csrf
                                @method('PATCH')
                                <button type="submit" class="dic-status-btn {{ $category->is_active ? 'is-active' : 'is-inactive' }}">
                                    <span class="dot"></span>
                                    <span>{{ $category->is_active ? 'Active' : 'Inactive' }}</span>
                                </button>
                            </form>

                            <div class="dic-actions">
                                <a href="{{ $editUrl }}" class="dic-act edit">
                                    <i class="fa-solid fa-pen-to-square"></i>
                                    <span>Edit</span>
                                </a>
                                <form action="{{ $destroyUrl }}"
                                      method="POST"
                                      onsubmit="return confirm('আপনি কি নিশ্চিতভাবে এই ক্যাটাগরিটি ডিলিট করতে চান?');">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="dic-act del">
                                        <i class="fa-solid fa-trash-can"></i>
                                    </button>
                                </form>
                            </div>
                        </div>
                    </div>
                @endforeach
            </div>

            <div class="dic-no-match" id="catNoMatch" style="display:none;">
                <i class="fa-solid fa-filter-circle-xmark"></i>
                <p>আপনার সার্চ বা ফিল্টারের সাথে কোনো ক্যাটাগরি মিলেনি।</p>
            </div>

            @if($isPaginator && $categories->hasPages())
                <div class="dic-pagination">
                    {{ $categories->links() }}
                </div>
            @endif
        @endif
    </div>
</div>

<style>
.dic-shell { max-width: 1200px; margin: 0 auto; padding: 16px 14px 48px; color: #0f172a; }
.dic-subnav {
    display: flex; flex-wrap: wrap; gap: 8px; margin-bottom: 14px;
    background: #ffffff; border: 1px solid #e2e8f0; border-radius: 14px; padding: 7px;
}
.dic-tab {
    display: inline-flex; align-items: center; gap: 7px; padding: 8px 14px;
    border-radius: 10px; font-size: 12.5px; font-weight: 750; color: #475569;
    text-decoration: none; transition: all .15s ease;
}
.dic-tab:hover { background: #f1f5f9; color: #0f172a; }
.dic-tab.is-active { background: #0f172a; color: #ffffff; box-shadow: 0 4px 12px rgba(15, 23, 42, 0.18); }

.dic-hero {
    display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 16px;
    background: linear-gradient(135deg, #0f172a 0%, #1e3a8a 55%, #2563eb 100%);
    color: #ffffff; border-radius: 20px; padding: 22px 24px; margin-bottom: 16px;
    box-shadow: 0 14px 32px rgba(15, 23, 42, 0.16);
}
.dic-hero-badge {
    display: inline-flex; align-items: center; gap: 7px;
    background: rgba(255, 255, 255, 0.12); border: 1px solid rgba(255, 255, 255, 0.2);
    padding: 4px 10px; border-radius: 999px; font-size: 10.5px; font-weight: 800; letter-spacing: .7px; color: #bfdbfe;
}
.dic-dot { width: 7px; height: 7px; border-radius: 50%; background: #34d399; box-shadow: 0 0 0 4px rgba(52, 211, 153, 0.25); }
.dic-hero h1 { margin: 7px 0 4px; font-size: 22px; font-weight: 850; }
.dic-hero p { margin: 0; font-size: 13px; color: #dbeafe; max-width: 640px; }
.dic-hero-actions { display: flex; flex-wrap: wrap; gap: 10px; }

.dic-btn-primary, .dic-btn-ghost {
    display: inline-flex; align-items: center; gap: 8px; padding: 11px 18px;
    border-radius: 12px; font-size: 13.5px; font-weight: 800; text-decoration: none; border: 0; cursor: pointer;
}
.dic-btn-primary { background: #10b981; color: #ffffff; box-shadow: 0 8px 20px rgba(16, 185, 129, 0.35); }
.dic-btn-primary:hover { background: #059669; }
.dic-btn-ghost { background: rgba(255, 255, 255, 0.16); color: #ffffff; border: 1px solid rgba(255, 255, 255, 0.28); }

.dic-toast {
    display: flex; align-items: center; gap: 11px; padding: 12px 16px;
    border-radius: 14px; margin-bottom: 16px; border: 1px solid transparent;
}
.dic-toast.is-success { background: #ecfdf5; border-color: #a7f3d0; color: #065f46; }
.dic-toast.is-error { background: #fef2f2; border-color: #fecaca; color: #991b1b; }
.dic-toast i { font-size: 18px; }
.dic-toast strong { display: block; font-size: 12.5px; font-weight: 800; }
.dic-toast span { font-size: 13px; }

.dic-kpi-grid { display: grid; grid-template-columns: repeat(2, 1fr); gap: 11px; margin-bottom: 16px; }
@media (min-width: 768px) { .dic-kpi-grid { grid-template-columns: repeat(4, 1fr); } }
.dic-kpi {
    display: flex; align-items: center; gap: 12px;
    background: #ffffff; border: 1px solid #e2e8f0; border-radius: 15px; padding: 13px 15px;
    box-shadow: 0 4px 14px rgba(15, 23, 42, 0.03);
}
.dic-kpi-ico { width: 42px; height: 42px; border-radius: 12px; display: flex; align-items: center; justify-content: center; font-size: 17px; }
.dic-kpi-ico.blue { background: #eff6ff; color: #2563eb; }
.dic-kpi-ico.green { background: #ecfdf5; color: #059669; }
.dic-kpi-ico.amber { background: #fffbeb; color: #d97706; }
.dic-kpi-ico.violet { background: #f5f3ff; color: #7c3aed; }
.dic-kpi-label { display: block; font-size: 11.5px; font-weight: 700; color: #64748b; }
.dic-kpi-val { font-size: 20px; font-weight: 850; color: #0f172a; }

.dic-toolbar {
    display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 12px; margin-bottom: 14px;
}
.dic-pills { display: flex; flex-wrap: wrap; gap: 6px; }
.dic-pill {
    border: 1px solid #cbd5e1; background: #ffffff; color: #334155;
    padding: 6px 12px; border-radius: 999px; font-size: 12px; font-weight: 750; cursor: pointer;
}
.dic-pill.is-active { background: #1e3a8a; border-color: #1e3a8a; color: #ffffff; }

.dic-search { position: relative; min-width: 240px; flex: 0 1 300px; }
.dic-search i { position: absolute; left: 12px; top: 50%; transform: translateY(-50%); color: #64748b; font-size: 13px; }
.dic-search input {
    width: 100%; height: 39px; padding: 0 32px 0 35px; border: 1.5px solid #cbd5e1;
    border-radius: 11px; background: #ffffff; font-size: 13px; outline: none;
}
.dic-search input:focus { border-color: #2563eb; }
.dic-search button {
    position: absolute; right: 9px; top: 50%; transform: translateY(-50%);
    background: none; border: none; font-size: 18px; color: #64748b; cursor: pointer;
}

.dic-surface {
    background: #ffffff; border: 1px solid #e2e8f0; border-radius: 18px;
    box-shadow: 0 10px 28px rgba(15, 23, 42, 0.05); overflow: hidden;
}
.dic-table-wrap { display: none; overflow-x: auto; }
.dic-mobile-list { display: grid; grid-template-columns: 1fr; gap: 11px; padding: 13px; }
@media (min-width: 820px) {
    .dic-table-wrap { display: block; }
    .dic-mobile-list { display: none; }
}

.dic-table { width: 100%; border-collapse: collapse; }
.dic-table th {
    text-align: left; padding: 13px 15px; font-size: 11px; font-weight: 800;
    text-transform: uppercase; letter-spacing: .6px; color: #475569;
    background: #f8fafc; border-bottom: 1.5px solid #e2e8f0;
}
.dic-table td { padding: 13px 15px; border-bottom: 1px solid #f1f5f9; vertical-align: middle; }
.dic-table tbody tr:hover { background: #f8fafc; }
.dic-muted { color: #64748b; font-weight: 700; font-size: 12.5px; }

.dic-order { display: inline-flex; align-items: center; gap: 6px; }
.dic-grip { color: #94a3b8; cursor: grab; padding: 3px; }
.dic-pos {
    background: #eff6ff; color: #1d4ed8; font-weight: 850; font-size: 12px;
    padding: 3px 9px; border-radius: 8px;
}

.dic-cat-title-wrap { display: flex; align-items: center; gap: 11px; }
.dic-cat-swatch {
    width: 40px; height: 40px; border-radius: 11px; flex-shrink: 0;
    display: inline-flex; align-items: center; justify-content: center; font-size: 16px;
}
.dic-cat-name { font-size: 14px; font-weight: 800; color: #0f172a; }
.dic-cat-slug { font-size: 11.5px; color: #64748b; font-family: monospace; margin-top: 1px; }
.dic-desc { font-size: 12.5px; color: #475569; }

.dic-count-pill {
    display: inline-flex; align-items: center; gap: 5px; font-size: 12px; font-weight: 800;
    padding: 4px 10px; border-radius: 999px; background: #f1f5f9; color: #64748b;
}
.dic-count-pill.has-items { background: #eef2ff; color: #4338ca; }

.dic-status-btn {
    display: inline-flex; align-items: center; gap: 6px; padding: 6px 12px;
    border-radius: 999px; border: 1px solid transparent; font-size: 12px; font-weight: 800; cursor: pointer;
}
.dic-status-btn .dot { width: 7px; height: 7px; border-radius: 50%; }
.dic-status-btn.is-active { background: #ecfdf5; color: #065f46; border-color: #a7f3d0; }
.dic-status-btn.is-active .dot { background: #10b981; }
.dic-status-btn.is-inactive { background: #fef2f2; color: #991b1b; border-color: #fecaca; }
.dic-status-btn.is-inactive .dot { background: #ef4444; }

.dic-actions { display: inline-flex; align-items: center; justify-content: flex-end; gap: 7px; }
.dic-act {
    display: inline-flex; align-items: center; justify-content: center; gap: 5px;
    height: 35px; padding: 0 12px; border-radius: 10px; font-size: 12.5px; font-weight: 750;
    border: 1px solid #cbd5e1; background: #ffffff; color: #1e293b; text-decoration: none; cursor: pointer;
}
.dic-act.edit:hover { background: #eff6ff; border-color: #2563eb; color: #1d4ed8; }
.dic-act.del { background: #fef2f2; border-color: #fecaca; color: #dc2626; padding: 0 11px; }
.dic-act.del:hover { background: #fee2e2; }

.dic-m-card { border: 1px solid #e2e8f0; border-radius: 15px; padding: 13px; background: #ffffff; }
.dic-m-top { display: flex; align-items: flex-start; gap: 11px; }
.dic-m-body { flex: 1; min-width: 0; }
.dic-m-meta { display: flex; flex-wrap: wrap; gap: 6px; margin-top: 6px; }
.dic-m-desc { font-size: 12.5px; color: #475569; margin: 7px 0 0; }
.dic-m-foot {
    display: flex; align-items: center; justify-content: space-between; gap: 10px;
    margin-top: 11px; padding-top: 10px; border-top: 1px solid #f1f5f9;
}

.dic-empty, .dic-no-match { padding: 50px 20px; text-align: center; }
.dic-empty-ico {
    width: 66px; height: 66px; margin: 0 auto 14px; border-radius: 20px;
    background: #eff6ff; color: #2563eb; font-size: 28px;
    display: flex; align-items: center; justify-content: center;
}
.dic-empty h3 { font-size: 18px; font-weight: 850; margin-bottom: 6px; }
.dic-empty p, .dic-no-match p { font-size: 13px; color: #64748b; max-width: 440px; margin: 0 auto 18px; }
.dic-no-match i { font-size: 28px; color: #94a3b8; margin-bottom: 8px; }
.dic-pagination { padding: 14px 16px; border-top: 1px solid #f1f5f9; }
</style>

<script>
(function () {
    const searchInp = document.getElementById('catSearchInput');
    const clearBtn = document.getElementById('catSearchClear');
    const pills = document.querySelectorAll('#catFilterPills .dic-pill');
    const noMatch = document.getElementById('catNoMatch');
    let currentFilter = 'all';

    function runFilter() {
        const q = (searchInp ? searchInp.value : '').trim().toLowerCase();
        if (clearBtn) clearBtn.style.display = q ? 'block' : 'none';

        const rows = document.querySelectorAll('.dic-row');
        rows.forEach(row => {
            const hay = row.getAttribute('data-search') || '';
            const active = row.getAttribute('data-active') === '1';
            const icons = parseInt(row.getAttribute('data-icons') || '0', 10);

            let okFilter = true;
            if (currentFilter === 'active') okFilter = active;
            else if (currentFilter === 'inactive') okFilter = !active;
            else if (currentFilter === 'has-icons') okFilter = icons > 0;

            const okSearch = !q || hay.includes(q);
            row.style.display = (okFilter && okSearch) ? '' : 'none';
        });

        if (noMatch && rows.length > 0) {
            const anyShown = Array.from(rows).some(r => r.style.display !== 'none');
            noMatch.style.display = anyShown ? 'none' : 'block';
        }
    }

    searchInp?.addEventListener('input', runFilter);
    clearBtn?.addEventListener('click', function () {
        if (searchInp) searchInp.value = '';
        runFilter();
    });

    pills.forEach(p => {
        p.addEventListener('click', function () {
            pills.forEach(x => x.classList.remove('is-active'));
            this.classList.add('is-active');
            currentFilter = this.getAttribute('data-filter') || 'all';
            runFilter();
        });
    });

    @if($sortUrl)
    const tbody = document.getElementById('catSortableBody');
    const saveBtn = document.getElementById('saveCategoryOrderBtn');
    let dragging = null;

    if (tbody) {
        tbody.querySelectorAll('tr').forEach(tr => {
            tr.setAttribute('draggable', 'true');
            tr.addEventListener('dragstart', function () {
                dragging = this;
                this.style.opacity = '0.5';
            });
            tr.addEventListener('dragend', function () {
                this.style.opacity = '1';
                dragging = null;
            });
            tr.addEventListener('dragover', function (e) {
                e.preventDefault();
                if (!dragging || dragging === this) return;
                const rect = this.getBoundingClientRect();
                const after = (e.clientY - rect.top) > (rect.height / 2);
                tbody.insertBefore(dragging, after ? this.nextSibling : this);
                if (saveBtn) saveBtn.style.display = 'inline-flex';
            });
        });

        saveBtn?.addEventListener('click', function () {
            const ids = Array.from(tbody.querySelectorAll('tr')).map(tr => tr.getAttribute('data-id'));
            fetch('{{ $sortUrl }}', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': '{{ csrf_token() }}'
                },
                body: JSON.stringify({ order: ids, ids: ids })
            }).then(() => window.location.reload());
        });
    }
    @endif
})();
</script>
@endsection
