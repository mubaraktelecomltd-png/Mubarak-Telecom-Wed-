<?php

namespace App\Http\Controllers\User;

use App\Http\Controllers\Controller;
use App\Models\AddMoneyRequest;
use App\Models\GatewayTransaction;
use App\Models\PaymentGateway;
use App\Models\PersonalPaymentNumber;
use App\Models\ResellerLevel;
use App\Models\User;
use App\Services\AppsPayService;
use App\Services\AutoAddMoneyService;
use App\Services\NotificationService;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Throwable;

class AddMoneyController extends Controller
{
    public function index(Request $request)
    {
        $user = $request->user();
        $level = $this->resolveUserLevel($user);

        $personalNumbers = PersonalPaymentNumber::active()
            ->orderBy('id', 'asc')
            ->get();

        $gateways = PaymentGateway::where('status', true)
            ->orderBy('id', 'asc')
            ->get();

        $recentRequests = AddMoneyRequest::where('user_id', $user->id)
            ->latest()
            ->take(15)
            ->get();

        return view('user.add-money', [
            'user'            => $user,
            'level'           => $level,
            'personalNumbers' => $personalNumbers,
            'gateways'        => $gateways,
            'recentRequests'  => $recentRequests,
        ]);
    }

    public function initiate(Request $request, AutoAddMoneyService $autoAddMoneyService)
    {
        $data = $request->validate([
            'add_method'    => 'nullable|in:gateway,personal',
            'wallet_type'   => 'required|in:main,drive',
            'provider'      => 'required|in:bkash,nagad,rocket',
            'amount'        => 'required|numeric|min:1',
            'sender_number' => 'nullable|string|max:25',
            'trx_id'        => 'nullable|string|max:60',
        ]);

        /** @var User $user */
        $user = $request->user();
        $level = $this->resolveUserLevel($user);

        $method = $data['add_method'] ?? 'gateway';
        $walletType = strtolower(trim($data['wallet_type'])) === 'drive' ? 'drive' : 'main';
        $provider = PersonalPaymentNumber::normalizeProvider($data['provider']);
        $amount = round((float) $data['amount'], 2);

        $calc = $user->calculateAddMoneyBonus($amount, $provider, $walletType);
        $commissionPercent = round((float) ($calc['percent'] ?? 0), 2);
        $bonusAmount = round((float) ($calc['commission'] ?? 0), 2);
        $totalCredit = round((float) ($calc['total_credit'] ?? $amount), 2);

        if ($method === 'personal') {
            $request->validate([
                'sender_number' => 'required|string|min:6|max:25',
                'trx_id'        => 'required|string|min:4|max:60',
            ]);

            $numberConfig = PersonalPaymentNumber::active()
                ->forProvider($provider)
                ->orderBy('id', 'asc')
                ->first();

            if ($numberConfig && !$numberConfig->supportsAmount($amount)) {
                return back()
                    ->withInput()
                    ->with('error', "এই নম্বরের লিমিট ৳{$numberConfig->min_amount} থেকে ৳{$numberConfig->max_amount} এর মধ্যে হতে হবে।");
            }

            $trxUpper = strtoupper(trim((string) $data['trx_id']));
            $senderClean = trim((string) $data['sender_number']);

            $alreadyCompletedTrx = AddMoneyRequest::where('trx_id', $trxUpper)
                ->where('status', AddMoneyRequest::STATUS_COMPLETED)
                ->exists();

            if ($alreadyCompletedTrx) {
                return back()
                    ->withInput()
                    ->with('error', "এই Transaction ID ({$trxUpper}) ইতিমধ্যে সফলভাবে ব্যবহৃত হয়েছে।");
            }

            $addRequest = AddMoneyRequest::create([
                'user_id'            => $user->id,
                'reseller_level_id'  => $level?->id,
                'mode'               => 'personal',
                'provider'           => $provider,
                'wallet_type'        => $walletType,
                'sender_number'      => $senderClean,
                'trx_id'             => $trxUpper,
                'amount'             => $amount,
                'commission_percent' => $commissionPercent,
                'bonus_amount'       => $bonusAmount,
                'total_credit'       => $totalCredit,
                'status'             => AddMoneyRequest::STATUS_PENDING,
            ]);

            $matched = $autoAddMoneyService->tryAutoVerifyPersonalRequest(
                $addRequest,
                function (AddMoneyRequest $lockedReq) use ($user, $walletType) {
                    $lockedUser = User::whereKey($user->id)->lockForUpdate()->firstOrFail();
                    $lockedUser->creditWallet((float) $lockedReq->total_credit, $walletType);
                }
            );

            if ($matched) {
                $addRequest->refresh();
                $finalAmount = (float) ($addRequest->amount ?? $amount);
                $finalBonus  = (float) ($addRequest->bonus_amount ?? $bonusAmount);
                $finalPct    = (float) ($addRequest->commission_percent ?? $commissionPercent);
                $finalCredit = (float) ($addRequest->total_credit ?? $totalCredit);

                $this->dispatchAddMoneyCompletedNotification(
                    $user,
                    $finalAmount,
                    $finalBonus,
                    $finalPct,
                    $finalCredit,
                    $walletType,
                    $provider,
                    $trxUpper
                );

                return redirect()
                    ->route('user.add-money')
                    ->with(
                        'success',
                        "অটো ভেরিফিকেশন সফল! ৳{$finalAmount} এর সাথে ৳{$finalBonus} ({$finalPct}%) কমিশনসহ মোট ৳{$finalCredit} ব্যালেন্স যুক্ত হয়েছে।"
                    );
            }

            return redirect()
                ->route('user.add-money')
                ->with(
                    'info',
                    "আপনার রিকোয়েস্ট জমা হয়েছে (TrxID: {$trxUpper})। ম্যাচিং SMS পাওয়া মাত্র অটো ব্যালেন্স যুক্ত হবে অথবা অ্যাডমিন যাচাই করবেন।"
                );
        }

        // Auto Payment Gateway Flow (Zinpay / AppsPay)
        $gateway = PaymentGateway::where('status', true)
            ->orderBy('id', 'asc')
            ->first();

        if (!$gateway) {
            return back()
                ->withInput()
                ->with('error', 'এই মুহূর্তে কোনো সক্রিয় অটো পেমেন্ট গেটওয়ে পাওয়া যায়নি।');
        }

        $refCode = 'ADD-' . strtoupper(Str::random(10));

        $addRequest = AddMoneyRequest::create([
            'user_id'            => $user->id,
            'reseller_level_id'  => $level?->id,
            'mode'               => 'gateway',
            'provider'           => $provider,
            'wallet_type'        => $walletType,
            'invoice_id'         => $refCode,
            'amount'             => $amount,
            'commission_percent' => $commissionPercent,
            'bonus_amount'       => $bonusAmount,
            'total_credit'       => $totalCredit,
            'status'             => AddMoneyRequest::STATUS_PENDING,
        ]);

        try {
            $service = new AppsPayService($gateway);
            $result = $service->createPayment([
                'cus_name'    => $user->name ?: ('User #' . $user->id),
                'cus_email'   => $user->email ?: ('user' . $user->id . '@demo5.mubkbd.top'),
                'amount'      => $amount,
                'success_url' => route('user.add-money.verify', ['ref' => $refCode]),
                'cancel_url'  => route('user.add-money'),
                'webhook_url' => url('/api/v1/payments/appspay/webhook'),
                'meta_data'   => [
                    'purpose'              => GatewayTransaction::PURPOSE_ADD_MONEY,
                    'ref_code'             => $refCode,
                    'add_money_request_id' => $addRequest->id,
                    'user_id'              => $user->id,
                    'wallet_type'          => $walletType,
                    'provider'             => $provider,
                    'commission_percent'   => $commissionPercent,
                    'bonus_amount'         => $bonusAmount,
                    'total_credit'         => $totalCredit,
                ],
            ]);
        } catch (Throwable $e) {
            Log::error('AddMoneyController gateway initiate exception', [
                'request_id' => $addRequest->id,
                'error'      => $e->getMessage(),
            ]);

            $this->safeUpdateRequest($addRequest, [
                'status'     => AddMoneyRequest::STATUS_CANCELLED,
                'admin_note' => 'Gateway connection error: ' . $e->getMessage(),
            ]);

            $this->sendFcmAddMoneyStatus($user->id, 'cancelled', $amount, $amount, $provider, $refCode);

            return back()
                ->withInput()
                ->with('error', 'পেমেন্ট গেটওয়ের সাথে সংযোগ করা যায়নি। কিছুক্ষণ পর আবার চেষ্টা করুন।');
        }

        $isOk = (bool) ($result['ok'] ?? $result['success'] ?? false);
        $gatewayInvoiceId = (string) ($result['invoice_id'] ?? $refCode);
        $paymentUrl = $result['payment_url'] ?? null;

        $this->safeUpdateRequest($addRequest, [
            'invoice_id'  => $gatewayInvoiceId,
            'payment_url' => $paymentUrl,
            'status'      => $isOk ? AddMoneyRequest::STATUS_PENDING : AddMoneyRequest::STATUS_CANCELLED,
            'admin_note'  => $isOk ? null : (string) ($result['message'] ?? 'Gateway init failed'),
        ]);

        GatewayTransaction::create([
            'payment_gateway_id' => $gateway->id,
            'invoice_id'         => $gatewayInvoiceId,
            'user_id'            => $user->id,
            'wallet_type'        => $walletType,
            'cus_name'           => $user->name ?: ('User #' . $user->id),
            'cus_email'          => $user->email ?: ('user' . $user->id . '@demo5.mubkbd.top'),
            'amount'             => $amount,
            'bonus_amount'       => $bonusAmount,
            'total_credit'       => $totalCredit,
            'payment_url'        => $paymentUrl,
            'gateway_status'     => $isOk ? GatewayTransaction::STATUS_PENDING : GatewayTransaction::STATUS_ERROR,
            'is_credited'        => false,
            'meta_data'          => [
                'purpose'              => GatewayTransaction::PURPOSE_ADD_MONEY,
                'ref_code'             => $refCode,
                'add_money_request_id' => $addRequest->id,
                'user_id'              => $user->id,
                'provider'             => $provider,
                'commission_percent'   => $commissionPercent,
            ],
            'raw_response'       => $result['raw'] ?? $result['data'] ?? [],
        ]);

        if (!$isOk) {
            $this->sendFcmAddMoneyStatus($user->id, 'cancelled', $amount, $amount, $provider, $gatewayInvoiceId);

            return back()
                ->withInput()
                ->with('error', (string) ($result['message'] ?? 'পেমেন্ট রিকোয়েস্ট তৈরি করা যায়নি।'));
        }

        if (!empty($paymentUrl)) {
            return redirect()->away($paymentUrl);
        }

        return redirect()->route('user.add-money.verify', ['ref' => $gatewayInvoiceId]);
    }

    /**
     * Handle redirect return from Zinpay/AppsPay:
     * success_url?transactionId=******&paymentMethod=***&paymentAmount=**.**&paymentFee=**.**&status=success
     */
    public function verify(Request $request, string $ref)
    {
        $routeRef = trim($ref);
        $redirectTransactionId = trim((string) (
            $request->query('transactionId')
            ?? $request->query('transaction_id')
            ?? $request->input('transactionId')
            ?? $request->input('transaction_id')
            ?? ''
        ));
        $redirectInvoiceId = trim((string) ($request->input('invoice_id') ?? ''));
        $redirectTrxId = trim((string) ($request->input('trx_id') ?? ''));
        $redirectStatus = strtolower(trim((string) ($request->query('status') ?? $request->input('status') ?? '')));
        $redirectMethod = strtolower(trim((string) ($request->query('paymentMethod') ?? $request->input('paymentMethod') ?? '')));

        if ($redirectStatus === 'failed' || $redirectStatus === 'cancelled' || $redirectStatus === 'canceled') {
            $userId = (int) ($request->user()?->id ?? 0);
            if ($userId > 0) {
                $this->sendFcmAddMoneyStatus(
                    $userId,
                    'cancelled',
                    (float) ($request->query('paymentAmount') ?? 0),
                    0.0,
                    $redirectMethod !== '' ? $redirectMethod : 'bkash',
                    $redirectTransactionId !== '' ? $redirectTransactionId : $routeRef
                );
            }

            return redirect()
                ->route('user.add-money')
                ->with('error', 'পেমেন্ট বাতিল বা ব্যর্থ হয়েছে (Status: ' . strtoupper($redirectStatus) . ')।');
        }

        // Find local AddMoneyRequest & GatewayTransaction using route ref first, then query IDs
        $lookupCandidates = array_values(array_unique(array_filter([
            $routeRef,
            $redirectTransactionId,
            $redirectInvoiceId,
            $redirectTrxId,
        ])));

        $addRequest = null;
        $tx = null;

        foreach ($lookupCandidates as $candidate) {
            if (!$addRequest) {
                $addRequest = AddMoneyRequest::where('invoice_id', $candidate)
                    ->orWhere('trx_id', $candidate)
                    ->first();
            }
            if (!$tx) {
                $tx = GatewayTransaction::where('invoice_id', $candidate)->first();
            }
        }

        if (!$addRequest && $tx) {
            $reqId = data_get($tx->meta_data, 'add_money_request_id');
            if ($reqId) {
                $addRequest = AddMoneyRequest::find($reqId);
            }
        }

        if ($addRequest && !$tx) {
            $tx = GatewayTransaction::where('invoice_id', $addRequest->invoice_id)->first();
        }

        if (!$addRequest && !$tx) {
            return redirect()
                ->route('user.add-money')
                ->with('error', 'ট্রানজেকশন রেকর্ডটি খুঁজে পাওয়া যায়নি।');
        }

        $gateway = $tx?->gateway
            ?? PaymentGateway::where('status', true)->orderBy('id', 'asc')->first();

        if (!$gateway) {
            return redirect()
                ->route('user.add-money')
                ->with('error', 'পেমেন্ট গেটওয়ে কনফিগারেশন পাওয়া যায়নি।');
        }

        // Zinpay Docs: verify requires transaction_id received as query parameter (?transactionId=...) first!
        $verifyCandidates = array_values(array_unique(array_filter([
            $redirectTransactionId,
            $redirectInvoiceId,
            trim((string) data_get($tx?->raw_response, 'transaction_id', '')),
            trim((string) data_get($tx?->raw_response, 'data.transaction_id', '')),
            trim((string) ($tx?->invoice_id ?? '')),
            trim((string) ($addRequest?->invoice_id ?? '')),
            $routeRef,
        ])));

        $service = new AppsPayService($gateway);
        $verify = ['status' => 'FAILED', 'raw' => [], 'data' => []];
        $status = 'FAILED';

        foreach ($verifyCandidates as $candidateId) {
            $attempt = $service->verifyPayment($candidateId);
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
                'raw_response'   => $verify['raw'] ?? $verify['data'] ?? [],
                'verified_at'    => now(),
            ]);
        }

        if (!in_array($status, ['COMPLETED', 'SUCCESS', 'PAID'], true)) {
            $detailMsg = (string) ($verify['message'] ?? '');
            return redirect()
                ->route('user.add-money')
                ->with('error', 'পেমেন্ট এখনো সম্পন্ন হয়নি। বর্তমান স্ট্যাটাস: ' . $status . ($detailMsg !== '' ? " ({$detailMsg})" : ''));
        }

        $resolvedTrxId = trim((string) (
            $verify['transaction_id']
            ?? $redirectTransactionId
            ?? $redirectTrxId
            ?? ''
        ));

        $verifiedProvider = $this->normalizeGatewayMethod(
            (string) (data_get($verify, 'raw.payment_method') ?? $redirectMethod ?? '')
        );

        if ($addRequest) {
            $credited = $addRequest->creditUserWallet(function (AddMoneyRequest $lockedReq) use ($resolvedTrxId, $verifiedProvider) {
                $walletType = strtolower((string) ($lockedReq->wallet_type ?: 'main')) === 'drive'
                    ? 'drive'
                    : 'main';

                $effectiveProvider = $verifiedProvider !== ''
                    ? $verifiedProvider
                    : (string) ($lockedReq->provider ?: 'bkash');

                $targetUser = User::whereKey($lockedReq->user_id)->lockForUpdate()->firstOrFail();

                $calc = $targetUser->calculateAddMoneyBonus(
                    (float) $lockedReq->amount,
                    $effectiveProvider,
                    $walletType
                );

                $finalBonus = $lockedReq->bonus_amount !== null
                    ? round((float) $lockedReq->bonus_amount, 2)
                    : round((float) ($calc['commission'] ?? 0), 2);

                $finalCredit = $lockedReq->total_credit !== null && (float) $lockedReq->total_credit > 0
                    ? round((float) $lockedReq->total_credit, 2)
                    : round((float) $lockedReq->amount + $finalBonus, 2);

                $updatePayload = [
                    'provider'           => $effectiveProvider,
                    'commission_percent' => $lockedReq->commission_percent ?? round((float) ($calc['percent'] ?? 0), 2),
                    'bonus_amount'       => $finalBonus,
                    'total_credit'       => $finalCredit,
                ];

                if (empty($lockedReq->trx_id) && $resolvedTrxId !== '') {
                    $updatePayload['trx_id'] = strtoupper($resolvedTrxId);
                }

                $lockedReq->update($updatePayload);

                $targetUser->creditWallet($finalCredit, $walletType);
            });

            if ($tx && !$tx->is_credited) {
                $tx->update([
                    'bonus_amount' => $addRequest->bonus_amount,
                    'total_credit' => $addRequest->total_credit,
                    'is_credited'  => true,
                ]);
            }

            if ($credited) {
                $addRequest->refresh();
                $targetUser = User::find($addRequest->user_id);
                $walletType = strtolower((string) ($addRequest->wallet_type ?: 'main')) === 'drive' ? 'drive' : 'main';
                $provider = (string) ($addRequest->provider ?: 'bkash');
                $refLabel = (string) ($addRequest->trx_id ?: $resolvedTrxId ?: $addRequest->invoice_id ?: $routeRef);

                if ($targetUser) {
                    $this->dispatchAddMoneyCompletedNotification(
                        $targetUser,
                        (float) $addRequest->amount,
                        (float) $addRequest->bonus_amount,
                        (float) $addRequest->commission_percent,
                        (float) $addRequest->total_credit,
                        $walletType,
                        $provider,
                        $refLabel
                    );
                }

                return redirect()
                    ->route('user.add-money')
                    ->with(
                        'success',
                        "পেমেন্ট সফল! ৳{$addRequest->amount} এর সাথে ৳{$addRequest->bonus_amount} কমিশনসহ মোট ৳{$addRequest->total_credit} ব্যালেন্স যুক্ত হয়েছে।"
                    );
            }

            return redirect()
                ->route('user.add-money')
                ->with('info', 'এই পেমেন্টের ব্যালেন্স ইতিমধ্যে কমিশনসহ যুক্ত করা হয়েছে।');
        }

        if ($tx) {
            $creditedFromTx = false;
            $creditedAmount = 0.0;
            $txWallet = 'main';
            $txUserId = null;

            DB::transaction(function () use ($tx, $verifiedProvider, &$creditedFromTx, &$creditedAmount, &$txWallet, &$txUserId) {
                $lockedTx = GatewayTransaction::whereKey($tx->getKey())->lockForUpdate()->first();
                if (!$lockedTx || $lockedTx->is_credited) {
                    return;
                }

                $userId = $lockedTx->user_id ?? data_get($lockedTx->meta_data, 'user_id');
                if (!$userId) {
                    return;
                }

                $targetUser = User::whereKey($userId)->lockForUpdate()->firstOrFail();
                $walletType = strtolower((string) ($lockedTx->wallet_type ?: 'main')) === 'drive'
                    ? 'drive'
                    : 'main';
                $provider = $verifiedProvider !== ''
                    ? $verifiedProvider
                    : (string) (data_get($lockedTx->meta_data, 'provider') ?? 'bkash');

                $calc = $lockedTx->applyCommissionFromUser($targetUser, $provider);
                $creditAmount = round((float) ($calc['total_credit'] ?? $lockedTx->amount), 2);

                $targetUser->creditWallet($creditAmount, $walletType);
                $lockedTx->update(['is_credited' => true]);

                $creditedFromTx = true;
                $creditedAmount = $creditAmount;
                $txWallet = $walletType;
                $txUserId = $targetUser->id;
            });

            if ($creditedFromTx && $txUserId) {
                $targetUser = User::find($txUserId);
                if ($targetUser) {
                    $this->dispatchAddMoneyCompletedNotification(
                        $targetUser,
                        (float) ($tx->amount ?? $creditedAmount),
                        max(0.0, round($creditedAmount - (float) ($tx->amount ?? $creditedAmount), 2)),
                        0.0,
                        $creditedAmount,
                        $txWallet,
                        $verifiedProvider !== '' ? $verifiedProvider : (string) (data_get($tx->meta_data, 'provider') ?? 'bkash'),
                        (string) ($resolvedTrxId ?: $tx->invoice_id ?: $routeRef)
                    );
                }
            }
        }

        return redirect()
            ->route('user.add-money')
            ->with('success', 'পেমেন্ট ভেরিফিকেশন সম্পন্ন হয়েছে।');
    }

    private function normalizeGatewayMethod(string $method): string
    {
        $m = strtolower(trim($method));
        if (str_contains($m, 'bkash')) {
            return 'bkash';
        }
        if (str_contains($m, 'nagad')) {
            return 'nagad';
        }
        if (str_contains($m, 'rocket')) {
            return 'rocket';
        }
        return '';
    }

    /**
     * Dispatch immediate browser/session, DB, and FCM push notification ONLY to the user who added money.
     */
    private function dispatchAddMoneyCompletedNotification(
        User $user,
        float $amount,
        float $bonusAmount,
        float $commissionPercent,
        float $totalCredit,
        string $walletType,
        string $provider,
        string $reference
    ): void {
        $this->sendFcmAddMoneyStatus($user->id, 'success', $amount, $totalCredit, $provider, $reference);

        $walletLabel = $walletType === 'drive' ? 'Drive Balance' : 'Main Balance';
        $providerLabel = strtoupper($provider);
        $title = 'Add Money সফল হয়েছে!';
        $message = "{$providerLabel} এর মাধ্যমে ৳" . number_format($amount, 2)
            . " জমা হয়েছে (কমিশন +৳" . number_format($bonusAmount, 2)
            . " / {$commissionPercent}%)। {$walletLabel}-এ মোট ৳"
            . number_format($totalCredit, 2) . " যুক্ত হয়েছে।"
            . ($reference !== '' ? " (Ref: {$reference})" : '');

        $pushPayload = [
            'user_id'      => $user->id,
            'title'        => $title,
            'body'         => $message,
            'message'      => $message,
            'url'          => route('user.add-money'),
            'amount'       => round($amount, 2),
            'bonus'        => round($bonusAmount, 2),
            'total_credit' => round($totalCredit, 2),
            'wallet_type'  => $walletType,
            'provider'     => $provider,
            'reference'    => $reference,
            'created_at'   => now()->toDateTimeString(),
        ];

        $queue = session()->get('push_notifications', []);
        if (!is_array($queue)) {
            $queue = [];
        }
        $queue[] = $pushPayload;
        session()->put('push_notifications', array_slice($queue, -10));

        foreach (['user_notifications', 'notifications'] as $table) {
            if (!Schema::hasTable($table)) {
                continue;
            }

            try {
                $row = [];
                if (Schema::hasColumn($table, 'user_id')) {
                    $row['user_id'] = $user->id;
                }
                if (Schema::hasColumn($table, 'title')) {
                    $row['title'] = $title;
                }
                if (Schema::hasColumn($table, 'message')) {
                    $row['message'] = $message;
                } elseif (Schema::hasColumn($table, 'body')) {
                    $row['body'] = $message;
                }
                if (Schema::hasColumn($table, 'url')) {
                    $row['url'] = route('user.add-money');
                } elseif (Schema::hasColumn($table, 'link')) {
                    $row['link'] = route('user.add-money');
                }
                if (Schema::hasColumn($table, 'is_read')) {
                    $row['is_read'] = 0;
                } elseif (Schema::hasColumn($table, 'read_at')) {
                    $row['read_at'] = null;
                }
                if (Schema::hasColumn($table, 'status')) {
                    $row['status'] = 1;
                }
                if (Schema::hasColumn($table, 'created_at')) {
                    $row['created_at'] = now();
                }
                if (Schema::hasColumn($table, 'updated_at')) {
                    $row['updated_at'] = now();
                }

                if (!empty($row)) {
                    DB::table($table)->insert($row);
                    break;
                }
            } catch (Throwable $e) {
                Log::warning('AddMoneyController DB notification insert skipped', [
                    'table' => $table,
                    'error' => $e->getMessage(),
                ]);
            }
        }
    }

    /**
     * Send FCM v1 push notification to the specific user's web & app tokens via NotificationService.
     */
    private function sendFcmAddMoneyStatus(
        int $userId,
        string $status,
        float $amount,
        float $totalCredit,
        string $provider,
        string $reference
    ): void {
        try {
            app(NotificationService::class)->notifyUserAddMoneyStatus($userId, $status, [
                'amount'       => $amount > 0 ? number_format($amount, 2) : '',
                'total_credit' => $totalCredit > 0 ? number_format($totalCredit, 2) : '',
                'provider'     => $provider,
                'mode'         => 'auto',
                'invoice_id'   => $reference,
                'url'          => route('user.add-money'),
            ]);
        } catch (Throwable $e) {
            Log::warning('AddMoneyController FCM push skipped', [
                'user_id' => $userId,
                'status'  => $status,
                'error'   => $e->getMessage(),
            ]);
        }
    }

    private function safeUpdateRequest(AddMoneyRequest $addRequest, array $attributes): void
    {
        try {
            $addRequest->update($attributes);
        } catch (QueryException $e) {
            if (str_contains($e->getMessage(), "column 'status'") && isset($attributes['status']) && $attributes['status'] === 'failed') {
                $fallback = $attributes;
                $fallback['status'] = AddMoneyRequest::STATUS_CANCELLED;
                try {
                    $addRequest->update($fallback);
                    return;
                } catch (QueryException $inner) {
                    unset($fallback['status']);
                    $addRequest->update($fallback);
                    return;
                }
            }
            throw $e;
        }
    }

    private function resolveUserLevel(?User $user): ?ResellerLevel
    {
        if (!$user) {
            return null;
        }

        if ($user->relationLoaded('resellerLevel') && $user->resellerLevel) {
            return $user->resellerLevel;
        }

        if (!empty($user->reseller_level_id)) {
            $level = ResellerLevel::find($user->reseller_level_id);
            if ($level) {
                return $level;
            }
        }

        return ResellerLevel::where('status', true)
            ->orderBy('rank_order', 'asc')
            ->orderBy('id', 'asc')
            ->first();
    }
}
