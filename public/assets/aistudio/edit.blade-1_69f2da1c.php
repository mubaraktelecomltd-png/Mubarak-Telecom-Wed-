@extends('admin.layouts.admin')

@section('title', 'Edit Dashboard Icon')

@section('content')
@php
    $listUrl = \Illuminate\Support\Facades\Route::has('admin.dashboard-icons.index')
        ? route('admin.dashboard-icons.index')
        : url('/admin/dashboard-icons');

    $updateUrl = \Illuminate\Support\Facades\Route::has('admin.dashboard-icons.update')
        ? route('admin.dashboard-icons.update', $icon->id)
        : url('/admin/dashboard-icons/' . $icon->id);
@endphp

<div style="max-width:1180px;margin:0 auto;padding:16px 14px 48px;">
    <div style="display:flex;flex-wrap:wrap;align-items:center;justify-content:space-between;gap:14px;background:linear-gradient(135deg,#0f172a 0%,#1e3a8a 55%,#2563eb 100%);color:#fff;border-radius:20px;padding:20px 22px;margin-bottom:18px;box-shadow:0 12px 28px rgba(15,23,42,.16);">
        <div>
            <span style="display:block;font-size:10.5px;font-weight:800;letter-spacing:.8px;color:#93c5fd;">DASHBOARD ICON MANAGEMENT</span>
            <h1 style="margin:3px 0 4px;font-size:21px;font-weight:850;">Edit Dashboard Icon</h1>
            <p style="margin:0;font-size:12.5px;color:#dbeafe;">আইকনের নাম, ছবি, কালার থিম, ক্যাটাগরি বা রাউট আপডেট করুন</p>
        </div>
        <a href="{{ $listUrl }}" style="display:inline-flex;align-items:center;gap:7px;text-decoration:none;background:rgba(255,255,255,.15);border:1px solid rgba(255,255,255,.26);color:#fff;padding:10px 15px;border-radius:11px;font-size:13px;font-weight:750;">
            <i class="fa-solid fa-arrow-left"></i>
            <span>Back to Icons</span>
        </a>
    </div>

    @if($errors->any())
        <div style="background:#fef2f2;color:#991b1b;border:1px solid #fecaca;padding:12px 15px;border-radius:13px;margin-bottom:16px;font-size:13px;font-weight:650;">
            <strong>Please fix the following errors:</strong>
            <ul style="margin:6px 0 0;padding-left:18px;">
                @foreach($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <form method="POST" action="{{ $updateUrl }}" enctype="multipart/form-data">
        @csrf
        @method('PUT')
        @include('admin.dashboard-icons.form', ['icon' => $icon, 'listUrl' => $listUrl])
    </form>
</div>
@endsection
