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
use InvalidArgumentException;
use RuntimeException;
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

        // এডমানি পেজে কোনো হিস্ট্রি দেখানো হবে না — সব লেনদেন আলাদা HistoryController থেকে দেখাবে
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

        if ($amount <= 0 || !is_finite($amount)) {
            return back()->withInput()->with('error', 'সঠিক পেমেন্ট অ্যামাউন্ট প্রদান করুন।');
        }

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

            $trxUpper = $this->normalizeTrxId($data['trx_id'] ?? '');
            if ($trxUpper === '' || strlen($trxUpper) < 4) {
                return back()
                    ->withInput()
                    ->with('error', 'সঠিক Transaction ID প্রদান করুন।');
            }

            $senderClean = trim((string) $data['sender_number']);

            // লকসহ গ্লোবাল ডুপ্লিকেট চেক ও রিকোয়েস্ট তৈরি (Main/Drive/Gateway/SMS/Pending সব ব্লক)
            $addRequest = null;
            $duplicateReason = null;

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
                $pendingExists = AddMoneyRequest::whereRaw('UPPER(TRIM(trx_id)) = ?', [$trxUpper])
                    ->where('status', AddMoneyRequest::STATUS_PENDING)
                    ->lockForUpdate()
                    ->exists();

                if ($pendingExists) {
                    $duplicateReason = "এই Transaction ID ({$trxUpper}) দিয়ে ইতিমধ্যে একটি রিকোয়েস্ট প্রক্রিয়াধীন আছে।";
                    return;
                }

                if ($this->isTrxAlreadyUsedGlobally([$trxUpper])) {
                    $duplicateReason = "এই Transaction ID ({$trxUpper}) ইতিমধ্যে ব্যবহৃত হয়েছে। একটি TrxID দিয়ে Main বা Drive যেকোনো ওয়ালেটে মাত্র একবারই Add Money করা যাবে।";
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
            });

            if ($duplicateReason !== null || !$addRequest) {
                return back()
                    ->withInput()
                    ->with('error', $duplicateReason ?? 'এই Transaction ID ইতিমধ্যে ব্যবহৃত হয়েছে।');
            }

            $duplicateRaceBlocked = false;
            $matched = $autoAddMoneyService->tryAutoVerifyPersonalRequest(
                $addRequest,
                function (AddMoneyRequest $lockedReq) use ($user, $trxUpper, &$duplicateRaceBlocked) {
                    $targetWallet = strtolower(trim((string) $lockedReq->wallet_type)) === 'drive' ? 'drive' : 'main';

                    // Idempotent UNIQUE রিজার্ভ — একই রিকোয়েস্টে AutoAddMoneyService আগে রিজার্ভ করলে বৈধ পেমেন্ট পাস হবে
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
            $reqStatusLower = strtolower(trim((string) $addRequest->status));

            if ($duplicateRaceBlocked || in_array($reqStatusLower, [AddMoneyRequest::STATUS_CANCELLED, 'failed'], true)) {
                if ($reqStatusLower !== AddMoneyRequest::STATUS_CANCELLED) {
                    $this->safeUpdateRequest($addRequest, [
                        'status'     => AddMoneyRequest::STATUS_CANCELLED,
                        'admin_note' => "Duplicate TrxID blocked globally ({$trxUpper}).",
                    ]);
                }

                return redirect()
                    ->route('user.add-money')
                    ->with('error', "এই Transaction ID ({$trxUpper}) ইতিমধ্যে ব্যবহৃত হয়েছে। একটি TrxID দিয়ে Main বা Drive যেকোনো ওয়ালেটে মাত্র একবারই Add Money করা যাবে।");
            }

            if ($matched) {
                $finalWallet = strtolower(trim((string) $addRequest->wallet_type)) === 'drive' ? 'drive' : 'main';

                $this->dispatchAddMoneyCompletedNotification(
                    $user,
                    (float) ($addRequest->amount ?? $amount),
                    (float) ($addRequest->bonus_amount ?? $bonusAmount),
                    (float) ($addRequest->commission_percent ?? $commissionPercent),
                    (float) ($addRequest->total_credit ?? $totalCredit),
                    $finalWallet,
                    $provider,
                    $trxUpper
                );

                return redirect()
                    ->route('user.add-money')
                    ->with(
                        'success',
                        'অটো ভেরিফিকেশন সফল! '
                        . ($finalWallet === 'drive' ? 'Drive Balance' : 'Main Balance')
                        . '-এ মোট ৳' . number_format((float) $addRequest->total_credit, 2) . ' যুক্ত হয়েছে।'
                    );
            }

            return redirect()
                ->route('user.add-money')
                ->with(
                    'info',
                    "আপনার রিকোয়েস্ট জমা হয়েছে (TrxID: {$trxUpper})। ম্যাচিং SMS পাওয়া মাত্র অটো ব্যালেন্স যুক্ত হবে অথবা অ্যাডমিন যাচাই করবেন।"
                );
        }

        // Auto Payment Gateway Flow (AppsPay / Zinpay)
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

            return back()
                ->withInput()
                ->with('error', 'পেমেন্ট গেটওয়ের সাথে সংযোগ করা যায়নি। কিছুক্ষণ পর আবার চেষ্টা করুন।');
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
                ->with('error', (string) ($result['message'] ?? 'পেমেন্ট লিংক তৈরি করা যায়নি।'));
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
                ->with('error', 'পেমেন্ট বাতিল বা ব্যর্থ হয়েছে।');
        }

        // routeRef দিয়েই মূল রিকোয়েস্ট খোঁজা হবে (পুরোনো transactionId অন্য রিকোয়েস্ট হাইজ্যাক করতে পারবে না)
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
                ->with('error', 'ট্রানজেকশন রেকর্ডটি খুঁজে পাওয়া যায়নি।');
        }

        // কঠোর মালিকানা যাচাই (AddMoneyRequest ও GatewayTransaction উভয়েই)
        if ($authUserId <= 0 || (int) $addRequest->user_id !== $authUserId) {
            abort(403, 'Unauthorized transaction verification.');
        }
        if ($tx && $tx->user_id !== null && (int) $tx->user_id !== (int) $addRequest->user_id) {
            abort(403, 'Transaction owner mismatch.');
        }

        $currentStatus = strtolower(trim((string) $addRequest->status));
        if ($currentStatus === AddMoneyRequest::STATUS_COMPLETED) {
            return redirect()
                ->route('user.add-money')
                ->with('info', 'এই পেমেন্টের ব্যালেন্স ইতিমধ্যে যুক্ত করা হয়েছে।');
        }
        if (in_array($currentStatus, [AddMoneyRequest::STATUS_CANCELLED, 'failed'], true)) {
            return redirect()
                ->route('user.add-money')
                ->with('error', 'এই পেমেন্ট রিকোয়েস্টটি ইতিমধ্যে বাতিল করা হয়েছে। অনুগ্রহ করে নতুন করে চেষ্টা করুন।');
        }

        // কুয়েরির transactionId আগেই অন্য কোথাও ব্যবহৃত হলে গেটওয়ে কলের আগেই ব্লক
        $earlyTrxCandidates = $this->normalizeTrxList([$redirectTransactionId, $redirectTrxId]);
        if (!empty($earlyTrxCandidates) && $this->isTrxAlreadyUsedGlobally($earlyTrxCandidates, (int) $addRequest->id, $tx?->id)) {
            $this->safeUpdateRequest($addRequest, [
                'status'     => AddMoneyRequest::STATUS_CANCELLED,
                'trx_id'     => $earlyTrxCandidates[0],
                'admin_note' => 'Duplicate TrxID blocked before gateway verify: ' . implode(', ', $earlyTrxCandidates),
            ]);

            return redirect()
                ->route('user.add-money')
                ->with('error', "এই Transaction ID ({$earlyTrxCandidates[0]}) ইতিমধ্যে ব্যবহৃত হয়েছে! একটি TrxID দিয়ে Main বা Drive যেকোনো ওয়ালেটে দ্বিতীয়বার ব্যালেন্স এড হবে না।");
        }

        $gateway = $tx?->gateway
            ?? PaymentGateway::where('status', true)->orderBy('id', 'asc')->first();

        if (!$gateway) {
            return redirect()
                ->route('user.add-money')
                ->with('error', 'পেমেন্ট গেটওয়ে কনফিগারেশন পাওয়া যায়নি।');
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
                ->with('error', 'পেমেন্ট এখনো সম্পন্ন হয়নি। বর্তমান স্ট্যাটাস: ' . $status);
        }

        // গেটওয়ের meta_data ও ref_code কঠোরভাবে মিলিয়ে নেওয়া
        $verifiedMeta = is_array($verify['meta_data'] ?? null)
            ? $verify['meta_data']
            : (is_array(data_get($verify, 'raw.meta_data')) ? data_get($verify, 'raw.meta_data') : []);

        if (!empty($verifiedMeta['user_id']) && (int) $verifiedMeta['user_id'] !== (int) $addRequest->user_id) {
            Log::warning('AddMoney verify blocked: meta_data user_id mismatch', [
                'request_id' => $addRequest->id,
                'expected'   => $addRequest->user_id,
                'got'        => $verifiedMeta['user_id'],
            ]);
            return redirect()->route('user.add-money')->with('error', 'পেমেন্ট তথ্য মেলেনি (User mismatch)।');
        }

        if (!empty($verifiedMeta['add_money_request_id']) && (int) $verifiedMeta['add_money_request_id'] !== (int) $addRequest->id) {
            Log::warning('AddMoney verify blocked: add_money_request_id mismatch', [
                'request_id' => $addRequest->id,
                'got'        => $verifiedMeta['add_money_request_id'],
            ]);
            return redirect()->route('user.add-money')->with('error', 'পেমেন্ট তথ্য মেলেনি (Request mismatch)।');
        }

        $localRefCode = (string) ($tx ? data_get($tx->meta_data, 'ref_code', '') : '');
        $remoteRefCode = (string) ($verifiedMeta['ref_code'] ?? '');
        if ($localRefCode !== '' && $remoteRefCode !== '' && !hash_equals($localRefCode, $remoteRefCode)) {
            Log::warning('AddMoney verify blocked: ref_code mismatch', [
                'request_id' => $addRequest->id,
                'expected'   => $localRefCode,
                'got'        => $remoteRefCode,
            ]);
            return redirect()->route('user.add-money')->with('error', 'পেমেন্ট রেফারেন্স মেলেনি।');
        }

        $verifiedAmount = $verify['amount']
            ?? data_get($verify, 'raw.amount')
            ?? data_get($verify, 'raw.paymentAmount')
            ?? data_get($verify, 'raw.data.amount')
            ?? null;

        if ($verifiedAmount !== null && is_numeric($verifiedAmount)
            && abs((float) $verifiedAmount - (float) $addRequest->amount) > 0.01) {
            Log::warning('AddMoney verify blocked: amount mismatch', [
                'request_id' => $addRequest->id,
                'expected'   => $addRequest->amount,
                'got'        => $verifiedAmount,
            ]);
            return redirect()->route('user.add-money')->with('error', 'পেমেন্ট অ্যামাউন্ট মেলেনি।');
        }

        // AppsPayService::verifyPayment() থেকে আসা সব ট্রানজেকশন আইডি (Gateway ID + MFS TrxID) একসাথে সংগ্রহ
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
            return redirect()->route('user.add-money')->with('error', 'ভেরিফায়েড Transaction ID পাওয়া যায়নি।');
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

                // ১. Global ডুপ্লিকেট চেক (wallet_type ছাড়া — Main ও Drive উভয়ই একসাথে ব্লক!)
                if ($this->isTrxAlreadyUsedGlobally($allTrxCandidates, (int) $lockedReq->id, $tx?->id)) {
                    $duplicateTrx = true;
                    return;
                }

                $dbWallet = strtolower(trim((string) ($lockedReq->wallet_type ?: 'main')));
                $metaWallet = strtolower(trim((string) ($verifiedMeta['wallet_type'] ?? '')));
                $walletType = ($dbWallet === 'drive' || ($dbWallet === '' && $metaWallet === 'drive'))
                    ? 'drive'
                    : 'main';

                // ২. DB UNIQUE লক দিয়ে সবগুলো আইডি স্থায়ীভাবে রিজার্ভ (রেস কন্ডিশন 100% বন্ধ)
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

                // ৩. gateway_transactions টেবিলে trx_id UNIQUE সেভ (কলাম থাকলে)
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

                // ৪. সরাসরি সঠিক ওয়ালেট কলামে ক্রেডিট (main -> balance, drive -> drive_balance)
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
                    'user'      => $lockedUser,
                    'amount'    => (float) $lockedReq->amount,
                    'bonus'     => $finalBonus,
                    'percent'   => (float) ($lockedReq->commission_percent ?? 0),
                    'total'     => $finalCredit,
                    'wallet'    => $walletType,
                    'provider'  => $effectiveProvider,
                    'reference' => $primaryTrxId,
                ];
            });
        } catch (RuntimeException $e) {
            if ($e->getMessage() === 'DUPLICATE_TRX_BLOCKED') {
                $duplicateTrx = true;
            } elseif ($e->getMessage() === 'ALREADY_CREDITED_TX') {
                return redirect()
                    ->route('user.add-money')
                    ->with('info', 'এই পেমেন্টের ব্যালেন্স ইতিমধ্যে যুক্ত করা হয়েছে।');
            } elseif ($e->getMessage() === 'CANCELLED_REQUEST') {
                return redirect()
                    ->route('user.add-money')
                    ->with('error', 'এই পেমেন্ট রিকোয়েস্টটি ইতিমধ্যে বাতিল করা হয়েছে।');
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

            Log::warning('AddMoney verify blocked: duplicate TrxID replay attempt', [
                'request_id' => $addRequest->id,
                'user_id'    => $addRequest->user_id,
                'wallet'     => $addRequest->wallet_type,
                'trx_ids'    => $allTrxCandidates,
            ]);

            return redirect()
                ->route('user.add-money')
                ->with('error', "এই Transaction ID ({$primaryTrxId}) ইতিমধ্যে ব্যবহৃত হয়েছে! একটি TrxID দিয়ে Main বা Drive যেকোনো ওয়ালেটে দ্বিতীয়বার ব্যালেন্স এড হবে না।");
        }

        if ($credited && $notifyData) {
            $this->dispatchAddMoneyCompletedNotification(
                $notifyData['user'],
                $notifyData['amount'],
                $notifyData['bonus'],
                $notifyData['percent'],
                $notifyData['total'],
                $notifyData['wallet'],
                $notifyData['provider'],
                $notifyData['reference']
            );

            $walletLabel = $notifyData['wallet'] === 'drive' ? 'Drive Balance' : 'Main Balance';

            return redirect()
                ->route('user.add-money')
                ->with('success', "পেমেন্ট সফল! {$walletLabel}-এ মোট ৳" . number_format($notifyData['total'], 2) . ' যুক্ত হয়েছে।');
        }

        return redirect()
            ->route('user.add-money')
            ->with('info', 'এই পেমেন্টের ব্যালেন্স ইতিমধ্যে যুক্ত করা হয়েছে।');
    }

    private function normalizeTrxId(mixed $trx): string
    {
        return preg_replace('/\s+/', '', strtoupper(trim((string) $trx))) ?? '';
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
     * Main/Drive, Gateway/Personal বা অন্য ইউজার — কোথাও আগে ব্যবহৃত হলে true রিটার্ন করবে।
     */
    private function isTrxAlreadyUsedGlobally(array $candidates, ?int $ignoreRequestId = null, ?int $ignoreTxId = null): bool
    {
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

        // wallet_type ফিল্টার ছাড়াই চেক — Main ও Drive দুই ওয়ালেটই একসাথে ব্লক হবে
        $reqQuery = AddMoneyRequest::whereIn(DB::raw('UPPER(TRIM(trx_id))'), $clean)
            ->where('status', AddMoneyRequest::STATUS_COMPLETED);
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
     * Global UNIQUE টেবিলে idempotent ও অ্যাটমিকভাবে TrxID রিজার্ভ করে।
     * একই রিকোয়েস্টের আইডি আগে রিজার্ভ করা থাকলে পাস করবে, অন্য রিকোয়েস্ট হলে false রিটার্ন করবে।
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
     * Whitelisted direct column credit to guarantee main -> balance and drive -> drive_balance
     * without relying on $fillable or NULL-unsafe arithmetic.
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

        foreach (['user_notifications', 'notifications'] as $table) {
            if (!Schema::hasTable($table) || !Schema::hasColumn($table, 'user_id')) {
                continue;
            }

            try {
                $row = ['user_id' => $user->id];
                if (Schema::hasColumn($table, 'title')) $row['title'] = $title;
                if (Schema::hasColumn($table, 'message')) {
                    $row['message'] = $message;
                } elseif (Schema::hasColumn($table, 'body')) {
                    $row['body'] = $message;
                }
                if (Schema::hasColumn($table, 'url')) {
                    $row['url'] = route('user.history');
                } elseif (Schema::hasColumn($table, 'link')) {
                    $row['link'] = route('user.history');
                }
                if (Schema::hasColumn($table, 'is_read')) {
                    $row['is_read'] = 0;
                } elseif (Schema::hasColumn($table, 'read_at')) {
                    $row['read_at'] = null;
                }
                if (Schema::hasColumn($table, 'status')) $row['status'] = 1;
                if (Schema::hasColumn($table, 'created_at')) $row['created_at'] = now();
                if (Schema::hasColumn($table, 'updated_at')) $row['updated_at'] = now();

                DB::table($table)->insert($row);
                break;
            } catch (Throwable $e) {
                Log::warning('AddMoneyController DB notification insert skipped', [
                    'table' => $table,
                    'error' => $e->getMessage(),
                ]);
            }
        }
    }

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
                'url'          => route('user.history'),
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