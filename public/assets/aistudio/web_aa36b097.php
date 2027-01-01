<?php

use App\Http\Controllers\AppPortalController;
use App\Http\Controllers\User\AddMoneyController;
use App\Http\Controllers\User\AddUserController;
use App\Http\Controllers\User\AuthController;
use App\Http\Controllers\User\BkashController;
use App\Http\Controllers\User\DrivePackController;
use App\Http\Controllers\User\FlexiloadController;
use App\Http\Controllers\User\HistoryController;
use App\Http\Controllers\User\MyUsersController;
use App\Http\Controllers\User\NagadController;
use App\Http\Controllers\User\PayBillController;
use App\Http\Controllers\User\ProfileController;
use App\Http\Controllers\User\ReferralController;
use App\Http\Controllers\User\RegularPackController;
use App\Http\Controllers\User\RocketController;
use App\Http\Controllers\User\SendMoneyController;
use App\Models\PaymentGateway;
use App\Models\PersonalPaymentNumber;
use App\Models\ResellerLevel;
use App\Models\User;
use App\Services\AutoAddMoneyService;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Http\Middleware\VerifyCsrfToken;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;

if (!function_exists('demo5MaskToken')) {
    /**
     * Mask FCM token for safe logs/API responses (never leak full token).
     */
    function demo5MaskToken(string $token): string
    {
        return strlen($token) <= 16 ? $token : substr($token, 0, 16) . '...';
    }
}

if (!function_exists('demo5VerifyUserPin')) {
    /**
     * Verify user's stored PIN (supports bcrypt/argon2 hash or legacy plain PIN,
     * with raw DB fallback in case the Eloquent model hides/casts the pin column).
     */
    function demo5VerifyUserPin(?User $user, string $plainPin): bool
    {
        $plainPin = trim($plainPin);
        if ($user === null || $plainPin === '') {
            return false;
        }

        $storedPin = (string) ($user->pin ?? '');
        if ($storedPin === '') {
            $rawPin = DB::table('users')->where('id', $user->id)->value('pin');
            $storedPin = (string) ($rawPin ?? '');
        }

        if ($storedPin === '') {
            return false;
        }

        $info = password_get_info($storedPin);
        if (!empty($info['algo'])) {
            return Hash::check($plainPin, $storedPin);
        }

        return hash_equals($storedPin, $plainPin);
    }
}

if (!function_exists('demo5BindSingleFcmToken')) {
    /**
     * Core single-token-per-device persistence matching fcm_tokens.
     * Preserves original created_at, protects Admin Web Push tokens on shared
     * browsers/devices, handles cross-user device switching safely, and never
     * stores push notifications in the database.
     *
     * @return array{ok:bool, reused:bool, code:int, message:string, token_prefix?:string}
     */
    function demo5BindSingleFcmToken(User $user, Request $request): array
    {
        $rawToken = (string) ($request->input('fcm_token') ?? $request->input('token') ?? '');
        $token = trim($rawToken);

        if ($token === '' || strlen($token) < 20 || strlen($token) > 512) {
            return [
                'ok'      => false,
                'reused'  => false,
                'code'    => 422,
                'message' => 'Invalid FCM token format.',
            ];
        }

        $platformRaw = strtolower(trim((string) $request->input('platform', 'android')));
        $platform = in_array($platformRaw, ['android', 'ios', 'web', 'app'], true) ? $platformRaw : 'android';

        $deviceIdRaw = trim((string) $request->input('device_id', ''));
        $deviceId = $deviceIdRaw !== '' ? mb_substr($deviceIdRaw, 0, 191) : null;

        $deviceNameRaw = trim((string) $request->input('device_name', ''));
        $deviceName = $deviceNameRaw !== '' ? mb_substr($deviceNameRaw, 0, 191) : null;

        $appVersionRaw = trim((string) $request->input('app_version', ''));
        $appVersion = $appVersionRaw !== '' ? mb_substr($appVersionRaw, 0, 50) : null;

        $hasAdminId = Schema::hasColumn('fcm_tokens', 'admin_id');
        $hasIsAdmin = Schema::hasColumn('fcm_tokens', 'is_admin');

        $now = now();
        $tokenPrefix = demo5MaskToken($token);

        try {
            $reused = DB::transaction(function () use (
                $user,
                $token,
                $platform,
                $deviceId,
                $deviceName,
                $appVersion,
                $hasAdminId,
                $hasIsAdmin,
                $now
            ): bool {
                // Deactivate older active USER tokens belonging to the exact same physical device.
                // Never deactivate Admin Panel Web Push tokens if testing User Panel in same browser.
                if ($deviceId !== null) {
                    $deactivate = DB::table('fcm_tokens')
                        ->where('device_id', $deviceId)
                        ->where('fcm_token', '!=', $token)
                        ->where('is_active', 1);

                    if ($hasAdminId) {
                        $deactivate->whereNull('admin_id');
                    }
                    if ($hasIsAdmin) {
                        $deactivate->where(function ($q) {
                            $q->whereNull('is_admin')->orWhere('is_admin', 0);
                        });
                    }

                    $deactivate->update([
                        'is_active'  => 0,
                        'updated_at' => $now,
                    ]);
                }

                $existing = DB::table('fcm_tokens')
                    ->where('fcm_token', $token)
                    ->lockForUpdate()
                    ->first();

                if ($existing !== null) {
                    // Never hijack an Admin token row from user endpoints
                    $isAdminRow = ($hasAdminId && !empty($existing->admin_id))
                        || ($hasIsAdmin && (int) ($existing->is_admin ?? 0) === 1);
                    if ($isAdminRow) {
                        return true;
                    }

                    $sameOwner      = (int) $existing->user_id === (int) $user->id;
                    $sameActive     = (int) $existing->is_active === 1;
                    $samePlatform   = (string) ($existing->platform ?? '') === $platform;
                    $sameDeviceId   = $deviceId === null || ($existing->device_id ?? null) === $deviceId;
                    $sameDeviceName = $deviceName === null || ($existing->device_name ?? null) === $deviceName;
                    $sameVersion    = $appVersion === null || ($existing->app_version ?? null) === $appVersion;
                    $noError        = ($existing->last_error ?? null) === null || $existing->last_error === '';

                    if ($sameOwner && $sameActive && $samePlatform && $sameDeviceId && $sameDeviceName && $sameVersion && $noError) {
                        return true;
                    }

                    DB::table('fcm_tokens')
                        ->where('id', $existing->id)
                        ->update([
                            'user_id'      => $user->id,
                            'platform'     => $platform,
                            'device_id'    => $deviceId ?? $existing->device_id,
                            'device_name'  => $deviceName ?? $existing->device_name,
                            'app_version'  => $appVersion ?? $existing->app_version,
                            'is_active'    => 1,
                            'last_error'   => null,
                            'last_used_at' => $now,
                            'updated_at'   => $now,
                        ]);

                    return false;
                }

                try {
                    DB::table('fcm_tokens')->insert([
                        'user_id'      => $user->id,
                        'fcm_token'    => $token,
                        'platform'     => $platform,
                        'device_id'    => $deviceId,
                        'device_name'  => $deviceName,
                        'app_version'  => $appVersion,
                        'is_active'    => 1,
                        'last_error'   => null,
                        'last_used_at' => $now,
                        'created_at'   => $now,
                        'updated_at'   => $now,
                    ]);
                } catch (QueryException $qe) {
                    if ((string) $qe->getCode() === '23000') {
                        $updateRace = DB::table('fcm_tokens')->where('fcm_token', $token);
                        if ($hasAdminId) {
                            $updateRace->whereNull('admin_id');
                        }
                        if ($hasIsAdmin) {
                            $updateRace->where(function ($q) {
                                $q->whereNull('is_admin')->orWhere('is_admin', 0);
                            });
                        }
                        $updateRace->update([
                            'user_id'      => $user->id,
                            'platform'     => $platform,
                            'device_id'    => $deviceId,
                            'device_name'  => $deviceName,
                            'app_version'  => $appVersion,
                            'is_active'    => 1,
                            'last_error'   => null,
                            'last_used_at' => $now,
                            'updated_at'   => $now,
                        ]);
                    } else {
                        throw $qe;
                    }
                }

                return false;
            }, 3);

            $request->session()->put('mubk_synced_fcm_token', hash('sha256', $user->id . '|' . $token));

            return [
                'ok'           => true,
                'reused'       => $reused,
                'code'         => 200,
                'message'      => $reused ? 'FCM token already active (reused).' : 'FCM token registered successfully.',
                'token_prefix' => $tokenPrefix,
            ];
        } catch (\Throwable $e) {
            Log::error('FCM token sync failed', [
                'user_id'      => $user->id,
                'token_prefix' => $tokenPrefix,
                'error'        => $e->getMessage(),
            ]);

            return [
                'ok'      => false,
                'reused'  => false,
                'code'    => 500,
                'message' => 'Unable to sync FCM token.',
            ];
        }
    }
}

if (!function_exists('demo5SaveSingleFcmToken')) {
    function demo5SaveSingleFcmToken(Request $request): JsonResponse
    {
        /** @var User|null $user */
        $user = $request->user('web') ?? Auth::guard('web')->user();
        if (!$user) {
            return response()->json([
                'status'  => false,
                'ok'      => false,
                'message' => 'Unauthorized',
            ], 401);
        }

        $result = demo5BindSingleFcmToken($user, $request);

        $payload = [
            'status'  => $result['ok'],
            'ok'      => $result['ok'],
            'reused'  => $result['reused'],
            'message' => $result['message'],
        ];
        if (isset($result['token_prefix'])) {
            $payload['token_prefix'] = $result['token_prefix'];
        }

        return response()->json($payload, $result['code'])
            ->header('Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0');
    }
}

if (!function_exists('demo5DeactivateFcmToken')) {
    function demo5DeactivateFcmToken(Request $request): JsonResponse
    {
        /** @var User|null $user */
        $user = $request->user('web') ?? Auth::guard('web')->user();
        if (!$user) {
            return response()->json([
                'status'  => false,
                'ok'      => false,
                'message' => 'Unauthorized',
            ], 401);
        }

        $token = trim((string) ($request->input('fcm_token') ?? $request->input('token') ?? ''));
        $deviceId = trim((string) $request->input('device_id', ''));

        if ($token === '' && $deviceId === '') {
            return response()->json([
                'status'  => false,
                'ok'      => false,
                'message' => 'fcm_token or device_id is required.',
            ], 422);
        }

        try {
            $query = DB::table('fcm_tokens')->where('user_id', $user->id);

            if ($token !== '' && $deviceId !== '') {
                $query->where(function ($sub) use ($token, $deviceId) {
                    $sub->where('fcm_token', $token)->orWhere('device_id', $deviceId);
                });
            } elseif ($token !== '') {
                $query->where('fcm_token', $token);
            } else {
                $query->where('device_id', $deviceId);
            }

            $affected = $query->update([
                'is_active'  => 0,
                'updated_at' => now(),
            ]);

            $request->session()->forget('mubk_synced_fcm_token');

            return response()->json([
                'status'      => true,
                'ok'          => true,
                'deactivated' => $affected,
                'message'     => 'FCM token deactivated.',
            ]);
        } catch (\Throwable $e) {
            Log::warning('FCM token deactivation failed', [
                'user_id' => $user->id,
                'error'   => $e->getMessage(),
            ]);

            return response()->json([
                'status'  => false,
                'ok'      => false,
                'message' => 'Unable to deactivate FCM token.',
            ], 500);
        }
    }
}

if (!function_exists('demo5DashboardPlaceholder')) {
    function demo5DashboardPlaceholder(Request $request, string $moduleTitle, string $routeName)
    {
        if ($request->expectsJson() || $request->ajax()) {
            return response()->json([
                'ok'      => true,
                'module'  => $moduleTitle,
                'route'   => $routeName,
                'message' => $moduleTitle . ' মডিউল শীঘ্রই যুক্ত করা হচ্ছে।',
            ]);
        }

        return redirect()
            ->route('user.dashboard')
            ->with('info', $moduleTitle . ' মডিউলটি প্রস্তুত করা হচ্ছে।');
    }
}

// =========================================================================
// Firebase Cloud Messaging Web Push Service Worker (MUST live at domain root)
// Works for Admin Panel background push notifications even when Chrome is closed.
// Reads public Web SDK config strictly from config/firebase.php (.env).
// =========================================================================
Route::get('/firebase-messaging-sw.js', function () {
    $cfg = [
        'apiKey'            => (string) config('firebase.web.api_key', ''),
        'authDomain'        => (string) config('firebase.web.auth_domain', ''),
        'projectId'         => (string) config('firebase.web.project_id', config('firebase.project_id', '')),
        'storageBucket'     => (string) config('firebase.web.storage_bucket', ''),
        'messagingSenderId' => (string) config('firebase.web.messaging_sender_id', ''),
        'appId'             => (string) config('firebase.web.app_id', ''),
    ];

    $iconPath = ltrim((string) config('firebase.web.icon_path', 'images/logo.png'), '/');
    $iconUrl  = asset($iconPath);

    $jsonFlags  = JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP;
    $cfgJson    = json_encode($cfg, $jsonFlags);
    $iconJson   = json_encode($iconUrl, $jsonFlags);
    $originJson = json_encode(rtrim(url('/'), '/'), $jsonFlags);

    $js = <<<JS
importScripts('https://www.gstatic.com/firebasejs/10.14.1/firebase-app-compat.js');
importScripts('https://www.gstatic.com/firebasejs/10.14.1/firebase-messaging-compat.js');

const firebaseCfg = {$cfgJson};
const defaultIcon = {$iconJson};
const appOrigin = {$originJson};

function safeTargetUrl(raw) {
    try {
        const parsed = new URL(raw || '/admin/pending-requests', appOrigin);
        if (parsed.origin === appOrigin) {
            return parsed.href;
        }
    } catch (_) {}
    return appOrigin + '/admin/pending-requests';
}

if (firebaseCfg.apiKey && firebaseCfg.messagingSenderId && firebaseCfg.appId) {
    firebase.initializeApp(firebaseCfg);
    const messaging = firebase.messaging();

    messaging.onBackgroundMessage(function (payload) {
        const n = (payload && payload.notification) || {};
        const d = (payload && payload.data) || {};

        const title = n.title || d.title || 'নতুন রিকোয়েস্ট এসেছে!';
        const body = n.body || d.body || 'এডমিন প্যানেলে নতুন পেন্ডিং রিকোয়েস্ট রয়েছে।';
        const targetUrl = safeTargetUrl(d.url || '/admin/pending-requests');
        const reqKey = d.request_type ? (d.request_type + '-' + (d.request_id || Date.now())) : ('alert-' + Date.now());

        return self.registration.showNotification(title, {
            body: body,
            icon: n.icon || defaultIcon,
            badge: n.badge || defaultIcon,
            tag: 'adm-' + reqKey,
            renotify: true,
            requireInteraction: true,
            vibrate: [200, 100, 200],
            data: { url: targetUrl },
        });
    });
}

self.addEventListener('notificationclick', function (event) {
    event.notification.close();
    const targetUrl = safeTargetUrl(event.notification.data && event.notification.data.url);

    event.waitUntil(
        clients.matchAll({ type: 'window', includeUncontrolled: true }).then(function (clientList) {
            for (const client of clientList) {
                if (client.url.startsWith(appOrigin + '/admin') && 'focus' in client) {
                    if ('navigate' in client) {
                        client.navigate(targetUrl);
                    }
                    return client.focus();
                }
            }
            if (clients.openWindow) {
                return clients.openWindow(targetUrl);
            }
        })
    );
});
JS;

    return response($js, 200, [
        'Content-Type'           => 'application/javascript; charset=utf-8',
        'Service-Worker-Allowed' => '/',
        'Cache-Control'          => 'no-cache, no-store, must-revalidate, max-age=0',
    ]);
})->name('firebase.sw');

// =========================================================================
// Login Route Alias & Public Referral Invite Redirect
// =========================================================================
Route::get('/login', fn () => redirect()->route('user.login'))->name('login');

Route::get('/ref/{code}', function (Request $request, string $code) {
    $clean = trim($code);
    $request->session()->put('pending_ref_code', $clean);
    return redirect()->route('user.register', ['ref' => $clean]);
})->where('code', '[A-Za-z0-9_\-]{3,40}')->name('referral.invite');

// Authenticated API alias for Android WebView token sync
Route::post('/api/fcm-token', fn (Request $request) => demo5SaveSingleFcmToken($request))
    ->withoutMiddleware([VerifyCsrfToken::class])
    ->middleware(['auth:web', 'throttle:30,1'])
    ->name('api.fcm-token.store');

// =========================================================================
// Public Pages
// =========================================================================
Route::get('/', fn () => view('user.home'))->name('home');
Route::get('/about', fn () => view('user.pages.about'))->name('about');
Route::get('/contact', fn () => view('user.pages.contact'))->name('contact');

// =========================================================================
// Play-Store Style User App Download Portal (/uaer-apps & /app)
// =========================================================================
Route::prefix('uaer-apps')->name('user.uaer-apps.')->group(function () {
    Route::get('/', [AppPortalController::class, 'show'])->name('portal');
    Route::get('/download', [AppPortalController::class, 'download'])->name('download');
    Route::post('/review', [AppPortalController::class, 'storeReview'])->name('review');
    Route::get('/check-update', [AppPortalController::class, 'checkUpdate'])->name('check-update');
});

Route::prefix('app')->name('user.app.')->group(function () {
    Route::get('/', [AppPortalController::class, 'show'])->name('portal');
    Route::get('/download', [AppPortalController::class, 'download'])->name('download');
    Route::post('/review', [AppPortalController::class, 'storeReview'])->name('review');
    Route::get('/check-update', [AppPortalController::class, 'checkUpdate'])->name('check-update');
});

// =========================================================================
// User Portal Routes (/user)
// =========================================================================
Route::prefix('user')->name('user.')->group(function () {

    // ---------------------------------------------------------------------
    // Authentication, PIN Verify, Fingerprint & Registration Routes
    // ---------------------------------------------------------------------
    Route::get('/login', fn (Request $request) => app(AuthController::class)->showLoginForm($request))
        ->name('login');

    Route::post('/login', function (Request $request) {
        $request->session()->forget(['dashboard_pin_verified', 'pending_pin_user_id', 'mubk_synced_fcm_token']);
        $response = app(AuthController::class)->login($request);

        /** @var User|null $authUser */
        $authUser = Auth::guard('web')->user();
        if ($authUser && ($request->filled('fcm_token') || $request->filled('token'))) {
            demo5BindSingleFcmToken($authUser, $request);
        }

        return $response;
    })->middleware('throttle:15,1')->name('login.submit');

    Route::get('/pin-verify', fn (Request $request) => app(AuthController::class)->showPinVerifyForm($request))
        ->name('pin.verify');

    Route::post('/pin-verify', function (Request $request) {
        $response = app(AuthController::class)->verifyPin($request);

        /** @var User|null $authUser */
        $authUser = Auth::guard('web')->user();
        if ($authUser && ($request->filled('fcm_token') || $request->filled('token'))) {
            demo5BindSingleFcmToken($authUser, $request);
        }

        return $response;
    })->middleware('throttle:15,1')->name('pin.verify.submit');

    Route::get('/quick-pin-login', fn (Request $request) => app(AuthController::class)->showPinVerifyForm($request))
        ->name('login.quick-pin.form');

    Route::post('/quick-pin-login', function (Request $request) {
        $request->session()->forget(['dashboard_pin_verified', 'mubk_synced_fcm_token']);
        $response = app(AuthController::class)->quickPinLogin($request);

        /** @var User|null $authUser */
        $authUser = Auth::guard('web')->user();
        if ($authUser && ($request->filled('fcm_token') || $request->filled('token'))) {
            demo5BindSingleFcmToken($authUser, $request);
        }

        return $response;
    })->middleware('throttle:15,1')->name('login.quick-pin');

    Route::post('/fingerprint-login', function (Request $request) {
        $request->session()->forget('mubk_synced_fcm_token');
        $response = app(AuthController::class)->biometricLogin($request);

        /** @var User|null $authUser */
        $authUser = Auth::guard('web')->user();
        if ($authUser && ($request->filled('fcm_token') || $request->filled('token'))) {
            demo5BindSingleFcmToken($authUser, $request);
        }

        return $response;
    })->middleware('throttle:15,1')->name('login.fingerprint');

    Route::get('/register', [AuthController::class, 'showRegisterForm'])->name('register');
    Route::post('/register', [AuthController::class, 'register'])
        ->middleware('throttle:15,1')
        ->name('register.submit');

    // =====================================================================
    // Authenticated User Dashboard & All Module Routes
    // =====================================================================
    Route::middleware('auth:web')->group(function () {

        Route::post('/biometric/register', [AuthController::class, 'registerBiometric'])->name('biometric.register');

        // -----------------------------------------------------------------
        // Single-Token FCM Sync (Zero DB Notification Writes)
        // -----------------------------------------------------------------
        Route::post('/fcm-token', fn (Request $request) => demo5SaveSingleFcmToken($request))
            ->middleware('throttle:30,1')
            ->name('fcm-token.store');

        Route::get('/fcm-token/status', function (Request $request) {
            /** @var User|null $user */
            $user = $request->user('web') ?? Auth::guard('web')->user();
            if (!$user) {
                return response()->json(['status' => false, 'active' => false], 401);
            }

            $row = DB::table('fcm_tokens')
                ->where('user_id', $user->id)
                ->where('is_active', 1)
                ->orderByDesc('last_used_at')
                ->orderByDesc('id')
                ->first(['fcm_token', 'platform', 'device_id', 'app_version', 'last_used_at']);

            return response()->json([
                'status'       => true,
                'active'       => $row !== null,
                'token_prefix' => $row ? demo5MaskToken((string) $row->fcm_token) : null,
                'platform'     => $row->platform ?? null,
                'device_id'    => $row->device_id ?? null,
                'app_version'  => $row->app_version ?? null,
                'last_used_at' => $row->last_used_at ?? null,
            ])->header('Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0');
        })->name('fcm-token.status');

        Route::post('/fcm-token/deactivate', fn (Request $request) => demo5DeactivateFcmToken($request))
            ->middleware('throttle:30,1')
            ->name('fcm-token.deactivate');

        Route::post('/device/fcm-token', fn (Request $request) => demo5SaveSingleFcmToken($request))
            ->middleware('throttle:30,1')
            ->name('device.fcm-token.store');

        Route::delete('/device/fcm-token', fn (Request $request) => demo5DeactivateFcmToken($request))
            ->middleware('throttle:30,1')
            ->name('device.fcm-token.destroy');

        // -----------------------------------------------------------------
        // 0. Dashboard Main View (/user/dashboard) — Always Fresh, No-Store
        // -----------------------------------------------------------------
        Route::get('/dashboard', function (Request $request) {
            if (!$request->session()->get('dashboard_pin_verified', false)) {
                $user = Auth::guard('web')->user();
                $request->session()->put('pending_pin_user_id', $user?->id);
                return redirect()->route('user.pin.verify');
            }

            $orderCol = Schema::hasColumn('reseller_levels', 'sort_order') ? 'sort_order' : 'rank_order';
            $freshUser = Auth::guard('web')->user()?->fresh();

            if ($freshUser) {
                $rawRow = DB::table('users')->where('id', $freshUser->id)->first();
                if ($rawRow) {
                    foreach ([
                        'balance',
                        'drive_balance',
                        'bank_balance',
                        'avatar',
                        'profile_photo_path',
                        'profile_photo',
                        'photo',
                        'referral_code',
                        'ref_code',
                    ] as $col) {
                        if (property_exists($rawRow, $col)) {
                            $freshUser->setAttribute($col, $rawRow->{$col});
                        }
                    }
                }
            }

            return response()->view('user.dashboard.index', [
                'user'            => $freshUser,
                'levels'          => ResellerLevel::where('status', true)->orderBy($orderCol, 'asc')->orderBy('id', 'asc')->get(),
                'gateways'        => PaymentGateway::where('status', true)->orderBy('id', 'asc')->get(),
                'personalNumbers' => PersonalPaymentNumber::active()->orderBy('id', 'asc')->get(),
            ])
                ->header('Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0')
                ->header('Pragma', 'no-cache')
                ->header('Expires', '0');
        })->name('dashboard');

        // -----------------------------------------------------------------
        // 0.1 Live Wallet Balance API (/user/live-balance)
        // -----------------------------------------------------------------
        Route::get('/live-balance', function () {
            $user = Auth::guard('web')->user();
            if (!$user) {
                return response()->json(['ok' => false, 'message' => 'Unauthenticated'], 401);
            }

            $row = DB::table('users')->where('id', $user->id)->first();

            $main       = ($row && property_exists($row, 'balance')) ? round((float) ($row->balance ?? 0), 2) : 0.00;
            $drive      = ($row && property_exists($row, 'drive_balance')) ? round((float) ($row->drive_balance ?? 0), 2) : 0.00;
            $hasBankCol = $row !== null && property_exists($row, 'bank_balance');
            $bank       = $hasBankCol ? round((float) ($row->bank_balance ?? 0), 2) : 0.00;

            return response()->json([
                'ok'            => true,
                'main'          => '৳ ' . number_format($main, 2),
                'bank'          => '৳ ' . number_format($bank, 2),
                'drive'         => '৳ ' . number_format($drive, 2),
                'main_raw'      => $main,
                'bank_raw'      => $bank,
                'drive_raw'     => $drive,
                'balance'       => $main,
                'drive_balance' => $drive,
                'bank_balance'  => $bank,
                'has_bank_col'  => $hasBankCol,
            ])
                ->header('Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0')
                ->header('Pragma', 'no-cache')
                ->header('Expires', '0');
        })->name('live-balance');

        // User Panel Navigation Pages
        Route::view('/services', 'user.services.index')->name('services');
        Route::view('/tally-khata', 'user.tally-khata.index')->name('tally-khata');

        // Dashboard & Service PIN Verification APIs
        Route::post('/verify-dashboard-pin', function (Request $request) {
            $request->validate([
                'pin' => ['required', 'string', 'min:4', 'max:6'],
            ]);

            /** @var User|null $user */
            $user = Auth::guard('web')->user();

            if (!demo5VerifyUserPin($user, (string) $request->input('pin'))) {
                return response()->json([
                    'verified' => false,
                    'message'  => 'ভুল Security PIN দিয়েছেন! সঠিক PIN দিন।',
                ], 422);
            }

            $request->session()->put('dashboard_pin_verified', true);

            return response()->json(['verified' => true]);
        })->middleware('throttle:20,1')->name('dashboard.pin.verify');

        Route::post('/verify-request-pin', function (Request $request) {
            $request->validate([
                'pin'     => ['required', 'string', 'min:4', 'max:6'],
                'service' => ['nullable', 'string', 'max:100'],
            ]);

            /** @var User|null $user */
            $user = Auth::guard('web')->user();

            if (!demo5VerifyUserPin($user, (string) $request->input('pin'))) {
                return response()->json([
                    'verified' => false,
                    'message'  => 'ভুল PIN! সঠিক Security PIN দিন।',
                ], 422);
            }

            return response()->json(['verified' => true]);
        })->middleware('throttle:20,1')->name('request.pin.verify');

        // Reseller Level Upgrade (Atomic lockForUpdate inside DB::transaction)
        Route::post('/upgrade-level', function (Request $request) {
            $request->validate([
                'reseller_level_id' => ['required', 'integer'],
                'pin'               => ['required', 'string', 'min:4', 'max:6'],
            ]);

            /** @var User|null $user */
            $user = Auth::guard('web')->user();

            if (!demo5VerifyUserPin($user, (string) $request->input('pin'))) {
                return back()->with('error', 'ভুল Security PIN দিয়েছেন! লেভেল আপডেট হয়নি।');
            }

            $targetLevel = DB::table('reseller_levels')->where('id', $request->reseller_level_id)->first();
            if (!$targetLevel) {
                return back()->with('error', 'নির্বাচিত লেভেলটি পাওয়া যায়নি।');
            }

            $charge = (float) ($targetLevel->registration_fee ?? 0);

            $outcome = DB::transaction(function () use ($user, $targetLevel, $charge) {
                $lockedUser = DB::table('users')
                    ->where('id', $user->id)
                    ->lockForUpdate()
                    ->first();

                if (!$lockedUser) {
                    return ['ok' => false, 'message' => 'অ্যাকাউন্ট পাওয়া যায়নি।'];
                }

                if ((int) ($lockedUser->reseller_level_id ?? 0) === (int) $targetLevel->id) {
                    return ['ok' => false, 'message' => 'আপনি ইতিমধ্যেই এই লেভেলে Active আছেন।'];
                }

                $currentBalance = (float) ($lockedUser->balance ?? 0);
                if ($charge > 0 && $currentBalance < $charge) {
                    return [
                        'ok'      => false,
                        'message' => 'পর্যাপ্ত Main Balance নেই! প্রয়োজন: ৳' . number_format($charge, 2),
                    ];
                }

                if ($charge > 0) {
                    $affected = DB::table('users')
                        ->where('id', $lockedUser->id)
                        ->where('balance', '>=', $charge)
                        ->decrement('balance', $charge);

                    if ($affected === 0) {
                        return [
                            'ok'      => false,
                            'message' => 'পর্যাপ্ত Main Balance নেই! প্রয়োজন: ৳' . number_format($charge, 2),
                        ];
                    }
                }

                DB::table('users')
                    ->where('id', $lockedUser->id)
                    ->update([
                        'reseller_level_id' => $targetLevel->id,
                        'updated_at'        => now(),
                    ]);

                return [
                    'ok'      => true,
                    'message' => 'অভিনন্দন! আপনার অ্যাকাউন্ট ' . strtoupper((string) $targetLevel->name) . ' লেভেলে আপডেট হয়েছে।',
                ];
            });

            return $outcome['ok']
                ? back()->with('success', $outcome['message'])
                : back()->with('error', $outcome['message']);
        })->name('level.upgrade');


        // =================================================================
        // SECTION 1: Wallet & User Management Icons
        // =================================================================
        Route::get('/add-money', [AddMoneyController::class, 'index'])->name('add-money');

        Route::post('/add-money', function (Request $request) {
            $mergeData = [];

            if ($request->filled('payment_method') && !$request->filled('add_method')) {
                $rawMethod = strtolower(trim((string) $request->input('payment_method')));
                $mergeData['add_method'] = str_starts_with($rawMethod, 'personal') ? 'personal' : 'gateway';

                if (!$request->filled('provider')) {
                    if (str_contains($rawMethod, 'nagad')) {
                        $mergeData['provider'] = 'nagad';
                    } elseif (str_contains($rawMethod, 'rocket')) {
                        $mergeData['provider'] = 'rocket';
                    } else {
                        $mergeData['provider'] = 'bkash';
                    }
                }
            }

            if ($request->filled('wallet_type')) {
                $wt = strtolower(trim((string) $request->input('wallet_type')));
                $mergeData['wallet_type'] = in_array($wt, ['drive', 'main'], true) ? $wt : 'main';
            }

            if (!empty($mergeData)) {
                $request->merge($mergeData);
            }

            if ($request->filled('pin')) {
                /** @var User|null $user */
                $user = Auth::guard('web')->user();
                if (!demo5VerifyUserPin($user, (string) $request->input('pin'))) {
                    return back()->withInput()->with('error', 'ভুল Security PIN দিয়েছেন! Add Balance বাতিল হয়েছে।');
                }
            }

            return app(AddMoneyController::class)->initiate($request, app(AutoAddMoneyService::class));
        })->name('add-money.submit');

        Route::post('/add-money/initiate', [AddMoneyController::class, 'initiate'])->name('add-money.initiate');
        Route::get('/add-money/verify/{ref}', [AddMoneyController::class, 'verify'])->name('add-money.verify');

        Route::get('/send-money', [SendMoneyController::class, 'index'])->name('send-money');
        Route::post('/send-money', [SendMoneyController::class, 'store'])->name('send-money.store');
        Route::get('/check-username', [SendMoneyController::class, 'checkUsername'])->name('check-username');

        Route::get('/add-user', [AddUserController::class, 'index'])->name('add-user');
        Route::post('/add-user', [AddUserController::class, 'store'])->name('add-user.store');
        Route::get('/add-user/check', [AddUserController::class, 'checkAvailability'])->name('add-user.check');

        Route::get('/my-users', [MyUsersController::class, 'index'])->name('my-users');
        Route::get('/users', [MyUsersController::class, 'index'])->name('users');
        Route::put('/users/{id}', [MyUsersController::class, 'update'])->name('users.update');


        // =================================================================
        // SECTION 2: Recharge, Mobile Banking & Pay Bill Routes
        // =================================================================
        Route::prefix('flexiload')->name('flexiload.')->group(function () {
            Route::get('/', [FlexiloadController::class, 'index'])->name('index');
            Route::post('/', [FlexiloadController::class, 'store'])
                ->middleware('throttle:20,1')
                ->name('store');
            Route::get('/history', [FlexiloadController::class, 'history'])->name('history');
            Route::get('/{id}', [FlexiloadController::class, 'show'])->name('show');
        });

        Route::get('/drive-pack', [DrivePackController::class, 'index'])->name('drive-pack');
        Route::post('/drive-pack', [DrivePackController::class, 'store'])
            ->middleware('throttle:10,1')
            ->name('drive-pack.store');

        Route::get('/history', [HistoryController::class, 'index'])->name('history');

        Route::get('/regular-pack', [RegularPackController::class, 'index'])->name('regular-pack');
        Route::post('/regular-pack', [RegularPackController::class, 'store'])
            ->middleware('throttle:15,1')
            ->name('regular-pack.store');

        Route::get('/bkash', [BkashController::class, 'index'])->name('bkash');
        Route::prefix('bkash')->name('bkash.')->group(function () {
            Route::get('/', [BkashController::class, 'index'])->name('index');
            Route::post('/store', [BkashController::class, 'store'])
                ->middleware('throttle:15,1')
                ->name('store');
        });

        Route::get('/nagad', [NagadController::class, 'index'])->name('nagad');
        Route::prefix('nagad')->name('nagad.')->group(function () {
            Route::get('/', [NagadController::class, 'index'])->name('index');
            Route::post('/store', [NagadController::class, 'store'])
                ->middleware('throttle:15,1')
                ->name('store');
        });

        Route::get('/rocket', [RocketController::class, 'index'])->name('rocket');
        Route::prefix('rocket')->name('rocket.')->group(function () {
            Route::get('/', [RocketController::class, 'index'])->name('index');
            Route::post('/store', [RocketController::class, 'store'])
                ->middleware('throttle:15,1')
                ->name('store');
        });

        // Pay Bill Module (Manual Queue + Digital Receipt + Auto Pay)
        Route::get('/pay-bill', [PayBillController::class, 'index'])->name('pay-bill');
        Route::prefix('pay-bill')->name('pay-bill.')->group(function () {
            Route::post('/', [PayBillController::class, 'store'])
                ->middleware('throttle:15,1')
                ->name('store');
            Route::get('/receipt/{trxId}', [PayBillController::class, 'receipt'])
                ->where('trxId', '[A-Za-z0-9\-]+')
                ->name('receipt');
            Route::get('/history', [PayBillController::class, 'history'])->name('history');
            Route::post('/auto-pay', [PayBillController::class, 'saveAutoPay'])
                ->middleware('throttle:20,1')
                ->name('auto-pay.save');
            Route::delete('/auto-pay/{id}', [PayBillController::class, 'deleteAutoPay'])
                ->whereNumber('id')
                ->name('auto-pay.delete');
        });


        // =================================================================
        // SECTION 3: Link & Service Icons
        // =================================================================
        Route::get('/whatsapp', fn (Request $r) => demo5DashboardPlaceholder($r, 'WhatsApp', 'user.whatsapp'))->name('whatsapp');
        Route::get('/telegram', fn (Request $r) => demo5DashboardPlaceholder($r, 'Telegram', 'user.telegram'))->name('telegram');
        Route::get('/youtube', fn (Request $r) => demo5DashboardPlaceholder($r, 'YouTube', 'user.youtube'))->name('youtube');
        Route::get('/shopping', fn (Request $r) => demo5DashboardPlaceholder($r, 'Shopping', 'user.shopping'))->name('shopping');


        // =================================================================
        // SECTION 4: Profile, Profile Photo, Referral Code & Security
        // =================================================================
        Route::get('/profile', [ProfileController::class, 'index'])->name('profile');
        Route::prefix('profile')->name('profile.')->group(function () {
            Route::put('/', [ProfileController::class, 'update'])
                ->middleware('throttle:15,1')
                ->name('update');
            Route::post('/photo', [ProfileController::class, 'updatePhoto'])
                ->middleware('throttle:10,1')
                ->name('photo.update');
            Route::delete('/photo', [ProfileController::class, 'deletePhoto'])
                ->middleware('throttle:10,1')
                ->name('photo.delete');
        });

        // Referral / Reference Code Module
        Route::get('/referral', [ReferralController::class, 'index'])->name('referral');
        Route::get('/reference', fn () => redirect()->route('user.referral'))->name('reference');
        Route::prefix('referral')->name('referral.')->group(function () {
            Route::get('/code', [ReferralController::class, 'codeJson'])->name('code');
            Route::post('/generate', [ReferralController::class, 'generate'])
                ->middleware('throttle:5,1')
                ->name('generate');
            Route::get('/history', [ReferralController::class, 'history'])->name('history');
        });

        // Security & Settings Icons
        Route::get('/password', fn (Request $r) => demo5DashboardPlaceholder($r, 'Password', 'user.password'))->name('password');
        Route::get('/pin', fn (Request $r) => demo5DashboardPlaceholder($r, 'PIN', 'user.pin'))->name('pin');
        Route::get('/device-lock', fn (Request $r) => demo5DashboardPlaceholder($r, 'Device Lock', 'user.device-lock'))->name('device-lock');
        Route::get('/two-step', fn (Request $r) => demo5DashboardPlaceholder($r, 'Two-Step', 'user.two-step'))->name('two-step');
        Route::get('/support', fn (Request $r) => demo5DashboardPlaceholder($r, 'Support', 'user.support'))->name('support');
        Route::get('/notice', fn (Request $r) => demo5DashboardPlaceholder($r, 'Notice', 'user.notice'))->name('notice');

        Route::post('/logout', function (Request $request) {
            /** @var User|null $user */
            $user = Auth::guard('web')->user();
            $token = trim((string) ($request->input('fcm_token') ?? $request->input('token') ?? ''));
            $deviceId = trim((string) $request->input('device_id', ''));

            if ($user !== null && ($token !== '' || $deviceId !== '')) {
                try {
                    $query = DB::table('fcm_tokens')->where('user_id', $user->id);

                    if ($token !== '' && $deviceId !== '') {
                        $query->where(function ($sub) use ($token, $deviceId) {
                            $sub->where('fcm_token', $token)->orWhere('device_id', $deviceId);
                        });
                    } elseif ($token !== '') {
                        $query->where('fcm_token', $token);
                    } else {
                        $query->where('device_id', $deviceId);
                    }

                    $query->update([
                        'is_active'  => 0,
                        'updated_at' => now(),
                    ]);
                } catch (\Throwable $e) {
                    Log::warning('Logout FCM token deactivation failed', [
                        'user_id' => $user->id,
                        'error'   => $e->getMessage(),
                    ]);
                }
            }

            $request->session()->forget(['dashboard_pin_verified', 'pending_pin_user_id', 'mubk_synced_fcm_token']);

            try {
                $response = app(AuthController::class)->logout($request);
                if ($response) {
                    return $response;
                }
            } catch (\Throwable $e) {
                Log::warning('AuthController::logout fallback triggered', [
                    'error' => $e->getMessage(),
                ]);
            }

            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect()
                ->route('user.login')
                ->with('status', 'আপনি সফলভাবে লগআউট হয়েছেন।');
        })->name('logout');


        // =================================================================
        // Backward-Compatible Aliases
        // =================================================================
        Route::prefix('modules')->name('modules.')->group(function () {
            Route::get('/add-user', fn () => redirect()->route('user.add-user'))->name('add-user');
            Route::get('/my-users', fn () => redirect()->route('user.my-users'))->name('my-users');
            Route::get('/flexiload', fn () => redirect()->route('user.flexiload.index'))->name('flexiload');
            Route::get('/drive-pack', fn () => redirect()->route('user.drive-pack'))->name('drive-pack');
            Route::get('/history', fn () => redirect()->route('user.history'))->name('history');
            Route::get('/regular-pack', fn () => redirect()->route('user.regular-pack'))->name('regular-pack');
            Route::get('/bkash', fn () => redirect()->route('user.bkash'))->name('bkash');
            Route::get('/nagad', fn () => redirect()->route('user.nagad'))->name('nagad');
            Route::get('/rocket', fn () => redirect()->route('user.rocket'))->name('rocket');
            Route::get('/pay-bill', fn () => redirect()->route('user.pay-bill'))->name('pay-bill');
            Route::get('/whatsapp', fn () => redirect()->route('user.whatsapp'))->name('whatsapp');
            Route::get('/telegram', fn () => redirect()->route('user.telegram'))->name('telegram');
            Route::get('/youtube', fn () => redirect()->route('user.youtube'))->name('youtube');
            Route::get('/shopping', fn () => redirect()->route('user.shopping'))->name('shopping');
            Route::get('/password', fn () => redirect()->route('user.password'))->name('password');
            Route::get('/pin', fn () => redirect()->route('user.pin'))->name('pin');
            Route::get('/device-lock', fn () => redirect()->route('user.device-lock'))->name('device-lock');
            Route::get('/two-step', fn () => redirect()->route('user.two-step'))->name('two-step');
            Route::get('/support', fn () => redirect()->route('user.support'))->name('support');
            Route::get('/profile', fn () => redirect()->route('user.profile'))->name('profile');
            Route::get('/referral', fn () => redirect()->route('user.referral'))->name('referral');
            Route::get('/notice', fn () => redirect()->route('user.notice'))->name('notice');
        });
    });
});