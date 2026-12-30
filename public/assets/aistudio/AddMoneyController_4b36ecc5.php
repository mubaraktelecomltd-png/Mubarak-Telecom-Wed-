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
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use InvalidArgumentException;
use RuntimeException;
use Throwable;

class AddMoneyController extends Controller
{
    private const ADMIN_ADD_MONEY_PENDING_URL = '/admin/pending-requests/add-money';
    private const USER_ADD_MONEY_URL = '/user/add-money';
    private const USER_HISTORY_URL = '/user/history';
    private const TRX_LOCK_SECONDS = 15;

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

        return view('user.add-money', [
            'user'            => $user,
            'level'           => $level,
            'personalNumbers' => $personalNumbers,
            'gateways'        => $gateways,
            'recentRequests'  => collect(),
        ]);
    }

    public function initiate(Request $request, AutoAddMoneyService $autoAddMoneyService)
    {
        // Normalize localized digits (Bengali/Arabic/Persian) before validation
        $request->merge([
            'amount'        => trim($this->toAsciiDigits((string) $request->input('amount', ''))),
            'sender_number' => $request->filled('sender_number')
                ? trim($this->toAsciiDigits((string) $request->input('sender_number', '')))
                : null,
            'trx_id'        => $request->filled('trx_id')
                ? $this->normalizeTrxId($request->input('trx_id', ''))
                : null,
        ]);

        $data = $request->validate([
            'add_method'    => 'nullable|in:gateway,personal',
            'wallet_type'   => 'required|in:main,drive',
            'provider'      => 'required|in:bkash,nagad,rocket',
            'amount'        => 'required|numeric|min:1',
            'sender_number' => 'nullable|string|max:25',
            'trx_id'        => 'nullable|string|max:60',
        ], [
            'wallet_type.required' => 'Please select a target wallet.',
            'provider.required'    => 'Please select a payment provider.',
            'amount.required'      => 'Please enter a payment amount.',
            'amount.numeric'       => 'Amount must be a valid number.',
            'amount.min'           => 'Minimum Add Money amount is BDT 1.00.',
        ]);

        /** @var User $user */
        $user = $request->user();
        $level = $this->resolveUserLevel($user);

        $method = $data['add_method'] ?? 'gateway';
        $walletType = strtolower(trim($data['wallet_type'])) === 'drive' ? 'drive' : 'main';
        $provider = PersonalPaymentNumber::normalizeProvider($data['provider']);
        $amount = round((float) $data['amount'], 2);

        if ($amount <= 0 || !is_finite($amount)) {
            return back()->withInput()->with('error', 'Please enter a valid payment amount.');
        }

        $calc = $user->calculateAddMoneyBonus($amount, $provider, $walletType);
        $commissionPercent = round((float) ($calc['percent'] ?? 0), 2);
        $bonusAmount = round((float) ($calc['commission'] ?? 0), 2);
        $totalCredit = round((float) ($calc['total_credit'] ?? $amount), 2);

        if ($method === 'personal') {
            return $this->handlePersonalAddMoney(
                $request,
                $user,
                $level,
                $provider,
                $walletType,
                $amount,
                $commissionPercent,
                $bonusAmount,
                $totalCredit,
                $autoAddMoneyService
            );
        }

        return $this->handleGatewayAddMoney(
            $user,
            $level,
            $provider,
            $walletType,
            $amount,
            $commissionPercent,
            $bonusAmount,
            $totalCredit
        );
    }

    private function handlePersonalAddMoney(
        Request $request,
        User $user,
        ?ResellerLevel $level,
        string $provider,
        string $walletType,
        float $amount,
        float $commissionPercent,
        float $bonusAmount,
        float $totalCredit,
        AutoAddMoneyService $autoAddMoneyService
    ) {
        $personalData = $request->validate([
            'sender_number' => 'required|string|min:6|max:25',
            'trx_id'        => 'required|string|min:4|max:60',
        ], [
            'sender_number.required' => 'Please enter the sender mobile number.',
            'trx_id.required'        => 'Please enter the Transaction ID (TrxID).',
            'trx_id.min'             => 'Transaction ID must be at least 4 characters.',
        ]);

        $numberConfig = PersonalPaymentNumber::active()
            ->forProvider($provider)
            ->orderBy('id', 'asc')
            ->first();

        if ($numberConfig && !$numberConfig->supportsAmount($amount)) {
            return back()
                ->withInput()
                ->with('error', "Amount must be between BDT {$numberConfig->min_amount} and BDT {$numberConfig->max_amount} for this number.");
        }

        $trxUpper = $this->normalizeTrxId($personalData['trx_id'] ?? '');
        if ($trxUpper === '' || strlen($trxUpper) < 4) {
            return back()
                ->withInput()
                ->with('error', 'Please enter a valid Transaction ID (TrxID).');
        }

        $senderClean = trim((string) $personalData['sender_number']);

        // Atomic cache lock prevents double-submit race conditions on the same TrxID
        $lock = Cache::lock('add_money_trx:' . sha1($trxUpper), self::TRX_LOCK_SECONDS);
        if (!$lock->get()) {
            return back()
                ->withInput()
                ->with('error', "Transaction ID ({$trxUpper}) is already being processed. Please wait a few seconds.");
        }

        $addRequest = null;
        $duplicateReason = null;
        $duplicateRaceBlocked = false;
        $matched = false;

        try {
            DB::transaction(function () use (
                $user,
                $level,
                $provider,
                $walletType,
                $senderClean,
                $trxUpper,
                $amount,
                $commissionPercent,
                $bonusAmount,
                $totalCredit,
                &$addRequest,
                &$duplicateReason
            ) {
                if ($this->isTrxAlreadyUsedGlobally([$trxUpper], null, null, true)) {
                    $duplicateReason = "Transaction ID ({$trxUpper}) has already been used or is currently pending. Each TrxID can only be used once across Main and Drive wallets.";
                    return;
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
            }, 3);

            if ($duplicateReason !== null || !$addRequest) {
                Log::error('AddMoney personal duplicate TrxID blocked', [
                    'user_id' => $user->id,
                    'wallet'  => $walletType,
                    'trx_id'  => $trxUpper,
                ]);
                return back()
                    ->withInput()
                    ->with('error', $duplicateReason ?? 'This Transaction ID has already been used.');
            }

            $matched = $autoAddMoneyService->tryAutoVerifyPersonalRequest(
                $addRequest,
                function (AddMoneyRequest $lockedReq) use ($user, $trxUpper, &$duplicateRaceBlocked) {
                    $targetWallet = strtolower(trim((string) $lockedReq->wallet_type)) === 'drive' ? 'drive' : 'main';

                    $reserved = $this->reserveTrxIdsAtomically(
                        [$trxUpper],
                        (int) $user->id,
                        (int) $lockedReq->id,
                        $targetWallet,
                        'personal_sms'
                    );

                    if (!$reserved) {
                        $duplicateRaceBlocked = true;
                        throw new RuntimeException('DUPLICATE_TRX_BLOCKED');
                    }

                    $lockedUser = User::whereKey($user->id)->lockForUpdate()->firstOrFail();
                    $this->creditExactWalletColumn($lockedUser, (float) $lockedReq->total_credit, $targetWallet);
                }
            );

            $addRequest->refresh();
        } finally {
            $lock->release();
        }

        $reqStatusLower = strtolower(trim((string) $addRequest->status));

        if ($duplicateRaceBlocked || in_array($reqStatusLower, [AddMoneyRequest::STATUS_CANCELLED, 'failed'], true)) {
            if ($reqStatusLower !== AddMoneyRequest::STATUS_CANCELLED) {
                $this->safeUpdateRequest($addRequest, [
                    'status'     => AddMoneyRequest::STATUS_CANCELLED,
                    'admin_note' => "Duplicate TrxID blocked globally ({$trxUpper}).",
                ]);
            }

            $this->dispatchDuplicateBlockedAlert($user, $trxUpper, $walletType, (int) $addRequest->id, 'personal');

            return redirect()
                ->route('user.add-money')
                ->with('error', "Transaction ID ({$trxUpper}) has already been used. Each TrxID can only be used once.");
        }

        $finalWallet = strtolower(trim((string) $addRequest->wallet_type)) === 'drive' ? 'drive' : 'main';
        $walletLabel = $finalWallet === 'drive' ? 'Drive Balance' : 'Main Balance';

        if ($matched) {
            $this->dispatchAddMoneySuccessAlerts(
                $user,
                (int) $addRequest->id,
                (float) ($addRequest->amount ?? $amount),
                (float) ($addRequest->bonus_amount ?? $bonusAmount),
                (float) ($addRequest->commission_percent ?? $commissionPercent),
                (float) ($addRequest->total_credit ?? $totalCredit),
                $finalWallet,
                $provider,
                $trxUpper,
                'personal_auto'
            );

            return redirect()
                ->route('user.add-money')
                ->with(
                    'success',
                    'Auto verification successful! BDT '
                    . number_format((float) $addRequest->total_credit, 2)
                    . " has been credited to your {$walletLabel}."
                );
        }

        // Still pending — notify BOTH User and Admin Panel immediately (direct FCM only)
        $this->dispatchAddMoneyPendingAlerts(
            $user,
            (int) $addRequest->id,
            $amount,
            $bonusAmount,
            $totalCredit,
            $finalWallet,
            $provider,
            $senderClean,
            $trxUpper
        );

        return redirect()
            ->route('user.add-money')
            ->with(
                'info',
                "Your Add Money request has been submitted (TrxID: {$trxUpper}). Balance will be added automatically once verified or approved by admin."
            );
    }

    private function handleGatewayAddMoney(
        User $user,
        ?ResellerLevel $level,
        string $provider,
        string $walletType,
        float $amount,
        float $commissionPercent,
        float $bonusAmount,
        float $totalCredit
    ) {
        $gateway = PaymentGateway::where('status', true)
            ->orderBy('id', 'asc')
            ->first();

        if (!$gateway) {
            return back()
                ->withInput()
                ->with('error', 'No active auto payment gateway is available right now.');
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

            return back()
                ->withInput()
                ->with('error', 'Unable to connect to the payment gateway. Please try again later.');
        }

        $isOk = (bool) ($result['ok'] ?? false);
        $gatewayInvoiceId = trim((string) ($result['invoice_id'] ?? $refCode));
        $paymentUrl = trim((string) ($result['payment_url'] ?? ''));

        if (!$isOk || $paymentUrl === '' || !str_starts_with(strtolower($paymentUrl), 'https://')) {
            $this->safeUpdateRequest($addRequest, [
                'invoice_id' => $gatewayInvoiceId !== '' ? $gatewayInvoiceId : $refCode,
                'status'     => AddMoneyRequest::STATUS_CANCELLED,
                'admin_note' => (string) ($result['message'] ?? 'Missing valid HTTPS payment_url'),
            ]);

            return back()
                ->withInput()
                ->with('error', (string) ($result['message'] ?? 'Unable to generate payment link.'));
        }

        $this->safeUpdateRequest($addRequest, [
            'invoice_id'  => $gatewayInvoiceId,
            'payment_url' => $paymentUrl,
            'status'      => AddMoneyRequest::STATUS_PENDING,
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
            'gateway_status'     => GatewayTransaction::STATUS_PENDING,
            'is_credited'        => false,
            'meta_data'          => [
                'purpose'              => GatewayTransaction::PURPOSE_ADD_MONEY,
                'ref_code'             => $refCode,
                'add_money_request_id' => $addRequest->id,
                'user_id'              => $user->id,
                'wallet_type'          => $walletType,
                'provider'             => $provider,
                'commission_percent'   => $commissionPercent,
            ],
            'raw_response'       => $result['raw'] ?? [],
        ]);

        return redirect()->away($paymentUrl);
    }

    public function verify(Request $request, string $ref)
    {
        $authUserId = (int) ($request->user()?->id ?? 0);
        $routeRef = trim($ref);
        $redirectTransactionId = trim((string) (
            $request->query('transactionId')
            ?? $request->query('transaction_id')
            ?? $request->input('transactionId')
            ?? $request->input('transaction_id')
            ?? ''
        ));
        $redirectTrxId = trim((string) (
            $request->query('trx_id')
            ?? $request->query('trxId')
            ?? $request->input('trx_id')
            ?? $request->input('trxId')
            ?? ''
        ));
        $redirectStatus = strtolower(trim((string) ($request->query('status') ?? $request->input('status') ?? '')));

        if (in_array($redirectStatus, ['failed', 'cancelled', 'canceled'], true)) {
            return redirect()
                ->route('user.add-money')
                ->with('error', 'Payment was cancelled or failed.');
        }

        $addRequest = $routeRef !== ''
            ? AddMoneyRequest::where('invoice_id', $routeRef)->first()
            : null;
        $tx = $routeRef !== ''
            ? GatewayTransaction::where('invoice_id', $routeRef)->first()
            : null;

        if (!$addRequest && !$tx && $routeRef !== '') {
            $tx = GatewayTransaction::whereRaw(
                'JSON_VALID(meta_data) AND JSON_UNQUOTE(JSON_EXTRACT(meta_data, "$.ref_code")) = ?',
                [$routeRef]
            )->first();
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

        if (!$addRequest) {
            return redirect()
                ->route('user.add-money')
                ->with('error', 'Transaction record could not be found.');
        }

        if ($authUserId <= 0 || (int) $addRequest->user_id !== $authUserId) {
            abort(403, 'Unauthorized transaction verification.');
        }
        if ($tx && $tx->user_id !== null && (int) $tx->user_id !== (int) $addRequest->user_id) {
            abort(403, 'Transaction owner mismatch.');
        }

        // Prevent concurrent callback refreshes on the same AddMoneyRequest
        $verifyLock = Cache::lock('add_money_verify:' . $addRequest->id, self::TRX_LOCK_SECONDS);
        if (!$verifyLock->get()) {
            return redirect()
                ->route('user.add-money')
                ->with('info', 'This payment is currently being verified. Please check your balance shortly.');
        }

        try {
            $addRequest->refresh();
            $currentStatus = strtolower(trim((string) $addRequest->status));
            if ($currentStatus === AddMoneyRequest::STATUS_COMPLETED) {
                return redirect()
                    ->route('user.add-money')
                    ->with('info', 'This payment has already been credited to your account.');
            }
            if (in_array($currentStatus, [AddMoneyRequest::STATUS_CANCELLED, 'failed'], true)) {
                return redirect()
                    ->route('user.add-money')
                    ->with('error', 'This payment request has already been cancelled. Please create a new request.');
            }

            $earlyTrxCandidates = $this->normalizeTrxList([$redirectTransactionId, $redirectTrxId]);
            if (!empty($earlyTrxCandidates) && $this->isTrxAlreadyUsedGlobally($earlyTrxCandidates, (int) $addRequest->id, $tx?->id, true)) {
                $this->safeUpdateRequest($addRequest, [
                    'status'     => AddMoneyRequest::STATUS_CANCELLED,
                    'trx_id'     => $earlyTrxCandidates[0],
                    'admin_note' => 'Duplicate TrxID blocked before gateway verify: ' . implode(', ', $earlyTrxCandidates),
                ]);

                if ($request->user()) {
                    $this->dispatchDuplicateBlockedAlert(
                        $request->user(),
                        $earlyTrxCandidates[0],
                        (string) ($addRequest->wallet_type ?: 'main'),
                        (int) $addRequest->id,
                        'gateway'
                    );
                }

                return redirect()
                    ->route('user.add-money')
                    ->with('error', "Transaction ID ({$earlyTrxCandidates[0]}) has already been used. Each TrxID can only be credited once.");
            }

            $gateway = $tx?->gateway
                ?? PaymentGateway::where('status', true)->orderBy('id', 'asc')->first();

            if (!$gateway) {
                return redirect()
                    ->route('user.add-money')
                    ->with('error', 'Payment gateway configuration was not found.');
            }

            $verifyCandidates = array_values(array_unique(array_filter([
                $redirectTransactionId,
                trim((string) ($tx?->invoice_id ?? '')),
                trim((string) ($addRequest->invoice_id ?? '')),
                $routeRef,
            ])));

            $service = new AppsPayService($gateway);
            $verify = null;

            foreach ($verifyCandidates as $candidateId) {
                $attempt = $service->verifyPayment($candidateId);
                $attemptStatus = strtoupper((string) ($attempt['status'] ?? 'FAILED'));
                $verify = $attempt;
                if ($attemptStatus === 'COMPLETED' && !empty($attempt['ok'])) {
                    break;
                }
            }

            $status = strtoupper((string) ($verify['status'] ?? 'FAILED'));

            if ($tx) {
                $tx->update([
                    'gateway_status' => $status,
                    'raw_response'   => $verify['raw'] ?? [],
                    'verified_at'    => now(),
                ]);
            }

            if ($status !== 'COMPLETED' || empty($verify['ok'])) {
                return redirect()
                    ->route('user.add-money')
                    ->with('error', 'Payment is not completed yet. Current status: ' . $status);
            }

            $verifiedMeta = is_array($verify['meta_data'] ?? null)
                ? $verify['meta_data']
                : (is_array(data_get($verify, 'raw.meta_data')) ? data_get($verify, 'raw.meta_data') : []);

            if (!empty($verifiedMeta['user_id']) && (int) $verifiedMeta['user_id'] !== (int) $addRequest->user_id) {
                Log::error('AddMoney verify blocked: meta_data user_id mismatch', [
                    'request_id' => $addRequest->id,
                    'expected'   => $addRequest->user_id,
                    'got'        => $verifiedMeta['user_id'],
                ]);
                return redirect()->route('user.add-money')->with('error', 'Payment verification failed (user mismatch).');
            }

            if (!empty($verifiedMeta['add_money_request_id']) && (int) $verifiedMeta['add_money_request_id'] !== (int) $addRequest->id) {
                Log::error('AddMoney verify blocked: add_money_request_id mismatch', [
                    'request_id' => $addRequest->id,
                    'got'        => $verifiedMeta['add_money_request_id'],
                ]);
                return redirect()->route('user.add-money')->with('error', 'Payment verification failed (request mismatch).');
            }

            $localRefCode = (string) ($tx ? data_get($tx->meta_data, 'ref_code', '') : '');
            $remoteRefCode = (string) ($verifiedMeta['ref_code'] ?? '');
            if ($localRefCode !== '' && $remoteRefCode !== '' && !hash_equals($localRefCode, $remoteRefCode)) {
                Log::error('AddMoney verify blocked: ref_code mismatch', [
                    'request_id' => $addRequest->id,
                    'expected'   => $localRefCode,
                    'got'        => $remoteRefCode,
                ]);
                return redirect()->route('user.add-money')->with('error', 'Payment verification failed (reference mismatch).');
            }

            $verifiedAmount = $verify['amount']
                ?? data_get($verify, 'raw.amount')
                ?? data_get($verify, 'raw.paymentAmount')
                ?? data_get($verify, 'raw.data.amount')
                ?? null;

            if (
                $verifiedAmount !== null
                && is_numeric($verifiedAmount)
                && abs((float) $verifiedAmount - (float) $addRequest->amount) > 0.01
            ) {
                Log::error('AddMoney verify blocked: amount mismatch', [
                    'request_id' => $addRequest->id,
                    'expected'   => $addRequest->amount,
                    'got'        => $verifiedAmount,
                ]);
                return redirect()->route('user.add-money')->with('error', 'Payment verification failed (amount mismatch).');
            }

            $verifyAllIds = is_array($verify['all_trx_ids'] ?? null) ? $verify['all_trx_ids'] : [];
            $allTrxCandidates = $this->normalizeTrxList(array_merge($verifyAllIds, [
                $verify['trx_id'] ?? '',
                $verify['gateway_tx_id'] ?? '',
                $verify['transaction_id'] ?? '',
                data_get($verify, 'raw.trx_id', ''),
                data_get($verify, 'raw.transaction_id', ''),
                data_get($verify, 'raw.payment_trx_id', ''),
                data_get($verify, 'raw.data.trx_id', ''),
                data_get($verify, 'raw.data.transaction_id', ''),
                $redirectTransactionId,
                $redirectTrxId,
            ]));

            if (empty($allTrxCandidates)) {
                return redirect()->route('user.add-money')->with('error', 'Verified Transaction ID was not returned by the gateway.');
            }

            $primaryTrxId = $allTrxCandidates[0];
            $verifiedProvider = $this->normalizeGatewayMethod((string) (
                $verify['payment_method']
                ?? data_get($verify, 'raw.payment_method', '')
                ?? ''
            ));

            $credited = false;
            $duplicateTrx = false;
            $notifyData = null;

            try {
                DB::transaction(function () use (
                    $addRequest,
                    $tx,
                    $allTrxCandidates,
                    $primaryTrxId,
                    $verifiedProvider,
                    $verifiedMeta,
                    &$credited,
                    &$duplicateTrx,
                    &$notifyData
                ) {
                    $lockedReq = AddMoneyRequest::whereKey($addRequest->id)->lockForUpdate()->first();
                    if (!$lockedReq) {
                        return;
                    }

                    $lockedStatus = strtolower(trim((string) $lockedReq->status));
                    if ($lockedStatus === AddMoneyRequest::STATUS_COMPLETED) {
                        return;
                    }
                    if (in_array($lockedStatus, [AddMoneyRequest::STATUS_CANCELLED, 'failed'], true)) {
                        throw new RuntimeException('CANCELLED_REQUEST');
                    }

                    // Global duplicate check across ALL wallets, modes, and users
                    if ($this->isTrxAlreadyUsedGlobally($allTrxCandidates, (int) $lockedReq->id, $tx?->id, true)) {
                        $duplicateTrx = true;
                        return;
                    }

                    $dbWallet = strtolower(trim((string) ($lockedReq->wallet_type ?: 'main')));
                    $metaWallet = strtolower(trim((string) ($verifiedMeta['wallet_type'] ?? '')));
                    $walletType = ($dbWallet === 'drive' || ($dbWallet === '' && $metaWallet === 'drive'))
                        ? 'drive'
                        : 'main';

                    // Atomic UNIQUE reservation stops concurrent replay attacks
                    $reserved = $this->reserveTrxIdsAtomically(
                        $allTrxCandidates,
                        (int) $lockedReq->user_id,
                        (int) $lockedReq->id,
                        $walletType,
                        'gateway'
                    );

                    if (!$reserved) {
                        throw new RuntimeException('DUPLICATE_TRX_BLOCKED');
                    }

                    $lockedUser = User::whereKey($lockedReq->user_id)->lockForUpdate()->firstOrFail();

                    $effectiveProvider = $verifiedProvider !== ''
                        ? $verifiedProvider
                        : (string) ($lockedReq->provider ?: 'bkash');

                    $calc = $lockedUser->calculateAddMoneyBonus(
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

                    if ($tx) {
                        $lockedTx = GatewayTransaction::whereKey($tx->id)->lockForUpdate()->first();
                        if ($lockedTx && $lockedTx->is_credited) {
                            throw new RuntimeException('ALREADY_CREDITED_TX');
                        }
                        if ($lockedTx) {
                            $txUpdate = [
                                'bonus_amount' => $finalBonus,
                                'total_credit' => $finalCredit,
                                'wallet_type'  => $walletType,
                                'is_credited'  => true,
                            ];
                            if ($this->gatewayTxHasTrxColumn()) {
                                $txUpdate['trx_id'] = $primaryTrxId;
                            }
                            try {
                                $lockedTx->update($txUpdate);
                            } catch (QueryException $qe) {
                                if ($this->isDuplicateKeyError($qe)) {
                                    throw new RuntimeException('DUPLICATE_TRX_BLOCKED');
                                }
                                throw $qe;
                            }
                        }
                    }

                    $this->creditExactWalletColumn($lockedUser, $finalCredit, $walletType);

                    $lockedReq->update([
                        'provider'           => $effectiveProvider,
                        'trx_id'             => $primaryTrxId,
                        'commission_percent' => $lockedReq->commission_percent ?? round((float) ($calc['percent'] ?? 0), 2),
                        'bonus_amount'       => $finalBonus,
                        'total_credit'       => $finalCredit,
                        'wallet_type'        => $walletType,
                        'status'             => AddMoneyRequest::STATUS_COMPLETED,
                    ]);

                    $credited = true;
                    $notifyData = [
                        'user'       => $lockedUser,
                        'request_id' => (int) $lockedReq->id,
                        'amount'     => (float) $lockedReq->amount,
                        'bonus'      => $finalBonus,
                        'percent'    => (float) ($lockedReq->commission_percent ?? 0),
                        'total'      => $finalCredit,
                        'wallet'     => $walletType,
                        'provider'   => $effectiveProvider,
                        'reference'  => $primaryTrxId,
                    ];
                }, 3);
            } catch (RuntimeException $e) {
                if ($e->getMessage() === 'DUPLICATE_TRX_BLOCKED') {
                    $duplicateTrx = true;
                } elseif ($e->getMessage() === 'ALREADY_CREDITED_TX') {
                    return redirect()
                        ->route('user.add-money')
                        ->with('info', 'This payment has already been credited to your account.');
                } elseif ($e->getMessage() === 'CANCELLED_REQUEST') {
                    return redirect()
                        ->route('user.add-money')
                        ->with('error', 'This payment request has already been cancelled.');
                } else {
                    throw $e;
                }
            }

            if ($duplicateTrx) {
                $this->safeUpdateRequest($addRequest, [
                    'status'     => AddMoneyRequest::STATUS_CANCELLED,
                    'trx_id'     => $primaryTrxId,
                    'admin_note' => 'Duplicate TrxID blocked across wallets: ' . implode(', ', $allTrxCandidates),
                ]);

                Log::error('AddMoney verify blocked: duplicate TrxID replay attempt', [
                    'request_id' => $addRequest->id,
                    'user_id'    => $addRequest->user_id,
                    'wallet'     => $addRequest->wallet_type,
                    'trx_ids'    => $allTrxCandidates,
                ]);

                if ($request->user()) {
                    $this->dispatchDuplicateBlockedAlert(
                        $request->user(),
                        $primaryTrxId,
                        (string) ($addRequest->wallet_type ?: 'main'),
                        (int) $addRequest->id,
                        'gateway'
                    );
                }

                return redirect()
                    ->route('user.add-money')
                    ->with('error', "Transaction ID ({$primaryTrxId}) has already been used. Each TrxID can only be credited once across Main and Drive wallets.");
            }

            if ($credited && $notifyData) {
                $this->dispatchAddMoneySuccessAlerts(
                    $notifyData['user'],
                    $notifyData['request_id'],
                    $notifyData['amount'],
                    $notifyData['bonus'],
                    $notifyData['percent'],
                    $notifyData['total'],
                    $notifyData['wallet'],
                    $notifyData['provider'],
                    $notifyData['reference'],
                    'gateway'
                );

                $walletLabel = $notifyData['wallet'] === 'drive' ? 'Drive Balance' : 'Main Balance';

                return redirect()
                    ->route('user.add-money')
                    ->with(
                        'success',
                        "Payment successful! BDT " . number_format($notifyData['total'], 2) . " has been credited to your {$walletLabel}."
                    );
            }

            return redirect()
                ->route('user.add-money')
                ->with('info', 'This payment has already been credited to your account.');
        } finally {
            $verifyLock->release();
        }
    }

    /**
     * Direct English FCM push notifications (User + Admin Panel) when Add Money succeeds.
     * Zero database writes to `notifications` or `user_notifications`.
     */
    private function dispatchAddMoneySuccessAlerts(
        User $user,
        int $requestId,
        float $amount,
        float $bonusAmount,
        float $commissionPercent,
        float $totalCredit,
        string $walletType,
        string $provider,
        string $reference,
        string $mode
    ): void {
        $notifier = $this->resolveNotifier();
        if (!$notifier) {
            return;
        }

        $walletLabel = $walletType === 'drive' ? 'Drive Balance' : 'Main Balance';
        $providerLabel = strtoupper($provider);
        $siteName = $this->resolveSiteName();
        $userDisplay = $this->formatUserDisplay($user);
        $amountText = number_format($amount, 2, '.', '');
        $bonusText = number_format($bonusAmount, 2, '.', '');
        $totalText = number_format($totalCredit, 2, '.', '');
        $historyUrl = $this->resolveHistoryUrl();

        $commonMeta = [
            'site_name'    => $siteName,
            'lang'         => 'en',
            'dir'          => 'ltr',
            'request_id'   => (string) $requestId,
            'wallet_type'  => $walletType,
            'provider'     => strtolower($provider),
            'mode'         => $mode,
            'amount'       => $amountText,
            'bonus_amount' => $bonusText,
            'total_credit' => $totalText,
            'trx_id'       => $reference,
            'status'       => 'completed',
        ];

        // 1. User push notification
        try {
            $bonusNote = $bonusAmount > 0 ? " (Bonus +BDT {$bonusText} / {$commissionPercent}%)" : '';
            $notifier->notifyUser(
                (int) $user->id,
                'Add Money Successful',
                "BDT {$amountText} received via {$providerLabel}{$bonusNote}. Total BDT {$totalText} credited to your {$walletLabel}. TrxID: {$reference}",
                array_merge($commonMeta, [
                    'type' => 'add_money_status',
                    'url'  => $historyUrl,
                ])
            );
        } catch (Throwable $e) {
            Log::error('AddMoney user success FCM push failed', [
                'user_id'    => $user->id,
                'request_id' => $requestId,
                'error'      => $e->getMessage(),
            ]);
        }

        // 2. Admin Panel push notification
        try {
            $modeLabel = $mode === 'gateway' ? 'Gateway' : 'Auto SMS';
            $notifier->notifyAdminPush(
                "Add Money Completed ({$modeLabel}) #{$requestId}",
                "User: {$userDisplay} | {$providerLabel} -> {$walletLabel} | Amount: BDT {$amountText} | Total: BDT {$totalText} | TrxID: {$reference}",
                array_merge($commonMeta, [
                    'type'         => 'admin_add_money_completed',
                    'request_type' => 'add_money',
                    'user_id'      => (string) $user->id,
                    'user_name'    => $userDisplay,
                    'url'          => self::ADMIN_ADD_MONEY_PENDING_URL,
                ])
            );
        } catch (Throwable $e) {
            Log::error('AddMoney admin success FCM push failed', [
                'request_id' => $requestId,
                'error'      => $e->getMessage(),
            ]);
        }
    }

    /**
     * Direct English FCM push notifications (User + Admin Panel) when a Personal request stays pending.
     * Zero database writes to `notifications` or `user_notifications`.
     */
    private function dispatchAddMoneyPendingAlerts(
        User $user,
        int $requestId,
        float $amount,
        float $bonusAmount,
        float $totalCredit,
        string $walletType,
        string $provider,
        string $senderNumber,
        string $trxId
    ): void {
        $notifier = $this->resolveNotifier();
        if (!$notifier) {
            return;
        }

        $walletLabel = $walletType === 'drive' ? 'Drive Balance' : 'Main Balance';
        $providerLabel = strtoupper($provider);
        $siteName = $this->resolveSiteName();
        $userDisplay = $this->formatUserDisplay($user);
        $amountText = number_format($amount, 2, '.', '');
        $bonusText = number_format($bonusAmount, 2, '.', '');
        $totalText = number_format($totalCredit, 2, '.', '');

        $commonMeta = [
            'site_name'    => $siteName,
            'lang'         => 'en',
            'dir'          => 'ltr',
            'request_id'   => (string) $requestId,
            'wallet_type'  => $walletType,
            'provider'     => strtolower($provider),
            'mode'         => 'personal',
            'amount'       => $amountText,
            'bonus_amount' => $bonusText,
            'total_credit' => $totalText,
            'trx_id'       => $trxId,
            'status'       => 'pending',
        ];

        // 1. User pending confirmation push
        try {
            $notifier->notifyUser(
                (int) $user->id,
                'Add Money Request Pending',
                "Your {$providerLabel} request for BDT {$amountText} ({$walletLabel}, TrxID: {$trxId}) is pending verification. You will be notified once approved.",
                array_merge($commonMeta, [
                    'type' => 'add_money_pending',
                    'url'  => self::USER_ADD_MONEY_URL,
                ])
            );
        } catch (Throwable $e) {
            Log::error('AddMoney user pending FCM push failed', [
                'user_id'    => $user->id,
                'request_id' => $requestId,
                'error'      => $e->getMessage(),
            ]);
        }

        // 2. Admin Panel live request alert
        try {
            $notifier->notifyAdminPush(
                "New Add Money Request #{$requestId}",
                "User: {$userDisplay} | {$providerLabel} ({$senderNumber}) -> {$walletLabel} | BDT {$amountText} | TrxID: {$trxId}",
                array_merge($commonMeta, [
                    'type'          => 'admin_add_money_request',
                    'request_type'  => 'add_money',
                    'user_id'       => (string) $user->id,
                    'user_name'     => $userDisplay,
                    'sender_number' => $senderNumber,
                    'url'           => self::ADMIN_ADD_MONEY_PENDING_URL,
                ])
            );
        } catch (Throwable $e) {
            Log::error('AddMoney admin pending FCM push failed', [
                'request_id' => $requestId,
                'error'      => $e->getMessage(),
            ]);
        }
    }

    /**
     * Direct English FCM security alerts when a duplicate TrxID replay is blocked.
     */
    private function dispatchDuplicateBlockedAlert(
        User $user,
        string $trxId,
        string $walletType,
        int $requestId,
        string $mode
    ): void {
        $notifier = $this->resolveNotifier();
        if (!$notifier) {
            return;
        }

        $siteName = $this->resolveSiteName();
        $userDisplay = $this->formatUserDisplay($user);
        $walletLabel = strtolower($walletType) === 'drive' ? 'Drive Balance' : 'Main Balance';

        try {
            $notifier->notifyUser(
                (int) $user->id,
                'Add Money Cancelled',
                "Request #{$requestId} was cancelled because Transaction ID ({$trxId}) has already been used.",
                [
                    'type'       => 'add_money_status',
                    'status'     => 'cancelled',
                    'request_id' => (string) $requestId,
                    'trx_id'     => $trxId,
                    'site_name'  => $siteName,
                    'lang'       => 'en',
                    'dir'        => 'ltr',
                    'url'        => self::USER_ADD_MONEY_URL,
                ]
            );
        } catch (Throwable $e) {
            Log::error('AddMoney duplicate user FCM push failed', [
                'request_id' => $requestId,
                'error'      => $e->getMessage(),
            ]);
        }

        try {
            $notifier->notifyAdminPush(
                "Duplicate TrxID Blocked #{$requestId}",
                "User: {$userDisplay} attempted to reuse TrxID {$trxId} on {$walletLabel} ({$mode}). Request was auto-cancelled.",
                [
                    'type'         => 'admin_duplicate_trx_blocked',
                    'request_type' => 'add_money',
                    'request_id'   => (string) $requestId,
                    'user_id'      => (string) $user->id,
                    'trx_id'       => $trxId,
                    'site_name'    => $siteName,
                    'lang'         => 'en',
                    'dir'          => 'ltr',
                    'url'          => self::ADMIN_ADD_MONEY_PENDING_URL,
                ]
            );
        } catch (Throwable $e) {
            Log::error('AddMoney duplicate admin FCM push failed', [
                'request_id' => $requestId,
                'error'      => $e->getMessage(),
            ]);
        }
    }

    private function resolveNotifier(): ?NotificationService
    {
        try {
            return app(NotificationService::class);
        } catch (Throwable $e) {
            Log::error('AddMoneyController: unable to resolve NotificationService', [
                'error' => $e->getMessage(),
            ]);
            return null;
        }
    }

    private function resolveSiteName(): string
    {
        $configured = trim((string) config('firebase.site_name', config('app.name', 'Mubarak Telecom')));
        return ($configured !== '' && strtoupper($configured) !== 'TELECOM SERVER PRO')
            ? $configured
            : 'Mubarak Telecom';
    }

    private function formatUserDisplay(User $user): string
    {
        $name = trim((string) ($user->name ?? $user->username ?? ('User #' . $user->id)));
        $phone = trim((string) ($user->phone ?? ''));
        return $phone !== '' ? "{$name} ({$phone})" : $name;
    }

    private function resolveHistoryUrl(): string
    {
        try {
            return route('user.history');
        } catch (Throwable) {
            return url(self::USER_HISTORY_URL);
        }
    }

    private function toAsciiDigits(string $input): string
    {
        return strtr($input, [
            '০' => '0', '১' => '1', '২' => '2', '৩' => '3', '৪' => '4',
            '৫' => '5', '৬' => '6', '৭' => '7', '৮' => '8', '৯' => '9',
            '٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4',
            '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9',
            '۰' => '0', '۱' => '1', '۲' => '2', '۳' => '3', '۴' => '4',
            '۵' => '5', '۶' => '6', '۷' => '7', '۸' => '8', '۹' => '9',
        ]);
    }

    private function normalizeTrxId(mixed $trx): string
    {
        $ascii = $this->toAsciiDigits((string) $trx);
        // Strip zero-width chars, spaces, and invisible control characters
        $cleaned = preg_replace('/[\s\x{200B}-\x{200D}\x{FEFF}]+/u', '', strtoupper(trim($ascii))) ?? '';
        return $cleaned;
    }

    private function normalizeTrxList(array $rawList): array
    {
        $out = [];
        foreach ($rawList as $val) {
            $clean = $this->normalizeTrxId($val);
            if ($clean !== '' && strlen($clean) >= 4) {
                $out[$clean] = $clean;
            }
        }
        return array_values($out);
    }

    /**
     * Returns true if any candidate TrxID was already used (or pending) anywhere across
     * Main/Drive wallets, Personal/Gateway modes, SMS logs, or any user account.
     */
    private function isTrxAlreadyUsedGlobally(
        array $candidates,
        ?int $ignoreRequestId = null,
        ?int $ignoreTxId = null,
        bool $includePending = false
    ): bool {
        $clean = $this->normalizeTrxList($candidates);
        if (empty($clean)) {
            return false;
        }

        if (Schema::hasTable('used_transaction_ids')) {
            $regQuery = DB::table('used_transaction_ids')->whereIn('trx_id', $clean);
            if ($ignoreRequestId) {
                $regQuery->where(function ($q) use ($ignoreRequestId) {
                    $q->whereNull('add_money_request_id')
                      ->orWhere('add_money_request_id', '!=', $ignoreRequestId);
                });
            }
            if ($regQuery->exists()) {
                return true;
            }
        }

        $statuses = $includePending
            ? [AddMoneyRequest::STATUS_COMPLETED, AddMoneyRequest::STATUS_PENDING]
            : [AddMoneyRequest::STATUS_COMPLETED];

        $reqQuery = AddMoneyRequest::whereIn(DB::raw('UPPER(TRIM(trx_id))'), $clean)
            ->whereIn('status', $statuses);
        if ($ignoreRequestId) {
            $reqQuery->where('id', '!=', $ignoreRequestId);
        }
        if ($reqQuery->exists()) {
            return true;
        }

        if (Schema::hasTable('sms_inbox_logs')) {
            $smsQuery = DB::table('sms_inbox_logs')
                ->where('is_used', true)
                ->whereIn(DB::raw('UPPER(TRIM(trx_id))'), $clean);
            if ($ignoreRequestId) {
                $smsQuery->where(function ($q) use ($ignoreRequestId) {
                    $q->whereNull('matched_request_id')
                      ->orWhere('matched_request_id', '!=', $ignoreRequestId);
                });
            }
            if ($smsQuery->exists()) {
                return true;
            }
        }

        $hasTxCol = $this->gatewayTxHasTrxColumn();
        $txQuery = GatewayTransaction::where('is_credited', true)
            ->where(function ($q) use ($clean, $hasTxCol) {
                $q->whereIn(DB::raw('UPPER(TRIM(invoice_id))'), $clean);
                if ($hasTxCol) {
                    $q->orWhereIn(DB::raw('UPPER(TRIM(trx_id))'), $clean);
                }
                foreach ($clean as $id) {
                    $q->orWhereRaw('JSON_VALID(raw_response) AND UPPER(JSON_UNQUOTE(JSON_EXTRACT(raw_response, "$.trx_id"))) = ?', [$id])
                      ->orWhereRaw('JSON_VALID(raw_response) AND UPPER(JSON_UNQUOTE(JSON_EXTRACT(raw_response, "$.transaction_id"))) = ?', [$id])
                      ->orWhereRaw('JSON_VALID(raw_response) AND UPPER(JSON_UNQUOTE(JSON_EXTRACT(raw_response, "$.payment_trx_id"))) = ?', [$id])
                      ->orWhereRaw('JSON_VALID(raw_response) AND UPPER(JSON_UNQUOTE(JSON_EXTRACT(raw_response, "$.data.trx_id"))) = ?', [$id])
                      ->orWhereRaw('JSON_VALID(raw_response) AND UPPER(JSON_UNQUOTE(JSON_EXTRACT(raw_response, "$.data.transaction_id"))) = ?', [$id]);
                }
            });
        if ($ignoreTxId) {
            $txQuery->where('id', '!=', $ignoreTxId);
        }

        return $txQuery->exists();
    }

    /**
     * Atomically and idempotently reserve TrxIDs in the global UNIQUE registry.
     */
    private function reserveTrxIdsAtomically(
        array $trxIds,
        int $userId,
        ?int $requestId,
        string $walletType,
        string $source
    ): bool {
        $clean = $this->normalizeTrxList($trxIds);
        if (empty($clean) || !Schema::hasTable('used_transaction_ids')) {
            return true;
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
                if ($this->isDuplicateKeyError($e)) {
                    return false;
                }
                throw $e;
            }
        }

        return true;
    }

    private function isDuplicateKeyError(QueryException $e): bool
    {
        return (int) ($e->errorInfo[1] ?? 0) === 1062 || (string) $e->getCode() === '23000';
    }

    private function gatewayTxHasTrxColumn(): bool
    {
        return Schema::hasColumn('gateway_transactions', 'trx_id');
    }

    /**
     * Whitelisted direct column credit (main -> balance, drive -> drive_balance).
     */
    private function creditExactWalletColumn(User $lockedUser, float $amount, string $walletType): void
    {
        $credit = round($amount, 2);
        if ($credit <= 0) {
            throw new InvalidArgumentException('Credit amount must be greater than zero.');
        }

        $column = match ($walletType) {
            'drive' => 'drive_balance',
            default => 'balance',
        };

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

    private function normalizeGatewayMethod(string $method): string
    {
        $m = strtolower(trim($method));
        if (str_contains($m, 'bkash')) return 'bkash';
        if (str_contains($m, 'nagad')) return 'nagad';
        if (str_contains($m, 'rocket')) return 'rocket';
        return '';
    }

    private function safeUpdateRequest(AddMoneyRequest $addRequest, array $attributes): void
    {
        try {
            $addRequest->update($attributes);
        } catch (QueryException $e) {
            if (str_contains($e->getMessage(), "column 'status'") && isset($attributes['status']) && $attributes['status'] === 'failed') {
                $fallback = $attributes;
                $fallback['status'] = AddMoneyRequest::STATUS_CANCELLED;
                $addRequest->update($fallback);
                return;
            }
            throw $e;
        }
    }

    private function resolveUserLevel(?User $user): ?ResellerLevel
    {
        if (!$user) return null;
        if ($user->relationLoaded('resellerLevel') && $user->resellerLevel) return $user->resellerLevel;
        if (!empty($user->reseller_level_id)) {
            $level = ResellerLevel::find($user->reseller_level_id);
            if ($level) return $level;
        }
        return ResellerLevel::where('status', true)
            ->orderBy('rank_order', 'asc')
            ->orderBy('id', 'asc')
            ->first();
    }
}