
@extends('admin.layouts.admin')

@section('title', 'Login Notice Management')

@section('content')

@php
    $totalNotices = $notices->total();
    $pageUnread = $notices->getCollection()->whereNull('read_at')->count();
    $pageRead = $notices->getCollection()->whereNotNull('read_at')->count();
@endphp

<style>
    .notice-page {
        --notice-primary: #315bea;
        --notice-text: #17243b;
        --notice-muted: #7b8799;
        --notice-border: #e9edf4;
        color: var(--notice-text);
    }

    .notice-page .page-heading {
        font-size: 23px;
        font-weight: 800;
        letter-spacing: -.6px;
        color: #18253d;
    }

    .notice-page .page-subtitle {
        font-size: 13px;
        color: var(--notice-muted);
    }

    .notice-page .notice-card {
        background: #fff;
        border: 1px solid var(--notice-border);
        border-radius: 16px;
        box-shadow: 0 5px 24px rgba(25, 45, 80, .045);
    }

    .notice-page .stat-card {
        padding: 19px;
        display: flex;
        align-items: center;
        gap: 14px;
        min-height: 105px;
        transition: transform .2s ease, box-shadow .2s ease;
    }

    .notice-page .stat-card:hover {
        transform: translateY(-3px);
        box-shadow: 0 10px 25px rgba(25, 45, 80, .08);
    }

    .notice-page .stat-icon {
        width: 48px;
        height: 48px;
        flex: 0 0 48px;
        display: flex;
        align-items: center;
        justify-content: center;
        border-radius: 14px;
        font-size: 19px;
    }

    .notice-page .stat-label {
        font-size: 12px;
        color: var(--notice-muted);
        margin-bottom: 5px;
    }

    .notice-page .stat-value {
        font-size: 25px;
        line-height: 1.1;
        font-weight: 800;
        color: #1b2941;
    }

    .notice-page .table-heading {
        padding: 20px;
        border-bottom: 1px solid var(--notice-border);
    }

    .notice-page .table-title {
        font-size: 15px;
        font-weight: 750;
        margin-bottom: 4px;
    }

    .notice-page .table-subtitle {
        color: var(--notice-muted);
        font-size: 12px;
    }

    .notice-page .notice-table {
        min-width: 850px;
        margin: 0;
    }

    .notice-page .notice-table thead th {
        background: #f8faff;
        color: #748198;
        font-size: 10px;
        font-weight: 800;
        letter-spacing: .65px;
        text-transform: uppercase;
        padding: 15px 13px;
        border-bottom: 1px solid var(--notice-border);
        white-space: nowrap;
    }

    .notice-page .notice-table tbody td {
        padding: 16px 13px;
        border-bottom: 1px solid #f0f2f6;
        vertical-align: middle;
    }

    .notice-page .notice-table tbody tr:last-child td {
        border-bottom: 0;
    }

    .notice-page .notice-table tbody tr {
        transition: background .15s ease;
    }

    .notice-page .notice-table tbody tr:hover {
        background: #fafcff;
    }

    .notice-page .notice-number {
        color: #9aa5b5;
        font-size: 12px;
        font-weight: 700;
    }

    .notice-page .notice-name {
        font-size: 13px;
        font-weight: 750;
        color: #26344c;
        max-width: 190px;
        overflow-wrap: anywhere;
    }

    .notice-page .notice-message {
        max-width: 270px;
        font-size: 12px;
        line-height: 1.6;
        color: #718096;
    }

    .notice-page .notice-id {
        display: block;
        font-size: 10px;
        color: #9aa5b5;
        margin-top: 4px;
    }

    .notice-page .notice-badge {
        display: inline-flex;
        align-items: center;
        gap: 6px;
        padding: 7px 11px;
        border-radius: 30px;
        font-size: 10px;
        font-weight: 800;
        white-space: nowrap;
    }

    .notice-page .badge-all {
        color: #2855c5;
        background: #edf3ff;
    }

    .notice-page .badge-user {
        color: #7544b7;
        background: #f4edff;
    }

    .notice-page .badge-read {
        color: #68778c;
        background: #eff2f6;
    }

    .notice-page .badge-unread {
        color: #16834d;
        background: #eaf8f0;
    }

    .notice-page .date-main {
        font-size: 12px;
        font-weight: 700;
        color: #526078;
        white-space: nowrap;
    }

    .notice-page .date-time {
        font-size: 10px;
        color: #9aa5b5;
        margin-top: 4px;
    }

    .notice-page .action-btn {
        width: 35px;
        height: 35px;
        padding: 0;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        border-radius: 10px;
        transition: all .2s ease;
    }

    .notice-page .action-btn:hover {
        transform: translateY(-2px);
    }

    .notice-page .search-box {
        max-width: 290px;
        width: 100%;
    }

    .notice-page .search-box .form-control,
    .notice-page .search-box .input-group-text {
        background: #f8faff;
        border-color: #e9edf4;
        font-size: 12px;
        min-height: 40px;
    }

    .notice-page .search-box .form-control:focus {
        box-shadow: none;
        border-color: #9aafff;
    }

    .notice-page .empty-state {
        text-align: center;
        padding: 65px 20px;
    }

    .notice-page .empty-icon {
        width: 72px;
        height: 72px;
        display: flex;
        align-items: center;
        justify-content: center;
        margin: 0 auto 17px;
        border-radius: 22px;
        background: #f1f5ff;
        color: #8095d8;
        font-size: 27px;
    }

    .notice-page .pagination {
        margin-bottom: 0;
    }

    .notice-page .pagination .page-link {
        border-radius: 8px;
        margin: 0 2px;
        font-size: 12px;
    }

    .notice-page .btn-create {
        border-radius: 10px;
        padding: 11px 17px;
        font-size: 12px;
        font-weight: 700;
        box-shadow: 0 5px 14px rgba(49, 91, 234, .17);
    }

    @media(max-width: 767px) {
        .notice-page .page-heading {
            font-size: 19px;
        }

        .notice-page .stat-card {
            padding: 13px;
            min-height: 88px;
            gap: 10px;
        }

        .notice-page .stat-icon {
            width: 39px;
            height: 39px;
            flex-basis: 39px;
            font-size: 15px;
        }

        .notice-page .stat-value {
            font-size: 21px;
        }

        .notice-page .table-heading {
            padding: 15px;
        }

        .notice-page .search-box {
            max-width: 100%;
        }
    }
</style>

<div class="container-fluid py-3 notice-page">

    {{-- HEADER --}}
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
        <div>
            <div class="d-flex align-items-center gap-2 mb-2">
                <span class="text-primary">
                    <i class="fas fa-bell"></i>
                </span>
                <span class="text-muted small fw-semibold">NOTIFICATION CENTER</span>
            </div>

            <h4 class="page-heading mb-1">Login Notice Management</h4>

            <p class="page-subtitle mb-0">
                Manage and publish announcements to your user dashboard.
            </p>
        </div>

        <a href="{{ route('admin.login-notice.create') }}"
           class="btn btn-primary btn-create">
            <i class="fas fa-plus me-2"></i>
            Create New Notice
        </a>
    </div>

    {{-- ALERTS --}}
    @if(session('success'))
        <div class="alert alert-success alert-dismissible fade show rounded-3 border-0 shadow-sm">
            <i class="fas fa-check-circle me-2"></i>
            {{ session('success') }}
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    @endif

    @if(session('info'))
        <div class="alert alert-info alert-dismissible fade show rounded-3 border-0 shadow-sm">
            <i class="fas fa-info-circle me-2"></i>
            {{ session('info') }}
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    @endif

    @if($errors->any())
        <div class="alert alert-danger alert-dismissible fade show rounded-3 border-0 shadow-sm">
            <i class="fas fa-exclamation-circle me-2"></i>
            {{ $errors->first() }}
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    @endif

    {{-- STATISTICS --}}
    <div class="row g-3 mb-4">

        <div class="col-6 col-xl-4">
            <div class="notice-card stat-card">
                <div class="stat-icon" style="background:#edf3ff;color:#315bea;">
                    <i class="fas fa-layer-group"></i>
                </div>
                <div>
                    <div class="stat-label">Total Notice Records</div>
                    <div class="stat-value">{{ number_format($totalNotices) }}</div>
                </div>
            </div>
        </div>

        <div class="col-6 col-xl-4">
            <div class="notice-card stat-card">
                <div class="stat-icon" style="background:#eaf8f0;color:#16834d;">
                    <i class="fas fa-envelope-open-text"></i>
                </div>
                <div>
                    <div class="stat-label">Unread (Current Page)</div>
                    <div class="stat-value">{{ number_format($pageUnread) }}</div>
                </div>
            </div>
        </div>

        <div class="col-12 col-xl-4">
            <div class="notice-card stat-card">
                <div class="stat-icon" style="background:#f2edff;color:#7544b7;">
                    <i class="fas fa-check-double"></i>
                </div>
                <div>
                    <div class="stat-label">Read (Current Page)</div>
                    <div class="stat-value">{{ number_format($pageRead) }}</div>
                </div>
            </div>
        </div>

    </div>

    {{-- NOTICE TABLE --}}
    <div class="notice-card overflow-hidden">

        <div class="table-heading d-flex flex-wrap justify-content-between align-items-center gap-3">

            <div>
                <h6 class="table-title">
                    <i class="fas fa-list-ul text-primary me-2"></i>
                    Published Notices
                </h6>
                <p class="table-subtitle mb-0">
                    Review, search and manage your published notifications.
                </p>
            </div>

            <div class="search-box">
                <div class="input-group">
                    <span class="input-group-text border-end-0">
                        <i class="fas fa-search text-muted"></i>
                    </span>
                    <input type="search"
                           id="noticeSearch"
                           class="form-control border-start-0"
                           placeholder="Search title, message or ID..."
                           autocomplete="off">
                </div>
            </div>

        </div>

        @if($notices->count())

            <div class="table-responsive">
                <table class="table notice-table align-middle">

                    <thead>
                        <tr>
                            <th class="ps-3" style="width:55px;">#</th>
                            <th>Notice Information</th>
                            <th>Message Preview</th>
                            <th>Audience</th>
                            <th>Read Status</th>
                            <th>Published Date</th>
                            <th class="text-end pe-3">Actions</th>
                        </tr>
                    </thead>

                    <tbody id="noticeTableBody">

                    @foreach($notices as $notice)

                        @php
                            $rowNumber = ($notices->firstItem() ?? 1) + $loop->index;

                            $meta = is_array($notice->data) ? $notice->data : [];
                            $audience = $meta['audience'] ?? null;

                            $isAllUsers = $audience === 'all' || !$notice->user_id;
                        @endphp

                        <tr class="notice-row">

                            <td class="ps-3">
                                <span class="notice-number">{{ $rowNumber }}</span>
                            </td>

                            <td>
                                <div class="notice-name">
                                    {{ $notice->title }}
                                </div>
                                <span class="notice-id">
                                    Notice ID: #{{ $notice->id }}
                                </span>
                            </td>

                            <td>
                                <div class="notice-message">
                                    {{ \Illuminate\Support\Str::limit($notice->body, 95) }}
                                </div>
                            </td>

                            <td>
                                @if($isAllUsers)
                                    <span class="notice-badge badge-all">
                                        <i class="fas fa-users"></i>
                                        All Users
                                    </span>
                                @else
                                    <span class="notice-badge badge-user">
                                        <i class="fas fa-user"></i>
                                        User #{{ $notice->user_id }}
                                    </span>
                                @endif
                            </td>

                            <td>
                                @if($notice->read_at)
                                    <span class="notice-badge badge-read">
                                        <i class="fas fa-check-double"></i>
                                        Read
                                    </span>
                                @else
                                    <span class="notice-badge badge-unread">
                                        <i class="fas fa-envelope"></i>
                                        Unread
                                    </span>
                                @endif
                            </td>

                            <td>
                                <div class="date-main">
                                    {{ optional($notice->created_at)->format('d M Y') ?? '—' }}
                                </div>
                                <div class="date-time">
                                    {{ optional($notice->created_at)->format('h:i A') }}
                                </div>
                            </td>

                            <td class="text-end pe-3 text-nowrap">

                                @if(\Illuminate\Support\Facades\Route::has('admin.login-notice.edit'))
                                    <a href="{{ route('admin.login-notice.edit', $notice->id) }}"
                                       class="btn btn-outline-primary action-btn me-1"
                                       title="Edit Notice">
                                        <i class="fas fa-pen"></i>
                                    </a>
                                @endif

                                <form action="{{ route('admin.login-notice.destroy', $notice->id) }}"
                                      method="POST"
                                      class="d-inline"
                                      onsubmit="return confirm('Are you sure you want to delete this notice? This action cannot be undone.');">
                                    @csrf
                                    @method('DELETE')

                                    <button type="submit"
                                            class="btn btn-outline-danger action-btn"
                                            title="Delete Notice">
                                        <i class="fas fa-trash-alt"></i>
                                    </button>
                                </form>

                            </td>

                        </tr>

                    @endforeach

                    </tbody>

                    <tbody id="noticeEmptySearch" style="display:none;">
                        <tr>
                            <td colspan="7" class="text-center py-5 text-muted">
                                <i class="fas fa-search fa-2x mb-2 d-block opacity-50"></i>
                                No matching notices found.
                            </td>
                        </tr>
                    </tbody>

                </table>
            </div>

            {{-- PAGINATION --}}
            @if($notices->hasPages())
                <div class="d-flex flex-wrap justify-content-between align-items-center gap-3 p-3 border-top">

                    <div class="text-muted small">
                        Showing
                        <strong>{{ $notices->firstItem() }}</strong>
                        to
                        <strong>{{ $notices->lastItem() }}</strong>
                        of
                        <strong>{{ number_format($totalNotices) }}</strong>
                        records
                    </div>

                    <div>
                        {{ $notices->links() }}
                    </div>

                </div>
            @endif

        @else

            {{-- EMPTY STATE --}}
            <div class="empty-state">

                <div class="empty-icon">
                    <i class="far fa-bell-slash"></i>
                </div>

                <h5 class="fw-bold mb-2">No Login Notices Yet</h5>

                <p class="text-muted small mb-4">
                    You haven't published any login notices.
                    Create your first notice to communicate with users.
                </p>

                <a href="{{ route('admin.login-notice.create') }}"
                   class="btn btn-primary btn-create">
                    <i class="fas fa-plus me-2"></i>
                    Create Your First Notice
                </a>

            </div>

        @endif

    </div>

    <div class="text-center mt-3">
        <small class="text-muted">
            <i class="fas fa-shield-alt me-1"></i>
            Mubarak Telecom • Admin Notification Center
        </small>
    </div>

</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    const searchInput = document.getElementById('noticeSearch');
    const tableBody = document.getElementById('noticeTableBody');
    const emptySearch = document.getElementById('noticeEmptySearch');

    if (!searchInput || !tableBody) return;

    searchInput.addEventListener('input', function () {
        const query = this.value.toLowerCase().trim();
        const rows = tableBody.querySelectorAll('.notice-row');
        let visibleCount = 0;

        rows.forEach(function (row) {
            const matched = row.innerText.toLowerCase().includes(query);
            row.style.display = matched ? '' : 'none';

            if (matched) visibleCount++;
        });

        if (emptySearch) {
            emptySearch.style.display = visibleCount === 0 ? '' : 'none';
        }
    });
});
</script>

@endsection
