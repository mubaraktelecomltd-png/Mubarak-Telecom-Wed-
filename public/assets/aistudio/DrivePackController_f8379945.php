<?php

namespace App\Http\Controllers\User;

use App\Http\Controllers\Controller;
use App\Services\FcmPushService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Throwable;

class DrivePackController extends Controller
{
    private const ACTIVE_STATUSES = ['active', 'enabled', '1', 'approved', 'live'];
    // Shared order table is preferred so drive and regular offers can be managed together.
    private const ORDER_TABLES = ['offer_orders', 'drive_orders', 'recharge_orders', 'orders'];
    private const DRIVE_BALANCE_COLUMNS = ['drive_balance', 'drive_wallet', 'drive'];

    public function index(Request $request)
    {
        $selectedOperator = strtoupper(trim((string) $request->query('operator', '')));
        $search = trim((string) $request->query('q', ''));
        $user = Auth::user();

        return view('user.drive.index', [
            'operators' => $this->fetchOperatorsWithCounts(),
            'selectedOperator' => $selectedOperator,
            'offers' => $selectedOperator !== '' ? $this->fetchDriveOffers($selectedOperator, $search) : [],
            'search' => $search,
            'driveBalance' => $this->resolveDriveBalance($user),
            'mainBalance' => $this->resolveMainBalance($user),
            'user' => $user,
        ]);
    }

    public function store(Request $request, FcmPushService $pushService)
    {
        $data = $request->validate([
            'offer_id' => ['required', 'integer', 'min:1'],
            'number' => ['required', 'regex:/^01[3-9][0-9]{8}$/'],
            'pin' => ['required', 'string', 'min:4', 'max:8'],
        ], [
            'offer_id.required' => 'অনুগ্রহ করে একটি ড্রাইভ প্যাক নির্বাচন করুন।',
            'number.required' => 'মোবাইল নম্বর লিখুন।',
            'number.regex' => 'সঠিক ১১ সংখ্যার বাংলাদেশি মোবাইল নম্বর লিখুন।',
            'pin.required' => 'আপনার সিকিউরিটি PIN লিখুন।',
            'pin.min' => 'সিকিউরিটি PIN কমপক্ষে ৪ অক্ষরের হতে হবে।',
            'pin.max' => 'সিকিউরিটি PIN সর্বোচ্চ ৮ অক্ষরের হতে পারবে।',
        ]);

        $user = Auth::user();
        if (!$user) {
            return redirect()->route('login')->with('error', 'অনুগ্রহ করে আগে লগইন করুন।');
        }

        if (!Schema::hasTable('drive_packages')) {
            return back()->with('error', 'ড্রাইভ প্যাকের তথ্য পাওয়া যাচ্ছে না।')->withInput();
        }

        $offer = DB::table('drive_packages')->where('id', (int) $data['offer_id'])->first();
        if (!$offer) {
            return back()->with('error', 'নির্বাচিত ড্রাইভ প্যাকটি পাওয়া যায়নি।')->withInput();
        }
        if (!$this->isOfferActive($offer)) {
            return back()->with('error', 'এই ড্রাইভ প্যাকটি বর্তমানে চালু নেই।')->withInput();
        }
        if (!$this->verifyUserPin($user, (string) $data['pin'])) {
            return back()->with('error', 'আপনার সিকিউরিটি PIN সঠিক নয় অথবা PIN সেট করা নেই।')->withInput();
        }

        $offerData = (array) $offer;
        $price = $this->resolveOfferBuyPrice($offerData);
        if ($price <= 0) {
            Log::warning('Drive order rejected: missing/invalid buy price.', [
                'offer_id' => (int) $data['offer_id'],
                'columns' => array_keys($offerData),
            ]);
            return back()->with('error', 'এই ড্রাইভ প্যাকের Buy Price সঠিকভাবে সেট করা নেই। অ্যাডমিনের সঙ্গে যোগাযোগ করুন।')->withInput();
        }

        $orderTable = $this->resolveOrderTable();
        if (!$orderTable) {
            Log::error('Drive order rejected: no compatible order table found.');
            return back()->with('error', 'অর্ডার সংরক্ষণের উপযুক্ত টেবিল পাওয়া যায়নি। offer_orders টেবিলের user_id ও phone কলাম পরীক্ষা করুন।')->withInput();
        }

        $title = $this->firstNonEmpty($offerData, ['title', 'name', 'package_name', 'offer_name'], 'Drive Pack');
        $rawOperator = $this->firstNonEmpty($offerData, ['operator_name', 'operator_code', 'operator'], 'DRIVE');
        $operatorCode = $this->normalizeOperatorCode($rawOperator);
        $commission = $this->numericValue($offerData, ['commission', 'cashback']);
        $number = (string) $data['number'];
        $offerId = (int) ($offerData['id'] ?? 0);

        try {
            $result = DB::transaction(function () use ($user, $price, $title, $operatorCode, $commission, $number, $offerId, $orderTable) {
                // Lock the wallet row before checking/deducting to prevent concurrent overspending.
                $balanceBefore = $this->deductDriveBalance((int) $user->id, $price);
                $orderId = $this->createDriveOrder(
                    $orderTable,
                    (int) $user->id,
                    $number,
                    $price,
                    $title,
                    $operatorCode,
                    $commission,
                    $offerId
                );
                $this->createWalletTransaction((int) $user->id, $price, $operatorCode, $title, $number, $orderId);

                return [
                    'order_id' => $orderId,
                    'balance_after' => round($balanceBefore - $price, 2),
                ];
            }, 3);
        } catch (ValidationException $e) {
            throw $e;
        } catch (Throwable $e) {
            Log::error('Drive pack order transaction failed.', [
                'user_id' => (int) $user->id,
                'offer_id' => $offerId,
                'message' => $e->getMessage(),
            ]);
            return back()->with('error', 'অর্ডারটি সম্পন্ন করা যায়নি। আপনার ব্যালেন্স কাটা হয়নি। আবার চেষ্টা করুন।')->withInput();
        }

        // Notifications run after commit; a notification failure must not undo a paid order.
        $this->sendOrderNotifications(
            $pushService,
            $user,
            $number,
            $title,
            $operatorCode,
            $price,
            $offerId,
            (int) $result['order_id']
        );

        // Route is inside the user route group in routes/web.php.
        return redirect()->route('user.drive-pack', ['operator' => $operatorCode])->with(
            'success',
            "{$number} নম্বরে '{$title}' ড্রাইভ প্যাকের অর্ডার গ্রহণ করা হয়েছে। ড্রাইভ ব্যালেন্স থেকে ৳" .
            number_format($price, 2) . ' কাটা হয়েছে। অর্ডার ID: #' . $result['order_id']
        );
    }

    /** Supports password hashes and legacy plain PIN fields. */
    private function verifyUserPin($user, string $submittedPin): bool
    {
        $submittedPin = trim($submittedPin);
        if ($submittedPin === '') {
            return false;
        }

        $hashes = [
            trim((string) ($user->pin_hash ?? '')),
            trim((string) ($user->pin ?? '')),
            trim((string) ($user->security_pin_hash ?? '')),
        ];

        foreach ($hashes as $stored) {
            if ($stored !== '' && $this->looksLikeHash($stored)) {
                try {
                    if (Hash::check($submittedPin, $stored)) {
                        return true;
                    }
                } catch (Throwable $e) {
                    Log::warning('Drive PIN hash check failed.', [
                        'user_id' => $user->id ?? null,
                        'message' => $e->getMessage(),
                    ]);
                }
            }
        }

        $plain = [
            trim((string) ($user->pin_plain ?? '')),
            trim((string) ($user->security_pin ?? '')),
        ];
        $legacyPin = trim((string) ($user->pin ?? ''));
        if ($legacyPin !== '' && !$this->looksLikeHash($legacyPin)) {
            $plain[] = $legacyPin;
        }

        foreach ($plain as $stored) {
            if ($stored !== '' && hash_equals($stored, $submittedPin)) {
                return true;
            }
        }

        return false;
    }

    private function looksLikeHash(string $value): bool
    {
        return $value !== '' && !empty(password_get_info($value)['algo']);
    }

    private function resolveOfferBuyPrice(array $offer): float
    {
        foreach (['buy_price', 'purchase_price', 'cost_price', 'reseller_price', 'dealer_price', 'offer_price', 'amount', 'price'] as $key) {
            if (isset($offer[$key]) && $offer[$key] !== '' && is_numeric($offer[$key])) {
                $value = (float) $offer[$key];
                if (is_finite($value) && $value > 0) {
                    return round($value, 2);
                }
            }
        }
        return 0.0;
    }

    private function isOfferActive($offer): bool
    {
        $row = (array) $offer;
        if (array_key_exists('is_active', $row)) {
            return filter_var($row['is_active'], FILTER_VALIDATE_BOOLEAN);
        }
        if (array_key_exists('status', $row)) {
            return in_array(strtolower(trim((string) $row['status'])), self::ACTIVE_STATUSES, true);
        }
        return true;
    }

    /** Deduct only from the drive wallet; never silently fall back to main balance. */
    private function deductDriveBalance(int $userId, float $amount): float
    {
        $amount = round($amount, 2);
        if ($amount <= 0) {
            throw new RuntimeException('Invalid drive pack amount.');
        }

        if (Schema::hasTable('users') && Schema::hasColumn('users', 'drive_balance')) {
            $query = DB::table('users')->where('id', $userId);
            $row = (clone $query)->lockForUpdate()->first(['drive_balance']);
            if (!$row || (float) $row->drive_balance < $amount) {
                throw ValidationException::withMessages([
                    'balance' => 'আপনার ড্রাইভ ব্যালেন্স পর্যাপ্ত নয়। প্রয়োজন ৳' . number_format($amount, 2) . '।',
                ]);
            }
            if ($query->where('drive_balance', '>=', $amount)->decrement('drive_balance', $amount) !== 1) {
                throw new RuntimeException('Drive balance could not be deducted safely.');
            }
            return (float) $row->drive_balance;
        }

        if (Schema::hasTable('wallets') && Schema::hasColumn('wallets', 'user_id')) {
            foreach (self::DRIVE_BALANCE_COLUMNS as $column) {
                if (!Schema::hasColumn('wallets', $column)) {
                    continue;
                }
                $query = DB::table('wallets')->where('user_id', $userId);
                $row = (clone $query)->lockForUpdate()->first([$column]);
                if (!$row || (float) $row->{$column} < $amount) {
                    throw ValidationException::withMessages([
                        'balance' => 'আপনার ড্রাইভ ব্যালেন্স পর্যাপ্ত নয়। প্রয়োজন ৳' . number_format($amount, 2) . '।',
                    ]);
                }
                if ($query->where($column, '>=', $amount)->decrement($column, $amount) !== 1) {
                    throw new RuntimeException('Drive wallet could not be deducted safely.');
                }
                return (float) $row->{$column};
            }
        }

        throw new RuntimeException('Drive balance column not found on users or wallets table.');
    }

    private function resolveDriveBalance($user): float
    {
        if (!$user) {
            return 0.0;
        }
        if (Schema::hasTable('users') && Schema::hasColumn('users', 'drive_balance')) {
            return (float) (DB::table('users')->where('id', $user->id)->value('drive_balance') ?? 0);
        }
        if (Schema::hasTable('wallets') && Schema::hasColumn('wallets', 'user_id')) {
            foreach (self::DRIVE_BALANCE_COLUMNS as $column) {
                if (Schema::hasColumn('wallets', $column)) {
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
        if (Schema::hasTable('users') && Schema::hasColumn('users', 'balance')) {
            return (float) (DB::table('users')->where('id', $user->id)->value('balance') ?? 0);
        }
        return 0.0;
    }

    private function createDriveOrder(
        string $table,
        int $userId,
        string $number,
        float $price,
        string $title,
        string $operator,
        float $commission,
        int $offerId
    ): int {
        $columns = Schema::getColumnListing($table);
        $row = [];

        $this->setFirstAvailable($row, $columns, ['user_id'], $userId);
        $this->setFirstAvailable($row, $columns, ['phone', 'number', 'mobile'], $number);
        $this->setFirstAvailable($row, $columns, ['amount', 'price', 'buy_price'], $price);
        $this->setFirstAvailable($row, $columns, ['balance_type', 'wallet_type'], 'drive');
        $this->setFirstAvailable($row, $columns, ['offer_type', 'type', 'service_type'], 'drive');
        $this->setFirstAvailable($row, $columns, ['order_source', 'source'], 'user');
        $this->setFirstAvailable($row, $columns, ['offer_id', 'package_id', 'drive_package_id'], $offerId);
        $this->setFirstAvailable($row, $columns, ['package_name', 'offer_name', 'title', 'description'], $title);
        $this->setFirstAvailable($row, $columns, ['operator_name', 'operator_code', 'operator'], $operator);
        $this->setFirstAvailable($row, $columns, ['commission', 'cashback'], $commission);
        $this->setFirstAvailable($row, $columns, ['admin_note'], null);
        $this->setFirstAvailable($row, $columns, ['failure_reason'], null);
        $this->setFirstAvailable($row, $columns, ['status'], 'pending');
        $this->setFirstAvailable($row, $columns, ['created_at'], now());
        $this->setFirstAvailable($row, $columns, ['updated_at'], now());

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
        string $operator,
        string $title,
        string $number,
        int $orderId
    ): void {
        if (!Schema::hasTable('wallet_transactions')) {
            Log::warning('wallet_transactions table not found; drive order was saved without transaction history.', [
                'user_id' => $userId,
                'order_id' => $orderId,
            ]);
            return;
        }

        $columns = Schema::getColumnListing('wallet_transactions');
        $row = [];
        $this->setFirstAvailable($row, $columns, ['user_id'], $userId);
        $this->setFirstAvailable($row, $columns, ['amount'], $amount);
        $this->setFirstAvailable($row, $columns, ['type', 'transaction_type'], 'debit');
        $this->setFirstAvailable($row, $columns, ['wallet_type', 'balance_type'], 'drive');
        $this->setFirstAvailable($row, $columns, ['description', 'details', 'note'], "Drive Pack #{$orderId} ({$operator}) - {$title} to {$number}");
        $this->setFirstAvailable($row, $columns, ['reference_id', 'order_id'], $orderId);
        $this->setFirstAvailable($row, $columns, ['status'], 'completed');
        $this->setFirstAvailable($row, $columns, ['created_at'], now());
        $this->setFirstAvailable($row, $columns, ['updated_at'], now());

        if (!isset($row['user_id']) || !isset($row['amount'])) {
            throw new RuntimeException('wallet_transactions must contain user_id and amount columns.');
        }
        DB::table('wallet_transactions')->insert($row);
    }

    private function resolveOrderTable(): ?string
    {
        foreach (self::ORDER_TABLES as $table) {
            if (
                Schema::hasTable($table)
                && Schema::hasColumn($table, 'user_id')
                && (
                    Schema::hasColumn($table, 'phone')
                    || Schema::hasColumn($table, 'number')
                    || Schema::hasColumn($table, 'mobile')
                )
            ) {
                return $table;
            }
        }
        return null;
    }

    private function setFirstAvailable(array &$row, array $columns, array $candidates, $value): void
    {
        foreach ($candidates as $column) {
            if (in_array($column, $columns, true)) {
                $row[$column] = $value;
                return;
            }
        }
    }

    private function fetchOperatorsWithCounts(): array
    {
        $defaults = [
            ['code' => 'GP', 'name' => 'Grameenphone', 'logo' => null, 'count' => 0],
            ['code' => 'AT', 'name' => 'Airtel', 'logo' => null, 'count' => 0],
            ['code' => 'RB', 'name' => 'Robi', 'logo' => null, 'count' => 0],
            ['code' => 'BL', 'name' => 'Banglalink', 'logo' => null, 'count' => 0],
            ['code' => 'TT', 'name' => 'Teletalk', 'logo' => null, 'count' => 0],
        ];
        $map = [];
        foreach ($defaults as $item) {
            $map[$item['code']] = $item;
        }

        try {
            if (Schema::hasTable('operators')) {
                foreach (DB::table('operators')->get() as $operator) {
                    $data = (array) $operator;
                    $code = $this->normalizeOperatorCode((string) ($data['code'] ?? $data['short_name'] ?? $data['name'] ?? ''));
                    if ($code === '') {
                        continue;
                    }
                    $name = (string) ($data['name'] ?? $data['title'] ?? ($map[$code]['name'] ?? $code));
                    $logo = $this->resolveAssetUrl((string) ($data['logo'] ?? $data['icon'] ?? $data['image'] ?? ''));
                    if (!isset($map[$code])) {
                        $map[$code] = ['code' => $code, 'name' => $name, 'logo' => $logo, 'count' => 0];
                    } else {
                        $map[$code]['name'] = $name ?: $map[$code]['name'];
                        $map[$code]['logo'] = $logo ?? $map[$code]['logo'];
                    }
                }
            }

            if (Schema::hasTable('drive_packages')) {
                foreach (DB::table('drive_packages')->get() as $offer) {
                    if (!$this->isOfferActive($offer)) {
                        continue;
                    }
                    $data = (array) $offer;
                    $code = $this->normalizeOperatorCode((string) ($data['operator_name'] ?? $data['operator_code'] ?? $data['operator'] ?? ''));
                    if (isset($map[$code])) {
                        $map[$code]['count']++;
                    }
                }
            }
        } catch (Throwable $e) {
            Log::warning('Drive operator list query failed.', ['message' => $e->getMessage()]);
        }

        return array_values($map);
    }

    private function fetchDriveOffers(string $operator, string $search = ''): array
    {
        if (!Schema::hasTable('drive_packages')) {
            return [];
        }

        try {
            $offers = [];
            foreach (DB::table('drive_packages')->get() as $offer) {
                if (!$this->isOfferActive($offer)) {
                    continue;
                }
                $data = (array) $offer;
                $rawOperator = (string) ($data['operator_name'] ?? $data['operator_code'] ?? $data['operator'] ?? '');
                $code = $this->normalizeOperatorCode($rawOperator);
                if ($code !== $operator) {
                    continue;
                }

                $title = $this->firstNonEmpty($data, ['title', 'name', 'package_name', 'offer_name'], 'Drive Pack');
                if ($search !== '') {
                    $haystack = mb_strtolower(
                        $title . ' ' . (string) ($data['validity'] ?? $data['duration'] ?? '') . ' ' .
                        (string) ($data['description'] ?? $data['details'] ?? ''),
                        'UTF-8'
                    );
                    if (!str_contains($haystack, mb_strtolower($search, 'UTF-8'))) {
                        continue;
                    }
                }

                $offers[] = [
                    'id' => (int) ($data['id'] ?? 0),
                    'title' => $title,
                    'operator_code' => $code ?: 'DRIVE',
                    'operator_name' => $rawOperator ?: $code,
                    'price' => $this->numericValue($data, ['price', 'offer_price', 'amount']),
                    'buy_price' => $this->resolveOfferBuyPrice($data),
                    'commission' => $this->numericValue($data, ['commission', 'cashback']),
                    'validity' => (string) ($data['validity'] ?? $data['duration'] ?? ''),
                    'description' => (string) ($data['description'] ?? $data['details'] ?? ''),
                ];
            }

            usort($offers, static fn (array $a, array $b): int => $b['id'] <=> $a['id']);
            return $offers;
        } catch (Throwable $e) {
            Log::warning('Drive offers query failed.', [
                'operator' => $operator,
                'message' => $e->getMessage(),
            ]);
            return [];
        }
    }

    private function numericValue(array $data, array $keys): float
    {
        foreach ($keys as $key) {
            if (isset($data[$key]) && $data[$key] !== '' && is_numeric($data[$key])) {
                return (float) $data[$key];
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
            in_array($value, ['GP', 'GRAMEENPHONE', 'GRAMEEN'], true) || str_contains($value, 'GRAMEEN') || in_array($value, ['017', '013'], true) => 'GP',
            in_array($value, ['AT', 'AIRTEL'], true) || str_contains($value, 'AIRTEL') || $value === '016' => 'AT',
            in_array($value, ['RB', 'ROBI'], true) || str_contains($value, 'ROBI') || $value === '018' => 'RB',
            in_array($value, ['BL', 'BANGLALINK'], true) || str_contains($value, 'BANGLALINK') || in_array($value, ['019', '014'], true) => 'BL',
            in_array($value, ['TT', 'TELETALK'], true) || str_contains($value, 'TELETALK') || $value === '015' => 'TT',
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
        return asset(ltrim($path, '/'));
    }

    private function sendOrderNotifications(
        FcmPushService $push,
        $user,
        string $number,
        string $title,
        string $operator,
        float $price,
        int $offerId,
        int $orderId
    ): void {
        try {
            $push->sendToUser(
                userId: (int) $user->id,
                title: 'ড্রাইভ প্যাক অর্ডার গ্রহণ করা হয়েছে',
                body: "{$number} নম্বরে '{$title}' ({$operator}) — ৳" . number_format($price, 2) . ' ড্রাইভ ব্যালেন্স থেকে কেটে অর্ডারটি পাঠানো হয়েছে।',
                meta: [
                    'type' => 'drive_order',
                    'offer_type' => 'drive',
                    'event_type' => 'order_created',
                    'offer_id' => (string) $offerId,
                    'order_id' => (string) $orderId,
                    'operator_name' => $operator,
                    'price' => (string) $price,
                    'url' => url('/user/history'),
                ]
            );
        } catch (Throwable $e) {
            Log::warning('Drive user push failed.', ['message' => $e->getMessage()]);
        }

        try {
            $push->sendToSuperAdmins(
                title: 'নতুন ড্রাইভ প্যাক অর্ডার',
                body: 'ইউজার: ' . (string) ($user->name ?? 'User') . ' (' . (string) ($user->phone ?? '') . ") | নম্বর: {$number} | {$operator}: {$title} | মূল্য: ৳" . number_format($price, 2),
                meta: [
                    'type' => 'admin_drive_order',
                    'offer_type' => 'drive',
                    'event_type' => 'admin_request',
                    'offer_id' => (string) $offerId,
                    'order_id' => (string) $orderId,
                    'operator_name' => $operator,
                    'price' => (string) $price,
                    'url' => url('/admin/dashboard'),
                ]
            );
        } catch (Throwable $e) {
            Log::warning('Drive admin push failed.', ['message' => $e->getMessage()]);
        }

        $this->sendTelegramAdminNotice(
            "🔔 *নতুন ড্রাইভ প্যাক অর্ডার*\n━━━━━━━━━━━━━━━━━━━━\n" .
            "🆔 *অর্ডার ID:* `#{$orderId}`\n👤 *ইউজার:* " . (string) ($user->name ?? 'User') . "\n" .
            "📱 *নম্বর:* `{$number}`\n📡 *অপারেটর:* *{$operator}*\n📦 *প্যাক:* {$title}\n" .
            '💰 *কর্তন:* ৳' . number_format($price, 2) . "\n⏳ *স্ট্যাটাস:* Pending"
        );
    }

    private function sendTelegramAdminNotice(string $message): void
    {
        if (!filter_var(env('TELEGRAM_NOTIFICATION_ENABLED', true), FILTER_VALIDATE_BOOLEAN)) {
            return;
        }

        $token = trim((string) (config('services.telegram.bot_token') ?: env('TELEGRAM_BOT_TOKEN', '')));
        $chatId = trim((string) (config('services.telegram.admin_chat_id') ?: env('TELEGRAM_ADMIN_CHAT_ID', '')));
        if ($token === '' || $chatId === '') {
            return;
        }

        try {
            $response = Http::timeout(8)
                ->connectTimeout(3)
                ->acceptJson()
                ->post('https://api.telegram.org/bot' . $token . '/sendMessage', [
                    'chat_id' => $chatId,
                    'text' => $message,
                    'parse_mode' => 'Markdown',
                    'disable_web_page_preview' => true,
                ]);

            if (!$response->successful()) {
                Log::warning('Drive Telegram notification rejected.', [
                    'status' => $response->status(),
                    'response' => $response->json(),
                ]);
            }
        } catch (Throwable $e) {
            Log::warning('Drive Telegram notification failed.', ['message' => $e->getMessage()]);
        }
    }
}
