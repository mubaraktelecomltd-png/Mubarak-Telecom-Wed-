<?php

namespace App\Services;

use App\Models\AddMoneyRequest;
use App\Models\SmsInboxLog;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use RuntimeException;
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
            $normalized = $this->normalizeTrxId($m[1]);
            $trxId = $normalized !== '' ? $normalized : null;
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
     * কোনো AddMoneyRequest-এর সাথে ম্যাচিং অব্যবহৃত SMS খুঁজে নিরাপদে অটো ভেরিফাই করা।
     * Main/Drive/Gateway/Personal — যেকোনো জায়গায় TrxID আগে ব্যবহৃত হলে কঠোরভাবে ব্লক করবে।
     */
    public function tryAutoVerifyPersonalRequest(AddMoneyRequest $request, callable $onCredit): bool
    {
        $trxUpper = $this->normalizeTrxId($request->trx_id ?? '');
        if ($trxUpper === '' || strlen($trxUpper) < 4) {
            return false;
        }

        try {
            return DB::transaction(function () use ($request, $trxUpper, $onCredit): bool {
                $lockedRequest = AddMoneyRequest::whereKey($request->getKey())
                    ->lockForUpdate()
                    ->first();

                if (!$lockedRequest) {
                    return false;
                }

                $reqStatus = strtolower(trim((string) $lockedRequest->status));
                if ($reqStatus === 'completed' || $reqStatus === 'cancelled' || $reqStatus === 'failed') {
                    return false;
                }

                // ১. Global ডুপ্লিকেট চেক (wallet_type ছাড়াই — Main ও Drive দুই ওয়ালেটই একসাথে ব্লক)
                if ($this->isTrxAlreadyUsedGlobally($trxUpper, (int) $lockedRequest->id)) {
                    $lockedRequest->update([
                        'status'     => 'cancelled',
                        'admin_note' => "Duplicate TrxID blocked globally ({$trxUpper}).",
                    ]);
                    return false;
                }

                // ২. ম্যাচিং অব্যবহৃত SMS খুঁজে লক করা
                $sms = SmsInboxLog::where('is_used', false)
                    ->whereRaw('UPPER(TRIM(trx_id)) = ?', [$trxUpper])
                    ->lockForUpdate()
                    ->first();

                if (!$sms || $sms->amount === null) {
                    return false;
                }

                // ৩. Provider যাচাই
                $reqProvider = strtolower(trim((string) ($lockedRequest->provider ?? '')));
                $smsProvider = strtolower(trim((string) ($sms->provider ?? '')));
                if ($reqProvider !== '' && $smsProvider !== '' && $smsProvider !== 'unknown' && $reqProvider !== $smsProvider) {
                    return false;
                }

                // ৪. Amount যাচাই (ফ্লোটিং সেফটি: 0.01 পর্যন্ত সহনশীলতা)
                $reqAmount = round((float) $lockedRequest->amount, 2);
                $smsAmount = round((float) $sms->amount, 2);
                if ($reqAmount <= 0 || abs($smsAmount - $reqAmount) > 0.01) {
                    return false;
                }

                $walletType = strtolower(trim((string) ($lockedRequest->wallet_type ?: 'main'))) === 'drive'
                    ? 'drive'
                    : 'main';

                // ৫. ক্রেডিটের আগেই Global UNIQUE টেবিলে TrxID রিজার্ভ (ডাবল ক্লিক/রেস কন্ডিশন 100% বন্ধ)
                if (!$this->reserveTrxIdAtomically($trxUpper, (int) $lockedRequest->user_id, (int) $lockedRequest->id, $walletType)) {
                    $lockedRequest->update([
                        'status'     => 'cancelled',
                        'admin_note' => "Duplicate TrxID blocked by unique lock ({$trxUpper}).",
                    ]);
                    return false;
                }

                // ৬. ইউজার ওয়ালেটে ক্রেডিট
                $credited = (bool) $lockedRequest->creditUserWallet($onCredit);

                if (!$credited) {
                    // credit ব্যর্থ হলে ট্রানজেকশন রোলব্যাক করে UNIQUE রিজার্ভেশনও ফিরিয়ে নেওয়া
                    throw new RuntimeException('CREDIT_NOT_APPLIED');
                }

                // ৭. একই TrxID-এর সব SMS লগ একসাথে ব্যবহৃত (is_used = true) মার্ক করা
                SmsInboxLog::whereRaw('UPPER(TRIM(trx_id)) = ?', [$trxUpper])
                    ->update([
                        'is_used'            => true,
                        'matched_request_id' => $lockedRequest->id,
                    ]);

                $request->refresh();
                return true;
            });
        } catch (RuntimeException $e) {
            if (in_array($e->getMessage(), ['DUPLICATE_TRX_BLOCKED', 'CREDIT_NOT_APPLIED'], true)) {
                return false;
            }
            Log::error('AutoAddMoneyService runtime failure', [
                'request_id' => $request->id,
                'trx_id'     => $trxUpper,
                'error'      => $e->getMessage(),
            ]);
            return false;
        } catch (Throwable $e) {
            Log::error('AutoAddMoneyService tryAutoVerifyPersonalRequest failed', [
                'request_id' => $request->id,
                'trx_id'     => $trxUpper,
                'error'      => $e->getMessage(),
            ]);

            return false;
        }
    }

    /**
     * Global ডুপ্লিকেট চেক: used_transaction_ids, add_money_requests, sms_inbox_logs ও gateway_transactions।
     */
    private function isTrxAlreadyUsedGlobally(string $trxUpper, int $ignoreRequestId): bool
    {
        if (Schema::hasTable('used_transaction_ids')) {
            $usedInRegistry = DB::table('used_transaction_ids')
                ->where('trx_id', $trxUpper)
                ->where(function ($q) use ($ignoreRequestId) {
                    $q->whereNull('add_money_request_id')
                      ->orWhere('add_money_request_id', '!=', $ignoreRequestId);
                })
                ->exists();
            if ($usedInRegistry) {
                return true;
            }
        }

        // wallet_type ফিল্টার ছাড়াই চেক (Main ও Drive উভয়ই ব্লক)
        $usedInRequests = AddMoneyRequest::whereRaw('UPPER(TRIM(trx_id)) = ?', [$trxUpper])
            ->where('status', 'completed')
            ->where('id', '!=', $ignoreRequestId)
            ->lockForUpdate()
            ->exists();
        if ($usedInRequests) {
            return true;
        }

        // আগেই ব্যবহৃত SMS লগ থাকলে ব্লক
        $usedInSms = SmsInboxLog::where('is_used', true)
            ->whereRaw('UPPER(TRIM(trx_id)) = ?', [$trxUpper])
            ->where(function ($q) use ($ignoreRequestId) {
                $q->whereNull('matched_request_id')
                  ->orWhere('matched_request_id', '!=', $ignoreRequestId);
            })
            ->lockForUpdate()
            ->exists();
        if ($usedInSms) {
            return true;
        }

        // Gateway পেমেন্টে আগেই ব্যবহৃত হলে ব্লক (MariaDB JSON_VALID সেফ)
        if (Schema::hasTable('gateway_transactions')) {
            $hasTxCol = Schema::hasColumn('gateway_transactions', 'trx_id');
            $usedInGateway = DB::table('gateway_transactions')
                ->where('is_credited', true)
                ->where(function ($q) use ($trxUpper, $hasTxCol) {
                    $q->whereRaw('UPPER(TRIM(invoice_id)) = ?', [$trxUpper]);
                    if ($hasTxCol) {
                        $q->orWhereRaw('UPPER(TRIM(trx_id)) = ?', [$trxUpper]);
                    }
                    $q->orWhereRaw('JSON_VALID(raw_response) AND UPPER(JSON_UNQUOTE(JSON_EXTRACT(raw_response, "$.trx_id"))) = ?', [$trxUpper])
                      ->orWhereRaw('JSON_VALID(raw_response) AND UPPER(JSON_UNQUOTE(JSON_EXTRACT(raw_response, "$.transaction_id"))) = ?', [$trxUpper])
                      ->orWhereRaw('JSON_VALID(raw_response) AND UPPER(JSON_UNQUOTE(JSON_EXTRACT(raw_response, "$.payment_trx_id"))) = ?', [$trxUpper])
                      ->orWhereRaw('JSON_VALID(raw_response) AND UPPER(JSON_UNQUOTE(JSON_EXTRACT(raw_response, "$.data.trx_id"))) = ?', [$trxUpper])
                      ->orWhereRaw('JSON_VALID(raw_response) AND UPPER(JSON_UNQUOTE(JSON_EXTRACT(raw_response, "$.data.transaction_id"))) = ?', [$trxUpper]);
                })
                ->exists();
            if ($usedInGateway) {
                return true;
            }
        }

        return false;
    }

    /**
     * UNIQUE constraint দিয়ে TrxID রিজার্ভ করে (একই রিকোয়েস্টের জন্য idempotent)।
     */
    private function reserveTrxIdAtomically(string $trxUpper, int $userId, int $requestId, string $walletType): bool
    {
        if (!Schema::hasTable('used_transaction_ids')) {
            return true;
        }

        $existing = DB::table('used_transaction_ids')
            ->where('trx_id', $trxUpper)
            ->lockForUpdate()
            ->first();

        if ($existing) {
            return (int) ($existing->add_money_request_id ?? 0) === $requestId;
        }

        try {
            DB::table('used_transaction_ids')->insert([
                'trx_id'               => $trxUpper,
                'user_id'              => $userId,
                'add_money_request_id' => $requestId,
                'wallet_type'          => $walletType,
                'source'               => 'personal_sms',
                'created_at'           => now(),
            ]);
            return true;
        } catch (QueryException $e) {
            if ((int) ($e->errorInfo[1] ?? 0) === 1062 || (string) $e->getCode() === '23000') {
                return false;
            }
            throw $e;
        }
    }

    private function normalizeTrxId(mixed $trx): string
    {
        return preg_replace('/\s+/', '', strtoupper(trim((string) $trx))) ?? '';
    }
}