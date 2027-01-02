@extends('admin.layouts.admin')

@section('title', 'Add New Dashboard Icon')

@section('content')
@php
    $listUrl = \Illuminate\Support\Facades\Route::has('admin.dashboard-icons.index')
        ? route('admin.dashboard-icons.index')
        : url('/admin/dashboard-icons');

    $storeUrl = \Illuminate\Support\Facades\Route::has('admin.dashboard-icons.store')
        ? route('admin.dashboard-icons.store')
        : url('/admin/dashboard-icons');
@endphp

<div style="max-width:1180px;margin:0 auto;padding:16px 14px 48px;">
    <div style="display:flex;flex-wrap:wrap;align-items:center;justify-content:space-between;gap:14px;background:linear-gradient(135deg,#0f172a 0%,#1e3a8a 55%,#2563eb 100%);color:#fff;border-radius:20px;padding:20px 22px;margin-bottom:18px;box-shadow:0 12px 28px rgba(15,23,42,.16);">
        <div>
            <span style="display:block;font-size:10.5px;font-weight:800;letter-spacing:.8px;color:#93c5fd;">DASHBOARD ICON MANAGEMENT</span>
            <h1 style="margin:3px 0 4px;font-size:21px;font-weight:850;">Add New Dashboard Icon</h1>
            <p style="margin:0;font-size:12.5px;color:#dbeafe;">ইউজার ড্যাশবোর্ডের জন্য নতুন সার্ভিস আইকন, রঙ ও লিংক যুক্ত করুন</p>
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

    <form method="POST" action="{{ $storeUrl }}" enctype="multipart/form-data">
        @csrf
        @include('admin.dashboard-icons.form', ['listUrl' => $listUrl])
    </form>
</div>
@endsection
