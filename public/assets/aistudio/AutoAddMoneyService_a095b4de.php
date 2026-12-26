<?php

namespace App\Services;

use App\Models\AddMoneyRequest;
use App\Models\SmsInboxLog;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

class AutoAddMoneyService
{
    /**
     * SMS টেক্সট পার্স করে provider, trx_id, amount এবং customer_number বের করা
     */
    public function parseSms(string $message, ?string $sender = null): array
    {
        $text = trim($message);
        $lower = strtolower($text);
        $senderLower = strtolower(trim((string) $sender));

        // Provider শনাক্তকরণ
        $provider = 'unknown';
        if (str_contains($lower, 'bkash') || str_contains($senderLower, 'bkash')) {
            $provider = 'bkash';
        } elseif (str_contains($lower, 'nagad') || str_contains($senderLower, 'nagad')) {
            $provider = 'nagad';
        } elseif (
            str_contains($lower, 'rocket')
            || str_contains($lower, 'dbbl')
            || str_contains($senderLower, 'rocket')
            || str_contains($senderLower, '16216')
        ) {
            $provider = 'rocket';
        }

        // TrxID বের করা (bKash: TrxID..., Nagad: Txn ID..., Rocket: TrxID...)
        $trxId = null;
        if (preg_match('/(?:trx\s*id|txn\s*id|trx\s*no|transaction\s*id)[:\s\-]*([A-Za-z0-9]+)/i', $text, $m)) {
            $trxId = strtoupper(trim($m[1]));
        }

        // Amount বের করা (Tk 500.00 / BDT 1,500 / 500.00 Tk)
        $amount = null;
        if (preg_match('/(?:tk\.?|bdt|৳)\s*([0-9]+(?:,[0-9]{3})*(?:\.[0-9]{1,2})?)/i', $text, $m)) {
            $amount = round((float) str_replace(',', '', $m[1]), 2);
        } elseif (preg_match('/([0-9]+(?:,[0-9]{3})*(?:\.[0-9]{1,2})?)\s*(?:tk\.?|bdt)/i', $text, $m)) {
            $amount = round((float) str_replace(',', '', $m[1]), 2);
        }

        // Customer মোবাইল নম্বর (01XXXXXXXXX)
        $customerNumber = null;
        if (preg_match('/\b(01[3-9][0-9]{8})\b/', $text, $m)) {
            $customerNumber = $m[1];
        }

        return [
            'provider'        => $provider,
            'trx_id'          => $trxId,
            'amount'          => $amount,
            'customer_number' => $customerNumber,
        ];
    }

    /**
     * কোনো AddMoneyRequest-এর সাথে ম্যাচিং অব্যবহৃত SMS খুঁজে অটো ভেরিফাই করা
     */
    public function tryAutoVerifyPersonalRequest(AddMoneyRequest $request, callable $onCredit): bool
    {
        $rawTrx = trim((string) ($request->trx_id ?? ''));
        if ($rawTrx === '') {
            return false;
        }

        $trxUpper = strtoupper($rawTrx);

        try {
            return DB::transaction(function () use ($request, $trxUpper, $onCredit): bool {
                $lockedRequest = AddMoneyRequest::whereKey($request->getKey())
                    ->lockForUpdate()
                    ->first();

                if (!$lockedRequest || strtolower((string) $lockedRequest->status) === 'completed') {
                    return false;
                }

                // একই TrxID দিয়ে আগে কোনো রিকোয়েস্ট completed হয়ে থাকলে ব্লক
                $alreadyUsedTrx = AddMoneyRequest::where('trx_id', $trxUpper)
                    ->where('status', 'completed')
                    ->where('id', '!=', $lockedRequest->id)
                    ->lockForUpdate()
                    ->exists();

                if ($alreadyUsedTrx) {
                    return false;
                }

                $sms = SmsInboxLog::where('is_used', false)
                    ->where('trx_id', $trxUpper)
                    ->lockForUpdate()
                    ->first();

                if (!$sms || $sms->amount === null) {
                    return false;
                }

                // Provider নির্ধারিত থাকলে এবং SMS-এ প্রোভাইডার জানা থাকলে মিল যাচাই
                $reqProvider = strtolower(trim((string) ($lockedRequest->provider ?? '')));
                $smsProvider = strtolower(trim((string) ($sms->provider ?? '')));
                if ($reqProvider !== '' && $smsProvider !== '' && $smsProvider !== 'unknown' && $reqProvider !== $smsProvider) {
                    return false;
                }

                // Amount মিলতে হবে (ফ্লোটিং সেফটির জন্য 0.01 পর্যন্ত সহনশীলতা)
                $reqAmount = round((float) $lockedRequest->amount, 2);
                $smsAmount = round((float) $sms->amount, 2);
                if (abs($smsAmount - $reqAmount) > 0.01) {
                    return false;
                }

                $credited = (bool) $lockedRequest->creditUserWallet($onCredit);

                if ($credited) {
                    $sms->update([
                        'is_used'            => true,
                        'matched_request_id' => $lockedRequest->id,
                    ]);

                    $request->refresh();
                    return true;
                }

                return false;
            });
        } catch (Throwable $e) {
            Log::error('AutoAddMoneyService tryAutoVerifyPersonalRequest failed', [
                'request_id' => $request->id,
                'trx_id'     => $trxUpper,
                'error'      => $e->getMessage(),
            ]);

            return false;
        }
    }
}
