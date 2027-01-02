
@extends('admin.layouts.admin')

@section('title', 'Create Login Notice')

@section('content')
@php
    $cancelUrl = \Illuminate\Support\Facades\Route::has('admin.login-notice.index')
        ? route('admin.login-notice.index')
        : url('/admin/login-notice');

    $oldAudience = old('audience', 'all');
@endphp

<style>
    .notice-create {
        --notice-primary: #2457d6;
        --notice-border: #e5eaf2;
        --notice-muted: #718096;
        color: #263449;
    }

    .notice-create .page-heading {
        font-size: 23px;
        font-weight: 750;
        letter-spacing: -.5px;
    }

    .notice-create .page-subtitle {
        color: var(--notice-muted);
        font-size: 13px;
    }

    .notice-create .notice-card {
        background: #fff;
        border: 1px solid var(--notice-border);
        border-radius: 15px;
        box-shadow: 0 5px 20px rgba(25, 42, 70, .045);
    }

    .notice-create .section-heading {
        font-size: 14px;
        font-weight: 750;
        color: #263449;
    }

    .notice-create .section-description {
        font-size: 12px;
        color: var(--notice-muted);
    }

    .notice-create .form-label {
        font-size: 13px;
        font-weight: 650;
        color: #344258;
        margin-bottom: 7px;
    }

    .notice-create .form-control,
    .notice-create .form-select {
        border: 1px solid #dce3ed;
        border-radius: 9px;
        min-height: 43px;
        font-size: 13px;
        box-shadow: none;
    }

    .notice-create textarea.form-control {
        min-height: 190px;
        resize: vertical;
        line-height: 1.75;
    }

    .notice-create .form-control:focus,
    .notice-create .form-select:focus {
        border-color: #7da4ff;
        box-shadow: 0 0 0 3px rgba(36, 87, 214, .09);
    }

    .notice-create .editor-toolbar {
        display: flex;
        flex-wrap: wrap;
        gap: 6px;
        padding: 9px;
        background: #f7f9fc;
        border: 1px solid #e3e9f1;
        border-bottom: 0;
        border-radius: 9px 9px 0 0;
    }

    .notice-create .editor-toolbar button {
        min-width: 34px;
        height: 32px;
        border: 1px solid #dce3ed;
        border-radius: 6px;
        background: #fff;
        color: #46546a;
        font-size: 12px;
        font-weight: 650;
    }

    .notice-create .editor-toolbar button:hover {
        background: #eaf0ff;
        color: var(--notice-primary);
        border-color: #b8caff;
    }

    .notice-create .editor-toolbar .toolbar-divider {
        width: 1px;
        background: #dce3ed;
        margin: 3px 2px;
    }

    .notice-create .editor-textarea {
        border-radius: 0 0 9px 9px !important;
    }

    .notice-create .counter {
        font-size: 11px;
        color: #8a96a8;
    }

    .notice-create .audience-option {
        border: 1px solid #e0e7f0;
        border-radius: 10px;
        padding: 13px;
        height: 100%;
        cursor: pointer;
        transition: .2s ease;
    }

    .notice-create .audience-option.active {
        border-color: #7da4ff;
        background: #f4f7ff;
    }

    .notice-create .audience-option input {
        accent-color: var(--notice-primary);
    }

    .notice-create .audience-option .option-title {
        font-size: 13px;
        font-weight: 700;
    }

    .notice-create .audience-option .option-desc {
        font-size: 11px;
        color: var(--notice-muted);
    }

    .notice-create .preview-card {
        border: 1px solid #dce4ef;
        border-radius: 13px;
        overflow: hidden;
        background: #fff;
    }

    .notice-create .preview-top {
        padding: 13px 16px;
        background: #f8fafc;
        border-bottom: 1px solid #e8edf4;
    }

    .notice-create .preview-content {
        padding: 20px;
        transition: .2s ease;
    }

    .notice-create .preview-title {
        font-size: 17px;
        font-weight: 750;
        color: #263449;
        overflow-wrap: anywhere;
    }

    .notice-create .preview-message {
        font-size: 16px;
        line-height: 1.8;
        white-space: pre-wrap;
        overflow-wrap: anywhere;
        color: #4a5870;
    }

    .notice-create .preview-label {
        font-size: 10px;
        letter-spacing: .7px;
        font-weight: 800;
    }

    .notice-create .preview-empty {
        color: #9aa5b5;
        font-style: italic;
    }

    .notice-create .sticky-preview {
        position: sticky;
        top: 85px;
    }

    .notice-create .primary-btn {
        background: var(--notice-primary);
        border: 1px solid var(--notice-primary);
        border-radius: 9px;
        padding: 10px 20px;
        color: #fff;
        font-size: 13px;
        font-weight: 700;
    }

    .notice-create .primary-btn:hover {
        background: #1948bd;
        color: #fff;
    }

    .notice-create .secondary-btn {
        border: 1px solid #dce3ed;
        border-radius: 9px;
        padding: 10px 17px;
        font-size: 13px;
        font-weight: 650;
        color: #526176;
        background: #fff;
    }

    .notice-create .help-box {
        background: #f5f8ff;
        border: 1px solid #e0e9ff;
        border-radius: 10px;
        padding: 12px;
        font-size: 12px;
        color: #52688e;
    }

    @media(max-width: 991px) {
        .notice-create .sticky-preview {
            position: static;
        }
    }

    @media(max-width: 576px) {
        .notice-create .page-heading {
            font-size: 20px;
        }

        .notice-create .notice-card .card-body {
            padding: 17px !important;
        }

        .notice-create .action-buttons {
            flex-direction: column-reverse;
            align-items: stretch !important;
        }

        .notice-create .action-buttons a,
        .notice-create .action-buttons button {
            width: 100%;
        }
    }
</style>

<div class="container-fluid py-3 notice-create">

    {{-- Page Header --}}
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
        <div>
            <div class="d-flex align-items-center gap-2 mb-2">
                <span class="badge bg-primary-subtle text-primary px-3 py-2">
                    <i class="fas fa-bell me-1"></i> NOTIFICATION CENTER
                </span>
            </div>

            <h4 class="page-heading mb-1">Create Login Notice</h4>
            <p class="page-subtitle mb-0">
                Create and publish professional announcements to your users.
            </p>
        </div>

        <a href="{{ $cancelUrl }}" class="btn secondary-btn">
            <i class="fas fa-arrow-left me-2"></i> Back to Notices
        </a>
    </div>

    @if(session('success'))
        <div class="alert alert-success alert-dismissible fade show">
            <i class="fas fa-check-circle me-2"></i>
            {{ session('success') }}
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    @endif

    @if($errors->any())
        <div class="alert alert-danger">
            <div class="fw-bold mb-1">
                <i class="fas fa-exclamation-circle me-2"></i>
                Please correct the following errors:
            </div>
            <ul class="mb-0 ps-4 small">
                @foreach($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <form action="{{ route('admin.login-notice.store') }}"
          method="POST"
          id="noticeCreateForm">
        @csrf

        <div class="row g-4">

            {{-- Main Editor --}}
            <div class="col-lg-7">

                <div class="notice-card mb-4">
                    <div class="card-body p-4">

                        <div class="d-flex align-items-center gap-2 mb-1">
                            <i class="fas fa-edit text-primary"></i>
                            <div class="section-heading">Notice Information</div>
                        </div>
                        <p class="section-description mb-4">
                            Enter the title and message that users will receive.
                        </p>

                        {{-- Title --}}
                        <div class="mb-4">
                            <div class="d-flex justify-content-between align-items-center">
                                <label class="form-label">
                                    Notice Title <span class="text-danger">*</span>
                                </label>
                                <span class="counter" id="titleCounter">0/150</span>
                            </div>

                            <input type="text"
                                   name="title"
                                   id="noticeTitle"
                                   maxlength="150"
                                   value="{{ old('title') }}"
                                   class="form-control @error('title') is-invalid @enderror"
                                   placeholder="e.g. Important Update / Server Maintenance"
                                   required>

                            @error('title')
                                <div class="invalid-feedback">{{ $message }}</div>
                            @enderror
                        </div>

                        {{-- Message Editor --}}
                        <div class="mb-4">
                            <div class="d-flex justify-content-between align-items-center mb-2">
                                <label class="form-label mb-0">
                                    Notice Message <span class="text-danger">*</span>
                                </label>
                                <span class="counter" id="bodyCounter">0 characters</span>
                            </div>

                            <div class="editor-toolbar">
                                <button type="button" onclick="formatText('bold')" title="Bold">
                                    <i class="fas fa-bold"></i>
                                </button>

                                <button type="button" onclick="formatText('italic')" title="Italic">
                                    <i class="fas fa-italic"></i>
                                </button>

                                <span class="toolbar-divider"></span>

                                <button type="button" onclick="insertText('\n• ')" title="Bullet">
                                    <i class="fas fa-list-ul"></i>
                                </button>

                                <button type="button" onclick="insertText('\n1. ')" title="Numbered list">
                                    <i class="fas fa-list-ol"></i>
                                </button>

                                <button type="button" onclick="insertText('\n────────────────\n')" title="Divider">
                                    <i class="fas fa-minus"></i>
                                </button>

                                <span class="toolbar-divider"></span>

                                <button type="button" onclick="insertText('📢 ')" title="Announcement">
                                    <i class="fas fa-bullhorn"></i>
                                </button>

                                <button type="button" onclick="insertText('⚠️ ')" title="Warning">
                                    <i class="fas fa-exclamation-triangle"></i>
                                </button>

                                <button type="button" onclick="insertText('✅ ')" title="Success">
                                    <i class="fas fa-check-circle"></i>
                                </button>
                            </div>

                            <textarea name="body"
                                      id="noticeBody"
                                      rows="8"
                                      class="form-control editor-textarea @error('body') is-invalid @enderror"
                                      placeholder="Write your notice here...

Example:
Dear User,

We would like to inform you about an important update.

Thank you for using Mubarak Telecom."
                                      required>{{ old('body') }}</textarea>

                            @error('body')
                                <div class="invalid-feedback">{{ $message }}</div>
                            @enderror

                            <div class="d-flex justify-content-between mt-2">
                                <span class="counter">
                                    <i class="fas fa-info-circle me-1"></i>
                                    Plain text and line breaks are supported.
                                </span>
                                <button type="button" class="btn btn-link btn-sm p-0 text-danger"
                                        id="clearMessage">
                                    Clear Message
                                </button>
                            </div>
                        </div>

                        {{-- Formatting --}}
                        <div class="mb-4">
                            <div class="section-heading mb-1">
                                <i class="fas fa-sliders-h text-primary me-1"></i>
                                Display Settings
                            </div>
                            <p class="section-description mb-3">
                                Customize how the notice appears in the user panel.
                            </p>

                            <div class="row g-3">
                                <div class="col-md-4">
                                    <label class="form-label">Text Size</label>
                                    <select name="formatting[font_size]"
                                            id="noticeFontSize"
                                            class="form-select">
                                        <option value="sm" {{ old('formatting.font_size') === 'sm' ? 'selected' : '' }}>Small</option>
                                        <option value="md" {{ old('formatting.font_size', 'md') === 'md' ? 'selected' : '' }}>Normal</option>
                                        <option value="lg" {{ old('formatting.font_size') === 'lg' ? 'selected' : '' }}>Large</option>
                                        <option value="xl" {{ old('formatting.font_size') === 'xl' ? 'selected' : '' }}>Extra Large</option>
                                    </select>
                                </div>

                                <div class="col-md-4">
                                    <label class="form-label">Text Alignment</label>
                                    <select name="formatting[text_align]"
                                            id="noticeAlign"
                                            class="form-select">
                                        <option value="left" {{ old('formatting.text_align', 'left') === 'left' ? 'selected' : '' }}>Left</option>
                                        <option value="center" {{ old('formatting.text_align') === 'center' ? 'selected' : '' }}>Center</option>
                                        <option value="justify" {{ old('formatting.text_align') === 'justify' ? 'selected' : '' }}>Justify</option>
                                    </select>
                                </div>

                                <div class="col-md-4">
                                    <label class="form-label">Notice Theme</label>
                                    <select name="formatting[theme]"
                                            id="noticeTheme"
                                            class="form-select">
                                        <option value="default" {{ old('formatting.theme', 'default') === 'default' ? 'selected' : '' }}>Classic</option>
                                        <option value="info" {{ old('formatting.theme') === 'info' ? 'selected' : '' }}>Information</option>
                                        <option value="warning" {{ old('formatting.theme') === 'warning' ? 'selected' : '' }}>Warning</option>
                                        <option value="success" {{ old('formatting.theme') === 'success' ? 'selected' : '' }}>Success</option>
                                    </select>
                                </div>
                            </div>
                        </div>

                        <div class="help-box">
                            <i class="fas fa-lightbulb me-2"></i>
                            <strong>Tip:</strong>
                            Keep your notice title short and message clear so users can understand it quickly.
                        </div>

                    </div>
                </div>

                {{-- Audience --}}
                <div class="notice-card mb-4">
                    <div class="card-body p-4">

                        <div class="d-flex align-items-center gap-2 mb-1">
                            <i class="fas fa-users text-primary"></i>
                            <div class="section-heading">Notice Audience</div>
                        </div>
                        <p class="section-description mb-3">
                            Choose who should receive this login notice.
                        </p>

                        <div class="row g-3">
                            <div class="col-md-6">
                                <label class="audience-option d-flex gap-3 align-items-start {{ $oldAudience === 'all' ? 'active' : '' }}"
                                       id="allAudienceCard">
                                    <input type="radio"
                                           name="audience"
                                           value="all"
                                           {{ $oldAudience === 'all' ? 'checked' : '' }}>
                                    <span>
                                        <span class="option-title d-block">
                                            <i class="fas fa-users me-1 text-primary"></i>
                                            All Users
                                        </span>
                                        <span class="option-desc">
                                            Publish this notice for every user.
                                        </span>
                                    </span>
                                </label>
                            </div>

                            <div class="col-md-6">
                                <label class="audience-option d-flex gap-3 align-items-start {{ $oldAudience === 'user' ? 'active' : '' }}"
                                       id="singleAudienceCard">
                                    <input type="radio"
                                           name="audience"
                                           value="user"
                                           {{ $oldAudience === 'user' ? 'checked' : '' }}>
                                    <span>
                                        <span class="option-title d-block">
                                            <i class="fas fa-user me-1 text-primary"></i>
                                            Specific User
                                        </span>
                                        <span class="option-desc">
                                            Send this notice to one selected user.
                                        </span>
                                    </span>
                                </label>
                            </div>
                        </div>

                        <div class="mt-3"
                             id="specificUserBox"
                            style="{{ $oldAudience === 'user' ? '' : 'display:none;' }}">

                            <label class="form-label">
                                Select User <span class="text-danger">*</span>
                            </label>

                            <select name="user_id"
                                    id="noticeUser"
                                    class="form-select @error('user_id') is-invalid @enderror">
                                <option value="">Choose a user...</option>

                                @foreach($users as $user)
                                    <option value="{{ $user->id }}"
                                        {{ old('user_id') == $user->id ? 'selected' : '' }}>
                                        {{ $user->name }}
                                        ({{ $user->username ?? $user->phone ?? $user->id }})
                                    </option>
                                @endforeach
                            </select>

                            @error('user_id')
                                <div class="invalid-feedback">{{ $message }}</div>
                            @enderror

                            <div class="form-text">
                                Only the selected user will receive this notice.
                            </div>
                        </div>

                    </div>
                </div>

                {{-- Submit --}}
                      <div class="d-flex justify-content-between align-items-center gap-3 action-buttons mb-4">
                    <a href="{{ $cancelUrl }}" class="btn secondary-btn">
                        <i class="fas fa-times me-1"></i> Cancel
                    </a>

                    <button type="submit" class="btn primary-btn" id="publishButton">
                        <i class="fas fa-paper-plane me-2"></i>
                        Publish Notice
                    </button>
                </div>

            </div>

            {{-- Live Preview --}}
            <div class="col-lg-5">
                <div class="sticky-preview">

                    <div class="notice-card mb-3">
                        <div class="card-body p-3">
                            <div class="d-flex justify-content-between align-items-center">
                                <div>
                                    <div class="section-heading">
                                        <i class="fas fa-eye text-primary me-1"></i>
                                        Live Preview
                                    </div>
                                    <div class="section-description">
                                        Preview of your notice design
                                    </div>
                                </div>

                                <span class="badge bg-success-subtle text-success">
                                    <i class="fas fa-circle me-1" style="font-size:6px;"></i>
                                    LIVE
                                </span>
                            </div>
                        </div>

                        <div class="px-3 pb-3">
                            <div class="preview-card">
                                <div class="preview-top d-flex justify-content-between align-items-center">
                                    <span class="preview-label text-primary">
                                        <i class="fas fa-bell me-1"></i>
                                        LOGIN NOTICE
                                    </span>
                                    <small class="text-muted">Just now</small>
                                </div>

                                <div class="preview-content" id="noticePreviewBox">
                                    <div class="mb-3">
                                        <span class="badge bg-primary-subtle text-primary"
                                              id="previewThemeBadge">
                                            IMPORTANT NOTICE
                                        </span>
                                    </div>

                                    <h5 class="preview-title mb-3" id="previewTitle">
                                        Notice Title Preview
                                    </h5>

                                    <div class="preview-message" id="previewBody">
                                        Your notice message will appear here as you type.
                                    </div>

                                    <hr class="my-3">

                                    <div class="d-flex justify-content-between align-items-center">
                                        <small class="text-muted">
                                            <i class="fas fa-shield-alt me-1"></i>
                                            Mubarak Telecom
                                        </small>
                                        <small class="text-muted">Notification</small>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="notice-card">
                        <div class="card-body p-3">
                            <div class="section-heading mb-3">
                                <i class="fas fa-clipboard-check text-primary me-1"></i>
                                Publishing Summary
                            </div>

                            <div class="d-flex justify-content-between mb-2">
                                <span class="section-description">Notice Type</span>
                                <strong class="small">Login Notice</strong>
                            </div>

                            <div class="d-flex justify-content-between mb-2">
                                <span class="section-description">Audience</span>
                                <strong class="small" id="audienceSummary">All Users</strong>
                            </div>

                            <div class="d-flex justify-content-between">
                                <span class="section-description">Status</span>
                                <span class="badge bg-success-subtle text-success">Ready to Publish</span>
                            </div>
                        </div>
                    </div>

                </div>
            </div>

        </div>
    </form>
</div>

<script>document.addEventListener('DOMContentLoaded', function () {
    const form = document.getElementById('noticeCreateForm');

    const title = document.getElementById('noticeTitle');
    const body = document.getElementById('noticeBody');

    const fontSize = document.getElementById('noticeFontSize');
    const alignment = document.getElementById('noticeAlign');
    const theme = document.getElementById('noticeTheme');

    const previewTitle = document.getElementById('previewTitle');
    const previewBody = document.getElementById('previewBody');
    const previewBox = document.getElementById('noticePreviewBox');
    const previewBadge = document.getElementById('previewThemeBadge');

    const titleCounter = document.getElementById('titleCounter');
    const bodyCounter = document.getElementById('bodyCounter');

    const audienceBox = document.getElementById('specificUserBox');
    const userSelect = document.getElementById('noticeUser');
    const audienceSummary = document.getElementById('audienceSummary');

    const sizeMap = {
        sm: '14px',
        md: '16px',
        lg: '19px',
        xl: '22px'
    };

    const themeMap = {
        default: {
            background: '#f8fafc',
            border: '#dce4ef',
            badgeClass: 'bg-primary-subtle text-primary',
            label: 'IMPORTANT NOTICE'
        },
        info: {
            background: '#eff6ff',
            border: '#93c5fd',
            badgeClass: 'bg-info-subtle text-info',
            label: 'INFORMATION'
        },
        warning: {
            background: '#fffbeb',
            border: '#fcd34d',
            badgeClass: 'bg-warning-subtle text-warning',
            label: 'IMPORTANT ALERT'
        },
        success: {
            background: '#f0fdf4',
            border: '#86efac',
            badgeClass: 'bg-success-subtle text-success',
            label: 'SUCCESS UPDATE'
        }
    };

    function updatePreview() {
        const titleValue = title.value.trim();
        const bodyValue = body.value.trim();

        previewTitle.textContent = titleValue || 'Notice Title Preview';
        previewBody.textContent = bodyValue || 'Your notice message will appear here as you type.';

        previewTitle.classList.toggle('preview-empty', !titleValue);
        previewBody.classList.toggle('preview-empty', !bodyValue);

        previewBody.style.fontSize = sizeMap[fontSize.value] || '16px';
        previewBody.style.textAlign = alignment.value || 'left';

        const selectedTheme = themeMap[theme.value] || themeMap.default;

        previewBox.style.backgroundColor = selectedTheme.background;
        previewBox.style.borderColor = selectedTheme.border;

        previewBadge.className = 'badge ' + selectedTheme.badgeClass;
        previewBadge.textContent = selectedTheme.label;

        titleCounter.textContent = title.value.length + '/150';
        bodyCounter.textContent = body.value.length + ' characters';
    }

    function updateAudience() {
        const selected = document.querySelector('input[name="audience"]:checked');
        const value = selected ? selected.value : 'all';

        audienceBox.style.display = value === 'user' ? 'block' : 'none';
        userSelect.required = value === 'user';

        document.getElementById('allAudienceCard')
            .classList.toggle('active', value === 'all');

        document.getElementById('singleAudienceCard')
            .classList.toggle('active', value === 'user');

        audienceSummary.textContent = value === 'user'
            ? 'Specific User'
            : 'All Users';
    }

    window.insertText = function (text) {
        const start = body.selectionStart;
        const end = body.selectionEnd;

        body.setRangeText(text, start, end, 'end');
        body.focus();
        updatePreview();
    };

    window.formatText = function (type) {
        const start = body.selectionStart;
        const end = body.selectionEnd;

        if (start === end) {
            body.focus();
            return;
        }

        const selectedText = body.value.substring(start, end);
        const formatted = type === 'bold'
            ? '**' + selectedText + '**'
            : '*' + selectedText + '*';

        body.setRangeText(formatted, start, end, 'end');
        body.focus();
        updatePreview();
    };

  document.querySelectorAll('input[name="audience"]').forEach(function (radio) {
        radio.addEventListener('change', updateAudience);
    });

    [title, body, fontSize, alignment, theme].forEach(function (element) {
        element.addEventListener('input', updatePreview);
        element.addEventListener('change', updatePreview);
    });

    document.getElementById('clearMessage').addEventListener('click', function () {
        if (body.value && confirm('Are you sure you want to clear the message?')) {
            body.value = '';
            updatePreview();
            body.focus();
        }
    });

    form.addEventListener('submit', function (event) {
        updateAudience();

        if (!form.checkValidity()) {
            event.preventDefault();
            form.reportValidity();
            return;
        }

        const selected = document.querySelector('input[name="audience"]:checked');
        const audienceText = selected && selected.value === 'user'
            ? 'the selected user'
            : 'all users';

        if (!confirm('Are you sure you want to publish this notice to ' + audienceText + '?')) {
            event.preventDefault();
        }
    });

    updatePreview();
    updateAudience();
});
</script>
@endsection
