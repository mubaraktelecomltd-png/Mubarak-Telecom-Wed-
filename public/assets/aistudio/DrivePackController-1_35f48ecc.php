<?php

namespace App\Http\Controllers\User;

use App\Http\Controllers\Controller;
use App\Services\FcmPushService;
use App\Services\NotificationService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Throwable;

class DrivePackController extends Controller
{
    private const ACTIVE_STATUSES = ['active', 'enabled', '1', 'approved', 'live'];
    private const ORDER_TABLES = ['offer_orders', 'drive_orders', 'recharge_orders', 'orders'];
    private const DRIVE_BALANCE_COLUMNS = ['drive_balance', 'drive_wallet', 'drive'];
    private const SELL_PRICE_KEYS = [
        'offer_price', 'reseller_price', 'dealer_price', 'sell_price',
        'buy_price', 'price', 'amount', 'purchase_price', 'cost_price',
    ];
    private const DUPLICATE_GUARD_SECONDS = 12;
    private const MAX_PIN_ATTEMPTS = 5;
    private const PIN_DECAY_SECONDS = 60;

    /** @var array<string, bool> */
    private array $tableExistsCache = [];

    /** @var array<string, array<int, string>> */
    private array $columnCache = [];

    public function index(Request $request)
    {
        $selectedOperator = $this->normalizeOperatorCode((string) $request->query('operator', ''));
        $search = trim((string) $request->query('q', ''));
        $user = Auth::user();

        $operators = $this->fetchOperatorsWithCounts();
        $offers = $selectedOperator !== ''
            ? $this->fetchDriveOffers($selectedOperator, $search, $operators)
            : [];

        $categoryCounts = ['all' => count($offers), 'minutes' => 0, 'internet' => 0, 'bundles' => 0];
        foreach ($offers as $offer) {
            $key = $offer['category_key'] ?? 'bundles';
            if (isset($categoryCounts[$key])) {
                $categoryCounts[$key]++;
            }
        }

        return view('user.drive.index', [
            'operators'        => $operators,
            'selectedOperator' => $selectedOperator,
            'offers'           => $offers,
            'categoryCounts'   => $categoryCounts,
            'search'           => $search,
            'driveBalance'     => $this->resolveDriveBalance($user),
            'mainBalance'      => $this->resolveMainBalance($user),
            'user'             => $user,
        ]);
    }

    public function store(Request $request, NotificationService $notificationService)
    {
        // Normalize Bengali digits and +88/88 prefixes before validation
        $request->merge([
            'number' => $this->normalizeMobileNumber((string) $request->input('number', '')),
            'pin'    => $this->normalizeDigits((string) $request->input('pin', '')),
        ]);

        $data = $request->validate([
            'offer_id' => ['required', 'integer', 'min:1'],
            'number'   => ['required', 'regex:/^01[3-9][0-9]{8}$/'],
            'pin'      => ['required', 'string', 'min:4', 'max:8'],
        ], [
            'offer_id.required' => 'অনুগ্রহ করে একটি ড্রাইভ প্যাক নির্বাচন করুন।',
            'number.required'   => 'মোবাইল নম্বর লিখুন।',
            'number.regex'      => 'সঠিক ১১ সংখ্যার বাংলাদেশি মোবাইল নম্বর লিখুন।',
            'pin.required'      => 'আপনার সিকিউরিটি PIN লিখুন।',
            'pin.min'           => 'সিকিউরিটি PIN কমপক্ষে ৪ অক্ষরের হতে হবে।',
            'pin.max'           => 'সিকিউরিটি PIN সর্বোচ্চ ৮ অক্ষরের হতে পারবে।',
        ]);

        $user = Auth::user();
        if (!$user) {
            $loginRoute = Route::has('user.login') ? 'user.login' : 'login';
            return $this->failResponse($request, 'অনুগ্রহ করে আগে লগইন করুন।', 401, route($loginRoute));
        }

        $userId = (int) $user->id;
        $pinLimiterKey = 'drive-pin-attempts:' . $userId;

        if (RateLimiter::tooManyAttempts($pinLimiterKey, self::MAX_PIN_ATTEMPTS)) {
            $seconds = RateLimiter::availableIn($pinLimiterKey);
            return $this->failResponse(
                $request,
                "একাধিকবার ভুল PIN দিয়েছেন। অনুগ্রহ করে {$seconds} সেকেন্ড পর আবার চেষ্টা করুন।",
                429
            );
        }

        if (!$this->hasTable('drive_packages')) {
            return $this->failResponse($request, 'ড্রাইভ প্যাকের তথ্য পাওয়া যাচ্ছে না।', 503);
        }

        $offer = DB::table('drive_packages')->where('id', (int) $data['offer_id'])->first();
        if (!$offer) {
            return $this->failResponse($request, 'নির্বাচিত ড্রাইভ প্যাকটি পাওয়া যায়নি।', 404);
        }

        if (!$this->isRecordActive($offer)) {
            return $this->failResponse($request, 'এই ড্রাইভ প্যাকটি বর্তমানে চালু নেই।', 422);
        }

        if (isset($offer->operator_id) && $this->hasTable('operators')) {
            $operatorRow = DB::table('operators')->where('id', (int) $offer->operator_id)->first();
            if (!$operatorRow || !$this->isRecordActive($operatorRow)) {
                return $this->failResponse($request, 'এই অফারের অপারেটর বর্তমানে চালু নেই।', 422);
            }
        }

        if (!$this->verifyUserPin($user, (string) $data['pin'])) {
            RateLimiter::hit($pinLimiterKey, self::PIN_DECAY_SECONDS);
            return $this->failResponse($request, 'আপনার সিকিউরিটি PIN সঠিক নয় অথবা PIN সেট করা নেই।', 422);
        }

        RateLimiter::clear($pinLimiterKey);

        $offerData = (array) $offer;
        $sellPrice = $this->resolveOfferSellPrice($offerData);
        if ($sellPrice <= 0) {
            Log::warning('Drive order rejected: missing/invalid sell price.', [
                'offer_id' => (int) $data['offer_id'],
            ]);
            return $this->failResponse(
                $request,
                'এই ড্রাইভ প্যাকের মূল্য সঠিকভাবে সেট করা নেই। অ্যাডমিনের সঙ্গে যোগাযোগ করুন।',
                422
            );
        }

        $orderTable = $this->resolveOrderTable();
        if (!$orderTable) {
            Log::error('Drive order rejected: no compatible order table found.');
            return $this->failResponse(
                $request,
                'অর্ডার সংরক্ষণের উপযুক্ত টেবিল পাওয়া যায়নি। অ্যাডমিনের সঙ্গে যোগাযোগ করুন।',
                500
            );
        }

        $regularPrice = $this->resolveOfferRegularPrice($offerData, $sellPrice);
        $costPrice = $this->resolveOfferCostPrice($offerData, $sellPrice);
        $discount = max(0.0, round($regularPrice - $sellPrice, 2));
        $commission = $this->numericValue($offerData, ['commission', 'cashback', 'discount']);
        $title = $this->firstNonEmpty($offerData, ['title', 'name', 'package_name', 'offer_name'], 'Drive Pack');
        $operatorInfo = $this->resolveOfferOperatorInfo($offerData);
        $number = (string) $data['number'];
        $offerId = (int) ($offerData['id'] ?? 0);
        $orderRef = 'DRV-' . now()->format('YmdHis') . '-' . strtoupper(Str::random(4));

        try {
            $result = DB::transaction(function () use (
                $userId,
                $orderTable,
                $offerId,
                $number,
                $title,
                $operatorInfo,
                $regularPrice,
                $sellPrice,
                $costPrice,
                $discount,
                $commission,
                $orderRef
            ) {
                if ($this->hasRecentDuplicatePendingOrder($orderTable, $userId, $offerId, $number)) {
                    throw ValidationException::withMessages([
                        'order' => 'একই নম্বরে এই প্যাকের একটি অর্ডার ইতিমধ্যেই পেন্ডিং রয়েছে। অনুগ্রহ করে কিছুক্ষণ অপেক্ষা করুন।',
                    ]);
                }

                $balanceBefore = $this->deductDriveBalance($userId, $sellPrice);
                $balanceAfter = round($balanceBefore - $sellPrice, 2);

                $orderId = $this->createDriveOrder(
                    table: $orderTable,
                    userId: $userId,
                    number: $number,
                    offerId: $offerId,
                    title: $title,
                    operatorId: $operatorInfo['id'],
                    operatorCode: $operatorInfo['code'],
                    operatorName: $operatorInfo['name'],
                    regularPrice: $regularPrice,
                    sellPrice: $sellPrice,
                    costPrice: $costPrice,
                    discount: $discount,
                    commission: $commission,
                    balanceBefore: $balanceBefore,
                    balanceAfter: $balanceAfter,
                    orderRef: $orderRef
                );

                $this->createWalletTransaction(
                    userId: $userId,
                    amount: $sellPrice,
                    balanceBefore: $balanceBefore,
                    balanceAfter: $balanceAfter,
                    operator: $operatorInfo['code'],
                    title: $title,
                    number: $number,
                    orderId: $orderId,
                    orderRef: $orderRef
                );

                return [
                    'order_id'      => $orderId,
                    'order_ref'     => $orderRef,
                    'balance_after' => $balanceAfter,
                ];
            }, 3);
        } catch (ValidationException $e) {
            throw $e;
        } catch (Throwable $e) {
            Log::error('Drive pack order transaction failed.', [
                'user_id'     => $userId,
                'offer_id'    => $offerId,
                'order_table' => $orderTable,
                'message'     => $e->getMessage(),
            ]);
            return $this->failResponse(
                $request,
                'অর্ডারটি সম্পন্ন করা যায়নি। আপনার ব্যালেন্স কাটা হয়নি। আবার চেষ্টা করুন।',
                500
            );
        }

        $this->sendOrderNotifications(
            $notificationService,
            $user,
            $number,
            $title,
            $operatorInfo['name'] ?: $operatorInfo['code'],
            $sellPrice,
            $offerId,
            (int) $result['order_id'],
            (string) $result['order_ref']
        );

        $successMessage = "{$number} নম্বরে '{$title}' ড্রাইভ প্যাকের অর্ডার পেন্ডিং হিসেবে গ্রহণ করা হয়েছে। "
            . 'ড্রাইভ ব্যালেন্স থেকে ৳' . number_format($sellPrice, 2)
            . ' কাটা হয়েছে। অর্ডার ID: #' . $result['order_id'];

        if ($request->expectsJson()) {
            return response()->json([
                'success'       => true,
                'message'       => $successMessage,
                'order_id'      => (int) $result['order_id'],
                'order_ref'     => (string) $result['order_ref'],
                'balance_after' => (float) $result['balance_after'],
            ], 201);
        }

        return redirect()
            ->route('user.drive-pack', ['operator' => $operatorInfo['code']])
            ->with('success', $successMessage);
    }

    /**
     * Backward-compatible static helper routed strictly through NotificationService.
     */
    public static function notifyUserOrderStatus(
        NotificationService|FcmPushService|null $pushService,
        int $userId,
        int $orderId,
        string $status,
        string $number,
        string $title,
        float $amount = 0.0,
        bool $refunded = false,
        ?string $note = null
    ): void {
        if ($userId <= 0) {
            return;
        }

        $normalized = strtolower(trim($status));
        $isSuccess = in_array($normalized, ['success', 'successful', 'completed', 'approved', 'done'], true);
        $isCancelled = in_array($normalized, ['cancelled', 'canceled', 'rejected', 'failed', 'refunded'], true);

        if (!$isSuccess && !$isCancelled) {
            return;
        }

        $safeTitle = trim($title) !== '' ? trim($title) : 'Drive Pack';
        $safeNumber = trim($number);
        $noteSuffix = ($note !== null && trim($note) !== '') ? ' নোট: ' . trim($note) : '';

        if ($isSuccess) {
            $pushTitle = 'ড্রাইভ প্যাক অর্ডার সফল হয়েছে';
            $pushBody = "{$safeNumber} নম্বরে '{$safeTitle}' (অর্ডার #{$orderId}) সফলভাবে সম্পন্ন হয়েছে।" . $noteSuffix;
            $eventType = 'order_completed';
            $finalStatus = 'completed';
        } else {
            $refundText = $refunded && $amount > 0
                ? ' ৳' . number_format($amount, 2) . ' আপনার ড্রাইভ ব্যালেন্সে রিফান্ড করা হয়েছে।'
                : '';
            $pushTitle = 'ড্রাইভ প্যাক অর্ডার বাতিল হয়েছে';
            $pushBody = "{$safeNumber} নম্বরে '{$safeTitle}' (অর্ডার #{$orderId}) বাতিল করা হয়েছে।{$refundText}" . $noteSuffix;
            $eventType = 'order_cancelled';
            $finalStatus = 'cancelled';
        }

        try {
            $service = $pushService instanceof NotificationService
                ? $pushService
                : app(NotificationService::class);

            $service->notifyUser($userId, $pushTitle, $pushBody, [
                'type'       => 'drive_order_status',
                'offer_type' => 'drive',
                'event_type' => $eventType,
                'status'     => $finalStatus,
                'order_id'   => (string) $orderId,
                'amount'     => (string) round($amount, 2),
                'url'        => '/user/history',
            ]);
        } catch (Throwable $e) {
            Log::error('Drive order status push failed.', [
                'user_id'  => $userId,
                'order_id' => $orderId,
                'status'   => $normalized,
                'message'  => $e->getMessage(),
            ]);
        }
    }

    private function failResponse(Request $request, string $message, int $status = 422, ?string $redirectUrl = null)
    {
        if ($request->expectsJson()) {
            return response()->json(['success' => false, 'message' => $message], $status);
        }
        return ($redirectUrl ? redirect()->to($redirectUrl) : back())->with('error', $message)->withInput();
    }

    private function normalizeDigits(string $value): string
    {
        return str_replace(
            ['০', '১', '২', '৩', '৪', '৫', '৬', '৭', '৮', '৯'],
            ['0', '1', '2', '3', '4', '5', '6', '7', '8', '9'],
            trim($value)
        );
    }

    private function normalizeMobileNumber(string $raw): string
    {
        $digits = preg_replace('/\D+/', '', $this->normalizeDigits($raw)) ?? '';
        if (str_starts_with($digits, '8801') && strlen($digits) === 13) {
            return substr($digits, 2);
        }
        if (str_starts_with($digits, '1') && strlen($digits) === 10) {
            return '0' . $digits;
        }
        return $digits;
    }

    private function verifyUserPin($user, string $submittedPin): bool
    {
        $submittedPin = trim($submittedPin);
        if ($submittedPin === '') {
            return false;
        }

        $candidates = [
            trim((string) ($user->pin_hash ?? '')),
            trim((string) ($user->pin ?? '')),
            trim((string) ($user->security_pin_hash ?? '')),
            trim((string) ($user->pin_plain ?? '')),
            trim((string) ($user->security_pin ?? '')),
        ];

        // Fallback raw DB lookup in case Eloquent model hides pin columns
        if (empty(array_filter($candidates)) && $this->hasTable('users')) {
            $cols = array_values(array_intersect(
                ['pin_hash', 'pin', 'security_pin_hash', 'pin_plain', 'security_pin'],
                $this->getColumns('users')
            ));
            if (!empty($cols)) {
                $rawRow = (array) (DB::table('users')->where('id', (int) $user->id)->first($cols) ?? []);
                foreach ($cols as $col) {
                    $candidates[] = trim((string) ($rawRow[$col] ?? ''));
                }
            }
        }

        foreach (array_unique(array_filter($candidates)) as $stored) {
            if ($this->looksLikeHash($stored)) {
                try {
                    if (Hash::check($submittedPin, $stored)) {
                        return true;
                    }
                } catch (Throwable $e) {
                    Log::error('Drive PIN hash check failed.', [
                        'user_id' => $user->id ?? null,
                        'message' => $e->getMessage(),
                    ]);
                }
            } elseif (hash_equals($stored, $submittedPin)) {
                return true;
            }
        }

        return false;
    }

    private function looksLikeHash(string $value): bool
    {
        return $value !== '' && !empty(password_get_info($value)['algo']);
    }

    private function resolveOfferSellPrice(array $offer): float
    {
        return $this->firstPositiveFloat($offer, self::SELL_PRICE_KEYS, 0.0);
    }

    private function resolveOfferRegularPrice(array $offer, float $fallback): float
    {
        return $this->firstPositiveFloat(
            $offer,
            ['regular_price', 'mrp', 'face_value', 'price', 'amount', 'offer_price'],
            $fallback
        );
    }

    private function resolveOfferCostPrice(array $offer, float $fallback): float
    {
        return $this->firstPositiveFloat(
            $offer,
            ['cost_price', 'purchase_price', 'admin_cost', 'buy_price'],
            $fallback
        );
    }

    private function firstPositiveFloat(array $data, array $keys, float $fallback): float
    {
        foreach ($keys as $key) {
            if (isset($data[$key]) && $data[$key] !== '' && is_numeric($data[$key])) {
                $value = (float) $data[$key];
                if (is_finite($value) && $value > 0) {
                    return round($value, 2);
                }
            }
        }
        return round($fallback, 2);
    }

    private function isRecordActive($record): bool
    {
        $row = (array) $record;

        if (array_key_exists('is_active', $row) && $row['is_active'] !== null) {
            if (!filter_var($row['is_active'], FILTER_VALIDATE_BOOLEAN)) {
                return false;
            }
        }

        if (array_key_exists('status', $row) && $row['status'] !== null) {
            $status = strtolower(trim((string) $row['status']));
            if ($status !== '' && !in_array($status, self::ACTIVE_STATUSES, true)) {
                return false;
            }
        }

        return true;
    }

    private function deductDriveBalance(int $userId, float $amount): float
    {
        $amount = round($amount, 2);
        if ($amount <= 0) {
            throw new RuntimeException('Invalid drive pack amount.');
        }

        if ($this->hasTable('users') && $this->hasColumn('users', 'drive_balance')) {
            return $this->lockAndDeductColumn('users', 'id', $userId, 'drive_balance', $amount);
        }

        if ($this->hasTable('wallets') && $this->hasColumn('wallets', 'user_id')) {
            foreach (self::DRIVE_BALANCE_COLUMNS as $column) {
                if ($this->hasColumn('wallets', $column)) {
                    return $this->lockAndDeductColumn('wallets', 'user_id', $userId, $column, $amount);
                }
            }
        }

        throw new RuntimeException('Drive balance column not found on users or wallets table.');
    }

    private function lockAndDeductColumn(string $table, string $keyCol, int $keyId, string $col, float $amount): float
    {
        $row = DB::table($table)->where($keyCol, $keyId)->lockForUpdate()->first([$col]);
        $current = (float) ($row->{$col} ?? 0);

        if (!$row || $current < $amount) {
            throw ValidationException::withMessages([
                'balance' => 'আপনার ড্রাইভ ব্যালেন্স পর্যাপ্ত নয়। প্রয়োজন ৳' . number_format($amount, 2) . '।',
            ]);
        }

        $newBalance = round($current - $amount, 2);
        $updated = DB::table($table)
            ->where($keyCol, $keyId)
            ->where($col, '>=', $amount)
            ->update([$col => $newBalance]);

        if ($updated !== 1) {
            throw new RuntimeException("Failed deducting {$col} on {$table}.");
        }

        return $current;
    }

    private function resolveDriveBalance($user): float
    {
        if (!$user) {
            return 0.0;
        }
        if ($this->hasTable('users') && $this->hasColumn('users', 'drive_balance')) {
            return (float) (DB::table('users')->where('id', $user->id)->value('drive_balance') ?? 0);
        }
        if ($this->hasTable('wallets') && $this->hasColumn('wallets', 'user_id')) {
            foreach (self::DRIVE_BALANCE_COLUMNS as $column) {
                if ($this->hasColumn('wallets', $column)) {
                    return (float) (DB::table('wallets')->where('user_id', $user->id)->value($column) ?? 0);
                }
            }
        }
        return 0.0;
    }

    private function resolveMainBalance($user): float
    {
        if (!$user) {
            return 0.0;
        }
        if (isset($user->balance)) {
            return (float) $user->balance;
        }
        if ($this->hasTable('users') && $this->hasColumn('users', 'balance')) {
            return (float) (DB::table('users')->where('id', $user->id)->value('balance') ?? 0);
        }
        return 0.0;
    }

    private function hasRecentDuplicatePendingOrder(string $table, int $userId, int $offerId, string $number): bool
    {
        if (!$this->hasColumn($table, 'created_at') || !$this->hasColumn($table, 'status')) {
            return false;
        }

        $query = DB::table($table)
            ->where('user_id', $userId)
            ->where('status', 'pending')
            ->where('created_at', '>=', now()->subSeconds(self::DUPLICATE_GUARD_SECONDS));

        if ($typeCol = $this->firstExistingColumn($table, ['offer_type', 'service_type', 'type'])) {
            $query->where($typeCol, 'drive');
        }
        if ($phoneCol = $this->firstExistingColumn($table, ['phone', 'number', 'mobile'])) {
            $query->where($phoneCol, $number);
        }
        if ($offerCol = $this->firstExistingColumn($table, ['offer_id', 'package_id', 'drive_package_id'])) {
            $query->where($offerCol, $offerId);
        }

        return $query->exists();
    }

    private function createDriveOrder(
        string $table,
        int $userId,
        string $number,
        int $offerId,
        string $title,
        ?int $operatorId,
        string $operatorCode,
        string $operatorName,
        float $regularPrice,
        float $sellPrice,
        float $costPrice,
        float $discount,
        float $commission,
        float $balanceBefore,
        float $balanceAfter,
        string $orderRef
    ): int {
        $columns = $this->getColumns($table);
        $row = [];

        $this->setAllAvailable($row, $columns, ['user_id'], $userId);
        $this->setAllAvailable($row, $columns, ['phone', 'number', 'mobile'], $number);
        $this->setAllAvailable($row, $columns, ['offer_id', 'package_id', 'drive_package_id'], $offerId);

        if ($operatorId !== null && $operatorId > 0) {
            $this->setAllAvailable($row, $columns, ['operator_id'], $operatorId);
        }
        $this->setAllAvailable($row, $columns, ['operator_name'], $operatorName ?: $operatorCode);
        $this->setAllAvailable($row, $columns, ['operator_code', 'operator'], $operatorCode);

        $this->setAllAvailable($row, $columns, ['package_name', 'offer_name', 'title'], $title);
        $this->setAllAvailable($row, $columns, ['description'], $title);

        $this->setAllAvailable($row, $columns, ['regular_price'], $regularPrice);
        $this->setAllAvailable($row, $columns, ['offer_price', 'sell_price', 'buy_price', 'amount', 'price'], $sellPrice);
        $this->setAllAvailable($row, $columns, ['cost_price', 'purchase_price'], $costPrice);
        $this->setAllAvailable($row, $columns, ['discount'], $discount);
        $this->setAllAvailable($row, $columns, ['commission', 'cashback'], $commission);

        $this->setAllAvailable($row, $columns, ['balance_before', 'before_balance'], $balanceBefore);
        $this->setAllAvailable($row, $columns, ['balance_after', 'after_balance'], $balanceAfter);

        $this->setAllAvailable($row, $columns, ['balance_type', 'wallet_type'], 'drive');
        $this->setAllAvailable($row, $columns, ['offer_type', 'type', 'service_type'], 'drive');
        $this->setAllAvailable($row, $columns, ['order_source', 'source'], 'user');
        $this->setAllAvailable($row, $columns, ['order_no', 'order_code', 'trx_id', 'reference'], $orderRef);

        $this->setAllAvailable($row, $columns, ['admin_note', 'failure_reason'], null);
        $this->setAllAvailable($row, $columns, ['status'], 'pending');
        $this->setAllAvailable($row, $columns, ['created_at', 'updated_at'], now());

        if (!isset($row['user_id'])) {
            throw new RuntimeException("The {$table} table has no user_id column.");
        }
        if (!isset($row['phone']) && !isset($row['number']) && !isset($row['mobile'])) {
            throw new RuntimeException("The {$table} table has no phone/number/mobile column.");
        }

        return (int) DB::table($table)->insertGetId($row);
    }

    private function createWalletTransaction(
        int $userId,
        float $amount,
        float $balanceBefore,
        float $balanceAfter,
        string $operator,
        string $title,
        string $number,
        int $orderId,
        string $orderRef
    ): void {
        if (!$this->hasTable('wallet_transactions')) {
            return;
        }

        try {
            $columns = $this->getColumns('wallet_transactions');
            $row = [];

            $this->setAllAvailable($row, $columns, ['user_id'], $userId);
            $this->setAllAvailable($row, $columns, ['amount'], $amount);
            $this->setAllAvailable($row, $columns, ['balance_before', 'before_balance'], $balanceBefore);
            $this->setAllAvailable($row, $columns, ['balance_after', 'after_balance'], $balanceAfter);
            $this->setAllAvailable($row, $columns, ['type', 'transaction_type', 'direction'], 'debit');
            $this->setAllAvailable($row, $columns, ['wallet_type', 'balance_type'], 'drive');
            $this->setAllAvailable($row, $columns, ['description', 'details', 'note'], "Drive Pack #{$orderId} ({$operator}) - {$title} to {$number}");
            $this->setAllAvailable($row, $columns, ['reference_id', 'order_id'], $orderId);
            $this->setAllAvailable($row, $columns, ['trx_id', 'reference', 'reference_code'], $orderRef);
            $this->setAllAvailable($row, $columns, ['status'], 'completed');
            $this->setAllAvailable($row, $columns, ['created_at', 'updated_at'], now());

            if (!isset($row['user_id']) || !isset($row['amount'])) {
                return;
            }

            DB::table('wallet_transactions')->insert($row);
        } catch (Throwable $e) {
            Log::warning('Drive wallet_transactions insert skipped.', [
                'user_id'  => $userId,
                'order_id' => $orderId,
                'message'  => $e->getMessage(),
            ]);
        }
    }

    private function resolveOrderTable(): ?string
    {
        foreach (self::ORDER_TABLES as $table) {
            if (
                $this->hasTable($table)
                && $this->hasColumn($table, 'user_id')
                && $this->firstExistingColumn($table, ['phone', 'number', 'mobile']) !== null
            ) {
                return $table;
            }
        }
        return null;
    }

    /** @return array{id: ?int, code: string, name: string} */
    private function resolveOfferOperatorInfo(array $offerData): array
    {
        $operatorId = isset($offerData['operator_id']) && is_numeric($offerData['operator_id'])
            ? (int) $offerData['operator_id']
            : null;
        $rawOperator = $this->firstNonEmpty($offerData, ['operator_name', 'operator_code', 'operator'], '');

        if ($operatorId && $this->hasTable('operators')) {
            try {
                $op = DB::table('operators')->where('id', $operatorId)->first();
                if ($op) {
                    $opArr = (array) $op;
                    $name = $this->firstNonEmpty($opArr, ['name', 'title'], $rawOperator ?: 'DRIVE');
                    $code = $this->normalizeOperatorCode($this->firstNonEmpty($opArr, ['code', 'short_code', 'short_name', 'name'], $name));
                    return [
                        'id'   => $operatorId,
                        'code' => $code ?: 'DRIVE',
                        'name' => $name,
                    ];
                }
            } catch (Throwable $e) {
                Log::warning('Failed resolving operator by ID.', ['operator_id' => $operatorId, 'message' => $e->getMessage()]);
            }
        }

        $code = $this->normalizeOperatorCode($rawOperator ?: 'DRIVE');
        return [
            'id'   => $operatorId,
            'code' => $code ?: 'DRIVE',
            'name' => $rawOperator ?: ($code ?: 'DRIVE'),
        ];
    }

    private function fetchOperatorsWithCounts(): array
    {
        $defaults = [
            ['id' => null, 'code' => 'GP', 'name' => 'Grameenphone', 'logo' => null, 'count' => 0],
            ['id' => null, 'code' => 'AT', 'name' => 'Airtel', 'logo' => null, 'count' => 0],
            ['id' => null, 'code' => 'RB', 'name' => 'Robi', 'logo' => null, 'count' => 0],
            ['id' => null, 'code' => 'BL', 'name' => 'Banglalink', 'logo' => null, 'count' => 0],
            ['id' => null, 'code' => 'TT', 'name' => 'Teletalk', 'logo' => null, 'count' => 0],
        ];
        $map = [];
        $idToCode = [];

        foreach ($defaults as $item) {
            $map[$item['code']] = $item;
        }

        try {
            if ($this->hasTable('operators')) {
                $opQuery = DB::table('operators');
                if ($this->hasColumn('operators', 'sort_order')) {
                    $opQuery->orderBy('sort_order');
                } elseif ($this->hasColumn('operators', 'id')) {
                    $opQuery->orderBy('id');
                }

                foreach ($opQuery->get() as $operator) {
                    $data = (array) $operator;
                    if (!$this->isRecordActive($data)) {
                        continue;
                    }
                    $code = $this->normalizeOperatorCode((string) ($data['code'] ?? $data['short_code'] ?? $data['short_name'] ?? $data['name'] ?? ''));
                    if ($code === '') {
                        continue;
                    }

                    $id = isset($data['id']) && is_numeric($data['id']) ? (int) $data['id'] : null;
                    $name = $this->firstNonEmpty($data, ['name', 'title'], $map[$code]['name'] ?? $code);
                    $rawLogo = $this->firstNonEmpty($data, ['logo_path', 'logo', 'logo_url', 'icon', 'icon_url', 'image'], '');
                    $logo = $this->resolveAssetUrl($rawLogo);

                    if (!isset($map[$code])) {
                        $map[$code] = [
                            'id'    => $id,
                            'code'  => $code,
                            'name'  => $name,
                            'logo'  => $logo,
                            'count' => 0,
                        ];
                    } else {
                        $map[$code]['id'] = $id ?? $map[$code]['id'];
                        $map[$code]['name'] = $name ?: $map[$code]['name'];
                        $map[$code]['logo'] = $logo ?? $map[$code]['logo'];
                    }

                    if ($id !== null) {
                        $idToCode[$id] = $code;
                    }
                }
            }

            if ($this->hasTable('drive_packages')) {
                foreach (DB::table('drive_packages')->get() as $offer) {
                    if (!$this->isRecordActive($offer)) {
                        continue;
                    }
                    $data = (array) $offer;
                    $code = '';

                    if (isset($data['operator_id']) && is_numeric($data['operator_id'])) {
                        $code = $idToCode[(int) $data['operator_id']] ?? '';
                    }
                    if ($code === '') {
                        $code = $this->normalizeOperatorCode((string) ($data['operator_name'] ?? $data['operator_code'] ?? $data['operator'] ?? ''));
                    }
                    if ($code !== '' && isset($map[$code])) {
                        $map[$code]['count']++;
                    }
                }
            }
        } catch (Throwable $e) {
            Log::warning('Drive operator list query failed.', ['message' => $e->getMessage()]);
        }

        return array_values($map);
    }

    private function fetchDriveOffers(string $operator, string $search = '', array $operators = []): array
    {
        if (!$this->hasTable('drive_packages')) {
            return [];
        }

        $targetOperator = strtoupper(trim($operator));
        $normalizedTarget = $this->normalizeOperatorCode($targetOperator);
        $targetOperatorIds = [];
        $logoById = [];
        $logoByCode = [];
        $nameById = [];

        foreach ($operators as $op) {
            $opCode = strtoupper((string) ($op['code'] ?? ''));
            $opId = isset($op['id']) && is_numeric($op['id']) ? (int) $op['id'] : null;
            if ($opId !== null) {
                $logoById[$opId] = $op['logo'] ?? null;
                $nameById[$opId] = (string) ($op['name'] ?? $opCode);
            }
            if ($opCode !== '') {
                $logoByCode[$opCode] = $op['logo'] ?? null;
            }
            if (
                $opId !== null
                && (
                    $opCode === $targetOperator
                    || $opCode === $normalizedTarget
                    || (string) $opId === $targetOperator
                    || strtoupper((string) ($op['name'] ?? '')) === $targetOperator
                )
            ) {
                $targetOperatorIds[] = $opId;
            }
        }

        try {
            $query = DB::table('drive_packages');
            if ($this->hasColumn('drive_packages', 'sort_order')) {
                $query->orderBy('sort_order');
            }

            $offers = [];
            $searchLower = $search !== '' ? mb_strtolower($search, 'UTF-8') : '';

            foreach ($query->get() as $offer) {
                if (!$this->isRecordActive($offer)) {
                    continue;
                }

                $data = (array) $offer;
                $offerOpId = isset($data['operator_id']) && is_numeric($data['operator_id']) ? (int) $data['operator_id'] : null;
                $rawOperator = $this->firstNonEmpty($data, ['operator_name', 'operator_code', 'operator'], '');
                $offerCode = $this->normalizeOperatorCode($rawOperator);

                $matchesOperator = $offerOpId !== null
                    ? (!empty($targetOperatorIds) && in_array($offerOpId, $targetOperatorIds, true))
                    : ($offerCode !== '' && ($offerCode === $normalizedTarget || strtoupper($rawOperator) === $targetOperator));

                if (!$matchesOperator) {
                    continue;
                }

                $title = $this->firstNonEmpty($data, ['title', 'name', 'package_name', 'offer_name'], 'Drive Pack');
                $validity = (string) ($data['validity'] ?? $data['duration'] ?? '');
                $description = (string) ($data['description'] ?? $data['details'] ?? '');

                if ($searchLower !== '') {
                    $haystack = mb_strtolower("{$title} {$validity} {$description}", 'UTF-8');
                    if (!str_contains($haystack, $searchLower)) {
                        continue;
                    }
                }

                $buyPrice = $this->resolveOfferSellPrice($data);
                $regularPrice = $this->resolveOfferRegularPrice($data, $buyPrice);
                $resolvedCode = $offerCode ?: ($normalizedTarget ?: 'DRIVE');
                $resolvedName = ($offerOpId !== null && isset($nameById[$offerOpId]))
                    ? $nameById[$offerOpId]
                    : ($rawOperator ?: $resolvedCode);

                $categoryParts = $this->extractCategoryParts($data);
                $categorySource = trim(implode(', ', $categoryParts));
                $categoryKey = $this->normalizeDriveCategory($categorySource, $title, $description);

                $offers[] = [
                    'id'            => (int) ($data['id'] ?? 0),
                    'title'         => $title,
                    'operator_id'   => $offerOpId,
                    'operator_code' => $resolvedCode,
                    'operator_name' => $resolvedName,
                    'operator_logo' => ($offerOpId !== null ? ($logoById[$offerOpId] ?? null) : null) ?? ($logoByCode[$resolvedCode] ?? null),
                    'price'         => $regularPrice,
                    'regular_price' => $regularPrice,
                    'offer_price'   => $buyPrice,
                    'buy_price'     => $buyPrice,
                    'discount'      => max(0.0, round($regularPrice - $buyPrice, 2)),
                    'commission'    => $this->numericValue($data, ['commission', 'cashback', 'discount']),
                    'category'      => ucfirst($categoryKey),
                    'categories'    => $categorySource,
                    'category_key'  => $categoryKey,
                    'validity'      => $validity,
                    'description'   => $description,
                ];
            }

            usort($offers, static fn (array $a, array $b): int => $b['id'] <=> $a['id']);
            return $offers;
        } catch (Throwable $e) {
            Log::warning('Drive offers query failed.', [
                'operator' => $operator,
                'message'  => $e->getMessage(),
            ]);
            return [];
        }
    }

    /** @return array<int, string> */
    private function extractCategoryParts(array $data): array
    {
        $parts = [];
        foreach (['category', 'categories'] as $col) {
            $raw = trim((string) ($data[$col] ?? ''));
            if ($raw === '') {
                continue;
            }
            $decoded = json_decode($raw, true);
            if (json_last_error() === JSON_ERROR_NONE && is_array($decoded)) {
                foreach ($decoded as $item) {
                    $str = trim((string) $item);
                    if ($str !== '') {
                        $parts[] = $str;
                    }
                }
            } else {
                foreach (explode(',', $raw) as $item) {
                    $str = trim($item);
                    if ($str !== '') {
                        $parts[] = $str;
                    }
                }
            }
        }
        return array_values(array_unique($parts));
    }

    private function normalizeDriveCategory(string $category, string $title = '', string $description = ''): string
    {
        $text = mb_strtoupper(trim($category . ' ' . $title . ' ' . $description), 'UTF-8');

        $hasMinutes = str_contains($text, 'MINUTE') || str_contains($text, 'MIN')
            || str_contains($text, 'VOICE') || str_contains($text, 'CALL')
            || str_contains($text, 'TALK') || str_contains($text, 'মিনিট');
        $hasInternet = str_contains($text, 'INTERNET') || str_contains($text, 'DATA')
            || str_contains($text, 'NET') || str_contains($text, 'MB')
            || str_contains($text, 'GB') || str_contains($text, 'ইন্টারনেট')
            || str_contains($text, 'ডেটা') || str_contains($text, 'জিবি');
        $hasBundle = str_contains($text, 'BUNDLE') || str_contains($text, 'COMBO')
            || str_contains($text, 'MIX') || str_contains($text, 'বান্ডেল')
            || str_contains($text, 'কম্বো');

        if ($hasBundle || ($hasMinutes && $hasInternet)) {
            return 'bundles';
        }
        if ($hasMinutes) {
            return 'minutes';
        }
        if ($hasInternet) {
            return 'internet';
        }
        return 'bundles';
    }

    private function hasTable(string $table): bool
    {
        return $this->tableExistsCache[$table] ??= Schema::hasTable($table);
    }

    /** @return array<int, string> */
    private function getColumns(string $table): array
    {
        return $this->columnCache[$table] ??= ($this->hasTable($table) ? Schema::getColumnListing($table) : []);
    }

    private function hasColumn(string $table, string $column): bool
    {
        return in_array($column, $this->getColumns($table), true);
    }

    private function firstExistingColumn(string $table, array $candidates): ?string
    {
        $columns = $this->getColumns($table);
        foreach ($candidates as $candidate) {
            if (in_array($candidate, $columns, true)) {
                return $candidate;
            }
        }
        return null;
    }

    private function setAllAvailable(array &$row, array $columns, array $candidates, $value): void
    {
        foreach ($candidates as $column) {
            if (in_array($column, $columns, true)) {
                $row[$column] = $value;
            }
        }
    }

    private function numericValue(array $data, array $keys): float
    {
        foreach ($keys as $key) {
            if (isset($data[$key]) && $data[$key] !== '' && is_numeric($data[$key])) {
                $value = (float) $data[$key];
                if (is_finite($value)) {
                    return round($value, 2);
                }
            }
        }
        return 0.0;
    }

    private function firstNonEmpty(array $data, array $keys, string $fallback): string
    {
        foreach ($keys as $key) {
            if (isset($data[$key]) && trim((string) $data[$key]) !== '') {
                return trim((string) $data[$key]);
            }
        }
        return $fallback;
    }

    private function normalizeOperatorCode(string $raw): string
    {
        $value = strtoupper(trim($raw));
        return match (true) {
            $value === '' => '',
            in_array($value, ['GP', 'GRAMEENPHONE', 'GRAMEEN', '017', '013'], true) || str_contains($value, 'GRAMEEN') => 'GP',
            in_array($value, ['AT', 'AIRTEL', '016'], true) || str_contains($value, 'AIRTEL') => 'AT',
            in_array($value, ['RB', 'ROBI', '018'], true) || str_contains($value, 'ROBI') => 'RB',
            in_array($value, ['BL', 'BANGLALINK', '019', '014'], true) || str_contains($value, 'BANGLALINK') => 'BL',
            in_array($value, ['TT', 'TELETALK', '015'], true) || str_contains($value, 'TELETALK') => 'TT',
            default => $value,
        };
    }

    private function resolveAssetUrl(string $path): ?string
    {
        $path = trim($path);
        if ($path === '') {
            return null;
        }
        if (filter_var($path, FILTER_VALIDATE_URL)) {
            return $path;
        }
        $clean = ltrim($path, '/');
        if (file_exists(public_path($clean))) {
            return asset($clean);
        }
        if (!str_starts_with($clean, 'storage/') && file_exists(public_path('storage/' . $clean))) {
            return asset('storage/' . $clean);
        }
        return asset($clean);
    }

    /**
     * Unified direct FCM push via NotificationService (User + Admin Web/App).
     * Zero database notification table writes.
     */
    private function sendOrderNotifications(
        NotificationService $notificationService,
        $user,
        string $number,
        string $title,
        string $operator,
        float $price,
        int $offerId,
        int $orderId,
        string $orderRef
    ): void {
        try {
            $notificationService->notifyUser(
                (int) $user->id,
                'ড্রাইভ প্যাক অর্ডার পেন্ডিং আছে',
                "{$number} নম্বরে '{$title}' ({$operator}) — ৳" . number_format($price, 2)
                    . " কেটে অর্ডার #{$orderId} পেন্ডিং রাখা হয়েছে। অ্যাডমিন কনফার্ম করলে নোটিফিকেশন পাবেন।",
                [
                    'type'          => 'drive_order',
                    'offer_type'    => 'drive',
                    'event_type'    => 'order_pending',
                    'status'        => 'pending',
                    'offer_id'      => (string) $offerId,
                    'order_id'      => (string) $orderId,
                    'order_ref'     => $orderRef,
                    'operator_name' => $operator,
                    'price'         => (string) $price,
                    'url'           => '/user/history',
                ]
            );
        } catch (Throwable $e) {
            Log::error('Drive user push failed.', ['message' => $e->getMessage()]);
        }

        try {
            $notificationService->notifyAdminUserRequest('drive', [
                'id'        => $orderId,
                'order_id'  => $orderId,
                'order_ref' => $orderRef,
                'user_id'   => (int) $user->id,
                'user_name' => trim((string) ($user->name ?? 'User')) . ' (' . trim((string) ($user->phone ?? '')) . ')',
                'operator'  => $operator,
                'number'    => $number,
                'amount'    => number_format($price, 2, '.', ''),
                'title'     => $title,
                'url'       => '/admin/pending-requests/drive-offer',
            ]);
        } catch (Throwable $e) {
            Log::error('Drive admin push failed.', ['message' => $e->getMessage()]);
        }
    }
}