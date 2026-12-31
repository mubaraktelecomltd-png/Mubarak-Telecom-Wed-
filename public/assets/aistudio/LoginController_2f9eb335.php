<?php

namespace App\Http\Controllers\Admin\Auth;

use App\Http\Controllers\Controller;
use App\Models\Admin;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class LoginController extends Controller
{
    private const DEVICE_COOKIE = 'tsp_admin_device';

    public function showLoginForm(Request $request)
    {
        if ($request->boolean('reset_device')) {
            Auth::guard('admin')->logout();

            $request->session()->forget([
                'tsp_device_id',
                'tsp_verified_admin_id',
                'admin_pin_verified',
            ]);

            return $this->loginPage('login')
                ->withoutCookie(self::DEVICE_COOKIE);
        }

        $device = $this->currentDevice($request);

        if ($device) {
            if (in_array($device->status, [
                'pending',
                'rejected',
                'revoked',
            ], true)) {
                return $this->loginPage(
                    $device->status,
                    $device
                );
            }

            if ($device->status === 'approved') {
                $admin = Admin::find($device->admin_id);

                if (!$admin || !$admin->canAccessAdminPanel()) {
                    return $this->loginPage('login');
                }

                // Approved device always goes to PIN screen (or PIN setup if not set yet).
                return redirect()->route(
                    $this->adminHasPin($admin)
                        ? 'admin.pin'
                        : 'admin.pin.setup'
                );
            }
        }

        return $this->loginPage('login');
    }

    public function login(Request $request)
    {
        $request->validate([
            'login' => ['required', 'string', 'max:190'],
            'password' => ['required', 'digits:6'],
        ], [
            'password.digits' => 'Password অবশ্যই ৬ সংখ্যার হতে হবে।',
        ]);

        $login = Str::lower(trim($request->input('login')));

        $key = 'tsp-admin-password:' .
            sha1($login . '|' . $request->ip());

        $this->checkLimit($key, 'login');

        $admin = Admin::query()
            ->where(function ($query) use ($login) {
                $query->whereRaw('LOWER(username) = ?', [$login])
                    ->orWhereRaw('LOWER(email) = ?', [$login]);
            })
            ->first();

        if (
            !$admin ||
            !$this->checkHashOrPlain(
                (string) $request->password,
                $admin->password
            )
        ) {
            RateLimiter::hit($key, 60);

            throw ValidationException::withMessages([
                'login' => 'Username অথবা Password সঠিক নয়।',
            ]);
        }

        $this->assertAdminAllowed($admin);

        // Require fresh PIN verification before dashboard access.
        $request->session()->forget('admin_pin_verified');

        $existing = $this->currentDevice($request);

        if (
            $existing &&
            (int) $existing->admin_id === (int) $admin->id
        ) {
            if (in_array($existing->status, [
                'rejected',
                'revoked',
            ], true)) {
                return $this->loginPage(
                    $existing->status,
                    $existing
                );
            }

            RateLimiter::clear($key);

            $plainToken = Str::random(64);

            DB::table('admin_devices')
                ->where('id', $existing->id)
                ->update([
                    'token_hash' => hash('sha256', $plainToken),
                    'password_verified' => 1,
                    'updated_at' => now(),
                ]);

            $request->session()->put([
                'tsp_device_id' => $existing->id,
                'tsp_verified_admin_id' => $admin->id,
            ]);

            $cookie = $this->deviceCookie(
                $request,
                $plainToken
            );

            if ($existing->status === 'approved') {
                return redirect()
                    ->route(
                        $this->adminHasPin($admin)
                            ? 'admin.pin'
                            : 'admin.pin.setup'
                    )
                    ->withCookie($cookie);
            }

            $device = DB::table('admin_devices')
                ->where('id', $existing->id)
                ->first();

            return $this->loginPage(
                'pending',
                $device
            )->withCookie($cookie);
        }

        $plainToken = Str::random(64);

        $deviceId = DB::table('admin_devices')->insertGetId([
            'admin_id' => $admin->id,
            'token_hash' => hash('sha256', $plainToken),
            'browser_name' => $this->browserName(
                $request->userAgent()
            ),
            'platform' => $this->platformName(
                $request->userAgent()
            ),
            'device_type' => $this->deviceType(
                $request->userAgent()
            ),
            'ip_address' => $request->ip(),
            'user_agent' => substr(
                (string) $request->userAgent(),
                0,
                5000
            ),
            'status' => 'pending',
            'password_verified' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $device = DB::table('admin_devices')
            ->where('id', $deviceId)
            ->first();

        $request->session()->put([
            'tsp_device_id' => $deviceId,
            'tsp_verified_admin_id' => $admin->id,
        ]);

        $this->logEvent(
            $admin,
            $device,
            $request,
            'device_approval_requested'
        );

        RateLimiter::clear($key);

        return $this->loginPage(
            'pending',
            $device
        )->withCookie(
            $this->deviceCookie($request, $plainToken)
        );
    }

    public function showPin(Request $request)
    {
        $device = $this->currentDevice($request);

        if (!$device || $device->status !== 'approved') {
            return redirect()->route('admin.login');
        }

        $admin = Admin::find($device->admin_id);

        if (!$admin || !$admin->canAccessAdminPanel()) {
            return redirect()->route('admin.login');
        }

        if (!$this->adminHasPin($admin)) {
            return redirect()->route('admin.pin.setup');
        }

        return view('admin.auth.pin', [
            'siteName' => $this->siteName(),
            'siteLogo' => $this->siteLogo(),
            'device' => $device,
            'admin' => $admin,
            'setupMode' => false,
        ]);
    }

    public function showPinSetup(Request $request)
    {
        $device = $this->currentDevice($request);

        if (!$device || $device->status !== 'approved') {
            return redirect()->route('admin.login');
        }

        $admin = Admin::find($device->admin_id);

        if (!$admin || !$admin->canAccessAdminPanel()) {
            return redirect()->route('admin.login');
        }

        if ($this->adminHasPin($admin)) {
            return redirect()->route('admin.pin');
        }

        return view('admin.auth.pin', [
            'siteName' => $this->siteName(),
            'siteLogo' => $this->siteLogo(),
            'device' => $device,
            'admin' => $admin,
            'setupMode' => true,
        ]);
    }

    public function setupPin(Request $request)
    {
        $request->validate([
            'pin' => ['required', 'digits:6'],
            'pin_confirmation' => [
                'required',
                'digits:6',
                'same:pin',
            ],
        ], [
            'pin.digits' => 'PIN অবশ্যই ৬ সংখ্যার হতে হবে।',
            'pin_confirmation.same' => 'দুইবার দেওয়া PIN মিলছে না।',
        ]);

        $device = $this->currentDevice($request);

        if (!$device || $device->status !== 'approved') {
            return redirect()->route('admin.login');
        }

        $admin = Admin::find($device->admin_id);

        if (!$admin || !$admin->canAccessAdminPanel()) {
            return redirect()->route('admin.login');
        }

        if ($this->adminHasPin($admin)) {
            return redirect()->route('admin.pin');
        }

        $hashedPin = Hash::make((string) $request->pin);

        $updateData = [
            'updated_at' => now(),
        ];

        if (Schema::hasColumn($admin->getTable(), 'pin_code')) {
            $updateData['pin_code'] = $hashedPin;
        }

        if (Schema::hasColumn($admin->getTable(), 'pin_hash')) {
            $updateData['pin_hash'] = $hashedPin;
        }

        if (
            !isset($updateData['pin_code']) &&
            !isset($updateData['pin_hash'])
        ) {
            throw new \RuntimeException(
                'Admin table has no PIN column.'
            );
        }

        DB::table($admin->getTable())
            ->where('id', $admin->id)
            ->update($updateData);

        $this->logEvent(
            $admin,
            $device,
            $request,
            'pin_created'
        );

        return redirect()
            ->route('admin.pin')
            ->with(
                'success',
                'PIN তৈরি হয়েছে। এখন Username ও PIN দিয়ে Login করুন।'
            );
    }

    public function verifyPin(Request $request)
    {
        $request->validate([
            'login' => ['required', 'string', 'max:190'],
            'pin' => ['required', 'digits:6'],
        ], [
            'login.required' => 'Username দেওয়া বাধ্যতামূলক।',
            'pin.digits' => 'PIN অবশ্যই ৬ সংখ্যার হতে হবে।',
        ]);

        $device = $this->currentDevice($request);

        if (!$device || $device->status !== 'approved') {
            throw ValidationException::withMessages([
                'pin' => 'এই Browser এখনো অনুমোদিত নয়।',
            ]);
        }

        $login = Str::lower(trim($request->input('login')));

        $key = 'tsp-admin-pin:' .
            sha1($login . '|' . $request->ip());

        $this->checkLimit($key, 'pin');

        $admin = Admin::query()
            ->where(function ($query) use ($login) {
                $query->whereRaw('LOWER(username) = ?', [$login])
                    ->orWhereRaw('LOWER(email) = ?', [$login]);
            })
            ->first();

        $storedPin = null;

        if ($admin) {
            $storedPin = !empty($admin->pin_code)
                ? $admin->pin_code
                : ($admin->pin_hash ?? null);
        }

        if (
            !$admin ||
            (int) $admin->id !== (int) $device->admin_id ||
            !$storedPin ||
            !$this->checkHashOrPlain(
                (string) $request->pin,
                $storedPin
            )
        ) {
            RateLimiter::hit($key, 60);

            throw ValidationException::withMessages([
                'pin' => 'Username অথবা PIN সঠিক নয়।',
            ]);
        }

        $this->assertAdminAllowed($admin);

        RateLimiter::clear($key);

        Auth::guard('admin')->login($admin, false);

        $request->session()->regenerate();

        $request->session()->put([
            'tsp_device_id' => $device->id,
            'tsp_verified_admin_id' => $admin->id,
            'admin_pin_verified' => true,
        ]);

        $updateAdmin = [
            'updated_at' => now(),
        ];

        if (Schema::hasColumn($admin->getTable(), 'last_login_at')) {
            $updateAdmin['last_login_at'] = now();
        }

        if (Schema::hasColumn($admin->getTable(), 'last_login_ip')) {
            $updateAdmin['last_login_ip'] = $request->ip();
        }

        DB::table($admin->getTable())
            ->where('id', $admin->id)
            ->update($updateAdmin);

        $deviceUpdate = [
            'updated_at' => now(),
        ];

        if (Schema::hasColumn('admin_devices', 'last_used_at')) {
            $deviceUpdate['last_used_at'] = now();
        }

        DB::table('admin_devices')
            ->where('id', $device->id)
            ->update($deviceUpdate);

        $this->logEvent(
            $admin,
            $device,
            $request,
            'pin_login_success'
        );

        return redirect()->route('admin.dashboard');
    }

    public function logout(Request $request)
    {
        Auth::guard('admin')->logout();

        $request->session()->forget('admin_pin_verified');
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        // Keep device cookie so next visit goes to PIN screen.
        return redirect()
            ->route('admin.login')
            ->with('success', 'আপনি সফলভাবে Logout করেছেন।');
    }

    private function currentDevice(Request $request): ?object
    {
        $token = $request->cookie(self::DEVICE_COOKIE);

        if (is_string($token) && $token !== '') {
            $device = DB::table('admin_devices')
                ->where(
                    'token_hash',
                    hash('sha256', $token)
                )
                ->first();

            if ($device) {
                return $device;
            }
        }

        $deviceId = $request->session()->get('tsp_device_id');
        $verifiedAdminId = $request->session()->get(
            'tsp_verified_admin_id'
        );

        if (!$deviceId || !$verifiedAdminId) {
            return null;
        }

        return DB::table('admin_devices')
            ->where('id', (int) $deviceId)
            ->where('admin_id', (int) $verifiedAdminId)
            ->first();
    }

    private function deviceCookie(Request $request, string $token)
    {
        return cookie(
            self::DEVICE_COOKIE,
            $token,
            525600,
            '/',
            null,
            $request->isSecure(),
            true,
            false,
            'lax'
        );
    }

    private function adminHasPin(Admin $admin): bool
    {
        return !empty($admin->pin_code)
            || !empty($admin->pin_hash);
    }

    private function checkHashOrPlain(
        string $input,
        ?string $stored
    ): bool {
        if (!$stored) {
            return false;
        }

        if ($input === $stored || md5($input) === $stored) {
            return true;
        }

        try {
            return Hash::check($input, $stored);
        } catch (\Throwable $e) {
            return false;
        }
    }

    private function assertAdminAllowed(Admin $admin): void
    {
        if (!$admin->canAccessAdminPanel()) {
            throw ValidationException::withMessages([
                'login' => 'Admin Account নিষ্ক্রিয় অথবা অনুমোদিত নয়।',
            ]);
        }
    }

    private function loginPage(string $mode, $device = null)
    {
        $settings = $this->siteSettings();

        return response()->view('admin.auth.login', [
            'siteName' => $settings['site_name']
                ?? 'Telecom Server Pro',
            'siteTagline' => $settings['site_tagline']
                ?? 'Secure Administrator Portal',
            'siteLogo' => $settings['site_logo'] ?? null,
            'mode' => $mode,
            'device' => $device,
        ]);
    }

    private function siteSettings(): array
    {
        try {
            return DB::table('site_settings')
                ->pluck('setting_value', 'setting_key')
                ->all();
        } catch (\Throwable $e) {
            return [];
        }
    }

    private function siteName(): string
    {
        return $this->siteSettings()['site_name']
            ?? 'Telecom Server Pro';
    }

    private function siteLogo(): ?string
    {
        $logo = $this->siteSettings()['site_logo'] ?? null;

        return $logo ? (string) $logo : null;
    }

    private function checkLimit(string $key, string $field): void
    {
        if (RateLimiter::tooManyAttempts($key, 5)) {
            $seconds = RateLimiter::availableIn($key);

            throw ValidationException::withMessages([
                $field => "অনেকবার চেষ্টা হয়েছে। {$seconds} সেকেন্ড পরে আবার চেষ্টা করুন।",
            ]);
        }
    }

    private function logEvent(
        Admin $admin,
        object $device,
        Request $request,
        string $event
    ): void {
        try {
            DB::table('admin_login_logs')->insert([
                'admin_id' => $admin->id,
                'device_id' => $device->id,
                'username' => $admin->username,
                'ip_address' => $request->ip(),
                'user_agent' => substr(
                    (string) $request->userAgent(),
                    0,
                    5000
                ),
                'event' => $event,
                'description' => $event,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        } catch (\Throwable $e) {
            // Logging failure must not break authentication.
        }
    }

    private function browserName(?string $ua): string
    {
        $ua = $ua ?? '';

        foreach ([
            'Edg' => 'Edge',
            'OPR' => 'Opera',
            'Chrome' => 'Chrome',
            'Firefox' => 'Firefox',
            'Safari' => 'Safari',
        ] as $needle => $name) {
            if (stripos($ua, $needle) !== false) {
                return $name;
            }
        }

        return 'Unknown';
    }

    private function platformName(?string $ua): string
    {
        $ua = $ua ?? '';

        foreach ([
            'Windows' => 'Windows',
            'Android' => 'Android',
            'iPhone' => 'iOS',
            'iPad' => 'iPadOS',
            'Mac OS' => 'macOS',
            'Linux' => 'Linux',
        ] as $needle => $name) {
            if (stripos($ua, $needle) !== false) {
                return $name;
            }
        }

        return 'Unknown';
    }

    private function deviceType(?string $ua): string
    {
        $ua = strtolower($ua ?? '');

        if (
            str_contains($ua, 'ipad') ||
            str_contains($ua, 'tablet')
        ) {
            return 'Tablet';
        }

        if (
            str_contains($ua, 'mobile') ||
            str_contains($ua, 'android') ||
            str_contains($ua, 'iphone')
        ) {
            return 'Mobile';
        }

        return 'Desktop';
    }
}
