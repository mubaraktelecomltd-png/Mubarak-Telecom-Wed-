<?php

namespace App\Http\Controllers\User;

use App\Http\Controllers\Controller;
use App\Services\FcmPushService;
use App\Services\NotificationService;
use App\Services\OfferRequestService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use ReflectionMethod;
use Throwable;

class RegularPackController extends Controller
{
    private const MAX_PIN_ATTEMPTS = 5;
    private const PIN_DECAY_SECONDS = 60;
    private const ADMIN_REGULAR_PENDING_URL = '/admin/pending-requests/regular-pack';
    private const USER_HISTORY_URL = '/user/history';

    public function __construct(
        private readonly OfferRequestService $offerRequests
    ) {
    }

    public function index(Request $request)
    {
        $user = Auth::guard('web')->user();
        $search = trim((string) $request->query('q', ''));
        $packageTable = $this->resolvePackageTable();

        $operators = collect();
        if (Schema::hasTable('operators')) {
            $query = DB::table('operators');
            if (Schema::hasColumn('operators', 'status')) {
                $query->whereIn('status', [1, '1', 'active', 'ACTIVE', 'enabled', 'ENABLED']);
            } elseif (Schema::hasColumn('operators', 'is_active')) {
                $query->where('is_active', 1);
            }
            if (Schema::hasColumn('operators', 'sort_order')) {
                $query->orderBy('sort_order');
            }

            $countsByOperatorId = $this->countActiveOffersByOperator($packageTable);

            $operators = $query->orderBy('id')->get()->map(function ($row) use ($countsByOperatorId) {
                $arr = (array) $row;
                $id = (int) ($arr['id'] ?? 0);
                $logo = $arr['logo_path'] ?? $arr['logo'] ?? $arr['icon'] ?? $arr['image'] ?? null;
                if (is_string($logo) && $logo !== '' && !Str::startsWith($logo, ['http://', 'https://', '//'])) {
                    $clean = ltrim($logo, '/');
                    if (file_exists(public_path($clean))) {
                        $logo = asset($clean);
                    } elseif (!Str::startsWith($clean, 'storage/') && file_exists(public_path('storage/' . $clean))) {
                        $logo = asset('storage/' . $clean);
                    } else {
                        $logo = asset($clean);
                    }
                }

                return [
                    'id'    => $id,
                    'code'  => strtoupper(trim((string) ($arr['code'] ?? $arr['short_name'] ?? $arr['slug'] ?? $arr['name'] ?? $id))),
                    'name'  => trim((string) ($arr['name'] ?? $arr['title'] ?? $arr['code'] ?? '')),
                    'logo'  => $logo,
                    'count' => (int) ($countsByOperatorId[$id] ?? 0),
                ];
            })->values();
        }

        $selectedOperator = trim((string) $request->query('operator', ''));
        $selectedOp = $operators->first(function ($op) use ($selectedOperator) {
            if ($selectedOperator === '') {
                return false;
            }
            $upper = strtoupper($selectedOperator);
            return strtoupper($op['code']) === $upper
                || strtoupper($op['name']) === $upper
                || (string) $op['id'] === $selectedOperator;
        });

        $offers = collect();
        if ($selectedOp && $packageTable !== null) {
            $query = DB::table($packageTable);
            if (Schema::hasColumn($packageTable, 'operator_id')) {
                $query->where('operator_id', $selectedOp['id']);
            }
            if (Schema::hasColumn($packageTable, 'is_active')) {
                $query->where('is_active', 1);
            }
            if (Schema::hasColumn($packageTable, 'status')) {
                $query->whereIn('status', ['active', 'ACTIVE', 'enabled', 'ENABLED', '1', 1]);
            }
            if (Schema::hasColumn($packageTable, 'is_featured')) {
                $query->orderByDesc('is_featured');
            }
            if (Schema::hasColumn($packageTable, 'sort_order')) {
                $query->orderBy('sort_order');
            }

            $rows = $query->orderBy('id')->get()->map(fn ($r) => (array) $r);

            if ($search !== '') {
                $needle = mb_strtolower($search, 'UTF-8');
                $rows = $rows->filter(function (array $row) use ($needle) {
                    $haystack = mb_strtolower(
                        trim(($row['title'] ?? '') . ' ' . ($row['name'] ?? '') . ' ' . ($row['validity'] ?? '') . ' ' . ($row['description'] ?? '')),
                        'UTF-8'
                    );
                    return str_contains($haystack, $needle);
                })->values();
            }

            $offers = $rows;
        }

        $rawUser = $user ? DB::table('users')->where('id', $user->id)->first() : null;
        $balance = ($rawUser && property_exists($rawUser, 'balance')) ? round((float) $rawUser->balance, 2) : 0.0;

        return view('user.regular.index', [
            'operators'        => $operators,
            'offers'           => $offers,
            'selectedOperator' => $selectedOp ? $selectedOp['code'] : null,
            'search'           => $search,
            'balance'          => $balance,
            'regularBalance'   => $balance,
        ]);
    }

    public function store(Request $request, NotificationService $notifier)
    {
        // Normalize localized digits (Bengali/Arabic/Persian) and mobile prefix before validation
        $request->merge([
            'number' => $this->normalizeMobileNumber((string) $request->input('number', '')),
            'pin'    => $this->toAsciiDigits((string) $request->input('pin', '')),
        ]);

        $validated = $request->validate([
            'package_id'   => ['nullable', 'integer', 'min:1'],
            'offer_id'     => ['nullable', 'integer', 'min:1'],
            'operator'     => ['nullable', 'string', 'max:32'],
            'operator_id'  => ['nullable', 'integer', 'min:1'],
            'number'       => ['required', 'regex:/^01[3-9][0-9]{8}$/'],
            'pin'          => ['required', 'string', 'min:4', 'max:8'],
            'notify_admin' => ['nullable'],
        ], [
            'number.required' => 'Please enter the recipient mobile number.',
            'number.regex'    => 'Please enter a valid 11-digit Bangladeshi mobile number.',
            'pin.required'    => 'Please enter your Security PIN.',
            'pin.min'         => 'Security PIN must be at least 4 characters.',
            'pin.max'         => 'Security PIN cannot exceed 8 characters.',
        ]);

        $packageId = (int) ($validated['package_id'] ?? $validated['offer_id'] ?? 0);
        if ($packageId <= 0) {
            return $this->failResponse($request, 'Please select a valid regular offer.', 422);
        }

        $user = Auth::guard('web')->user();
        if (!$user) {
            $loginRoute = Route::has('user.login') ? 'user.login' : 'login';
            return $this->failResponse($request, 'Please log in to continue.', 401, route($loginRoute));
        }

        $userId = (int) $user->id;
        $pinRateKey = 'regular-pin-attempts:' . $userId;

        if (RateLimiter::tooManyAttempts($pinRateKey, self::MAX_PIN_ATTEMPTS)) {
            $seconds = RateLimiter::availableIn($pinRateKey);
            return $this->failResponse(
                $request,
                "Too many invalid PIN attempts. Please try again in {$seconds} seconds.",
                429
            );
        }

        if (!$this->verifyUserPin($user, (string) $validated['pin'])) {
            RateLimiter::hit($pinRateKey, self::PIN_DECAY_SECONDS);
            return $this->failResponse($request, 'Invalid Security PIN. Order cancelled.', 422);
        }

        RateLimiter::clear($pinRateKey);

        // Disable OfferRequestService's internal pushes so we emit exactly one clean English push
        // to the Admin Panel FIRST, and one to the User right after commit.
        $submitArgs = [
            'requestType'  => 'regular',
            'userId'       => $userId,
            'packageId'    => $packageId,
            'rawNumber'    => (string) $validated['number'],
            'operatorCode' => $validated['operator'] ?? null,
            'operatorId'   => isset($validated['operator_id']) ? (int) $validated['operator_id'] : null,
            'notifyAdmin'  => false,
        ];

        try {
            $reflection = new ReflectionMethod($this->offerRequests, 'submitRequest');
            if ($reflection->getNumberOfParameters() >= 8) {
                $submitArgs['notifyUser'] = false;
            }
        } catch (Throwable) {
            // Compatible with 7-parameter OfferRequestService signature
        }

        $result = $this->offerRequests->submitRequest(...$submitArgs);

        if (empty($result['ok'])) {
            return $this->failResponse(
                $request,
                $this->translateKnownError((string) ($result['message'] ?? 'Unable to submit regular offer request.')),
                422
            );
        }

        $orderId = (int) ($result['request_id'] ?? 0);
        $orderRef = (string) ($result['order_number'] ?? ('#' . $orderId));
        $operatorCode = strtoupper((string) ($result['operator_code'] ?? ($validated['operator'] ?? 'BD')));

        $summary = $this->resolvePackageSummary($packageId);
        $packageTitle = $summary['title'];
        $chargedAmount = round((float) ($result['amount'] ?? $summary['amount']), 2);
        $balanceAfter = isset($result['balance_after']) ? round((float) $result['balance_after'], 2) : null;

        // Dispatch direct English FCM HTTP v1 pushes strictly AFTER commit.
        // Always notify Admin Panel immediately (never skipped by form fields).
        // Zero writes to `notifications` or `user_notifications`.
        $this->dispatchOrderNotifications(
            $notifier,
            $user,
            (string) $validated['number'],
            $packageTitle,
            $operatorCode,
            $chargedAmount,
            $packageId,
            $orderId,
            $orderRef,
            $balanceAfter
        );

        $successMessage = "Regular offer order #{$orderId} for '{$packageTitle}' ({$validated['number']}) has been submitted as pending. Ref: {$orderRef}";
        if ($chargedAmount > 0) {
            $successMessage .= ' (BDT ' . number_format($chargedAmount, 2) . ' deducted from Main Balance.)';
        }

        if ($request->expectsJson()) {
            return response()->json([
                'success'       => true,
                'message'       => $successMessage,
                'order_id'      => $orderId,
                'order_ref'     => $orderRef,
                'operator_code' => $operatorCode,
                'balance_after' => $balanceAfter,
            ], 201);
        }

        $redirectUrl = Route::has('user.regular-pack')
            ? route('user.regular-pack', ['operator' => $operatorCode])
            : url('/user/regular-pack?operator=' . urlencode($operatorCode));

        return redirect($redirectUrl)->with('success', $successMessage);
    }

    /**
     * Triggered when Admin Panel marks a Regular Pack order Successful or Cancelled.
     * Sends a direct English FCM HTTP v1 push to the order owner only (no DB notification write).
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

        $safeTitle = trim($title) !== '' ? trim($title) : 'Regular Pack';
        $safeNumber = trim($number);
        $noteSuffix = ($note !== null && trim($note) !== '') ? ' Note: ' . trim($note) : '';
        $siteName = self::resolveSiteName();
        $userUrl = self::USER_HISTORY_URL;

        if ($isSuccess) {
            $pushTitle = 'Regular Pack Order Successful';
            $pushBody = "Your regular pack '{$safeTitle}' for {$safeNumber} (Order #{$orderId}) has been completed successfully." . $noteSuffix;
            $eventType = 'order_completed';
            $finalStatus = 'completed';
        } else {
            $refundText = ($refunded && $amount > 0)
                ? ' BDT ' . number_format($amount, 2) . ' has been refunded to your Main Balance.'
                : '';
            $pushTitle = 'Regular Pack Order Cancelled';
            $pushBody = "Your regular pack '{$safeTitle}' for {$safeNumber} (Order #{$orderId}) has been cancelled.{$refundText}" . $noteSuffix;
            $eventType = 'order_cancelled';
            $finalStatus = 'cancelled';
        }

        try {
            $service = $pushService instanceof NotificationService
                ? $pushService
                : app(NotificationService::class);

            $service->notifyUser($userId, $pushTitle, $pushBody, [
                'type'         => 'regular_order_status',
                'offer_type'   => 'regular',
                'event_type'   => $eventType,
                'status'       => $finalStatus,
                'order_id'     => (string) $orderId,
                'amount'       => number_format(max(0.0, $amount), 2, '.', ''),
                'refunded'     => $refunded ? 'true' : 'false',
                'site_name'    => $siteName,
                'lang'         => 'en',
                'dir'          => 'ltr',
                'tag'          => 'regular-status-' . $orderId . '-' . $finalStatus,
                'url'          => $userUrl,
                'click_action' => url($userUrl),
            ]);
        } catch (Throwable $e) {
            Log::error('Regular order status FCM push failed.', [
                'user_id'  => $userId,
                'order_id' => $orderId,
                'status'   => $normalized,
                'message'  => $e->getMessage(),
            ]);
        }
    }

    private function dispatchOrderNotifications(
        NotificationService $notifier,
        $user,
        string $number,
        string $title,
        string $operator,
        float $price,
        int $offerId,
        int $orderId,
        string $orderRef,
        ?float $balanceAfter
    ): void {
        $siteName = self::resolveSiteName();
        $amountText = number_format($price, 2, '.', '');
        $balanceText = $balanceAfter !== null ? number_format($balanceAfter, 2, '.', '') : '';
        $userName = trim((string) ($user->name ?? $user->username ?? 'User'));
        $userPhone = trim((string) ($user->phone ?? ''));
        $userDisplay = $userPhone !== '' ? "{$userName} ({$userPhone})" : $userName;

        $commonMeta = [
            'site_name'     => $siteName,
            'lang'          => 'en',
            'dir'           => 'ltr',
            'offer_type'    => 'regular',
            'offer_id'      => (string) $offerId,
            'order_id'      => (string) $orderId,
            'order_ref'     => $orderRef,
            'operator_name' => $operator,
            'number'        => $number,
            'amount'        => $amountText,
            'status'        => 'pending',
        ];

        // 1. ADMIN PANEL LIVE PUSH FIRST (immediate, high-priority, never skippable)
        $adminTitle = "New Regular Offer Request #{$orderId}";
        $adminBody = "User: {$userDisplay} | {$operator}: {$title} | Number: {$number} | Amount: BDT {$amountText} | Ref: {$orderRef}";
        $adminData = array_merge($commonMeta, [
            'type'                => 'admin_regular_order',
            'request_type'        => 'regular',
            'request_id'          => (string) $orderId,
            'user_id'             => (string) $user->id,
            'user_name'           => $userDisplay,
            'event_type'          => 'admin_request',
            'priority'            => 'high',
            'require_interaction' => 'true',
            'tag'                 => 'regular-admin-req-' . $orderId,
            'url'                 => self::ADMIN_REGULAR_PENDING_URL,
            'click_action'        => url(self::ADMIN_REGULAR_PENDING_URL),
        ]);

        $this->dispatchAdminPushImmediately($notifier, $adminTitle, $adminBody, $adminData, $orderId);

        // 2. USER PENDING CONFIRMATION PUSH
        try {
            $balNote = $balanceText !== '' ? " New Main Balance: BDT {$balanceText}." : '';
            $amountNote = $price > 0 ? "BDT {$amountText} deducted." : '';
            $notifier->notifyUser(
                (int) $user->id,
                'Regular Pack Request Submitted',
                "Your regular pack order #{$orderId} ('{$title}', {$operator}) for {$number} is pending. "
                    . $amountNote . $balNote . ' You will be notified once processed.',
                array_merge($commonMeta, [
                    'type'          => 'regular_order',
                    'event_type'    => 'order_pending',
                    'after_balance' => $balanceText,
                    'tag'           => 'regular-user-req-' . $orderId,
                    'url'           => self::USER_HISTORY_URL,
                    'click_action'  => url(self::USER_HISTORY_URL),
                ])
            );
        } catch (Throwable $e) {
            Log::error('Regular user pending FCM push failed.', [
                'order_id' => $orderId,
                'user_id'  => (int) $user->id,
                'message'  => $e->getMessage(),
            ]);
        }
    }

    /**
     * Resolves all active admin tokens strictly (never normal users) and sends immediately via FCM HTTP v1.
     * Logs explicit errors (visible even at LOG_LEVEL=error) if no admin token exists or delivery fails.
     */
    private function dispatchAdminPushImmediately(
        NotificationService $notifier,
        string $title,
        string $body,
        array $data,
        int $orderId
    ): void {
        try {
            $tokens = $this->resolveActiveAdminTokens();

            if (empty($tokens)) {
                $notifier->notifyAdminPush($title, $body, $data);
                Log::error('Regular admin FCM push diagnostic: no active admin token matched in RegularPackController.', [
                    'order_id'    => $orderId,
                    'diagnostics' => $this->collectAdminTokenDiagnostics(),
                ]);
                return;
            }

            if (method_exists($notifier, 'sendFcmToTokens')) {
                $reflection = new ReflectionMethod($notifier, 'sendFcmToTokens');
                $paramCount = $reflection->getNumberOfParameters();

                $result = match (true) {
                    $paramCount >= 6 => $notifier->sendFcmToTokens($tokens, $title, $body, $data, null, true),
                    $paramCount === 5 => $notifier->sendFcmToTokens($tokens, $title, $body, $data, null),
                    default => $notifier->sendFcmToTokens($tokens, $title, $body, $data),
                };

                $sent = (int) ($result['sent'] ?? 0);
                $failed = (int) ($result['failed'] ?? 0);

                if ($sent <= 0) {
                    Log::error('Regular admin FCM push delivery failed (0 sent).', [
                        'order_id'       => $orderId,
                        'matched_tokens' => count($tokens),
                        'sent'           => $sent,
                        'failed'         => $failed,
                        'skipped'        => (bool) ($result['skipped'] ?? false),
                    ]);
                }
                return;
            }

            $notifier->notifyAdminPush($title, $body, $data);
        } catch (Throwable $e) {
            Log::error('Regular admin FCM push exception.', [
                'order_id' => $orderId,
                'message'  => $e->getMessage(),
            ]);
        }
    }

    /**
     * Collects strictly active admin FCM tokens across supported schema conventions.
     * Never returns normal user tokens.
     *
     * @return array<int, string>
     */
    private function resolveActiveAdminTokens(): array
    {
        $tokens = [];

        if (Schema::hasTable('fcm_tokens')) {
            $columns = Schema::getColumnListing('fcm_tokens');
            $tokenCol = in_array('fcm_token', $columns, true)
                ? 'fcm_token'
                : (in_array('token', $columns, true) ? 'token' : null);

            if ($tokenCol !== null) {
                $hasIsActive = in_array('is_active', $columns, true);
                $hasAdminId = in_array('admin_id', $columns, true);
                $hasIsAdmin = in_array('is_admin', $columns, true);
                $hasRole = in_array('role', $columns, true);
                $hasOwnerScope = in_array('owner_scope', $columns, true);
                $hasUserId = in_array('user_id', $columns, true);

                $adminUserIds = $hasUserId ? $this->resolveAdminUserIds() : [];
                $hasAnyMarker = $hasAdminId || $hasIsAdmin || $hasRole || $hasOwnerScope || !empty($adminUserIds);

                if ($hasAnyMarker) {
                    $query = DB::table('fcm_tokens')
                        ->whereNotNull($tokenCol)
                        ->where($tokenCol, '<>', '');

                    if ($hasIsActive) {
                        $query->where('is_active', 1);
                    }

                    $query->where(function ($q) use (
                        $hasAdminId,
                        $hasIsAdmin,
                        $hasRole,
                        $hasOwnerScope,
                        $adminUserIds
                    ): void {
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

        // Optional fallback if an `admins` table stores tokens directly
        if (Schema::hasTable('admins') && Schema::hasColumn('admins', 'fcm_token')) {
            try {
                $adminColQuery = DB::table('admins')
                    ->whereNotNull('fcm_token')
                    ->where('fcm_token', '<>', '');
                if (Schema::hasColumn('admins', 'is_active')) {
                    $adminColQuery->where('is_active', 1);
                } elseif (Schema::hasColumn('admins', 'status')) {
                    $adminColQuery->whereIn('status', [1, '1', 'active', 'ACTIVE']);
                }
                $directAdminTokens = $adminColQuery->pluck('fcm_token')
                    ->map(static fn ($t) => trim((string) $t))
                    ->filter(static fn (string $t) => strlen($t) >= 20)
                    ->all();
                $tokens = array_merge($tokens, $directAdminTokens);
            } catch (Throwable) {
                // Ignore optional table lookup failure
            }
        }

        return array_values(array_unique($tokens));
    }

    /** @return array<int, int> */
    private function resolveAdminUserIds(): array
    {
        if (!Schema::hasTable('users')) {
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
            $query = DB::table('users')->where(function ($q) use ($hasIsAdmin, $hasRole, $hasUserType, $hasType, $roles): void {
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
            });

            return $query->pluck('id')
                ->map(static fn ($id) => (int) $id)
                ->filter(static fn (int $id) => $id > 0)
                ->values()
                ->all();
        } catch (Throwable) {
            return [];
        }
    }

    /** @return array<string, mixed> */
    private function collectAdminTokenDiagnostics(): array
    {
        if (!Schema::hasTable('fcm_tokens')) {
            return ['table_exists' => false];
        }

        $cols = Schema::getColumnListing('fcm_tokens');
        $totalRows = 0;
        $activeRows = 0;
        $activeWebRows = 0;

        try {
            $totalRows = DB::table('fcm_tokens')->count();
            if (in_array('is_active', $cols, true)) {
                $activeRows = DB::table('fcm_tokens')->where('is_active', 1)->count();
                if (in_array('platform', $cols, true)) {
                    $activeWebRows = DB::table('fcm_tokens')
                        ->where('is_active', 1)
                        ->where('platform', 'web')
                        ->count();
                }
            }
        } catch (Throwable) {
            // Keep diagnostics safe
        }

        return [
            'table_exists'      => true,
            'has_admin_id'      => in_array('admin_id', $cols, true),
            'has_is_admin'      => in_array('is_admin', $cols, true),
            'has_role'          => in_array('role', $cols, true),
            'has_owner_scope'   => in_array('owner_scope', $cols, true),
            'has_is_active'     => in_array('is_active', $cols, true),
            'total_rows'        => $totalRows,
            'active_rows'       => $activeRows,
            'active_web_rows'   => $activeWebRows,
            'admin_user_count'  => count($this->resolveAdminUserIds()),
        ];
    }

    private function verifyUserPin($user, string $submittedPin): bool
    {
        $submittedPin = trim($submittedPin);
        if ($submittedPin === '') {
            return false;
        }

        if (function_exists('demo5VerifyUserPin')) {
            return (bool) demo5VerifyUserPin($user, $submittedPin);
        }

        $candidates = [
            trim((string) ($user->pin_hash ?? '')),
            trim((string) ($user->pin ?? '')),
            trim((string) ($user->security_pin_hash ?? '')),
            trim((string) ($user->pin_plain ?? '')),
            trim((string) ($user->security_pin ?? '')),
        ];

        if (empty(array_filter($candidates)) && Schema::hasTable('users')) {
            $cols = array_values(array_intersect(
                ['pin_hash', 'pin', 'security_pin_hash', 'pin_plain', 'security_pin'],
                Schema::getColumnListing('users')
            ));
            if (!empty($cols)) {
                $rawRow = (array) (DB::table('users')->where('id', (int) $user->id)->first($cols) ?? []);
                foreach ($cols as $col) {
                    $candidates[] = trim((string) ($rawRow[$col] ?? ''));
                }
            }
        }

        foreach (array_unique(array_filter($candidates)) as $stored) {
            if (!empty(password_get_info($stored)['algo'])) {
                try {
                    if (Hash::check($submittedPin, $stored)) {
                        return true;
                    }
                } catch (Throwable $e) {
                    Log::error('Regular PIN hash check failed.', [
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

    private function resolvePackageTable(): ?string
    {
        foreach (['regular_packages', 'regular_offers'] as $table) {
            if (Schema::hasTable($table)) {
                return $table;
            }
        }
        return null;
    }

    /** @return array<int, int> */
    private function countActiveOffersByOperator(?string $packageTable): array
    {
        if ($packageTable === null || !Schema::hasColumn($packageTable, 'operator_id')) {
            return [];
        }

        try {
            $query = DB::table($packageTable);
            if (Schema::hasColumn($packageTable, 'is_active')) {
                $query->where('is_active', 1);
            }
            if (Schema::hasColumn($packageTable, 'status')) {
                $query->whereIn('status', ['active', 'ACTIVE', 'enabled', 'ENABLED', '1', 1]);
            }

            $counts = [];
            foreach ($query->get(['operator_id']) as $row) {
                $opId = (int) ($row->operator_id ?? 0);
                if ($opId > 0) {
                    $counts[$opId] = ($counts[$opId] ?? 0) + 1;
                }
            }
            return $counts;
        } catch (Throwable $e) {
            Log::error('Regular offer count query failed.', ['message' => $e->getMessage()]);
            return [];
        }
    }

    /** @return array{title: string, amount: float} */
    private function resolvePackageSummary(int $packageId): array
    {
        $title = 'Regular Pack';
        $amount = 0.0;
        $table = $this->resolvePackageTable();

        if ($table === null || $packageId <= 0) {
            return ['title' => $title, 'amount' => $amount];
        }

        try {
            $row = (array) (DB::table($table)->where('id', $packageId)->first() ?? []);
            foreach (['title', 'name', 'package_name', 'offer_name'] as $col) {
                if (!empty($row[$col]) && trim((string) $row[$col]) !== '') {
                    $title = trim((string) $row[$col]);
                    break;
                }
            }

            $offerPrice = (float) ($row['offer_price'] ?? 0);
            if ($offerPrice > 0) {
                $amount = round($offerPrice, 2);
            } else {
                $regularPrice = (float) ($row['regular_price'] ?? $row['price'] ?? 0);
                $discount = (float) ($row['discount'] ?? 0);
                $amount = max(0.0, round($regularPrice - $discount, 2));
            }
        } catch (Throwable) {
            // Keep safe defaults
        }

        return ['title' => $title, 'amount' => $amount];
    }

    private function failResponse(Request $request, string $message, int $status = 422, ?string $redirectUrl = null)
    {
        if ($request->expectsJson()) {
            return response()->json(['success' => false, 'message' => $message], $status);
        }

        return ($redirectUrl ? redirect()->to($redirectUrl) : back())->withInput()->with('error', $message);
    }

    private function translateKnownError(string $message): string
    {
        $msg = trim($message);
        if ($msg === '') {
            return 'Unable to process your regular offer request.';
        }

        if (!preg_match('/[\x{0980}-\x{09FF}]/u', $msg)) {
            return $msg;
        }

        return match (true) {
            str_contains($msg, '১১ সংখ্যার') => 'Please enter a valid 11-digit mobile number.',
            str_contains($msg, 'পাওয়া যায়নি') => 'The selected offer or account could not be found.',
            str_contains($msg, 'বন্ধ আছে') => 'This offer is currently inactive.',
            str_contains($msg, 'মূল্য সঠিক') => 'Offer pricing is not configured properly.',
            str_contains($msg, 'পর্যাপ্ত') => 'Insufficient wallet balance for this offer.',
            str_contains($msg, 'কিছুক্ষণ আগেই') => 'A similar request for this number was just submitted. Please wait a moment.',
            default => 'Unable to process your regular offer request right now. Please try again.',
        };
    }

    private static function resolveSiteName(): string
    {
        $configured = trim((string) config('firebase.site_name', config('app.name', 'Mubarak Telecom')));
        return ($configured !== '' && strtoupper($configured) !== 'TELECOM SERVER PRO')
            ? $configured
            : 'Mubarak Telecom';
    }

    private function toAsciiDigits(string $input): string
    {
        return strtr(trim($input), [
            '০' => '0', '১' => '1', '২' => '2', '৩' => '3', '৪' => '4',
            '৫' => '5', '৬' => '6', '৭' => '7', '৮' => '8', '৯' => '9',
            '٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4',
            '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9',
            '۰' => '0', '۱' => '1', '۲' => '2', '۳' => '3', '۴' => '4',
            '۵' => '5', '۶' => '6', '۷' => '7', '۸' => '8', '۹' => '9',
        ]);
    }

    private function normalizeMobileNumber(string $raw): string
    {
        $digits = preg_replace('/\D+/', '', $this->toAsciiDigits($raw)) ?? '';
        if (str_starts_with($digits, '8801') && strlen($digits) === 13) {
            return substr($digits, 2);
        }
        if (str_starts_with($digits, '1') && strlen($digits) === 10) {
            return '0' . $digits;
        }
        return $digits;
    }
}