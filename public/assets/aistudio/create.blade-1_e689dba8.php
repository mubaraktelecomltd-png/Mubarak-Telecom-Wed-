@extends('admin.layouts.admin')

@section('title', 'Create Dashboard Banner')

@section('content')
@php
    $listUrl = \Illuminate\Support\Facades\Route::has('admin.dashboard-icons.banners')
        ? route('admin.dashboard-icons.banners')
        : (\Illuminate\Support\Facades\Route::has('admin.dashboard-banners.index')
            ? route('admin.dashboard-banners.index')
            : url('/admin/dashboard-icons/banners'));

    $storeUrl = \Illuminate\Support\Facades\Route::has('admin.dashboard-icons.banners.store')
        ? route('admin.dashboard-icons.banners.store')
        : (\Illuminate\Support\Facades\Route::has('admin.dashboard-banners.store')
            ? route('admin.dashboard-banners.store')
            : url('/admin/dashboard-icons/banners'));
@endphp

<div style="max-width:1120px;margin:0 auto;padding:18px 14px 44px;">
    <div style="display:flex;flex-wrap:wrap;align-items:center;justify-content:space-between;gap:12px;background:linear-gradient(135deg,#0f172a 0%,#1e3a8a 100%);color:#fff;border-radius:18px;padding:18px 20px;margin-bottom:18px;">
        <div>
            <span style="font-size:10.5px;font-weight:800;letter-spacing:.9px;color:#93c5fd;display:block;">DASHBOARD BANNERS</span>
            <h1 style="margin:2px 0 3px;font-size:20px;font-weight:850;">Add New Dashboard Banner</h1>
            <p style="margin:0;font-size:12.5px;color:#cbd5e1;">ইউজার ড্যাশবোর্ডের জন্য নতুন প্রমোশনাল ব্যানার তৈরি করুন</p>
        </div>
        <a href="{{ $listUrl }}" style="display:inline-flex;align-items:center;gap:7px;text-decoration:none;background:rgba(255,255,255,.14);border:1px solid rgba(255,255,255,.25);color:#fff;padding:9px 14px;border-radius:11px;font-size:13px;font-weight:750;">
            <i class="fa-solid fa-arrow-left"></i>
            <span>Back to Banners</span>
        </a>
    </div>

    @if($errors->any())
        <div style="background:#fef2f2;color:#991b1b;border:1px solid #fecaca;padding:12px 15px;border-radius:12px;margin-bottom:16px;font-size:13px;font-weight:650;">
            {{ $errors->first() }}
        </div>
    @endif

    <form method="POST" action="{{ $storeUrl }}" enctype="multipart/form-data">
        @csrf
        @include('admin.dashboard-banners.form', ['listUrl' => $listUrl])
    </form>
</div>
@endsection
