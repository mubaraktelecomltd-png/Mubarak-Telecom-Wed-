<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Http\Request;
use Carbon\Carbon;
use App\Http\Controllers\Admin\Auth\LoginController;
use App\Http\Controllers\Admin\PendingRequestController;
use App\Http\Controllers\Admin\AdminLiveStatsController;
use App\Http\Controllers\Admin\ResellerLevelController;
use App\Http\Controllers\Admin\PaymentGatewayController;
use App\Http\Controllers\Admin\PersonalAutoAddMoneyController;
use App\Http\Controllers\Admin\GlobalSettingController;
use App\Http\Controllers\Admin\ServiceControlController;
use App\Http\Controllers\Admin\AppVersionController;
use App\Http\Controllers\Admin\ContactSocialController;
use App\Http\Controllers\Admin\MaintenanceController;
use App\Http\Controllers\Admin\OperatorController;
use App\Http\Controllers\Admin\ResellerController;
use App\Http\Controllers\Admin\DrivePackageController;
use App\Http\Controllers\Admin\RegularPackageController;
use App\Http\Controllers\Admin\SmsPackageController;
use App\Http\Controllers\Admin\OfferCategoryController;
use App\Http\Controllers\Admin\ApiSettingController;
use App\Http\Controllers\Admin\ModemDeviceController;
use App\Http\Controllers\Admin\RetailerSimController;
use App\Http\Controllers\Admin\DashboardIconController;
use App\Http\Controllers\Admin\DashboardIconCategoryController;
use App\Http\Controllers\Admin\DashboardBannerController;
use App\Http\Controllers\Admin\DashboardDisplaySettingController;
use App\Http\Controllers\Admin\LoginNoticeController;
use App\Http\Controllers\Admin\PayBillServiceController;
use App\Http\Controllers\FcmTokenController;
use App\Services\NotificationService;

/*
|--------------------------------------------------------------------------
| TELECOM SERVER PRO - ADMIN PANEL ROUTES
|--------------------------------------------------------------------------
|
| Every protected admin route requires:
| 1. auth:admin
| 2. admin.approved (Device Approval + PIN Verification enforced on entry)
|
*/

Route::prefix('admin')
    ->name('admin.')
    ->group(function () {

        /*
        |--------------------------------------------------------------------------
        | 1. Password Authentication (Rate-Limited)
        |--------------------------------------------------------------------------
        */
        Route::get('/login', [LoginController::class, 'showLoginForm'])
            ->middleware('throttle:30,1')
            ->name('login');
        Route::post('/login', [LoginController::class, 'login'])
            ->middleware('throttle:5,1')
            ->name('login.submit');

        /*
        |--------------------------------------------------------------------------
        | 2. Device Approval & PIN Verification (Strict Rate-Limit)
        |--------------------------------------------------------------------------
        */
        Route::get('/pin', [LoginController::class, 'showPin'])
            ->middleware('throttle:30,1')
            ->name('pin');
        Route::post('/pin/verify', [LoginController::class, 'verifyPin'])
            ->middleware('throttle:5,1')
            ->name('pin.verify');

        /*
        |--------------------------------------------------------------------------
        | 3. First-Time PIN Setup (Strict Rate-Limit)
        |--------------------------------------------------------------------------
        */
        Route::get('/pin/setup', [LoginController::class, 'showPinSetup'])
            ->middleware('throttle:20,1')
            ->name('pin.setup');
        Route::post('/pin/setup', [LoginController::class, 'setupPin'])
            ->middleware('throttle:5,1')
            ->name('pin.setup.submit');

        /*
        |--------------------------------------------------------------------------
        | 4. Protected Admin Panel Routes (PIN & Device Guard Active)
        |--------------------------------------------------------------------------
        */
        Route::middleware([
            'auth:admin',
            'admin.approved',
        ])->group(function () {

            $comingSoon = fn (string $title) => back()->with('info', "{$title} মডিউলটি শীঘ্রই যুক্ত করা হবে।");

            $bdNow = fn (): Carbon => Carbon::now('Asia/Dhaka');

            // Safe dispatcher so routes never throw 500 before optional controllers are uploaded
            $dispatchAdminProfile = function (string $method, Request $request) {
                $class = \App\Http\Controllers\Admin\ProfileController::class;
                if (!class_exists($class) || !method_exists($class, $method)) {
                    $msg = 'Admin ProfileController ফাইলটি এখনও আপলোড করা হয়নি।';
                    return $request->expectsJson()
                        ? response()->json(['ok' => false, 'message' => $msg], 503)
                        : back()->with('info', $msg);
                }
                return app()->call([$class, $method]);
            };

            // Helper: collect active admin FCM tokens safely across schema variations
            $collectAdminTokens = function (): array {
                $tokens = collect();

                if (Schema::hasTable('fcm_tokens')) {
                    $hasIsActive = Schema::hasColumn('fcm_tokens', 'is_active');
                    $hasOwnerScope = Schema::hasColumn('fcm_tokens', 'owner_scope');
                    $hasAdminId = Schema::hasColumn('fcm_tokens', 'admin_id');
                    $hasIsAdmin = Schema::hasColumn('fcm_tokens', 'is_admin');
                    $hasRole = Schema::hasColumn('fcm_tokens', 'role');

                    $q = DB::table('fcm_tokens')
                        ->whereNotNull('fcm_token')
                        ->where('fcm_token', '<>', '');

                    if ($hasIsActive) {
                        $q->where('is_active', 1);
                    }

                    $q->where(function ($sub) use ($hasOwnerScope, $hasAdminId, $hasIsAdmin, $hasRole) {
                        $added = false;
                        if ($hasAdminId) {
                            $sub->whereNotNull('admin_id');
                            $added = true;
                        }
                        if ($hasIsAdmin) {
                            $added ? $sub->orWhere('is_admin', 1) : $sub->where('is_admin', 1);
                            $added = true;
                        }
                        if ($hasRole) {
                            $added
                                ? $sub->orWhereIn('role', ['admin', 'super_admin', 'superadmin'])
                                : $sub->whereIn('role', ['admin', 'super_admin', 'superadmin']);
                            $added = true;
                        }
                        if ($hasOwnerScope) {
                            $added ? $sub->orWhere('owner_scope', 'admin') : $sub->where('owner_scope', 'admin');
                        }
                    });

                    $tokens = $tokens->merge($q->orderByDesc('id')->pluck('fcm_token'));
                }

                if (Schema::hasTable('admins') && Schema::hasColumn('admins', 'fcm_token')) {
                    $tokens = $tokens->merge(
                        DB::table('admins')
                            ->whereNotNull('fcm_token')
                            ->where('fcm_token', '<>', '')
                            ->pluck('fcm_token')
                    );
                }

                return $tokens->map(fn ($t) => trim((string) $t))->filter()->unique()->values()->all();
            };

            /*
            |------------------------------------------------------------------
            | Dashboard & Logout
            |------------------------------------------------------------------
            */
            Route::get('/', fn () => redirect()->route('admin.dashboard'))->name('index');
            Route::get('/dashboard', fn () => view('admin.dashboard.index'))->name('dashboard');
            Route::post('/logout', [LoginController::class, 'logout'])
                ->middleware('throttle:20,1')
                ->name('logout');

            /*
            |------------------------------------------------------------------
            | Admin FCM Tokens (Multi-Device Push Registration)
            |------------------------------------------------------------------
            */
            Route::prefix('fcm-tokens')->name('fcm-tokens.')->middleware('throttle:30,1')->group(function () {
                Route::post('/', [FcmTokenController::class, 'store'])->name('store');
                Route::delete('/', [FcmTokenController::class, 'destroy'])->name('destroy');
                Route::delete('/all', [FcmTokenController::class, 'destroyAll'])->name('destroy-all');
            });

            /*
            |------------------------------------------------------------------
            | Admin-Only FCM Push Diagnostic (No sensitive paths leaked)
            | Usage: /admin/fcm-debug-test?user_id=3
            |------------------------------------------------------------------
            */
            Route::get('/fcm-debug-test', function (Request $request, NotificationService $notifier) use ($collectAdminTokens, $bdNow) {
                $credPath = trim((string) config('firebase.credentials', ''));
                $fullPath = $credPath === ''
                    ? ''
                    : (str_starts_with($credPath, '/') ? $credPath : base_path($credPath));
                $readable = $fullPath !== '' && is_readable($fullPath);
                $credProject = null;

                if ($readable) {
                    $decoded = json_decode((string) @file_get_contents($fullPath), true);
                    if (is_array($decoded) && isset($decoded['project_id'])) {
                        $credProject = (string) $decoded['project_id'];
                    }
                }

                $adminTokens = $collectAdminTokens();
                $adminResult = !empty($adminTokens)
                    ? $notifier->sendFcmToTokens(
                        $adminTokens,
                        'Admin Test Push',
                        'New Pay Bill test alert at ' . $bdNow()->format('h:i A') . ' (BST)',
                        ['url' => '/admin/pending-requests/pay-bill', 'type' => 'admin_test_push'],
                        null,
                        true
                    )
                    : ['sent' => 0, 'failed' => 0, 'error' => 'NO_ACTIVE_ADMIN_TOKEN'];

                $uid = (int) $request->query('user_id', 0);
                $userResult = null;
                $userTokenCount = null;

                if ($uid > 0 && Schema::hasTable('fcm_tokens')) {
                    $uq = DB::table('fcm_tokens')
                        ->where('user_id', $uid)
                        ->whereNotNull('fcm_token')
                        ->where('fcm_token', '<>', '');
                    if (Schema::hasColumn('fcm_tokens', 'is_active')) {
                        $uq->where('is_active', 1);
                    }
                    $userTokens = $uq->orderByDesc('id')->pluck('fcm_token')->filter()->unique()->values()->all();
                    $userTokenCount = count($userTokens);

                    $userResult = !empty($userTokens)
                        ? $notifier->sendFcmToTokens(
                            $userTokens,
                            'User Test Push',
                            'Push notification check at ' . $bdNow()->format('h:i A') . ' (BST)',
                            ['url' => '/user/dashboard', 'type' => 'user_test_push'],
                            $uid,
                            false
                        )
                        : ['sent' => 0, 'failed' => 0, 'error' => 'NO_ACTIVE_USER_TOKEN'];
                }

                return response()->json([
                    'timezone'                   => 'Asia/Dhaka',
                    'server_time_bd'             => $bdNow()->format('Y-m-d h:i:s A'),
                    'firebase_enabled'           => (bool) config('firebase.enabled', false),
                    'firebase_messaging_enabled' => (bool) config('firebase.messaging_enabled', false),
                    'credentials_configured'     => $credPath !== '',
                    'credentials_readable'       => $readable,
                    'project_id'                 => $credProject ?? (string) config('firebase.project_id', ''),
                    'admin_active_tokens'        => count($adminTokens),
                    'admin_push_result'          => $adminResult,
                    'tested_user_id'             => $uid > 0 ? $uid : null,
                    'user_active_tokens'         => $userTokenCount,
                    'user_push_result'           => $userResult,
                ], 200, [], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
            })->middleware('throttle:10,1')->name('fcm.debug');

            /*
            |------------------------------------------------------------------
            | Backup
            |------------------------------------------------------------------
            */
            Route::get('/backup', fn () => $comingSoon('Database Backup'))->name('backup.index');

            /*
            |------------------------------------------------------------------
            | Pay Bill Service, Charge & Category Management
            |------------------------------------------------------------------
            */
            Route::prefix('pay-bill-settings')
                ->name('pay-bill-settings.')
                ->controller(PayBillServiceController::class)
                ->group(function () {
                    Route::get('/', 'index')->name('index');

                    // Global Master Control & Default Service Charge
                    Route::post('/global', 'updateGlobal')
                        ->middleware('throttle:30,1')
                        ->name('global.update');

                    // Bill Categories CRUD + Toggle
                    Route::post('/categories', 'storeCategory')->name('categories.store');
                    Route::put('/categories/{id}', 'updateCategory')->whereNumber('id')->name('categories.update');
                    Route::patch('/categories/{id}/toggle', 'toggleCategory')->whereNumber('id')->name('categories.toggle');
                    Route::delete('/categories/{id}', 'deleteCategory')->whereNumber('id')->name('categories.delete');

                    // Bill Providers & Service Charges CRUD + Quick/Bulk Charge + Toggle
                    Route::post('/providers', 'storeProvider')->name('providers.store');
                    Route::post('/providers/bulk-charge', 'bulkUpdateCharge')
                        ->middleware('throttle:20,1')
                        ->name('providers.bulk-charge');
                    Route::put('/providers/{id}', 'updateProvider')->whereNumber('id')->name('providers.update');
                    Route::patch('/providers/{id}/charge', 'updateProviderCharge')->whereNumber('id')->name('providers.charge');
                    Route::patch('/providers/{id}/toggle', 'toggleProvider')->whereNumber('id')->name('providers.toggle');
                    Route::delete('/providers/{id}', 'deleteProvider')->whereNumber('id')->name('providers.delete');

                    // Reseller Level Override Charge
                    Route::patch('/levels/{id}/charge', 'updateLevelCharge')->whereNumber('id')->name('levels.charge');
                });

            /*
            |------------------------------------------------------------------
            | Reseller Level, Deposit & Commission Settings
            |------------------------------------------------------------------
            */
            Route::prefix('reseller-levels')->name('reseller-levels.')->group(function () {
                Route::get('/', [ResellerLevelController::class, 'index'])->name('index');
                Route::post('/store', [ResellerLevelController::class, 'store'])->name('store');
                Route::put('/{resellerLevel}', [ResellerLevelController::class, 'update'])->name('update');
                Route::patch('/{resellerLevel}/toggle', [ResellerLevelController::class, 'toggleStatus'])->name('toggle');
                Route::delete('/{resellerLevel}', [ResellerLevelController::class, 'destroy'])->name('destroy');
            });

            /*
            |------------------------------------------------------------------
            | Personal Auto Add Money, Numbers & SMS Inbox
            |------------------------------------------------------------------
            */
            Route::get('/auto-add-money', [PersonalAutoAddMoneyController::class, 'index'])
                ->name('auto-add-money.index');
            Route::post('/personal-numbers', [PaymentGatewayController::class, 'storePersonalNumber'])
                ->name('personal-numbers.store');
            Route::put('/personal-numbers/{personalNumber}', [PaymentGatewayController::class, 'updatePersonalNumber'])
                ->name('personal-numbers.update');
            Route::patch('/personal-numbers/{number}/toggle', [PersonalAutoAddMoneyController::class, 'toggleNumber'])
                ->name('personal-numbers.toggle');
            Route::delete('/personal-numbers/{personalNumber}', [PaymentGatewayController::class, 'destroyPersonalNumber'])
                ->name('personal-numbers.destroy');
            Route::post('/add-money-requests/{addMoneyRequest}/approve', [PersonalAutoAddMoneyController::class, 'manualApprove'])
                ->name('add-money-req.approve');
            Route::post('/add-money-requests/{addMoneyRequest}/cancel', [PersonalAutoAddMoneyController::class, 'manualCancel'])
                ->name('add-money-req.cancel');

            /*
            |------------------------------------------------------------------
            | Pending Requests (Unified PendingRequestController + Live Stats)
            |------------------------------------------------------------------
            */
            $pendingIndex = function (Request $request, array $defaults = []) {
                foreach ($defaults as $k => $v) {
                    if (!$request->has($k)) {
                        $request->merge([$k => $v]);
                    }
                }
                return app(PendingRequestController::class)->index($request);
            };

            Route::prefix('pending-requests')
                ->name('pending.')
                ->controller(PendingRequestController::class)
                ->group(function () use ($comingSoon, $pendingIndex) {
                    // Live Counts & Bell Summary API
                    Route::get('/live-summary', [AdminLiveStatsController::class, 'pendingSummary'])
                        ->middleware('throttle:120,1')
                        ->name('live-summary');

                    // Main & Bulk Actions
                    Route::get('/', fn (Request $r) => $pendingIndex($r, ['category' => 'all', 'status' => 'pending']))->name('all');
                    Route::post('/approve', 'approve')->name('approve');
                    Route::post('/reject', 'reject')->name('reject');
                    Route::post('/bulk-action', 'bulkAction')->name('bulk-action');
                    Route::post('/delete', 'destroy')->name('delete');

                    // Service Sub-Menus
                    Route::get('/drive-offer', fn (Request $r) => $pendingIndex($r, ['category' => 'drive', 'status' => 'pending']))->name('drive');
                    Route::get('/flexiload', fn (Request $r) => $pendingIndex($r, ['category' => 'recharge', 'status' => 'pending']))->name('flexiload');
                    Route::get('/regular-pack', fn (Request $r) => $pendingIndex($r, ['category' => 'regular', 'status' => 'pending']))->name('regular');
                    Route::get('/internet-pack', fn (Request $r) => $pendingIndex($r, ['category' => 'internet', 'status' => 'pending']))->name('internet');
                    Route::get('/voice-pack', fn (Request $r) => $pendingIndex($r, ['category' => 'voice', 'status' => 'pending']))->name('voice');
                    Route::get('/sms-pack', fn (Request $r) => $pendingIndex($r, ['category' => 'sms', 'status' => 'pending']))->name('sms');
                    Route::get('/pay-bill', fn (Request $r) => $pendingIndex($r, ['category' => 'bill', 'status' => 'pending']))->name('paybill');
                    Route::get('/mobile-banking', fn (Request $r) => $pendingIndex($r, ['category' => 'mfs', 'status' => 'pending']))->name('mfs');
                    Route::get('/add-money', fn (Request $r) => $pendingIndex($r, ['category' => 'add_money', 'status' => 'pending']))->name('add-money');
                    Route::get('/registrations', fn (Request $r) => $pendingIndex($r, ['category' => 'registration', 'status' => 'pending_approval']))->name('registrations');

                    // Status Sub-Menus
                    Route::get('/status/pending', fn (Request $r) => $pendingIndex($r, ['status' => 'pending']))->name('status.pending');
                    Route::get('/status/processing', fn (Request $r) => $pendingIndex($r, ['status' => 'processing']))->name('status.processing');
                    Route::get('/status/successful', fn () => redirect()->route('admin.history.successful'))->name('status.successful');
                    Route::get('/status/cancelled', fn () => redirect()->route('admin.history.cancelled'))->name('status.cancelled');

                    // Additional Routes
                    Route::get('/admin-access', fn () => $comingSoon('Admin Access Request'))->name('admin-access');
                    Route::get('/utility-bills', fn (Request $r) => $pendingIndex($r, ['category' => 'bill', 'status' => 'pending']))->name('utility-bills');
                });

            /*
            |------------------------------------------------------------------
            | Add Money Requests
            |------------------------------------------------------------------
            */
            Route::prefix('add-money')->name('add-money.')->group(function () use ($comingSoon, $pendingIndex) {
                Route::get('/pending', fn (Request $r) => $pendingIndex($r, ['category' => 'add_money', 'status' => 'pending']))->name('pending');
                Route::get('/all', fn () => $comingSoon('All Add Money'))->name('all');
            });

            /*
            |------------------------------------------------------------------
            | Recharge & Bill History
            |------------------------------------------------------------------
            */
            Route::prefix('recharge-history')->name('history.')->group(function () use ($comingSoon) {
                Route::get('/', fn () => $comingSoon('All Recharge History'))->name('all');
                Route::get('/flexiload', fn () => $comingSoon('Flexiload History'))->name('flexiload');
                Route::get('/drive-offer', fn () => $comingSoon('Drive Offer History'))->name('drive');
                Route::get('/internet-pack', fn () => $comingSoon('Internet Pack History'))->name('internet');
                Route::get('/voice-pack', fn () => $comingSoon('Voice Pack History'))->name('voice');
                Route::get('/sms-pack', fn () => $comingSoon('SMS Pack History'))->name('sms');
                Route::get('/pay-bill', fn () => $comingSoon('Pay Bill History'))->name('paybill');
                Route::get('/successful', fn () => $comingSoon('Successful History'))->name('successful');
                Route::get('/pending', fn () => redirect()->route('admin.pending.all'))->name('pending');
                Route::get('/cancelled', fn () => $comingSoon('Cancelled History'))->name('cancelled');
            });

            /*
            |------------------------------------------------------------------
            | Message Inbox
            |------------------------------------------------------------------
            */
            Route::prefix('messages')->name('messages.')->group(function () use ($comingSoon) {
                Route::get('/', fn () => $comingSoon('All SMS'))->name('all');
                Route::get('/flexiload', fn () => $comingSoon('Flexiload SMS'))->name('flexiload');
                Route::get('/internet-pack', fn () => $comingSoon('Internet Pack SMS'))->name('internet');
                Route::get('/voice-pack', fn () => $comingSoon('Voice Pack SMS'))->name('voice');
                Route::get('/sms-pack', fn () => $comingSoon('SMS Pack SMS'))->name('sms');
                Route::get('/bpo', fn () => $comingSoon('BPO SMS'))->name('bpo');
                Route::get('/auto-add-money', fn () => redirect()->route('admin.auto-add-money.index'))->name('auto-add-money');
                Route::get('/duplicate', fn () => $comingSoon('Duplicate SMS'))->name('duplicate');
            });

            /*
            |------------------------------------------------------------------
            | Mobile Operators
            |------------------------------------------------------------------
            */
            Route::prefix('operators')->name('operators.')->group(function () {
                Route::get('/', [OperatorController::class, 'index'])->name('index');
                Route::get('/create', [OperatorController::class, 'create'])->name('create');
                Route::post('/', [OperatorController::class, 'store'])->name('store');
                Route::post('/bulk-action', [OperatorController::class, 'bulkAction'])->name('bulk');
                Route::post('/seed-defaults', [OperatorController::class, 'seedDefaults'])->name('seed');
                Route::get('/{id}/edit', [OperatorController::class, 'edit'])->whereNumber('id')->name('edit');
                Route::get('/{id}', [OperatorController::class, 'show'])->whereNumber('id')->name('show');
                Route::put('/{id}', [OperatorController::class, 'update'])->whereNumber('id')->name('update');
                Route::delete('/{id}', [OperatorController::class, 'destroy'])->whereNumber('id')->name('destroy');
            });

            /*
            |------------------------------------------------------------------
            | SMS Packages
            |------------------------------------------------------------------
            */
            Route::post('/sms-packages/bulk-action', [SmsPackageController::class, 'bulkAction'])
                ->name('sms.bulk');
            Route::resource('sms-packages', SmsPackageController::class)
                ->names(['index' => 'sms.index', 'create' => 'sms.create', 'store' => 'sms.store', 'show' => 'sms.show', 'edit' => 'sms.edit', 'update' => 'sms.update', 'destroy' => 'sms.destroy'])
                ->parameters(['sms-packages' => 'sms_package']);

            /*
            |------------------------------------------------------------------
            | Offer Categories
            |------------------------------------------------------------------
            */
            Route::post('/offer-categories/bulk-action', [OfferCategoryController::class, 'bulkAction'])
                ->name('categories.bulk');
            Route::resource('offer-categories', OfferCategoryController::class)
                ->names(['index' => 'categories.index', 'create' => 'categories.create', 'store' => 'categories.store', 'show' => 'categories.show', 'edit' => 'categories.edit', 'update' => 'categories.update', 'destroy' => 'categories.destroy'])
                ->parameters(['offer-categories' => 'offer_category']);

            /*
            |------------------------------------------------------------------
            | Drive Offers
            |------------------------------------------------------------------
            */
            Route::prefix('drive')->name('drive.')->group(function () {
                Route::get('/', [DrivePackageController::class, 'operatorList'])->name('index');
                Route::get('/operator/{operatorId}', [DrivePackageController::class, 'index'])->whereNumber('operatorId')->name('operator');
                Route::get('/create', [DrivePackageController::class, 'create'])->name('create');
                Route::post('/', [DrivePackageController::class, 'store'])->name('store');
                Route::post('/bulk-action', [DrivePackageController::class, 'bulkAction'])->name('bulk');
                Route::get('/{id}/edit', [DrivePackageController::class, 'edit'])->whereNumber('id')->name('edit');
                Route::get('/{id}', [DrivePackageController::class, 'show'])->whereNumber('id')->name('show');
                Route::put('/{id}', [DrivePackageController::class, 'update'])->whereNumber('id')->name('update');
                Route::delete('/{id}', [DrivePackageController::class, 'destroy'])->whereNumber('id')->name('destroy');
            });

            /*
            |------------------------------------------------------------------
            | Regular Offers
            |------------------------------------------------------------------
            */
            Route::prefix('regular')->name('regular.')->group(function () {
                Route::get('/', [RegularPackageController::class, 'operatorList'])->name('index');
                Route::get('/operator/{operatorId}', [RegularPackageController::class, 'index'])->whereNumber('operatorId')->name('operator');
                Route::get('/create', [RegularPackageController::class, 'create'])->name('create');
                Route::post('/', [RegularPackageController::class, 'store'])->name('store');
                Route::post('/bulk-action', [RegularPackageController::class, 'bulkAction'])->name('bulk');
                Route::get('/{id}/edit', [RegularPackageController::class, 'edit'])->whereNumber('id')->name('edit');
                Route::get('/{id}', [RegularPackageController::class, 'show'])->whereNumber('id')->name('show');
                Route::put('/{id}', [RegularPackageController::class, 'update'])->whereNumber('id')->name('update');
                Route::delete('/{id}', [RegularPackageController::class, 'destroy'])->whereNumber('id')->name('destroy');
            });

            /*
            |------------------------------------------------------------------
            | Sub Admin & Resellers
            |------------------------------------------------------------------
            */
            Route::get('/sub-admins', [ResellerController::class, 'index'])
                ->defaults('level', 'sub_admin')
                ->name('sub-admins.index');

            Route::prefix('resellers')->name('resellers.')->group(function () {
                Route::get('/', [ResellerController::class, 'index'])->name('all');
                Route::get('/sub-admin', [ResellerController::class, 'index'])->defaults('level', 'sub_admin')->name('sub-admin');
                Route::get('/house', [ResellerController::class, 'index'])->defaults('level', 'house')->name('house');
                Route::get('/dgm', [ResellerController::class, 'index'])->defaults('level', 'dgm')->name('dgm');
                Route::get('/dealer', [ResellerController::class, 'index'])->defaults('level', 'dealer')->name('dealer');
                Route::get('/seller', [ResellerController::class, 'index'])->defaults('level', 'seller')->name('seller');
                Route::get('/retailer', [ResellerController::class, 'index'])->defaults('level', 'retail')->name('retailer');

                Route::post('/bulk-update', [ResellerController::class, 'bulkUpdate'])->name('bulk-update');
                Route::delete('/bulk-delete', [ResellerController::class, 'bulkDestroy'])->name('bulk-destroy');

                Route::post('/', [ResellerController::class, 'store'])->name('store');
                Route::post('/{id}/balance', [ResellerController::class, 'adjustBalance'])->whereNumber('id')->name('balance');
                Route::post('/{id}/reset-credentials', [ResellerController::class, 'resetCredentials'])->whereNumber('id')->name('reset-credentials');
                Route::put('/{id}', [ResellerController::class, 'update'])->whereNumber('id')->name('update');
                Route::delete('/{id}', [ResellerController::class, 'destroy'])->whereNumber('id')->name('destroy');
            });

            /*
            |------------------------------------------------------------------
            | Payment History & Payment Gateway
            |------------------------------------------------------------------
            */
            Route::get('/payment-history', fn () => $comingSoon('Payment History'))->name('payment-history.index');

            Route::prefix('payment-gateway')->name('gateway.')->group(function () {
                Route::get('/', [PaymentGatewayController::class, 'index'])->name('index');
                Route::get('/all', [PaymentGatewayController::class, 'index'])->name('all');
                Route::post('/store', [PaymentGatewayController::class, 'store'])->name('store');
                Route::put('/{paymentGateway}', [PaymentGatewayController::class, 'update'])->name('update');
                Route::delete('/{paymentGateway}', [PaymentGatewayController::class, 'destroy'])->name('destroy');
                Route::post('/{paymentGateway}/test-create', [PaymentGatewayController::class, 'testCreate'])->name('test-create');
                Route::post('/transactions/{transaction}/verify', [PaymentGatewayController::class, 'verifyTransaction'])->name('verify');

                Route::get('/dashboard', fn () => redirect()->route('admin.gateway.all'))->name('dashboard');
                Route::get('/create', fn () => redirect()->route('admin.gateway.all'))->name('create');
                Route::get('/personal', fn () => redirect()->route('admin.gateway.all'))->name('personal');
                Route::get('/merchant', fn () => redirect()->route('admin.gateway.all'))->name('merchant');
                Route::get('/logs', fn () => redirect()->route('admin.gateway.all'))->name('logs');
                Route::get('/transactions', fn () => redirect()->route('admin.gateway.all'))->name('transactions');
            });

            /*
            |------------------------------------------------------------------
            | Reports
            |------------------------------------------------------------------
            */
            Route::prefix('reports')->name('reports.')->group(function () use ($comingSoon) {
                Route::get('/daily-sales', fn () => $comingSoon('Daily Sales Report'))->name('daily');
                Route::get('/monthly', fn () => $comingSoon('Monthly Report'))->name('monthly');
                Route::get('/operator-wise', fn () => $comingSoon('Operator Wise Report'))->name('operator');
                Route::get('/reseller-wise', fn () => $comingSoon('Reseller Wise Report'))->name('reseller');
                Route::get('/balance-transfer', fn () => $comingSoon('Balance Transfer Report'))->name('balance-transfer');
                Route::get('/profit-loss', fn () => $comingSoon('Profit & Loss Report'))->name('profit-loss');
                Route::get('/commission', fn () => $comingSoon('Commission Report'))->name('commission');
            });

            /*
            |------------------------------------------------------------------
            | Administration
            |------------------------------------------------------------------
            */
            Route::prefix('administration')->name('administration.')->group(function () use ($comingSoon) {
                Route::get('/service-module', fn () => $comingSoon('Service Module'))->name('service-module');
                Route::get('/rate-module', fn () => $comingSoon('Rate Module'))->name('rate-module');
                Route::get('/block-list', fn () => $comingSoon('Recharge Block List'))->name('block-list');

                Route::get('/modem-list', [RetailerSimController::class, 'index'])->name('modem-list');
                Route::post('/modem-list', [RetailerSimController::class, 'store'])->name('modem-list.store');
                Route::post('/modem-list/bulk-action', [RetailerSimController::class, 'bulkAction'])->name('modem-list.bulk');
                Route::put('/modem-list/{id}', [RetailerSimController::class, 'update'])->whereNumber('id')->name('modem-list.update');
                Route::post('/modem-list/{id}/balance', [RetailerSimController::class, 'adjustBalance'])->whereNumber('id')->name('modem-list.balance');
                Route::post('/modem-list/{id}/token', [RetailerSimController::class, 'regenerateToken'])->whereNumber('id')->name('modem-list.token');
                Route::patch('/modem-list/{id}/toggle', [RetailerSimController::class, 'toggle'])->whereNumber('id')->name('modem-list.toggle');
                Route::delete('/modem-list/{id}', [RetailerSimController::class, 'destroy'])->whereNumber('id')->name('modem-list.destroy');

                Route::get('/api-settings', [ApiSettingController::class, 'index'])->name('api-settings');
                Route::post('/api-settings', [ApiSettingController::class, 'store'])->name('api-settings.store');
                Route::post('/api-settings/bulk-action', [ApiSettingController::class, 'bulkAction'])->name('api-settings.bulk');
                Route::put('/api-settings/{id}', [ApiSettingController::class, 'update'])->whereNumber('id')->name('api-settings.update');
                Route::patch('/api-settings/{id}/toggle', [ApiSettingController::class, 'toggle'])->whereNumber('id')->name('api-settings.toggle');
                Route::post('/api-settings/{id}/test', [ApiSettingController::class, 'test'])->whereNumber('id')->name('api-settings.test');
                Route::delete('/api-settings/{id}', [ApiSettingController::class, 'destroy'])->whereNumber('id')->name('api-settings.destroy');

                Route::get('/modem-device', [ModemDeviceController::class, 'index'])->name('modem-device');
                Route::post('/modem-device', [ModemDeviceController::class, 'store'])->name('modem-device.store');
                Route::post('/modem-device/bulk-action', [ModemDeviceController::class, 'bulkAction'])->name('modem-device.bulk');
                Route::put('/modem-device/{id}', [ModemDeviceController::class, 'update'])->whereNumber('id')->name('modem-device.update');
                Route::post('/modem-device/{id}/token', [ModemDeviceController::class, 'regenerateToken'])->whereNumber('id')->name('modem-device.token');
                Route::patch('/modem-device/{id}/toggle', [ModemDeviceController::class, 'toggle'])->whereNumber('id')->name('modem-device.toggle');
                Route::delete('/modem-device/{id}', [ModemDeviceController::class, 'destroy'])->whereNumber('id')->name('modem-device.destroy');

                Route::get('/deleted-accounts', fn () => $comingSoon('Deleted Account'))->name('deleted-accounts');
            });

            /*
            |------------------------------------------------------------------
            | Dashboard Management
            |------------------------------------------------------------------
            */
            Route::prefix('dashboard-icons')
                ->name('dashboard-icons.')
                ->group(function () {
                    Route::get('/', [DashboardIconController::class, 'index'])->name('index');
                    Route::get('/create', [DashboardIconController::class, 'create'])->name('create');
                    Route::post('/', [DashboardIconController::class, 'store'])->name('store');
                    Route::get('/{id}/edit', [DashboardIconController::class, 'edit'])->whereNumber('id')->name('edit');
                    Route::put('/{id}', [DashboardIconController::class, 'update'])->whereNumber('id')->name('update');
                    Route::delete('/{id}', [DashboardIconController::class, 'destroy'])->whereNumber('id')->name('destroy');
                    Route::patch('/{id}/toggle', [DashboardIconController::class, 'toggleStatus'])->whereNumber('id')->name('toggle-status');
                    Route::post('/sort', [DashboardIconController::class, 'sort'])->name('sort');

                    Route::get('/categories', [DashboardIconCategoryController::class, 'index'])->name('categories');
                    Route::get('/categories/create', [DashboardIconCategoryController::class, 'create'])->name('categories.create');
                    Route::post('/categories', [DashboardIconCategoryController::class, 'store'])->name('categories.store');
                    Route::get('/categories/{id}/edit', [DashboardIconCategoryController::class, 'edit'])->whereNumber('id')->name('categories.edit');
                    Route::put('/categories/{id}', [DashboardIconCategoryController::class, 'update'])->whereNumber('id')->name('categories.update');
                    Route::delete('/categories/{id}', [DashboardIconCategoryController::class, 'destroy'])->whereNumber('id')->name('categories.destroy');
                    Route::patch('/categories/{id}/toggle', [DashboardIconCategoryController::class, 'toggleStatus'])->whereNumber('id')->name('categories.toggle-status');

                    Route::get('/banners', [DashboardBannerController::class, 'index'])->name('banners');
                    Route::get('/banners/create', [DashboardBannerController::class, 'create'])->name('banners.create');
                    Route::post('/banners', [DashboardBannerController::class, 'store'])->name('banners.store');
                    Route::get('/banners/{id}/edit', [DashboardBannerController::class, 'edit'])->whereNumber('id')->name('banners.edit');
                    Route::put('/{id}/banner', fn () => redirect()->route('admin.dashboard-icons.banners'))->whereNumber('id')->name('banners.legacy-redirect');
                    Route::put('/banners/{id}', [DashboardBannerController::class, 'update'])->whereNumber('id')->name('banners.update');
                    Route::delete('/banners/{id}', [DashboardBannerController::class, 'destroy'])->whereNumber('id')->name('banners.destroy');
                    Route::patch('/banners/{id}/toggle', [DashboardBannerController::class, 'toggleStatus'])->whereNumber('id')->name('banners.toggle-status');

                    Route::get('/settings', [DashboardDisplaySettingController::class, 'index'])->name('settings');
                    Route::post('/settings', [DashboardDisplaySettingController::class, 'update'])->name('settings.update');
                });

            /*
            |------------------------------------------------------------------
            | Tools Management
            |------------------------------------------------------------------
            */
            Route::get('/tools/branding', fn () => $comingSoon('Branding'))->name('tools.branding');
            Route::get('/tools/device-logs', fn () => $comingSoon('Device Logs'))->name('tools.device-logs');
            Route::get('/tools/banners', fn () => $comingSoon('Banners'))->name('tools.banners');

            /*
            |------------------------------------------------------------------
            | Login Notice Management
            |------------------------------------------------------------------
            */
            Route::prefix('login-notice')
                ->name('login-notice.')
                ->controller(LoginNoticeController::class)
                ->group(function () {
                    Route::get('/', 'index')->name('index');
                    Route::get('/create', 'create')->name('create');
                    Route::post('/', 'store')->name('store');
                    Route::get('/{id}/edit', 'edit')->whereNumber('id')->name('edit');
                    Route::put('/{id}', 'update')->whereNumber('id')->name('update');
                    Route::patch('/{id}/mark-read', 'markRead')->whereNumber('id')->name('mark-read');
                    Route::delete('/{id}', 'destroy')->whereNumber('id')->name('destroy');
                    Route::post('/bulk-delete', 'bulkDestroy')->name('bulk-destroy');
                });

            /*
            |------------------------------------------------------------------
            | Reseller Notice Management
            |------------------------------------------------------------------
            */
            Route::get('/reseller-notice', fn () => $comingSoon('Reseller Notice'))->name('reseller-notice');

            /*
            |------------------------------------------------------------------
            | Global Settings
            |------------------------------------------------------------------
            */
            Route::prefix('global')->name('global.')->group(function () use ($comingSoon) {
                Route::get('/service-control', [ServiceControlController::class, 'index'])->name('service-control');
                Route::post('/service-control', [ServiceControlController::class, 'update'])->name('service-control.update');
                Route::get('/app-version', [AppVersionController::class, 'index'])->name('app-version');
                Route::post('/app-version', [AppVersionController::class, 'update'])->name('app-version.update');
                Route::get('/commission-limits', fn () => $comingSoon('Commission & Limits'))->name('commission-limits');
                Route::get('/maintenance', [MaintenanceController::class, 'index'])->name('maintenance');
                Route::post('/maintenance', [MaintenanceController::class, 'update'])->name('maintenance.update');
            });

            /*
            |------------------------------------------------------------------
            | Admin Account, Profile Photo, Password, PIN & Trusted Devices
            |------------------------------------------------------------------
            */
            Route::prefix('account')->name('account.')->group(function () use ($comingSoon, $dispatchAdminProfile) {
                Route::get('/profile', fn (Request $r) => $dispatchAdminProfile('index', $r))->name('profile');
                Route::put('/profile', fn (Request $r) => $dispatchAdminProfile('update', $r))
                    ->middleware('throttle:20,1')
                    ->name('profile.update');
                Route::post('/profile/photo', fn (Request $r) => $dispatchAdminProfile('updatePhoto', $r))
                    ->middleware('throttle:10,1')
                    ->name('profile.photo');
                Route::delete('/profile/photo', fn (Request $r) => $dispatchAdminProfile('deletePhoto', $r))
                    ->middleware('throttle:10,1')
                    ->name('profile.photo.delete');

                Route::get('/change-password', fn (Request $r) => $dispatchAdminProfile('showPassword', $r))->name('change-password');
                Route::post('/change-password', fn (Request $r) => $dispatchAdminProfile('updatePassword', $r))
                    ->middleware('throttle:5,1')
                    ->name('change-password.update');

                Route::get('/change-pin', fn (Request $r) => $dispatchAdminProfile('showPin', $r))->name('change-pin');
                Route::post('/change-pin', fn (Request $r) => $dispatchAdminProfile('updatePin', $r))
                    ->middleware('throttle:5,1')
                    ->name('change-pin.update');

                Route::post('/devices/revoke', fn (Request $r) => $dispatchAdminProfile('revokeDevice', $r))
                    ->middleware('throttle:10,1')
                    ->name('devices.revoke');

                Route::get('/google-otp', fn () => $comingSoon('Google OTP'))->name('google-otp');
                Route::get('/email-mobile-otp', fn () => $comingSoon('Email/Mobile OTP'))->name('email-mobile-otp');
                Route::get('/manage-admins', fn () => $comingSoon('Manage Admin User'))->name('manage-admins');
            });

            /*
            |------------------------------------------------------------------
            | Store & E-Commerce
            |------------------------------------------------------------------
            */
            Route::prefix('store')->name('store.')->group(function () use ($comingSoon) {
                Route::get('/products', fn () => $comingSoon('All Products'))->name('products');
                Route::get('/products/create', fn () => $comingSoon('Add Product'))->name('products.create');
                Route::get('/categories', fn () => $comingSoon('Categories'))->name('categories');
                Route::get('/orders', fn () => $comingSoon('Store Orders'))->name('orders');
            });

            Route::prefix('ecommerce')->name('ecommerce.')->group(function () use ($comingSoon) {
                Route::get('/dashboard', fn () => $comingSoon('E-Commerce Dashboard'))->name('dashboard');
                Route::get('/products', fn () => $comingSoon('Manage Products'))->name('products');
                Route::get('/orders', fn () => $comingSoon('Manage Orders'))->name('orders');
                Route::get('/customers', fn () => $comingSoon('Customers'))->name('customers');
                Route::get('/coupons', fn () => $comingSoon('Coupons & Discounts'))->name('coupons');
                Route::get('/shipping', fn () => $comingSoon('Shipping Settings'))->name('shipping');
            });

            /*
            |------------------------------------------------------------------
            | Complain & Support
            |------------------------------------------------------------------
            */
            Route::get('/complain', fn () => $comingSoon('Complain'))->name('complain.index');
            Route::get('/support', fn () => $comingSoon('Support'))->name('support.index');

            /*
            |------------------------------------------------------------------
            | Others (Logs & Online Users)
            |------------------------------------------------------------------
            */
            Route::prefix('others')->name('others.')->group(function () use ($comingSoon) {
                Route::get('/online-users', fn () => $comingSoon('Online Users'))->name('online-users');
                Route::get('/access-logs', fn () => $comingSoon('Access Logs'))->name('access-logs');
                Route::get('/activity-logs', fn () => $comingSoon('Activity Logs'))->name('activity-logs');
                Route::get('/login-logs', fn () => $comingSoon('Login Logs'))->name('login-logs');
                Route::get('/system-logs', fn () => $comingSoon('System Logs'))->name('system-logs');
            });

            /*
            |------------------------------------------------------------------
            | Admin Notifications (Live Summary + Bulk Mark Read & Bulk Delete)
            |------------------------------------------------------------------
            */
            Route::prefix('notifications')->name('notifications.')->middleware('throttle:120,1')->group(function () use ($bdNow, $collectAdminTokens) {
                Route::get('/', function (Request $request) {
                    $admin = $request->user('admin');
                    $live = AdminLiveStatsController::buildSummary();

                    $dbRows = collect();
                    $dbUnread = 0;

                    if ($admin && Schema::hasTable('notifications')) {
                        $morphType = $admin->getMorphClass();
                        $dbRows = DB::table('notifications')
                            ->where('notifiable_id', $admin->getKey())
                            ->where('notifiable_type', $morphType)
                            ->orderByDesc('created_at')
                            ->limit(50)
                            ->get();

                        $dbUnread = DB::table('notifications')
                            ->where('notifiable_id', $admin->getKey())
                            ->where('notifiable_type', $morphType)
                            ->whereNull('read_at')
                            ->count();
                    }

                    $liveTotal = (int) ($live['total'] ?? 0);

                    return response()->json([
                        'data' => $dbRows->isNotEmpty() ? $dbRows : ($live['latest'] ?? []),
                        'unread_count' => $dbUnread > 0 ? $dbUnread : $liveTotal,
                        'pending_summary' => $live,
                        'timezone' => 'Asia/Dhaka',
                    ]);
                })->name('index');

                // Send instant Pay Bill / general test push to active admin devices
                Route::post('/test-push', function (Request $request, NotificationService $notifier) use ($bdNow, $collectAdminTokens) {
                    $type = (string) $request->input('type', 'pay_bill');
                    $tokens = $collectAdminTokens();
                    if (empty($tokens)) {
                        return response()->json([
                            'success' => false,
                            'message' => 'No active admin push token registered.',
                        ], 404);
                    }

                    $title = $type === 'pay_bill' ? 'New Pay Bill Request' : 'Admin Push Alert';
                    $body = $type === 'pay_bill'
                        ? 'Test Pay Bill request received at ' . $bdNow()->format('h:i A') . ' (BST).'
                        : 'Test push alert received at ' . $bdNow()->format('h:i A') . ' (BST).';
                    $targetUrl = $type === 'pay_bill'
                        ? '/admin/pending-requests/pay-bill'
                        : '/admin/pending-requests';

                    $res = $notifier->sendFcmToTokens(
                        $tokens,
                        $title,
                        $body,
                        ['url' => $targetUrl, 'type' => $type === 'pay_bill' ? 'new_pay_bill' : 'admin_test'],
                        null,
                        true
                    );

                    return response()->json([
                        'success' => ((int) ($res['sent'] ?? 0)) > 0,
                        'result' => $res,
                    ]);
                })->middleware('throttle:10,1')->name('test-push');

                // Mark single notification read (scoped strictly to authenticated admin)
                Route::patch('/{notification}/read', function (Request $request, string $notification) use ($bdNow) {
                    $admin = $request->user('admin');
                    if (!$admin || !Schema::hasTable('notifications')) {
                        return response()->json(['success' => true, 'updated' => false]);
                    }

                    $updated = DB::table('notifications')
                        ->where('id', $notification)
                        ->where('notifiable_id', $admin->getKey())
                        ->where('notifiable_type', $admin->getMorphClass())
                        ->whereNull('read_at')
                        ->update(['read_at' => $bdNow()]);

                    return response()->json(['success' => true, 'updated' => (bool) $updated]);
                })->name('read');

                // Mark all notifications read
                Route::post('/read-all', function (Request $request) use ($bdNow) {
                    $admin = $request->user('admin');
                    if (!$admin || !Schema::hasTable('notifications')) {
                        return response()->json(['success' => true, 'updated_count' => 0]);
                    }

                    $count = DB::table('notifications')
                        ->where('notifiable_id', $admin->getKey())
                        ->where('notifiable_type', $admin->getMorphClass())
                        ->whereNull('read_at')
                        ->update(['read_at' => $bdNow()]);

                    return response()->json(['success' => true, 'updated_count' => $count]);
                })->name('read-all');

                // Bulk mark selected notifications read
                Route::post('/bulk-read', function (Request $request) use ($bdNow) {
                    $admin = $request->user('admin');
                    if (!$admin || !Schema::hasTable('notifications')) {
                        return response()->json(['success' => true, 'updated_count' => 0]);
                    }

                    $validated = $request->validate([
                        'ids' => ['required', 'array', 'min:1', 'max:200'],
                        'ids.*' => ['required', 'string', 'max:100'],
                    ]);

                    $count = DB::table('notifications')
                        ->whereIn('id', $validated['ids'])
                        ->where('notifiable_id', $admin->getKey())
                        ->where('notifiable_type', $admin->getMorphClass())
                        ->whereNull('read_at')
                        ->update(['read_at' => $bdNow()]);

                    return response()->json(['success' => true, 'updated_count' => $count]);
                })->middleware('throttle:30,1')->name('bulk-read');

                // Bulk delete selected notifications
                Route::post('/bulk-delete', function (Request $request) {
                    $admin = $request->user('admin');
                    if (!$admin || !Schema::hasTable('notifications')) {
                        return response()->json(['success' => false, 'deleted_count' => 0]);
                    }

                    $validated = $request->validate([
                        'ids' => ['required', 'array', 'min:1', 'max:200'],
                        'ids.*' => ['required', 'string', 'max:100'],
                    ]);

                    $count = DB::table('notifications')
                        ->whereIn('id', $validated['ids'])
                        ->where('notifiable_id', $admin->getKey())
                        ->where('notifiable_type', $admin->getMorphClass())
                        ->delete();

                    return response()->json(['success' => true, 'deleted_count' => $count]);
                })->middleware('throttle:30,1')->name('bulk-delete');

                // Delete all notifications for current admin
                Route::delete('/clear-all', function (Request $request) {
                    $admin = $request->user('admin');
                    if (!$admin || !Schema::hasTable('notifications')) {
                        return response()->json(['success' => false, 'deleted_count' => 0]);
                    }

                    $count = DB::table('notifications')
                        ->where('notifiable_id', $admin->getKey())
                        ->where('notifiable_type', $admin->getMorphClass())
                        ->delete();

                    return response()->json(['success' => true, 'deleted_count' => $count]);
                })->middleware('throttle:10,1')->name('clear-all');

                // Delete single notification
                Route::delete('/{notification}', function (Request $request, string $notification) {
                    $admin = $request->user('admin');
                    if (!$admin || !Schema::hasTable('notifications')) {
                        return response()->json(['success' => false]);
                    }

                    $deleted = DB::table('notifications')
                        ->where('id', $notification)
                        ->where('notifiable_id', $admin->getKey())
                        ->where('notifiable_type', $admin->getMorphClass())
                        ->delete();

                    return response()->json(['success' => (bool) $deleted]);
                })->name('destroy');
            });

            /*
            |------------------------------------------------------------------
            | Settings
            |------------------------------------------------------------------
            */
            Route::prefix('settings')->name('settings.')->group(function () use ($comingSoon) {
                Route::get('/general', [GlobalSettingController::class, 'general'])->name('general');
                Route::post('/general', [GlobalSettingController::class, 'updateGeneral'])->name('general.update');
                Route::get('/website', [ContactSocialController::class, 'index'])->name('website');
                Route::post('/website', [ContactSocialController::class, 'update'])->name('website.update');
                Route::get('/contact-social', fn () => redirect()->route('admin.settings.website'))->name('contact-social');
                Route::get('/smtp', fn () => $comingSoon('SMTP Settings'))->name('smtp');
                Route::get('/sms-gateway', fn () => $comingSoon('SMS Gateway Settings'))->name('sms-gateway');
                Route::get('/notifications', fn () => $comingSoon('Notification Settings'))->name('notifications');
                Route::get('/security', fn () => $comingSoon('Security Settings'))->name('security');
            });
        });
    });