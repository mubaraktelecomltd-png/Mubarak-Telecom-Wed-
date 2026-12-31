<?php

namespace App\Http\Controllers\User;

use App\Http\Controllers\Controller;
use App\Models\AddMoneyRequest;
use App\Models\GatewayTransaction;
use App\Models\PaymentGateway;
use App\Models\PersonalPaymentNumber;
use App\Models\ResellerLevel;
use App\Models\User;
use App\Models\UserRegistrationRequest;
use App\Services\AppsPayService;
use App\Services\AutoAddMoneyService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class AuthController extends Controller
{
    private const MAX_PIN_ATTEMPTS = 5;
    private const PIN_LOCK_MINUTES = 15;

    private function currentDeviceHash(Request $request): string
    {
        $cookieToken = $request->cookie('tsp_device_id');
        if ($cookieToken) {
            return hash('sha256', $cookieToken);
        }

        return hash('sha256', ($request->ip() ?? '') . '|' . ($request->userAgent() ?? ''));
    }

    private function issueDeviceCookie(Request $request): string
    {
        $rawToken = $request->cookie('tsp_device_id') ?: Str::random(48);
        cookie()->queue(cookie(
            name: 'tsp_device_id',
            value: $rawToken,
            minutes: 60 * 24 * 365,
            secure: $request->isSecure(),
            httpOnly: true,
            sameSite: 'lax'
        ));

        return hash('sha256', $rawToken);
    }

    private function rememberQuickUsername(Request $request, string $username): void
    {
        $clean = strtolower(trim($username));
        if ($clean === '') {
            return;
        }

        if ($request->hasSession()) {
            $request->session()->put('quick_login_username', $clean);
        }
        cookie()->queue(cookie(
            name: 'tsp_last_username',
            value: $clean,
            minutes: 60 * 24 * 365,
            secure: $request->isSecure(),
            httpOnly: true,
            sameSite: 'lax'
        ));
    }

    private function resolvePendingUser(Request $request): ?User
    {
        $user = Auth::guard('web')->user();
        if (!$user && $request->session()->has('pending_pin_user_id')) {
            $user = User::find($request->session()->get('pending_pin_user_id'));
        }

        return $user;
    }

    private function isPinLocked(User $user): bool
    {
        return (bool) ($user->pin_locked_until && now()->lessThan($user->pin_locked_until));
    }

    private function isHashedSecret(string $value): bool
    {
        return password_get_info($value)['algo'] !== null;
    }

    private function verifyUserPin(User $user, string $plainPin): bool
    {
        $storedPin = (string) ($user->pin ?? '');
        if ($storedPin === '') {
            return false;
        }

        return $this->isHashedSecret($storedPin)
            ? Hash::check($plainPin, $storedPin)
            : hash_equals($storedPin, $plainPin);
    }

    private function logLogin(User $user, Request $request, string $method): void
    {
        if (!Schema::hasTable('user_login_logs')) {
            return;
        }

        try {
            DB::table('user_login_logs')->insert([
                'user_id'    => $user->id,
                'method'     => $method,
                'ip_address' => $request->ip(),
                'user_agent' => Str::limit((string) $request->userAgent(), 250),
                'created_at' => now(),
            ]);
        } catch (\Throwable $e) {
            Log::warning('Failed to write login log', ['user_id' => $user->id, 'error' => $e->getMessage()]);
        }
    }

    private function completeSecondFactorLogin(User $user, Request $request, string $method): void
    {
        $user->update([
            'pin_attempts'     => 0,
            'pin_locked_until' => null,
        ]);

        $request->session()->forget('pending_pin_user_id');
        $this->rememberQuickUsername($request, $user->username);

        Auth::guard('web')->login($user, true);
        $request->session()->regenerate();
        $request->session()->put('dashboard_pin_verified', true);
        $this->logLogin($user, $request, $method);
    }

    /**
     * /user/login:
     * - লগইন করা থাকলে (লগআউট না করা পর্যন্ত) লগইন পেজ আর দেখাবে না -> অটোমেটিক /user/pin-verify পেজে যাবে।
     * - শুধুমাত্র লগআউট অবস্থায় থাকলে Username + Password পেজ দেখাবে।
     */
    public function showLoginForm(Request $request)
    {
        if (Auth::guard('web')->check()) {
            $user = Auth::guard('web')->user();
            $request->session()->put('pending_pin_user_id', $user->id);
            $request->session()->forget('dashboard_pin_verified');

            return redirect()->route('user.pin.verify');
        }

        return view('user.auth.login');
    }

    /**
     * ধাপ ১ সাবমিট: শুধুমাত্র Username + Password যাচাই করে লগইন সেশন ধরে রেখে /user/pin-verify পেজে পাঠানো
     */
    public function login(Request $request)
    {
        if (Auth::guard('web')->check()) {
            $user = Auth::guard('web')->user();
            $request->session()->put('pending_pin_user_id', $user->id);
            return redirect()->route('user.pin.verify');
        }

        $data = $request->validate([
            'username' => 'required|string|max:60',
            'password' => 'required|string',
        ]);

        $username = strtolower(trim($data['username']));
        $user = User::where('username', $username)->first();

        if (!$user || !Hash::check($data['password'], $user->password)) {
            return back()
                ->withInput($request->only('username'))
                ->with('error', 'ভুল Username বা Password দিয়েছেন। শুধুমাত্র আপনার সঠিক Username দিন।');
        }

        if (isset($user->status) && $user->status !== 'active') {
            return back()
                ->withInput($request->only('username'))
                ->with('error', 'আপনার অ্যাকাউন্টটি সক্রিয় নয়।');
        }

        Auth::guard('web')->login($user, true);
        $request->session()->regenerate();
        $request->session()->put('pending_pin_user_id', $user->id);
        $request->session()->forget('dashboard_pin_verified');
        $this->rememberQuickUsername($request, $user->username);

        return redirect()->route('user.pin.verify');
    }

    /**
     * ধাপ ২: Verify it's you (/user/pin-verify) — PIN + Fingerprint পেজ
     */
    public function showPinVerifyForm(Request $request)
    {
        $user = $this->resolvePendingUser($request);

        if (!$user) {
            $request->session()->forget('pending_pin_user_id');
            return redirect()->route('user.login');
        }

        $request->session()->put('pending_pin_user_id', $user->id);

        $hasBiometric = false;
        if (Schema::hasTable('user_trusted_devices')) {
            $deviceHash = $this->currentDeviceHash($request);
            $device = DB::table('user_trusted_devices')
                ->where('user_id', $user->id)
                ->where('device_hash', $deviceHash)
                ->first();
            $hasBiometric = (bool) ($device && !empty($device->credential_id));
        }

        return view('user.auth.pin-verify', [
            'user'         => $user,
            'hasBiometric' => $hasBiometric,
        ]);
    }

    /**
     * ধাপ ২ সাবমিট: PIN যাচাই করে Dashboard-এ প্রবেশ করানো
     */
    public function verifyPin(Request $request)
    {
        $data = $request->validate([
            'pin' => 'required|digits_between:4,6',
        ]);

        $user = $this->resolvePendingUser($request);
        if (!$user) {
            return redirect()->route('user.login')->with('error', 'আগে Username ও Password দিয়ে লগইন করুন।');
        }

        if (isset($user->status) && $user->status !== 'active') {
            return redirect()->route('user.login')->with('error', 'আপনার অ্যাকাউন্টটি সক্রিয় নয়।');
        }

        if ($this->isPinLocked($user)) {
            return back()->with('error', 'অনেকবার ভুল PIN দেওয়ায় অ্যাকাউন্ট সাময়িক লক করা হয়েছে। কিছুক্ষণ পর চেষ্টা করুন।');
        }

        if (!$this->verifyUserPin($user, (string) $data['pin'])) {
            $attempts = ((int) ($user->pin_attempts ?? 0)) + 1;
            $lockUntil = $attempts >= self::MAX_PIN_ATTEMPTS
                ? now()->addMinutes(self::PIN_LOCK_MINUTES)
                : null;

            $user->update([
                'pin_attempts'     => $attempts >= self::MAX_PIN_ATTEMPTS ? 0 : $attempts,
                'pin_locked_until' => $lockUntil,
            ]);

            return back()->with('error', 'ভুল PIN কোড দিয়েছেন।');
        }

        $deviceHash = $this->issueDeviceCookie($request);
        if (Schema::hasTable('user_trusted_devices')) {
            DB::table('user_trusted_devices')->updateOrInsert(
                ['user_id' => $user->id, 'device_hash' => $deviceHash],
                [
                    'device_name'  => Str::limit((string) $request->userAgent(), 110),
                    'last_used_at' => now(),
                    'updated_at'   => now(),
                ]
            );
        }

        $this->completeSecondFactorLogin($user, $request, 'pin_verify');

        return redirect()->route('user.dashboard')->with('success', 'স্বাগতম, ' . $user->name . '!');
    }

    public function quickPinLogin(Request $request)
    {
        return $this->verifyPin($request);
    }

    public function registerBiometric(Request $request)
    {
        $user = $this->resolvePendingUser($request);
        if (!$user) {
            return response()->json(['ok' => false, 'message' => 'Unauthorized'], 401);
        }

        if (isset($user->status) && $user->status !== 'active') {
            return response()->json(['ok' => false, 'message' => 'আপনার অ্যাকাউন্টটি সক্রিয় নয়।'], 403);
        }

        $data = $request->validate([
            'credential_id' => 'required|string|max:1000',
        ]);

        $deviceHash = $this->issueDeviceCookie($request);

        if (Schema::hasTable('user_trusted_devices')) {
            DB::table('user_trusted_devices')->updateOrInsert(
                ['user_id' => $user->id, 'device_hash' => $deviceHash],
                [
                    'device_name'   => Str::limit((string) $request->userAgent(), 110),
                    'credential_id' => $data['credential_id'],
                    'last_used_at'  => now(),
                    'updated_at'    => now(),
                ]
            );
        }

        $user->update(['biometric_enabled' => true]);
        $this->rememberQuickUsername($request, $user->username);

        return response()->json([
            'ok'      => true,
            'message' => 'এই ডিভাইসের ফিঙ্গারপ্রিন্ট সফলভাবে নিবন্ধিত হয়েছে।',
        ]);
    }

    /**
     * Fingerprint / Biometric যাচাই করে Dashboard-এ প্রবেশ করানো
     */
    public function biometricLogin(Request $request)
    {
        $data = $request->validate([
            'credential_id' => 'nullable|string|max:1000',
            'source'        => 'nullable|in:android_native,web',
            'device_id'     => 'nullable|string|max:120',
        ]);

        // শুধু পাসওয়ার্ড দিয়ে লগইন করা সেশনেই বায়োমেট্রিক ধাপ-২ অনুমতি দেওয়া হবে
        $hasPasswordSession = Auth::guard('web')->check();
        $user = $this->resolvePendingUser($request);

        if (!$user) {
            return response()->json([
                'ok'      => false,
                'message' => 'আগে Username ও Password দিয়ে লগইন করুন।',
            ], 401);
        }

        if (isset($user->status) && $user->status !== 'active') {
            return response()->json([
                'ok'      => false,
                'message' => 'আপনার অ্যাকাউন্টটি সক্রিয় নয়।',
            ], 403);
        }

        if ($this->isPinLocked($user)) {
            return response()->json([
                'ok'      => false,
                'message' => 'অনেকবার ভুল চেষ্টার কারণে অ্যাকাউন্ট সাময়িক লক করা হয়েছে। কিছুক্ষণ পর চেষ্টা করুন।',
            ], 423);
        }

        $source = (string) ($data['source'] ?? 'web');
        $credentialId = trim((string) ($data['credential_id'] ?? ''));
        $isNativeApp = $source === 'android_native'
            && str_contains((string) $request->userAgent(), 'MubarakTelecomApp');

        $deviceHash = $this->issueDeviceCookie($request);

        if ($isNativeApp) {
            if (!$hasPasswordSession) {
                return response()->json([
                    'ok'      => false,
                    'message' => 'আগে Username ও Password দিয়ে লগইন করুন।',
                ], 401);
            }

            if (Schema::hasTable('user_trusted_devices')) {
                $rawDeviceId = trim((string) ($data['device_id'] ?? ''));
                $storedCredential = $credentialId !== ''
                    ? $credentialId
                    : ('android:' . hash('sha256', $user->id . '|' . $rawDeviceId . '|' . $deviceHash));

                $device = DB::table('user_trusted_devices')
                    ->where('user_id', $user->id)
                    ->where('device_hash', $deviceHash)
                    ->first();

                DB::table('user_trusted_devices')->updateOrInsert(
                    ['user_id' => $user->id, 'device_hash' => $deviceHash],
                    [
                        'device_name'   => Str::limit((string) $request->userAgent(), 110),
                        'credential_id' => $device?->credential_id ?: $storedCredential,
                        'last_used_at'  => now(),
                        'updated_at'    => now(),
                    ]
                );

                $user->update(['biometric_enabled' => true]);
            }
        } else {
            // সাধারণ ব্রাউজার/ওয়েবে আগে থেকে নিবন্ধিত device_hash + credential_id মিলতেই হবে
            if ($credentialId === '' || !Schema::hasTable('user_trusted_devices')) {
                return response()->json([
                    'ok'      => false,
                    'message' => 'এই ডিভাইসে ফিঙ্গারপ্রিন্ট নিবন্ধিত নেই। আপনার PIN ব্যবহার করুন।',
                ], 422);
            }

            $device = DB::table('user_trusted_devices')
                ->where('user_id', $user->id)
                ->where('device_hash', $deviceHash)
                ->first();

            if (!$device || empty($device->credential_id) || !hash_equals((string) $device->credential_id, $credentialId)) {
                return response()->json([
                    'ok'      => false,
                    'message' => 'এই ডিভাইসে ফিঙ্গারপ্রিন্ট নিবন্ধিত নেই। আপনার PIN ব্যবহার করুন।',
                ], 403);
            }

            DB::table('user_trusted_devices')
                ->where('id', $device->id)
                ->update([
                    'last_used_at' => now(),
                    'updated_at'   => now(),
                ]);
        }

        $this->completeSecondFactorLogin($user, $request, $isNativeApp ? 'android_fingerprint' : 'fingerprint');

        return response()->json([
            'ok'           => true,
            'redirect_url' => route('user.dashboard'),
        ]);
    }

    public function showRegisterForm()
    {
        if (Auth::guard('web')->check()) {
            return redirect()->route('user.pin.verify');
        }

        $levels = ResellerLevel::where('status', true)->orderBy('sort_order', 'asc')->orderBy('id', 'asc')->get();
        $gateways = PaymentGateway::where('status', true)->orderBy('id', 'asc')->get();
        $personalNumbers = PersonalPaymentNumber::where('status', true)->orderBy('id', 'asc')->get();

        return view('user.auth.register', compact('levels', 'gateways', 'personalNumbers'));
    }

    public function register(Request $request, AutoAddMoneyService $autoAddMoneyService)
    {
        $data = $request->validate([
            'nid_number'        => ['required', 'string', 'min:10', 'max:25', Rule::unique('users', 'nid_number')],
            'date_of_birth'     => 'required|date',
            'name'              => 'required|string|max:120',
            'username'          => 'required|string|max:60|alpha_dash|unique:users,username',
            'email'             => 'required|email|max:120|unique:users,email',
            'phone'             => ['required', 'string', 'max:25', Rule::unique('users', 'phone')],
            'password'          => 'required|string|min:6|confirmed',
            'pin'               => 'required|digits_between:4,6',
            'reseller_level_id' => 'nullable|exists:reseller_levels,id',
            'payment_method'    => 'nullable|string|max:50',
            'sender_number'     => 'nullable|string|max:25',
            'trx_id'            => 'nullable|string|max:100',
        ], [
            'nid_number.unique' => 'এই NID নম্বর দিয়ে ইতিমধ্যেই একটি অ্যাকাউন্ট রেজিস্ট্রেশন করা হয়েছে। দ্বিতীয়বার করা যাবে না।',
            'phone.unique'      => 'এই মোবাইল নম্বর দিয়ে ইতিমধ্যেই একটি অ্যাকাউন্ট রেজিস্ট্রেশন করা হয়েছে। দ্বিতীয়বার করা যাবে না।',
        ]);

        $pendingDuplicate = UserRegistrationRequest::where('status', 'pending_payment')
            ->where(function ($q) use ($data) {
                $q->where('nid_number', trim($data['nid_number']))
                    ->orWhere('phone', trim($data['phone']));
            })
            ->exists();

        if ($pendingDuplicate) {
            return back()->withInput()->with('error', 'এই NID বা মোবাইল নম্বর দিয়ে ইতিমধ্যেই একটি পেন্ডিং রেজিস্ট্রেশন রয়েছে।');
        }

        $level = !empty($data['reseller_level_id'])
            ? ResellerLevel::find($data['reseller_level_id'])
            : ResellerLevel::where('status', true)->orderBy('sort_order', 'asc')->first();

        $fee = $level ? (float) $level->registration_fee : 0.00;
        $pinHash = Hash::make($data['pin']);

        if ($fee <= 0) {
            $user = $this->activateUserFromRegistrationData([
                'name'              => trim($data['name']),
                'username'          => strtolower(trim($data['username'])),
                'email'             => strtolower(trim($data['email'])),
                'phone'             => trim($data['phone']),
                'nid_number'        => trim($data['nid_number']),
                'date_of_birth'     => $data['date_of_birth'],
                'password_hash'     => Hash::make($data['password']),
                'pin_hash'          => $pinHash,
                'reseller_level_id' => $level?->id,
                'registration_fee'  => 0.00,
                'payment_mode'      => 'free',
                'payment_ref'       => null,
            ]);

            $this->loginActivatedUserDirectly($user, $request);

            return redirect()->route('user.dashboard')->with('success', 'রেজিস্ট্রেশন সফল হয়েছে! অ্যাকাউন্ট Active করা হয়েছে।');
        }

        $method = (string) ($data['payment_method'] ?? 'appspay');

        if (str_starts_with($method, 'personal:')) {
            $provider = str_replace('personal:', '', $method);
            $trxUpper = strtoupper(trim((string) ($data['trx_id'] ?? '')));
            $senderNum = trim((string) ($data['sender_number'] ?? ''));

            if ($trxUpper === '' || $senderNum === '') {
                return back()->withInput()->with('error', 'রেজিস্ট্রেশন ফি পরিশোধের জন্য Sender Number এবং TrxID দিন।');
            }

            if (AddMoneyRequest::where('trx_id', $trxUpper)->where('status', 'completed')->exists()) {
                return back()->withInput()->with('error', 'এই TrxID টি ইতিমধ্যেই ব্যবহার করা হয়েছে।');
            }

            $pendingReg = UserRegistrationRequest::create([
                'name'              => trim($data['name']),
                'username'          => strtolower(trim($data['username'])),
                'email'             => strtolower(trim($data['email'])),
                'phone'             => trim($data['phone']),
                'nid_number'        => trim($data['nid_number']),
                'date_of_birth'     => $data['date_of_birth'],
                'password_hash'     => Hash::make($data['password']),
                'pin_hash'          => $pinHash,
                'reseller_level_id' => $level?->id,
                'registration_fee'  => $fee,
                'payment_mode'      => 'personal_auto',
                'payment_ref'       => $trxUpper,
                'is_paid'           => false,
                'status'            => 'pending_payment',
            ]);

            $addReq = AddMoneyRequest::create([
                'user_id'            => 0,
                'reseller_level_id'  => $level?->id,
                'mode'               => 'personal_auto',
                'provider'           => $provider,
                'wallet_type'        => 'main',
                'sender_number'      => $senderNum,
                'trx_id'             => $trxUpper,
                'amount'             => $fee,
                'commission_percent' => 0.00,
                'bonus_amount'       => 0.00,
                'total_credit'       => $fee,
                'status'             => 'pending',
                'admin_note'         => 'RegFee #' . $pendingReg->id,
            ]);

            $matched = $autoAddMoneyService->tryAutoVerifyPersonalRequest(
                $addReq,
                function () use ($pendingReg, $request) {
                    $user = $this->activateUserFromRegistrationData([
                        'name'              => $pendingReg->name,
                        'username'          => $pendingReg->username,
                        'email'             => $pendingReg->email,
                        'phone'             => $pendingReg->phone,
                        'nid_number'        => $pendingReg->nid_number,
                        'date_of_birth'     => $pendingReg->date_of_birth,
                        'password_hash'     => $pendingReg->password_hash,
                        'pin_hash'          => $pendingReg->pin_hash,
                        'reseller_level_id' => $pendingReg->reseller_level_id,
                        'registration_fee'  => $pendingReg->registration_fee,
                        'payment_mode'      => 'personal_auto',
                        'payment_ref'       => $pendingReg->payment_ref,
                    ], $pendingReg);

                    $this->loginActivatedUserDirectly($user, $request);
                }
            );

            if ($matched) {
                return redirect()->route('user.dashboard')->with('success', 'পেমেন্ট ভেরিফাই সম্পন্ন হয়েছে! অ্যাকাউন্ট Active করা হয়েছে।');
            }

            return back()->withInput()->with('error', 'পেমেন্ট SMS এখনো পাওয়া যায়নি বা Amount/TrxID মেলেনি। পেমেন্ট সম্পন্ন না হওয়া পর্যন্ত অ্যাকাউন্ট তৈরি হবে না।');
        }

        $gateway = PaymentGateway::where('code', $method)->where('status', true)->first()
            ?? PaymentGateway::where('status', true)->first();

        if (!$gateway) {
            return back()->withInput()->with('error', 'এই মুহূর্তে কোনো সক্রিয় পেমেন্ট গেটওয়ে পাওয়া যায়নি।');
        }

        $refCode = 'REG-' . strtoupper(Str::random(10));

        $pendingReg = UserRegistrationRequest::create([
            'name'              => trim($data['name']),
            'username'          => strtolower(trim($data['username'])),
            'email'             => strtolower(trim($data['email'])),
            'phone'             => trim($data['phone']),
            'nid_number'        => trim($data['nid_number']),
            'date_of_birth'     => $data['date_of_birth'],
            'password_hash'     => Hash::make($data['password']),
            'pin_hash'          => $pinHash,
            'reseller_level_id' => $level?->id,
            'registration_fee'  => $fee,
            'payment_mode'      => 'gateway_auto',
            'payment_ref'       => $refCode,
            'is_paid'           => false,
            'status'            => 'pending_payment',
        ]);

        $service = new AppsPayService($gateway);

        $result = $service->createPayment([
            'cus_name'    => $pendingReg->name,
            'cus_email'   => $pendingReg->email,
            'amount'      => $fee,
            'success_url' => url('/api/v1/payments/appspay/success?ref=' . urlencode($refCode)),
            'cancel_url'  => url('/api/v1/payments/appspay/cancel?ref=' . urlencode($refCode)),
            'webhook_url' => url('/api/v1/payments/appspay/webhook'),
            'meta_data'   => [
                'purpose'                  => GatewayTransaction::PURPOSE_REGISTRATION,
                'user_registration_req_id' => $pendingReg->id,
                'ref_code'                 => $refCode,
            ],
        ]);

        $invoiceId = $result['invoice_id'] ?? $refCode;

        GatewayTransaction::create([
            'payment_gateway_id' => $gateway->id,
            'invoice_id'         => $invoiceId,
            'wallet_type'        => 'main',
            'cus_name'           => $pendingReg->name,
            'cus_email'          => $pendingReg->email,
            'amount'             => $fee,
            'bonus_amount'       => 0.00,
            'total_credit'       => $fee,
            'payment_url'        => $result['payment_url'] ?? null,
            'gateway_status'     => $result['ok'] ? 'PENDING' : 'ERROR',
            'meta_data'          => [
                'purpose'                  => GatewayTransaction::PURPOSE_REGISTRATION,
                'user_registration_req_id' => $pendingReg->id,
                'ref_code'                 => $refCode,
            ],
            'raw_response'       => $result['raw'] ?? ['error' => $result['message'] ?? 'Error'],
        ]);

        if (!empty($invoiceId)) {
            $pendingReg->update(['payment_ref' => $invoiceId]);
        }

        if (!$result['ok'] || empty($result['payment_url'])) {
            $pendingReg->delete();
            return back()->withInput()->with('error', $result['message'] ?? 'পেমেন্ট গেটওয়ে চালু করা যায়নি। পেমেন্ট ছাড়া অ্যাকাউন্ট তৈরি হবে না।');
        }

        return redirect()->away($result['payment_url']);
    }

    /**
     * Log in the newly activated user directly into the dashboard session.
     */
    public function loginActivatedUserDirectly(User $user, ?Request $request = null): void
    {
        Auth::guard('web')->login($user, true);

        if ($request) {
            $this->issueDeviceCookie($request);
            $this->rememberQuickUsername($request, $user->username);
            if ($request->hasSession()) {
                $request->session()->regenerate();
                $request->session()->put('dashboard_pin_verified', true);
                $request->session()->forget('pending_pin_user_id');
            }
            $this->logLogin($user, $request, 'registration_auto');
        } elseif (session()->isStarted()) {
            session()->regenerate();
            session()->put('dashboard_pin_verified', true);
            session()->forget('pending_pin_user_id');
        }
    }

    public function activateUserFromRegistrationData(array $regData, ?UserRegistrationRequest $pendingReg = null): User
    {
        return DB::transaction(function () use ($regData, $pendingReg) {
            $nid = trim((string) ($regData['nid_number'] ?? ''));
            $phone = trim((string) ($regData['phone'] ?? ''));
            $email = strtolower(trim((string) ($regData['email'] ?? '')));
            $username = strtolower(trim((string) ($regData['username'] ?? '')));

            $existing = User::where(function ($q) use ($nid, $phone, $email, $username) {
                if ($nid !== '') {
                    $q->orWhere('nid_number', $nid);
                }
                if ($phone !== '') {
                    $q->orWhere('phone', $phone);
                }
                if ($email !== '') {
                    $q->orWhere('email', $email);
                }
                if ($username !== '') {
                    $q->orWhere('username', $username);
                }
            })->lockForUpdate()->first();

            if ($existing) {
                $existing->update([
                    'status'            => 'active',
                    'reseller_level_id' => $regData['reseller_level_id'] ?? $existing->reseller_level_id,
                ]);
                $user = $existing;
            } else {
                $user = User::create([
                    'name'              => $regData['name'],
                    'username'          => $username,
                    'email'             => $email,
                    'phone'             => $phone,
                    'nid_number'        => $nid,
                    'date_of_birth'     => $regData['date_of_birth'],
                    'password'          => $regData['password_hash'],
                    'pin'               => $regData['pin_hash'],
                    'reseller_level_id' => $regData['reseller_level_id'] ?? null,
                    'balance'           => 0.00,
                    'drive_balance'     => 0.00,
                    'status'            => 'active',
                ]);
            }

            if ($pendingReg) {
                $pendingReg->update([
                    'is_paid'         => true,
                    'status'          => 'approved',
                    'created_user_id' => $user->id,
                ]);

                if (!empty($pendingReg->payment_ref)) {
                    GatewayTransaction::where('invoice_id', $pendingReg->payment_ref)
                        ->whereNull('user_id')
                        ->update(['user_id' => $user->id]);
                }
            }

            if (session()->isStarted()) {
                $queue = session()->get('push_notifications', []);
                if (!is_array($queue)) {
                    $queue = [];
                }
                $queue[] = [
                    'user_id'    => $user->id,
                    'title'      => 'অ্যাকাউন্ট এক্টিভ হয়েছে!',
                    'body'       => 'আপনার রেজিস্ট্রেশন সম্পন্ন হয়েছে এবং অ্যাকাউন্ট Active করা হয়েছে।',
                    'message'    => 'আপনার রেজিস্ট্রেশন সম্পন্ন হয়েছে এবং অ্যাকাউন্ট Active করা হয়েছে।',
                    'url'        => route('user.dashboard'),
                    'created_at' => now()->toDateTimeString(),
                ];
                session()->put('push_notifications', array_slice($queue, -10));
            }

            return $user;
        });
    }

    /**
     * Activate a pending registration request once gateway or SMS payment is completed.
     */
    public function completePendingRegistrationPayment(int|string $registrationRequestIdOrRef, ?Request $request = null, bool $autoLogin = true): ?User
    {
        $pendingReg = is_int($registrationRequestIdOrRef)
            ? UserRegistrationRequest::find($registrationRequestIdOrRef)
            : UserRegistrationRequest::where('id', $registrationRequestIdOrRef)
                ->orWhere('payment_ref', (string) $registrationRequestIdOrRef)
                ->first();

        if (!$pendingReg) {
            return null;
        }

        if ($pendingReg->status === 'approved' && !empty($pendingReg->created_user_id)) {
            $existingUser = User::find($pendingReg->created_user_id);
            if ($existingUser) {
                $existingUser->update(['status' => 'active']);
                if ($autoLogin) {
                    $this->loginActivatedUserDirectly($existingUser, $request);
                }
                return $existingUser;
            }
        }

        $user = $this->activateUserFromRegistrationData([
            'name'              => $pendingReg->name,
            'username'          => $pendingReg->username,
            'email'             => $pendingReg->email,
            'phone'             => $pendingReg->phone,
            'nid_number'        => $pendingReg->nid_number,
            'date_of_birth'     => $pendingReg->date_of_birth,
            'password_hash'     => $pendingReg->password_hash,
            'pin_hash'          => $pendingReg->pin_hash,
            'reseller_level_id' => $pendingReg->reseller_level_id,
            'registration_fee'  => $pendingReg->registration_fee,
            'payment_mode'      => $pendingReg->payment_mode,
            'payment_ref'       => $pendingReg->payment_ref,
        ], $pendingReg);

        if ($autoLogin) {
            $this->loginActivatedUserDirectly($user, $request);
        }

        return $user;
    }

    public static function verifyTransactionPin(User $user, string $plainPin): bool
    {
        $storedPin = (string) ($user->pin ?? '');
        if ($storedPin === '') {
            return false;
        }

        return password_get_info($storedPin)['algo'] !== null
            ? Hash::check($plainPin, $storedPin)
            : hash_equals($storedPin, $plainPin);
    }

    /**
     * একমাত্র Logout করলে সেশন ও Remember টোকেন মুছে যাবে এবং FCM টোকেন নিষ্ক্রিয় হবে
     */
    public function logout(Request $request)
    {
        $userId = Auth::guard('web')->id();
        $fcmToken = trim((string) $request->input('fcm_token', ''));

        if ($fcmToken !== '' && Schema::hasTable('fcm_tokens')) {
            try {
                $query = DB::table('fcm_tokens')->where('fcm_token', $fcmToken);
                if ($userId) {
                    $query->where('user_id', $userId);
                }
                $query->update([
                    'is_active'  => 0,
                    'updated_at' => now(),
                ]);
            } catch (\Throwable $e) {
                Log::warning('Failed to deactivate FCM token on logout', ['user_id' => $userId, 'error' => $e->getMessage()]);
            }
        }

        Auth::guard('web')->logout();
        $request->session()->forget(['pending_pin_user_id', 'dashboard_pin_verified']);
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('user.login')->with('success', 'আপনি সফলভাবে লগআউট হয়েছেন।');
    }
}