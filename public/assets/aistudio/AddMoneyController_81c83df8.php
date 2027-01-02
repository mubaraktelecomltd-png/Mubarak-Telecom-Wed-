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
use App\Services\ReferralBonusService;
use Carbon\Carbon;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use InvalidArgumentException;
use ReflectionMethod;
use RuntimeException;
use Throwable;

class AddMoneyController extends Controller
{
    private const TZ = 'Asia/Dhaka';
    private const FCM_SCOPE = 'https://www.googleapis.com/auth/firebase.messaging';
    private const ADMIN_ADD_MONEY_PENDING_URL = '/admin/pending-requests/add-money';
    private const USER_ADD_MONEY_URL = '/user/add-money';
    private const USER_HISTORY_URL = '/user/history';
    private const TRX_LOCK_SECONDS = 15;
    private const REF_LOCK_SECONDS = 25;
    private const MAX_ADD_MONEY_AMOUNT = 500000;

    /** @var array<string, bool> */
    private array $schemaCache = [];

    private function nowBd(): Carbon
    {
        return Carbon::now(self::TZ);
    }

    private function hasTableCached(string $table): bool
    {
        $key = 't:' . $table;
        if (!array_key_exists($key, $this->schemaCache)) {
            $this->schemaCache[$key] = Schema::hasTable($table);
        }

        return $this->schemaCache[$key];
    }

    private function hasColumnCached(string $table, string $column): bool
    {
        $key = 'c:' . $table . '.' . $column;
        if (!array_key_exists($key, $this->schemaCache)) {
            $this->schemaCache[$key] = $this->hasTableCached($table) && Schema::hasColumn($table, $column);
        }

        return $this->schemaCache[$key];
    }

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
        $request->merge([
            'amount'        => trim($this->toAsciiDigits((string) $request->input('amount', ''))),
            'sender_number' => $request->filled('sender_number')
                ? $this->normalizeSenderNumber((string) $request->input('sender_number', ''))
                : null,
            'trx_id'        => $request->filled('trx_id')
                ? $this->normalizeTrxId($request->input('trx_id', ''))
                : null,
        ]);

        $data = $request->validate([
            'add_method'    => 'nullable|in:gateway,personal',
            'wallet_type'   => 'required|in:main,drive',
            'provider'      => 'required|in:bkash,nagad,rocket',
            'amount'        => 'required|numeric|min:1|max:' . self::MAX_ADD_MONEY_AMOUNT,
            'sender_number' => 'nullable|string|max:25',
            'trx_id'        => 'nullable|string|max:60',
        ], [
            'wallet_type.required' => 'Please select a target wallet.',
            'provider.required'    => 'Please select a payment provider.',
            'amount.required'      => 'Please enter a payment amount.',
            'amount.numeric'       => 'Amount must be a valid number.',
            'amount.min'           => 'Minimum Add Money amount is BDT 1.00.',
            'amount.max'           => 'Maximum Add Money amount per request is BDT ' . number_format(self::MAX_ADD_MONEY_AMOUNT, 2) . '.',
        ]);

        /** @var User $user */
        $user = $request->user();
        $level = $this->resolveUserLevel($user);

        $method = $data['add_method'] ?? 'gateway';
        $walletType = strtolower(trim($data['wallet_type'])) === 'drive' ? 'drive' : 'main';
        $provider = PersonalPaymentNumber::normalizeProvider($data['provider']);
        $amount = round((float) $data['amount'], 2);

        if ($amount <= 0 || !is_finite($amount) || $amount > self::MAX_ADD_MONEY_AMOUNT) {
            return back()->withInput()->with('error', 'Please enter a valid payment amount.');
        }

        $calc = $user->calculateAddMoneyBonus($amount, $provider, $walletType);
        $commissionPercent = max(0.0, round((float) ($calc['percent'] ?? 0), 2));
        $bonusAmount = max(0.0, round((float) ($calc['commission'] ?? 0), 2));
        $totalCredit = max($amount, round((float) ($calc['total_credit'] ?? ($amount + $bonusAmount)), 2));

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
            'trx_id'        => ['required', 'string', 'min:4', 'max:60', 'regex:/^[A-Z0-9_\-]+$/'],
        ], [
            'sender_number.required' => 'Please enter the sender mobile number.',
            'sender_number.min'      => 'Sender mobile number must be at least 6 digits.',
            'trx_id.required'        => 'Please enter the Transaction ID (TrxID).',
            'trx_id.min'             => 'Transaction ID must be at least 4 characters.',
            'trx_id.regex'           => 'Transaction ID may only contain letters, numbers, hyphens, and underscores.',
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

        // Fail-closed: refuse personal Add Money if global UNIQUE registry table is absent
        if (!$this->hasTableCached('used_transaction_ids')) {
            Log::critical('AddMoney personal blocked: used_transaction_ids table missing.', [
                'user_id' => $user->id,
                'trx_id'  => $trxUpper,
            ]);
            return back()
                ->withInput()
                ->with('error', 'Auto Add Money is temporarily paused for security maintenance. Please try again later.');
        }

        $senderClean = $this->normalizeSenderNumber((string) $personalData['sender_number']);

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
                Log::warning('AddMoney personal duplicate TrxID blocked', [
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

                    if ($this->isTrxAlreadyUsedGlobally([$trxUpper], (int) $lockedReq->id, null, false)) {
                        $duplicateRaceBlocked = true;
                        throw new RuntimeException('DUPLICATE_TRX_BLOCKED');
                    }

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
                'admin_note' => 'Gateway connection error: ' . mb_substr($e->getMessage(), 0, 500),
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
                'admin_note' => mb_substr((string) ($result['message'] ?? 'Missing valid HTTPS payment_url'), 0, 500),
            ]);

            return back()
                ->withInput()
                ->with('error', (string) ($result['message'] ?? 'Unable to generate payment link.'));
        }

        DB::transaction(function () use (
            $addRequest,
            $gateway,
            $gatewayInvoiceId,
            $user,
            $walletType,
            $amount,
            $bonusAmount,
            $totalCredit,
            $paymentUrl,
            $refCode,
            $provider,
            $commissionPercent,
            $result
        ): void {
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
        }, 3);

        return redirect()->away($paymentUrl);
    }

    public function verify(Request $request, string $ref)
    {
        if (!$this->hasTableCached('used_transaction_ids')) {
            Log::critical('AddMoney verify blocked: used_transaction_ids table missing.', ['ref' => $ref]);
            return redirect()
                ->route('user.add-money')
                ->with('error', 'Auto Add Money verification is temporarily paused for security maintenance.');
        }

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

        if ($tx && strtolower((string) data_get($tx->meta_data, 'source', '')) === 'admin_test') {
            return redirect()
                ->route('user.add-money')
                ->with('error', 'Admin test payments cannot credit user wallets.');
        }

        if ($authUserId <= 0 || (int) $addRequest->user_id !== $authUserId) {
            abort(403, 'Unauthorized transaction verification.');
        }
        if ($tx && $tx->user_id !== null && (int) $tx->user_id !== (int) $addRequest->user_id) {
            abort(403, 'Transaction owner mismatch.');
        }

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

            // Verify server-stored invoice IDs first (never trust redirect query first)
            $verifyCandidates = array_values(array_unique(array_filter([
                trim((string) ($tx?->invoice_id ?? '')),
                trim((string) ($addRequest->invoice_id ?? '')),
                $routeRef,
                $redirectTransactionId,
            ])));

            $service = new AppsPayService($gateway);
            $verify = null;

            foreach ($verifyCandidates as $candidateId) {
                try {
                    $attempt = $service->verifyPayment($candidateId);
                } catch (Throwable $e) {
                    Log::error('AddMoneyController gateway verify exception', [
                        'request_id' => $addRequest->id,
                        'candidate'  => $candidateId,
                        'error'      => $e->getMessage(),
                    ]);
                    continue;
                }

                $attemptStatus = strtoupper((string) ($attempt['status'] ?? 'FAILED'));
                $verify = $attempt;
                if ($attemptStatus === 'COMPLETED' && !empty($attempt['ok'])) {
                    break;
                }
            }

            if ($verify === null) {
                return redirect()
                    ->route('user.add-money')
                    ->with('error', 'Unable to reach the payment gateway to verify right now. Please try again shortly.');
            }

            $status = strtoupper((string) ($verify['status'] ?? 'FAILED'));
            $raw = is_array($verify['raw'] ?? null) ? $verify['raw'] : [];

            if ($tx) {
                $tx->update([
                    'gateway_status' => $status,
                    'raw_response'   => $raw,
                    'verified_at'    => $this->nowBd()->toDateTimeString(),
                ]);
            }

            if ($status !== 'COMPLETED' || empty($verify['ok'])) {
                return redirect()
                    ->route('user.add-money')
                    ->with('error', 'Payment is not completed yet. Current status: ' . $status);
            }

            $verifiedMeta = is_array($verify['meta_data'] ?? null)
                ? $verify['meta_data']
                : (is_array(data_get($raw, 'meta_data')) ? data_get($raw, 'meta_data') : []);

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

            // Fail-closed: require finite positive numeric amount from gateway and verify exact match
            $verifiedAmount = $verify['amount']
                ?? data_get($raw, 'amount')
                ?? data_get($raw, 'payment_amount')
                ?? data_get($raw, 'paymentAmount')
                ?? data_get($raw, 'data.amount')
                ?? null;

            if ($verifiedAmount === null || !is_numeric($verifiedAmount) || !is_finite((float) $verifiedAmount) || (float) $verifiedAmount <= 0) {
                Log::error('AddMoney verify blocked: gateway omitted valid verified amount', [
                    'request_id' => $addRequest->id,
                    'raw_keys'   => array_keys($raw),
                ]);
                return redirect()->route('user.add-money')->with('error', 'Payment verification blocked: gateway did not return a valid verified amount.');
            }

            if (abs((float) $verifiedAmount - (float) $addRequest->amount) > 0.01) {
                Log::error('AddMoney verify blocked: amount mismatch', [
                    'request_id' => $addRequest->id,
                    'expected'   => $addRequest->amount,
                    'got'        => $verifiedAmount,
                ]);
                return redirect()->route('user.add-money')->with('error', 'Payment verification failed (amount mismatch).');
            }

            // Fail-closed: require a REAL MFS TrxID distinct from the gateway invoice ID
            $knownInvoiceIds = $this->normalizeTrxList([
                $tx?->invoice_id ?? '',
                $addRequest->invoice_id ?? '',
                $routeRef,
            ]);

            $explicitTrxCandidates = $this->normalizeTrxList([
                $verify['trx_id'] ?? '',
                $verify['payment_trx_id'] ?? '',
                $verify['gateway_tx_id'] ?? '',
                data_get($raw, 'trx_id', ''),
                data_get($raw, 'payment_trx_id', ''),
                data_get($raw, 'data.trx_id', ''),
                data_get($raw, 'data.payment_trx_id', ''),
                data_get($raw, 'data.mfs_trx_id', ''),
            ]);

            $realMfsTrxIds = array_values(array_filter(
                $explicitTrxCandidates,
                static fn (string $id): bool => strlen($id) >= 4 && !in_array($id, $knownInvoiceIds, true)
            ));

            if (empty($realMfsTrxIds)) {
                Log::error('AddMoney verify blocked: gateway echoed invoice_id or omitted real MFS TrxID', [
                    'request_id' => $addRequest->id,
                    'invoices'   => $knownInvoiceIds,
                    'raw_keys'   => array_keys($raw),
                ]);

                if ($request->user()) {
                    $this->dispatchAdminPushImmediately(
                        $this->resolveNotifier(),
                        "Suspicious Gateway Verify Blocked #{$addRequest->id}",
                        "Gateway returned COMPLETED without real MFS TrxID • User: " . $this->formatUserDisplay($request->user()) . " • Invoice: " . ($addRequest->invoice_id ?: $routeRef),
                        [
                            'type'                => 'admin_gateway_security_alert',
                            'request_type'        => 'add_money',
                            'request_id'          => (string) $addRequest->id,
                            'user_id'             => (string) $addRequest->user_id,
                            'invoice_id'          => (string) ($addRequest->invoice_id ?: $routeRef),
                            'site_name'           => $this->resolveSiteName(),
                            'icon'                => $this->resolveBrandIconUrl(),
                            'badge'               => $this->resolveBrandIconUrl(),
                            'lang'                => 'en',
                            'dir'                 => 'ltr',
                            'priority'            => 'high',
                            'require_interaction' => 'true',
                            'tag'                 => "add-money-sec-{$addRequest->id}",
                            'url'                 => self::ADMIN_ADD_MONEY_PENDING_URL,
                            'click_action'        => url(self::ADMIN_ADD_MONEY_PENDING_URL),
                        ],
                        (int) $addRequest->id
                    );
                }

                return redirect()->route('user.add-money')->with('error', 'Payment verification blocked: verified MFS Transaction ID was not returned by the gateway.');
            }

            $primaryTrxId = $realMfsTrxIds[0];
            $allReserveIds = array_values(array_unique(array_merge($realMfsTrxIds, $knownInvoiceIds)));

            $verifiedProvider = $this->normalizeGatewayMethod((string) (
                $verify['payment_method']
                ?? data_get($raw, 'payment_method', '')
                ?? ''
            ));

            $credited = false;
            $duplicateTrx = false;
            $notifyData = null;

            try {
                DB::transaction(function () use (
                    $addRequest,
                    $tx,
                    $realMfsTrxIds,
                    $allReserveIds,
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

                    if ($this->isTrxAlreadyUsedGlobally($realMfsTrxIds, (int) $lockedReq->id, $tx?->id, true)) {
                        $duplicateTrx = true;
                        return;
                    }

                    $dbWallet = strtolower(trim((string) ($lockedReq->wallet_type ?: 'main')));
                    $metaWallet = strtolower(trim((string) ($verifiedMeta['wallet_type'] ?? '')));
                    $walletType = ($dbWallet === 'drive' || ($dbWallet === '' && $metaWallet === 'drive'))
                        ? 'drive'
                        : 'main';

                    $reserved = $this->reserveTrxIdsAtomically(
                        $allReserveIds,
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
                        ? max(0.0, round((float) $lockedReq->bonus_amount, 2))
                        : max(0.0, round((float) ($calc['commission'] ?? 0), 2));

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
                                'bonus_amount'   => $finalBonus,
                                'total_credit'   => $finalCredit,
                                'wallet_type'    => $walletType,
                                'gateway_status' => GatewayTransaction::STATUS_COMPLETED,
                                'is_credited'    => true,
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

                    if ($this->hasTableCached('sms_inbox_logs')) {
                        DB::table('sms_inbox_logs')
                            ->whereIn(DB::raw('UPPER(TRIM(trx_id))'), $realMfsTrxIds)
                            ->where('is_used', false)
                            ->update([
                                'is_used'            => true,
                                'matched_request_id' => $lockedReq->id,
                                'updated_at'         => $this->nowBd()->toDateTimeString(),
                            ]);
                    }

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
                    'admin_note' => 'Duplicate TrxID blocked across wallets: ' . implode(', ', $realMfsTrxIds),
                ]);

                Log::error('AddMoney verify blocked: duplicate TrxID replay attempt', [
                    'request_id' => $addRequest->id,
                    'user_id'    => $addRequest->user_id,
                    'wallet'     => $addRequest->wallet_type,
                    'trx_ids'    => $realMfsTrxIds,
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
                        'Payment successful! BDT ' . number_format($notifyData['total'], 2) . " has been credited to your {$walletLabel}."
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
     * Direct English FCM HTTP v1 push notifications (Admin Panel FIRST + User)
     * plus automatic idempotent referral bonus trigger strictly AFTER DB commit.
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
        $this->triggerReferralBonusSafely(
            (int) $user->id,
            $requestId,
            $amount,
            $reference,
            $walletType,
            $provider
        );

        $notifier = $this->resolveNotifier();
        $walletLabel = $walletType === 'drive' ? 'Drive Balance' : 'Main Balance';
        $providerLabel = strtoupper($provider);
        $siteName = $this->resolveSiteName();
        $iconUrl = $this->resolveBrandIconUrl();
        $userDisplay = $this->formatUserDisplay($user);
        $amountText = number_format($amount, 2, '.', '');
        $bonusText = number_format($bonusAmount, 2, '.', '');
        $totalText = number_format($totalCredit, 2, '.', '');
        $historyUrl = $this->resolveHistoryUrl();
        $bdTime = $this->nowBd()->format('d M Y, h:i A') . ' BST';

        $commonMeta = [
            'site_name'    => $siteName,
            'icon'         => $iconUrl,
            'badge'        => $iconUrl,
            'lang'         => 'en',
            'dir'          => 'ltr',
            'timezone'     => self::TZ,
            'timestamp_bd' => $bdTime,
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

        $modeLabel = $mode === 'gateway' ? 'Gateway' : 'Auto SMS';
        $this->dispatchAdminPushImmediately(
            $notifier,
            "Add Money Completed #{$requestId} ({$modeLabel})",
            "{$providerLabel} -> {$walletLabel} • BDT {$totalText} • By: {$userDisplay} • TrxID: {$reference}",
            array_merge($commonMeta, [
                'type'                => 'admin_add_money_completed',
                'request_type'        => 'add_money',
                'user_id'             => (string) $user->id,
                'user_name'           => $userDisplay,
                'priority'            => 'high',
                'require_interaction' => 'true',
                'tag'                 => "add-money-admin-done-{$requestId}",
                'url'                 => self::ADMIN_ADD_MONEY_PENDING_URL,
                'click_action'        => url(self::ADMIN_ADD_MONEY_PENDING_URL),
            ]),
            $requestId
        );

        if ($notifier) {
            try {
                $bonusNote = $bonusAmount > 0 ? " • Bonus: +BDT {$bonusText} ({$commissionPercent}%)" : '';
                $notifier->notifyUser(
                    (int) $user->id,
                    "Add Money Successful (#{$requestId})",
                    "BDT {$totalText} credited to {$walletLabel} • Via: {$providerLabel}{$bonusNote} • TrxID: {$reference}",
                    array_merge($commonMeta, [
                        'type'         => 'add_money_status',
                        'tag'          => "add-money-user-done-{$requestId}",
                        'url'          => $historyUrl,
                        'click_action' => $historyUrl,
                    ])
                );
            } catch (Throwable $e) {
                Log::error('AddMoney user success FCM push failed', [
                    'user_id'    => $user->id,
                    'request_id' => $requestId,
                    'error'      => $e->getMessage(),
                ]);
            }
        }
    }

    /**
     * Direct English FCM HTTP v1 push notifications (Admin Panel FIRST + User) for pending requests.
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
        $walletLabel = $walletType === 'drive' ? 'Drive Balance' : 'Main Balance';
        $providerLabel = strtoupper($provider);
        $siteName = $this->resolveSiteName();
        $iconUrl = $this->resolveBrandIconUrl();
        $userDisplay = $this->formatUserDisplay($user);
        $amountText = number_format($amount, 2, '.', '');
        $bonusText = number_format($bonusAmount, 2, '.', '');
        $totalText = number_format($totalCredit, 2, '.', '');
        $bdTime = $this->nowBd()->format('d M Y, h:i A') . ' BST';

        $commonMeta = [
            'site_name'    => $siteName,
            'icon'         => $iconUrl,
            'badge'        => $iconUrl,
            'lang'         => 'en',
            'dir'          => 'ltr',
            'timezone'     => self::TZ,
            'timestamp_bd' => $bdTime,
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

        $this->dispatchAdminPushImmediately(
            $notifier,
            "New Add Money Request #{$requestId} ({$providerLabel})",
            "{$walletLabel} • BDT {$amountText} • From: {$senderNumber} • By: {$userDisplay} • TrxID: {$trxId}",
            array_merge($commonMeta, [
                'type'                => 'admin_add_money_request',
                'request_type'        => 'add_money',
                'user_id'             => (string) $user->id,
                'user_name'           => $userDisplay,
                'sender_number'       => $senderNumber,
                'priority'            => 'high',
                'require_interaction' => 'true',
                'tag'                 => "add-money-admin-req-{$requestId}",
                'url'                 => self::ADMIN_ADD_MONEY_PENDING_URL,
                'click_action'        => url(self::ADMIN_ADD_MONEY_PENDING_URL),
            ]),
            $requestId
        );

        if ($notifier) {
            try {
                $notifier->notifyUser(
                    (int) $user->id,
                    "Add Money Request Submitted (#{$requestId})",
                    "{$providerLabel} -> {$walletLabel} • BDT {$amountText} • Pending verification • TrxID: {$trxId}",
                    array_merge($commonMeta, [
                        'type'         => 'add_money_pending',
                        'tag'          => "add-money-user-req-{$requestId}",
                        'url'          => self::USER_ADD_MONEY_URL,
                        'click_action' => url(self::USER_ADD_MONEY_URL),
                    ])
                );
            } catch (Throwable $e) {
                Log::error('AddMoney user pending FCM push failed', [
                    'user_id'    => $user->id,
                    'request_id' => $requestId,
                    'error'      => $e->getMessage(),
                ]);
            }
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
        $siteName = $this->resolveSiteName();
        $iconUrl = $this->resolveBrandIconUrl();
        $userDisplay = $this->formatUserDisplay($user);
        $walletLabel = strtolower($walletType) === 'drive' ? 'Drive Balance' : 'Main Balance';
        $bdTime = $this->nowBd()->format('d M Y, h:i A') . ' BST';

        $this->dispatchAdminPushImmediately(
            $notifier,
            "Duplicate TrxID Blocked (#{$requestId})",
            "{$userDisplay} • {$walletLabel} ({$mode}) • TrxID: {$trxId} • Auto-cancelled",
            [
                'type'                => 'admin_duplicate_trx_blocked',
                'request_type'        => 'add_money',
                'request_id'          => (string) $requestId,
                'user_id'             => (string) $user->id,
                'trx_id'              => $trxId,
                'site_name'           => $siteName,
                'icon'                => $iconUrl,
                'badge'               => $iconUrl,
                'lang'                => 'en',
                'dir'                 => 'ltr',
                'timezone'            => self::TZ,
                'timestamp_bd'        => $bdTime,
                'priority'            => 'high',
                'require_interaction' => 'true',
                'tag'                 => "add-money-dup-{$requestId}",
                'url'                 => self::ADMIN_ADD_MONEY_PENDING_URL,
                'click_action'        => url(self::ADMIN_ADD_MONEY_PENDING_URL),
            ],
            $requestId
        );

        if ($notifier) {
            try {
                $notifier->notifyUser(
                    (int) $user->id,
                    "Add Money Cancelled (#{$requestId})",
                    "Duplicate Transaction ID ({$trxId}) detected • Each TrxID can only be used once.",
                    [
                        'type'         => 'add_money_status',
                        'status'       => 'cancelled',
                        'request_id'   => (string) $requestId,
                        'trx_id'       => $trxId,
                        'site_name'    => $siteName,
                        'icon'         => $iconUrl,
                        'badge'        => $iconUrl,
                        'lang'         => 'en',
                        'dir'          => 'ltr',
                        'timezone'     => self::TZ,
                        'timestamp_bd' => $bdTime,
                        'tag'          => "add-money-user-dup-{$requestId}",
                        'url'          => self::USER_ADD_MONEY_URL,
                        'click_action' => url(self::USER_ADD_MONEY_URL),
                    ]
                );
            } catch (Throwable $e) {
                Log::error('AddMoney duplicate user FCM push failed', [
                    'request_id' => $requestId,
                    'error'      => $e->getMessage(),
                ]);
            }
        }
    }

    /**
     * Resolves strictly active admin tokens and sends immediately via NotificationService or direct FCM HTTP v1.
     */
    private function dispatchAdminPushImmediately(
        ?NotificationService $notifier,
        string $title,
        string $body,
        array $data,
        int $requestId
    ): void {
        try {
            $tokens = $this->resolveActiveAdminTokens();

            if (empty($tokens)) {
                $notifier?->notifyAdminPush($title, $body, $data);
                Log::error('AddMoney admin FCM push diagnostic: no active admin token matched.', [
                    'request_id' => $requestId,
                ]);
                return;
            }

            $sentViaService = 0;
            if ($notifier && method_exists($notifier, 'sendFcmToTokens')) {
                try {
                    $reflection = new ReflectionMethod($notifier, 'sendFcmToTokens');
                    $paramCount = $reflection->getNumberOfParameters();

                    $res = match (true) {
                        $paramCount >= 6 => $notifier->sendFcmToTokens($tokens, $title, $body, $data, null, true),
                        $paramCount === 5 => $notifier->sendFcmToTokens($tokens, $title, $body, $data, null),
                        default => $notifier->sendFcmToTokens($tokens, $title, $body, $data),
                    };

                    $sentViaService = (int) ($res['sent'] ?? 0);
                } catch (Throwable $serviceEx) {
                    Log::error('AddMoney admin NotificationService exception; using direct HTTP v1 fallback.', [
                        'request_id' => $requestId,
                        'message'    => $serviceEx->getMessage(),
                    ]);
                }
            }

            if ($sentViaService > 0) {
                return;
            }

            $fallback = $this->sendDirectAdminFcmHttpV1($tokens, $title, $body, $data);
            if ((int) ($fallback['sent'] ?? 0) <= 0) {
                Log::error('AddMoney admin FCM push delivery failed (service + direct HTTP v1).', [
                    'request_id'     => $requestId,
                    'matched_tokens' => count($tokens),
                    'fallback'       => $fallback,
                ]);
            }
        } catch (Throwable $e) {
            Log::error('AddMoney admin FCM push exception.', [
                'request_id' => $requestId,
                'message'    => $e->getMessage(),
            ]);
        }
    }

    /**
     * @param array<int, string> $tokens
     * @return array<string, mixed>
     */
    private function sendDirectAdminFcmHttpV1(array $tokens, string $title, string $body, array $data): array
    {
        $tokens = array_values(array_unique(array_filter(
            array_map(static fn ($t) => trim((string) $t), $tokens),
            static fn (string $t) => strlen($t) >= 20
        )));

        if (empty($tokens)) {
            return ['sent' => 0, 'failed' => 0, 'reason' => 'no_tokens'];
        }

        $credentialsPath = trim((string) config(
            'firebase.credentials',
            config('services.firebase.credentials', env('FIREBASE_CREDENTIALS', ''))
        ));
        if ($credentialsPath === '') {
            return ['sent' => 0, 'failed' => count($tokens), 'reason' => 'credentials_missing'];
        }

        $resolvedPath = str_starts_with($credentialsPath, '/')
            ? $credentialsPath
            : base_path($credentialsPath);

        if (!is_readable($resolvedPath)) {
            return ['sent' => 0, 'failed' => count($tokens), 'reason' => 'credentials_unreadable'];
        }

        $credentials = json_decode((string) file_get_contents($resolvedPath), true);
        if (!is_array($credentials) || empty($credentials['client_email']) || empty($credentials['private_key'])) {
            return ['sent' => 0, 'failed' => count($tokens), 'reason' => 'credentials_invalid'];
        }

        $projectId = trim((string) config(
            'firebase.project_id',
            config('services.firebase.project_id', env('FIREBASE_PROJECT_ID', $credentials['project_id'] ?? ''))
        ));
        if ($projectId === '') {
            return ['sent' => 0, 'failed' => count($tokens), 'reason' => 'project_id_missing'];
        }

        $oauthCacheKey = $this->directOAuthCacheKey($resolvedPath);
        $accessToken = $this->resolveDirectOAuthToken($oauthCacheKey, $credentials);
        if ($accessToken === null) {
            return ['sent' => 0, 'failed' => count($tokens), 'reason' => 'oauth_token_failed'];
        }

        $channelId = trim((string) config('firebase.channel_id', 'mubk_alerts')) ?: 'mubk_alerts';
        $appUrl = rtrim((string) config('app.url', 'https://demo5.mubkbd.top'), '/');
        $iconUrl = $this->resolveBrandIconUrl();
        $rawUrl = trim((string) ($data['url'] ?? self::ADMIN_ADD_MONEY_PENDING_URL));
        $targetUrl = str_starts_with($rawUrl, 'https://') ? $rawUrl : $appUrl . '/' . ltrim($rawUrl, '/');

        $stringData = [];
        foreach (array_merge($data, ['title' => $title, 'body' => $body, 'url' => $targetUrl]) as $k => $v) {
            if (!is_string($k) || $k === '') {
                continue;
            }
            $stringData[$k] = is_bool($v) ? ($v ? 'true' : 'false') : (string) ($v ?? '');
        }

        $endpoint = 'https://fcm.googleapis.com/v1/projects/' . rawurlencode($projectId) . '/messages:send';
        $timeout = max(5, (int) config('firebase.timeout', 12));
        $connectTimeout = max(2, (int) config('firebase.connect_timeout', 5));
        $tag = (string) ($stringData['tag'] ?? 'mubk-add-money-' . time());

        $sent = 0;
        $failed = 0;
        $lastError = null;
        $retriedOAuth = false;

        foreach ($tokens as $token) {
            try {
                $bodyPayload = [
                    'message' => [
                        'token'        => $token,
                        'notification' => ['title' => $title, 'body' => $body],
                        'data'         => $stringData,
                        'android'      => [
                            'priority'     => 'HIGH',
                            'notification' => ['sound' => 'default', 'channel_id' => $channelId],
                        ],
                        'webpush'      => [
                            'headers'      => ['Urgency' => 'high', 'TTL' => '3600'],
                            'notification' => [
                                'title'              => $title,
                                'body'               => $body,
                                'icon'               => $iconUrl,
                                'badge'              => $iconUrl,
                                'tag'                => $tag,
                                'renotify'           => true,
                                'requireInteraction' => true,
                            ],
                            'fcm_options'  => ['link' => $targetUrl],
                        ],
                    ],
                ];

                $response = Http::timeout($timeout)
                    ->connectTimeout($connectTimeout)
                    ->withToken($accessToken)
                    ->acceptJson()
                    ->post($endpoint, $bodyPayload);

                // Refresh stale OAuth token once on HTTP 401 and retry immediately
                if ($response->status() === 401 && !$retriedOAuth) {
                    $retriedOAuth = true;
                    Cache::forget($oauthCacheKey);
                    $freshToken = $this->resolveDirectOAuthToken($oauthCacheKey, $credentials);
                    if ($freshToken !== null) {
                        $accessToken = $freshToken;
                        $response = Http::timeout($timeout)
                            ->connectTimeout($connectTimeout)
                            ->withToken($accessToken)
                            ->acceptJson()
                            ->post($endpoint, $bodyPayload);
                    }
                }

                if ($response->successful()) {
                    $sent++;
                    $this->updateTokenDeliveryState($token, true, null);
                    continue;
                }

                $failed++;
                $payload = $response->json();
                $errCode = (string) data_get($payload, 'error.details.0.errorCode', data_get($payload, 'error.status', ''));
                $errMessage = (string) data_get($payload, 'error.message', mb_substr($response->body(), 0, 500));
                $lastError = ['status' => $response->status(), 'code' => $errCode, 'message' => $errMessage];

                $isDeadToken = $response->status() === 404
                    || in_array($errCode, ['UNREGISTERED', 'NOT_FOUND'], true)
                    || str_contains($errMessage, 'Requested entity was not found');

                $this->updateTokenDeliveryState($token, !$isDeadToken, $errMessage);
            } catch (Throwable $e) {
                $failed++;
                $lastError = ['exception' => $e->getMessage()];
            }
        }

        return ['sent' => $sent, 'failed' => $failed, 'last_error' => $lastError];
    }

    private function directOAuthCacheKey(string $resolvedPath): string
    {
        return 'fcm_add_money_oauth_' . sha1($resolvedPath . '|' . (string) @filemtime($resolvedPath));
    }

    /** @param array<string, mixed> $credentials */
    private function resolveDirectOAuthToken(string $cacheKey, array $credentials): ?string
    {
        $cached = Cache::get($cacheKey);
        if (is_string($cached) && $cached !== '') {
            return $cached;
        }

        $tokenUri = (string) ($credentials['token_uri'] ?? 'https://oauth2.googleapis.com/token');
        $now = time();
        $encode = static fn (mixed $v): string => rtrim(
            strtr(base64_encode((string) json_encode($v, JSON_UNESCAPED_SLASHES)), '+/', '-_'),
            '='
        );

        $unsigned = $encode(['alg' => 'RS256', 'typ' => 'JWT']) . '.' . $encode([
            'iss'   => $credentials['client_email'],
            'scope' => self::FCM_SCOPE,
            'aud'   => $tokenUri,
            'iat'   => $now,
            'exp'   => $now + 3600,
        ]);

        $signature = '';
        $key = openssl_pkey_get_private((string) $credentials['private_key']);
        if (!$key || !openssl_sign($unsigned, $signature, $key, OPENSSL_ALGO_SHA256)) {
            Log::error('AddMoney direct FCM JWT signing failed.');
            return null;
        }

        $assertion = $unsigned . '.' . rtrim(strtr(base64_encode($signature), '+/', '-_'), '=');
        $response = Http::asForm()->timeout(10)->post($tokenUri, [
            'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
            'assertion'  => $assertion,
        ]);

        if (!$response->successful() || !$response->json('access_token')) {
            Log::error('AddMoney direct FCM OAuth exchange failed.', [
                'status' => $response->status(),
                'error'  => $response->json('error'),
            ]);
            return null;
        }

        $accessToken = (string) $response->json('access_token');
        $expires = max(60, (int) $response->json('expires_in', 3600) - 120);
        Cache::put($cacheKey, $accessToken, now()->addSeconds($expires));

        return $accessToken;
    }

    private function updateTokenDeliveryState(string $token, bool $keepActive, ?string $error): void
    {
        if (!$this->hasTableCached('fcm_tokens')) {
            return;
        }

        try {
            $cols = Schema::getColumnListing('fcm_tokens');
            $tokenCol = in_array('fcm_token', $cols, true)
                ? 'fcm_token'
                : (in_array('token', $cols, true) ? 'token' : null);
            if ($tokenCol === null) {
                return;
            }

            $nowBd = $this->nowBd()->toDateTimeString();
            $updates = [];
            if (!$keepActive && in_array('is_active', $cols, true)) {
                $updates['is_active'] = 0;
            }
            if (in_array('last_error', $cols, true)) {
                $updates['last_error'] = $error !== null ? mb_substr($error, 0, 1000) : null;
            }
            if ($keepActive && $error === null && in_array('last_used_at', $cols, true)) {
                $updates['last_used_at'] = $nowBd;
            }
            if (in_array('updated_at', $cols, true)) {
                $updates['updated_at'] = $nowBd;
            }

            if (!empty($updates)) {
                DB::table('fcm_tokens')->where($tokenCol, $token)->update($updates);
            }
        } catch (Throwable) {
            // Keep secondary bookkeeping silent
        }
    }

    /** @return array<int, string> */
    private function resolveActiveAdminTokens(): array
    {
        $tokens = [];

        if ($this->hasTableCached('fcm_tokens')) {
            $cols = Schema::getColumnListing('fcm_tokens');
            $tokenCol = in_array('fcm_token', $cols, true)
                ? 'fcm_token'
                : (in_array('token', $cols, true) ? 'token' : null);

            if ($tokenCol !== null) {
                $hasIsActive = in_array('is_active', $cols, true);
                $hasAdminId = in_array('admin_id', $cols, true);
                $hasIsAdmin = in_array('is_admin', $cols, true);
                $hasRole = in_array('role', $cols, true);
                $hasOwnerScope = in_array('owner_scope', $cols, true);
                $hasUserId = in_array('user_id', $cols, true);

                $adminUserIds = $hasUserId ? $this->resolveAdminUserIds() : [];
                $hasAnyMarker = $hasAdminId || $hasIsAdmin || $hasRole || $hasOwnerScope || !empty($adminUserIds);

                if ($hasAnyMarker) {
                    $query = DB::table('fcm_tokens')
                        ->whereNotNull($tokenCol)
                        ->where($tokenCol, '<>', '');

                    if ($hasIsActive) {
                        $query->where('is_active', 1);
                    }

                    $query->where(function ($q) use ($hasAdminId, $hasIsAdmin, $hasRole, $hasOwnerScope, $adminUserIds): void {
                        $applied = false;
                        $roles = ['admin', 'super_admin', 'superadmin', 'manager', 'staff'];

                        if ($hasAdminId) {
                            $q->whereNotNull('admin_id')->where('admin_id', '>', 0);
                            $applied = true;
                        }
                        if ($hasIsAdmin) {
                            $applied ? $q->orWhere('is_admin', 1) : $q->where('is_admin', 1);
                            $applied = true;
                        }
                        if ($hasRole) {
                            $applied ? $q->orWhereIn('role', $roles) : $q->whereIn('role', $roles);
                            $applied = true;
                        }
                        if ($hasOwnerScope) {
                            $applied ? $q->orWhere('owner_scope', 'admin') : $q->where('owner_scope', 'admin');
                            $applied = true;
                        }
                        if (!empty($adminUserIds)) {
                            $applied ? $q->orWhereIn('user_id', $adminUserIds) : $q->whereIn('user_id', $adminUserIds);
                        }
                    });

                    $tokens = $query->pluck($tokenCol)
                        ->map(static fn ($t) => trim((string) $t))
                        ->filter(static fn (string $t) => strlen($t) >= 20)
                        ->all();
                }
            }
        }

        if ($this->hasColumnCached('admins', 'fcm_token')) {
            try {
                $q = DB::table('admins')->whereNotNull('fcm_token')->where('fcm_token', '<>', '');
                if ($this->hasColumnCached('admins', 'is_active')) {
                    $q->where('is_active', 1);
                } elseif ($this->hasColumnCached('admins', 'status')) {
                    $q->whereIn('status', [1, '1', 'active', 'ACTIVE']);
                }
                $tokens = array_merge(
                    $tokens,
                    $q->pluck('fcm_token')->map(static fn ($t) => trim((string) $t))->filter(static fn (string $t) => strlen($t) >= 20)->all()
                );
            } catch (Throwable) {
                // Ignore optional table failure
            }
        }

        return array_values(array_unique($tokens));
    }

    /** @return array<int, int> */
    private function resolveAdminUserIds(): array
    {
        if (!$this->hasTableCached('users')) {
            return [];
        }

        $cols = Schema::getColumnListing('users');
        $hasIsAdmin = in_array('is_admin', $cols, true);
        $hasRole = in_array('role', $cols, true);
        $hasUserType = in_array('user_type', $cols, true);
        $hasType = in_array('type', $cols, true);

        if (!$hasIsAdmin && !$hasRole && !$hasUserType && !$hasType) {
            return [];
        }

        try {
            $roles = ['admin', 'super_admin', 'superadmin'];
            return DB::table('users')
                ->where(function ($q) use ($hasIsAdmin, $hasRole, $hasUserType, $hasType, $roles): void {
                    $applied = false;
                    if ($hasIsAdmin) {
                        $q->where('is_admin', 1);
                        $applied = true;
                    }
                    if ($hasRole) {
                        $applied ? $q->orWhereIn('role', $roles) : $q->whereIn('role', $roles);
                        $applied = true;
                    }
                    if ($hasUserType) {
                        $applied ? $q->orWhereIn('user_type', $roles) : $q->whereIn('user_type', $roles);
                        $applied = true;
                    }
                    if ($hasType) {
                        $applied ? $q->orWhereIn('type', $roles) : $q->whereIn('type', $roles);
                    }
                })
                ->pluck('id')
                ->map(static fn ($id) => (int) $id)
                ->filter(static fn (int $id) => $id > 0)
                ->values()
                ->all();
        } catch (Throwable) {
            return [];
        }
    }

    /**
     * Trigger automatic referral bonus strictly AFTER Add Money DB commit.
     * Uses ReferralBonusService as the single idempotent source of truth (with cache lock)
     * so concurrent gateway/SMS callbacks can never pay a duplicate bonus.
     */
    private function triggerReferralBonusSafely(
        int $userId,
        int $requestId,
        float $depositAmount = 0.0,
        string $sourceTrxId = '',
        string $walletType = 'main',
        string $provider = ''
    ): void {
        $amount = round($depositAmount, 2);
        $trxRef = $this->normalizeTrxId($sourceTrxId);

        if ($userId <= 0 || $amount <= 0 || $trxRef === '') {
            Log::warning('Referral bonus skipped: invalid Add Money payload.', [
                'user_id'    => $userId,
                'request_id' => $requestId,
                'amount'     => $amount,
                'has_trx'    => $trxRef !== '',
            ]);
            return;
        }

        $lock = Cache::lock('ref_bonus_hook:' . sha1($userId . '|' . $trxRef), self::REF_LOCK_SECONDS);
        if (!$lock->get()) {
            return;
        }

        try {
            if (class_exists(ReferralBonusService::class)) {
                $result = app(ReferralBonusService::class)->rewardReferrerOnAddMoney(
                    $userId,
                    $amount,
                    $trxRef
                );

                if (is_array($result) && !empty($result['referrer_id'])) {
                    Log::info('Referral bonus credited after Add Money.', [
                        'referred_user_id' => $userId,
                        'referrer_id'      => $result['referrer_id'],
                        'request_id'       => $requestId,
                        'source_trx_id'    => $trxRef,
                        'wallet_type'      => $walletType,
                        'provider'         => strtolower($provider),
                        'bonus'            => $result['bonus'] ?? null,
                        'bonus_trx_id'     => $result['trx_id'] ?? null,
                    ]);
                }

                // Never run legacy hook when ReferralBonusService is present (prevents double credit)
                return;
            }

            // Fallback only if ReferralBonusService has not been deployed yet
            $legacyClass = \App\Http\Controllers\User\AddUserController::class;
            if (!class_exists($legacyClass) || !method_exists($legacyClass, 'awardPendingReferralBonus')) {
                return;
            }

            $ref = new ReflectionMethod($legacyClass, 'awardPendingReferralBonus');
            if (!$ref->isStatic()) {
                return;
            }

            if ($ref->getNumberOfParameters() >= 2) {
                $legacyClass::awardPendingReferralBonus($userId, $requestId);
            } else {
                $legacyClass::awardPendingReferralBonus($userId);
            }
        } catch (Throwable $e) {
            Log::error('Referral bonus hook failed after Add Money success.', [
                'user_id'       => $userId,
                'request_id'    => $requestId,
                'source_trx_id' => $trxRef,
                'wallet_type'   => $walletType,
                'provider'      => strtolower($provider),
                'message'       => $e->getMessage(),
            ]);
        } finally {
            $lock->release();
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
        return ($configured !== '' && strtolower($configured) !== 'laravel' && strtoupper($configured) !== 'TELECOM SERVER PRO')
            ? $configured
            : 'Mubarak Telecom';
    }

    private function resolveBrandIconUrl(): string
    {
        $iconPath = ltrim((string) config('firebase.web.icon_path', 'images/logo.png'), '/');
        if (!file_exists(public_path($iconPath))) {
            $iconPath = 'favicon.ico';
        }
        return rtrim((string) config('app.url', 'https://demo5.mubkbd.top'), '/') . '/' . $iconPath;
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

    private function normalizeSenderNumber(string $raw): string
    {
        $ascii = $this->toAsciiDigits($raw);
        $clean = preg_replace('/[\x{200B}-\x{200D}\x{FEFF}]+/u', '', trim($ascii)) ?? '';
        return mb_substr($clean, 0, 25);
    }

    private function normalizeTrxId(mixed $trx): string
    {
        $ascii = $this->toAsciiDigits((string) $trx);
        return preg_replace('/[\s\x{200B}-\x{200D}\x{FEFF}]+/u', '', strtoupper(trim($ascii))) ?? '';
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

        if ($this->hasTableCached('used_transaction_ids')) {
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

        if ($this->hasTableCached('sms_inbox_logs')) {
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
     * Fail-closed atomic reservation inside the global UNIQUE registry.
     */
    private function reserveTrxIdsAtomically(
        array $trxIds,
        int $userId,
        ?int $requestId,
        string $walletType,
        string $source
    ): bool {
        $clean = $this->normalizeTrxList($trxIds);
        if (empty($clean) || !$this->hasTableCached('used_transaction_ids')) {
            return false;
        }

        $nowBd = $this->nowBd()->toDateTimeString();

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
                    'created_at'           => $nowBd,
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
        return $this->hasColumnCached('gateway_transactions', 'trx_id');
    }

    private function creditExactWalletColumn(User $lockedUser, float $amount, string $walletType): void
    {
        $credit = round($amount, 2);
        if (!is_finite($credit) || $credit <= 0) {
            throw new InvalidArgumentException('Credit amount must be greater than zero.');
        }

        $column = match ($walletType) {
            'drive' => 'drive_balance',
            default => 'balance',
        };

        if (!$this->hasColumnCached('users', $column)) {
            throw new RuntimeException("Missing wallet column '{$column}' on users table.");
        }

        $formatted = number_format($credit, 2, '.', '');

        $affected = DB::table('users')
            ->where('id', $lockedUser->id)
            ->update([
                $column      => DB::raw("ROUND(COALESCE(`{$column}`, 0) + {$formatted}, 2)"),
                'updated_at' => $this->nowBd()->toDateTimeString(),
            ]);

        if ($affected === 0) {
            throw new RuntimeException("Failed to credit wallet column '{$column}' for user #{$lockedUser->id}.");
        }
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