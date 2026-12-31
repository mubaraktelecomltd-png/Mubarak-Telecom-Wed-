<?php

use App\Http\Controllers\Api\ModemQueueController;
use App\Http\Controllers\NewFcmTokenController;
use App\Http\Controllers\User\AuthController;
use App\Models\AddMoneyRequest;
use App\Models\GatewayTransaction;
use App\Models\PaymentGateway;
use App\Models\User;
use App\Models\UserRegistrationRequest;
use App\Services\AppsPayService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;

/*
|--------------------------------------------------------------------------
| TELECOM SERVER PRO - API & WEBHOOK ROUTES
|--------------------------------------------------------------------------
*/

if (!function_exists('tspProcessAppsPayVerification')) {
    /**
     * Unified AppsPay payment verification and fulfillment.
     */
    function tspProcessAppsPayVerification(
        Request $request,
        bool $loginOnSuccess = false
    ): array {
        $candidates = array_values(array_unique(array_filter([
            trim((string) $request->input('ref', '')),
            trim((string) $request->input('transaction_id', '')),
            trim((string) $request->input('transactionId', '')),
            trim((string) $request->input('invoice_id', '')),
            trim((string) $request->input('invoiceId', '')),
            trim((string) $request->input('trx_id', '')),
            trim((string) data_get($request->all(), 'data.transaction_id', '')),
            trim((string) data_get($request->all(), 'data.invoice_id', '')),
        ])));

        if (empty($candidates)) {
            return [
                'ok' => false,
                'http_status' => 400,
                'status' => 'ERROR',
                'purpose' => 'unknown',
                'message' => 'ট্রানজেকশন বা রেফারেন্স আইডি পাওয়া যায়নি।',
            ];
        }

        $tx = null;
        $regReq = null;
        $addReq = null;

        foreach ($candidates as $ref) {
            if (!$regReq) {
                $regReq = UserRegistrationRequest::where('payment_ref', $ref)->first();
            }

            if (!$tx) {
                $tx = GatewayTransaction::where('invoice_id', $ref)
                    ->orWhere('meta_data->ref_code', $ref)
                    ->first();
            }

            if (!$addReq) {
                $addReq = AddMoneyRequest::where('invoice_id', $ref)
                    ->orWhere('trx_id', $ref)
                    ->first();
            }
        }

        if (!$regReq && $tx) {
            $regId = data_get($tx->meta_data, 'user_registration_req_id');
            if ($regId) {
                $regReq = UserRegistrationRequest::find($regId);
            }
        }

        if (!$addReq && $tx) {
            $addReqId = data_get($tx->meta_data, 'add_money_request_id');
            if ($addReqId) {
                $addReq = AddMoneyRequest::find($addReqId);
            }
        }

        if (!$tx && $regReq) {
            $tx = GatewayTransaction::where('invoice_id', $regReq->payment_ref)
                ->orWhere('meta_data->ref_code', $regReq->payment_ref)
                ->first();
        }

        if (!$tx && $addReq && !empty($addReq->invoice_id)) {
            $tx = GatewayTransaction::where('invoice_id', $addReq->invoice_id)->first();
        }

        $purpose = (string) (
            data_get($tx?->meta_data, 'purpose')
            ?? ($regReq
                ? GatewayTransaction::PURPOSE_REGISTRATION
                : ($addReq ? GatewayTransaction::PURPOSE_ADD_MONEY : 'unknown'))
        );

        if (!$tx && !$regReq && !$addReq) {
            return [
                'ok' => false,
                'http_status' => 404,
                'status' => 'ERROR',
                'purpose' => $purpose,
                'message' => 'ট্রানজেকশন রেকর্ড খুঁজে পাওয়া যায়নি।',
            ];
        }

        $gateway = $tx?->gateway
            ?? PaymentGateway::where('status', true)->orderBy('id', 'asc')->first();

        if (!$gateway) {
            return [
                'ok' => false,
                'http_status' => 500,
                'status' => 'ERROR',
                'purpose' => $purpose,
                'message' => 'সক্রিয় পেমেন্ট গেটওয়ে কনফিগারেশন পাওয়া যায়নি।',
            ];
        }

        $verifyIds = array_values(array_unique(array_filter([
            trim((string) $request->input('transactionId', '')),
            trim((string) $request->input('transaction_id', '')),
            trim((string) data_get($request->all(), 'data.transaction_id', '')),
            trim((string) data_get($tx?->raw_response, 'transaction_id', '')),
            trim((string) data_get($tx?->raw_response, 'data.transaction_id', '')),
            trim((string) ($tx?->invoice_id ?? '')),
            trim((string) ($addReq?->invoice_id ?? '')),
            trim((string) ($regReq?->payment_ref ?? '')),
        ])));

        $service = new AppsPayService($gateway);
        $verify = ['status' => 'FAILED', 'raw' => [], 'data' => []];
        $status = 'FAILED';

        foreach ($verifyIds as $vid) {
            $attempt = $service->verifyPayment($vid);
            $attemptStatus = strtoupper((string) ($attempt['status'] ?? 'FAILED'));

            $verify = $attempt;
            $status = $attemptStatus;

            if (in_array($attemptStatus, ['COMPLETED', 'SUCCESS', 'PAID'], true)) {
                break;
            }
        }

        if ($tx) {
            $tx->update([
                'gateway_status' => $status,
                'raw_response' => $verify['raw'] ?? $verify['data'] ?? [],
                'verified_at' => now(),
            ]);
        }

        if (!in_array($status, ['COMPLETED', 'SUCCESS', 'PAID'], true)) {
            return [
                'ok' => false,
                'http_status' => 200,
                'status' => $status,
                'purpose' => $purpose,
                'message' => 'পেমেন্ট এখনো সম্পন্ন হয়নি। বর্তমান স্ট্যাটাস: ' . $status,
            ];
        }

        $resolvedTrxId = trim((string) (
            $verify['transaction_id']
            ?? $request->input('transactionId')
            ?? $request->input('transaction_id')
            ?? ($tx?->invoice_id ?? '')
        ));

        /*
        |--------------------------------------------------------------------------
        | 1. Registration Payment
        |--------------------------------------------------------------------------
        */
        if ($purpose === GatewayTransaction::PURPOSE_REGISTRATION || $regReq) {
            $activatedUser = null;

            if ($regReq) {
                $activatedUser = app(AuthController::class)
                    ->completePendingRegistrationPayment(
                        $regReq->id,
                        $loginOnSuccess ? $request : null,
                        $loginOnSuccess
                    );
            }

            if ($tx && !$tx->is_credited) {
                $tx->update([
                    'user_id' => $activatedUser?->id ?? $tx->user_id,
                    'gateway_status' => GatewayTransaction::STATUS_COMPLETED,
                    'is_credited' => true,
                ]);
            }

            if ($activatedUser && $loginOnSuccess) {
                app(AuthController::class)->loginActivatedUserDirectly($activatedUser, $request);

                if ($request->hasSession()) {
                    $queue = $request->session()->get('push_notifications', []);
                    if (!is_array($queue)) {
                        $queue = [];
                    }

                    $queue[] = [
                        'user_id' => $activatedUser->id,
                        'title' => 'অ্যাকাউন্ট এক্টিভ হয়েছে!',
                        'body' => 'রেজিস্ট্রেশন ফি সফলভাবে পরিশোধ হয়েছে এবং আপনার অ্যাকাউন্ট Active করা হয়েছে।',
                        'message' => 'রেজিস্ট্রেশন ফি সফলভাবে পরিশোধ হয়েছে এবং আপনার অ্যাকাউন্ট Active করা হয়েছে।',
                        'url' => route('user.dashboard'),
                        'reference' => $resolvedTrxId,
                        'created_at' => now()->toDateTimeString(),
                    ];

                    $request->session()->put('push_notifications', array_slice($queue, -10));
                }
            }

            return [
                'ok' => true,
                'http_status' => 200,
                'status' => 'COMPLETED',
                'purpose' => GatewayTransaction::PURPOSE_REGISTRATION,
                'user' => $activatedUser,
                'message' => 'রেজিস্ট্রেশন ফি পেমেন্ট সফল! আপনার অ্যাকাউন্ট Active করা হয়েছে।',
            ];
        }

        /*
        |--------------------------------------------------------------------------
        | 2. Add Money Payment
        |--------------------------------------------------------------------------
        */
        $creditedUser = null;
        $finalAmount = (float) ($addReq?->amount ?? $tx?->amount ?? 0);
        $finalBonus = 0.0;
        $finalCredit = $finalAmount;

        $walletType = strtolower((string) ($addReq?->wallet_type ?? $tx?->wallet_type ?? 'main')) === 'drive'
            ? 'drive'
            : 'main';

        $provider = (string) ($addReq?->provider ?? data_get($tx?->meta_data, 'provider') ?? 'bkash');

        if ($addReq) {
            $addReq->creditUserWallet(
                function (AddMoneyRequest $lockedReq) use ($resolvedTrxId, $walletType, $provider) {
                    $targetUser = User::whereKey($lockedReq->user_id)->lockForUpdate()->firstOrFail();
                    $calc = $targetUser->calculateAddMoneyBonus((float) $lockedReq->amount, $provider, $walletType);

                    $bonus = $lockedReq->bonus_amount !== null
                        ? round((float) $lockedReq->bonus_amount, 2)
                        : round((float) ($calc['commission'] ?? 0), 2);

                    $credit = $lockedReq->total_credit !== null && (float) $lockedReq->total_credit > 0
                        ? round((float) $lockedReq->total_credit, 2)
                        : round((float) $lockedReq->amount + $bonus, 2);

                    $upd = [
                        'commission_percent' => $lockedReq->commission_percent ?? round((float) ($calc['percent'] ?? 0), 2),
                        'bonus_amount' => $bonus,
                        'total_credit' => $credit,
                    ];

                    if (empty($lockedReq->trx_id) && $resolvedTrxId !== '') {
                        $upd['trx_id'] = strtoupper($resolvedTrxId);
                    }

                    $lockedReq->update($upd);
                    $targetUser->creditWallet($credit, $walletType);
                }
            );

            $addReq->refresh();
            $finalAmount = (float) $addReq->amount;
            $finalBonus = (float) $addReq->bonus_amount;
            $finalCredit = (float) $addReq->total_credit;
            $creditedUser = User::find($addReq->user_id);

            if ($tx && !$tx->is_credited) {
                $tx->update([
                    'bonus_amount' => $finalBonus,
                    'total_credit' => $finalCredit,
                    'is_credited' => true,
                ]);
            }
        } elseif ($tx) {
            DB::transaction(function () use ($tx, $walletType, $provider, &$finalBonus, &$finalCredit, &$creditedUser) {
                $lockedTx = GatewayTransaction::whereKey($tx->getKey())->lockForUpdate()->first();
                if (!$lockedTx || $lockedTx->is_credited) {
                    return;
                }

                $userId = $lockedTx->user_id ?? data_get($lockedTx->meta_data, 'user_id');
                if (!$userId) {
                    return;
                }

                $targetUser = User::whereKey($userId)->lockForUpdate()->firstOrFail();
                $calc = $lockedTx->applyCommissionFromUser($targetUser, $provider);

                $finalBonus = round((float) ($calc['commission'] ?? 0), 2);
                $finalCredit = round((float) ($calc['total_credit'] ?? $lockedTx->amount), 2);

                $targetUser->creditWallet($finalCredit, $walletType);

                $lockedTx->update([
                    'bonus_amount' => $finalBonus,
                    'total_credit' => $finalCredit,
                    'is_credited' => true,
                ]);

                $creditedUser = $targetUser;
            });
        }

        /*
        |--------------------------------------------------------------------------
        | 3. Notifications
        |--------------------------------------------------------------------------
        */
        if ($creditedUser) {
            $walletLabel = $walletType === 'drive' ? 'Drive Balance' : 'Main Balance';
            $msg = strtoupper($provider)
                . ' এর মাধ্যমে ৳' . number_format($finalAmount, 2)
                . ' জমা হয়েছে (কমিশন +৳' . number_format($finalBonus, 2)
                . ')। ' . $walletLabel . '-এ মোট ৳' . number_format($finalCredit, 2) . ' যুক্ত হয়েছে।';

            if ($request->hasSession()) {
                $queue = $request->session()->get('push_notifications', []);
                if (!is_array($queue)) {
                    $queue = [];
                }

                $queue[] = [
                    'user_id' => $creditedUser->id,
                    'title' => 'Add Money সফল হয়েছে!',
                    'body' => $msg,
                    'message' => $msg,
                    'url' => route('user.add-money'),
                    'total_credit' => $finalCredit,
                    'reference' => $resolvedTrxId,
                    'created_at' => now()->toDateTimeString(),
                ];

                $request->session()->put('push_notifications', array_slice($queue, -10));
            }

            foreach (['user_notifications', 'notifications'] as $nTable) {
                if (!Schema::hasTable($nTable)) {
                    continue;
                }

                try {
                    $row = [];
                    if (Schema::hasColumn($nTable, 'user_id')) {
                        $row['user_id'] = $creditedUser->id;
                    }
                    if (Schema::hasColumn($nTable, 'title')) {
                        $row['title'] = 'Add Money সফল হয়েছে!';
                    }
                    if (Schema::hasColumn($nTable, 'message')) {
                        $row['message'] = $msg;
                    } elseif (Schema::hasColumn($nTable, 'body')) {
                        $row['body'] = $msg;
                    }
                    if (Schema::hasColumn($nTable, 'url')) {
                        $row['url'] = route('user.add-money');
                    }
                    if (Schema::hasColumn($nTable, 'is_read')) {
                        $row['is_read'] = 0;
                    }
                    if (Schema::hasColumn($nTable, 'status')) {
                        $row['status'] = 1;
                    }
                    if (Schema::hasColumn($nTable, 'created_at')) {
                        $row['created_at'] = now();
                    }
                    if (Schema::hasColumn($nTable, 'updated_at')) {
                        $row['updated_at'] = now();
                    }

                    if (!empty($row)) {
                        DB::table($nTable)->insert($row);
                        break;
                    }
                } catch (\Throwable $e) {
                    Log::warning('AppsPay webhook DB notification skipped', ['error' => $e->getMessage()]);
                }
            }
        }

        return [
            'ok' => true,
            'http_status' => 200,
            'status' => 'COMPLETED',
            'purpose' => GatewayTransaction::PURPOSE_ADD_MONEY,
            'message' => "পেমেন্ট সফল! ৳{$finalAmount} এর সাথে ৳{$finalBonus} কমিশনসহ মোট ৳{$finalCredit} ব্যালেন্স যুক্ত হয়েছে।",
        ];
    }
}

/*
|--------------------------------------------------------------------------
| API V1 ROUTES
|--------------------------------------------------------------------------
*/

Route::prefix('v1')->group(function () {
    // Health check
    Route::get('/health', function () {
        $siteName = DB::table('site_settings')
            ->where('setting_key', 'site_name')
            ->value('setting_value') ?: 'Mubarak Telecom';

        return response()->json([
            'success' => true,
            'app' => $siteName,
            'site_name' => $siteName,
            'domain' => request()->getHost(),
            'website_url' => 'https://demo5.mubkbd.top',
            'version' => '1.0.0',
            'timezone' => config('app.timezone'),
        ]);
    })->name('api.v1.health');

    /*
    |--------------------------------------------------------------------------
    | NEW ANDROID APP FCM TOKEN API
    |--------------------------------------------------------------------------
    | This route uses the new fcm_tokens table through
    | App\Http\Controllers\NewFcmTokenController.
    | Keep the existing authentication guard selection for compatibility.
    */
    $fcmMiddlewares = [];
    foreach (['sanctum', 'api'] as $guard) {
        if (config("auth.guards.{$guard}")) {
            $fcmMiddlewares[] = "auth:{$guard}";
            break;
        }
    }
    if (empty($fcmMiddlewares)) {
        $fcmMiddlewares[] = 'auth';
    }

    Route::middleware($fcmMiddlewares)
        ->prefix('fcm-tokens')
        ->name('api.v1.fcm-tokens.')
        ->group(function () {
            Route::post('/', [NewFcmTokenController::class, 'store'])->name('store');
            Route::delete('/', [NewFcmTokenController::class, 'destroy'])->name('destroy');
            Route::delete('/all', [NewFcmTokenController::class, 'destroyAll'])->name('destroy-all');
        });

    // AppsPay Verification & Callbacks
    Route::prefix('payment/appspay')
        ->name('api.v1.payment.appspay.')
        ->group(function () {
            Route::match(['get', 'post'], '/verify', function (Request $request) {
                $res = tspProcessAppsPayVerification($request, false);
                return response()->json($res, $res['http_status']);
            })->name('verify');

            Route::get('/success', function (Request $request) {
                $res = tspProcessAppsPayVerification($request, true);

                if ($res['ok'] && $res['purpose'] === GatewayTransaction::PURPOSE_REGISTRATION) {
                    return redirect()->route('user.dashboard')->with('success', $res['message']);
                }

                if ($res['ok']) {
                    return redirect()->route('user.add-money')->with('success', $res['message']);
                }

                if ($res['purpose'] === GatewayTransaction::PURPOSE_REGISTRATION) {
                    return redirect()->route('user.register')->with('error', $res['message']);
                }

                return redirect()->route('user.add-money')->with('error', $res['message']);
            })->name('success');

            Route::get('/cancel', function (Request $request) {
                $ref = trim((string) (
                    $request->query('ref')
                    ?? $request->query('transactionId')
                    ?? $request->query('transaction_id')
                    ?? $request->query('invoice_id')
                    ?? ''
                ));

                $isReg = false;
                if ($ref !== '') {
                    $tx = GatewayTransaction::where('invoice_id', $ref)
                        ->orWhere('meta_data->ref_code', $ref)
                        ->first();

                    $isReg = (
                        data_get($tx?->meta_data, 'purpose') === GatewayTransaction::PURPOSE_REGISTRATION
                    ) || UserRegistrationRequest::where('payment_ref', $ref)->exists();
                }

                if ($isReg) {
                    return redirect()
                        ->route('user.register')
                        ->with('error', 'রেজিস্ট্রেশন ফি পেমেন্ট বাতিল করা হয়েছে। পেমেন্ট সম্পন্ন করলে অ্যাকাউন্ট Active হবে।');
                }

                return redirect()
                    ->route('user.add-money')
                    ->with('error', 'পেমেন্ট বাতিল করা হয়েছে।');
            })->name('cancel');
        });
});

/*
|--------------------------------------------------------------------------
| Legacy Modem API Aliases
|--------------------------------------------------------------------------
*/
Route::prefix('modem')
    ->name('api.modem.')
    ->group(function () {
        Route::get('/pending', [ModemQueueController::class, 'pending'])->name('pending');
        Route::post('/report', [ModemQueueController::class, 'report'])->name('report');
    });
