<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

class OfferRequestService
{
    /**
     * Persist both Drive Offer and Regular Offer requests into the existing
     * `offer_orders` table with atomic balance locking and duplicate protection.
     *
     * @return array{ok:bool, message:string, request_id?:int, order_number?:string, operator_code?:string}
     */
    public function submitRequest(
        string $requestType,
        int $userId,
        int $packageId,
        string $rawNumber,
        ?string $operatorCode = null,
        ?int $operatorId = null,
        bool $notifyAdmin = true
    ): array {
        $type = strtolower(trim($requestType)) === 'regular' ? 'regular' : 'drive';
        $table = $type === 'regular' ? 'regular_packages' : 'drive_packages';

        if (!Schema::hasTable($table)) {
            $fallback = $type === 'regular' ? 'regular_offers' : 'drive_offers';
            $table = Schema::hasTable($fallback) ? $fallback : $table;
        }

        $normalizedNumber = $this->normalizeBdNumber($rawNumber);
        if (!preg_match('/^01[3-9][0-9]{8}$/', $normalizedNumber)) {
            return ['ok' => false, 'message' => 'সঠিক ১১ সংখ্যার মোবাইল নম্বর দিন।'];
        }

        if (!Schema::hasTable('offer_orders')) {
            return ['ok' => false, 'message' => 'offer_orders টেবিলটি ডাটাবেজে পাওয়া যায়নি।'];
        }

        try {
            return DB::transaction(function () use (
                $type,
                $table,
                $userId,
                $packageId,
                $normalizedNumber,
                $operatorCode,
                $operatorId,
                $notifyAdmin
            ): array {
                $pkg = DB::table($table)->where('id', $packageId)->first();
                if (!$pkg) {
                    return ['ok' => false, 'message' => 'নির্বাচিত অফারটি পাওয়া যায়নি।'];
                }

                $pkgArr = (array) $pkg;
                if (array_key_exists('is_active', $pkgArr) && (int) $pkgArr['is_active'] !== 1) {
                    return ['ok' => false, 'message' => 'এই অফারটি বর্তমানে বন্ধ আছে।'];
                }

                $regularPrice = (float) ($pkgArr['regular_price'] ?? $pkgArr['price'] ?? 0);
                $discount = (float) ($pkgArr['discount'] ?? 0);
                $commission = (float) ($pkgArr['commission'] ?? $pkgArr['cashback'] ?? 0);
                $offerPrice = (float) ($pkgArr['offer_price'] ?? 0);

                $chargedAmount = $offerPrice > 0
                    ? $offerPrice
                    : max(0.0, $regularPrice - ($type === 'regular' ? $discount : $commission));

                if ($chargedAmount <= 0) {
                    return ['ok' => false, 'message' => 'অফারের মূল্য সঠিক নয়।'];
                }

                $userRow = DB::table('users')->where('id', $userId)->lockForUpdate()->first();
                if (!$userRow) {
                    return ['ok' => false, 'message' => 'ইউজার অ্যাকাউন্ট পাওয়া যায়নি।'];
                }

                $walletType = 'main';
                $walletCol = 'balance';
                if ($type === 'drive' && property_exists($userRow, 'drive_balance')) {
                    $walletType = 'drive';
                    $walletCol = 'drive_balance';
                }

                $balanceBefore = (float) ($userRow->{$walletCol} ?? 0);
                if ($balanceBefore < $chargedAmount) {
                    $label = $walletType === 'drive' ? 'Drive Balance' : 'Main Balance';
                    return [
                        'ok'      => false,
                        'message' => "পর্যাপ্ত {$label} নেই! প্রয়োজন: ৳" . number_format($chargedAmount, 2),
                    ];
                }

                $recentDup = DB::table('offer_orders')
                    ->where('user_id', $userId)
                    ->where('offer_type', $type)
                    ->where('offer_id', $packageId)
                    ->where('phone', $normalizedNumber)
                    ->where('created_at', '>=', now()->subSeconds(30))
                    ->exists();

                if ($recentDup) {
                    return ['ok' => false, 'message' => 'এই নম্বরে একই অফার রিকোয়েস্ট কিছুক্ষণ আগেই পাঠানো হয়েছে।'];
                }

                $balanceAfter = round($balanceBefore - $chargedAmount, 2);
                DB::table('users')
                    ->where('id', $userId)
                    ->update([
                        $walletCol   => $balanceAfter,
                        'updated_at' => now(),
                    ]);

                $resolvedOpId = $operatorId ?? ($pkgArr['operator_id'] ?? null);
                $resolvedOpName = trim((string) ($operatorCode ?? ''));
                if ($resolvedOpId && Schema::hasTable('operators')) {
                    $op = DB::table('operators')->where('id', $resolvedOpId)->first();
                    if ($op) {
                        $resolvedOpName = trim((string) ($op->name ?? $op->code ?? $resolvedOpName));
                    }
                }
                if ($resolvedOpName === '') {
                    $resolvedOpName = 'BD';
                }

                $now = now();
                $orderNumber = 'ORD-' . strtoupper($type === 'regular' ? 'REG' : 'DRV') . '-' . $now->format('ymdHis') . '-' . strtoupper(Str::random(4));
                $benefit = $commission > 0 ? $commission : $discount;

                $orderId = (int) DB::table('offer_orders')->insertGetId([
                    'order_number'  => $orderNumber,
                    'user_id'       => $userId,
                    'admin_id'      => null,
                    'offer_type'    => $type,
                    'order_source'  => 'user',
                    'offer_id'      => $packageId,
                    'operator_name' => $resolvedOpName,
                    'phone'         => $normalizedNumber,
                    'package_name'  => (string) ($pkgArr['title'] ?? $pkgArr['name'] ?? 'Offer Pack'),
                    'amount'        => $chargedAmount,
                    'commission'    => $benefit,
                    'wallet_type'   => $walletType,
                    'admin_note'    => $notifyAdmin ? 'notify_admin:1' : 'notify_admin:0',
                    'admin_reason'  => null,
                    'status'        => 'pending',
                    'failure_reason'=> null,
                    'reference_id'  => null,
                    'created_at'    => $now,
                    'updated_at'    => $now,
                ]);

                return [
                    'ok'            => true,
                    'message'       => ($type === 'regular' ? 'রেগুলার অফার' : 'ড্রাইভ অফার') . ' রিকোয়েস্ট সফলভাবে জমা হয়েছে।',
                    'request_id'    => $orderId,
                    'order_number'  => $orderNumber,
                    'operator_code' => strtoupper($resolvedOpName),
                ];
            }, 3);
        } catch (\Throwable $e) {
            Log::error('OfferRequestService::submitRequest failed', [
                'type'       => $type,
                'user_id'    => $userId,
                'package_id' => $packageId,
                'error'      => $e->getMessage(),
            ]);

            return ['ok' => false, 'message' => 'রিকোয়েস্ট প্রসেস করতে সমস্যা হয়েছে।'];
        }
    }

    private function normalizeBdNumber(string $raw): string
    {
        $digits = preg_replace('/[^0-9]/', '', $raw) ?? '';
        if (str_starts_with($digits, '8801') && strlen($digits) >= 13) {
            $digits = substr($digits, 2);
        }
        return strlen($digits) > 11 ? substr($digits, -11) : $digits;
    }
}
