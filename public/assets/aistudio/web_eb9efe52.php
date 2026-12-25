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
     * Verify user's stored PIN (supports hashed or plain/fixed PIN).
     */
    function demo5VerifyUserPin(?User $user, string $plainPin): bool
    {
        $storedPin = (string) ($user->pin ?? '');
        if ($user === null || $storedPin === '' || $plainPin === '') {
            return false;
        }

        return str_starts_with($storedPin, '$2y$')
            ? Hash::check($plainPin, $storedPin)
            : hash_equals($storedPin, $plainPin);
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

        // FCM Token Sync (Authenticated Session — WebView & Browser)
        Route::post('/fcm-token', [FcmTokenController::class, 'store'])->name('fcm-token.store');
        Route::post('/fcm-token/deactivate', [FcmTokenController::class, 'destroy'])->name('fcm-token.deactivate');
        Route::post('/device/fcm-token', [FcmTokenController::class, 'store'])->name('device.fcm-token.store');
        Route::delete('/device/fcm-token', [FcmTokenController::class, 'destroy'])->name('device.fcm-token.destroy');

        // -----------------------------------------------------------------
        // 0. Dashboard Main View (/user/dashboard)
        // -----------------------------------------------------------------
        Route::get('/dashboard', function (Request $request) {
            if (!$request->session()->get('dashboard_pin_verified', false)) {
                $user = Auth::guard('web')->user();
                $request->session()->put('pending_pin_user_id', $user?->id);
                return redirect()->route('user.pin.verify');
            }

            $orderCol = Schema::hasColumn('reseller_levels', 'sort_order') ? 'sort_order' : 'rank_order';

            return view('user.dashboard.index', [
                'user'            => Auth::guard('web')->user(),
                'levels'          => ResellerLevel::where('status', true)->orderBy($orderCol, 'asc')->orderBy('id', 'asc')->get(),
                'gateways'        => PaymentGateway::where('status', true)->orderBy('id', 'asc')->get(),
                'personalNumbers' => PersonalPaymentNumber::active()->orderBy('id', 'asc')->get(),
            ]);
        })->name('dashboard');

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

        // Reseller Level Upgrade (Safe parameterized decrement)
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

            if ((int) $user->reseller_level_id === (int) $targetLevel->id) {
                return back()->with('error', 'আপনি ইতিমধ্যেই এই লেভেলে Active আছেন।');
            }

            $charge = (float) ($targetLevel->registration_fee ?? 0);
            $currentBalance = (float) ($user->balance ?? 0);

            if ($charge > 0 && $currentBalance < $charge) {
                return back()->with('error', 'পর্যাপ্ত Main Balance নেই! প্রয়োজন: ৳' . number_format($charge, 2));
            }

            DB::transaction(function () use ($user, $targetLevel, $charge) {
                if ($charge > 0) {
                    DB::table('users')
                        ->where('id', $user->id)
                        ->where('balance', '>=', $charge)
                        ->decrement('balance', $charge);
                }

                DB::table('users')
                    ->where('id', $user->id)
                    ->update([
                        'reseller_level_id' => $targetLevel->id,
                        'updated_at'        => now(),
                    ]);
            });

            return back()->with(
                'success',
                'অভিনন্দন! আপনার অ্যাকাউন্ট ' . strtoupper((string) $targetLevel->name) . ' লেভেলে আপডেট হয়েছে।'
            );
        })->name('level.upgrade');


        // =================================================================
        // SECTION 1: Wallet & User Management Icons (প্রথম সারির ৪টি আইকন)
        // =================================================================

        // -----------------------------------------------------------------
        // 1. Add Balance (এড মানি রাউট — আগে থেকেই যুক্ত আছে)
        // -----------------------------------------------------------------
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

        // -----------------------------------------------------------------
        // 2. Send Money (সেন্ড মানি রাউট — আগে থেকেই যুক্ত আছে)
        // -----------------------------------------------------------------
        Route::get('/send-money', [SendMoneyController::class, 'index'])->name('send-money');
        Route::post('/send-money', [SendMoneyController::class, 'store'])->name('send-money.store');
        Route::get('/check-username', [SendMoneyController::class, 'checkUsername'])->name('check-username');

        // -----------------------------------------------------------------
        // 3. Add User (এড ইউজার রাউট)
        // -----------------------------------------------------------------
        Route::get('/add-user', [AddUserController::class, 'index'])->name('add-user');
        Route::post('/add-user', [AddUserController::class, 'store'])->name('add-user.store');
        Route::get('/add-user/check', [AddUserController::class, 'checkAvailability'])->name('add-user.check');

        // -----------------------------------------------------------------
        // 4. My Users (মাই ইউজারস রাউট)
        // -----------------------------------------------------------------
        Route::get('/my-users', [MyUsersController::class, 'index'])->name('my-users');
        Route::get('/users', [MyUsersController::class, 'index'])->name('users');
        Route::put('/users/{id}', [MyUsersController::class, 'update'])->name('users.update');


        // =================================================================
        // SECTION 2: Recharge & Bill Payments Icons (দ্বিতীয় সেকশনের ৮টি আইকন)
        // =================================================================

        // -----------------------------------------------------------------
        // 5. Flexiload (ফ্লেক্সিলোড রাউট)
        // -----------------------------------------------------------------
        Route::prefix('flexiload')->name('flexiload.')->group(function () {
            Route::get('/', [FlexiloadController::class, 'index'])->name('index');
            Route::post('/', [FlexiloadController::class, 'store'])
                ->middleware('throttle:20,1')
                ->name('store');
            Route::get('/history', [FlexiloadController::class, 'history'])->name('history');
            Route::get('/{id}', [FlexiloadController::class, 'show'])->name('show');
        });

        // -----------------------------------------------------------------
        // 6. Drive Pack (ড্রাইভ প্যাক রাউট)
        // -----------------------------------------------------------------
        Route::get('/drive-pack', [DrivePackController::class, 'index'])->name('drive-pack');
        Route::post('/drive-pack', [DrivePackController::class, 'store'])->name('drive-pack.store');

        // -----------------------------------------------------------------
        // 7. History (হিস্ট্রি রাউট — আগে থেকেই যুক্ত আছে)
        // -----------------------------------------------------------------
        Route::get('/history', [HistoryController::class, 'index'])->name('history');

        // -----------------------------------------------------------------
        // 8. Regular Pack (রেগুলার প্যাক রাউট — এখানে Regular Pack কন্ট্রোলার/ভিউ রাউট এড করবেন)
        // -----------------------------------------------------------------
        Route::get('/regular-pack', fn (Request $r) => demo5DashboardPlaceholder($r, 'Regular Pack', 'user.regular-pack'))->name('regular-pack');
        // Route::post('/regular-pack', [RegularPackController::class, 'store'])->name('regular-pack.store');

        // -----------------------------------------------------------------
        // 9. bKash (বিকাশ রাউট — এখানে bKash কন্ট্রোলার/ভিউ রাউট এড করবেন)
        // -----------------------------------------------------------------
        Route::get('/bkash', fn (Request $r) => demo5DashboardPlaceholder($r, 'bKash', 'user.bkash'))->name('bkash');
        // Route::post('/bkash', [MobileBankingController::class, 'storeBkash'])->name('bkash.store');

        // -----------------------------------------------------------------
        // 10. Nagad (নগদ রাউট — এখানে Nagad কন্ট্রোলার/ভিউ রাউট এড করবেন)
        // -----------------------------------------------------------------
        Route::get('/nagad', fn (Request $r) => demo5DashboardPlaceholder($r, 'Nagad', 'user.nagad'))->name('nagad');
        // Route::post('/nagad', [MobileBankingController::class, 'storeNagad'])->name('nagad.store');

        // -----------------------------------------------------------------
        // 11. Rocket (রকেট রাউট — এখানে Rocket কন্ট্রোলার/ভিউ রাউট এড করবেন)
        // -----------------------------------------------------------------
        Route::get('/rocket', fn (Request $r) => demo5DashboardPlaceholder($r, 'Rocket', 'user.rocket'))->name('rocket');
        // Route::post('/rocket', [MobileBankingController::class, 'storeRocket'])->name('rocket.store');

        // -----------------------------------------------------------------
        // 12. Pay Bill (পে বিল রাউট — এখানে Pay Bill কন্ট্রোলার/ভিউ রাউট এড করবেন)
        // -----------------------------------------------------------------
        Route::get('/pay-bill', fn (Request $r) => demo5DashboardPlaceholder($r, 'Pay Bill', 'user.pay-bill'))->name('pay-bill');
        // Route::post('/pay-bill', [PayBillController::class, 'store'])->name('pay-bill.store');


        // =================================================================
        // SECTION 3: Link & Service Icons (তৃতীয় সেকশনের ৪টি আইকন)
        // =================================================================

        // -----------------------------------------------------------------
        // 13. WhatsApp (হোয়াটসঅ্যাপ লিংক/রাউট — এখানে WhatsApp লিংক বা কন্ট্রোলার এড করবেন)
        // -----------------------------------------------------------------
        Route::get('/whatsapp', fn (Request $r) => demo5DashboardPlaceholder($r, 'WhatsApp', 'user.whatsapp'))->name('whatsapp');

        // -----------------------------------------------------------------
        // 14. Telegram (টেলিগ্রাম লিংক/রাউট — এখানে Telegram লিংক বা কন্ট্রোলার এড করবেন)
        // -----------------------------------------------------------------
        Route::get('/telegram', fn (Request $r) => demo5DashboardPlaceholder($r, 'Telegram', 'user.telegram'))->name('telegram');

        // -----------------------------------------------------------------
        // 15. YouTube (ইউটিউব লিংক/রাউট — এখানে YouTube লিংক বা কন্ট্রোলার এড করবেন)
        // -----------------------------------------------------------------
        Route::get('/youtube', fn (Request $r) => demo5DashboardPlaceholder($r, 'YouTube', 'user.youtube'))->name('youtube');

        // -----------------------------------------------------------------
        // 16. Shopping (শপিং লিংক/রাউট — এখানে Shopping লিংক বা কন্ট্রোলার এড করবেন)
        // -----------------------------------------------------------------
        Route::get('/shopping', fn (Request $r) => demo5DashboardPlaceholder($r, 'Shopping', 'user.shopping'))->name('shopping');


        // =================================================================
        // SECTION 4: Security & Settings Icons (চতুর্থ সেকশনের ৮টি আইকন)
        // =================================================================

        // -----------------------------------------------------------------
        // 17. Password (পাসওয়ার্ড পরিবর্তন রাউট — এখানে Password কন্ট্রোলার/ভিউ এড করবেন)
        // -----------------------------------------------------------------
        Route::get('/password', fn (Request $r) => demo5DashboardPlaceholder($r, 'Password', 'user.password'))->name('password');
        // Route::post('/password', [SecurityController::class, 'updatePassword'])->name('password.update');

        // -----------------------------------------------------------------
        // 18. PIN (পিন পরিবর্তন রাউট — এখানে PIN কন্ট্রোলার/ভিউ এড করবেন)
        // -----------------------------------------------------------------
        Route::get('/pin', fn (Request $r) => demo5DashboardPlaceholder($r, 'PIN', 'user.pin'))->name('pin');
        // Route::post('/pin', [SecurityController::class, 'updatePin'])->name('pin.update');

        // -----------------------------------------------------------------
        // 19. Device Lock (ডিভাইস লক রাউট — এখানে Device Lock কন্ট্রোলার/ভিউ এড করবেন)
        // -----------------------------------------------------------------
        Route::get('/device-lock', fn (Request $r) => demo5DashboardPlaceholder($r, 'Device Lock', 'user.device-lock'))->name('device-lock');
        // Route::post('/device-lock', [SecurityController::class, 'toggleDeviceLock'])->name('device-lock.update');

        // -----------------------------------------------------------------
        // 20. Two-Step (টু-স্টেপ ভেরিফিকেশন রাউট — এখানে Two-Step কন্ট্রোলার/ভিউ এড করবেন)
        // -----------------------------------------------------------------
        Route::get('/two-step', fn (Request $r) => demo5DashboardPlaceholder($r, 'Two-Step', 'user.two-step'))->name('two-step');
        // Route::post('/two-step', [SecurityController::class, 'toggleTwoStep'])->name('two-step.update');

        // -----------------------------------------------------------------
        // 21. Support (সাপোর্ট রাউট — এখানে Support কন্ট্রোলার/ভিউ এড করবেন)
        // -----------------------------------------------------------------
        Route::get('/support', fn (Request $r) => demo5DashboardPlaceholder($r, 'Support', 'user.support'))->name('support');

        // -----------------------------------------------------------------
        // 22. Profile (প্রোফাইল রাউট — এখানে Profile কন্ট্রোলার/ভিউ এড করবেন)
        // -----------------------------------------------------------------
        Route::view('/profile', 'user.profile.index')->name('profile');
        // Route::post('/profile', [ProfileController::class, 'update'])->name('profile.update');

        // -----------------------------------------------------------------
        // 23. Notice (নোটিশ রাউট — এখানে Notice কন্ট্রোলার/ভিউ এড করবেন)
        // -----------------------------------------------------------------
        Route::get('/notice', fn (Request $r) => demo5DashboardPlaceholder($r, 'Notice', 'user.notice'))->name('notice');

        // -----------------------------------------------------------------
        // 24. Logout (লগআউট রাউট — প্রফেশনাল: FCM টোকেন নিষ্ক্রিয় + সেশন ক্লিয়ার)
        // -----------------------------------------------------------------
        Route::post('/logout', function (Request $request) {
            /** @var User|null $user */
            $user = Auth::guard('web')->user();
            $token = trim((string) $request->input('fcm_token', ''));

            if ($user !== null && $token !== '' && Schema::hasTable('fcm_tokens')) {
                try {
                    DB::table('fcm_tokens')
                        ->where('user_id', $user->id)
                        ->where('fcm_token', $token)
                        ->update([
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
        // Backward-Compatible Aliases (পুরোনো user.modules.* লিংক থাকলে কাজ করবে)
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
