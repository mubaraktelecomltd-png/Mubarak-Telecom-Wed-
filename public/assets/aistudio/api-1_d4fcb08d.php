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
use App\Services\NotificationService;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use InvalidArgumentException;
use RuntimeException;
use Throwable;

/*
|--------------------------------------------------------------------------
| MUBARAK TELECOM - HARDENED API & WEBHOOK ROUTES
|--------------------------------------------------------------------------
*/

if (!function_exists('mtNormalizeTrxId')) {
    function mtNormalizeTrxId(mixed $value): string
    {
        $ascii = strtr((string) $value, [
            '০' => '0', '১' => '1', '২' => '2', '৩' => '3', '৪' => '4',
            '৫' => '5', '৬' => '6', '৭' => '7', '৮' => '8', '৯' => '9',
            '٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4',
            '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9',
            '۰' => '0', '۱' => '1', '۲' => '2', '۳' => '3', '۴' => '4',
            '۵' => '5', '۶' => '6', '۷' => '7', '۸' => '8', '۹' => '9',
        ]);

        return preg_replace('/[\s\x{200B}-\x{200D}\x{FEFF}]+/u', '', strtoupper(trim($ascii))) ?? '';
    }
}

if (!function_exists('mtIsDuplicateKeyError')) {
    function mtIsDuplicateKeyError(QueryException $e): bool
    {
        return (int) ($e->errorInfo[1] ?? 0) === 1062 || (string) $e->getCode() === '23000';
    }
}

if (!function_exists('mtIsTrxUsedGlobally')) {
    function mtIsTrxUsedGlobally(
        array $candidates,
        ?int $ignoreRequestId = null,
        ?int $ignoreTxId = null
    ): bool {
        $clean = array_values(array_unique(array_filter(array_map('mtNormalizeTrxId', $candidates))));
        if (empty($clean)) {
            return false;
        }

        if (Schema::hasTable('used_transaction_ids')) {
            $regQuery = DB::table('used_transaction_ids')->whereIn('trx_id', $clean);
            if ($ignoreRequestId !== null) {
                $regQuery->where(function ($q) use ($ignoreRequestId) {
                    $q->whereNull('add_money_request_id')
                      ->orWhere('add_money_request_id', '!=', $ignoreRequestId);
                });
            }
            if ($regQuery->exists()) {
                return true;
            }
        }

        if (Schema::hasTable('add_money_requests')) {
            $reqQuery = AddMoneyRequest::whereIn(DB::raw('UPPER(TRIM(trx_id))'), $clean)
                ->where('status', AddMoneyRequest::STATUS_COMPLETED);
            if ($ignoreRequestId !== null) {
                $reqQuery->where('id', '!=', $ignoreRequestId);
            }
            if ($reqQuery->exists()) {
                return true;
            }
        }

        if (Schema::hasTable('sms_inbox_logs')) {
            $smsQuery = DB::table('sms_inbox_logs')
                ->where('is_used', true)
                ->whereIn(DB::raw('UPPER(TRIM(trx_id))'), $clean);
            if ($ignoreRequestId !== null) {
                $smsQuery->where(function ($q) use ($ignoreRequestId) {
                    $q->whereNull('matched_request_id')
                      ->orWhere('matched_request_id', '!=', $ignoreRequestId);
                });
            }
            if ($smsQuery->exists()) {
                return true;
            }
        }

        if (Schema::hasTable('gateway_transactions')) {
            $hasTxCol = Schema::hasColumn('gateway_transactions', 'trx_id');
            $txQuery = GatewayTransaction::where('is_credited', true)
                ->where(function ($q) use ($clean, $hasTxCol) {
                    $q->whereIn(DB::raw('UPPER(TRIM(invoice_id))'), $clean);
                    if ($hasTxCol) {
                        $q->orWhereIn(DB::raw('UPPER(TRIM(trx_id))'), $clean);
                    }
                    foreach ($clean as $id) {
                        $q->orWhereRaw('JSON_VALID(raw_response) AND UPPER(JSON_UNQUOTE(JSON_EXTRACT(raw_response, "$.trx_id"))) = ?', [$id])
                          ->orWhereRaw('JSON_VALID(raw_response) AND UPPER(JSON_UNQUOTE(JSON_EXTRACT(raw_response, "$.payment_trx_id"))) = ?', [$id])
                          ->orWhereRaw('JSON_VALID(raw_response) AND UPPER(JSON_UNQUOTE(JSON_EXTRACT(raw_response, "$.data.trx_id"))) = ?', [$id])
                          ->orWhereRaw('JSON_VALID(raw_response) AND UPPER(JSON_UNQUOTE(JSON_EXTRACT(raw_response, "$.data.payment_trx_id"))) = ?', [$id]);
                    }
                });
            if ($ignoreTxId !== null) {
                $txQuery->where('id', '!=', $ignoreTxId);
            }
            if ($txQuery->exists()) {
                return true;
            }
        }

        return false;
    }
}

if (!function_exists('mtReserveTrxIdsAtomically')) {
    /**
     * Fail-closed atomic reservation inside the global UNIQUE registry.
     */
    function mtReserveTrxIdsAtomically(
        array $trxIds,
        int $userId,
        ?int $requestId,
        string $walletType,
        string $source
    ): bool {
        $clean = array_values(array_unique(array_filter(array_map('mtNormalizeTrxId', $trxIds))));
        if (empty($clean) || !Schema::hasTable('used_transaction_ids')) {
            return false;
        }

        foreach ($clean as $id) {
            $existing = DB::table('used_transaction_ids')
                ->where('trx_id', $id)
                ->lockForUpdate()
                ->first();

            if ($existing) {
                if ($requestId !== null && (int) ($existing->add_money_request_id ?? 0) === $requestId) {
                    continue;
                }
                return false;
            }

            try {
                DB::table('used_transaction_ids')->insert([
                    'trx_id'               => $id,
                    'user_id'              => $userId,
                    'add_money_request_id' => $requestId,
                    'wallet_type'          => $walletType,
                    'source'               => $source,
                    'created_at'           => now(),
                ]);
            } catch (QueryException $e) {
                if (mtIsDuplicateKeyError($e)) {
                    return false;
                }
                throw $e;
            }
        }

        return true;
    }
}

if (!function_exists('mtCreditExactWalletColumn')) {
    function mtCreditExactWalletColumn(User $lockedUser, float $amount, string $walletType): void
    {
        $credit = round($amount, 2);
        if ($credit <= 0) {
            throw new InvalidArgumentException('Credit amount must be greater than zero.');
        }

        $column = $walletType === 'drive' ? 'drive_balance' : 'balance';
        if (!Schema::hasColumn('users', $column)) {
            throw new RuntimeException("Missing wallet column '{$column}' on users table.");
        }

        $current = (float) (DB::table('users')
            ->where('id', $lockedUser->id)
            ->lockForUpdate()
            ->value($column) ?? 0);

        DB::table('users')
            ->where('id', $lockedUser->id)
            ->update([
                $column      => round($current + $credit, 2),
                'updated_at' => now(),
            ]);
    }
}

if (!function_exists('mtDispatchAddMoneyPush')) {
    /**
     * Direct English FCM push notifications (User + Admin Panel).
     * Zero DB writes to `notifications` or `user_notifications`.
     */
    function mtDispatchAddMoneyPush(
        User $user,
        int $requestId,
        float $amount,
        float $bonus,
        float $totalCredit,
        string $walletType,
        string $provider,
        string $trxId
    ): void {
        try {
            $notifier = app(NotificationService::class);
        } catch (Throwable $e) {
            Log::error('AppsPay API: NotificationService resolve failed', ['error' => $e->getMessage()]);
            return;
        }

        $walletLabel = $walletType === 'drive' ? 'Drive Balance' : 'Main Balance';
        $providerLabel = strtoupper($provider !== '' ? $provider : 'GATEWAY');
        $siteName = trim((string) config('firebase.site_name', config('app.name', 'Mubarak Telecom')));
        $userDisplay = trim((string) ($user->name ?? ('User #' . $user->id)));
        if (!empty($user->phone)) {
            $userDisplay .= ' (' . trim((string) $user->phone) . ')';
        }

        $amountText = number_format($amount, 2, '.', '');
        $bonusText = number_format($bonus, 2, '.', '');
        $totalText = number_format($totalCredit, 2, '.', '');

        $meta = [
            'site_name'    => $siteName !== '' ? $siteName : 'Mubarak Telecom',
            'lang'         => 'en',
            'dir'          => 'ltr',
            'request_id'   => (string) $requestId,
            'wallet_type'  => $walletType,
            'provider'     => strtolower($provider),
            'mode'         => 'gateway_webhook',
            'amount'       => $amountText,
            'bonus_amount' => $bonusText,
            'total_credit' => $totalText,
            'trx_id'       => $trxId,
            'status'       => 'completed',
        ];

        try {
            $bonusPart = $bonus > 0 ? " • Bonus: +BDT {$bonusText}" : '';
            $notifier->notifyUser(
                (int) $user->id,
                "Add Money Successful (#{$requestId})",
                "{$providerLabel} • {$walletLabel} • BDT {$totalText}{$bonusPart} • TrxID: {$trxId}",
                array_merge($meta, [
                    'type' => 'add_money_status',
                    'url'  => url('/user/history'),
                ])
            );
        } catch (Throwable $e) {
            Log::error('AppsPay API user FCM push failed', [
                'request_id' => $requestId,
                'error'      => $e->getMessage(),
            ]);
        }

        try {
            $notifier->notifyAdminPush(
                "Add Money Completed (#{$requestId})",
                "{$providerLabel} • {$walletLabel} • BDT {$totalText} • By: {$userDisplay} • TrxID: {$trxId}",
                array_merge($meta, [
                    'type'         => 'admin_add_money_completed',
                    'request_type' => 'add_money',
                    'user_id'      => (string) $user->id,
                    'url'          => '/admin/pending-requests/add-money',
                ])
            );
        } catch (Throwable $e) {
            Log::error('AppsPay API admin FCM push failed', [
                'request_id' => $requestId,
                'error'      => $e->getMessage(),
            ]);
        }
    }
}

if (!function_exists('tspProcessAppsPayVerification')) {
    /**
     * Unified, fail-closed AppsPay payment verification and fulfillment.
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
                'ok'          => false,
                'http_status' => 400,
                'status'      => 'ERROR',
                'purpose'     => 'unknown',
                'message'     => 'Transaction or reference ID is missing.',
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
                    ->orWhereRaw('JSON_VALID(meta_data) AND JSON_UNQUOTE(JSON_EXTRACT(meta_data, "$.ref_code")) = ?', [$ref])
                    ->first();
            }

            if (!$addReq) {
                $addReq = AddMoneyRequest::where('invoice_id', $ref)
                    ->orWhereRaw('UPPER(TRIM(trx_id)) = ?', [mtNormalizeTrxId($ref)])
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
                ->orWhereRaw('JSON_VALID(meta_data) AND JSON_UNQUOTE(JSON_EXTRACT(meta_data, "$.ref_code")) = ?', [$regReq->payment_ref])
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
                'ok'          => false,
                'http_status' => 404,
                'status'      => 'ERROR',
                'purpose'     => $purpose,
                'message'     => 'Transaction record was not found.',
            ];
        }

        // Never credit reseller wallets for admin test payments
        if ($tx && strtolower((string) data_get($tx->meta_data, 'source', '')) === 'admin_test') {
            return [
                'ok'          => false,
                'http_status' => 200,
                'status'      => 'TEST_ONLY',
                'purpose'     => $purpose,
                'message'     => 'Admin test payments cannot credit user wallets.',
            ];
        }

        $lockKey = 'appspay_verify:' . sha1(($addReq?->id ?? '0') . ':' . ($regReq?->id ?? '0') . ':' . ($tx?->id ?? '0'));
        $verifyLock = Cache::lock($lockKey, 15);
        if (!$verifyLock->get()) {
            return [
                'ok'          => false,
                'http_status' => 409,
                'status'      => 'PROCESSING',
                'purpose'     => $purpose,
                'message'     => 'This payment is currently being verified. Please wait.',
            ];
        }

        try {
            $gateway = $tx?->gateway
                ?? PaymentGateway::where('status', true)->orderBy('id', 'asc')->first();

            if (!$gateway) {
                return [
                    'ok'          => false,
                    'http_status' => 500,
                    'status'      => 'ERROR',
                    'purpose'     => $purpose,
                    'message'     => 'No active payment gateway configuration found.',
                ];
            }

            $verifyIds = array_values(array_unique(array_filter([
                trim((string) ($tx?->invoice_id ?? '')),
                trim((string) ($addReq?->invoice_id ?? '')),
                trim((string) ($regReq?->payment_ref ?? '')),
                trim((string) $request->input('transactionId', '')),
                trim((string) $request->input('transaction_id', '')),
                trim((string) data_get($request->all(), 'data.transaction_id', '')),
            ])));

            $service = new AppsPayService($gateway);
            $verify = ['ok' => false, 'status' => 'FAILED', 'raw' => [], 'data' => []];
            $status = 'FAILED';

            foreach ($verifyIds as $vid) {
                $attempt = $service->verifyPayment($vid);
                $attemptStatus = strtoupper(trim((string) ($attempt['status'] ?? 'FAILED')));

                $verify = $attempt;
                $status = $attemptStatus;

                if ($attemptStatus === 'COMPLETED' && !empty($attempt['ok'])) {
                    break;
                }
            }

            $raw = is_array($verify['raw'] ?? null) ? $verify['raw'] : (is_array($verify['data'] ?? null) ? $verify['data'] : []);

            if ($tx) {
                $tx->update([
                    'gateway_status' => $status,
                    'raw_response'   => $raw,
                    'verified_at'    => now(),
                ]);
            }

            if ($status !== 'COMPLETED' || empty($verify['ok'])) {
                return [
                    'ok'          => false,
                    'http_status' => 200,
                    'status'      => $status,
                    'purpose'     => $purpose,
                    'message'     => 'Payment is not completed yet. Current status: ' . $status,
                ];
            }

            // Fail-closed metadata and amount verification
            $verifiedMeta = is_array($verify['meta_data'] ?? null)
                ? $verify['meta_data']
                : (is_array(data_get($raw, 'meta_data')) ? data_get($raw, 'meta_data') : []);

            $expectedAmount = $addReq !== null
                ? (float) $addReq->amount
                : ($tx !== null ? (float) $tx->amount : ($regReq !== null ? (float) ($regReq->amount ?? 0) : null));

            $verifiedAmount = $verify['amount']
                ?? data_get($raw, 'amount')
                ?? data_get($raw, 'payment_amount')
                ?? data_get($raw, 'paymentAmount')
                ?? data_get($raw, 'data.amount')
                ?? null;

            if ($verifiedAmount === null || !is_numeric($verifiedAmount)) {
                Log::error('AppsPay verify blocked: missing verified amount', [
                    'tx_id'   => $tx?->id,
                    'add_id'  => $addReq?->id,
                    'raw_key' => array_keys($raw),
                ]);

                return [
                    'ok'          => false,
                    'http_status' => 422,
                    'status'      => 'UNVERIFIED_AMOUNT',
                    'purpose'     => $purpose,
                    'message'     => 'Payment verification blocked: gateway did not return a verified amount.',
                ];
            }

            if ($expectedAmount !== null && $expectedAmount > 0 && abs((float) $verifiedAmount - $expectedAmount) > 0.01) {
                Log::error('AppsPay verify blocked: amount mismatch', [
                    'expected' => $expectedAmount,
                    'got'      => $verifiedAmount,
                    'tx_id'    => $tx?->id,
                    'add_id'   => $addReq?->id,
                ]);

                return [
                    'ok'          => false,
                    'http_status' => 422,
                    'status'      => 'AMOUNT_MISMATCH',
                    'purpose'     => $purpose,
                    'message'     => 'Payment verification blocked: amount mismatch detected.',
                ];
            }

            // Require distinct real MFS TrxID (reject responses that only echo invoice_id)
            $knownInvoiceUpper = array_values(array_unique(array_filter([
                mtNormalizeTrxId($tx?->invoice_id ?? ''),
                mtNormalizeTrxId($addReq?->invoice_id ?? ''),
                mtNormalizeTrxId($regReq?->payment_ref ?? ''),
            ])));

            $explicitTrxCandidates = array_values(array_unique(array_filter(array_map('mtNormalizeTrxId', [
                $verify['trx_id'] ?? '',
                $verify['payment_trx_id'] ?? '',
                $verify['gateway_tx_id'] ?? '',
                data_get($raw, 'trx_id', ''),
                data_get($raw, 'payment_trx_id', ''),
                data_get($raw, 'data.trx_id', ''),
                data_get($raw, 'data.payment_trx_id', ''),
                data_get($raw, 'data.mfs_trx_id', ''),
            ]))));

            $realMfsTrxIds = array_values(array_filter(
                $explicitTrxCandidates,
                static fn (string $id): bool => strlen($id) >= 4 && !in_array($id, $knownInvoiceUpper, true)
            ));

            if (empty($realMfsTrxIds)) {
                Log::error('AppsPay verify blocked: missing real MFS TrxID (echoed invoice_id or empty)', [
                    'tx_id'    => $tx?->id,
                    'add_id'   => $addReq?->id,
                    'invoices' => $knownInvoiceUpper,
                    'raw_keys' => array_keys($raw),
                ]);

                return [
                    'ok'          => false,
                    'http_status' => 422,
                    'status'      => 'MISSING_REAL_TRX_ID',
                    'purpose'     => $purpose,
                    'message'     => 'Payment verification blocked: gateway did not return a verified MFS Transaction ID.',
                ];
            }

            $primaryTrxId = $realMfsTrxIds[0];
            $allReserveIds = array_values(array_unique(array_merge($realMfsTrxIds, $knownInvoiceUpper)));

            // Validate ownership metadata whenever provided
            if ($addReq) {
                if (!empty($verifiedMeta['user_id']) && (int) $verifiedMeta['user_id'] !== (int) $addReq->user_id) {
                    return [
                        'ok'          => false,
                        'http_status' => 403,
                        'status'      => 'USER_MISMATCH',
                        'purpose'     => $purpose,
                        'message'     => 'Payment verification failed: user mismatch.',
                    ];
                }
                if (!empty($verifiedMeta['add_money_request_id']) && (int) $verifiedMeta['add_money_request_id'] !== (int) $addReq->id) {
                    return [
                        'ok'          => false,
                        'http_status' => 403,
                        'status'      => 'REQUEST_MISMATCH',
                        'purpose'     => $purpose,
                        'message'     => 'Payment verification failed: request mismatch.',
                    ];
                }
                $localRef = (string) ($tx ? data_get($tx->meta_data, 'ref_code', '') : '');
                $remoteRef = (string) ($verifiedMeta['ref_code'] ?? '');
                if ($localRef !== '' && $remoteRef !== '' && !hash_equals($localRef, $remoteRef)) {
                    return [
                        'ok'          => false,
                        'http_status' => 403,
                        'status'      => 'REF_MISMATCH',
                        'purpose'     => $purpose,
                        'message'     => 'Payment verification failed: reference mismatch.',
                    ];
                }
            }

            /*
            |--------------------------------------------------------------------------
            | 1. Registration Payment
            |--------------------------------------------------------------------------
            */
            if ($purpose === GatewayTransaction::PURPOSE_REGISTRATION || $regReq) {
                if (!Schema::hasTable('used_transaction_ids')) {
                    return [
                        'ok'          => false,
                        'http_status' => 503,
                        'status'      => 'LOCK_TABLE_MISSING',
                        'purpose'     => GatewayTransaction::PURPOSE_REGISTRATION,
                        'message'     => 'Payment lock table is missing. Please contact administrator.',
                    ];
                }

                $activatedUser = null;
                $duplicateRegTrx = false;

                DB::transaction(function () use ($regReq, $tx, $realMfsTrxIds, $allReserveIds, $loginOnSuccess, $request, &$activatedUser, &$duplicateRegTrx) {
                    if ($regReq && mtIsTrxUsedGlobally($realMfsTrxIds, null, $tx?->id)) {
                        $duplicateRegTrx = true;
                        return;
                    }

                    if ($regReq) {
                        $activatedUser = app(AuthController::class)
                            ->completePendingRegistrationPayment(
                                $regReq->id,
                                $loginOnSuccess ? $request : null,
                                $loginOnSuccess
                            );
                    }

                    $targetUserId = (int) ($activatedUser?->id ?? $tx?->user_id ?? 0);
                    if ($targetUserId > 0) {
                        $reserved = mtReserveTrxIdsAtomically(
                            $allReserveIds,
                            $targetUserId,
                            null,
                            'main',
                            'gateway_registration'
                        );
                        if (!$reserved) {
                            $duplicateRegTrx = true;
                            throw new RuntimeException('DUPLICATE_TRX_BLOCKED');
                        }
                    }

                    if ($tx && !$tx->is_credited) {
                        $txUpdate = [
                            'user_id'        => $activatedUser?->id ?? $tx->user_id,
                            'gateway_status' => GatewayTransaction::STATUS_COMPLETED,
                            'is_credited'    => true,
                        ];
                        if (Schema::hasColumn('gateway_transactions', 'trx_id')) {
                            $txUpdate['trx_id'] = $realMfsTrxIds[0];
                        }
                        $tx->update($txUpdate);
                    }
                }, 3);

                if ($duplicateRegTrx) {
                    return [
                        'ok'          => false,
                        'http_status' => 409,
                        'status'      => 'DUPLICATE_TRX',
                        'purpose'     => GatewayTransaction::PURPOSE_REGISTRATION,
                        'message'     => "Transaction ID ({$primaryTrxId}) has already been used.",
                    ];
                }

                if ($activatedUser && $loginOnSuccess) {
                    app(AuthController::class)->loginActivatedUserDirectly($activatedUser, $request);
                }

                return [
                    'ok'          => true,
                    'http_status' => 200,
                    'status'      => 'COMPLETED',
                    'purpose'     => GatewayTransaction::PURPOSE_REGISTRATION,
                    'user'        => $activatedUser,
                    'message'     => 'Registration fee payment verified. Your account is now active.',
                ];
            }

            /*
            |--------------------------------------------------------------------------
            | 2. Add Money Payment (Fail-Closed Atomic Single-Use Credit)
            |--------------------------------------------------------------------------
            */
            if (!Schema::hasTable('used_transaction_ids')) {
                Log::critical('AppsPay AddMoney credit blocked: used_transaction_ids table missing.');
                return [
                    'ok'          => false,
                    'http_status' => 503,
                    'status'      => 'LOCK_TABLE_MISSING',
                    'purpose'     => GatewayTransaction::PURPOSE_ADD_MONEY,
                    'message'     => 'Auto Add Money is paused: global TrxID lock table is missing.',
                ];
            }

            $credited = false;
            $alreadyCompleted = false;
            $duplicateTrx = false;
            $pushPayload = null;

            try {
                DB::transaction(function () use (
                    $addReq,
                    $tx,
                    $primaryTrxId,
                    $allReserveIds,
                    $realMfsTrxIds,
                    &$credited,
                    &$alreadyCompleted,
                    &$duplicateTrx,
                    &$pushPayload
                ) {
                    $lockedReq = $addReq
                        ? AddMoneyRequest::whereKey($addReq->id)->lockForUpdate()->first()
                        : null;
                    $lockedTx = $tx
                        ? GatewayTransaction::whereKey($tx->id)->lockForUpdate()->first()
                        : null;

                    if ($lockedReq) {
                        $reqStatus = strtolower(trim((string) $lockedReq->status));
                        if ($reqStatus === AddMoneyRequest::STATUS_COMPLETED) {
                            $alreadyCompleted = true;
                            return;
                        }
                        if (in_array($reqStatus, [AddMoneyRequest::STATUS_CANCELLED, 'failed'], true)) {
                            throw new RuntimeException('CANCELLED_REQUEST');
                        }
                    }

                    if ($lockedTx && $lockedTx->is_credited) {
                        $alreadyCompleted = true;
                        return;
                    }

                    if (mtIsTrxUsedGlobally($realMfsTrxIds, $lockedReq?->id, $lockedTx?->id)) {
                        $duplicateTrx = true;
                        if ($lockedReq) {
                            $lockedReq->update([
                                'status'     => AddMoneyRequest::STATUS_CANCELLED,
                                'trx_id'     => $primaryTrxId,
                                'admin_note' => "Duplicate TrxID blocked globally via gateway webhook ({$primaryTrxId}).",
                            ]);
                        }
                        return;
                    }

                    $targetUserId = (int) ($lockedReq?->user_id ?? $lockedTx?->user_id ?? data_get($lockedTx?->meta_data, 'user_id', 0));
                    if ($targetUserId <= 0) {
                        throw new RuntimeException('MISSING_USER');
                    }

                    $walletType = strtolower(trim((string) ($lockedReq?->wallet_type ?? $lockedTx?->wallet_type ?? 'main'))) === 'drive'
                        ? 'drive'
                        : 'main';

                    $reserved = mtReserveTrxIdsAtomically(
                        $allReserveIds,
                        $targetUserId,
                        $lockedReq?->id,
                        $walletType,
                        'gateway_api'
                    );

                    if (!$reserved) {
                        $duplicateTrx = true;
                        if ($lockedReq) {
                            $lockedReq->update([
                                'status'     => AddMoneyRequest::STATUS_CANCELLED,
                                'trx_id'     => $primaryTrxId,
                                'admin_note' => "Duplicate TrxID lock collision via gateway webhook ({$primaryTrxId}).",
                            ]);
                        }
                        return;
                    }

                    $targetUser = User::whereKey($targetUserId)->lockForUpdate()->firstOrFail();
                    $baseAmount = round((float) ($lockedReq?->amount ?? $lockedTx?->amount ?? 0), 2);
                    $provider = (string) ($lockedReq?->provider ?? data_get($lockedTx?->meta_data, 'provider') ?? 'bkash');

                    $calc = $targetUser->calculateAddMoneyBonus($baseAmount, $provider, $walletType);
                    $finalBonus = ($lockedReq && $lockedReq->bonus_amount !== null)
                        ? round((float) $lockedReq->bonus_amount, 2)
                        : round((float) ($calc['commission'] ?? 0), 2);
                    $finalCredit = ($lockedReq && $lockedReq->total_credit !== null && (float) $lockedReq->total_credit > 0)
                        ? round((float) $lockedReq->total_credit, 2)
                        : round($baseAmount + $finalBonus, 2);

                    mtCreditExactWalletColumn($targetUser, $finalCredit, $walletType);

                    if ($lockedReq) {
                        $lockedReq->update([
                            'trx_id'             => $primaryTrxId,
                            'commission_percent' => $lockedReq->commission_percent ?? round((float) ($calc['percent'] ?? 0), 2),
                            'bonus_amount'       => $finalBonus,
                            'total_credit'       => $finalCredit,
                            'wallet_type'        => $walletType,
                            'status'             => AddMoneyRequest::STATUS_COMPLETED,
                        ]);
                    }

                    if ($lockedTx) {
                        $txUpdate = [
                            'bonus_amount'   => $finalBonus,
                            'total_credit'   => $finalCredit,
                            'wallet_type'    => $walletType,
                            'gateway_status' => GatewayTransaction::STATUS_COMPLETED,
                            'is_credited'    => true,
                        ];
                        if (Schema::hasColumn('gateway_transactions', 'trx_id')) {
                            $txUpdate['trx_id'] = $primaryTrxId;
                        }
                        $lockedTx->update($txUpdate);
                    }

                    if (Schema::hasTable('sms_inbox_logs')) {
                        DB::table('sms_inbox_logs')
                            ->whereIn(DB::raw('UPPER(TRIM(trx_id))'), $realMfsTrxIds)
                            ->where('is_used', false)
                            ->update([
                                'is_used'            => true,
                                'matched_request_id' => $lockedReq?->id,
                                'updated_at'         => now(),
                            ]);
                    }

                    $credited = true;
                    $pushPayload = [
                        'user'       => $targetUser,
                        'request_id' => (int) ($lockedReq?->id ?? $lockedTx?->id ?? 0),
                        'amount'     => $baseAmount,
                        'bonus'      => $finalBonus,
                        'total'      => $finalCredit,
                        'wallet'     => $walletType,
                        'provider'   => $provider,
                        'trx_id'     => $primaryTrxId,
                    ];
                }, 3);
            } catch (RuntimeException $e) {
                if ($e->getMessage() === 'CANCELLED_REQUEST') {
                    return [
                        'ok'          => false,
                        'http_status' => 409,
                        'status'      => 'CANCELLED',
                        'purpose'     => GatewayTransaction::PURPOSE_ADD_MONEY,
                        'message'     => 'This payment request has already been cancelled.',
                    ];
                }
                if ($e->getMessage() === 'MISSING_USER') {
                    return [
                        'ok'          => false,
                        'http_status' => 422,
                        'status'      => 'MISSING_USER',
                        'purpose'     => GatewayTransaction::PURPOSE_ADD_MONEY,
                        'message'     => 'Associated user account could not be found.',
                    ];
                }
                throw $e;
            }

            if ($duplicateTrx) {
                Log::warning('AppsPay API blocked duplicate TrxID replay', [
                    'trx_ids' => $realMfsTrxIds,
                    'add_id'  => $addReq?->id,
                    'tx_id'   => $tx?->id,
                ]);
                return [
                    'ok'          => false,
                    'http_status' => 409,
                    'status'      => 'DUPLICATE_TRX',
                    'purpose'     => GatewayTransaction::PURPOSE_ADD_MONEY,
                    'message'     => "Transaction ID ({$primaryTrxId}) has already been used across Main/Drive wallets.",
                ];
            }

            if ($alreadyCompleted) {
                return [
                    'ok'          => true,
                    'http_status' => 200,
                    'status'      => 'ALREADY_COMPLETED',
                    'purpose'     => GatewayTransaction::PURPOSE_ADD_MONEY,
                    'message'     => 'This payment has already been credited to your account.',
                ];
            }

            if ($credited && $pushPayload) {
                mtDispatchAddMoneyPush(
                    $pushPayload['user'],
                    $pushPayload['request_id'],
                    $pushPayload['amount'],
                    $pushPayload['bonus'],
                    $pushPayload['total'],
                    $pushPayload['wallet'],
                    $pushPayload['provider'],
                    $pushPayload['trx_id']
                );

                $walletLabel = $pushPayload['wallet'] === 'drive' ? 'Drive Balance' : 'Main Balance';
                return [
                    'ok'          => true,
                    'http_status' => 200,
                    'status'      => 'COMPLETED',
                    'purpose'     => GatewayTransaction::PURPOSE_ADD_MONEY,
                    'message'     => 'Payment successful! BDT ' . number_format($pushPayload['total'], 2) . " has been credited to your {$walletLabel}.",
                ];
            }

            return [
                'ok'          => false,
                'http_status' => 500,
                'status'      => 'ERROR',
                'purpose'     => GatewayTransaction::PURPOSE_ADD_MONEY,
                'message'     => 'Unable to complete payment verification.',
            ];
        } finally {
            $verifyLock->release();
        }
    }
}

if (!function_exists('mtRegisterAppsPayRoutes')) {
    function mtRegisterAppsPayRoutes(): void
    {
        Route::match(['get', 'post'], '/verify', function (Request $request) {
            $res = tspProcessAppsPayVerification($request, false);
            return response()->json(Arr::except($res, ['user']), $res['http_status']);
        })->name('verify');

        Route::match(['get', 'post'], '/webhook', function (Request $request) {
            $res = tspProcessAppsPayVerification($request, false);
            return response()->json(Arr::except($res, ['user']), $res['http_status']);
        })->name('webhook');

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
                    ->orWhereRaw('JSON_VALID(meta_data) AND JSON_UNQUOTE(JSON_EXTRACT(meta_data, "$.ref_code")) = ?', [$ref])
                    ->first();

                $isReg = (
                    data_get($tx?->meta_data, 'purpose') === GatewayTransaction::PURPOSE_REGISTRATION
                ) || UserRegistrationRequest::where('payment_ref', $ref)->exists();
            }

            if ($isReg) {
                return redirect()
                    ->route('user.register')
                    ->with('error', 'Registration fee payment was cancelled. Complete payment to activate your account.');
            }

            return redirect()
                ->route('user.add-money')
                ->with('error', 'Payment was cancelled.');
        })->name('cancel');
    }
}

/*
|--------------------------------------------------------------------------
| API V1 ROUTES
|--------------------------------------------------------------------------
*/

Route::prefix('v1')->group(function () {
    Route::get('/health', function () {
        $siteName = DB::table('site_settings')
            ->where('setting_key', 'site_name')
            ->value('setting_value') ?: 'Mubarak Telecom';

        return response()->json([
            'success'     => true,
            'app'         => $siteName,
            'site_name'   => $siteName,
            'domain'      => request()->getHost(),
            'website_url' => 'https://demo5.mubkbd.top',
            'version'     => '1.0.0',
            'timezone'    => config('app.timezone'),
        ]);
    })->name('api.v1.health');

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

    // Legacy singular route prefix
    Route::prefix('payment/appspay')
        ->name('api.v1.payment.appspay.')
        ->group(static fn () => mtRegisterAppsPayRoutes());

    // Plural route prefix matching webhook_url used in AddMoneyController & PaymentGatewayController
    Route::prefix('payments/appspay')
        ->name('api.v1.payments.appspay.')
        ->group(static fn () => mtRegisterAppsPayRoutes());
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