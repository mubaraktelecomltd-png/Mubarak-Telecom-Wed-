@extends('admin.layouts.admin')

@section('title', 'All Pending Requests')

@push('styles')
<style>
    :root {
        --pr-primary: #2563eb;
        --pr-ink: #172033;
        --pr-muted: #64748b;
        --pr-border: #e8edf4;
        --pr-surface: #ffffff;
        --pr-bg: #f5f7fb;
        --pr-radius: 18px;
    }

    .pending-page { color: var(--pr-ink); }
    .pending-page .pending-hero {
        position: relative; overflow: hidden;
        display: flex; justify-content: space-between; align-items: center;
        flex-wrap: wrap; gap: 18px;
        padding: 24px; border-radius: 22px;
        color: #fff;
        background: linear-gradient(125deg, #10243f 0%, #0f766e 100%);
        box-shadow: 0 14px 34px rgba(15, 40, 65, .16);
    }
    .pending-page .pending-hero:after {
        content: ""; position: absolute; width: 230px; height: 230px;
        right: -75px; top: -120px; border-radius: 50%;
        background: rgba(255,255,255,.08); pointer-events: none;
    }
    .pending-page .hero-content, .pending-page .hero-tools { position: relative; z-index: 1; }
    .pending-page .hero-title { font-size: 1.25rem; font-weight: 800; letter-spacing: -.02em; }
    .pending-page .hero-description { max-width: 760px; color: rgba(255,255,255,.78); font-size: .84rem; line-height: 1.65; }
    .pending-page .hero-total {
        display: inline-flex; align-items: center; gap: 8px;
        padding: 10px 14px; border-radius: 12px;
        background: rgba(3, 12, 25, .25); font-size: .85rem;
    }
    .pending-page .panel, .pending-page .stat-card {
        background: var(--pr-surface); border: 1px solid var(--pr-border);
        border-radius: var(--pr-radius); box-shadow: 0 5px 20px rgba(25, 45, 75, .045);
    }
    .pending-page .stat-card { height: 100%; padding: 16px; }
    .pending-page .stat-label { color: var(--pr-muted); font-size: .78rem; font-weight: 700; }
    .pending-page .stat-value { margin-top: 5px; font-size: 1.55rem; line-height: 1.1; font-weight: 850; }
    .pending-page .stat-icon {
        display: grid; place-items: center; width: 38px; height: 38px;
        border-radius: 12px; background: #eff6ff; color: #2563eb;
    }
    .pending-page .category-nav {
        display: flex; flex-wrap: wrap; gap: 8px;
    }
    .pending-page .cat-pill {
        display: inline-flex; align-items: center; gap: 6px;
        padding: 8px 12px; border: 1px solid #e2e8f0; border-radius: 999px;
        background: #fff; color: #475569; text-decoration: none;
        font-size: .77rem; font-weight: 750; white-space: nowrap;
        transition: .18s ease;
    }
    .pending-page .cat-pill:hover { border-color: #93c5fd; color: #1d4ed8; background: #eff6ff; }
    .pending-page .cat-pill.active { background: #172b4d; border-color: #172b4d; color: #fff; }
    .pending-page .cat-count { opacity: .72; font-variant-numeric: tabular-nums; }
    .pending-page .filter-grid {
        display: grid; grid-template-columns: minmax(190px, 1fr) minmax(140px, 180px) auto;
        gap: 9px; width: min(100%, 560px);
    }
    .pending-page .form-control, .pending-page .form-select { min-height: 39px; border-color: #dce4ee; border-radius: 10px; }
    .pending-page .form-control:focus, .pending-page .form-select:focus {
        border-color: #93c5fd; box-shadow: 0 0 0 3px rgba(59,130,246,.12);
    }
    .pending-page .bulk-panel {
        display: flex; justify-content: space-between; align-items: center;
        flex-wrap: wrap; gap: 12px; padding: 14px 16px;
    }
    .pending-page .bulk-controls { display: flex; align-items: center; flex-wrap: wrap; gap: 9px; }
    .pending-page .selected-count { color: #1d4ed8; font-weight: 850; }
    .pending-page .table-panel { overflow: hidden; }
    .pending-page .table-scroll { overflow-x: auto; -webkit-overflow-scrolling: touch; }
    .pending-page .request-table { min-width: 1080px; margin: 0; }
    .pending-page .request-table thead th {
        padding: 14px 12px; color: #64748b; background: #f8fafc;
        border-bottom: 1px solid var(--pr-border); font-size: .72rem;
        font-weight: 800; text-transform: uppercase; letter-spacing: .035em; white-space: nowrap;
    }
    .pending-page .request-table tbody td { padding: 13px 12px; border-color: #eef2f7; font-size: .82rem; }
    .pending-page .request-table tbody tr:hover { background: #fafcff; }
    .pending-page .badge-cat { display: inline-flex; padding: 5px 9px; border-radius: 999px; font-size: .68rem; font-weight: 850; }
    .pending-page .copy-btn {
        border: 0; background: #eff4fa; color: #475569; border-radius: 7px;
        padding: 3px 7px; font-size: .7rem;
    }
    .pending-page .copy-btn:hover { background: #dbeafe; color: #1d4ed8; }
    .pending-page .mono { font-variant-numeric: tabular-nums; }
    .pending-page .request-actions { display: flex; justify-content: flex-end; gap: 6px; }
    .pending-page .request-actions .btn { min-width: 74px; border-radius: 8px; font-size: .74rem; font-weight: 750; }
    .pending-page .empty-state { padding: 48px 15px !important; text-align: center; color: #64748b; }
    .pending-page .payment-number { display: flex; justify-content: space-between; align-items: center; gap: 12px; padding: 11px 13px; border: 1px solid var(--pr-border); border-radius: 12px; }
    .pending-page .modal { display: none; position: fixed; inset: 0; z-index: 2055; overflow-x: hidden; overflow-y: auto; outline: 0; }
    .pending-page .modal.show { display: block; }
    .pending-page .modal-dialog { position: relative; width: auto; max-width: 520px; margin: 1.75rem auto; pointer-events: none; }
    .pending-page .modal-content { position: relative; display: flex; flex-direction: column; width: 100%; pointer-events: auto; background: #fff; border: 0; border-radius: 18px; box-shadow: 0 24px 70px rgba(0,0,0,.24); outline: 0; }
    .pending-page .modal-backdrop-custom { display: none; position: fixed; inset: 0; z-index: 2050; background: rgba(15,23,42,.58); backdrop-filter: blur(3px); }
    .pending-page .modal-backdrop-custom.show { display: block; }
    .pending-page .modal-header, .pending-page .modal-footer { padding: 16px 20px; border-color: #edf1f6; }
    .pending-page .modal-body { padding: 20px; }
    .pending-page .modal-title { font-size: 1.05rem; font-weight: 850; }
    body.pending-modal-open { overflow: hidden; }
    @media (max-width: 767.98px) {
        .pending-page .pending-hero { padding: 19px; border-radius: 17px; }
        .pending-page .hero-title { font-size: 1.08rem; }
        .pending-page .hero-description { font-size: .78rem; }
        .pending-page .stat-card { padding: 13px; border-radius: 14px; }
        .pending-page .stat-value { font-size: 1.35rem; }
        .pending-page .filter-panel-inner { padding: 14px !important; }
        .pending-page .category-nav { flex-wrap: nowrap; overflow-x: auto; padding: 2px 1px 9px; margin-bottom: 12px; scrollbar-width: thin; }
        .pending-page .cat-pill { flex: 0 0 auto; }
        .pending-page .filter-grid { grid-template-columns: 1fr 1fr; width: 100%; }
        .pending-page .filter-grid input { grid-column: 1 / -1; }
        .pending-page .filter-grid button { grid-column: 1 / -1; }
        .pending-page .bulk-panel { align-items: stretch; }
        .pending-page .bulk-controls { display: grid; grid-template-columns: 1fr 1fr; width: 100%; }
        .pending-page .bulk-controls .bulk-action-select,
        .pending-page .bulk-controls .bulk-reason,
        .pending-page .bulk-controls .bulk-apply { grid-column: 1 / -1; width: 100% !important; }
        .pending-page .bulk-controls .form-check { padding: 5px 0; }
        .pending-page .bulk-meta { width: 100%; }
        .pending-page .table-scroll { border-top: 1px solid var(--pr-border); }
        .pending-page .request-table { min-width: 1060px; }
        .pending-page .modal-dialog { margin: 12px; min-height: calc(100% - 24px); display: flex; align-items: center; }
        .pending-page .modal-content { border-radius: 16px; }
    }
</style>
@endpush

@section('content')
@php
    $category = strtolower((string) ($category ?? request('category', 'all')));
    $statusFilter = strtolower((string) ($statusFilter ?? request('status', 'pending')));
    $search = (string) ($search ?? request('search', ''));
    $items = collect($items ?? []);
    $counts = $counts ?? [];
    $personalNumbers = collect($personalNumbers ?? []);

    $menuMap = [
        'all' => 'All Pending Requests',
        'drive' => 'Drive Offer Requests',
        'recharge' => 'Flexiload Requests',
        'regular' => 'Regular Pack Requests',
        'internet' => 'Internet Pack Requests',
        'voice' => 'Voice Pack Requests',
        'sms' => 'SMS Pack Requests',
        'bill' => 'Bill Payment Requests',
        'mfs' => 'Mobile Banking Requests',
        'add_money' => 'Add Money Requests',
        'registration' => 'Registration Requests',
    ];

    $routeMap = [
        'all' => 'admin.pending.all',
        'drive' => 'admin.pending.drive',
        'recharge' => 'admin.pending.flexiload',
        'internet' => 'admin.pending.internet',
        'voice' => 'admin.pending.voice',
        'sms' => 'admin.pending.sms',
        'bill' => 'admin.pending.paybill',
        'registration' => 'admin.pending.registrations',
        'regular' => 'admin.pending.regular',
        'mfs' => 'admin.pending.mfs',
        'add_money' => 'admin.pending.add-money',
    ];

    $pageHeading = $menuMap[$category] ?? 'All Pending Requests';
    $totalAmount = $items->sum(fn ($r) => (float) ($r['amount'] ?? 0));
    $resolveUrl = function (string $routeName, array $params = []) {
        return \Illuminate\Support\Facades\Route::has($routeName)
            ? route($routeName, $params)
            : url('/admin/pending-requests' . (!empty($params) ? '?' . http_build_query($params) : ''));
    };
@endphp

<div class="pending-page">
    <section class="pending-hero mb-3">
        <div class="hero-content">
            <div class="d-flex align-items-center gap-2 flex-wrap mb-2">
                <h4 class="hero-title mb-0">{{ $pageHeading }}</h4>
                <span class="badge rounded-pill bg-warning text-dark">Pending Only</span>
                <span class="badge rounded-pill bg-light text-dark mono">{{ $items->count() }} টি</span>
            </div>
            <div class="hero-description">
                মোবাইল রিচার্জ, ড্রাইভ ও রেগুলার অফার, মোবাইল ব্যাংকিং, অ্যাড মানি ও অন্যান্য পেন্ডিং রিকোয়েস্ট এক জায়গায় পরিচালনা করুন।
            </div>
        </div>
        <div class="hero-tools d-flex align-items-center flex-wrap gap-2">
            <div class="hero-total">মোট অ্যামাউন্ট <strong class="text-warning mono">৳{{ number_format($totalAmount, 2) }}</strong></div>
            <a href="{{ url()->full() }}" class="btn btn-sm btn-light fw-bold rounded-pill px-3">
                <i class="fa-solid fa-rotate-right me-1"></i> Refresh
            </a>
        </div>
    </section>

    <div class="row g-2 g-md-3 mb-3">
        <div class="col-6 col-md-2"><div class="stat-card"><div class="d-flex justify-content-between align-items-center"><div class="stat-label">Total Pending</div><span class="stat-icon"><i class="fa-solid fa-layer-group"></i></span></div><div class="stat-value text-primary mono">{{ $counts['all'] ?? $items->count() }}</div></div></div>
        <div class="col-6 col-md-2"><div class="stat-card"><div class="d-flex justify-content-between align-items-center"><div class="stat-label">Flexiload</div><span class="stat-icon"><i class="fa-solid fa-mobile-screen"></i></span></div><div class="stat-value mono">{{ $counts['recharge'] ?? 0 }}</div></div></div>
        <div class="col-6 col-md-2"><div class="stat-card"><div class="d-flex justify-content-between align-items-center"><div class="stat-label">Drive Offer</div><span class="stat-icon text-success"><i class="fa-solid fa-bolt"></i></span></div><div class="stat-value text-success mono">{{ $counts['drive'] ?? 0 }}</div></div></div>
        <div class="col-6 col-md-2"><div class="stat-card"><div class="d-flex justify-content-between align-items-center"><div class="stat-label">Regular</div><span class="stat-icon text-info"><i class="fa-solid fa-box"></i></span></div><div class="stat-value text-info mono">{{ $counts['regular'] ?? 0 }}</div></div></div>
        <div class="col-6 col-md-2"><div class="stat-card"><div class="d-flex justify-content-between align-items-center"><div class="stat-label">Add Money</div><span class="stat-icon text-warning"><i class="fa-solid fa-wallet"></i></span></div><div class="stat-value text-warning mono">{{ $counts['add_money'] ?? 0 }}</div></div></div>
        <div class="col-6 col-md-2"><div class="stat-card"><div class="d-flex justify-content-between align-items-center"><div class="stat-label">Registration</div><span class="stat-icon text-danger"><i class="fa-solid fa-user-plus"></i></span></div><div class="stat-value text-danger mono">{{ $counts['registration'] ?? 0 }}</div></div></div>
    </div>

    <section class="panel filter-panel mb-3">
        <div class="filter-panel-inner p-3">
            <nav class="category-nav" aria-label="Request categories">
                @foreach($menuMap as $key => $label)
                    @php
                        $targetUrl = $resolveUrl($routeMap[$key] ?? 'admin.pending.all', $key === 'all' ? [] : ['category' => $key]);
                        $cnt = $counts[$key] ?? null;
                    @endphp
                    <a href="{{ $targetUrl }}" class="cat-pill {{ $category === $key ? 'active' : '' }}">
                        {{ $label }} @if(!is_null($cnt))<span class="cat-count">({{ $cnt }})</span>@endif
                    </a>
                @endforeach
            </nav>
            <form method="GET" action="{{ $resolveUrl('admin.pending.all') }}" class="filter-grid">
                <input type="hidden" name="category" value="{{ $category }}">
                <input type="search" name="search" value="{{ $search }}" class="form-control form-control-sm" placeholder="নম্বর, TrxID বা ইউজার খুঁজুন...">
                <select name="status" class="form-select form-select-sm">
                    <option value="pending" {{ $statusFilter === 'pending' ? 'selected' : '' }}>Pending</option>
                    <option value="processing" {{ $statusFilter === 'processing' ? 'selected' : '' }}>Processing</option>
                    <option value="pending_approval" {{ $statusFilter === 'pending_approval' ? 'selected' : '' }}>Approval</option>
                    <option value="all_pending" {{ $statusFilter === 'all_pending' ? 'selected' : '' }}>All Active</option>
                </select>
                <button type="submit" class="btn btn-primary btn-sm fw-bold rounded-3 px-4"> <i class="fa-solid fa-filter me-1"></i> Filter</button>
            </form>
        </div>
    </section>

    <form method="POST" action="{{ $resolveUrl('admin.pending.bulk-action') }}" id="bulkActionForm">
        @csrf
        <section class="panel bulk-panel mb-3">
            <div class="bulk-controls">
                <span class="small fw-bold text-muted">Selected: <span id="selectedCount" class="selected-count mono">0</span></span>
                <select name="action" id="bulkActionSelect" class="form-select form-select-sm bulk-action-select" style="width:190px" required>
                    <option value="">Bulk Action নির্বাচন</option>
                    <option value="approve">Approve Selected</option>
                    <option value="reject">Reject & Refund Selected</option>
                </select>
                <input type="text" name="reason" class="form-control form-control-sm bulk-reason" style="width:230px" placeholder="Reject করার কারণ (ঐচ্ছিক)">
                <div class="form-check small mb-0">
                    <input class="form-check-input" type="checkbox" name="refund" value="1" id="bulkRefundCheck" checked>
                    <label class="form-check-label fw-bold" for="bulkRefundCheck">Auto-Refund</label>
                </div>
                <button type="submit" class="btn btn-sm btn-dark fw-bold rounded-3 px-3 bulk-apply" onclick="return confirmBulkAction()">Apply Action</button>
            </div>
            <div class="bulk-meta small text-muted"><i class="fa-solid fa-shield-halved text-success me-1"></i> নিরাপদে যাচাই করে অ্যাকশন প্রয়োগ করুন।</div>
        </section>

        <section class="panel table-panel">
            <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 px-3 py-3">
                <div><div class="fw-bold">Request List</div><div class="small text-muted">মোট {{ $items->count() }} টি রিকোয়েস্ট</div></div>
                <div class="small text-muted"><i class="fa-solid fa-arrows-left-right me-1"></i> মোবাইলে টেবিল দেখতে পাশে Swipe করুন</div>
            </div>
            <div class="table-scroll">
                <table class="table table-hover align-middle request-table">
                    <thead>
                        <tr>
                            <th style="width:42px"><input type="checkbox" class="form-check-input" id="selectAllRows" aria-label="Select all requests"></th>
                            <th>ID / Ref</th><th>Category & Service</th><th>User</th><th>Number / Target</th><th>Amount</th><th>Status</th><th>Time</th><th class="text-end">Action</th>
                        </tr>
                    </thead>
                    <tbody>
                    @forelse($items as $row)
                        @php
                            $cat = $row['category'] ?? 'recharge';
                            $badgeClass = match ($cat) {
                                'drive' => 'bg-success text-white',
                                'regular' => 'bg-info text-dark',
                                'recharge' => 'bg-primary text-white',
                                'add_money' => 'bg-warning text-dark',
                                'registration' => 'bg-danger text-white',
                                'mfs' => 'bg-dark text-white',
                                default => 'bg-secondary text-white',
                            };
                        @endphp
                        <tr>
                            <td><input type="checkbox" class="form-check-input row-checkbox" name="selected[]" value="{{ $row['key'] }}"></td>
                            <td class="mono"><div class="fw-bold">#{{ $row['id'] }}</div><div class="small text-muted">{{ $row['ref_code'] }}</div></td>
                            <td><span class="badge-cat {{ $badgeClass }}">{{ $row['category_label'] }}</span><div class="small fw-bold mt-1">{{ $row['service_label'] }} <span class="text-muted fw-normal">({{ $row['type_label'] }})</span></div></td>
                            <td><div class="fw-bold">{{ $row['user_name'] }}</div><div class="small text-muted mono">{{ $row['user_phone'] }}</div></td>
                            <td><div class="fw-bold mono text-nowrap">{{ $row['target'] }} <button type="button" class="copy-btn" onclick="copyTextValue(@js($row['target']))" aria-label="Copy target"><i class="fa-regular fa-copy"></i></button></div>@if(!empty($row['sub_target']))<div class="small text-muted">{{ $row['sub_target'] }}</div>@endif</td>
                            <td class="mono"><div class="fw-bold text-primary text-nowrap">৳{{ number_format((float) ($row['amount'] ?? 0), 2) }}</div>@if((float) ($row['extra_amount'] ?? 0) > 0)<div class="small text-success">+৳{{ number_format((float) $row['extra_amount'], 2) }}</div>@endif</td>
                            <td><span class="badge rounded-pill bg-warning-subtle text-warning-emphasis border border-warning-subtle">{{ $row['status'] }}</span></td>
                            <td class="small text-muted text-nowrap">{{ !empty($row['created_at']) ? \Carbon\Carbon::parse($row['created_at'])->diffForHumans() : '-' }}</td>
                            <td><div class="request-actions"><button type="button" class="btn btn-success btn-sm" onclick='openApproveModal(@json($row))'>Approve</button><button type="button" class="btn btn-outline-danger btn-sm" onclick='openRejectModal(@json($row))'>Reject</button></div></td>
                        </tr>
                    @empty
                        <tr><td colspan="9" class="empty-state"><div class="mb-2"><i class="fa-regular fa-folder-open fa-2x"></i></div><div class="fw-bold">কোনো পেন্ডিং রিকোয়েস্ট পাওয়া যায়নি</div><div class="small mt-1">অন্য ক্যাটাগরি বা Filter দিয়ে আবার চেষ্টা করুন।</div></td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
        </section>
    </form>

    @if($personalNumbers->isNotEmpty())
        <section class="panel mt-3 p-3">
            <div class="fw-bold mb-3"><i class="fa-solid fa-building-columns text-primary me-2"></i>Active Personal Payment Numbers</div>
            <div class="row g-2">
                @foreach($personalNumbers as $pn)
                    <div class="col-12 col-md-4"><div class="payment-number small"><div><strong>{{ $pn->provider }}</strong><div class="text-muted mono">{{ $pn->number }}</div></div><strong class="text-primary mono">৳{{ number_format((float) $pn->balance, 0) }}</strong></div></div>
                @endforeach
            </div>
        </section>
    @endif

    <div class="modal-backdrop-custom" id="pendingModalBackdrop"></div>
    <div class="modal" id="approveModal" tabindex="-1" aria-hidden="true" role="dialog" aria-modal="true">
        <div class="modal-dialog"><form method="POST" action="{{ $resolveUrl('admin.pending.approve') }}" class="modal-content">
            @csrf
            <input type="hidden" name="category" id="appCategory"><input type="hidden" name="id" id="appId">
            <div class="modal-header"><h5 class="modal-title text-success"><i class="fa-solid fa-circle-check me-2"></i>Approve Request</h5><button type="button" class="btn-close" data-pending-close aria-label="Close"></button></div>
            <div class="modal-body"><div class="alert alert-light border small rounded-3 mb-3" id="appSummary"></div>
                <div class="mb-3"><label class="form-label fw-bold">TrxID / Provider Reference</label><input type="text" name="reference" class="form-control" placeholder="Optional"></div>
                <div><label class="form-label fw-bold">Admin Note</label><input type="text" name="note" class="form-control" placeholder="Optional"></div>
            </div>
            <div class="modal-footer"><button type="button" class="btn btn-light" data-pending-close>Close</button><button type="submit" class="btn btn-success fw-bold">Confirm Approve</button></div>
        </form></div>
    </div>

    <div class="modal" id="rejectModal" tabindex="-1" aria-hidden="true" role="dialog" aria-modal="true">
        <div class="modal-dialog"><form method="POST" action="{{ $resolveUrl('admin.pending.reject') }}" class="modal-content">
            @csrf
            <input type="hidden" name="category" id="rejCategory"><input type="hidden" name="id" id="rejId">
            <div class="modal-header"><h5 class="modal-title text-danger"><i class="fa-solid fa-circle-xmark me-2"></i>Reject Request</h5><button type="button" class="btn-close" data-pending-close aria-label="Close"></button></div>
            <div class="modal-body"><div class="alert alert-light border small rounded-3 mb-3" id="rejSummary"></div>
                <div class="mb-3"><label class="form-label fw-bold">Reason</label><input type="text" name="reason" class="form-control" value="Rejected by admin" required></div>
                <div class="form-check"><input class="form-check-input" type="checkbox" name="refund" value="1" id="rejRefund" checked><label class="form-check-label fw-bold" for="rejRefund">Auto-refund balance (যেখানে প্রযোজ্য)</label></div>
            </div>
            <div class="modal-footer"><button type="button" class="btn btn-light" data-pending-close>Close</button><button type="submit" class="btn btn-danger fw-bold">Confirm Reject</button></div>
        </form></div>
    </div>
</div>
@endsection

@push('scripts')
<script>
(function () {
    const page = document.querySelector('.pending-page');
    if (!page) return;

    function updateSelectedCount() {
        const count = page.querySelectorAll('.row-checkbox:checked').length;
        const el = document.getElementById('selectedCount');
        if (el) el.textContent = count;
    }

    const selectAll = document.getElementById('selectAllRows');
    if (selectAll) {
        selectAll.addEventListener('change', function () {
            page.querySelectorAll('.row-checkbox').forEach(cb => cb.checked = this.checked);
            updateSelectedCount();
        });
    }
    page.querySelectorAll('.row-checkbox').forEach(cb => cb.addEventListener('change', updateSelectedCount));

    window.confirmBulkAction = function () {
        const count = page.querySelectorAll('.row-checkbox:checked').length;
        const action = document.getElementById('bulkActionSelect')?.value || '';
        if (!count) { alert('অনুগ্রহ করে অন্তত একটি রিকোয়েস্ট সিলেক্ট করুন।'); return false; }
        if (!action) { alert('অনুগ্রহ করে Bulk Action নির্বাচন করুন।'); return false; }
        return confirm(`${count}টি রিকোয়েস্টে "${action.toUpperCase()}" অ্যাকশন প্রয়োগ করবেন?`);
    };

    window.copyTextValue = function (value) {
        if (!value) return;
        if (navigator.clipboard && window.isSecureContext) {
            navigator.clipboard.writeText(value).then(() => {
                const old = document.activeElement;
            }).catch(() => fallbackCopy(value));
        } else fallbackCopy(value);
    };

    function fallbackCopy(value) {
        const input = document.createElement('textarea');
        input.value = value; input.style.position = 'fixed'; input.style.opacity = '0';
        document.body.appendChild(input); input.select();
        try { document.execCommand('copy'); } catch (e) {}
        input.remove();
    }

    const backdrop = document.getElementById('pendingModalBackdrop');
    let activeModal = null;
    function showModal(id) {
        closeModal();
        const modal = document.getElementById(id);
        if (!modal) return;
        activeModal = modal;
        modal.classList.add('show');
        modal.setAttribute('aria-hidden', 'false');
        backdrop?.classList.add('show');
        document.body.classList.add('pending-modal-open');
    }
    function closeModal() {
        if (activeModal) {
            activeModal.classList.remove('show');
            activeModal.setAttribute('aria-hidden', 'true');
            activeModal = null;
        }
        backdrop?.classList.remove('show');
        document.body.classList.remove('pending-modal-open');
    }

    window.openApproveModal = function (row) {
        document.getElementById('appCategory').value = row.category || '';
        document.getElementById('appId').value = row.id || '';
        document.getElementById('appSummary').textContent =
            `${row.category_label || ''} #${row.id || ''} — ${row.target || ''} (৳${row.amount || 0})`;
        showModal('approveModal');
    };

    window.openRejectModal = function (row) {
        document.getElementById('rejCategory').value = row.category || '';
        document.getElementById('rejId').value = row.id || '';
        document.getElementById('rejSummary').textContent =
            `${row.category_label || ''} #${row.id || ''} — ${row.target || ''} (৳${row.amount || 0})`;
        showModal('rejectModal');
    };

    page.querySelectorAll('[data-pending-close]').forEach(button => button.addEventListener('click', closeModal));
    backdrop?.addEventListener('click', closeModal);
    document.addEventListener('keydown', event => { if (event.key === 'Escape') closeModal(); });
})();
</script>
@endpush
