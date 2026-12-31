<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

class EnsureAdminPinVerified
{
    public function handle(Request $request, Closure $next): Response
    {
        if (!Auth::guard('admin')->check()) {
            return redirect()->route('admin.login');
        }

        if (!$request->session()->get('admin_pin_verified')) {
            return redirect()->route('admin.pin');
        }

        $token = $request->cookie('tsp_admin_device');
        if (!is_string($token) || $token === '') {
            return redirect()->route('admin.pin');
        }

        $adminId = (int) Auth::guard('admin')->id();
        $device = DB::table('admin_devices')
            ->where('token_hash', hash('sha256', $token))
            ->where('admin_id', $adminId)
            ->where('status', 'approved')
            ->first();

        if (!$device) {
            return redirect()->route('admin.pin');
        }

        return $next($request);
    }
}
