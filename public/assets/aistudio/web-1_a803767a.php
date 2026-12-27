<?php

use App\Http\Controllers\AppPortalController;
use App\Http\Controllers\FcmTokenController;
use App\Http\Controllers\User\AddMoneyController;
use App\Http\Controllers\User\AddUserController;
use App\Http\Controllers\User\AuthController;
use App\Http\Controllers\User\DrivePackController;
use App\Http\Controllers\User\FlexiloadController;
use App\Http\Controllers\User\HistoryController;
use App\Http\Controllers\User\MyUsersController;
use App\Http\Controllers\User\SendMoneyController;
use App\Models\PaymentGateway;
use App\Models\PersonalPaymentNumber;
use App\Models\ResellerLevel;
use App\Models\User;
use App\Services\AutoAddMoneyService;
use Illuminate\Foundation\Http\Middleware\VerifyCsrfToken;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;

if (!function_exists('demo5VerifyUserPin')) {
    /**
     * Verify user's stored PIN (supports bcrypt/argon2 hashed or legacy plain PIN).
     */
    function demo5VerifyUserPin(?User $user, string $plainPin): bool
    {
        $storedPin = (string) ($user->pin ?? '');
        if ($user === null || $storedPin === '' || $plainPin === '') {
            return false;
        }

        $info = password_get_info($storedPin);
        if (!empty($info['algo'])) {
            return Hash::check($plainPin, $storedPin);
        }

        return hash_equals($storedPin, $plainPin);
    }
}

if (!function_exists('demo5DashboardPlaceholder')) {
    /**
     * Clean placeholder response for upcoming dashboard icon modules.
     */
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
// Login Route Alias (Prevents "Route [login] not defined" on guest redirect)
// =========================================================================
Route::get('/login', function () {
    return redirect()->route('user.login');
})->name('login');

Route::post('/api/fcm-token', [FcmTokenController::class, 'store'])
    ->withoutMiddleware([VerifyCsrfToken::class])
    ->middleware('throttle:30,1')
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
    Route::get('/login', function (Request $request) {
        return app(AuthController::class)->showLoginForm($request);
    })->name('login');

    Route::post('/login', function (Request $request) {
        $request->session()->forget(['dashboard_pin_verified', 'pending_pin_user_id']);
        return app(AuthController::class)->login($request);
    })->middleware('throttle:15,1')->name('login.submit');

    Route::get('/pin-verify', function (Request $request) {
        return app(AuthController::class)->showPinVerifyForm($request);
    })->name('pin.verify');

    Route::post('/pin-verify', function (Request $request) {
        return app(AuthController::class)->verifyPin($request);
    })->middleware('throttle:15,1')->name('pin.verify.submit');

    Route::get('/quick-pin-login', function (Request $request) {
        return app(AuthController::class)->showPinVerifyForm($request);
    })->name('login.quick-pin.form');

    Route::post('/quick-pin-login', function (Request $request) {
        $request->session()->forget('dashboard_pin_verified');
        return app(AuthController::class)->quickPinLogin($request);
    })->middleware('throttle:15,1')->name('login.quick-pin');

    Route::post('/fingerprint-login', [AuthController::class, 'biometricLogin'])
        ->middleware('throttle:15,1')
        ->name('login.fingerprint');

    Route::get('/register', [AuthController::class, 'showRegisterForm'])->name('register');
    Route::post('/register', [AuthController::class, 'register'])
        ->middleware('throttle:15,1')
        ->name('register.submit');

    // =====================================================================
    // Authenticated User Dashboard & All Icon Routes
    // =====================================================================
    Route::middleware('auth:web')->group(function () {

        Route::post('/biometric/register', [AuthController::class, 'registerBiometric'])->name('biometric.register');

        // FCM Token Sync (Authenticated Android App / WebView)
        // Stores one active record per unique FCM token in the fcm_tokens table.
        Route::post('/fcm-token', function (Request $request) {
            $user = $request->user('web') ?? Auth::guard('web')->user();

            if (!$user) {
                return response()->json([
                    'status'  => false,
                    'message' => 'Unauthorized',
                ], 401);
            }

            $data = $request->validate([
                'fcm_token'   => ['required', 'string', 'max:512'],
                'platform'    => ['nullable', 'string', 'in:android,ios,web,app'],
                'device_id'   => ['nullable', 'string', 'max:191'],
                'device_name' => ['nullable', 'string', 'max:191'],
                'app_version' => ['nullable', 'string', 'max:50'],
            ]);

            $token = trim($data['fcm_token']);
            if ($token === '') {
                return response()->json([
                    'status'  => false,
                    'message' => 'FCM token cannot be empty.',
                ], 422);
            }

            $deviceId = isset($data['device_id']) && trim($data['device_id']) !== ''
                ? trim($data['device_id'])
                : null;

            DB::transaction(function () use ($user, $data, $token, $deviceId) {
                // Deactivate a previous token registered by this same device.
                if ($deviceId !== null) {
                    DB::table('fcm_tokens')
                        ->where('user_id', $user->id)
                        ->where('device_id', $deviceId)
                        ->where('fcm_token', '!=', $token)
                        ->update([
                            'is_active'  => 0,
                            'updated_at' => now(),
                        ]);
                }

                // Reassign an existing token to the currently authenticated user,
                // or create it when this token has never been registered.
                $existing = DB::table('fcm_tokens')
                    ->where('fcm_token', $token)
                    ->first();

                $values = [
                    'user_id'      => $user->id,
                    'platform'     => $data['platform'] ?? 'android',
                    'device_id'    => $deviceId,
                    'device_name'  => $data['device_name'] ?? null,
                    'app_version'  => $data['app_version'] ?? null,
                    'is_active'    => 1,
                    'last_error'   => null,
                    'last_used_at' => now(),
                    'updated_at'   => now(),
                ];

                if ($existing) {
                    DB::table('fcm_tokens')
                        ->where('id', $existing->id)
                        ->update($values);
                } else {
                    $values['fcm_token'] = $token;
                    $values['created_at'] = now();

                    DB::table('fcm_tokens')->insert($values);
                }
            });

            return response()->json([
                'status'  => true,
                'message' => 'FCM token registered successfully.',
            ]);
        })->middleware('throttle:30,1')->name('fcm-token.store');
        Route::post('/fcm-token/deactivate', [FcmTokenController::class, 'destroy'])->name('fcm-token.deactivate');
        Route::post('/device/fcm-token', [FcmTokenController::class, 'store'])->name('device.fcm-token.store');
        Route::delete('/device/fcm-token', [FcmTokenController::class, 'destroy'])->name('device.fcm-token.destroy');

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

            // Guarantee raw MySQL wallet columns are reflected cleanly even if model has accessors
            if ($freshUser) {
                $rawRow = DB::table('users')->where('id', $freshUser->id)->first();
                if ($rawRow) {
                    if (property_exists($rawRow, 'balance')) {
                        $freshUser->setAttribute('balance', $rawRow->balance);
                    }
                    if (property_exists($rawRow, 'drive_balance')) {
                        $freshUser->setAttribute('drive_balance', $rawRow->drive_balance);
                    }
                    if (property_exists($rawRow, 'bank_balance')) {
                        $freshUser->setAttribute('bank_balance', $rawRow->bank_balance);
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
        // Direct raw DB read (bypasses Eloquent accessors & Schema::hasColumn quirks)
        // Returns both formatted strings (Dashboard) & numeric values (Send Money)
        // -----------------------------------------------------------------
        Route::get('/live-balance', function () {
            $user = Auth::guard('web')->user();
            if (!$user) {
                return response()->json(['ok' => false, 'message' => 'Unauthenticated'], 401);
            }

            $row = DB::table('users')
                ->where('id', $user->id)
                ->first();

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
        // SECTION 1: Wallet & User Management Icons (প্রথম সারির ৪টি আইকন)
        // =================================================================

        // 1. Add Balance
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

        // 2. Send Money
        Route::get('/send-money', [SendMoneyController::class, 'index'])->name('send-money');
        Route::post('/send-money', [SendMoneyController::class, 'store'])->name('send-money.store');
        Route::get('/check-username', [SendMoneyController::class, 'checkUsername'])->name('check-username');

        // 3. Add User
        Route::get('/add-user', [AddUserController::class, 'index'])->name('add-user');
        Route::post('/add-user', [AddUserController::class, 'store'])->name('add-user.store');
        Route::get('/add-user/check', [AddUserController::class, 'checkAvailability'])->name('add-user.check');

        // 4. My Users
        Route::get('/my-users', [MyUsersController::class, 'index'])->name('my-users');
        Route::get('/users', [MyUsersController::class, 'index'])->name('users');
        Route::put('/users/{id}', [MyUsersController::class, 'update'])->name('users.update');


        // =================================================================
        // SECTION 2: Recharge & Bill Payments Icons
        // =================================================================

        // 5. Flexiload
        Route::prefix('flexiload')->name('flexiload.')->group(function () {
            Route::get('/', [FlexiloadController::class, 'index'])->name('index');
            Route::post('/', [FlexiloadController::class, 'store'])
                ->middleware('throttle:20,1')
                ->name('store');
            Route::get('/history', [FlexiloadController::class, 'history'])->name('history');
            Route::get('/{id}', [FlexiloadController::class, 'show'])->name('show');
        });

        // 6. Drive Pack
        Route::get('/drive-pack', [DrivePackController::class, 'index'])->name('drive-pack');
        Route::post('/drive-pack', [DrivePackController::class, 'store'])->name('drive-pack.store');

        // 7. History
        Route::get('/history', [HistoryController::class, 'index'])->name('history');

        // 8–12. Upcoming Recharge & Bill Modules
        Route::get('/regular-pack', fn (Request $r) => demo5DashboardPlaceholder($r, 'Regular Pack', 'user.regular-pack'))->name('regular-pack');
        Route::get('/bkash', fn (Request $r) => demo5DashboardPlaceholder($r, 'bKash', 'user.bkash'))->name('bkash');
        Route::get('/nagad', fn (Request $r) => demo5DashboardPlaceholder($r, 'Nagad', 'user.nagad'))->name('nagad');
        Route::get('/rocket', fn (Request $r) => demo5DashboardPlaceholder($r, 'Rocket', 'user.rocket'))->name('rocket');
        Route::get('/pay-bill', fn (Request $r) => demo5DashboardPlaceholder($r, 'Pay Bill', 'user.pay-bill'))->name('pay-bill');


        // =================================================================
        // SECTION 3: Link & Service Icons
        // =================================================================
        Route::get('/whatsapp', fn (Request $r) => demo5DashboardPlaceholder($r, 'WhatsApp', 'user.whatsapp'))->name('whatsapp');
        Route::get('/telegram', fn (Request $r) => demo5DashboardPlaceholder($r, 'Telegram', 'user.telegram'))->name('telegram');
        Route::get('/youtube', fn (Request $r) => demo5DashboardPlaceholder($r, 'YouTube', 'user.youtube'))->name('youtube');
        Route::get('/shopping', fn (Request $r) => demo5DashboardPlaceholder($r, 'Shopping', 'user.shopping'))->name('shopping');


        // =================================================================
        // SECTION 4: Security & Settings Icons
        // =================================================================
        Route::get('/password', fn (Request $r) => demo5DashboardPlaceholder($r, 'Password', 'user.password'))->name('password');
        Route::get('/pin', fn (Request $r) => demo5DashboardPlaceholder($r, 'PIN', 'user.pin'))->name('pin');
        Route::get('/device-lock', fn (Request $r) => demo5DashboardPlaceholder($r, 'Device Lock', 'user.device-lock'))->name('device-lock');
        Route::get('/two-step', fn (Request $r) => demo5DashboardPlaceholder($r, 'Two-Step', 'user.two-step'))->name('two-step');
        Route::get('/support', fn (Request $r) => demo5DashboardPlaceholder($r, 'Support', 'user.support'))->name('support');
        Route::view('/profile', 'user.profile.index')->name('profile');
        Route::get('/notice', fn (Request $r) => demo5DashboardPlaceholder($r, 'Notice', 'user.notice'))->name('notice');

        // 24. Logout (FCM টোকেন নিষ্ক্রিয় + সেশন ক্লিয়ার)
        Route::post('/logout', function (Request $request) {
            /** @var User|null $user */
            $user = Auth::guard('web')->user();
            $token = trim((string) $request->input('fcm_token', ''));

            if ($user !== null && $token !== '' && Schema::hasTable('fcm_tokens')) {
                try {
                    $tokCol = Schema::hasColumn('fcm_tokens', 'fcm_token')
                        ? 'fcm_token'
                        : (Schema::hasColumn('fcm_tokens', 'token') ? 'token' : null);

                    if ($tokCol !== null) {
                        $update = [];
                        if (Schema::hasColumn('fcm_tokens', 'is_active')) {
                            $update['is_active'] = 0;
                        }
                        if (Schema::hasColumn('fcm_tokens', 'updated_at')) {
                            $update['updated_at'] = now();
                        }

                        if (!empty($update)) {
                            DB::table('fcm_tokens')
                                ->where('user_id', $user->id)
                                ->where($tokCol, $token)
                                ->update($update);
                        }
                    }
                } catch (\Throwable $e) {
                    Log::warning('Logout FCM token deactivation failed', [
                        'user_id' => $user->id,
                        'error'   => $e->getMessage(),
                    ]);
                }
            }

            $request->session()->forget(['dashboard_pin_verified', 'pending_pin_user_id']);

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
            Route::get('/notice', fn () => redirect()->route('user.notice'))->name('notice');
        });
    });
});